<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\RecurringInvoiceController as WebRecurring;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The app's side of recurring invoices, on the website's own rules. */
class RecurringInvoiceController extends WebRecurring
{
    public function all(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->schedules($request)->map(fn (RecurringInvoice $r) => self::row($r))->values()]);
    }

    /** Repeat an issued invoice, or change how it repeats. */
    public function repeat(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($invoice->company_id === $request->user()->ensureCompany()->id && RecurringInvoice::available(), 404);
        abort_if($invoice->isDraft() || $invoice->isCancelled() || $invoice->isDebitNote(), 422, self::NOT_ISSUED);
        $r = $this->schedule($request, $invoice);

        return response()->json(['data' => self::row($r->load('source.customer')), 'message' => self::saidOf($r)], $r->wasRecentlyCreated ? 201 : 200);
    }

    public function switch(Request $request, RecurringInvoice $recurring): JsonResponse
    {
        $message = $this->flip($request, $recurring);

        return response()->json(['data' => self::row($recurring->load('source.customer')), 'message' => $message]);
    }

    public function stop(Request $request, RecurringInvoice $recurring): JsonResponse
    {
        $this->destroy($request, $recurring);

        return response()->json(['message' => 'Recurring invoice stopped. Drafts already made are kept.']);
    }

    public static function row(RecurringInvoice $r): array
    {
        return [
            'id' => $r->id,
            'invoice_id' => $r->source_invoice_id,
            'number' => $r->source?->displayNumber(),
            'customer' => $r->source?->billedCustomer()?->name,
            'total' => (float) ($r->source?->grand_total ?? 0),
            'frequency' => $r->frequency,
            'frequency_label' => $r->frequencyLabel(),
            'next_on' => $r->next_on?->toDateString(),
            'ends_on' => $r->ends_on?->toDateString(),
            'last_run_on' => $r->last_run_on?->toDateString(),
            'runs' => (int) $r->runs,
            'active' => (bool) $r->active,
            'finished' => $r->finished(),
        ];
    }
}
