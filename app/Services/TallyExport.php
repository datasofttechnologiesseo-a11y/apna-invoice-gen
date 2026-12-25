<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sales books of a period as a Tally XML import file (Tally Prime and
 * Tally.ERP 9: Gateway of Tally, Import, Transactions, pick the file).
 *
 *  - Masters first: a ledger for each customer under Sundry Debtors (with
 *    GSTIN and state), "Sales @ n%" ledgers under Sales Accounts, output
 *    CGST, SGST, IGST and cess under Duties & Taxes, and Round Off.
 *  - Then vouchers: each issued invoice as Sales, each sales debit note as
 *    Debit Note, each credit note as Credit Note and each payment received
 *    as Receipt, bill-wise against the invoice number.
 *
 * Tally signs debits negative and credits positive; every voucher balances
 * to the paisa (round off takes up what the rate rows leave).
 */
class TallyExport
{
    private array $ledgers = [];

    /** Customer id => ledger name, so two customers with one name stay apart. */
    private array $parties = [];

    public function build(Company $company, Carbon $from, Carbon $to): string
    {
        $this->ledgers = [];
        $this->parties = [];
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $invoices = $company->invoices()->whereNotNull('finalized_at')->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'draft')->whereBetween('invoice_date', [$from, $to])
            ->with(['items', 'customer.state', 'originalInvoice'])->orderBy('invoice_date')->orderBy('id')->get();
        $notes = CreditNote::where('company_id', $company->id)->whereBetween('credit_note_date', [$from, $to])
            ->with(['invoice.customer.state', 'invoice.items'])->orderBy('credit_note_date')->orderBy('id')->get()
            ->filter(fn ($n) => $n->invoice !== null);
        $payments = Payment::where('company_id', $company->id)->whereBetween('received_at', [$from, $to])
            ->with('invoice.customer.state')->orderBy('received_at')->orderBy('id')->get()
            ->filter(fn ($p) => $p->invoice !== null);

        $vouchers = [];
        foreach ($invoices as $inv) {
            $vouchers[] = $this->invoiceVoucher($inv);
        }
        foreach ($notes as $cn) {
            $vouchers[] = $this->creditNoteVoucher($cn);
        }
        foreach ($payments as $p) {
            $vouchers[] = $this->receiptVoucher($p);
        }

        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<ENVELOPE>\n <HEADER><TALLYREQUEST>Import Data</TALLYREQUEST></HEADER>\n <BODY>\n";
        $x .= $this->section('All Masters', $company, array_map(fn ($l) => $this->ledgerXml($l), array_values($this->ledgers)));
        $x .= $this->section('Vouchers', $company, $vouchers);

