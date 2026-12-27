<?php

namespace App\Services;

use App\Models\Company;
use App\Models\GstItcReversal;
use App\Models\SupplierNote;
use App\Support\TaxCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rule 42 of the CGST Rules: input tax credit on inputs and input services
 * used for both taxable and exempt supplies ("common credit") is reversed
 * in proportion to exempt turnover, read with s.17(2) and s.17(3).
 *
 * For a tax period:
 *   T     input tax credit of the period (GSTR-3B 4(A), before any reversal;
 *         blocked credit under s.17(5) and time-barred credit are already out)
 *         less the credit on suppliers' credit notes, plus debit notes
 *   T2    credit on purchase lines marked "used only for exempt supplies":
 *         reversed in full (Rule 42(1)(b))
 *   T4    credit on lines marked "used only for taxable supplies": kept
 *   C2    = T - T2 - T4, the common credit
 *   E, F  exempt and total turnover of the period (Rule 42(1)(h))
 *   D1    = (E / F) x C2, reversed (Rule 42(1)(h))
 *   Reversal for GSTR-3B 4(B)(1) = T2 + D1
 *
 * Exempt turnover (s.2(47) with s.17(3)): nil rated, exempt and non-GST
 * supplies, and supplies on which the recipient pays tax under reverse
 * charge. Zero-rated exports and SEZ supplies are taxable, not exempt.
 * Total turnover is all of these plus taxable and zero-rated supplies, net
 * of credit notes, without the tax. Where the period has no turnover, the
 * ratio of the last earlier period with turnover is used (first proviso to
 * Rule 42(1)(h)).
 *
 * Simplifications, said on the page:
 *  - all credit is common unless a purchase line is marked otherwise;
 *    GST on expenses and cash memos is always common;
 *  - D2 (5% of common credit for personal use, Rule 42(1)(i)) is nil: the
 *    app records no personal use (blocked credit is excluded already);
 *  - capital goods used for both kinds of sale are not common credit here:
 *    lines marked so are worked out under Rule 43 (Rule43Reversal).
 *
 * The annual true-up (Rule 42(2)) works the same over the financial year;
 * the difference from the reversals accepted month by month is added to
 * output tax (with interest under s.50) or taken back as credit, in a
 * return no later than the one for September after the year.
 */
class Rule42Reversal
{
    private const HEADS = ['igst', 'cgst', 'sgst'];

    /** How many earlier periods to look back for a turnover ratio. */
    private const LOOKBACK_PERIODS = 6;

    /**
     * The working for one return period, and what was accepted for it.
     *
     * @param  array  $summary  the period's Gstr1Builder summary
     */
    public function forPeriod(Company $company, Carbon $from, Carbon $to, array $summary): array
    {
        $credit = $this->credit($company, $from, $to);
        $turnover = $this->turnover($summary);
        $ratioFrom = null;

        // No turnover this period: the last earlier period's ratio, if any
        // common credit needs one.
        if ($turnover['total'] <= 0 && $this->sum($credit['common']) > 0) {
            $quarterly = $to->gt($from->copy()->endOfMonth());
            $p = $from->copy();
            for ($i = 0; $i < self::LOOKBACK_PERIODS; $i++) {
                $p = $p->copy()->subMonthsNoOverflow($quarterly ? 3 : 1);
                $period = \App\Support\ReturnPeriod::for($p, $quarterly);
                $earlier = $this->turnover(app(Gstr1Builder::class)->build($company, $period->start->copy(), $period->end->copy())['summary']);
                if ($earlier['total'] > 0) {
                    $turnover = $earlier;
                    $ratioFrom = $period->start->copy();
                    break;
                }
            }
        }

        $working = $this->work($credit, $turnover) + ['ratio_from' => $ratioFrom?->toDateString()];
        $accepted = $this->accepted($company, $from, $to);

        return $working + [
            'accepted' => $accepted ? $accepted->heads() : null,
            'accepted_at' => $accepted?->updated_at,
            // The books moved since it was accepted: say so, keep the accepted figure.
            'changed_since' => $accepted ? abs($this->sum($accepted->heads()) - $working['reversal']['total']) >= 0.01 : false,
        ];
    }

