<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\NicText;

/**
 * An issued invoice as an e-way bill (Rule 138), for the free portal's bulk
 * generation: ewaybillgst.gov.in > E-Waybill > Generate Bulk takes this file.
 * The shape is what NIC's JSON preparation tool writes, which names some
 * keys differently from the e-way bill API (transType, actualFromStateCode,
 * actualToStateCode, OthValue, TotNonAdvolVal): the API schema is no guide
 * to the bulk file.
 *
 *  - Bill From / Bill To carry the GSTINs, names and states of the parties;
 *    the From / To addresses, places and PIN codes are where the goods leave
 *    and arrive (the ship-to address when there is one: transType 2).
 *  - Only goods go in itemList; a service line on the same invoice is part
 *    of the invoice value and travels in OthValue, so totInvValue still
 *    equals the invoice's grand total.
 *  - transDistance 0 asks the portal to work the distance out from the two
 *    PIN codes.
 */
class EwayBillJson
{
    /** What the newest NIC preparation tool writes into the file. */
    public const VERSION = '1.0.0621';

    public const MODES = ['Road' => 1, 'Rail' => 2, 'Air' => 3, 'Ship' => 4];

    public const MAX_DISTANCE_KM = 4000;

    /** Characters the e-way bill portal takes in names, addresses and descriptions. */
    private const TEXT = 'A-Za-z0-9 @#\-\/,&.';

    /** NIC's unit list for e-way bills; anything else goes in as OTH. */
    private const UNITS = [
        'BAG', 'BAL', 'BDL', 'BKL', 'BOU', 'BOX', 'BTL', 'BUN', 'CAN', 'CBM', 'CCM', 'CMS',
        'CTN', 'DOZ', 'DRM', 'GGK', 'GMS', 'GRS', 'GYD', 'KGS', 'KLR', 'KME', 'LTR', 'MTR',
        'MLT', 'MTS', 'NOS', 'OTH', 'PAC', 'PCS', 'PRS', 'QTL', 'ROL', 'SET', 'SQF', 'SQM',
        'SQY', 'TBS', 'TGM', 'THD', 'TON', 'TUB', 'UGS', 'UNT', 'YDS',
    ];

    /** NIC's accepted vehicle-number formats, written without spaces. */
    public const VEHICLE = '/^(?:[A-Z]{2}[0-9]{2}[A-Z]{0,3}[0-9]{4}|[A-Z]{3}[0-9]{4}|[A-Z]{2}[0-9]{3}[A-Z][0-9]{4}|DF[A-Z0-9]{6}|(?:TM|BP|NP)[A-Z0-9]{5,13})$/';

    /** A transporter ID is a GSTIN or a TRANSIN (15 characters). */
    public const TRANSPORTER_ID = '/^[0-9]{2}[0-9A-Z]{13}$/';

    private const DOC_NO = '/^[A-Za-z0-9\/.\-]{1,16}$/';

