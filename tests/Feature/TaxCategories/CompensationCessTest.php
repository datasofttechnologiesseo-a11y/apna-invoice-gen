<?php

namespace Tests\Feature\TaxCategories;

use App\Services\EInvoiceJson;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Services\Gstr3bBuilder;
use App\Support\ReturnPeriod;

/**
 * Compensation cess (ad valorem) on a line: computed on the taxable value,
 * printed, and reported in GSTR-1, GSTR-3B 3.1(a) and the e-invoice. Pan
 * masala at 28% GST plus 60% cess (Notfn 1/2017-Compensation Cess (Rate)),
 * which GST 2.0 left in place until the cess ends.
 *
 * Hand working, 10 units x Rs 1,000 = taxable 10,000:
 *   within the state  CGST 14% 1,400 + SGST 14% 1,400 + cess 60% 6,000 = 18,800
 */
class CompensationCessTest extends TaxCategoryTestCase
{
    private function panMasala(array $extra = []): array
    {
        return array_merge([
            'description' => 'Pan masala 10 g', 'hsn_sac' => '21069020', 'quantity' => 10, 'unit' => 'NOS',
            'rate' => 1000, 'gst_rate' => 28, 'cess_rate' => 60,
        ], $extra);
    }

    public function test_cess_is_charged_on_the_taxable_value_and_added_to_the_total(): void
    {
        $inv = $this->issue($this->registered, [$this->panMasala()]);
        $line = $inv->items->first();

        $this->assertEqualsWithDelta(60.0, (float) $line->cess_rate, 0.001);
        $this->assertEqualsWithDelta(6000.0, (float) $line->cess_amount, 0.001);
        $this->assertEqualsWithDelta(18800.0, (float) $line->total, 0.001);
        $this->assertEqualsWithDelta(1400.0, (float) $inv->total_cgst, 0.001);
        $this->assertEqualsWithDelta(2800.0, (float) $inv->total_tax, 0.001, 'cess is not part of CGST + SGST + IGST');
        $this->assertEqualsWithDelta(6000.0, (float) $inv->total_cess, 0.001);
        $this->assertEqualsWithDelta(18800.0, (float) $inv->grand_total, 0.001);

        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()
            ->assertSee('Compensation cess')->assertSee('6,000');
    }

    public function test_cess_reaches_gstr1_gstr3b_and_the_e_invoice(): void
    {
        $inv = $this->issue($this->registered, [$this->panMasala()]);
        // A B2C sale in the state: 2 x 1,000, cess 1,200, goes to B2CS.
        $this->issue($this->walkIn, [$this->panMasala(['quantity' => 2])]);

        [$from, $to] = $this->december();
        $g1 = app(Gstr1Builder::class)->build($this->company, $from, $to);
        $this->assertEqualsWithDelta(6000.0, $g1['b2b'][0]['cess'], 0.001);
        $this->assertEqualsWithDelta(1200.0, $g1['b2cs'][0]['cess'], 0.001);
        $hsn = collect($g1['hsn'])->keyBy('tab');
        $this->assertEqualsWithDelta(6000.0, $hsn['B2B']['cess'], 0.001);
        $this->assertEqualsWithDelta(1200.0, $hsn['B2C']['cess'], 0.001);
        $this->assertEqualsWithDelta(7200.0, $g1['summary']['cess'], 0.001);

        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for($from), $g1);
        $this->assertSame(6000.0, $json['b2b'][0]['inv'][0]['itms'][0]['itm_det']['csamt']);
        $this->assertSame(1200.0, $json['b2cs'][0]['csamt']);
        $this->assertSame(6000.0, $json['hsn']['hsn_b2b'][0]['csamt']);

        $g3b = app(Gstr3bBuilder::class)->build($this->company, $from, $to);
        $this->assertEqualsWithDelta(7200.0, $g3b['outward_cess'], 0.001);
        $this->assertEqualsWithDelta(7200.0, $g3b['cess_cash'], 0.001);

        $e = app(EInvoiceJson::class)->build($inv);
        $item = $e['ItemList'][0];
        $this->assertSame(60, $item['CesRt']);
        $this->assertSame(6000.0, $item['CesAmt']);
        $this->assertSame(18800.0, $item['TotItemVal']);
        $this->assertSame(6000.0, $e['ValDtls']['CesVal']);
        $this->assertSame(18800.0, $e['ValDtls']['TotInvVal']);
    }

    public function test_an_invoice_without_cess_files_exactly_as_before(): void
    {
        $inv = $this->issue($this->registered, [$this->line(1000, 18, 'taxable', ['hsn_sac' => '85371000'])]);

        $e = app(EInvoiceJson::class)->build($inv);
        $this->assertSame(0, $e['ItemList'][0]['CesRt']);
        $this->assertSame(0, $e['ItemList'][0]['CesAmt']);
        $this->assertSame(0, $e['ValDtls']['CesVal']);
        $this->assertSame(1180.0, $e['ValDtls']['TotInvVal']);

        [$from, $to] = $this->december();
        $g1 = app(Gstr1Builder::class)->build($this->company, $from, $to);
        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for($from), $g1);
        $this->assertSame(0.0, $json['b2b'][0]['inv'][0]['itms'][0]['itm_det']['csamt']);
        $this->assertEqualsWithDelta(0.0, (float) $inv->total_cess, 0.001);

        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertDontSee('Compensation cess');
    }

    public function test_no_cess_is_collected_under_reverse_charge_or_on_a_nil_line(): void
    {
        $rcm = $this->issue($this->registered, [$this->panMasala()], ['reverse_charge' => 1]);
        $this->assertEqualsWithDelta(0.0, (float) $rcm->total_cess, 0.001);
        $this->assertEqualsWithDelta(10000.0, (float) $rcm->grand_total, 0.001);
        $this->assertEqualsWithDelta(60.0, (float) $rcm->items->first()->cess_rate, 0.001, 'the rate stays on the line');

        $nil = $this->issue($this->walkIn, [$this->line(500, 0, 'nil', ['cess_rate' => 60])]);
        $this->assertEqualsWithDelta(0.0, (float) $nil->total_cess, 0.001);
        $this->assertEqualsWithDelta(500.0, (float) $nil->grand_total, 0.001);
    }
}
