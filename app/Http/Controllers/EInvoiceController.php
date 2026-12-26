<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\EInvoiceJson;
use App\Services\IrnResultReader;
use App\Support\EInvoiceQr;
use App\Support\ReturnPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * E-invoicing through the free IRP portal (einvoice1.gst.gov.in), without a
 * paid GSP: Apna Invoice writes the JSON the portal's bulk upload takes, the
 * business uploads it and generates the IRN there, and records the IRN,
 * acknowledgement and signed QR code back here (typed, pasted or by
 * uploading the portal's result file). The QR is then printed on the
 * invoice as Rule 48(4) requires.
 *
 * Recording an IRN changes no amount: it is allowed on any issued invoice
 * outside locked books, like the transport details.
 */
class EInvoiceController extends Controller
{
    public function __construct(protected EInvoiceJson $einvoice)
    {
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);

        return view('invoices.einvoice', [
            'invoice' => $invoice,
            'check' => $this->einvoice->check($invoice),
            'qrDetails' => EInvoiceQr::details($invoice->irn_signed_qr),
        ]);
    }

    public function json(Request $request, Invoice $invoice): StreamedResponse|RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);
        $check = $this->einvoice->check($invoice);
        if ($check['errors']) {
            return redirect()->route('invoices.einvoice', $invoice)
                ->with('error', 'Fix the points listed before downloading the e-invoice file.');
        }

        return $this->file($invoice);
    }

    /** The file for the portal's bulk upload, for one invoice that is ready. */
    protected function file(Invoice $invoice): StreamedResponse
    {
        $json = EInvoiceJson::encode($this->einvoice->file([$invoice]));

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, 'EINV_' . $invoice->filenameSafeNumber() . '.json', ['Content-Type' => 'application/json']);
    }

    /** Record the IRN: typed in, pasted signed QR, or the portal's result file. */
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->record($request, $invoice);

        return redirect()->route('invoices.einvoice', $invoice)->with('status', 'IRN recorded.');
    }

    protected function record(Request $request, Invoice $invoice): void
    {
        $this->authorizeInvoice($request, $invoice);
        $this->guardWritable($invoice);

        if ($request->hasFile('result_file')) {
            $request->validate(['result_file' => ['file', 'max:5120', 'mimes:json,txt,xlsx,csv,ods']]);
            $results = $this->readResults($request);
            $match = collect($results)->first(fn ($r) => $r['doc_no'] !== null && strcasecmp($r['doc_no'], (string) $invoice->invoice_number) === 0)
                ?? (count($results) === 1 && $results[0]['doc_no'] === null ? $results[0] : null);
            if (! $match) {
                throw ValidationException::withMessages(['result_file' => 'This file has no IRN for invoice ' . $invoice->invoice_number . '.']);
            }
            $data = ['irn' => $match['irn'], 'irn_ack_number' => $match['ack_no'], 'irn_ack_date' => $match['ack_date'], 'irn_signed_qr' => $match['signed_qr']];
        } else {
            $data = $request->only(['irn', 'irn_ack_number', 'irn_ack_date', 'irn_signed_qr']);
            $data['irn_signed_qr'] = preg_replace('/\s+/', '', (string) ($data['irn_signed_qr'] ?? '')) ?: null;
            // A pasted signed QR alone is enough: it carries the IRN and its date.
            $details = EInvoiceQr::details($data['irn_signed_qr']);
            if (blank($data['irn'] ?? null) && ! empty($details['Irn'])) {
                $data['irn'] = $details['Irn'];
            }
            if (blank($data['irn_ack_date'] ?? null) && ! empty($details['IrnDt'])) {
                $data['irn_ack_date'] = $details['IrnDt'];
            }
        }

        $this->save($invoice, $data);
    }

    /** Take the IRN off the invoice: entered by mistake, or cancelled on the portal. */
    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->remove($request, $invoice);

        return redirect()->route('invoices.einvoice', $invoice)->with('status', 'IRN removed from the invoice.');
    }

    protected function remove(Request $request, Invoice $invoice): void
    {
        $this->authorizeInvoice($request, $invoice);
        $this->guardWritable($invoice);
        abort_unless($invoice->irn, 404);

        $irn = $invoice->irn;
        $invoice->forceFill(['irn' => null, 'irn_ack_number' => null, 'irn_ack_date' => null, 'irn_signed_qr' => null])->save();
        AuditLog::record('invoice.irn_removed', "IRN removed from invoice {$invoice->invoice_number}", $invoice, ['irn' => $irn]);
    }

    /** The month's B2B, SEZ and export invoices, with their IRN status. */
    public function index(Request $request): View
    {
        return view('finance.einvoices', $this->month($request));
    }

    /** Everything the month's page shows. */
    protected function month(Request $request): array
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        $invoices = $this->periodInvoices($request, $period);
        $rows = $invoices->map(fn (Invoice $inv) => [
            'invoice' => $inv,
            'errors' => $inv->irn ? [] : $this->einvoice->check($inv)['errors'],
        ]);

        return [
            'company' => $company,
            'period' => $period,
            'rows' => $rows,
            'pending' => $rows->filter(fn ($r) => ! $r['invoice']->irn && ! $r['errors'])->count(),
            'blocked' => $rows->filter(fn ($r) => ! $r['invoice']->irn && $r['errors'])->count(),
            'done' => $rows->filter(fn ($r) => (bool) $r['invoice']->irn)->count(),
        ];
    }

    /** One file with every invoice of the month that is ready and has no IRN yet. */
    public function bulkJson(Request $request): StreamedResponse|RedirectResponse
    {
        return $this->monthFile($request)
            ?? redirect()->route('finance.einvoices', ReturnPeriod::fromRequest($request)->query())->with('error', 'No invoices in this period are ready for an IRN.');
    }

    /** The month's file, or null when no invoice is ready. */
    protected function monthFile(Request $request): ?StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        $ready = $this->periodInvoices($request, $period)
            ->filter(fn (Invoice $inv) => ! $inv->irn && ! $this->einvoice->check($inv)['errors'])
            ->values();
        if ($ready->isEmpty()) {
            return null;
        }
        $json = EInvoiceJson::encode($this->einvoice->file($ready));

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, 'EINV_' . strtoupper((string) $company->gstin) . '_' . $period->start->format('mY') . '.json', ['Content-Type' => 'application/json']);
    }

    /** The portal's result file for many invoices: each IRN goes to its invoice by number. */
    public function bulkImport(Request $request): RedirectResponse
    {
        [$saved, $message] = $this->importResults($request);

        return redirect()->route('finance.einvoices', ReturnPeriod::fromRequest($request)->query())->with($saved ? 'status' : 'error', $message);
    }

    /** @return array{0: int, 1: string} how many IRNs were recorded, and what to say */
    protected function importResults(Request $request): array
    {
        $company = $request->user()->ensureCompany();
        $request->validate(['result_file' => ['required', 'file', 'max:10240', 'mimes:json,txt,xlsx,csv,ods']]);
        $results = $this->readResults($request);

        $saved = 0;
        $skipped = [];
        foreach ($results as $r) {
            $invoice = $r['doc_no'] === null ? null : Invoice::query()
                ->where('user_id', $request->user()->id)
                ->where('company_id', $company->id)
                ->where('invoice_number', $r['doc_no'])
                ->where('status', '!=', 'draft')
                ->first();
            if (! $invoice) {
                $skipped[] = $r['doc_no'] ?? 'a row with no invoice number';
                continue;
            }
            if ($invoice->irn === $r['irn']) {
                continue;
            }
            try {
                $this->guardWritable($invoice);
                $this->save($invoice, ['irn' => $r['irn'], 'irn_ack_number' => $r['ack_no'], 'irn_ack_date' => $r['ack_date'], 'irn_signed_qr' => $r['signed_qr']]);
                $saved++;
            } catch (ValidationException) {
                $skipped[] = $r['doc_no'];
            }
        }

        $message = $saved === 1 ? '1 IRN recorded.' : "{$saved} IRNs recorded.";
        if ($skipped) {
            $message .= ' Not matched: ' . implode(', ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? ' and ' . (count($skipped) - 10) . ' more' : '') . '.';
        }

        return [$saved, $message];
    }

    private function save(Invoice $invoice, array $data): void
    {
        $data['irn'] = strtolower(trim((string) ($data['irn'] ?? '')));
        $data['irn_ack_number'] = preg_replace('/\D+/', '', (string) ($data['irn_ack_number'] ?? '')) ?: null;
        $data['irn_ack_date'] = $this->parseDate($data['irn_ack_date'] ?? null);
        $data['irn_signed_qr'] = $data['irn_signed_qr'] ?? null;

        validator($data, [
            'irn' => ['required', 'regex:/^[0-9a-f]{64}$/'],
            'irn_ack_number' => ['nullable', 'digits_between:10,20'],
            'irn_ack_date' => ['nullable', 'date'],
            'irn_signed_qr' => ['nullable', 'string', 'max:4000'],
        ], [
            'irn.required' => 'Enter the IRN, or paste the signed QR code.',
            'irn.regex' => 'The IRN is 64 characters of 0-9 and a-f, as shown on the e-invoice portal.',
            'irn_ack_number.digits_between' => 'The acknowledgement number is the 10 to 20 digit number shown with the IRN.',
        ])->validate();

        if ($data['irn_signed_qr'] !== null) {
            $details = EInvoiceQr::details($data['irn_signed_qr']);
            if ($details === null) {
                throw ValidationException::withMessages(['irn_signed_qr' => 'This is not a signed QR code from the e-invoice portal. Copy the full "Signed QR Code" text.']);
            }
            if (! empty($details['Irn']) && strtolower((string) $details['Irn']) !== $data['irn']) {
                throw ValidationException::withMessages(['irn_signed_qr' => 'This signed QR code is for a different IRN.']);
            }
            if (! empty($details['DocNo']) && strcasecmp((string) $details['DocNo'], (string) $invoice->invoice_number) !== 0) {
                throw ValidationException::withMessages(['irn_signed_qr' => 'This signed QR code is for invoice ' . $details['DocNo'] . ', not ' . $invoice->invoice_number . '.']);
            }
        }

        $taken = Invoice::query()->where('irn', $data['irn'])->where('id', '!=', $invoice->id)->exists();
        if ($taken) {
            throw ValidationException::withMessages(['irn' => 'This IRN is already recorded on another invoice.']);
        }

        $invoice->forceFill($data)->save();
        AuditLog::record('invoice.irn_recorded', "IRN recorded for invoice {$invoice->invoice_number}", $invoice,
            ['irn' => $data['irn'], 'ack_no' => $data['irn_ack_number']]);
    }

    private function readResults(Request $request): array
    {
        try {
            return app(IrnResultReader::class)->read($request->file('result_file'));
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['result_file' => $e->getMessage()]);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['result_file' => 'This file could not be read. Upload the JSON or Excel file downloaded from the e-invoice portal.']);
        }
    }

    private function parseDate($value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'd/m/Y H:i:s', 'd-m-Y H:i:s', 'd/m/Y h:i:s A', 'd/m/Y H:i', 'Y-m-d\TH:i', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $parsed = \DateTime::createFromFormat('!' . $format, $value);
            if ($parsed && $parsed->format($format) === $value) {
                return Carbon::instance($parsed)->format('Y-m-d H:i:s');
            }
        }
        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $value; // the date rule answers it
        }
    }

    private function guardWritable(Invoice $invoice): void
    {
        if ($invoice->isDraft() || $invoice->isCancelled()) {
            throw ValidationException::withMessages(['irn' => 'An IRN can be recorded only on an issued invoice.']);
        }
        if ($problem = $invoice->softEditLockProblem()) {
            throw ValidationException::withMessages(['irn' => $problem]);
        }
    }

    private function periodInvoices(Request $request, ReturnPeriod $period)
    {
        $company = $request->user()->ensureCompany();

        return Invoice::query()
            ->where('user_id', $request->user()->id)
            ->where('company_id', $company->id)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereBetween('invoice_date', [$period->start->copy()->startOfDay(), $period->end->copy()->endOfDay()])
            ->with(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState'])
            ->orderBy('invoice_date')->orderBy('id')
            ->get()
            ->filter(fn (Invoice $inv) => EInvoiceJson::covers($inv))
            ->values();
    }

    protected function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
    }
}
