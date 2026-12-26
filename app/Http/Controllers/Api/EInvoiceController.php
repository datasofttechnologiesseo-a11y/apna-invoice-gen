<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\EInvoiceController as WebEInvoice;
use App\Models\Invoice;
use App\Services\EInvoiceJson;
use App\Support\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The app's side of e-invoicing: the same file, IRN rules and result reader
 * as the website (App\Http\Controllers\EInvoiceController), answered as JSON.
 */
class EInvoiceController extends WebEInvoice
{
    private const SUPPLY = ['B2B' => 'B2B', 'SEZWP' => 'SEZ with IGST', 'SEZWOP' => 'SEZ without IGST', 'EXPWP' => 'Export with IGST', 'EXPWOP' => 'Export without IGST'];

    public function detail(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($request, $invoice);

        return $this->payload($invoice);
    }

    public function download(Request $request, Invoice $invoice): StreamedResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);
        abort_if($this->einvoice->check($invoice)['errors'], 422, 'Fix the points listed before downloading the e-invoice file.');

        return $this->file($invoice);
    }

    /** The IRN: typed, a pasted signed QR, or the portal's result file (multipart result_file). */
    public function irn(Request $request, Invoice $invoice): JsonResponse
    {
        $this->record($request, $invoice);

        return $this->payload($invoice, 'IRN recorded.');
    }

    public function removeIrn(Request $request, Invoice $invoice): JsonResponse
    {
        $this->remove($request, $invoice);

        return $this->payload($invoice, 'IRN removed from the invoice.');
    }

    /** ?month=YYYY-MM (default last month). */
    public function monthly(Request $request): JsonResponse
    {
        $month = $this->month($request);

        return response()->json(['data' => [
            'month' => $month['period']->month(),
            'label' => $month['period']->label(),
            'pending' => $month['pending'],
            'blocked' => $month['blocked'],
            'done' => $month['done'],
            'file_name' => 'EINV_' . strtoupper((string) $month['company']->gstin) . '_' . $month['period']->start->format('mY') . '.json',
            'rows' => $month['rows']->map(fn (array $r) => [
                'id' => $r['invoice']->id,
                'number' => $r['invoice']->displayNumber(),
                'date' => $r['invoice']->invoice_date?->toDateString(),
                'customer' => $r['invoice']->billedCustomer()?->name,
                'total' => (float) $r['invoice']->grand_total,
                'irn' => $r['invoice']->irn,
                'errors' => array_values($r['errors']),
            ])->values(),
        ]]);
    }

    public function monthlyFile(Request $request): StreamedResponse
    {
        return $this->monthFile($request) ?? abort(422, 'No invoices in this period are ready for an IRN.');
    }

    public function results(Request $request): JsonResponse
    {
        [$saved, $message] = $this->importResults($request);

        return response()->json(['saved' => $saved, 'message' => $message]);
    }

    private function payload(Invoice $invoice, ?string $message = null): JsonResponse
    {
        $invoice->load(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState']);
        $check = $this->einvoice->check($invoice);
        $supply = EInvoiceJson::supplyCode($invoice);
        $writable = ! $invoice->isDraft() && ! $invoice->isCancelled() && ! $invoice->softEditLockProblem();

        return response()->json(array_filter(['message' => $message]) + ['data' => [
            'writable' => $writable,
            'locked' => $invoice->softEditLockProblem(),
            'can_remove' => $writable && $invoice->irn && Team::can('invoices.einvoice.destroy'),
            'ready' => $check['errors'] === [],
            'errors' => array_values($check['errors']),
            'warnings' => array_values($check['warnings']),
            'supply' => $supply ? (self::SUPPLY[$supply] ?? $supply) : null,
            'irn' => $invoice->irn,
            'irn_ack_number' => $invoice->irn_ack_number,
            'irn_ack_date' => $invoice->irn_ack_date?->format('Y-m-d H:i'),
            'has_signed_qr' => (bool) $invoice->irn_signed_qr,
            'file_name' => 'EINV_' . $invoice->filenameSafeNumber() . '.json',
        ]]);
    }
}
