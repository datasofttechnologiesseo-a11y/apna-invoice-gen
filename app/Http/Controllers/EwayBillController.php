<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\EwayBillJson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * E-way bills through the free portal (ewaybillgst.gov.in), without a paid
 * API: the transport details are saved on the invoice, Apna Invoice writes
 * the JSON the portal's Generate Bulk takes, and the e-way bill number the
 * portal gives is recorded back and printed on the invoice.
 *
 * Transport details and the e-way bill number change no amount, so they
 * stay editable on an issued invoice outside locked books, as before.
 */
class EwayBillController extends Controller
{
    public function __construct(protected EwayBillJson $eway)
    {
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items.product', 'company.state', 'customer.state', 'shipToState']);

        return view('invoices.eway-bill', [
            'invoice' => $invoice,
            'check' => $this->eway->check($invoice),
        ]);
    }

    /** Save the transport details, then download the file if nothing stops it. */
    public function json(Request $request, Invoice $invoice): StreamedResponse|RedirectResponse
    {
        $check = $this->saveTransport($request, $invoice);
        if ($check['errors']) {
            return redirect()->route('invoices.eway-bill', $invoice)
                ->with('status', 'Transport details saved.')
                ->with('error', $check['transport'] && count($check['transport']) === count($check['errors'])
                    ? 'Complete the transport details to download the e-way bill file.'
                    : 'Fix the points listed before downloading the e-way bill file.');
        }

        return $this->file($invoice);
    }

    /** Save the transport details on the invoice. Returns what still stops the file. */
    protected function saveTransport(Request $request, Invoice $invoice): array
    {
        $this->authorizeInvoice($request, $invoice);
        $this->guardWritable($invoice);

        $data = $request->validate([
            'transport_mode' => ['required', 'in:' . implode(',', array_keys(EwayBillJson::MODES))],
            'transport_distance_km' => ['nullable', 'integer', 'min:0', 'max:' . EwayBillJson::MAX_DISTANCE_KM],
            'vehicle_number' => ['nullable', 'string', 'max:30'],
            'transporter_name' => ['nullable', 'string', 'max:120'],
            'transporter_id' => ['nullable', 'string', 'max:40'],
            'transport_doc_number' => ['nullable', 'string', 'max:15'],
            'transport_doc_date' => ['nullable', 'date', 'after_or_equal:' . $invoice->invoice_date->toDateString()],
        ], [
            'transport_doc_date.after_or_equal' => 'The transport document date cannot be before the invoice date.',
            'transport_distance_km.max' => 'The distance can be at most ' . EwayBillJson::MAX_DISTANCE_KM . ' km.',
        ]);
        $data['vehicle_number'] = EwayBillJson::cleanVehicle($data['vehicle_number'] ?? null) ?: null;
        $data['transporter_id'] = strtoupper(trim((string) ($data['transporter_id'] ?? ''))) ?: null;
        $data['transport_distance_km'] = isset($data['transport_distance_km']) ? (int) $data['transport_distance_km'] : null;

        $invoice->forceFill($data)->save();
        $invoice->load(['items.product', 'company.state', 'customer.state', 'shipToState']);

        return $this->eway->check($invoice);
    }

    /** The file for the portal's Generate Bulk, for one invoice that is ready. */
    protected function file(Invoice $invoice): StreamedResponse
    {
        $json = json_encode($this->eway->file([$invoice]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, 'EWB_' . $invoice->filenameSafeNumber() . '.json', ['Content-Type' => 'application/json']);
    }

    /** Record the e-way bill number the portal generated. */
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->recordNumber($request, $invoice);

        return redirect()->route('invoices.eway-bill', $invoice)->with('status', 'E-way bill number recorded.');
    }

    protected function recordNumber(Request $request, Invoice $invoice): void
    {
        $this->authorizeInvoice($request, $invoice);
        $this->guardWritable($invoice);

        // GSTN: numbers grow from 12 to 14 digits from 1 January 2027. Bills made before then keep 12.
        $request->merge(['eway_bill_number' => preg_replace('/\D+/', '', (string) $request->input('eway_bill_number'))]);
        $data = $request->validate([
            'eway_bill_number' => ['required', 'regex:/^(\d{12}|\d{14})$/'],
            'eway_bill_date' => ['nullable', 'date'],
            'eway_bill_valid_until' => ['nullable', 'date', 'after_or_equal:eway_bill_date'],
        ], [
            'eway_bill_number.required' => 'Enter the e-way bill number.',
            'eway_bill_number.regex' => 'The e-way bill number is 12 digits, or 14 digits from January 2027.',
            'eway_bill_valid_until.after_or_equal' => 'Valid until cannot be before the e-way bill date.',
        ]);

        $taken = Invoice::query()->where('user_id', $invoice->user_id)->where('eway_bill_number', $data['eway_bill_number'])
            ->where('id', '!=', $invoice->id)->value('invoice_number');
        if ($taken) {
            throw ValidationException::withMessages(['eway_bill_number' => "This e-way bill number is already on invoice {$taken}."]);
        }

        $invoice->forceFill([
            'eway_bill_number' => $data['eway_bill_number'],
            'eway_bill_date' => isset($data['eway_bill_date']) ? Carbon::parse($data['eway_bill_date']) : null,
            'eway_bill_valid_until' => isset($data['eway_bill_valid_until']) ? Carbon::parse($data['eway_bill_valid_until']) : null,
        ])->save();
        AuditLog::record('invoice.eway_bill_recorded', "E-way bill {$data['eway_bill_number']} recorded for invoice {$invoice->invoice_number}", $invoice,
            ['eway_bill_number' => $data['eway_bill_number']]);
    }

    private function guardWritable(Invoice $invoice): void
    {
        if ($invoice->isDraft() || $invoice->isCancelled()) {
            throw ValidationException::withMessages(['eway_bill_number' => 'E-way bill details can be added only to an issued invoice.']);
        }
        if ($problem = $invoice->softEditLockProblem()) {
            throw ValidationException::withMessages(['eway_bill_number' => $problem]);
        }
    }

    protected function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
    }
}
