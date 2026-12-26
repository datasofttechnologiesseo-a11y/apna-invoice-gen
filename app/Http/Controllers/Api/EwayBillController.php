<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\EwayBillController as WebEwayBill;
use App\Models\Invoice;
use App\Services\EwayBillJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The app's side of the e-way bill page: the same checks, file and saving as
 * the website (App\Http\Controllers\EwayBillController), answered as JSON.
 */
class EwayBillController extends WebEwayBill
{
    public function detail(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($request, $invoice);

        return $this->payload($invoice);
    }

    /** Save the transport details; "ready" says whether the file can be downloaded now. */
    public function transport(Request $request, Invoice $invoice): JsonResponse
    {
        $this->saveTransport($request, $invoice);

        return $this->payload($invoice, 'Transport details saved.');
    }

    public function download(Request $request, Invoice $invoice): StreamedResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items.product', 'company.state', 'customer.state', 'shipToState']);
        abort_if($this->eway->check($invoice)['errors'], 422, 'Fix the points listed before downloading the e-way bill file.');

        return $this->file($invoice);
    }

    public function number(Request $request, Invoice $invoice): JsonResponse
    {
        $this->recordNumber($request, $invoice);

        return $this->payload($invoice, 'E-way bill number recorded.');
    }

    private function payload(Invoice $invoice, ?string $message = null): JsonResponse
    {
        $invoice->load(['items.product', 'company.state', 'customer.state', 'shipToState']);
        $check = $this->eway->check($invoice);
        $place = fn (?string $name, ?string $city, ?string $pin, ?string $state) => [
            'name' => $name, 'place' => collect([trim($city . ' ' . $pin), $state])->filter()->implode(', '),
        ];
        $customer = $invoice->billedCustomer();
        $company = $invoice->company;

        return response()->json(array_filter(['message' => $message]) + ['data' => [
            'writable' => ! $invoice->isDraft() && ! $invoice->isCancelled() && ! $invoice->softEditLockProblem(),
            'locked' => $invoice->softEditLockProblem(),
            'ready' => $check['errors'] === [],
            // Company, customer and item points; the transport ones belong to the form.
            'errors' => array_values(array_diff($check['errors'], $check['transport'])),
            'transport_errors' => array_values($check['transport']),
            'warnings' => array_values($check['warnings']),
            'modes' => array_keys(EwayBillJson::MODES),
            'transport_mode' => $invoice->transport_mode ?: 'Road',
            'transport_distance_km' => $invoice->transport_distance_km,
            'vehicle_number' => $invoice->vehicle_number,
            'transporter_name' => $invoice->transporter_name,
            'transporter_id' => $invoice->transporter_id,
            'transport_doc_number' => $invoice->transport_doc_number,
            'transport_doc_date' => $invoice->transport_doc_date?->toDateString(),
            'from' => $place($company->name, $company->city, $company->postal_code, $company->state?->name),
            'to' => $invoice->hasSeparateShipTo()
                ? $place($invoice->ship_to_name ?: $customer?->name, $invoice->ship_to_city, $invoice->ship_to_postal_code, $invoice->shipToState?->name)
                : $place($customer?->name, $customer?->city, $customer?->postal_code, $customer?->state?->name),
            'eway_bill_number' => $invoice->eway_bill_number,
            'eway_bill_date' => $invoice->eway_bill_date?->toDateString(),
            'eway_bill_valid_until' => $invoice->eway_bill_valid_until?->toDateString(),
            'file_name' => 'EWB_' . $invoice->filenameSafeNumber() . '.json',
        ]]);
    }
}
