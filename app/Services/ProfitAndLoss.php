<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditNote;
use Illuminate\Support\Carbon;

/**
 * The P&L headline figures for a period - one computation for the web
 * dashboard and the mobile API, which had drifted apart (the API counted
 * credit notes as sales and blocked credit as claimable).
 *
 *  - Revenue: issued invoices in the period less credit notes dated in it (s.34).
 *  - Expense: every expense row; GST that cannot be claimed (s.17(5)) is cost.
 *  - Stock: purchases are expensed when booked, so the profit is corrected
 *    by the change in stock on hand at cost (opening stock sold is a cost,
 *    closing stock is not). Profit = sales - expenses + closing - opening.
 *  - Cash out: money actually paid - a purchase invoice counts by its
 *    payments in the period, not in full on the day it was entered.
 *  - Net GST: output tax plus reverse-charge tax on purchases, less input
 *    credit. Same direction as GSTR-3B; the return itself applies set-off.
 */
class ProfitAndLoss
{
    public function summary(Company $company, Carbon $from, Carbon $to): array
    {
        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->whereBetween('invoice_date', [$from, $to]);

        $notes = CreditNote::where('company_id', $company->id)
            ->whereBetween('credit_note_date', [$from, $to]);
        $cnTaxable = (float) (clone $notes)->sum('taxable_value');
        $cnTax = (float) (clone $notes)->sum('total_cgst') + (float) (clone $notes)->sum('total_sgst') + (float) (clone $notes)->sum('total_igst');

        $receipts = \App\Models\Payment::where('company_id', $company->id)
            ->whereDate('received_at', '>=', $from->toDateString())
            ->whereDate('received_at', '<=', $to->toDateString())
            ->get(['id', 'amount', 'tds_amount']);
        // TDS the customer deducted is credit with the income-tax department,
        // not money in the bank.
        $tdsDeducted = round((float) $receipts->sum('tds_amount'), 2);
        // An advance is money in the bank on the day it is received, not on
        // the day it is set against an invoice (that day's receipt moves no
        // money), and it leaves the bank again if it is refunded. Counted any
        // other way, an advance not yet adjusted was missing from cash and an
        // adjusted one landed in the wrong month.
        // (Each table is read only once its migration has run.)
        $advances = CustomerAdvances::available();
        $adjustedIds = $advances ? \App\Models\AdvanceAdjustment::where('company_id', $company->id)->whereNotNull('payment_id')->pluck('payment_id')->all() : [];
        $setOffFromAdvances = round((float) $receipts->whereIn('id', $adjustedIds)->sum('amount'), 2);
        $advancesIn = $advances ? round((float) \App\Models\CustomerAdvance::where('company_id', $company->id)
            ->whereDate('received_on', '>=', $from->toDateString())->whereDate('received_on', '<=', $to->toDateString())->sum('amount'), 2) : 0.0;
        $advancesRefunded = CustomerAdvances::refundsAvailable() ? round((float) \App\Models\AdvanceRefund::where('company_id', $company->id)
            ->whereDate('refunded_on', '>=', $from->toDateString())->whereDate('refunded_on', '<=', $to->toDateString())->sum('amount'), 2) : 0.0;
        // Old dues collected from customers (and paid to suppliers) against
        // their opening balances are money in (and out) too.
        $opening = fn (string $type) => OpeningBalances::available() ? round((float) \App\Models\OpeningBalancePayment::where('company_id', $company->id)
            ->where('party_type', $type)->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())->sum('amount'), 2) : 0.0;
        $openingIn = $opening('customer');
        $openingOut = $opening('vendor');
        $receivedInBank = round((float) $receipts->sum('amount') - $tdsDeducted - $setOffFromAdvances + $advancesIn - $advancesRefunded + $openingIn, 2);
        // Tax on advances for services, less what was adjusted or refunded
        // (GSTR-1 11A less 11B): part of GSTR-3B 3.1(a), so part of the GST
        // payable here, or the two disagreed in any month with an advance.
        $adv = app(CustomerAdvances::class)->gstr1Tables($company, $from, $to)['summary'];
        $gstOnAdvances = round((float) $adv['adv_igst'] + (float) $adv['adv_cgst'] + (float) $adv['adv_sgst'], 2);

