<?php

namespace Tests\Feature\SalesGst;

use App\Http\Resources\InvoiceResource;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * Place of supply chosen on the invoice instead of the customer's state.
 * A Maharashtra business bills a Gujarat buyer for a service performed on
 * a Pune property: place of supply Maharashtra (s.12(3) IGST Act), so CGST +
 * SGST, not IGST.
 *
 * ₹10,000 @ 18%: CGST 900, SGST 900, IGST 0, total ₹11,800.
 */
class PlaceOfSupplyOverrideTest extends SalesGstTestCase
{
    public function test_override_switches_the_tax_to_cgst_and_sgst_and_reaches_gstr1(): void
    {
        $this->at('2026-11-10 11:00');
        $draft = $this->draft($this->gujarat, '2026-11-10', 10000, ['place_of_supply_override_id' => $this->mh->id]);

        $this->assertSame($this->mh->id, (int) $draft->place_of_supply_override_id);
        $this->assertSame($this->mh->id, (int) $draft->place_of_supply_state_id);
        $this->assertFalse((bool) $draft->is_interstate);
        $this->assertEqualsWithDelta(900.00, (float) $draft->total_cgst, 0.001);
        $this->assertEqualsWithDelta(900.00, (float) $draft->total_sgst, 0.001);
        $this->assertEqualsWithDelta(0.00, (float) $draft->total_igst, 0.001);
        $this->assertEqualsWithDelta(11800.00, (float) $draft->grand_total, 0.001);

        $inv = $this->issue($draft);
        $this->assertSame($this->mh->id, (int) $inv->place_of_supply_state_id, 'issuing keeps the chosen place of supply');
        $this->assertEqualsWithDelta(900.00, (float) $inv->total_cgst, 0.001);

        $g1 = app(Gstr1Builder::class)->build($this->company, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
        $this->assertCount(1, $g1['b2b']);
        $this->assertStringStartsWith('27', $g1['b2b'][0]['pos']);
        $this->assertEqualsWithDelta(900.00, $g1['b2b'][0]['cgst'], 0.001);
        $this->assertEqualsWithDelta(0.00, $g1['b2b'][0]['igst'], 0.001);

        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for(Carbon::parse('2026-11-15')), $g1);
        $this->assertSame('27', $json['b2b'][0]['inv'][0]['pos']);

        $api = (new InvoiceResource($inv->fresh()))->toArray(request());
        $this->assertSame($this->mh->id, $api['place_of_supply_override_id']);
    }

    public function test_no_override_keeps_the_customer_state_and_igst(): void
    {
        $this->at('2026-11-10 11:00');
        $draft = $this->draft($this->gujarat, '2026-11-10', 10000);

        $this->assertNull($draft->place_of_supply_override_id);
        $this->assertSame($this->gj->id, (int) $draft->place_of_supply_state_id);
        $this->assertEqualsWithDelta(1800.00, (float) $draft->total_igst, 0.001);
        $this->assertEqualsWithDelta(0.00, (float) $draft->total_cgst, 0.001);
    }

    public function test_choosing_the_customer_state_stores_no_override(): void
    {
        $this->at('2026-11-10 11:00');
        $draft = $this->draft($this->gujarat, '2026-11-10', 10000, ['place_of_supply_override_id' => $this->gj->id]);

        $this->assertNull($draft->place_of_supply_override_id);
        $this->assertEqualsWithDelta(1800.00, (float) $draft->total_igst, 0.001);
    }

    public function test_an_update_without_the_field_keeps_the_override_and_clearing_it_drops_it(): void
    {
        $this->at('2026-11-10 11:00');
        $draft = $this->draft($this->gujarat, '2026-11-10', 10000, ['place_of_supply_override_id' => $this->mh->id]);
        $base = [
            'customer_id' => $this->gujarat->id, 'invoice_date' => '2026-11-10', 'due_date' => '2026-11-10',
            'items' => [['description' => 'Consulting', 'hsn_sac' => '998311', 'quantity' => 1, 'rate' => 20000, 'gst_rate' => 18]],
        ];

        $this->actingAs($this->user)->put(route('invoices.update', $draft), $base)->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertSame($this->mh->id, (int) $draft->place_of_supply_override_id);
        $this->assertEqualsWithDelta(1800.00, (float) $draft->total_cgst, 0.001);

        $this->actingAs($this->user)->put(route('invoices.update', $draft), $base + ['place_of_supply_override_id' => ''])->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertNull($draft->place_of_supply_override_id);
        $this->assertEqualsWithDelta(3600.00, (float) $draft->total_igst, 0.001);
    }
}
