<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\NicText;

/**
 * An issued invoice as an e-invoice (INV-01, schema version 1.1), for the
 * free IRP portal: e-Invoice > Bulk Upload on einvoice1.gst.gov.in takes a
 * JSON array of these, the same file the NIC bulk generation tool writes.
 * The portal returns the IRN, acknowledgement and signed QR code, which are
 * then recorded on the invoice (EInvoiceController) and printed on it.
 *
 * Who it covers (Notification 13/2020-CT and its amendments): B2B, SEZ and
 * export invoices of a registered person above the turnover limit, never
 * B2C. Each line's figures are the invoice's own, which the calculator
 * already works out the NIC way (gross = quantity x rate, assessable value =
 * gross - discount, each tax head = assessable x rate, rounded on its own),
 * so the file passes the IRP's arithmetic checks as it is.
 */
class EInvoiceJson
{
    public const VERSION = '1.1';

    /** The IRP's document-number rule: 1 to 16 characters, not starting with 0, / or -. */
    private const DOC_NO = '/^[A-Za-z1-9][A-Za-z0-9\/-]{0,15}$/';

    /** SupTyp for the invoice, or null when it is not an e-invoice supply (B2C). */
    public static function supplyCode(Invoice $invoice): ?string
    {
        return match ($invoice->supplyType()) {
            'export_igst' => 'EXPWP',
            'export_lut' => 'EXPWOP',
            'sez_igst' => 'SEZWP',
            'sez_lut' => 'SEZWOP',
            default => filled($invoice->billedCustomer()?->gstin) ? 'B2B' : null,
        };
    }

    public static function covers(Invoice $invoice): bool
    {
        return self::supplyCode($invoice) !== null && ! self::onlyNonGst($invoice) && $invoice->documentTitle() !== 'Bill of Supply';
    }

    /**
     * A line outside GST altogether (alcohol for human use, petrol, diesel
     * and the like, s.9(1) and (2)). Not a supply the IRP registers: such
     * lines stay off the item list and their value goes in "other charges",
     * so the e-invoice total still matches the invoice.
     */
    public static function isNonGstLine($item): bool
    {
        return \App\Support\TaxCategory::columnsReady()
            && ($item->tax_category ?? null) === \App\Support\TaxCategory::NON_GST;
    }

    /** Every line is non-GST: no e-invoice is needed at all. */
    public static function onlyNonGst(Invoice $invoice): bool
    {
        $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();

        return $items->isNotEmpty() && $items->every(fn ($i) => self::isNonGstLine($i));
    }