        $revenue = [
            'taxable' => round((float) (clone $invoices)->sum('subtotal') - $cnTaxable, 2),
            'gst_collected' => round((float) (clone $invoices)->sum('total_tax') - $cnTax, 2),
            'grand_total' => round((float) (clone $invoices)->sum('grand_total') - (float) (clone $notes)->sum('amount'), 2),
            // Money received in the period, by the date it came in (not the
            // payments of invoices dated in the period, which mixed bases with
            // cash out). Gross of TDS, as the receipts register shows it.
            'received' => round((float) $receipts->sum('amount'), 2),
            // What reached the bank: receipts less TDS, plus advances taken,
            // less advances refunded and receipts that only set off an advance.
            'cash_in' => $receivedInBank,
            'tds_deducted' => $tdsDeducted,
            'advances_in' => $advancesIn,
            'opening_in' => $openingIn,
            'gst_on_advances' => $gstOnAdvances,
            'outstanding' => round((float) $company->invoices()->whereIn('status', ['final', 'partially_paid'])->sum('balance'), 2),
        ];

        $expenses = $company->expenses()->whereBetween('entry_date', [$from, $to]);
        $gstClaimable = (float) (clone $expenses)->where('itc_eligible', true)->sum('gst_amount');
        $gstBlocked = (float) (clone $expenses)->where('itc_eligible', false)->sum('gst_amount');

        // Cash out: expenses entered directly are paid when entered; a cash
        // memo is paid at its total (round-off included); a purchase invoice
        // is paid when its payments say so. Date bounds by whole days, so the
        // last day of the period counts on every database.
        $direct = (clone $expenses)->whereNull('purchase_bill_id')->whereNull('cash_memo_id');
        $memosPaid = (float) $company->cashMemos()
            ->whereDate('memo_date', '>=', $from->toDateString())
            ->whereDate('memo_date', '<=', $to->toDateString())
            ->sum('grand_total');
        $billPayments = (float) \App\Models\PurchasePayment::where('company_id', $company->id)
            ->whereDate('paid_on', '>=', $from->toDateString())
            ->whereDate('paid_on', '<=', $to->toDateString())
            ->sum('amount');

        $expense = [
            'taxable' => round((float) (clone $expenses)->sum('amount') + $gstBlocked, 2),
            'gst_itc' => round($gstClaimable, 2),
            'cash_out' => round((float) (clone $direct)->sum('amount') + (float) (clone $direct)->sum('gst_amount') + $memosPaid + $billPayments + $openingOut, 2),
        ];

