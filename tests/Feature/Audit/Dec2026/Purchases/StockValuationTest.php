<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

/**
 * Stock is valued at products.purchase_rate: a price typed on the item, or
 * the price on the FIRST bill it was ever bought on, never updated after.
 */
class StockValuationTest extends PurchasesAuditCase
{
    /**
     * 10 bought at 100, then 10 at 150, then 10 sold. The 10 left cost 150
     * each under FIFO (1,500) or 125 at weighted average (1,250). The Stock
     * Summary values them at the first bill's 100: 1,000.
     */
    public function test_stock_left_is_valued_at_what_it_cost_not_at_the_first_bills_price(): void
    {
        $rod = $this->product('TMT rod', 200);
        $this->bill('2026-11-02 11:00', 'MM/1', [$this->line($rod, 10, 100)]);
        $this->bill('2026-11-05 11:00', 'MM/2', [$this->line($rod, 10, 150)]);
        $this->sell('2026-11-10 11:00', [$this->line($rod, 10, 200)]);

        $row = $this->stockSummary()['TMT rod'];
        $this->assertEqualsWithDelta(10.0, (float) $row['closing'], 0.001);
        $this->assertGreaterThanOrEqual(1250.0, (float) $row['value'],
            'Stock Summary values 10 left at ' . $row['value'] . ' (first bill price 100 forever); FIFO 1,500, weighted average 1,250');
    }

    /**
     * A bill keyed with the wrong rate (1,000 instead of 100) and then
     * corrected: the item's purchase price, filled from the first save, stays
     * 1,000 and the stock is valued ten times over.
     */
    public function test_correcting_a_bills_rate_corrects_the_cost_it_filled_in(): void
    {
        $rod = $this->product('Copper lug', 250);
        $bill = $this->bill('2026-11-02 11:00', 'MM/7', [$this->line($rod, 10, 1000)]);

        $this->actingAs($this->user)->put(route('purchases.update', $bill), [
            'vendor_id' => $this->vendor->id, 'bill_number' => 'MM/7', 'bill_date' => '2026-11-02',
            'itc_eligible' => 1, 'reverse_charge' => 0, 'items' => [$this->line($rod, 10, 100)],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(1000.0, (float) $bill->fresh()->subtotal, 0.01, 'the bill itself is corrected');
        $row = $this->stockSummary()['Copper lug'];
        $this->assertEqualsWithDelta(1000.0, (float) $row['value'], 0.01,
            'Stock Summary values 10 lugs bought at 100 at ' . $row['value'] . ': the typo price stayed on the item');
    }

    /**
     * Goods bought on a bill whose GST cannot be claimed (s.17(5), or the
     * user unticked ITC): that GST is part of their cost (AS 2 para 7 /
     * Ind AS 2: only recoverable taxes are excluded). 10 at 100 + 18% blocked
     * cost 1,180; the stock is valued at 1,000.
     */
    public function test_gst_that_cannot_be_claimed_is_part_of_the_cost_of_stock(): void
    {
        $chair = $this->product('Office chair', 150);
        $this->bill('2026-11-02 11:00', 'MM/9', [$this->line($chair, 10, 100)], ['itc_eligible' => 0]);

        $row = $this->stockSummary()['Office chair'];
        $this->assertEqualsWithDelta(1180.0, (float) $row['value'], 0.01,
            'Stock bought with blocked GST is valued at ' . $row['value'] . ', leaving out the 180 of GST that is a cost');
    }
}