    /**
     * What stops the file (errors) and what to look at before uploading
     * (warnings), in the words shown on the page.
     *
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function check(Invoice $invoice): array
    {
        $errors = [];
        $warnings = [];
        $company = $invoice->portalSeller();
        $customer = $invoice->portalCustomer();

        if ($invoice->isDraft()) {
            $errors[] = 'Issue the invoice first. A draft has no invoice number yet.';
        }
        if ($invoice->isCancelled()) {
            $errors[] = 'This invoice is cancelled.';
        }
        if (! $company?->gstin) {
            $errors[] = 'Add your GSTIN in company settings.';
        }
        if ($invoice->isCompositionBill()) {
            $errors[] = 'A composition dealer does not issue e-invoices.';
        }
        if (self::supplyCode($invoice) === null) {
            $errors[] = 'E-invoicing covers B2B, SEZ and export invoices. This customer has no GSTIN.';
        } elseif (self::onlyNonGst($invoice)) {
            $errors[] = 'Every line on this invoice is outside GST, so no e-invoice is needed.';
        } elseif (! $invoice->isCompositionBill() && $invoice->documentTitle() === 'Bill of Supply') {
            $errors[] = 'This is a bill of supply: every line is exempt or nil rated, so no e-invoice is needed.';
        }
        if ($invoice->invoice_number && ! preg_match(self::DOC_NO, $invoice->invoice_number)) {
            $errors[] = 'The IRP accepts invoice numbers of up to 16 letters, digits, "/" and "-", not starting with 0, "/" or "-". This number is "' . $invoice->invoice_number . '".';
        }

        // Seller and buyer address: the IRP needs an address line, a place of
        // at least 3 letters and a valid PIN code for both.
        if (NicText::line($company?->address_line1, 100) === '') {
            $errors[] = 'Add your business address in company settings.';
        }
        if (mb_strlen(NicText::line($company?->city, 50)) < 3) {
            $errors[] = 'Add your city in company settings.';
        }
        if (! NicText::pin($company?->postal_code)) {
            $errors[] = 'Add your six-digit PIN code in company settings.';
        }
        if (! $company?->state?->gst_code) {
            $errors[] = 'Add your state in company settings.';
        }
        if ($customer) {
            if (mb_strlen(NicText::line($customer->name, 100)) < 3) {
                $errors[] = "The customer's name must be at least 3 characters.";
            }
            if (NicText::line($customer->address_line1, 100) === '') {
                $errors[] = "Add the customer's address.";
            }
            if (mb_strlen(NicText::line($customer->city, 50)) < 3) {
                $errors[] = "Add the customer's city.";
            }
            if (! $invoice->isExport()) {
                if (! NicText::pin($customer->postal_code)) {
                    $errors[] = "Add the customer's six-digit PIN code.";
                }
                if (! $customer->state?->gst_code) {
                    $errors[] = "Add the customer's state.";
                }
                if ($customer->gstin && $customer->state?->gst_code
                    && substr((string) $customer->gstin, 0, 2) !== (string) $customer->state->gst_code) {
                    $warnings[] = "The customer's GSTIN is registered in state " . substr((string) $customer->gstin, 0, 2)
                        . ' but the address is in state ' . $customer->state->gst_code . '. Check the address before uploading.';
                }
            }
        }
        if ($invoice->hasSeparateShipTo()) {
            if (NicText::line($invoice->ship_to_address_line1, 100) === ''
                || mb_strlen(NicText::line($invoice->ship_to_city, 50)) < 3
                || ! NicText::pin($invoice->ship_to_postal_code)
                || ! $invoice->shipToState?->gst_code) {
                $errors[] = 'Complete the ship-to address (address, city, PIN code and state), or remove it.';
            }
        }

        $items = $invoice->items;
        if ($items->isEmpty()) {
            $errors[] = 'The invoice has no items.';
        }
        $shortHsn = false;
        foreach ($items as $i => $item) {
            $hsn = NicText::digits($item->hsn_sac);
            if ($hsn === null || ! in_array(strlen($hsn), [4, 6, 8], true)) {
                $errors[] = 'Line ' . ($i + 1) . ' needs an HSN or SAC code of 4, 6 or 8 digits.';
            } elseif (strlen($hsn) < 6) {
                $shortHsn = true;
            }
            if (mb_strlen(NicText::line($item->description, 300)) < 3) {
                $errors[] = 'Line ' . ($i + 1) . ' needs a description of at least 3 characters.';
            }
        }
        if ($items->count() > 1000) {
            $errors[] = 'The IRP takes up to 1,000 lines on one invoice.';
        }
        if ($shortHsn) {
            $warnings[] = 'Some lines have a 4-digit HSN. Businesses above ₹5 crore turnover must show 6 digits (Notification 78/2020-CT).';
        }

        if ($invoice->reverse_charge) {
            $warnings[] = 'Reverse charge invoice: the file carries the tax at each line rate. Check the values on the portal before you generate the IRN.';
        }
        $nonGst = $invoice->items->filter(fn ($i) => self::isNonGstLine($i))->count();
        if ($nonGst > 0 && ! self::onlyNonGst($invoice)) {
            $warnings[] = $nonGst . ' non-GST ' . ($nonGst === 1 ? 'line is' : 'lines are') . ' left off the item list and shown as other charges, so the total matches the invoice.';
        }
        if ($invoice->invoice_date && $invoice->invoice_date->lt(now('Asia/Kolkata')->startOfDay()->subDays(30))) {
            $warnings[] = 'This invoice is more than 30 days old. The IRP does not accept it from businesses with turnover of ₹10 crore or more.';
        }
        if ($invoice->irn) {
            $warnings[] = 'An IRN is already recorded for this invoice. Uploading it again is refused by the IRP as a duplicate.';
        }

        return ['errors' => array_values(array_unique($errors)), 'warnings' => $warnings];
    }

    /** One invoice as an e-invoice object. Call check() first. */
    public function build(Invoice $invoice): array
    {
        $invoice->loadMissing(['items', 'company.state', 'placeOfSupply', 'shipToState']);
        $company = $invoice->portalSeller();
        $customer = $invoice->portalCustomer();
        $supply = self::supplyCode($invoice) ?? 'B2B';
        $export = $invoice->isExport();
        $line = fn ($v, int $max) => NicText::line($v, $max);
        $optional = fn ($v, int $max) => ($t = NicText::line($v, $max)) !== '' && mb_strlen($t) >= 3 ? $t : null;
        $state = fn ($s) => $s?->gst_code ? str_pad((string) $s->gst_code, 2, '0', STR_PAD_LEFT) : null;

        $sellerState = $state($company->state);
        $buyerState = $export ? '96' : $state($customer?->state);
        $pos = $export ? '96' : ($state($invoice->placeOfSupply) ?? $buyerState);

        $out = [
            'Version' => self::VERSION,
            'TranDtls' => [
                'TaxSch' => 'GST',
                'SupTyp' => $supply,
                'RegRev' => $invoice->reverse_charge ? 'Y' : 'N',
                'EcmGstin' => null,
                'IgstOnIntra' => 'N',
            ],
            'DocDtls' => [
                'Typ' => $invoice->isDebitNote() ? 'DBN' : 'INV',
                'No' => (string) $invoice->invoice_number,
                'Dt' => $invoice->invoice_date?->format('d/m/Y'),
            ],
            'SellerDtls' => array_filter([
                'Gstin' => strtoupper((string) $company->gstin),
                'LglNm' => $line($company->name, 100),
                'TrdNm' => null,
                'Addr1' => $line($company->address_line1, 100),
                'Addr2' => $optional($company->address_line2, 100),
                'Loc' => $line($company->city, 50),
                'Pin' => NicText::pin($company->postal_code),
                'Stcd' => $sellerState,
                'Ph' => NicText::phone($company->phone),
                'Em' => NicText::email($company->email),
            ], fn ($v) => $v !== null),
            'BuyerDtls' => array_filter([
                'Gstin' => $export ? 'URP' : strtoupper((string) $customer?->gstin),
                'LglNm' => $line($customer?->name, 100),
                'TrdNm' => null,
                'Pos' => $pos,
                'Addr1' => $line($customer?->address_line1, 100),
                'Addr2' => $optional($customer?->address_line2, 100),
                'Loc' => $line($customer?->city, 50),
                'Pin' => $export ? 999999 : NicText::pin($customer?->postal_code),
                'Stcd' => $buyerState,
                'Ph' => NicText::phone($customer?->phone),
                'Em' => NicText::email($customer?->email),
            ], fn ($v) => $v !== null),
        ];

        if ($invoice->hasSeparateShipTo()) {
            $out['ShipDtls'] = array_filter([
                'Gstin' => $invoice->ship_to_gstin ? strtoupper((string) $invoice->ship_to_gstin) : null,
                'LglNm' => $line($invoice->ship_to_name ?: $customer?->name, 100),
                'TrdNm' => null,
                'Addr1' => $line($invoice->ship_to_address_line1, 100),
                'Addr2' => $optional($invoice->ship_to_address_line2, 100),
                'Loc' => $line($invoice->ship_to_city, 50),
                'Pin' => NicText::pin($invoice->ship_to_postal_code),
                'Stcd' => $state($invoice->shipToState),
            ], fn ($v) => $v !== null);
        }

        // Lines. Under reverse charge the invoice itself carries no tax, but
        // the IRP checks each head against assessable value x rate, so the
        // tax is worked out here at the line rate (the recipient pays it).
        $rcm = (bool) $invoice->reverse_charge;
        $lut = $invoice->isUnderLut();
        $interstate = (bool) $invoice->is_interstate;
        $items = [];
        $sum = ['ass' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'cess' => 0.0, 'other' => 0.0];
        $lines = $invoice->items->values();
        foreach ($lines->filter(fn ($i) => self::isNonGstLine($i)) as $item) {
            $sum['other'] += NicText::money($item->amount);
        }
        foreach ($lines->reject(fn ($i) => self::isNonGstLine($i))->values() as $i => $item) {
            $hsn = (string) NicText::digits($item->hsn_sac);
            $service = str_starts_with($hsn, '99');
            $rate = (float) $item->gst_rate;
            $ass = NicText::money($item->amount);
            [$cgst, $sgst, $igst] = [NicText::money($item->cgst_amount), NicText::money($item->sgst_amount), NicText::money($item->igst_amount)];
            if ($rcm && ! $lut && $rate > 0) {
                if ($interstate) {
                    [$cgst, $sgst, $igst] = [0.0, 0.0, round($ass * $rate / 100, 2)];
                } else {
                    $half = round($ass * $rate / 200, 2);
                    [$cgst, $sgst, $igst] = [$half, $half, 0.0];
                }
            }
            $gross = round(round((float) $item->quantity, 3) * round((float) $item->rate, 2), 2);
            // Compensation cess (ad valorem): as charged, or under reverse
            // charge at the line's cess rate (the recipient pays it).
            $cesRate = $rate > 0 ? (float) ($item->cess_rate ?? 0) : 0.0;
            // Cess per unit is the "non ad valorem" cess of the schema; the
            // rest of the line's cess is ad valorem.
            $cesUnit = $rate > 0 ? (float) ($item->cess_per_unit ?? 0) : 0.0;
            $cesTotal = NicText::money($item->cess_amount ?? 0);
            if ($rcm && ! $lut && ($cesRate > 0 || $cesUnit > 0)) {
                $cesTotal = round($ass * $cesRate / 100 + (float) $item->quantity * $cesUnit, 2);
            }
            $cesNonAdvl = $cesTotal > 0 ? min($cesTotal, round((float) $item->quantity * $cesUnit, 2)) : 0.0;
            $cesAmt = round($cesTotal - $cesNonAdvl, 2);
            $total = round($ass + $cgst + $sgst + $igst + $cesTotal, 2);

            $items[] = array_filter([
                'SlNo' => (string) ($i + 1),
                'PrdDesc' => $line($item->description, 300),
                'IsServc' => $service ? 'Y' : 'N',
                'HsnCd' => $hsn,
                'Qty' => 0 + round((float) $item->quantity, 3),
                'FreeQty' => 0,
                'Unit' => $service ? null : Gstr1Builder::uqc($item->unit, $hsn),
                'UnitPrice' => NicText::money($item->rate),
                'TotAmt' => $gross,
                'Discount' => round($gross - $ass, 2),
                'AssAmt' => $ass,
                'GstRt' => NicText::rate($rate),
                'IgstAmt' => $igst,
                'CgstAmt' => $cgst,
                'SgstAmt' => $sgst,
                'CesRt' => $cesRate > 0 ? NicText::rate($cesRate) : 0,
                'CesAmt' => $cesAmt > 0 ? $cesAmt : 0,
                'CesNonAdvlAmt' => $cesNonAdvl,
                'StateCesRt' => 0,
                'StateCesAmt' => 0,
                'StateCesNonAdvlAmt' => 0,
                'OthChrg' => 0,
                'TotItemVal' => $total,
            ], fn ($v) => $v !== null);

            $sum['ass'] += $ass;
            $sum['cgst'] += $cgst;
            $sum['sgst'] += $sgst;
            $sum['igst'] += $igst;
            $sum['cess'] += $cesTotal;
        }
        $out['ItemList'] = $items;

        $sum = array_map(fn ($v) => round($v, 2), $sum);
        $roundOff = NicText::money($invoice->round_off);
        $out['ValDtls'] = [
            'AssVal' => $sum['ass'],
            'CgstVal' => $sum['cgst'],
            'SgstVal' => $sum['sgst'],
            'IgstVal' => $sum['igst'],
            'CesVal' => $sum['cess'] > 0 ? $sum['cess'] : 0,
            'StCesVal' => 0,
            'Discount' => 0,
            'OthChrg' => $sum['other'],
            'RndOffAmt' => $roundOff,
            'TotInvVal' => round($sum['ass'] + $sum['cgst'] + $sum['sgst'] + $sum['igst'] + $sum['cess'] + $sum['other'] + $roundOff, 2),
        ];

        if ($export && ($invoice->shipping_bill_number || $invoice->export_port_code)) {
            $out['ExpDtls'] = array_filter([
                'ShipBNo' => $invoice->shipping_bill_number ? NicText::line($invoice->shipping_bill_number, 20) : null,
                'ShipBDt' => $invoice->shipping_bill_date?->format('d/m/Y'),
                'Port' => $invoice->export_port_code ? strtoupper(NicText::line($invoice->export_port_code, 10)) : null,
            ], fn ($v) => $v !== null);
        }

        // A debit note names the invoice it adds to.
        if ($invoice->isDebitNote() && $invoice->originalInvoice) {
            $out['RefDtls'] = ['PrecDocDtls' => [[
                'InvNo' => (string) $invoice->originalInvoice->invoice_number,
                'InvDt' => $invoice->originalInvoice->invoice_date?->format('d/m/Y'),
            ]]];
        }

        // The schema lists EcmGstin as optional: leave it out rather than null.
        unset($out['TranDtls']['EcmGstin']);

        return $out;
    }

    /**
     * The upload file: a JSON array of e-invoices, as the bulk tool writes.
     *
     * @param  iterable<Invoice>  $invoices
     */
    public function file(iterable $invoices): array
    {
        $out = [];
        foreach ($invoices as $invoice) {
            $out[] = $this->build($invoice);
        }

        return $out;
    }

    public static function encode(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