    /**
     * Rule 42(2): the year's reversal on the year's turnover, against what
     * was accepted month by month.
     */
    public function annual(Company $company, int $fyStart): array
    {
        $from = Carbon::create($fyStart, 4, 1)->startOfDay();
        $to = Carbon::create($fyStart + 1, 3, 31)->endOfDay();
        $summary = app(Gstr1Builder::class)->build($company, $from, $to)['summary'];
        $working = $this->work($this->credit($company, $from, $to), $this->turnover($summary));

        $accepted = array_fill_keys(self::HEADS, 0.0);
        if (GstItcReversal::available()) {
            foreach (GstItcReversal::where('company_id', $company->id)->where('rule', GstItcReversal::RULE_42)
                ->whereDate('period_start', '>=', $from->toDateString())
                ->whereDate('period_end', '<=', $to->toDateString())->get() as $r) {
                foreach (self::HEADS as $h) {
                    $accepted[$h] = round($accepted[$h] + (float) $r->{$h}, 2);
                }
            }
        }
        $difference = [];
        foreach (self::HEADS as $h) {
            $difference[$h] = round($working['reversal'][$h] - $accepted[$h], 2);
        }

        return $working + [
            'fy' => $fyStart,
            'accepted_total' => $accepted + ['total' => $this->sum($accepted)],
            // More than reversed: add to output tax with interest. Less: take back as credit.
            'difference' => $difference + ['total' => $this->sum($difference)],
            'due_by' => Carbon::create($fyStart + 1, 9, 30),
        ];
    }

    public function accepted(Company $company, Carbon $from, Carbon $to): ?GstItcReversal
    {
        if (! GstItcReversal::available()) {
            return null;
        }

        return GstItcReversal::where('company_id', $company->id)
            ->where('rule', GstItcReversal::RULE_42)
            ->whereDate('period_start', $from->toDateString())
            ->whereDate('period_end', $to->toDateString())
            ->first();
    }

    /**
     * E, F and the reversal from them.
     *
     * @param  array{total: array, exempt_only: array, taxable_only: array, common: array}  $credit
     * @param  array{exempt: float, total: float}  $turnover
     */
    private function work(array $credit, array $turnover): array
    {
        $ratio = $turnover['total'] > 0 ? max(0.0, min(1.0, $turnover['exempt'] / $turnover['total'])) : 0.0;
        $d1 = [];
        $reversal = [];
        foreach (self::HEADS as $h) {
            $d1[$h] = round($credit['common'][$h] * $ratio, 2);
            $reversal[$h] = round($credit['exempt_only'][$h] + $d1[$h], 2);
        }

        return [
            'credit' => array_map(fn ($a) => $a + ['total' => $this->sum($a)], $credit),
            'turnover' => $turnover,
            'ratio' => round($ratio, 6),
            'd1' => $d1 + ['total' => $this->sum($d1)],
            'reversal' => $reversal + ['total' => $this->sum($reversal)],
            // Only worth showing when the business has exempt turnover or
            // credit used only for exempt supplies.
            'applies' => $this->sum($reversal) >= 0.01,
        ];
    }

    /**
     * Exempt and total turnover from a GSTR-1 summary, net of credit notes.
     *
     * @return array{exempt: float, total: float, nil_exempt: float, non_gst: float, rcm: float, taxable: float, zero_rated: float}
     */
    public function turnover(array $s): array
    {
        $nilExempt = (float) ($s['nil'] ?? 0);
        $nonGst = (float) ($s['non_gst'] ?? 0);
        $rcm = (float) ($s['rcm_taxable'] ?? 0);
        $taxable = (float) ($s['taxable'] ?? 0);
        $zero = (float) ($s['zero_taxable'] ?? 0);

        return [
            'nil_exempt' => round($nilExempt, 2),
            'non_gst' => round($nonGst, 2),
            'rcm' => round($rcm, 2),
            'taxable' => round($taxable, 2),
            'zero_rated' => round($zero, 2),
            'exempt' => round($nilExempt + $nonGst + $rcm, 2),
            'total' => round($nilExempt + $nonGst + $rcm + $taxable + $zero, 2),
        ];
    }

