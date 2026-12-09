<?php

namespace Tests\Feature\TaxCategories;

use App\Services\EInvoiceJson;

/**
 * Non-GST lines (petrol, alcohol for human use) are not supplies the IRP
 * registers. They stay off the e-invoice item list, their value goes in
 * "other charges" so the total matches the invoice, and an invoice of
 * non-GST lines only needs no e-invoice.
 *
 * Mixed invoice: switchgear 10,000 @ 18% (CGST 900, SGST 900) + diesel 2,000
 * non-GST. Items: 1 line, AssVal 10,000; OthChrg 2,000; TotInvVal 13,800.
 */
class NonGstEInvoiceTest extends TaxCategoryTestCase
{
    public function test_non_gst_lines_go_in_other_charges_and_alone_need_no_irn(): void
    {
        $mixed = $this->issue($this->registered, [
            $this->line(10000, 18, 'taxable', ['description' => 'Switchgear', 'hsn_sac' => '85371000']),
            $this->line(2000, 0, 'non_gst', ['description' => 'High speed diesel', 'hsn_sac' => '27101944']),
        ]);
        $this->assertTrue(EInvoiceJson::covers($mixed));
        $json = app(EInvoiceJson::class)->build($mixed);
        $this->assertCount(1, $json['ItemList']);
        $this->assertSame('Switchgear', $json['ItemList'][0]['PrdDesc']);
        $this->assertEqualsWithDelta(10000.0, $json['ValDtls']['AssVal'], 0.001);
        $this->assertEqualsWithDelta(2000.0, $json['ValDtls']['OthChrg'], 0.001);
        $this->assertEqualsWithDelta((float) $mixed->grand_total, $json['ValDtls']['TotInvVal'], 0.001);
        $this->assertStringContainsString('1 non-GST line is left off', implode(' ', app(EInvoiceJson::class)->check($mixed)['warnings']));

        $only = $this->issue($this->registered, [
            $this->line(5000, 0, 'non_gst', ['description' => 'Petrol', 'hsn_sac' => '27101241']),
        ]);
        $this->assertFalse(EInvoiceJson::covers($only));
        $this->assertContains('Every line on this invoice is outside GST, so no e-invoice is needed.', app(EInvoiceJson::class)->check($only)['errors']);
    }
}
