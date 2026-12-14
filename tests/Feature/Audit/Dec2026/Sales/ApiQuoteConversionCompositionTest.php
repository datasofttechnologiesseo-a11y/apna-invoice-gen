<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use App\Models\Invoice;
use App\Models\Quotation;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * s.10(4) CGST Act: a composition dealer "shall not collect any tax". The web
 * "Convert to invoice" passes the composition flag to the calculator; the
 * app's (API) convert passes `false`, so the draft carries CGST/SGST at the
 * line rate. Issuing it then prints a Bill of Supply that collects GST.
 */
class ApiQuoteConversionCompositionTest extends SalesAuditCase
{
    public function test_api_quote_conversion_by_composition_dealer_charges_no_tax(): void
    {
        $this->company->forceFill(['composition_dealer' => true])->save();

        $this->actingAs($this->user)->post(route('quotations.store'), [
            'customer_id' => $this->local->id,
            'quote_date' => now()->toDateString(),
            'items' => [['description' => 'Cement bag', 'hsn_sac' => '2523', 'quantity' => 10, 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $quote = Quotation::latest('id')->first();
        $this->assertEqualsWithDelta(0.0, (float) $quote->total_tax, 0.001, 'precondition: the quote itself carries no tax');

        Sanctum::actingAs($this->user);
        $this->postJson("/api/quotations/{$quote->id}/convert")->assertSuccessful();
        $inv = Invoice::latest('id')->first();

        $this->postJson("/api/invoices/{$inv->id}/finalize")->assertSuccessful();
        $inv->refresh();

        $this->assertSame('Bill of Supply', $inv->documentTitle());
        $this->assertEqualsWithDelta(0.0, (float) $inv->total_tax, 0.001, 'API conversion charged GST on a composition bill of supply');
        $this->assertEqualsWithDelta(10000.0, (float) $inv->grand_total, 0.001);
    }
}
