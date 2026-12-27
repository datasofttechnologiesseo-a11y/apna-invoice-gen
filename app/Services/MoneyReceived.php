<?php

namespace App\Services;

use App\Models\AdvanceRefund;
use App\Models\Company;
use App\Models\CustomerAdvance;
use App\Models\OpeningBalancePayment;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Money that came in from customers in a period: payments on invoices,
 * advances on the day they were received, and old dues, less advances paid
 * back. An advance later set against an invoice moves no money that day, so
 * it is not counted twice. The receipts register lists the same rows, so the
 * dashboard and the register agree.
 */
class MoneyReceived
{
    /** @return array{total: float, count: int} amounts include TDS, as the register's "Amount Received" */
    public function between(Company $company, Carbon $from, Carbon $to): array
    {
        return $this->during($company, ['p' => [$from, $to]])['p'];
    }

    /** Received per month from a day on. @return array<string, float> keyed 'Y-m' */
    public function byMonth(Company $company, Carbon $from): array
    {
        $out = [];
        foreach ($this->sources() as [$query, $column, $sign]) {
            $rows = $query->where('company_id', $company->id)->whereDate($column, '>=', $from->toDateString())
                ->selectRaw("SUBSTR({$column}, 1, 7) as ym, SUM(amount) as total")->groupBy('ym')->toBase()->get();
            foreach ($rows as $row) {
                $out[$row->ym] = round(($out[$row->ym] ?? 0) + $sign * (float) $row->total, 2);
            }
        }

        return $out;
    }

    /** What counts as money in: the rows, their date, and which way they count. */
    private function sources(): array
    {
        $sources = [[Payment::movedMoney(), 'received_at', 1]];
        if (CustomerAdvances::available()) {
            $sources[] = [CustomerAdvance::query(), 'received_on', 1];
        }
        if (CustomerAdvances::refundsAvailable()) {
            $sources[] = [AdvanceRefund::query(), 'refunded_on', -1];
        }
        if (OpeningBalances::available()) {
            $sources[] = [OpeningBalancePayment::where('party_type', 'customer'), 'paid_on', 1];
        }

        return $sources;
    }

    /**
     * The same for several periods at once, in one query per kind of receipt.
     *
     * @param  array<string, array{0: Carbon, 1: Carbon}>  $periods
     * @return array<string, array{total: float, count: int}>
     */
    public function during(Company $company, array $periods): array
    {
        $out = array_map(fn () => ['total' => 0.0, 'count' => 0], $periods);
        $names = array_keys($periods);
        foreach ($this->sources() as [$query, $column, $sign]) {
            $query->where('company_id', $company->id);
            foreach ($names as $i => $name) {
                $in = "DATE({$column}) BETWEEN ? AND ?";
                $days = [$periods[$name][0]->toDateString(), $periods[$name][1]->toDateString()];
                $query->selectRaw("COALESCE(SUM(CASE WHEN {$in} THEN amount ELSE 0 END), 0) as t{$i}", $days)
                    ->selectRaw("COALESCE(SUM(CASE WHEN {$in} AND amount > 0 THEN 1 ELSE 0 END), 0) as c{$i}", $days);
            }
            $row = $query->toBase()->first();
            foreach ($names as $i => $name) {
                $out[$name]['total'] = round($out[$name]['total'] + $sign * (float) $row->{"t{$i}"}, 2);
                $out[$name]['count'] += $sign > 0 ? (int) $row->{"c{$i}"} : 0;
            }
        }

        return $out;
    }
}
