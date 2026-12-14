<?php

namespace Tests\Feature\SalesGst;

use App\Models\AdvanceAdjustment;
use App\Models\CustomerAdvance;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Services\Gstr3bBuilder;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * Advance for services received in October, adjusted in November.
 *
 * ₹11,800 received @ 18%, intra-state, tax included:
 *   value = 11,800 x 100 / 118 = 10,000; CGST 900; SGST 900.
 *   October GSTR-1 Table 11A: 10,000 / 900 / 900; GSTR-3B 3.1(a) +900 +900.
 *
 * November invoice ₹10,000 + 18% = ₹11,800; ₹5,900 of the advance set
 * against it (half): share of tax 900 x 5,900 / 11,800 = 450 each head,
 * value 5,900 - 900 = 5,000.
 *   November Table 11B: 5,000 / 450 / 450; GSTR-3B CGST 900 (invoice) - 450.
 *   Invoice: paid ₹5,900, balance ₹5,900.
 */
class CustomerAdvanceTest extends SalesGstTestCase
{
    private function recordAdvance(array $over = []): CustomerAdvance
    {
        $this->actingAs($this->user)->post(route('advances.store'), $over + [
            'customer_id' => $this->local->id,
            'received_on' => '2026-10-10',
            'amount' => 11800,
            'method' => 'upi',
            'reference_number' => 'UTR123',
            'supply_kind' => 'services',
            'gst_rate' => 18,
            'description' => 'Annual maintenance',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return CustomerAdvance::latest('id')->first();
    }

    private function g1(string $from, string $to): array
    {
        return app(Gstr1Builder::class)->build($this->company, Carbon::parse($from), Carbon::parse($to));
    }

    public function test_services_advance_is_taxed_in_11a_then_taken_back_in_11b_when_adjusted(): void
    {
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance();

        $this->assertSame('RV/26-27/0001', $adv->voucher_number);
        $this->assertEqualsWithDelta(10000.00, (float) $adv->taxable_value, 0.001);
        $this->assertEqualsWithDelta(900.00, (float) $adv->cgst, 0.001);
        $this->assertEqualsWithDelta(900.00, (float) $adv->sgst, 0.001);
        $this->assertEqualsWithDelta(0.00, (float) $adv->igst, 0.001);
        $this->assertFalse((bool) $adv->is_interstate);

        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertCount(1, $oct['at']);
        $this->assertEqualsWithDelta(10000.00, $oct['at'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(900.00, $oct['at'][0]['cgst'], 0.001);
        $this->assertSame([], $oct['atadj']);
        $oct3b = app(Gstr3bBuilder::class)->build($this->company, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $this->assertEqualsWithDelta(900.00, $oct3b['outward']['cgst'], 0.001, '3.1(a) carries the tax on the advance');
        $this->assertEqualsWithDelta(10000.00, $oct3b['outward']['taxable'], 0.001);

        // The voucher PDF renders.
        $this->actingAs($this->user)->get(route('advances.pdf', $adv))->assertOk();
        $this->actingAs($this->user)->get(route('advances.show', $adv))->assertOk()->assertSee('RV/26-27/0001');

        // November: invoice and adjustment.
        $this->at('2026-11-12 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-11-12', 10000));
        $this->assertEqualsWithDelta(11800.00, (float) $inv->grand_total, 0.001);
        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee('Adjust advance');

        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), [
            'customer_advance_id' => $adv->id, 'amount' => 5900,
        ])->assertSessionHasNoErrors()->assertRedirect(route('invoices.show', $inv));

        $inv->refresh();
        $this->assertEqualsWithDelta(5900.00, (float) $inv->paid_amount, 0.001);
        $this->assertEqualsWithDelta(5900.00, (float) $inv->balance, 0.001);
        $this->assertSame('partially_paid', $inv->status);

        $j = AdvanceAdjustment::firstOrFail();
        $this->assertEqualsWithDelta(5000.00, (float) $j->taxable_value, 0.001);
        $this->assertEqualsWithDelta(450.00, (float) $j->cgst, 0.001);
        $this->assertEqualsWithDelta(450.00, (float) $j->sgst, 0.001);
        $this->assertSame('RV/26-27/0001-A1', $j->payment->receipt_number);
        $this->assertEqualsWithDelta(5900.00, $adv->fresh()->remaining(), 0.001);

        $nov = $this->g1('2026-11-01', '2026-11-30');
        $this->assertSame([], $nov['at'], 'the October advance is not reported again');
        $this->assertCount(1, $nov['atadj']);
        $this->assertEqualsWithDelta(5000.00, $nov['atadj'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(450.00, $nov['atadj'][0]['cgst'], 0.001);
        $this->assertEqualsWithDelta(450.00, $nov['atadj'][0]['sgst'], 0.001);

        $nov3b = app(Gstr3bBuilder::class)->build($this->company, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
        $this->assertEqualsWithDelta(450.00, $nov3b['outward']['cgst'], 0.001, '900 on the invoice less 450 already paid on the advance');
        $this->assertEqualsWithDelta(5000.00, $nov3b['outward']['taxable'], 0.001);

        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for(Carbon::parse('2026-11-15')), $nov);
        $this->assertSame('27', $json['txpd'][0]['pos']);
        $this->assertSame('INTRA', $json['txpd'][0]['sply_ty']);
        $this->assertEqualsWithDelta(5000.00, $json['txpd'][0]['itms'][0]['ad_amt'], 0.001);
        $this->assertEqualsWithDelta(450.00, $json['txpd'][0]['itms'][0]['camt'], 0.001);
        $this->assertArrayNotHasKey('at', $json);

        // October is unchanged by the later adjustment.
        $octAgain = $this->g1('2026-10-01', '2026-10-31');
        $this->assertEqualsWithDelta(10000.00, $octAgain['at'][0]['taxable'], 0.001);

        // Ledger: the advance is one credit of 11,800; the receipt on the
        // invoice that only adjusts it is not counted again.
        $ledger = $this->actingAs($this->user)->get(route('customers.ledger', $this->local))->assertOk();
        $totals = $ledger->viewData('totals');
        $this->assertEqualsWithDelta(11800.00, $totals['invoiced'], 0.001);
        $this->assertEqualsWithDelta(11800.00, $totals['received'], 0.001);
        $this->assertEqualsWithDelta(0.00, $totals['outstanding'], 0.001);
        $this->assertCount(2, $ledger->viewData('entries'));
        // November only: the October advance is the opening credit.
        $period = $this->actingAs($this->user)->get(route('customers.ledger', ['customer' => $this->local, 'from' => '2026-11-01', 'to' => '2026-11-30']));
        $this->assertEqualsWithDelta(-11800.00, $period->viewData('totals')['opening'], 0.001);
        $this->assertEqualsWithDelta(0.00, $period->viewData('totals')['outstanding'], 0.001);
        $this->actingAs($this->user)->get(route('customers.ledger.pdf', $this->local))->assertOk();

        // An adjusted advance cannot be deleted.
        $this->actingAs($this->user)->delete(route('advances.destroy', $adv))->assertSessionHas('error');
        $this->assertNotNull($adv->fresh());
    }

    public function test_adjustment_is_dated_in_the_invoice_period_unless_that_return_is_filed(): void
    {
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance();

        // Invoice dated 28 November, advance set against it on 3 December:
        // Table 11B belongs to November, the month of the invoice.
        $this->at('2026-11-28 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-11-28', 10000));
        $this->at('2026-12-03 10:00');
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), [
            'customer_advance_id' => $adv->id, 'amount' => 5900,
        ])->assertSessionHasNoErrors();
        $j = AdvanceAdjustment::latest('id')->firstOrFail();
        $this->assertSame('2026-11-28', $j->adjusted_on->toDateString());
        $this->assertSame('2026-11-28', $j->payment->received_at->toDateString());
        $this->assertCount(1, $this->g1('2026-11-01', '2026-11-30')['atadj']);
        $this->assertSame([], $this->g1('2026-12-01', '2026-12-31')['atadj']);

        // Once November's GSTR-1 is filed, the rest goes to December.
        $this->actingAs($this->user)->from(route('finance.returns', ['month' => '2026-11']))->post(route('finance.returns.filed'),
            ['return_type' => 'gstr1', 'month' => '2026-11', 'filed_on' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), [
            'customer_advance_id' => $adv->id, 'amount' => 5900,
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-03', AdvanceAdjustment::latest('id')->first()->adjusted_on->toDateString());
        $this->assertCount(1, $this->g1('2026-12-01', '2026-12-31')['atadj']);
    }

    public function test_advance_adjusted_in_its_own_month_is_reported_net(): void
    {
        $this->at('2026-11-20 10:00');
        $adv = $this->recordAdvance(['received_on' => '2026-11-02']);
        $inv = $this->issue($this->draft($this->local, '2026-11-20', 10000));
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), [
            'customer_advance_id' => $adv->id, 'amount' => 11800,
        ])->assertSessionHasNoErrors();

        $this->assertSame('paid', $inv->fresh()->status);
        $nov = $this->g1('2026-11-01', '2026-11-30');
        $this->assertSame([], $nov['at'], 'fully adjusted in the same month: nothing left for 11A');
        $this->assertSame([], $nov['atadj'], 'and nothing to take back in 11B');
        $this->assertEqualsWithDelta(0.00, $nov['summary']['adv_cgst'], 0.001);
    }

    public function test_refund_of_an_advance_gets_a_voucher_and_comes_off_table_11(): void
    {
        // October: ₹11,800 for services (10,000 + 900 + 900).
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance();

        // Refunded in the same month: netted in October's 11A.
        $this->at('2026-10-25 10:00');
        $this->actingAs($this->user)->post(route('advances.refunds.store', $adv), [
            'refunded_on' => '2026-10-20', 'amount' => 2360, 'method' => 'neft', 'reference_number' => 'N123', 'reason' => 'Scope reduced',
        ])->assertSessionHasNoErrors()->assertRedirect(route('advances.show', $adv));
        $first = \App\Models\AdvanceRefund::firstOrFail();
        $this->assertSame('RFV/26-27/0001', $first->voucher_number);
        $this->assertEqualsWithDelta(2000.00, (float) $first->taxable_value, 0.001);
        $this->assertEqualsWithDelta(180.00, (float) $first->cgst, 0.001);
        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertEqualsWithDelta(8000.00, $oct['at'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(720.00, $oct['at'][0]['cgst'], 0.001);

        // November: the rest refunded; the tax comes back in 11B.
        $this->at('2026-11-05 10:00');
        $this->actingAs($this->user)->post(route('advances.refunds.store', $adv), [
            'refunded_on' => '2026-11-05', 'amount' => 9440, 'method' => 'upi',
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0.00, $adv->fresh()->remaining(), 0.001);
        $nov = $this->g1('2026-11-01', '2026-11-30');
        $this->assertCount(1, $nov['atadj']);
        $this->assertEqualsWithDelta(8000.00, $nov['atadj'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(720.00, $nov['atadj'][0]['cgst'], 0.001);
        $this->assertEqualsWithDelta(720.00, $nov['atadj'][0]['sgst'], 0.001);

        // More than is left is refused; a refund before the advance is refused.
        $this->actingAs($this->user)->post(route('advances.refunds.store', $adv), [
            'refunded_on' => '2026-11-05', 'amount' => 1, 'method' => 'upi',
        ])->assertSessionHasErrors('amount');

        // The voucher PDF and the page render.
        $second = \App\Models\AdvanceRefund::latest('id')->first();
        $this->actingAs($this->user)->get(route('advances.refunds.pdf', [$adv, $second]))->assertOk();
        $this->actingAs($this->user)->get(route('advances.show', $adv))->assertOk()
            ->assertSee('RFV/26-27/0002')->assertDontSee('Record refund');

        // Ledger: the money came in and went back out, nothing is owed.
        $ledger = $this->actingAs($this->user)->get(route('customers.ledger', $this->local))->assertOk();
        $this->assertEqualsWithDelta(0.00, $ledger->viewData('totals')['outstanding'], 0.001);
        $this->assertEqualsWithDelta(0.00, $ledger->viewData('totals')['received'], 0.001);

        // An advance with refunds cannot be deleted; a refund can be removed.
        $this->actingAs($this->user)->delete(route('advances.destroy', $adv))->assertSessionHas('error');
        $this->actingAs($this->user)->delete(route('advances.refunds.destroy', [$adv, $second]))->assertSessionHas('status');
        $this->assertEqualsWithDelta(9440.00, $adv->fresh()->remaining(), 0.001);
    }

    public function test_goods_advance_carries_no_gst(): void
    {
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance(['supply_kind' => 'goods', 'gst_rate' => null, 'amount' => 50000]);

        $this->assertEqualsWithDelta(50000.00, (float) $adv->taxable_value, 0.001);
        $this->assertEqualsWithDelta(0.00, $adv->totalTax(), 0.001);
        $this->assertSame([], $this->g1('2026-10-01', '2026-10-31')['at']);
        $this->actingAs($this->user)->get(route('advances.pdf', $adv))->assertOk();

        // Not adjusted yet, so it can be deleted.
        $this->actingAs($this->user)->delete(route('advances.destroy', $adv))->assertRedirect(route('advances.index'));
        $this->assertNull($adv->fresh());
    }

    public function test_interstate_advance_is_igst_and_cannot_go_to_another_customer(): void
    {
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance(['customer_id' => $this->gujarat->id, 'amount' => 1180]);
        $this->assertTrue((bool) $adv->is_interstate);
        $this->assertEqualsWithDelta(180.00, (float) $adv->igst, 0.001);
        $this->assertEqualsWithDelta(1000.00, (float) $adv->taxable_value, 0.001);

        $inv = $this->issue($this->draft($this->local, '2026-10-15', 1000));
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), [
            'customer_advance_id' => $adv->id, 'amount' => 100,
        ])->assertSessionHas('error');
        $this->assertSame(0, AdvanceAdjustment::count());
    }

    public function test_pages_and_exports_render_with_advances(): void
    {
        $this->at('2026-11-15 10:00');
        $this->recordAdvance(['received_on' => '2026-10-10']);

        $this->actingAs($this->user)->get(route('advances.index'))->assertOk()->assertSee('RV/26-27/0001');
        $this->actingAs($this->user)->get(route('advances.create', ['customer' => $this->local->id]))->assertOk();
        $this->actingAs($this->user)->get(route('finance.aging'))->assertOk()->assertSee('Advances not yet adjusted');
        $this->actingAs($this->user)->get(route('finance.gstr1', ['month' => '2026-10']))->assertOk()->assertSee('Advances received (services)');
        $this->actingAs($this->user)->get(route('finance.gstr1.export.xlsx', ['month' => '2026-10']))->assertOk();
        $json = $this->actingAs($this->user)->get(route('finance.gstr1.export.json', ['month' => '2026-10']))->assertOk();
        $body = json_decode($json->streamedContent() ?: $json->getContent(), true);
        $this->assertEqualsWithDelta(10000.00, $body['at'][0]['itms'][0]['ad_amt'], 0.001);
    }

    public function test_another_user_cannot_see_the_voucher(): void
    {
        $this->at('2026-10-15 10:00');
        $adv = $this->recordAdvance();
        $other = \App\Models\User::factory()->create();
        \App\Models\Company::factory()->create(['user_id' => $other->id, 'state_id' => $this->mh->id]);

        $this->actingAs($other)->get(route('advances.pdf', $adv))->assertForbidden();
    }
}
