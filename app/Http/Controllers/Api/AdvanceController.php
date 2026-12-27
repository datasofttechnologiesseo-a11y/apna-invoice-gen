<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CustomerAdvanceController as WebAdvances;
use App\Models\AdvanceRefund;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Services\CustomerAdvances;
use App\Support\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The app's side of advances received before the invoice. Recording,
 * adjusting and refunding all go through App\Services\CustomerAdvances, as on
 * the website; the voucher PDFs are the website's own.
 */
class AdvanceController extends WebAdvances
{
    /** ?customer=ID for one customer's advances. */
    public function list(Request $request): JsonResponse
    {
        $company = $request->user()->ensureCompany();
        abort_unless(CustomerAdvances::available(), 404);

        $page = CustomerAdvance::where('company_id', $company->id)
            ->with(array_merge(['customer', 'adjustments'], self::withRefunds()))
            ->when($request->integer('customer'), fn ($q, $id) => $q->where('customer_id', $id))
            ->orderByDesc('received_on')->orderByDesc('id')
            ->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (CustomerAdvance $a) => self::row($a))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'open_total' => round((float) $this->advances->openByCustomer($company)->sum('remaining'), 2),
        ]);
    }

    public function record(Request $request): JsonResponse
    {
        $company = $request->user()->ensureCompany();
        abort_unless(CustomerAdvances::available(), 404);
        $data = $request->validate($this->advances->rules($company), [
            'gst_rate.required_if' => 'Choose the GST rate of the service. If it is not known yet, use 18%.',
        ]);
        $advance = $this->advances->record($company, $request->user(), $data);

        return $this->payload($advance, "Advance recorded. Receipt voucher {$advance->voucher_number} is ready.", 201);
    }

    public function detail(Request $request, CustomerAdvance $advance): JsonResponse
    {
        $this->authorizeAdvance($request, $advance);

        return $this->payload($advance);
    }

    public function delete(Request $request, CustomerAdvance $advance): JsonResponse
    {
        $this->authorizeAdvance($request, $advance);
        if ($problem = $this->remove($advance)) {
            abort(422, $problem);
        }

        return response()->json(['message' => 'Advance deleted.']);
    }

    public function payBack(Request $request, CustomerAdvance $advance): JsonResponse
    {
        $this->authorizeAdvance($request, $advance);
        abort_unless(CustomerAdvances::refundsAvailable(), 404);
        $refund = $this->advances->refund($advance, $request->validate($this->advances->refundRules()));

        return $this->payload($advance, '₹' . inr($refund->amount) . " refunded. Refund voucher {$refund->voucher_number} is ready.", 201);
    }

    public function undoRefund(Request $request, CustomerAdvance $advance, AdvanceRefund $refund): JsonResponse
    {
        $this->authorizeAdvance($request, $advance);
        abort_unless((int) $refund->customer_advance_id === (int) $advance->id, 404);
        if ($problem = $this->removeRefund($advance, $refund)) {
            abort(422, $problem);
        }

        return $this->payload($advance, 'Refund removed. The amount is back on the advance.');
    }

    /** The customer's advances that can still be set against this invoice. */
    public function openForInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
        $open = $invoice->isDraft() || $invoice->isCancelled() || ! $invoice->customer ? collect() : $this->advances->openFor($invoice->customer);

        return response()->json(['data' => $open->map(fn (CustomerAdvance $a) => self::row($a->loadMissing('customer')))->values()]);
    }

    public function setAgainst(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
        abort_unless(CustomerAdvances::available(), 404);
        $data = $request->validate([
            'customer_advance_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);
        $advance = CustomerAdvance::where('company_id', $invoice->company_id)->findOrFail($data['customer_advance_id']);
        $this->authorizeAdvance($request, $advance);
        $this->advances->adjust($invoice, $advance, (float) $data['amount']);

        return response()->json(['message' => '₹' . inr($data['amount']) . " of advance {$advance->voucher_number} is set against this invoice."]);
    }

    private function payload(CustomerAdvance $advance, ?string $message = null, int $status = 200): JsonResponse
    {
        $advance = $advance->fresh(array_merge(['customer', 'placeOfSupply', 'adjustments.invoice'], self::withRefunds()));
        $deleteProblem = $this->advances->deleteProblem($advance);

        return response()->json(array_filter(['message' => $message]) + ['data' => self::row($advance) + [
            'reference_number' => $advance->reference_number,
            'description' => $advance->description,
            'notes' => $advance->notes,
            'gst_rate' => (float) $advance->gst_rate,
            'taxable_value' => (float) $advance->taxable_value,
            'igst' => (float) $advance->igst,
            'cgst' => (float) $advance->cgst,
            'sgst' => (float) $advance->sgst,
            'state_tax_label' => $advance->stateTaxLabel(),
            'place_of_supply' => $advance->placeOfSupply?->name,
            'can_refund' => CustomerAdvances::refundsAvailable() && $advance->remaining() > 0,
            'can_delete' => $deleteProblem === null && Team::can('advances.destroy'),
            'can_remove_refund' => Team::can('advances.refunds.destroy'),
            'adjustments' => $advance->adjustments->map(fn ($a) => [
                'id' => $a->id, 'invoice_id' => $a->invoice_id, 'number' => $a->invoice?->displayNumber(),
                'adjusted_on' => $a->adjusted_on?->toDateString(), 'amount' => (float) $a->amount,
            ])->values(),
            'refunds' => (CustomerAdvances::refundsAvailable() ? $advance->refunds : collect())->map(fn ($r) => [
                'id' => $r->id, 'voucher_number' => $r->voucher_number, 'refunded_on' => $r->refunded_on?->toDateString(),
                'amount' => (float) $r->amount, 'reason' => $r->reason,
            ])->values(),
        ]], $status);
    }

    private static function withRefunds(): array
    {
        return CustomerAdvances::refundsAvailable() ? ['refunds'] : [];
    }

    private static function row(CustomerAdvance $a): array
    {
        return [
            'id' => $a->id,
            'voucher_number' => $a->voucher_number,
            'received_on' => $a->received_on?->toDateString(),
            'customer_id' => $a->customer_id,
            'customer' => $a->customer?->name,
            'supply_kind' => $a->supply_kind,
            'kind_label' => CustomerAdvance::KINDS[$a->supply_kind] ?? $a->supply_kind,
            'method_label' => $a->methodLabel(),
            'amount' => (float) $a->amount,
            'tax' => $a->totalTax(),
            'adjusted' => $a->adjustedAmount(),
            'refunded' => $a->refundedAmount(),
            'remaining' => $a->remaining(),
        ];
    }
}
