<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

/**
 * The P&L screen's 12-month "Revenue and expenses" chart is worked out
 * separately from the headline figures above it (FinanceController::
 * monthlyTrend): revenue ignores credit notes and expenses leave out blocked
 * GST, so the chart's month disagrees with the same month's headline.
 */
class PnlTrendTest extends PurchasesAuditCase
{
    public function test_the_trend_month_agrees_with_the_headline_for_that_month(): void
    {
        $p = $this->product('Steel bracket', 1000);
        $inv = $this->sell('2026-11-05 11:00', [$this->line($p, 10, 1000)]);          // 10,000 + 1,800
        $this->creditNote($inv, '2026-11-20 11:00', 2360);                             // 2,000 + 360
        $this->bill('2026-11-21 11:00', 'HOT/1', [['description' => 'Staff lunch', 'hsn_sac' => '996331', 'quantity' => 1,
            'unit' => 'OTH', 'rate' => 1000, 'gst_rate' => 18]], ['itc_eligible' => 0]);  // 1,000 + 180 blocked
        $this->at('2026-11-30 18:00');

        $d = $this->pnl('2026-11-01', '2026-11-30');
        $nov = collect($d['trend'])->firstWhere('ym', '2026-11');
        $this->assertEqualsWithDelta(8000.0, (float) $d['revenue']['taxable'], 0.01);
        $this->assertEqualsWithDelta(1180.0, (float) $d['expense']['taxable'], 0.01);

        $this->assertEqualsWithDelta((float) $d['revenue']['taxable'], (float) $nov['revenue'], 0.01,
            'chart revenue for Nov is ' . $nov['revenue'] . ', headline revenue 8,000 (credit note left out of the chart)');
        $this->assertEqualsWithDelta((float) $d['expense']['taxable'], (float) $nov['expenses'], 0.01,
            'chart expenses for Nov are ' . $nov['expenses'] . ', headline 1,180 (blocked GST left out of the chart)');
    }
}
