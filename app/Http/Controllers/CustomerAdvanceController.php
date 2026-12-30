<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Models\State;
use App\Services\CustomerAdvances;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Advances received before the invoice: record one (receipt voucher,
 * Rule 50 CGST Rules), print the voucher, and set it against an invoice of
 * the same customer later. The GST side lives in App\Services\CustomerAdvances.
 */
class CustomerAdvanceController extends Controller
{
    public function __construct(protected CustomerAdvances $advances) {}

    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        abort_unless(CustomerAdvances::available(), 404);

        $list = CustomerAdvance::where('company_id', $company->id)
            ->with(['customer', 'adjustments'])
            ->when($request->integer('customer'), fn ($q, $id) => $q->where('customer_id', $id))
            ->orderByDesc('received_on')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();
        $open = $this->advances->openByCustomer($company);

        return view('advances.index', [
            'company' => $company,
            'advances' => $list,
            'openTotal' => round((float) $open->sum('remaining'), 2),
        ]);
    }

    public function create(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        abort_unless(CustomerAdvances::available(), 404);

        return view('advances.create', [
            'company' => $company,
            'customers' => $company->customers()->orderBy('name')->get(['id', 'name', 'state_id', 'gstin']),
            'states' => State::orderBy('name')->get(['id', 'name', 'gst_code']),
            'methods' => config('payment_methods.methods'),
            'rates' => config('gst.allowed_values'),
            'customerId' => $request->integer('customer')
                ?: (($line = \App\Models\BankStatementLine::waiting($request, $company->id, true)) ? app(\App\Services\BankSettlement::class)->customerNamed($line, $company->customers()->get(['id', 'name']))?->id : null),
            'bankLine' => $line ?? \App\Models\BankStatementLine::waiting($request, $company->id, true),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        abort_unless(CustomerAdvances::available(), 404);

        $data = $request->validate($this->advances->rules($company), [
            'gst_rate.required_if' => 'Choose the GST rate of the service. If it is not known yet, use 18%.',
        ]);
        $line = null;
        $advance = \Illuminate\Support\Facades\DB::transaction(function () use ($company, $request, $data, &$line) {
            $line = \App\Models\BankStatementLine::claim($request, $company->id, true);
            if ($line) {
                // The money is what the bank says it is.
                $data = ['amount' => round((float) $line->credit, 2), 'received_on' => $line->txn_date->toDateString()] + $data;
            }
            $advance = $this->advances->record($company, $request->user(), $data);
            if ($line) {
                app(\App\Services\BankReconciler::class)->match($line, $advance);
            }

            return $advance;
        });
        if ($line) {
            return redirect()->route('bank.index')
                ->with('status', "Advance {$advance->voucher_number} recorded and matched.")
                ->with('status_action', ['label' => 'Download voucher', 'href' => route('advances.pdf', $advance)]);
        }

        return redirect()->route('advances.show', $advance)
            ->with('status', "Advance recorded. Receipt voucher {$advance->voucher_number} is ready.")
            ->with('status_action', ['label' => 'Download voucher', 'href' => route('advances.pdf', $advance)]);
    }

    public function show(Request $request, CustomerAdvance $advance): View
    {
        $this->authorizeAdvance($request, $advance);
        $advance->load(array_merge(['customer', 'placeOfSupply', 'adjustments.invoice'], CustomerAdvances::refundsAvailable() ? ['refunds'] : []));

        return view('advances.show', [
            'advance' => $advance,
            'company' => $advance->company,
            'deleteProblem' => $this->advances->deleteProblem($advance),
            'refundsOn' => CustomerAdvances::refundsAvailable(),
            'methods' => config('payment_methods.methods'),
        ]);
    }

    public function pdf(Request $request, CustomerAdvance $advance): Response
    {
        $this->authorizeAdvance($request, $advance);
        $advance->load(['company.state', 'customer.state', 'placeOfSupply']);

        $pdf = Pdf::loadView('advances.pdf', ['advance' => $advance])
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);
        $name = 'receipt-voucher-' . preg_replace('~[\\\\/\\:\\*\\?"<>\\|\\s]+~', '-', $advance->voucher_number) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    public function destroy(Request $request, CustomerAdvance $advance): RedirectResponse
    {
        $this->authorizeAdvance($request, $advance);
        if ($problem = $this->remove($advance)) {
            return back()->with('error', $problem);
        }

        return redirect()->route('advances.index')->with('status', 'Advance deleted.');
    }

    /** Delete an advance nothing depends on. Returns why not, or null when it is gone. */
    protected function remove(CustomerAdvance $advance): ?string
    {
        if ($problem = $this->advances->deleteProblem($advance)) {
            return $problem;
        }
        AuditLog::record('advance.deleted',
            "Advance {$advance->voucher_number} · ₹" . inr($advance->amount) . ' deleted', $advance->customer);
        $advance->delete();

        return null;
    }

    /** Pay back part or all of an advance (refund voucher, Rule 51). */
    public function refund(Request $request, CustomerAdvance $advance): RedirectResponse
    {
        $this->authorizeAdvance($request, $advance);
        abort_unless(CustomerAdvances::refundsAvailable(), 404);
        $data = $request->validate($this->advances->refundRules());
        $refund = $this->advances->refund($advance, $data);

        return redirect()->route('advances.show', $advance)
            ->with('status', '₹' . inr($refund->amount) . " refunded. Refund voucher {$refund->voucher_number} is ready.")
            ->with('status_action', ['label' => 'Download refund voucher', 'href' => route('advances.refunds.pdf', [$advance, $refund])]);
    }

    public function refundPdf(Request $request, CustomerAdvance $advance, \App\Models\AdvanceRefund $refund): Response
    {
        $this->authorizeAdvance($request, $advance);
        abort_unless((int) $refund->customer_advance_id === (int) $advance->id, 404);
        $advance->load(['company.state', 'customer.state', 'placeOfSupply']);

        $pdf = Pdf::loadView('advances.refund-pdf', ['advance' => $advance, 'refund' => $refund])->setPaper('A4');
        $name = 'refund-voucher-' . preg_replace('~[\\\\/\\:\\*\\?"<>\\|\\s]+~', '-', $refund->voucher_number) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    public function destroyRefund(Request $request, CustomerAdvance $advance, \App\Models\AdvanceRefund $refund): RedirectResponse
    {
        $this->authorizeAdvance($request, $advance);
        abort_unless((int) $refund->customer_advance_id === (int) $advance->id, 404);
        if ($problem = $this->removeRefund($advance, $refund)) {
            return back()->with('error', $problem);
        }

        return redirect()->route('advances.show', $advance)->with('status', 'Refund removed. The amount is back on the advance.');
    }

    protected function removeRefund(CustomerAdvance $advance, \App\Models\AdvanceRefund $refund): ?string
    {
        if ($problem = $this->advances->refundDeleteProblem($refund)) {
            return $problem;
        }
        AuditLog::record('advance.refund_removed',
            "Refund {$refund->voucher_number} · ₹" . inr($refund->amount) . " on advance {$advance->voucher_number} removed", $advance->customer);
        $refund->delete();

        return null;
    }

    /** Set part or all of an advance against this invoice. */
    public function adjust(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
        abort_unless(CustomerAdvances::available(), 404);

        $data = $request->validate([
            'customer_advance_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);
        $advance = CustomerAdvance::where('company_id', $invoice->company_id)->findOrFail($data['customer_advance_id']);
        $this->authorizeAdvance($request, $advance);

        try {
            $this->advances->adjust($invoice, $advance, (float) $data['amount']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Shown at the top, so it is not mistaken for the payment form's.
            return redirect()->route('invoices.show', $invoice)->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('status', '₹' . inr($data['amount']) . " of advance {$advance->voucher_number} is set against this invoice.");
    }

    protected function authorizeAdvance(Request $request, CustomerAdvance $advance): void
    {
        abort_unless((int) $advance->user_id === (int) $request->user()->id
            && (int) $advance->company_id === (int) $request->user()->ensureCompany()->id, 403);
    }
}