        // Tax you pay yourself under reverse charge on purchases (3.1(d)).
        $rcm = $company->purchaseBills()->where('reverse_charge', true)->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, bill_date)'), [$from, $to]);
        $rcmTax = (float) (clone $rcm)->sum('total_igst') + (float) (clone $rcm)->sum('total_cgst') + (float) (clone $rcm)->sum('total_sgst');

        // Rule 37, as GSTR-3B applies it: credit on suppliers not paid within
        // 180 days is reversed in the period day 181 falls in, and taken again
        // when they are paid. Without it the year's GST payable here was less
        // than the twelve returns'.
        // Summed return by return, as the returns reverse it: one call for a
        // whole year would treat the year as one return period. Quarterly
        // when the business files GSTR-3B quarterly (QRMP), going by the last
        // GSTR-3B marked filed; monthly otherwise.
        $quarterly = $company->filesGstr3bQuarterly();
        $rule37Net = 0.0;
        $first = $quarterly ? \App\Support\ReturnPeriod::for($from->copy(), true)->start->copy() : $from->copy()->startOfMonth();
        for ($m = $first; $m->lte($to); $m->addMonthsNoOverflow($quarterly ? 3 : 1)) {
            $mFrom = $m->copy()->max($from->copy()->startOfDay());
            $mTo = $m->copy()->addMonthsNoOverflow($quarterly ? 2 : 0)->endOfMonth()->min($to->copy()->endOfDay());
            $r = app(Gstr3bBuilder::class)->rule37($company, $mFrom, $mTo);
            $rule37Net += array_sum($r['reversed']) - array_sum($r['reclaimed']);
        }

        // Stock on hand at cost before the period and at its end.
        $valuation = app(StockValuation::class);
        $stock = [
            'opening' => $valuation->totalAsOn($company, $from->copy()->subDay()),
            // Found on a count in the period: was already there, not a profit.
            'added' => $valuation->addedByCount($company, $from, $to),
            'closing' => $valuation->totalAsOn($company, $to),
        ];
        $stock['change'] = round($stock['closing'] - $stock['opening'] - $stock['added'], 2);

        $netProfit = $revenue['taxable'] - $expense['taxable'] + $stock['change'];

        return [
            'revenue' => $revenue,
            'expense' => $expense,
            'stock' => $stock,
            'netProfit' => round($netProfit, 2),
            'margin' => $revenue['taxable'] > 0 ? round(($netProfit / $revenue['taxable']) * 100, 2) : 0,
            'cashInHand' => round($receivedInBank - $expense['cash_out'], 2),
            'gstPayable' => round($revenue['gst_collected'] + $gstOnAdvances + $rcmTax - $expense['gst_itc'] + $rule37Net, 2),
            'itcReversedRule37' => round($rule37Net, 2),
            'rcmTax' => round($rcmTax, 2),
        ];
    }

    /**
     * Revenue and expenses for the 12 months ending with the pivot's month,
     * on the same basis as summary(). Shared by the web P&L and the app.
     */
    public function monthlyTrend(Company $company, Carbon $pivot): array
    {
        $start = $pivot->copy()->startOfMonth()->subMonthsNoOverflow(11);

        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->where('invoice_date', '>=', $start)
            ->get(['invoice_date', 'subtotal']);

        $expenses = $company->expenses()
            ->where('entry_date', '>=', $start)
            ->get(['entry_date', 'amount', 'gst_amount', 'itc_eligible']);

        $notes = CreditNote::where('company_id', $company->id)
            ->where('credit_note_date', '>=', $start)
            ->get(['credit_note_date', 'taxable_value']);
        $cnByMonth = $notes->groupBy(fn ($n) => Carbon::parse($n->credit_note_date)->format('Y-m'))
            ->map(fn ($rows) => (float) $rows->sum('taxable_value'));

        // As summary(): sales less credit notes; expenses with
        // the GST that cannot be claimed.
        $revByMonth = $invoices->groupBy(fn ($i) => $i->invoice_date->format('Y-m'))
            ->map(fn ($rows) => (float) $rows->sum('subtotal'));
        foreach ($cnByMonth as $ym => $cn) {
            $revByMonth[$ym] = round(($revByMonth[$ym] ?? 0.0) - $cn, 2);
        }

        $expByMonth = $expenses->groupBy(fn ($e) => $e->entry_date->format('Y-m'))
            ->map(fn ($rows) => round((float) $rows->sum('amount') + (float) $rows->where('itc_eligible', false)->sum('gst_amount'), 2));

        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $month = $start->copy()->addMonthsNoOverflow($i);
            $ym = $month->format('Y-m');
            $out[] = [
                'label' => $month->format('M y'),
                'ym' => $ym,
                'revenue' => $revByMonth[$ym] ?? 0.0,
                'expenses' => $expByMonth[$ym] ?? 0.0,
            ];
        }
        return $out;
    }
}