        return $x . " </BODY>\n</ENVELOPE>\n";
    }

    private function section(string $report, Company $company, array $messages): string
    {
        $out = "  <IMPORTDATA>\n   <REQUESTDESC><REPORTNAME>{$report}</REPORTNAME><STATICVARIABLES><SVCURRENTCOMPANY>"
            . $this->e($company->name) . "</SVCURRENTCOMPANY></STATICVARIABLES></REQUESTDESC>\n   <REQUESTDATA>\n";
        foreach ($messages as $m) {
            $out .= '    <TALLYMESSAGE xmlns:UDF="TallyUDF">' . $m . "</TALLYMESSAGE>\n";
        }

        return $out . "   </REQUESTDATA>\n  </IMPORTDATA>\n";
    }

    private function invoiceVoucher(Invoice $inv): string
    {
        $party = $this->party($inv->billedCustomer());
        $debit = $inv->isDebitNote();
        $rows = [];
        $byRate = [];
        foreach ($inv->items as $item) {
            $key = $this->salesLedger((float) $item->gst_rate);
            $byRate[$key] = ($byRate[$key] ?? 0) + (float) $item->amount;
        }
        foreach ($byRate as $ledger => $amount) {
            $rows[] = [$ledger, round($amount, 2)];
        }
        foreach (['cgst' => 'Output CGST', 'sgst' => 'Output SGST', 'igst' => 'Output IGST'] as $h => $name) {
            $amt = round((float) $inv->{'total_' . $h}, 2);
            if (abs($amt) >= 0.005) {
                $rows[] = [$this->taxLedger($name), $amt];
            }
        }
        $cess = round((float) $inv->items->sum(fn ($i) => (float) ($i->cess_amount ?? 0)), 2);
        if ($cess >= 0.005) {
            $rows[] = [$this->taxLedger('Output Cess'), $cess];
        }
        $total = round((float) $inv->grand_total, 2);
        $gap = round($total - array_sum(array_column($rows, 1)), 2);
        if (abs($gap) >= 0.005) {
            $rows[] = [$this->roundOff(), $gap];
        }

        // A debit note is a bill of its own (its receipts are made against its
        // number), so it opens a New Ref like an invoice; the narration names
        // the invoice it adds to.
        $narration = $debit && $inv->originalInvoice
            ? trim('Against invoice ' . $inv->originalInvoice->invoice_number . '. ' . (string) $inv->notes)
            : $inv->notes;

        return $this->voucher($debit ? 'Debit Note' : 'Sales', $inv->invoice_date, (string) $inv->invoice_number, $party, $total, true,
            $rows, (string) $inv->invoice_number, 'New Ref', $narration);
    }

    private function creditNoteVoucher(CreditNote $cn): string
    {
        $inv = $cn->invoice;
        $party = $this->party($inv->billedCustomer());
        $taxable = round((float) $cn->taxable_value, 2);
        // Back out of the sales ledger of each rate: the note's own lines, or,
        // for an amount-only note, the invoice's rates in proportion.
        $byRate = [];
        $lines = $cn->lines();
        if ($lines->isNotEmpty()) {
            foreach ($lines as $l) {
                $byRate[(string) (0 + (float) $l->gst_rate)] = ($byRate[(string) (0 + (float) $l->gst_rate)] ?? 0) + (float) $l->taxable_value;
            }
        } else {
            $base = (float) $inv->items->sum(fn ($i) => (float) $i->amount);
            foreach ($inv->items as $i) {
                $k = (string) (0 + (float) $i->gst_rate);
                $byRate[$k] = ($byRate[$k] ?? 0) + ($base > 0 ? $taxable * (float) $i->amount / $base : 0);
            }
            if (! $byRate) {
                $byRate['0'] = $taxable;
            }
        }
        $rows = [];
        foreach ($byRate as $rate => $amt) {
            $rows[] = [$this->salesLedger((float) $rate), round($amt, 2)];
        }
        foreach (['cgst' => 'Output CGST', 'sgst' => 'Output SGST', 'igst' => 'Output IGST'] as $h => $name) {
            $amt = round((float) $cn->{'total_' . $h}, 2);
            if (abs($amt) >= 0.005) {
                $rows[] = [$this->taxLedger($name), $amt];
            }
        }
        $total = round((float) $cn->amount, 2);
        $gap = round($total - array_sum(array_column($rows, 1)), 2);
        if (abs($gap) >= 0.005) {
            $rows[] = [$this->roundOff(), $gap];
        }

        return $this->voucher('Credit Note', $cn->credit_note_date, (string) $cn->credit_note_number, $party, $total, false,
            $rows, (string) $inv->invoice_number, 'Agst Ref', $cn->reason);
    }

    private function receiptVoucher(Payment $p): string
    {
        $party = $this->party($p->invoice->billedCustomer());
        $cash = $p->method === 'cash';
        // Created in the file's masters too: Tally refuses a voucher whose
        // ledger does not exist.
        $bank = $cash ? $this->ledger('Cash', 'Cash-in-Hand') : $this->ledger('Bank Account', 'Bank Accounts');
        $received = round((float) $p->amount, 2);
        $tds = round((float) ($p->tds_amount ?? 0), 2);
        // The amount settles the invoice in full; the bank gets it less TDS.
        $rows = [[$bank, round($received - $tds, 2)]];
        if ($tds >= 0.005) {
            $rows[] = [$this->ledger('TDS Receivable', 'Duties & Taxes'), $tds];
        }
        // A receipt: the party is credited, cash or bank (and TDS) debited.
        $entries = $this->entry($party, $received, false, (string) $p->invoice->invoice_number, 'Agst Ref');
        foreach ($rows as [$ledger, $amt]) {
            $entries .= $this->entry($ledger, $amt, true);
        }
        $narr = trim(($p->methodLabel() ?? '') . ' ' . ($p->reference_number ?? ''));

        return $this->wrapVoucher('Receipt', $p->received_at, (string) ($p->receipt_number ?: 'R-' . $p->id), $party, $entries, $narr);
    }

    /**
     * @param  bool  $partyDebit  true for Sales and Debit Note (party owes more),
     *                            false for Credit Note (party owes less)
     */
    private function voucher(string $type, $date, string $number, string $party, float $total, bool $partyDebit,
        array $rows, string $billRef, string $billType, ?string $narration): string
    {
        $entries = $this->entry($party, $total, $partyDebit, $billRef, $billType);
        foreach ($rows as [$ledger, $amt]) {
            // The other side: a negative row (a discount, a round off down)
            // flips to the party's side.
            $entries .= $this->entry($ledger, abs($amt), $amt < 0 ? $partyDebit : ! $partyDebit);
        }

        return $this->wrapVoucher($type, $date, $number, $party, $entries, $narration);
    }

    private function wrapVoucher(string $type, $date, string $number, string $party, string $entries, ?string $narration): string
    {
        return '<VOUCHER VCHTYPE="' . $this->e($type) . '" ACTION="Create" OBJVIEW="Accounting Voucher View">'
            . '<DATE>' . Carbon::parse($date)->format('Ymd') . '</DATE>'
            . '<VOUCHERTYPENAME>' . $this->e($type) . '</VOUCHERTYPENAME>'
            . '<VOUCHERNUMBER>' . $this->e($number) . '</VOUCHERNUMBER>'
            . '<REFERENCE>' . $this->e($number) . '</REFERENCE>'
            . '<PARTYLEDGERNAME>' . $this->e($party) . '</PARTYLEDGERNAME>'
            . '<PERSISTEDVIEW>Accounting Voucher View</PERSISTEDVIEW>'
            . ($narration ? '<NARRATION>' . $this->e(mb_substr($narration, 0, 500)) . '</NARRATION>' : '')
            . $entries . '</VOUCHER>';
    }

    /** One ledger line. Tally: a debit is ISDEEMEDPOSITIVE Yes with a negative amount. */
    private function entry(string $ledger, float $amount, bool $debit, ?string $billRef = null, ?string $billType = null): string
    {
        $signed = number_format($debit ? -$amount : $amount, 2, '.', '');
        $bill = $billRef !== null
            ? '<BILLALLOCATIONS.LIST><NAME>' . $this->e($billRef) . '</NAME><BILLTYPE>' . $billType . '</BILLTYPE><AMOUNT>' . $signed . '</AMOUNT></BILLALLOCATIONS.LIST>'
            : '';

        return '<ALLLEDGERENTRIES.LIST><LEDGERNAME>' . $this->e($ledger) . '</LEDGERNAME>'
            . '<ISDEEMEDPOSITIVE>' . ($debit ? 'Yes' : 'No') . '</ISDEEMEDPOSITIVE>'
            . '<AMOUNT>' . $signed . '</AMOUNT>' . $bill . '</ALLLEDGERENTRIES.LIST>';
    }

    private function party($customer): string
    {
        $key = $customer?->id ?? 'cash';
        if (isset($this->parties[$key])) {
            return $this->parties[$key];
        }
        $name = trim((string) ($customer->name ?? 'Cash customer')) ?: 'Cash customer';
        if (isset($this->ledgers[$name])) {
            // Another customer (or a tax ledger) already has this name.
            $name .= ' (' . ($customer?->gstin ?: '#' . $key) . ')';
        }
        $this->parties[$key] = $name;
        $this->ledgers[$name] ??= [
            'name' => $name, 'parent' => 'Sundry Debtors', 'billwise' => true,
            'gstin' => $customer->gstin ?? null, 'state' => $customer->state?->name ?? null,
        ];

        return $name;
    }

    private function salesLedger(float $rate): string
    {
        $name = $rate > 0 ? 'Sales @ ' . rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '%' : 'Sales exempt or nil rated';

        return $this->ledger($name, 'Sales Accounts');
    }

    private function taxLedger(string $name): string
    {
        return $this->ledger($name, 'Duties & Taxes');
    }

    private function roundOff(): string
    {
        return $this->ledger('Round Off', 'Indirect Expenses');
    }

    private function ledger(string $name, string $parent): string
    {
        $this->ledgers[$name] ??= ['name' => $name, 'parent' => $parent, 'billwise' => false, 'gstin' => null, 'state' => null];

        return $name;
    }

    private function ledgerXml(array $l): string
    {
        return '<LEDGER NAME="' . $this->e($l['name']) . '" ACTION="Create">'
            . '<NAME.LIST><NAME>' . $this->e($l['name']) . '</NAME></NAME.LIST>'
            . '<PARENT>' . $this->e($l['parent']) . '</PARENT>'
            . ($l['billwise'] ? '<ISBILLWISEON>Yes</ISBILLWISEON>' : '')
            . ($l['gstin'] ? '<PARTYGSTIN>' . $this->e($l['gstin']) . '</PARTYGSTIN><GSTREGISTRATIONTYPE>Regular</GSTREGISTRATIONTYPE>' : '')
            . ($l['state'] ? '<LEDSTATENAME>' . $this->e($l['state']) . '</LEDSTATENAME>' : '')
            . '</LEDGER>';
    }

    private function e(?string $s): string
    {
        // XML 1.0 has no place for control characters (a tab pasted into a
        // note is fine; a vertical tab breaks the whole file).
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
