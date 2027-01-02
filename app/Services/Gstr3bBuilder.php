<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Carbon;

/**
 * The GSTR-3B figures for a period, computed from the books: outward supplies
 * (3.1(a)/(c), from the same build as GSTR-1 so the two returns agree), inward
 * reverse charge (3.1(d)), eligible ITC (4(A)(3) and 4(A)(5)) and the cash to
 * pay after set-off (6.1). One source for the web page, its PDF/CSV and the API.
 */
class Gstr3bBuilder
{
    /** How far back unused credit is replayed: older credit is taken as used. */
    private const ITC_CARRY_MONTHS = 60;

    /**
     * @param  array{igst: float, cgst: float, sgst: float}|null  $itcCarryIn
     *         Unused credit brought into the period. Null works it out by
     *         replaying the earlier periods (see itcCarryIn()).
     */
    public function build(Company $company, Carbon $from, Carbon $to, ?array $itcCarryIn = null): array
    {
        // 3.1(a) and 3.1(c) come from the same GSTR-1 build the GSTR-1
        // export uses, so the two returns always agree: issued, non-cancelled,
        // non-reverse-charge invoices; 0% lines are nil-rated and go to 3.1(c);
        // credit notes are netted in the period of their own date, by the
        // amounts printed on them. Outward reverse-charge supplies carry no
        // liability for the seller (they are reported in GSTR-1 Table 4B).
        $gstr1 = app(Gstr1Builder::class)->build($company, $from, $to);
        $s = $gstr1['summary'];
        // 3.1(a) also carries the tax on advances received for services
        // (GSTR-1 11A) less that on advances adjusted (11B), s.13(2) CGST Act.
        $outward = [
            'taxable' => round($s['taxable'] + (float) ($s['adv_taxable'] ?? 0), 2),
            'igst'    => round($s['igst'] + (float) ($s['adv_igst'] ?? 0), 2),
            'cgst'    => round($s['cgst'] + (float) ($s['adv_cgst'] ?? 0), 2),
            'sgst'    => round($s['sgst'] + (float) ($s['adv_sgst'] ?? 0), 2),
        ];
        $outwardNil = $s['nil'];
        // 3.1(e) non-GST supplies; compensation cess on 3.1(a) and 3.1(b).
        $outwardNonGst = round((float) ($s['non_gst'] ?? 0), 2);
        $outwardCess = round((float) ($s['cess'] ?? 0), 2);
        $outwardZeroCess = round((float) ($s['zero_cess'] ?? 0), 2);
        // 3.1(b) - zero rated: exports and supplies to SEZ. IGST paid on them
        // (to be refunded) is still a liability for this month's set-off.
        $outwardZero = ['taxable' => $s['zero_taxable'], 'igst' => $s['zero_igst']];
        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->whereBetween('invoice_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get(['id']);

        // 3.1(d) — INWARD supplies liable to reverse charge: purchase bills on
        // which YOU pay the tax (s.9(3)/(4)). Outward RCM sales ($rcm) belong in
        // GSTR-1 Table 4B, not here; they carry no 3B liability for the seller.
        $billsInPeriod = $company->purchaseBills()
            // The month a bill is booked in: its own date, or the later day it
            // was recorded when it arrived after its month was locked.
            ->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, bill_date)'), [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with('vendor:id,gstin')
            ->get();
        $rcmBills = $billsInPeriod->where('reverse_charge', true);
        // Table 5: purchases that carried no GST (nil rated, exempt, or from a
        // composition or unregistered supplier), inter-State and intra-State.
        $noTaxBills = $billsInPeriod->filter(fn ($b) => ! $b->reverse_charge && abs((float) $b->total_tax) < 0.005);
        $inwardExempt = [
            'inter' => round((float) $noTaxBills->where('is_interstate', true)->sum('subtotal'), 2),
            'intra' => round((float) $noTaxBills->where('is_interstate', false)->sum('subtotal'), 2),
        ];
        $rcm_inward = [
            'taxable' => round((float) $rcmBills->sum('subtotal'), 2),
            'igst'    => round((float) $rcmBills->sum('total_igst'), 2),
            'cgst'    => round((float) $rcmBills->sum('total_cgst'), 2),
            'sgst'    => round((float) $rcmBills->sum('total_sgst'), 2),
        ];

        // 4(A)(5) — ITC available: GST paid on expenses + cash memos in the period.
        // For sub-₹5cr regular dealers this is the bulk of their ITC claim.
        //
        // Two correctness guards here:
        //  1. whereNull('cash_memo_id') — every cash memo creates a linked
        //     expense row carrying the same GST (see CashMemoController::store).
        //     Cash memos are summed separately below with their exact
        //     CGST/SGST/IGST split, so counting the linked expense too would
        //     double-count that GST. Excluding them fixes the double count.
        //  2. where('itc_eligible', true) — GST on "blocked credit" purchases
        //     (motor vehicles, staff food/catering, personal-use items, etc.)
        //     is NOT claimable under CGST Act §17(5). Users flag those rows so
        //     the helper doesn't overstate ITC.
        //
        // Standalone expenses use the `is_interstate` flag set on each row:
        //   - intra-state (default): GST splits 50/50 into CGST + SGST per §9(1)
        //   - inter-state:           GST goes entirely to IGST per IGST Act §5(1)
        $expensesInPeriod = $company->expenses()
            ->whereNull('cash_memo_id')
            ->whereNull('purchase_bill_id')   // mirrored bills are summed below with their exact heads
            ->where('itc_eligible', true)
            ->whereBetween('entry_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get(['gst_amount', 'is_interstate', 'entry_date', 'created_at']);
        // Recorded after the s.16(4) limit for its date: the return it falls in
        // was filed long ago and no return can take the credit now.
        [$lateExpenses, $expensesInPeriod] = $expensesInPeriod->partition(fn ($e) => \App\Models\PurchaseBill::recordedTooLateForItc($e->entry_date, $e->created_at));

        $intraExpenseGst = round((float) $expensesInPeriod->where('is_interstate', false)->sum('gst_amount'), 2);
        $interExpenseGst = round((float) $expensesInPeriod->where('is_interstate', true)->sum('gst_amount'), 2);
        // Intra-state GST paid is split so CGST + SGST add back to exactly what
        // was paid: rounding each half claimed 4.51 + 4.51 on ₹9.01.
        $expenseCgst = round($intraExpenseGst / 2, 2);
        $expenseSgst = round($intraExpenseGst - $expenseCgst, 2);

        $cashMemos = $company->cashMemos()
            ->whereBetween('memo_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get();
        // Only ITC-eligible memos feed the claim; all memos still count for the
        // memo tally below. One recorded after the s.16(4) limit for its date
        // is left out, like a late expense above.
        [$lateMemos, $eligibleMemos] = $cashMemos->where('itc_eligible', true)
            ->partition(fn ($m) => \App\Models\PurchaseBill::recordedTooLateForItc($m->memo_date, $m->created_at));

        // Purchase bills: GST charged by the vendor, and GST you paid yourself
        // under reverse charge, are both creditable when the bill is eligible.
        // Except s.16(4): credit on an invoice can be taken only in a return
        // for a period ending by 31 October after the invoice's financial
        // year. A bill booked later (found in a drawer, entered after its
        // month was locked) stays in the books but out of the claim.
        [$timeBarredBills, $eligibleBills] = $billsInPeriod->where('itc_eligible', true)
            ->partition(fn ($bill) => $bill->isItcTimeBarred($to));
        $itcTimeBarred = $this->heads($timeBarredBills) + ['count' => $timeBarredBills->count() + $lateExpenses->count() + $lateMemos->count()];
        $lateIntra = round((float) $lateExpenses->where('is_interstate', false)->sum('gst_amount'), 2);
        $itcTimeBarred['igst'] = round($itcTimeBarred['igst'] + (float) $lateMemos->sum('total_igst') + (float) $lateExpenses->where('is_interstate', true)->sum('gst_amount'), 2);
        $itcTimeBarred['cgst'] = round($itcTimeBarred['cgst'] + (float) $lateMemos->sum('total_cgst') + round($lateIntra / 2, 2), 2);
        $itcTimeBarred['sgst'] = round($itcTimeBarred['sgst'] + (float) $lateMemos->sum('total_sgst') + $lateIntra - round($lateIntra / 2, 2), 2);
        $itcTimeBarred['total'] = round($itcTimeBarred['igst'] + $itcTimeBarred['cgst'] + $itcTimeBarred['sgst'], 2);

        // Rule 37: credit on supplier invoices not paid within 180 days is
        // reversed (4(B)(2)) and re-claimed once paid (part of 4(A)(5)).
        $rule37 = $this->rule37($company, $from, $to);
        $itcReversed = $rule37['reversed'];
        $itcReclaimed = $rule37['reclaimed'];

        $billHeads = $this->heads($eligibleBills);
        // Table 4(A): all credit available this period.
        $itcAvailable = [
            'igst' => round((float) $eligibleMemos->sum('total_igst') + $billHeads['igst'] + $interExpenseGst + $itcReclaimed['igst'], 2),
            'cgst' => round((float) $eligibleMemos->sum('total_cgst') + $billHeads['cgst'] + $expenseCgst + $itcReclaimed['cgst'], 2),
            'sgst' => round((float) $eligibleMemos->sum('total_sgst') + $billHeads['sgst'] + $expenseSgst + $itcReclaimed['sgst'], 2),
        ];
        // Table 4(B)(1): Rule 42 reversal of common credit. Worked out every
        // period and shown; it comes off the credit only once the business
        // accepts it for the period (stored, so later edits do not move it).
        $rule42 = app(Rule42Reversal::class)->forPeriod($company, $from, $to, $s);
        $itcReversed42 = $rule42['accepted'] ?? ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        // Rule 43: the exempt share of this period's slice of credit on
        // common capital goods. Also 4(B)(1), also only once accepted.
        $rule43 = app(Rule43Reversal::class)->forPeriod($company, $from, $to, (float) $rule42['ratio'], $rule42['turnover']);
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $itcReversed42[$head] = round($itcReversed42[$head] + (float) ($rule43['accepted'][$head] ?? 0), 2);
        }
        $itcReversedAll = [];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $itcReversedAll[$head] = round($itcReversed[$head] + $itcReversed42[$head], 2);
        }
        // Imports (4(A)(1), (2)), ISD (4(A)(4)) and the supplier's credit and
        // debit notes booked in the period (s.34). See inwardParts().
        $parts = $this->inwardParts($company, $from, $to, $eligibleBills);
        $itcReversedNotes = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $itcAvailable[$head] = round($itcAvailable[$head] + $parts['notes_net'][$head], 2);
            // A credit note larger than the rest of the head's 4(A)(5) credit
            // cannot make 4(A)(5) negative: the excess is reported as a
            // reversal in 4(B)(2), as the portal's auto-drafted GSTR-3B does.
            $other = $itcAvailable[$head] - $parts['rcm'][$head] - $parts['import_goods'][$head]
                - $parts['import_services'][$head] - $parts['isd'][$head];
            if ($other < -0.004) {
                $itcReversedNotes[$head] = round(-$other, 2);
                $itcAvailable[$head] = round($itcAvailable[$head] + $itcReversedNotes[$head], 2);
                $itcReversedAll[$head] = round($itcReversedAll[$head] + $itcReversedNotes[$head], 2);
            }
        }
        // Table 4(C): net credit, 4(A) less 4(B). It can go below nil in a
        // head when a reversal is larger than the month's credit.
        $itc = [];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $itc[$head] = round($itcAvailable[$head] - $itcReversedAll[$head], 2);
        }
        $itc['total'] = round($itc['igst'] + $itc['cgst'] + $itc['sgst'], 2);
        // Of which: credit of the tax paid under reverse charge - GSTR-3B
        // reports it on its own row, 4(A)(3); imports on 4(A)(1) and (2), ISD
        // on 4(A)(4); the rest is 4(A)(5).
        $itcRcm = $parts['rcm'];
        $itcOther = [];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $itcOther[$head] = round($itcAvailable[$head] - $itcRcm[$head] - $parts['import_goods'][$head]
                - $parts['import_services'][$head] - $parts['isd'][$head], 2);
        }

        // Credit taken on purchases from suppliers with no GSTIN: they can never
        // appear in GSTR-2B, so it will not match on the portal. Not removed
        // (the user may have a GSTIN we were not told about) - flagged.
        $noGstinBills = $eligibleBills->where('reverse_charge', false)
            // An import has no GSTIN by nature: its credit is on the bill of entry.
            ->filter(fn ($b) => empty($b->vendor?->gstin) && $b->isRegularType());
        $noGstinMemos = $eligibleMemos->filter(fn ($m) => empty(trim((string) $m->seller_gstin)));
        $itcNoGstin = round((float) $noGstinBills->sum('total_tax') + (float) $noGstinMemos->sum('total_cgst')
            + (float) $noGstinMemos->sum('total_sgst') + (float) $noGstinMemos->sum('total_igst'), 2);

        // 6.1 — cash payable after set-off in the legal order (s.49(5), Rule
        // 88A): IGST credit first against IGST, then CGST/SGST; CGST and SGST
        // credit against their own head, then IGST; never across each other.
        // Netting each head alone showed ₹18,000 payable on CGST 9k + SGST 9k
        // while ₹18,000 of IGST credit sat unused.
        $liability = [
            'igst' => round($outward['igst'] + $outwardZero['igst'], 2),
            'cgst' => $outward['cgst'],
            'sgst' => $outward['sgst'],
        ];
        // Negative liability: where a period's credit notes exceed its sales in
        // a head, the excess is not lost; it comes off the next periods' tax,
        // as the portal's negative liability statement does. Without it a year
        // of returns paid more than the year's net output tax. 'liability'
        // stays the period's own tax (3.1(a) + (b)); 'payable' is after the
        // carry, and is what the set-off works on.
        $carryIn = $this->negativeCarryIn($company, $from, $to);
        $payable = [];
        $carryOut = [];
        foreach ($liability as $head => $v) {
            $payable[$head] = round($v + $carryIn[$head], 2);
            $carryOut[$head] = min(0.0, $payable[$head]);
        }
        // Credit left unused in earlier periods stays in the electronic credit
        // ledger (s.49(2)) and is used before cash. It is not part of this
        // period's Table 4, only of the set-off. Without it a month with sales
        // and no purchases showed the full tax as cash while last month's
        // unused credit was shown as "available next month" and then lost.
        $itcCarryIn ??= $this->itcCarryIn($company, $from, $to);
        $setOff = $this->settleNet($payable, $itc, $itcCarryIn);
        $netCash = $setOff['cash'];
        $itcCarried = $setOff['carried'];
        // Reverse-charge tax on inward supplies (3.1(d)) must be paid in cash -
        // input credit cannot be used against it (s.49(4) read with the GSTR-3B
        // instructions). Add it on top of the outward set-off.
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $netCash[$head] = round($netCash[$head] + $rcm_inward[$head], 2);
        }
        $netCash['total'] = round($netCash['igst'] + $netCash['cgst'] + $netCash['sgst'], 2);

        // Since 1 Jan 2022 (s.16(2)(aa)) credit on a supplier's invoice can be
        // taken only once it appears in GSTR-2B. The figures above are from the
        // books; when the 2B for the period has been uploaded, say how much of
        // that credit 2B confirms, so nobody copies a books figure the portal
        // will not accept. The books figures themselves are not changed.
        $itc2b = $this->checkAgainst2b($company, $from, $to, $eligibleBills, $itcRcm, $expenseCgst, $expenseSgst, $interExpenseGst, $eligibleMemos, $payable, $rcm_inward, $itcReversedAll, $itcReclaimed, $parts, $itcReversedNotes);

        return [
            'negative_carry_in' => $carryIn,
            'negative_carry_out' => $carryOut,
            'payable' => $payable,
            'itc_2b' => $itc2b,
            'itc_carry_in' => [
                'igst' => round((float) ($itcCarryIn['igst'] ?? 0), 2),
                'cgst' => round((float) ($itcCarryIn['cgst'] ?? 0), 2),
                'sgst' => round((float) ($itcCarryIn['sgst'] ?? 0), 2),
                'total' => round((float) ($itcCarryIn['igst'] ?? 0) + (float) ($itcCarryIn['cgst'] ?? 0) + (float) ($itcCarryIn['sgst'] ?? 0), 2),
            ],
            'itc_carried' => $itcCarried,
            'itc_used' => $setOff['used'],
            // Which credit paid which tax, from the same set-off as the cash
            // above (it includes a net credit below nil, see settleNet()).
            'set_off_matrix' => $setOff['matrix'],
            'itc_rcm' => $itcRcm,
            // 4(A)(1) import of goods (IGST on bills of entry), 4(A)(2) import
            // of services (reverse charge, s.5(3) IGST Act), 4(A)(4) ISD.
            'itc_import_goods' => $parts['import_goods'],
            'itc_import_services' => $parts['import_services'],
            'itc_isd' => $parts['isd'],
            // The supplier's credit and debit notes booked in the period, net in
            // 4(A)(5); a credit note larger than the rest of 4(A)(5) goes to
            // 4(B)(2) (itc_reversed_notes). Debit notes past s.16(4) are left out.
            'itc_supplier_notes' => $parts['notes'],
            'itc_reversed_notes' => $itcReversedNotes + ['total' => round(array_sum($itcReversedNotes), 2)],
            'itc_other' => $itcOther,
            // 4(B)(2): Rule 37 reversal; and the credit re-claimed under Rule 37
            // on bills paid late, already part of 4(A)(5) above.
            'itc_reversed' => $itcReversed + ['total' => round($itcReversed['igst'] + $itcReversed['cgst'] + $itcReversed['sgst'], 2)],
            'itc_reclaimed' => $itcReclaimed + ['total' => round($itcReclaimed['igst'] + $itcReclaimed['cgst'] + $itcReclaimed['sgst'], 2)],
            'itc_rule37_bills' => $rule37['bills'],
            // Credit on bills booked in the period but past the s.16(4) limit:
            // not part of 4(A), shown so it is not claimed by hand.
            'itc_time_barred' => $itcTimeBarred,
            'itc_no_gstin' => $itcNoGstin,
            'inward_exempt' => $inwardExempt,
            'outward' => $outward,
            'outward_nil' => $outwardNil,
            'outward_exempt' => round((float) ($s['exempt'] ?? 0), 2),
            'outward_non_gst' => $outwardNonGst,
            // Compensation cess: liability on 3.1(a) and (b). The books record
            // no cess on purchases, so there is no cess credit to set off and
            // all of it is paid in cash.
            'outward_cess' => $outwardCess,
            'outward_zero_cess' => $outwardZeroCess,
            'cess_cash' => round($outwardCess + $outwardZeroCess, 2),
            // 4(B)(1): Rule 42 working, and the reversal accepted for the period.
            'rule42' => $rule42,
            'rule43' => $rule43,
            'itc_reversed_rule42' => $itcReversed42 + ['total' => round($itcReversed42['igst'] + $itcReversed42['cgst'] + $itcReversed42['sgst'], 2)],
            // The Rule 43 part of the row above, for GSTR-9 Table 7D.
            'itc_reversed_rule43' => array_map(fn ($h) => round((float) ($rule43['accepted'][$h] ?? 0), 2), ['igst' => 'igst', 'cgst' => 'cgst', 'sgst' => 'sgst']),
            'outward_zero' => $outwardZero,
            'liability' => $liability,
            'rcm_inward' => $rcm_inward,
            'purchaseBillCount' => $billsInPeriod->count(),
            'itc' => $itc,
            'netCash' => $netCash,
            'invoiceCount' => $invoices->count(),
            'creditNoteCount' => $gstr1['summary']['credit_notes'],
            // Standalone expenses only — cash-memo-linked rows are tallied as
            // cash memos below, so they'd otherwise be counted twice.
            'expenseCount' => $company->expenses()->whereNull('cash_memo_id')->whereNull('purchase_bill_id')->whereBetween('entry_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->count(),
            'cashMemoCount' => $cashMemos->count(),
        ];
    }

    /**
     * Unused input credit brought into the period: each earlier period's own
     * credit plus what it brought in, less what its set-off used, period by
     * period from the first one with any document (months, or quarters for a
     * QRMP return, as negativeCarryIn()). Replays at most ITC_CARRY_MONTHS.
     *
     * The app cannot see the portal's credit ledger, so this assumes each
     * earlier return used credit the way this page showed. Cached per period
     * against a fingerprint of the documents, so a change anywhere in the
     * books recomputes it.
     *
     * @return array{igst: float, cgst: float, sgst: float}
     */
    private function itcCarryIn(Company $company, Carbon $from, Carbon $to): array
    {
        $zero = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        $quarterly = $to->gt($from->copy()->endOfMonth());

        $first = $this->firstBookDate($company);
        if (! $first || $first->gte($from)) {
            return $zero;
        }
        $earliest = $from->copy()->subMonthsNoOverflow(self::ITC_CARRY_MONTHS)->startOfMonth();
        $start = \App\Support\ReturnPeriod::for($first->max($earliest), $quarterly)->start->copy();

        $key = 'gstr3b-itc-carry:' . $company->id . ':' . ($quarterly ? 'q' : 'm') . ':' . $from->toDateString()
            . ':' . $this->booksFingerprint($company);

        $replay = function () use ($company, $from, $start, $quarterly, $zero) {
            $carry = $zero;
            for ($p = $start; $p->lt($from); $p = $p->copy()->addMonthsNoOverflow($quarterly ? 3 : 1)) {
                $period = \App\Support\ReturnPeriod::for($p, $quarterly);
                $carried = $this->build($company, $period->start->copy(), $period->end->copy()->endOfDay(), $carry)['itc_carried'];
                $carry = ['igst' => (float) $carried['igst'], 'cgst' => (float) $carried['cgst'], 'sgst' => (float) $carried['sgst']];
            }

            return $carry;
        };

        // The cache only saves time: if it cannot be reached, work it out.
        try {
            return \Illuminate\Support\Facades\Cache::remember($key, now()->addDays(7), $replay);
        } catch (\Throwable $e) {
            report($e);

            return $replay();
        }
    }

    /** Date of the company's earliest document that can carry GST either way. */
    private function firstBookDate(Company $company): ?Carbon
    {
        $dates = array_filter([
            $company->invoices()->whereIn('status', ['final', 'partially_paid', 'paid'])->min('invoice_date'),
            $company->purchaseBills()->min(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, bill_date)')),
            $company->expenses()->min('entry_date'),
            $company->cashMemos()->min('memo_date'),
            \App\Models\CreditNote::where('company_id', $company->id)->min('credit_note_date'),
            \App\Models\SupplierNote::available() ? \App\Models\SupplierNote::where('company_id', $company->id)->min(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, note_date)')) : null,
        ]);

        return $dates ? Carbon::parse(min(array_map(fn ($d) => Carbon::parse($d)->toDateString(), $dates)))->startOfDay() : null;
    }

    /** Changes whenever a document that feeds GSTR-3B is added, edited or removed. */
    private function booksFingerprint(Company $company): string
    {
        $parts = [];
        foreach ([
            $company->invoices(), $company->purchaseBills(), $company->expenses(), $company->cashMemos(),
            \App\Models\CreditNote::where('company_id', $company->id),
            \App\Models\PurchasePayment::where('company_id', $company->id),
            ...(\App\Models\SupplierNote::available() ? [\App\Models\SupplierNote::where('company_id', $company->id)] : []),
            // Advances, amendments and what is marked filed (which moves late
            // documents to a later return) change 3.1 too.
            ...(CustomerAdvances::available() ? [\App\Models\CustomerAdvance::where('company_id', $company->id), \App\Models\AdvanceAdjustment::where('company_id', $company->id)] : []),
            ...(CustomerAdvances::refundsAvailable() ? [\App\Models\AdvanceRefund::where('company_id', $company->id)] : []),
            ...(Gstr1Amendments::available() ? [\App\Models\Gstr1Amendment::where('company_id', $company->id)] : []),
            \App\Models\GstReturnFiling::where('company_id', $company->id),
            ...(\App\Models\GstItcReversal::available() ? [\App\Models\GstItcReversal::where('company_id', $company->id)] : []),
        ] as $query) {
            $row = $query->toBase()->selectRaw('COUNT(*) as c, MAX(updated_at) as u, MAX(id) as i')->first();
            $parts[] = ($row->c ?? 0) . '/' . ($row->u ?? '') . '/' . ($row->i ?? '');
        }

        return md5(implode('|', $parts));
    }

    /**
     * Negative output liability carried into the period from earlier ones,
     * per head (zero or negative). Each period's net output tax is the same
     * figure 3.1(a)/(b) use: its issued (non reverse-charge) invoices' tax,
     * less the tax on credit notes, plus tax on advances received less that on
     * advances adjusted or refunded, plus the change made by amendments; late
     * documents count in the return that reports them. What a period leaves negative
     * is set against the following periods until used up. Periods follow the
     * return being prepared: months, or quarters for a QRMP return (a quarter
     * nets its own months before anything carries).
     *
     * @return array{igst: float, cgst: float, sgst: float}
     */
    private function negativeCarryIn(Company $company, Carbon $from, Carbon $to): array
    {
        $quarterly = $to->gt($from->copy()->endOfMonth());
        $key = fn ($date) => $quarterly
            ? $date->format('Y') . '-Q' . (int) ceil($date->month / 3)
            : $date->format('Y-m');
        $byMonth = [];
        $add = function (string $period, $doc, int $sign, string $prefix = '') use (&$byMonth) {
            $byMonth[$period] ??= ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
            foreach (['igst', 'cgst', 'sgst'] as $head) {
                $byMonth[$period][$head] += $sign * (float) data_get($doc, $prefix . $head);
            }
        };
        // The return that reports a document: its own month's, or a later one
        // when that was already filed (Gstr1LateDocuments).
        $lateDocs = app(Gstr1LateDocuments::class);
        $filings = $lateDocs->filings($company, $to);
        $reported = fn (Carbon $date, ?Carbon $issuedAt) => $filings->isEmpty() ? $date
            : Carbon::createFromFormat('!Y-m', $lateDocs->reportMonth($date, $issuedAt, $filings));
        // A cancelled invoice later amended to nil was in the return filed for
        // its month; the amendment takes it off in its own.
        $amended = Gstr1Amendments::available()
            ? \App\Models\Gstr1Amendment::where('company_id', $company->id)->get() : collect();
        $nilled = $amended->filter(fn ($a) => $a->isNil() && ! $a->credit_note_id)->pluck('invoice_id')->all();
        $company->invoices()
            ->where(fn ($q) => $q->whereIn('status', ['final', 'partially_paid', 'paid'])
                ->when($nilled, fn ($w) => $w->orWhereIn('id', $nilled)))
            ->where('reverse_charge', false)
            ->whereDate('invoice_date', '<', $from->toDateString())
            ->get(['invoice_date', 'finalized_at', 'total_igst', 'total_cgst', 'total_sgst'])
            ->each(function ($inv) use ($add, $key, $reported, $from) {
                $on = $reported($inv->invoice_date, $inv->finalized_at);
                if ($on->lt($from)) {
                    $add($key($on), $inv, 1, 'total_');
                }
            });
        \App\Models\CreditNote::query()
            ->where('credit_notes.company_id', $company->id)
            ->whereDate('credit_note_date', '<', $from->toDateString())
            ->whereHas('invoice', fn ($q) => $q->where('reverse_charge', false))
            ->get(['credit_note_date', 'created_at', 'total_igst', 'total_cgst', 'total_sgst'])
            ->each(function ($cn) use ($add, $key, $reported, $from) {
                $on = $reported($cn->credit_note_date, $cn->created_at);
                if ($on->lt($from)) {
                    $add($key($on), $cn, -1, 'total_');
                }
            });
        foreach (app(CustomerAdvances::class)->taxMovements($company, $from) as [$date, $doc, $sign]) {
            $add($key($date), $doc, $sign);
        }
        foreach ($amended->filter(fn ($a) => $a->amended_on->lt($from)) as $a) {
            $sign = ($a->original['doc'] ?? '') === 'credit_note' ? -1 : 1;
            foreach ([[$a->original, -$sign], [$a->revised, $sign]] as [$doc, $s]) {
                if (! ($doc['reverse_charge'] ?? false)) {
                    foreach ($doc['rows'] ?? [] as $row) {
                        $add($key($a->amended_on), $row, $s);
                    }
                }
            }
        }
        ksort($byMonth);

        $carry = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        foreach ($byMonth as $net) {
            foreach ($carry as $head => $c) {
                $carry[$head] = min(0.0, round($net[$head] + $c, 2));
            }
        }

        return $carry;
    }

    /**
     * The books' input credit checked against the GSTR-2B uploaded up to the
     * period. Null when no 2B has been uploaded for any month of the period.
     *
     * A supplier invoice is confirmed in the return for the later of the
     * month it is booked in and the first uploaded 2B that shows it. So a
     * bill booked late is confirmed by the 2B of its own month, and a bill
     * held because the supplier filed late is confirmed in the return of the
     * month it reaches 2B. Each bill is confirmed in one return only.
     *
     * - in_2b:      supplier invoices (not reverse charge) confirmed in this
     *               return. For a document whose 2B amounts differ, the lower
     *               of the two per tax head, since the portal allows no more
     *               than 2B shows. Of which held_earlier: bills booked in an
     *               earlier return, held there, that reached this period's 2B.
     * - not_available: in 2B, but 2B marks the credit not available (itcavl
     *               N, s.16(2)(aa) / Rule 36(4)): it cannot be claimed.
     * - not_in_2b:  supplier invoices in the books that no 2B up to this
     *               period shows yet (supplier has not filed): hold until it
     *               appears.
     * - rcm:        tax you paid under reverse charge; not in 2B, claimable.
     * - unchecked:  GST on expenses and cash memos, which carry no supplier
     *               invoice number to look up; check them on the portal.
     * - missing:    in 2B but not recorded in the books (credit not taken).
     * - cash_if_2b_only: cash payable if only in_2b + rcm credit is claimed,
     *               with this period's Rule 37 reversal and re-claim.
     *
     * @return array<string, mixed>|null
     */
    private function checkAgainst2b(Company $company, Carbon $from, Carbon $to, $eligibleBills, array $itcRcm,
        float $expenseCgst, float $expenseSgst, float $interExpenseGst, $eligibleMemos, array $liability, array $rcmInward,
        array $reversed, array $reclaimed, array $parts = [], array $notesReversed = []): ?array
    {
        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $matcher = app(Gstr2bMatcher::class);
        $uploaded = [];
        $missing = ['count' => 0, 'tax' => 0.0];
        foreach ($months as $period) {
            $match = $matcher->match($company, $period);
            if (! $match['summary']['uploaded']) {
                continue;
            }
            $uploaded[] = $period;
            $missing['count'] += count($match['missing']);
            $missing['tax'] = round($missing['tax'] + $match['summary']['tax']['missing'], 2);
        }
        if (! $uploaded) {
            return null;
        }

        // Every invoice in the 2Bs uploaded up to the end of this period, by
        // the matcher's key, earliest 2B first. A bill can be up to two years
        // old when it turns up (the matcher's own window).
        $since = $from->copy()->startOfMonth()->subMonths(24);
        $index = [];
        \App\Models\Gstr2bEntry::where('company_id', $company->id)->where('kind', 'invoice')
            ->whereBetween('period', [$since->format('Y-m'), end($months)])
            ->orderBy('period')->orderBy('id')
            ->get()
            ->each(function ($entry) use (&$index, $matcher) {
                $index[$matcher->key((string) $entry->supplier_gstin, (string) $entry->document_number)][] = $entry;
                // An amended number still means the bill booked under the old one.
                if ($entry->is_amendment && $entry->original_number && $entry->original_number !== $entry->document_number) {
                    $index[$matcher->key((string) $entry->supplier_gstin, (string) $entry->original_number)][] = $entry;
                }
            });
        // The first 2B showing this bill: none before the bill's own month,
        // since suppliers reuse invoice numbers from one year to the next.
        $first2b = function ($bill) use ($index, $matcher) {
            if (! $bill->vendor?->gstin) {
                return null;
            }
            foreach ($index[$matcher->key($bill->vendor->gstin, $bill->bill_number)] ?? [] as $entry) {
                if ($entry->period >= $bill->bill_date->format('Y-m')
                    && (Gstr2bMatcher::sameYear($entry->document_date, $bill->bill_date) || ($entry->original_date && Gstr2bMatcher::sameYear($entry->original_date, $bill->bill_date)))) {
                    return $entry;
                }
            }

            return null;
        };
        // The amounts as last amended by the supplier, in the 2Bs up to now.
        $latest = function ($bill, $entry) use ($index, $matcher) {
            foreach ($index[$matcher->key($bill->vendor->gstin, $bill->bill_number)] ?? [] as $later) {
                if ($later->id !== $entry->id && $later->period >= $entry->period && $matcher->isOriginalOf($entry, $later)) {
                    $entry = $later;
                }
            }

            return $entry;
        };

        $zero = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        $in2b = $zero;
        $heldEarlier = $zero;
        $notAvailable = $zero;
        $notIn2b = $zero;
        $add = function (array &$sum, $bill, $entry = null): void {
            foreach (['igst', 'cgst', 'sgst'] as $head) {
                $books = (float) $bill->{'total_' . $head};
                $sum[$head] = round($sum[$head] + ($entry ? min($books, (float) $entry->{$head}) : $books), 2);
            }
        };

        // Bills booked in this period: confirmed by any 2B up to it.
        // Supplier tax invoices only: imports and ISD invoices sit in other
        // sections of 2B (IMPG, ISD) that are not matched here.
        foreach ($eligibleBills->where('reverse_charge', false)->filter(fn ($b) => $b->isRegularType()) as $bill) {
            $entry = $first2b($bill);
            $entry = $entry ? $latest($bill, $entry) : null;
            if (! $entry) {
                $add($notIn2b, $bill);
            } elseif (! $entry->itc_available) {
                $add($notAvailable, $bill);
            } else {
                $add($in2b, $bill, $entry);
            }
        }

        // Bills booked in an earlier return and held there, which first show
        // up in this period's 2B: their credit is confirmed now. Only while
        // within the s.16(4) limit for this return; after it, never.
        $earlier = $company->purchaseBills()->with('vendor:id,gstin')
            ->where('itc_eligible', true)->where('reverse_charge', false)
            ->whereDate('bill_date', '>=', $since->toDateString())
            ->where(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, bill_date)'), '<', $from->copy()->startOfDay())
            ->get();
        foreach ($earlier as $bill) {
            $entry = $first2b($bill);
            if (! $entry || ! in_array($entry->period, $months, true) || $bill->isItcTimeBarred($to) || ! $bill->isRegularType()) {
                continue;
            }
            $entry = $latest($bill, $entry);
            if (! $entry->itc_available) {
                $add($notAvailable, $bill);
            } else {
                $add($in2b, $bill, $entry);
                $add($heldEarlier, $bill, $entry);
            }
        }

        $unchecked = [
            'igst' => round((float) $eligibleMemos->sum('total_igst') + $interExpenseGst, 2),
            'cgst' => round((float) $eligibleMemos->sum('total_cgst') + $expenseCgst, 2),
            'sgst' => round((float) $eligibleMemos->sum('total_sgst') + $expenseSgst, 2),
        ];
        $sum = fn (array $a) => round($a['igst'] + $a['cgst'] + $a['sgst'], 2);

        // Imports of goods and ISD credit: in 2B sections not read here, so
        // checked on the portal like expenses. Import of services is reverse
        // charge, claimable without 2B like 4(A)(3). The supplier's credit
        // notes always come off; a debit note counts once 2B shows it.
        $notes = $parts['notes'] ?? null;
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $unchecked[$head] = round($unchecked[$head] + (float) ($parts['import_goods'][$head] ?? 0) + (float) ($parts['isd'][$head] ?? 0), 2);
        }

        $confirmed = [];
        $confirmedNet = [];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $confirmed[$head] = round($in2b[$head] + (float) $itcRcm[$head] + (float) ($parts['import_services'][$head] ?? 0), 2);
            $confirmedNet[$head] = round($confirmed[$head] + $reclaimed[$head] - $reversed[$head]
                - (float) ($notes['credit'][$head] ?? 0) + (float) ($notesReversed[$head] ?? 0) + (float) ($notes['debit_in_2b'][$head] ?? 0), 2);
        }
        // Without credit brought forward: the books carry includes credit
        // claimed from the books before 2B confirmed it, so adding it here
        // would count that credit twice. The page says so when a carry exists.
        $settled = $this->settleNet($liability, $confirmedNet);
        $cash = $settled['cash'];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            $cash[$head] = round($cash[$head] + (float) $rcmInward[$head], 2);
        }
        $cash['total'] = $sum($cash);

        return [
            'months' => $months,
            'uploaded' => $uploaded,
            'not_uploaded' => array_values(array_diff($months, $uploaded)),
            'in_2b' => $in2b + ['total' => $sum($in2b)],
            'held_earlier' => $heldEarlier + ['total' => $sum($heldEarlier)],
            'not_available' => $notAvailable + ['total' => $sum($notAvailable)],
            'not_in_2b' => $notIn2b + ['total' => $sum($notIn2b)],
            'rcm' => $itcRcm + ['total' => $sum($itcRcm)],
            'import_services' => ($parts['import_services'] ?? ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0]) + ['total' => $sum($parts['import_services'] ?? ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0])],
            'unchecked' => $unchecked + ['total' => $sum($unchecked)],
            'missing' => $missing,
            'confirmed' => $confirmed + ['total' => $sum($confirmed)],
            'cash_if_2b_only' => $cash,
        ];
    }

    /**
     * The parts of Table 4(A) other than 4(A)(5), from the period's eligible
     * (not time-barred) purchase invoices, and the supplier's credit and
     * debit notes booked in the period.
     *
     *  - rcm:             4(A)(3), reverse charge on supplies in India.
     *  - import_goods:    4(A)(1), IGST paid at customs on a bill of entry.
     *  - import_services: 4(A)(2), reverse charge under s.5(3) IGST Act.
     *  - isd:             4(A)(4), credit passed on by an ISD.
     *  - notes:           the supplier's notes (s.34). A credit note reduces
     *                     the credit in the month it is booked, only where
     *                     credit was taken on the invoice; a debit note adds
     *                     to it unless past the s.16(4) limit counted from
     *                     its own date (time_barred). Both are netted in
     *                     4(A)(5), the way the portal's auto-drafted GSTR-3B
     *                     nets the credit notes in GSTR-2B.
     *  - notes_net:       debit less credit, per head.
     *
     * Bills saved before invoice types existed are all supplier invoices,
     * and a company with no notes gets nil for every part, so existing
     * figures do not move.
     */
    public function inwardParts(Company $company, Carbon $from, Carbon $to, $eligibleBills): array
    {
        $type = fn ($b) => $b->bill_type ?: \App\Models\PurchaseBill::TYPE_REGULAR;
        $parts = [
            'rcm' => $this->heads($eligibleBills->filter(fn ($b) => $b->reverse_charge && $type($b) !== \App\Models\PurchaseBill::TYPE_IMPORT_SERVICES)),
            'import_goods' => $this->heads($eligibleBills->filter(fn ($b) => ! $b->reverse_charge && $type($b) === \App\Models\PurchaseBill::TYPE_IMPORT_GOODS)),
            'import_services' => $this->heads($eligibleBills->filter(fn ($b) => $b->reverse_charge && $type($b) === \App\Models\PurchaseBill::TYPE_IMPORT_SERVICES)),
            'isd' => $this->heads($eligibleBills->filter(fn ($b) => ! $b->reverse_charge && $type($b) === \App\Models\PurchaseBill::TYPE_ISD)),
        ];

        $zero = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        $credit = $debit = $debitIn2b = $barred = $zero;
        $count = ['credit' => 0, 'debit' => 0];
        if (\App\Models\SupplierNote::available()) {
            $notes = \App\Models\SupplierNote::where('company_id', $company->id)
                ->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, note_date)'), [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->with('purchaseBill.vendor:id,gstin')
                ->orderBy('id')
                ->get();
            // Debit notes the uploaded GSTR-2B shows, by the matcher's key.
            $in2b = [];
            if ($notes->contains(fn ($n) => ! $n->isCredit())) {
                $matcher = app(Gstr2bMatcher::class);
                \App\Models\Gstr2bEntry::where('company_id', $company->id)->where('kind', 'debit_note')
                    ->whereBetween('period', [$from->copy()->subMonths(24)->format('Y-m'), $to->format('Y-m')])
                    ->get(['supplier_gstin', 'document_number'])
                    ->each(function ($e) use (&$in2b, $matcher) {
                        $in2b[$matcher->key((string) $e->supplier_gstin, (string) $e->document_number)] = true;
                    });
            }
            foreach ($notes as $note) {
                $bill = $note->purchaseBill;
                $heads = ['igst' => (float) $note->total_igst, 'cgst' => (float) $note->total_cgst, 'sgst' => (float) $note->total_sgst];
                if (! $note->movesItc($to)) {
                    if (! $note->isCredit() && $bill?->itc_eligible && $note->isItcTimeBarred($to)) {
                        foreach ($heads as $h => $v) {
                            $barred[$h] = round($barred[$h] + $v, 2);
                        }
                    }

                    continue;
                }
                $count[$note->kind]++;
                foreach ($heads as $h => $v) {
                    if ($note->isCredit()) {
                        $credit[$h] = round($credit[$h] + $v, 2);
                    } else {
                        $debit[$h] = round($debit[$h] + $v, 2);
                    }
                }
                if (! $note->isCredit() && $bill?->vendor?->gstin
                    && isset($in2b[app(Gstr2bMatcher::class)->key($bill->vendor->gstin, $note->note_number)])) {
                    foreach ($heads as $h => $v) {
                        $debitIn2b[$h] = round($debitIn2b[$h] + $v, 2);
                    }
                }
            }
        }
        $total = fn (array $a) => round($a['igst'] + $a['cgst'] + $a['sgst'], 2);
        $parts['notes'] = [
            'credit' => $credit + ['total' => $total($credit), 'count' => $count['credit']],
            'debit' => $debit + ['total' => $total($debit), 'count' => $count['debit']],
            'debit_in_2b' => $debitIn2b + ['total' => $total($debitIn2b)],
            'time_barred' => $barred + ['total' => $total($barred)],
        ];
        $parts['notes_net'] = [];
        foreach (['igst', 'cgst', 'sgst'] as $h) {
            $parts['notes_net'][$h] = round($debit[$h] - $credit[$h], 2);
        }

        return $parts;
    }

    /** IGST, CGST and SGST summed over purchase bills, to the paisa. */
    private function heads($bills): array
    {
        return [
            'igst' => round((float) $bills->sum('total_igst'), 2),
            'cgst' => round((float) $bills->sum('total_cgst'), 2),
            'sgst' => round((float) $bills->sum('total_sgst'), 2),
        ];
    }

    /**
     * Rule 37 read with the second proviso to s.16(2): credit taken on a
     * supplier's invoice that is not paid within 180 days of its date is
     * reversed, in proportion to the part unpaid (credit x unpaid / bill
     * total), in the return for the period the 181st day falls in (Table
     * 4(B)(2)). When the supplier is paid later, the credit on what is paid
     * is taken again in the return for the period of payment (4(A)(5)); the
     * s.16(4) time limit does not apply to that. Reverse-charge bills,
     * blocked credit and time-barred bills carry no credit to reverse.
     *
     * The supplier's credit notes come off both the bill and its credit, so
     * only the credit still held is ever reversed.
     *
     * Re-claims are worked on the running total paid after the 180 days, so
     * once the bill is fully paid they add up to the reversal to the paisa.
     *
     * @return array{reversed: array{igst: float, cgst: float, sgst: float},
     *               reclaimed: array{igst: float, cgst: float, sgst: float}, bills: int}
     */
    public function rule37(Company $company, Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $zero = ['igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        $reversed = $zero;
        $reclaimed = $zero;
        $count = 0;
        $quarterly = $to->gt($from->copy()->endOfMonth());

        $withNotes = \App\Models\SupplierNote::available();

        // Bills whose reversal period (the month or quarter after their 180th
        // day) or later booking falls in this period, or paid in the period.
        // A bill dated within 181 days of the period's end cannot have reached
        // the limit.
        $bills = $company->purchaseBills()
            ->where('itc_eligible', true)->where('reverse_charge', false)
            ->whereDate('bill_date', '<=', $end->copy()->subDays(181)->toDateString())
            ->where(fn ($q) => $q
                ->whereDate('bill_date', '>=', $start->copy()->subDays(181 + 92)->toDateString())
                ->orWhere(fn ($b) => $b->whereDate('booked_on', '>=', $start->toDateString())->whereDate('booked_on', '<=', $end->toDateString()))
                ->orWhereHas('payments', fn ($p) => $p->whereDate('paid_on', '>=', $start->toDateString())->whereDate('paid_on', '<=', $end->toDateString()))
                ->when($withNotes, fn ($w) => $w->orWhereHas('supplierNotes', fn ($n) => $n->where('kind', \App\Models\SupplierNote::KIND_CREDIT)
                    ->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, note_date)'), [$start, $end]))))
            ->with($withNotes ? ['payments', 'supplierNotes'] : ['payments'])
            ->get();

        foreach ($bills as $bill) {
            if (! $bill->rule37Applies()) {
                continue;
            }
            // Net of the supplier's notes booked by then (rule37Position()).
            $position = $bill->rule37Position($quarterly);
            $total = $position['total'];
            $payBy = $bill->rule37PayBy()->toDateString();
            $reverseOn = $bill->rule37ReversalOn($quarterly);
            $unpaid = $position['unpaid'];
            if ($unpaid <= 0) {
                continue;
            }
            // Credit on a part of the bill, per head.
            $share = fn (float $amount) => [
                'igst' => round($position['igst'] * $amount / $total, 2),
                'cgst' => round($position['cgst'] * $amount / $total, 2),
                'sgst' => round($position['sgst'] * $amount / $total, 2),
            ];

            if ($reverseOn->between($start, $end)) {
                foreach ($share($unpaid) as $head => $v) {
                    $reversed[$head] = round($reversed[$head] + $v, 2);
                }
                $count++;
            }

            // Paid after the 180 days: taken again when paid, never before the
            // reversal itself. A credit note booked after the reversal clears
            // its part of the bill the same way: the note takes its own credit
            // off in 4(A)(5), so that part must not stay reversed as well.
            $settled = $bill->payments->filter(fn ($p) => $p->paid_on->toDateString() > $payBy)
                ->map(fn ($p) => [$p->paid_on, (float) $p->amount]);
            if ($withNotes) {
                $settled = $settled->concat($bill->supplierNotes->filter(fn ($n) => $n->isCredit() && $n->bookedDate()->gt($reverseOn))
                    ->map(fn ($n) => [$n->bookedDate(), (float) $n->amount]))->sortBy(fn ($s) => $s[0]->toDateString())->values();
            }
            $paidLate = 0.0;
            foreach ($settled as [$settledOn, $amount]) {
                $before = $share($paidLate);
                $paidLate = round(min($unpaid, $paidLate + $amount), 2);
                $on = $settledOn->gt($reverseOn) ? $settledOn : $reverseOn;
                if ($on->between($start, $end)) {
                    foreach ($share($paidLate) as $head => $v) {
                        $reclaimed[$head] = round($reclaimed[$head] + $v - $before[$head], 2);
                    }
                }
            }
        }

        return ['reversed' => $reversed, 'reclaimed' => $reclaimed, 'bills' => $count];
    }

    /**
     * Rule 88A set-off on the net credit of Table 4(C). Where reversals take
     * a head's net credit below nil, the shortfall is tax to pay on that head
     * (the portal adds a negative 4(C) to the liability in Table 6.1). A
     * negative liability carried from earlier periods keeps its own carry
     * and does not absorb it.
     */
    private function settleNet(array $payable, array $netItc, array $carryIn = []): array
    {
        $due = [];
        $credit = [];
        foreach (['igst', 'cgst', 'sgst'] as $head) {
            // The period's net credit (4(C)) plus unused credit brought in. A
            // 4(C) below nil stays tax to pay, which the credit may then settle.
            $credit[$head] = round(max(0.0, (float) $netItc[$head]) + max(0.0, (float) ($carryIn[$head] ?? 0)), 2);
            $due[$head] = round(max(0.0, (float) $payable[$head]) + max(0.0, -(float) $netItc[$head]), 2);
        }

        return app(GstSetOff::class)->settle($due, $credit);
    }
}
