<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

/**
 * The P&L expenses every purchase in the month it is booked and never takes
 * closing stock (or the opening stock sold) into account: profit is sales
 * less purchases, not sales less the cost of the goods sold.
 */
class ProfitIgnoresClosingStockTest extends PurchasesAuditCase
{
    /**
     * Buy 100 at 1,000 (1,00,000), sell 50 at 1,200 (60,000). The 50 left on
     * the shelf are an asset worth 50,000 (the Stock Summary says so), so
     * the cost of goods sold is 50,000 and the profit 10,000. The P&L shows
     * a loss of 40,000.
     */
    public function test_profit_is_sales_less_the_cost_of_the_goods_sold(): void
    {
        $widget = $this->product('Steel bracket', 1200);
        $this->bill('2026-11-02 11:00', 'MM/101', [$this->line($widget, 100, 1000)]);
        $this->sell('2026-11-10 11:00', [$this->line($widget, 50, 1200)]);
        $this->at('2026-11-30 18:00');

        $stock = $this->stockSummary(['to' => '2026-11-30'])['Steel bracket'];
        $this->assertEqualsWithDelta(50000.0, (float) $stock['value'], 0.01, 'the stock summary values the 50 left at 50,000');

        $p = $this->pnl('2026-11-01', '2026-11-30');
        $this->assertEqualsWithDelta(60000.0, (float) $p['revenue']['taxable'], 0.01);
        $this->assertEqualsWithDelta(10000.0, (float) $p['netProfit'], 0.01,
            'P&L net profit is ' . $p['netProfit'] . ': sales 60,000 less all purchases 1,00,000, ignoring closing stock of 50,000');
    }

    /**
     * An item with 100 in opening stock at a cost of 600, all sold at 1,000:
     * the profit is 40,000, but the P&L counts no cost for it at all.
     */
    public function test_opening_stock_that_is_sold_is_a_cost(): void
    {
        $widget = $this->product('Packed tea', 1000, opening: 100, cost: 600);
        $this->sell('2026-11-10 11:00', [$this->line($widget, 100, 1000)]);
        $this->at('2026-11-30 18:00');

        $p = $this->pnl('2026-11-01', '2026-11-30');
        $this->assertEqualsWithDelta(40000.0, (float) $p['netProfit'], 0.01,
            'P&L net profit is ' . $p['netProfit'] . ' (100% margin): the opening stock sold (100 x 600) is never a cost');
    }
}
