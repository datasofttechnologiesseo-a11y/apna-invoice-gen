<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class InvoiceShareController extends Controller
{
    /** How long a public share link stays valid. */
    private const SHARE_TTL_DAYS = 30;

    /**
     * Email the invoice to the customer (PDF attached).
     */
    public function email(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeOwner($request, $invoice);
        abort_if($invoice->isDraft(), 422, 'Issue the invoice before emailing it.');

        $data = $request->validate([
            'to' => ['required', 'email', 'max:255'],
            'cc' => ['nullable', 'string', 'max:500'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $ccEmails = $this->parseEmails($data['cc'] ?? '');

        try {
            $publicUrl = $this->publicUrl($invoice);

            $mail = Mail::to($data['to']);
            if (! empty($ccEmails)) {
                $mail->cc($ccEmails);
            }
            $mail->send(new InvoiceMail($invoice, $data['subject'], $data['body'], $publicUrl));
        } catch (\Throwable $e) {
            // Log the real exception (with stack) for debugging, but surface a
            // generic message — detailed SMTP/provider errors leak infra hints.
            Log::error('Invoice email failed', ['invoice_id' => $invoice->id, 'exception' => $e]);
            return back()->withErrors(['email' => "The email could not be sent. Try again in a few minutes, or contact support if it keeps failing."]);
        }

        return back()->with('status', "Invoice emailed to {$data['to']}.");
    }

    /**
     * Cancel a finalized invoice. Preserves the record (GST audit trail)
     * but blocks further payments.
     */
    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeOwner($request, $invoice);
        abort_unless($invoice->canBeCancelled(), 422, 'This invoice cannot be cancelled.');

        // Books-lock: cannot cancel an invoice in a closed FY.
        $company = $invoice->company;
        if ($company->isBooksLockedOn($invoice->invoice_date)) {
            return redirect()->back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This invoice cannot be cancelled. Issue a credit note instead.");
        }

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $cancelled = DB::transaction(function () use ($invoice, $data) {
            // Re-checked under the company lock that payments and credit notes
            // also take: a payment landing at the same moment must not end up
            // on a cancelled invoice.
            $invoice->company()->lockForUpdate()->first();
            $invoice->refresh();
            if (! $invoice->canBeCancelled()) {
                return false;
            }
            $invoice->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $data['cancellation_reason'],
            ]);
            app(\App\Services\StockLedger::class)->reverseInvoice($invoice);

            return true;
        });
        if (! $cancelled) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', 'This invoice can no longer be cancelled. A payment or credit note was just recorded against it.');
        }

        \App\Models\AuditLog::record('invoice.cancelled',
            "Invoice {$invoice->invoice_number} cancelled · ₹" . inr($invoice->grand_total) . " · Reason: " . $data['cancellation_reason'],
            $invoice,
            ['reason' => $data['cancellation_reason'], 'grand_total' => $invoice->grand_total]
        );

        // Cancelled from the invoice list: stay on the list (same page and filters).
        if ($request->input('return_to') === 'list') {
            return redirect()->back()
                ->with('status', "Invoice {$invoice->invoice_number} cancelled. The record is kept for GST audit.");
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Invoice cancelled. The record is kept for GST audit.');
    }

    /**
     * Public signed landing page — accessible without login by whoever has the
     * link. Renders an HTML wrapper (recipient name, amount, PAID/DUE, a
     * Download-PDF button, a UPI pay button and a "make your own" CTA) instead
     * of streaming a bare PDF. That turns every shared invoice into a link that
     * unfurls in WhatsApp and quietly advertises the product to the recipient —
     * who is themselves a business owner, the highest-intent prospect we reach.
     * The PDF itself now lives at the signed `invoices.public.pdf` sub-route.
     */
    public function publicView(Request $request, Invoice $invoice): Response
    {
        // Signed URL middleware handles the signature check (applied in routes).
        // Cancelled invoices must NOT be viewable through the public link —
        // otherwise a customer could still open an old WhatsApp link and treat
        // the cancelled bill as payable.
        abort_if($invoice->isCancelled(), 410, 'This invoice has been cancelled and is no longer available.');
        // A draft is not a bill yet: its number, amounts and customer can still change.
        abort_if($invoice->isDraft(), 404);

        // gstin and the scheme decide the document's title (Tax Invoice or
        // Bill of Supply), as on the PDF behind this page.
        $invoice->load(['customer:id,name', 'company:id,name,upi_id,gstin,composition_dealer']);

        // Sign a fresh PDF link with the same TTL — the recipient reached this
        // page through a valid signature, so they're entitled to the document.
        $pdfUrl = URL::signedRoute(
            'invoices.public.pdf',
            ['invoice' => $invoice->id],
            now()->addDays(self::SHARE_TTL_DAYS)
        );

        return response()->view('invoices.public', compact('invoice', 'pdfUrl'));
    }

    /**
     * Stream the invoice PDF for a public signed link. Carries X-Robots-Tag:
     * noindex — these signed URLs contain customer names, GSTINs and amounts,
     * so if one ever leaks onto a public page Google must not index it (a meta
     * tag is impossible inside a binary PDF; only the HTTP header works).
     */
    public function publicPdf(Request $request, Invoice $invoice): Response
    {
        abort_if($invoice->isCancelled(), 410, 'This invoice has been cancelled and is no longer available.');
        // A draft is not a bill yet: its number, amounts and customer can still change.
        abort_if($invoice->isDraft(), 404);

        $invoice->load(['items.product:id,name', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']);
        $amountInWords = NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency);
        $style = $invoice->style ?: 'classic';
        $print = ! $request->boolean('color');

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'amountInWords', 'style', 'print'))
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);

        $filename = 'invoice-' . $invoice->filenameSafeNumber() . '.pdf';

        $response = $pdf->stream($filename);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /**
     * Return the public signed URL the owner can copy/share. Used by the
     * UI "Copy link" button (returns JSON for convenience).
     */
    public function publicLink(Request $request, Invoice $invoice): \Illuminate\Http\JsonResponse
    {
        $this->authorizeOwner($request, $invoice);
        // Same rule as email and the app: issue the invoice before sharing it.
        if ($invoice->isDraft()) {
            return response()->json(['message' => 'Issue the invoice before sharing it.'], 422);
        }

        return response()->json([
            'url' => $this->publicUrl($invoice),
            'expires_in_days' => self::SHARE_TTL_DAYS,
        ]);
    }

    public static function makePublicUrl(Invoice $invoice): string
    {
        return URL::signedRoute(
            'invoices.public',
            ['invoice' => $invoice->id],
            now()->addDays(self::SHARE_TTL_DAYS)
        );
    }

    private function publicUrl(Invoice $invoice): string
    {
        return self::makePublicUrl($invoice);
    }

    /**
     * The share panel's "Add mobile": saves the customer's mobile without
     * leaving the invoice, so the WhatsApp button appears right away. Only
     * the customer master changes; an issued invoice keeps the details it
     * was issued with (customer_snapshot).
     */
    public function saveCustomerPhone(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeOwner($request, $invoice);
        $customer = $invoice->customer;
        abort_unless($customer, 404);

        $request->merge(['customer_phone' => preg_replace('/[\s\-()]/', '', (string) $request->input('customer_phone'))]);
        $data = $request->validate([
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^\+?\d{10,15}$/'],
        ], [
            'customer_phone.required' => 'Enter the customer\'s mobile number.',
            'customer_phone.regex' => 'Enter a 10-digit mobile number, or the number with its country code.',
        ]);

        $before = $customer->phone;
        $customer->update(['phone' => $data['customer_phone']]);
        \App\Models\AuditLog::record('customer.updated', "Mobile added for {$customer->name} from invoice " . $invoice->displayNumber(),
            $customer, ['phone' => ['from' => $before, 'to' => $data['customer_phone']]]);

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Mobile saved. Send the invoice on WhatsApp now.');
    }

    private function authorizeOwner(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
    }

    /** Parse a comma-separated list of email addresses, trimmed & validated. */
    private function parseEmails(string $csv): array
    {
        return collect(explode(',', $csv))
            ->map(fn ($e) => trim($e))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();
    }
}