    /**
     * The period's credit (as GSTR-3B 4(A) takes it, Rule 37 re-claims
     * aside), split by how purchase lines say it is used.
     */
    private function credit(Company $company, Carbon $from, Carbon $to): array
    {
        $zero = array_fill_keys(self::HEADS, 0.0);
        $out = ['total' => $zero, 'exempt_only' => $zero, 'taxable_only' => $zero, 'common' => $zero];
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();

        $bills = $company->purchaseBills()
            ->where('itc_eligible', true)
            ->whereBetween(DB::raw('COALESCE(booked_on, bill_date)'), [$start, $end])
            ->with('items')
            ->get()
            ->reject(fn ($bill) => $bill->isItcTimeBarred($to));
        foreach ($bills as $bill) {
            foreach ($bill->items as $line) {
                $bucket = $this->bucket($line);
                if ($bucket === null) {
                    // Rule 43: spread over the useful life, not reversed here.
                    foreach (self::HEADS as $h) {
                        $out['total'][$h] += (float) $line->{$h . '_amount'};
                    }

                    continue;
                }
                foreach (self::HEADS as $h) {
                    $v = (float) $line->{$h . '_amount'};
                    $out[$bucket][$h] += $v;
                    $out['total'][$h] += $v;
                }
            }
        }

        // Suppliers' credit and debit notes booked in the period move 4(A) too.
        // A note has no lines of its own, so it is shared over its invoice's
        // lines, by the tax on them.
        if (SupplierNote::available()) {
            $notes = SupplierNote::where('company_id', $company->id)
                ->whereBetween(DB::raw('COALESCE(booked_on, note_date)'), [$start, $end])
                ->with('purchaseBill.items')
                ->get()
                ->filter(fn ($note) => $note->movesItc($to));
            foreach ($notes as $note) {
                foreach (self::HEADS as $h) {
                    $v = $note->sign() * (float) $note->{'total_' . $h};
                    $out['total'][$h] += $v;
                    $billTax = (float) $note->purchaseBill->items->sum($h . '_amount');
                    if ($billTax <= 0) {
                        $out['common'][$h] += $v;

                        continue;
                    }
                    foreach ($note->purchaseBill->items as $line) {
                        $bucket = $this->bucket($line);
                        if ($bucket !== null) {
                            $out[$bucket][$h] += $v * (float) $line->{$h . '_amount'} / $billTax;
                        }
                    }
                }
            }
        }

        // GST on expenses and cash memos: always common credit.
        $expenses = $company->expenses()
            ->whereNull('cash_memo_id')->whereNull('purchase_bill_id')
            ->where('itc_eligible', true)
            ->whereBetween('entry_date', [$start, $end])
            ->get(['gst_amount', 'is_interstate']);
        $intra = round((float) $expenses->where('is_interstate', false)->sum('gst_amount'), 2);
        $other = [
            'igst' => round((float) $expenses->where('is_interstate', true)->sum('gst_amount'), 2),
            'cgst' => round($intra / 2, 2),
            'sgst' => round($intra - round($intra / 2, 2), 2),
        ];
        $memos = $company->cashMemos()->where('itc_eligible', true)
            ->whereBetween('memo_date', [$start, $end])
            ->get(['total_igst', 'total_cgst', 'total_sgst']);
        foreach (self::HEADS as $h) {
            $v = $other[$h] + (float) $memos->sum('total_' . $h);
            $out['common'][$h] += $v;
            $out['total'][$h] += $v;
        }

        // Credit notes on earlier months' invoices can exceed the period's
        // credit. There is then nothing to reverse; what was reversed on them
        // before comes back in the year's working (Rule 42(2)).
        return array_map(fn ($a) => array_map(fn ($v) => max(0.0, round($v, 2)), $a), $out);
    }

    /** Which credit a purchase line is; null for capital goods (Rule 43). */
    private function bucket($line): ?string
    {
        return match (TaxCategory::itcUse($line->itc_use ?? null)) {
            TaxCategory::ITC_CAPITAL => null,
            TaxCategory::ITC_EXEMPT_ONLY => 'exempt_only',
            TaxCategory::ITC_TAXABLE_ONLY => 'taxable_only',
            default => 'common',
        };
    }

    private function sum(array $heads): float
    {
        return round((float) ($heads['igst'] ?? 0) + (float) ($heads['cgst'] ?? 0) + (float) ($heads['sgst'] ?? 0), 2);
    }
}
