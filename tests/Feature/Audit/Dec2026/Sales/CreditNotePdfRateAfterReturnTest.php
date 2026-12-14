<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use App\Models\CreditNote;
use App\Support\NumberToWords;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Rule 53(1A) needs the rate of tax on a credit note. After a sales return
 * (a note with lines), CreditNoteSplit and GSTR-1 put a later amount-only
 * note on what is still left on each line. The credit-note PDF still prints
 * the rate breakdown pro rata over the WHOLE invoice.
 *
 *   Rack Rs 1,000 @18% + rice Rs 1,000 @5% (intra-state). Rack returned
 *   (note 1). Then a Rs 525 price cut (note 2): stored taxable 500,
 *   CGST 12.50 + SGST 12.50 (5% only). PDF of note 2: "18% on Rs 250,
 *   5% on Rs 250" - a rate split that would mean Rs 51.50 of tax.
 *   Correct: "5%" on Rs 500.
 */
class CreditNotePdfRateAfterReturnTest extends SalesAuditCase
{
    public function test_price_cut_after_a_return_prints_the_rate_it_was_taxed_at(): void
    {
        if (! CreditNote::linesAvailable()) {
            $this->markTestSkipped('credit note lines not migrated');
        }
        $inv = $this->issue($this->draft([
            ['description' => 'Steel rack', 'hsn_sac' => '9403', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18],
            ['description' => 'Rice', 'hsn_sac' => '1006', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 5],
        ]));
        $rack = $inv->items->firstWhere('description', 'Steel rack');

        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => now()->toDateString(), 'reason' => 'sales_return', 'lines' => [$rack->id => 1],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv->fresh()), [
            'credit_note_date' => now()->toDateString(), 'reason' => 'post_sale_discount', 'amount' => 525,
        ])->assertSessionHasNoErrors();

        $cut = CreditNote::latest('id')->first();
        $this->assertEqualsWithDelta(500.0, (float) $cut->taxable_value, 0.01, 'precondition: note 2 taxable');
        $this->assertEqualsWithDelta(25.0, (float) $cut->total_cgst + (float) $cut->total_sgst, 0.01, 'precondition: note 2 is 5% tax only');

        $cut->load(['items', 'invoice.items', 'invoice.customer.state', 'invoice.company.state', 'invoice.placeOfSupply']);
        $html = view('credit-notes.pdf', [
            'creditNote' => $cut, 'amountInWords' => NumberToWords::indianRupees((float) $cut->amount), 'print' => true,
        ])->render();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringNotContainsString('18% on ₹ 250 ', $text, 'note 2 PDF prints an 18% share the note never reversed');
    }
}
