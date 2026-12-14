<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use App\Models\Invoice;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * items.*.discount has no decimal limit (quantity and rate do: 3 and 2).
 * InvoiceCalculator takes the discount unrounded, works the taxable value
 * from it, and stores the discount as given; the 2-decimal column/cast then
 * shows a different paisa. The printed line no longer adds up, and the
 * e-invoice item (TotAmt - Discount = AssAmt) is off by a paisa.
 *
 *   1 x Rs 100.00, discount 10.005 -> taxable 90.00, discount printed 10.01
 *   (100.00 - 10.01 = 89.99). Correct: round the discount first (or refuse
 *   more than 2 decimals), so discount + taxable = gross.
 */
class ApiLineDiscountPaiseTest extends SalesAuditCase
{
    public function test_line_discount_and_taxable_value_add_back_to_gross(): void
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/invoices', [
            'customer_id' => $this->local->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Cable', 'hsn_sac' => '8544', 'quantity' => 1, 'rate' => 100, 'discount' => 10.005, 'gst_rate' => 18]],
        ])->assertCreated();

        $item = Invoice::latest('id')->first()->items()->first();
        $this->assertEqualsWithDelta(100.00, round((float) $item->discount + (float) $item->amount, 2), 0.001,
            "discount {$item->discount} + taxable {$item->amount} does not equal qty x rate 100.00");
    }
}