    public static function cleanVehicle(?string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value));
    }

    /** True when at least one line is goods (an HSN not starting 99). */
    public static function hasGoods(Invoice $invoice): bool
    {
        return $invoice->items->contains(fn ($item) => ! self::isService($item->hsn_sac));
    }

    private static function isService(?string $hsn): bool
    {
        return str_starts_with((string) NicText::digits($hsn), '99');
    }

    /** "BIL" for a bill of supply (composition dealer, or only exempt goods), otherwise a tax invoice. */
    private static function docType(Invoice $invoice): string
    {
        return $invoice->isCompositionBill() || $invoice->documentTitle() === 'Bill of Supply' ? 'BIL' : 'INV';
    }

    /**
     * @return array{errors: list<string>, transport: list<string>, warnings: list<string>}
     */
    public function check(Invoice $invoice): array
    {
        $errors = [];
        $transport = [];
        $warnings = [];
        $company = $invoice->portalSeller();
        $customer = $invoice->portalCustomer();
        $mode = $invoice->transport_mode ?: 'Road';

        if ($invoice->isDraft()) {
            $errors[] = 'Issue the invoice first. A draft has no invoice number yet.';
        }
        if ($invoice->isCancelled()) {
            $errors[] = 'This invoice is cancelled.';
        }
        if (! $company?->gstin) {
            $errors[] = 'Add your GSTIN in company settings.';
        }
        if (! self::hasGoods($invoice)) {
            // Nothing else matters: no goods, no e-way bill.
            return ['errors' => ['An e-way bill is for goods. Every line on this invoice is a service (SAC starting 99).'], 'transport' => [], 'warnings' => []];
        }
        if ($invoice->invoice_number && ! preg_match(self::DOC_NO, $invoice->invoice_number)) {
            $errors[] = 'The e-way bill portal accepts document numbers of up to 16 letters, digits, "/", "-" and ".". This number is "' . $invoice->invoice_number . '".';
        }

        if (NicText::line($company?->address_line1, 120, self::TEXT) === '') {
            $errors[] = 'Add your business address in company settings.';
        }
        if (! NicText::pin($company?->postal_code)) {
            $errors[] = 'Add your six-digit PIN code in company settings.';
        }
        if (! $company?->state?->gst_code) {
            $errors[] = 'Add your state in company settings.';
        }
        [$toPin, $toState] = $this->destination($invoice);
        if (! $invoice->isExport()) {
            if (! $customer?->state?->gst_code) {
                $errors[] = "Add the customer's state.";
            }
            if (! $toPin) {
                $errors[] = $invoice->hasSeparateShipTo()
                    ? 'Add the six-digit PIN code of the ship-to address.'
                    : "Add the customer's six-digit PIN code.";
            }
        } elseif (! $invoice->hasSeparateShipTo()) {
            $warnings[] = 'For an export, enter the port or airport as the ship-to address, so the e-way bill shows where the goods are going.';
        }

        foreach ($invoice->items->values() as $i => $item) {
            if (self::isService($item->hsn_sac)) {
                continue;
            }
            $hsn = NicText::digits($item->hsn_sac);
            if ($hsn === null || ! in_array(strlen($hsn), [4, 6, 8], true)) {
                $errors[] = 'Line ' . ($i + 1) . ' needs an HSN code of 4, 6 or 8 digits.';
            }
        }
        if ($invoice->items->reject(fn ($item) => self::isService($item->hsn_sac))->count() > 250) {
            $errors[] = 'An e-way bill takes up to 250 lines of goods.';
        }

        // Part B. By road: a vehicle number, or the transporter's ID when the
        // transporter will add the vehicle. Rail, air and ship: the transport
        // document (RR, airway bill, bill of lading) and its date.
        $vehicle = self::cleanVehicle($invoice->vehicle_number);
        $transporterId = strtoupper(trim((string) $invoice->transporter_id));
        if ($vehicle !== '' && ! preg_match(self::VEHICLE, $vehicle)) {
            $transport[] = 'Vehicle number "' . $invoice->vehicle_number . '" is not in a format the portal accepts, such as MH12AB1234.';
        }
        if ($transporterId !== '' && ! preg_match(self::TRANSPORTER_ID, $transporterId)) {
            $transport[] = 'Transporter ID must be the 15-character GSTIN or TRANSIN of the transporter.';
        }
        if ($mode === 'Road' && $vehicle === '' && $transporterId === '') {
            $transport[] = 'Enter the vehicle number, or the transporter ID if the transporter will add the vehicle.';
        }
        if ($mode !== 'Road' && (! $invoice->transport_doc_number || ! $invoice->transport_doc_date)) {
            $transport[] = 'By ' . strtolower($mode) . ', enter the transport document number and date.';
        }
        $km = (int) $invoice->transport_distance_km;
        if ($km > self::MAX_DISTANCE_KM) {
            $transport[] = 'The distance can be at most ' . self::MAX_DISTANCE_KM . ' km.';
        }
        $fromPin = NicText::pin($company?->postal_code);
        if ($fromPin && $toPin && $fromPin === $toPin && $km > 100) {
            $transport[] = 'Both PIN codes are the same, so the distance can be at most 100 km.';
        }

        if ((float) $invoice->grand_total <= 50000) {
            $warnings[] = 'The invoice value is ₹50,000 or less. An e-way bill is generally not required (Rule 138), though some states ask for one on certain goods.';
        }
        if ($invoice->eway_bill_number) {
            $warnings[] = 'An e-way bill number is already recorded for this invoice.';
        }

        // Transport errors are listed apart too: the page shows them by the
        // transport form, after a download is tried.
        return [
            'errors' => array_values(array_unique(array_merge($errors, $transport))),
            'transport' => $transport,
            'warnings' => $warnings,
        ];
    }

    /** One bill for billLists. Call check() first. */
    public function build(Invoice $invoice): array
    {
        $invoice->loadMissing(['items.product', 'company.state', 'shipToState']);
        $company = $invoice->portalSeller();
        $customer = $invoice->portalCustomer();
        $export = $invoice->isExport();
        $text = fn ($v, int $max) => NicText::line($v, $max, self::TEXT);
        $code = fn ($s) => $s?->gst_code ? (int) $s->gst_code : null;
        $shipTo = $invoice->hasSeparateShipTo();
        [$toPin, $toState] = $this->destination($invoice);

        $fromState = $code($company->state);
        $billToState = $export ? 99 : $code($customer?->state);

        $items = [];
        $taxable = $cgst = $sgst = $igst = $cessAdvol = $cessNonAdvol = 0.0;
        $mainHsn = '';
        $mainValue = -1.0;
        foreach ($invoice->items->values() as $item) {
            if (self::isService($item->hsn_sac)) {
                continue;
            }
            $hsn = (string) NicText::digits($item->hsn_sac);
            $rate = (float) $item->gst_rate;
            $value = NicText::money($item->amount);
            $interstate = (bool) $invoice->is_interstate;
            // Where no tax is collected on the line (LUT, reverse charge) the
            // rates go in as nil, so rates and the bill's tax values agree.
            if ((float) $item->cgst_amount + (float) $item->sgst_amount + (float) $item->igst_amount <= 0) {
                $rate = 0.0;
            }
            // Compensation cess charged on the line: per unit ("non ad
            // valorem") and the rest at its rate, split as on the e-invoice.
            $cess = NicText::money($item->cess_amount ?? 0);
            $cessRate = $cess > 0 ? (float) ($item->cess_rate ?? 0) : 0.0;
            $cessUnit = $cess > 0 ? (float) ($item->cess_per_unit ?? 0) : 0.0;
            $lineNonAdvol = min($cess, round((float) $item->quantity * $cessUnit, 2));
            $unit = Gstr1Builder::uqc($item->unit, $hsn);
            $items[] = [
                'itemNo' => count($items) + 1,
                'productName' => $text($item->product?->name ?: $item->description, 100),
                'productDesc' => $text($item->description, 100),
                'hsnCode' => $hsn,
                'quantity' => 0 + round((float) $item->quantity, 3),
                'qtyUnit' => in_array($unit, self::UNITS, true) ? $unit : 'OTH',
                'taxableAmount' => $value,
                'sgstRate' => $interstate ? 0 : NicText::rate($rate / 2),
                'cgstRate' => $interstate ? 0 : NicText::rate($rate / 2),
                'igstRate' => $interstate ? NicText::rate($rate) : 0,
                'cessRate' => $cessRate > 0 ? NicText::rate($cessRate) : 0,
                'cessNonAdvol' => $cessUnit > 0 ? 0 + round($cessUnit, 2) : 0,
            ];
            $taxable += $value;
            $cgst += (float) $item->cgst_amount;
            $sgst += (float) $item->sgst_amount;
            $igst += (float) $item->igst_amount;
            $cessNonAdvol += $lineNonAdvol;
            $cessAdvol += $cess - $lineNonAdvol;
            if ($value > $mainValue) {
                [$mainHsn, $mainValue] = [$hsn, $value];
            }
        }
        [$taxable, $cgst, $sgst, $igst, $cessAdvol, $cessNonAdvol] = array_map(fn ($v) => round($v, 2), [$taxable, $cgst, $sgst, $igst, $cessAdvol, $cessNonAdvol]);
        $total = NicText::money($invoice->grand_total);

        $mode = $invoice->transport_mode ?: 'Road';
        $toAddress1 = $shipTo ? $invoice->ship_to_address_line1 : $customer?->address_line1;
        $toAddress2 = $shipTo ? $invoice->ship_to_address_line2 : $customer?->address_line2;
        $toPlace = $shipTo ? $invoice->ship_to_city : $customer?->city;

        return [
            'userGstin' => strtoupper((string) $company->gstin),
            'supplyType' => 'O',
            'subSupplyType' => $export ? 3 : 1,
            'subSupplyDesc' => '',
            'docType' => self::docType($invoice),
            'docNo' => (string) $invoice->invoice_number,
            'docDate' => $invoice->invoice_date?->format('d/m/Y'),
            'transType' => $shipTo ? 2 : 1,
            'fromGstin' => strtoupper((string) $company->gstin),
            'fromTrdName' => $text($company->name, 100),
            'fromAddr1' => $text($company->address_line1, 120),
            'fromAddr2' => $text($company->address_line2, 120),
            'fromPlace' => $text($company->city, 50),
            'fromPincode' => NicText::pin($company->postal_code),
            'fromStateCode' => $fromState,
            'actualFromStateCode' => $fromState,
            'toGstin' => ! $export && $customer?->gstin ? strtoupper((string) $customer->gstin) : 'URP',
            'toTrdName' => $text($customer?->name, 100),
            'toAddr1' => $text($toAddress1, 120),
            'toAddr2' => $text($toAddress2, 120),
            'toPlace' => $text($toPlace, 50),
            'toPincode' => $toPin ?? 999999,
            'toStateCode' => $billToState,
            'actualToStateCode' => $toState ?? $billToState,
            'totalValue' => $taxable,
            'cgstValue' => $cgst,
            'sgstValue' => $sgst,
            'igstValue' => $igst,
            'cessValue' => $cessAdvol > 0 ? $cessAdvol : 0,
            'TotNonAdvolVal' => $cessNonAdvol > 0 ? $cessNonAdvol : 0,
            'OthValue' => round($total - ($taxable + $cgst + $sgst + $igst + $cessAdvol + $cessNonAdvol), 2),
            'totInvValue' => $total,
            'transMode' => self::MODES[$mode] ?? 1,
            'transDistance' => (int) $invoice->transport_distance_km,
            'transporterName' => $text($invoice->transporter_name, 100),
            'transporterId' => strtoupper(trim((string) $invoice->transporter_id)),
            'transDocNo' => $mode === 'Road' ? '' : NicText::line($invoice->transport_doc_number, 15),
            'transDocDate' => $mode === 'Road' ? '' : ($invoice->transport_doc_date?->format('d/m/Y') ?? ''),
            'vehicleNo' => $mode === 'Road' ? self::cleanVehicle($invoice->vehicle_number) : '',
            'vehicleType' => 'R',
            'mainHsnCode' => $mainHsn,
            'itemList' => $items,
        ];
    }

    /** The upload file: the version and the list of bills. */
    public function file(iterable $invoices): array
    {
        $bills = [];
        foreach ($invoices as $invoice) {
            $bills[] = $this->build($invoice);
        }

        return ['version' => self::VERSION, 'billLists' => $bills];
    }

    /**
     * Where the goods arrive: the ship-to address when there is one,
     * otherwise the customer's. An export with no ship-to goes "out of
     * India" (PIN 999999, state 99 on the portal).
     *
     * @return array{0: ?int, 1: ?int} PIN code and state code
     */
    private function destination(Invoice $invoice): array
    {
        if ($invoice->hasSeparateShipTo()) {
            return [NicText::pin($invoice->ship_to_postal_code), $invoice->shipToState?->gst_code ? (int) $invoice->shipToState->gst_code : null];
        }
        if ($invoice->isExport()) {
            return [null, 99];
        }
        $customer = $invoice->portalCustomer();

        return [NicText::pin($customer?->postal_code), $customer?->state?->gst_code ? (int) $customer->state->gst_code : null];
    }
}
