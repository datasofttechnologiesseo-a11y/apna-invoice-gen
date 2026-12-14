<?php

namespace Tests\Feature\TaxCategories;

use App\Services\EInvoiceJson;
use App\Services\Gstr1Builder;

/**
 * Compensation cess at a fixed amount per unit, alone or on top of a rate.
 *
 * Coal: 10 tonnes at 2,000, GST 5%, cess Rs 400 a tonne
 *   taxable 20,000; CGST 500 + SGST 500; cess 4,000; total 25,000.
 * Cigarettes: 2 (thousand sticks) at 10,000, GST 28%, cess 5% + Rs 2,076 per thousand
 *   taxable 20,000; cess 1,000 + 4,152 = 5,152.
 */
class CessPerUnitTest extends TaxCategoryTestCase
{
    public function test_cess_per_unit_is_charged_reported_and_sent_as_non_ad_valorem(): void
    {
        $coal = $this->issue($this->registered, [
            $this->line(2000, 5, 'taxable', ['description' => 'Steam coal', 'hsn_sac' => '27011920', 'quantity' => 10, 'unit' => 'TON', 'cess_per_unit' => 400]),
        ]);
        $line = $coal->items->first();
        $this->assertEqualsWithDelta(4000.0, (float) $line->cess_amount, 0.001);
        $this->assertEqualsWithDelta(400.0, (float) $line->cess_per_unit, 0.001);
        $this->assertEqualsWithDelta(25000.0, (float) $coal->grand_total, 0.001);

        [$from, $to] = $this->december();
        $d = app(Gstr1Builder::class)->build($this->company->fresh(), $from, $to);
        $this->assertEqualsWithDelta(4000.0, $d['b2b'][0]['cess'], 0.001);
        $this->assertEqualsWithDelta(4000.0, $d['summary']['cess'], 0.001);

        $json = app(EInvoiceJson::class)->build($coal);
        $this->assertEqualsWithDelta(4000.0, $json['ItemList'][0]['CesNonAdvlAmt'], 0.001);
        $this->assertEqualsWithDelta(0.0, $json['ItemList'][0]['CesAmt'] ?? 0, 0.001);
        $this->assertEqualsWithDelta(4000.0, $json['ValDtls']['CesVal'], 0.001);
        $this->assertEqualsWithDelta(25000.0, $json['ValDtls']['TotInvVal'], 0.001);

        $cig = $this->issue($this->registered, [
            $this->line(10000, 28, 'taxable', ['description' => 'Cigarettes', 'hsn_sac' => '24022090', 'quantity' => 2, 'unit' => 'THD', 'cess_rate' => 5, 'cess_per_unit' => 2076]),
        ]);
        $this->assertEqualsWithDelta(5152.0, (float) $cig->items->first()->cess_amount, 0.001);
        $json = app(EInvoiceJson::class)->build($cig);
        $this->assertEqualsWithDelta(4152.0, $json['ItemList'][0]['CesNonAdvlAmt'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $json['ItemList'][0]['CesAmt'], 0.001);
    }

    public function test_the_item_master_carries_cess_per_unit(): void
    {
        $this->actingAs($this->user)->post(route('products.store'), [
            'name' => 'Steam coal', 'kind' => 'goods', 'hsn_sac' => '27011920', 'unit' => 'TON', 'rate' => 2000, 'gst_rate' => 5,
            'cess_per_unit' => 400,
        ])->assertSessionHasNoErrors();
        $p = \App\Models\Product::where('name', 'Steam coal')->firstOrFail();
        $this->assertEqualsWithDelta(400.0, (float) $p->cess_per_unit, 0.001);
        $this->get(route('products.edit', $p))->assertOk()->assertSee('Cess per unit');
    }
}
