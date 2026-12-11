<?php

namespace Tests\Feature\Reports;

use App\Models\Product;
use App\Services\StockLedger;
use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Cancelling an invoice puts its goods back on the invoice's own date. The
 * cancelled invoice drops out of that month's sales and GSTR-1, so its goods
 * must not be missing from that month's closing stock (and profit) either.
 * The stock ledger line says the day it was cancelled.
 *
 *   Opening 10. Invoice on 1 Dec sells 4. Cancelled on 8 Dec.
 *   On hand 30 Nov: 10 · 3 Dec: 10 · 8 Dec: 10.
 */
class StockBackOnCancellationDayTest extends SalesAuditCase
{
    public function test_goods_come_back_on_the_invoice_date(): void
    {
        Carbon::setTestNow('2026-12-01 11:00:00');
        $product = Product::create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => 'Ceiling fan',
            'hsn_sac' => '8414', 'unit' => 'NOS', 'rate' => 2500, 'gst_rate' => 18,
            'track_stock' => true, 'opening_stock' => 10, 'purchase_rate' => 1800,
        ]);
        $invoice = $this->issue($this->draft([
            ['product_id' => $product->id, 'description' => 'Ceiling fan', 'hsn_sac' => '8414', 'quantity' => 4, 'unit' => 'NOS', 'rate' => 2500, 'gst_rate' => 18],
        ]));
        $this->assertNotSame('draft', $invoice->status);

        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->actingAs($this->user)->post(route('invoices.cancel', $invoice), ['cancellation_reason' => 'Order called off by the buyer']);
        $this->assertSame('cancelled', $invoice->fresh()->status);

        $ledger = app(StockLedger::class);
        $this->assertEqualsWithDelta(10, $ledger->onHand($product, '2026-11-30'), 0.0001);
        $this->assertEqualsWithDelta(10, $ledger->onHand($product, '2026-12-03'), 0.0001);
        $this->assertStringContainsString('cancelled on 08 Dec 2026', (string) $invoice->stockMovements()->where('kind', 'sale_cancelled')->value('note'));
        $this->assertEqualsWithDelta(10, $ledger->onHand($product, '2026-12-08'), 0.0001);

        Carbon::setTestNow();
    }
}
