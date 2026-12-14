<?php

namespace App\Services;

use App\Models\Company;
use App\Models\GstItcReversal;
use App\Support\TaxCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rule 43 of the CGST Rules: credit on capital goods used for both taxable
 * and exempt supplies ("common capital goods").
 *
 *  - The credit is taken in full when bought (GSTR-3B 4(A)), as any credit.
 *  - Its useful life is five years from the invoice date: one sixtieth of
 *    the credit (Tm) belongs to each month of it (Rule 43(1)(c), (d)).
 *  - Each month, Tr = the Tm of every common capital good still in its
 *    useful life, and Te = (E / F) x Tr is reversed in 4(B)(1), E and F being
 *    exempt and total turnover of the period (Rule 43(1)(e) to (g)). A
 *    quarter is three months of Tm at the quarter's ratio.
 *
 * Purchase lines are capital goods of this kind when marked "Capital goods,
 * for all sales" (TaxCategory::ITC_CAPITAL). Capital goods used only for
 * exempt sales are blocked in full and those only for taxable sales keep it
 * all: the existing choices on the line cover them. Like Rule 42, the figure
 * comes off the credit only once the business accepts it for the period.
 */
class Rule43Reversal
{
    public const LIFE_MONTHS = 60;

    private const HEADS = ['igst', 'cgst', 'sgst'];

    /**
     * @param  float  $ratio  E / F of the period, as Rule 42 worked it out
     * @param  array  $turnover  the Rule 42 turnover, shown with the working
     */
    public function forPeriod(Company $company, Carbon $from, Carbon $to, float $ratio, array $turnover): array
    {
        $zero = array_fill_keys(self::HEADS, 0.0);
        $tr = $zero;
        $goods = [];
        foreach ($this->lines($company, $to) as $line) {
            $bought = Carbon::parse($line->bill_date)->startOfMonth();
            $lifeEnd = $bought->copy()->addMonthsNoOverflow(self::LIFE_MONTHS - 1)->endOfMonth();
            // Months of this period inside the useful life.
            $months = 0;
            for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonthNoOverflow()) {
                if ($m->gte($bought) && $m->lte($lifeEnd)) {
                    $months++;
                }
            }
            if ($months === 0) {
                continue;
            }
            $row = ['description' => $line->description, 'bill' => $line->bill_number, 'bought' => $line->bill_date, 'months' => $months];
            foreach (self::HEADS as $h) {
                $tm = (float) $line->{$h . '_amount'} / self::LIFE_MONTHS;
                $tr[$h] += $tm * $months;
                $row[$h] = round((float) $line->{$h . '_amount'}, 2);
            }
            $goods[] = $row;
        }
        $te = [];
        foreach (self::HEADS as $h) {
            $tr[$h] = round($tr[$h], 2);
            $te[$h] = round($tr[$h] * max(0.0, min(1.0, $ratio)), 2);
        }
        $accepted = $this->accepted($company, $from, $to);
        $sum = fn (array $a) => round($a['igst'] + $a['cgst'] + $a['sgst'], 2);

        return [
            'goods' => $goods,
            'turnover' => $turnover,
            'ratio' => round($ratio, 6),
            'tr' => $tr + ['total' => $sum($tr)],
            'reversal' => $te + ['total' => $sum($te)],
            'applies' => $sum($te) >= 0.01,
            'accepted' => $accepted ? $accepted->heads() : null,
            'changed_since' => $accepted ? abs($sum($accepted->heads()) - $sum($te)) >= 0.01 : false,
        ];
    }

    public function accepted(Company $company, Carbon $from, Carbon $to): ?GstItcReversal
    {
        if (! GstItcReversal::available()) {
            return null;
        }

        return GstItcReversal::where('company_id', $company->id)->where('rule', GstItcReversal::RULE_43)
            ->whereDate('period_start', $from->toDateString())->whereDate('period_end', $to->toDateString())->first();
    }

    /** Common capital goods lines with credit, bought up to the end of the period. */
    private function lines(Company $company, Carbon $to)
    {
        if (! TaxCategory::columnsReady()) {
            return collect();
        }

        // The same bills Rule 42 counts as credit taken: eligible, not time
        // barred, and dated by the month the credit was taken (booked).
        $bills = $company->purchaseBills()
            ->where('itc_eligible', true)
            ->whereDate(DB::raw('COALESCE(booked_on, bill_date)'), '<=', $to->toDateString())
            ->whereDate(DB::raw('COALESCE(booked_on, bill_date)'), '>', $to->copy()->subMonthsNoOverflow(self::LIFE_MONTHS + 3)->toDateString())
            ->whereHas('items', fn ($q) => $q->where('itc_use', TaxCategory::ITC_CAPITAL))
            ->with(['items' => fn ($q) => $q->where('itc_use', TaxCategory::ITC_CAPITAL)])
            ->get()
            ->reject(fn ($bill) => $bill->isItcTimeBarred());

        return $bills->flatMap(fn ($bill) => $bill->items->map(fn ($item) => (object) [
            'description' => $item->description,
            'igst_amount' => $item->igst_amount,
            'cgst_amount' => $item->cgst_amount,
            'sgst_amount' => $item->sgst_amount,
            'bill_date' => $bill->bookedDate()->toDateString(),
            'bill_number' => $bill->bill_number,
        ]));
    }
}
