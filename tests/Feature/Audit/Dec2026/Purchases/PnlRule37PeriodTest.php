<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

use App\Services\Gstr3bBuilder;
use App\Services\ProfitAndLoss;
use Illuminate\Support\Carbon;

/**
 * ProfitAndLoss asks Gstr3bBuilder::rule37() for the whole P&L period, and
 * rule37() treats any period longer than a month as a QRMP quarter. A monthly
 * filer's year (or quarter, or half-year) P&L then puts Rule 37 reversals in
 * the quarter after the 180th day instead of the month after.
 */
class PnlRule37PeriodTest extends PurchasesAuditCase
{
    /**
     * Bill of 20 Aug 2026, 10,000 + 1,800 GST, never paid. Day 180 is 16 Feb
     * 2027, so a monthly filer reverses 1,800 in March 2027's GSTR-3B, inside
     * FY 2026-27. The FY P&L reverses nothing (it puts it in April 2027).
     */
    public function test_a_monthly_filers_year_pnl_has_the_rule_37_reversal_of_its_twelve_returns(): void
    {
        $p = $this->product('Steel sheet', 15000);
        $this->bill('2026-08-20 11:00', 'MM/R37', [$this->line($p, 1, 10000)]);
        $this->at('2027-04-05 10:00');

        $months = 0.0;
        for ($m = Carbon::parse('2026-04-01'); $m->lt(Carbon::parse('2027-04-01')); $m->addMonth()) {
            $r = app(Gstr3bBuilder::class)->rule37($this->company, $m->copy()->startOfMonth(), $m->copy()->endOfMonth()->endOfDay());
            $months += array_sum($r['reversed']) - array_sum($r['reclaimed']);
        }
        $this->assertEqualsWithDelta(1800.0, $months, 0.01, 'the twelve monthly returns reverse 1,800 (March 2027)');

        $year = app(ProfitAndLoss::class)->summary($this->company, Carbon::parse('2026-04-01')->startOfDay(), Carbon::parse('2027-03-31')->endOfDay());
        $this->assertEqualsWithDelta(1800.0, (float) $year['itcReversedRule37'], 0.01,
            'FY 2026-27 P&L Rule 37 reversal is ' . $year['itcReversedRule37'] . ' while the year\'s monthly GSTR-3Bs reverse 1,800');
    }
}
