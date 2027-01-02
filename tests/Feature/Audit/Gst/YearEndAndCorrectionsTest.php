<?php

namespace Tests\Feature\Audit\Gst;

use App\Models\CreditNote;
use App\Models\PlanPayment;
use App\Models\PurchaseBill;
use App\Models\SupplierNote;
use App\Models\User;
use App\Services\Gstr2bMatcher;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** What happens around 1 April, and after a document or a filed return is corrected. */
class YearEndAndCorrectionsTest extends TestCase
{
    use BuildsGstBooks, RefreshDatabase;

    private const BUYER = '27PQRST1234U1Z1';

    private function pdf($invoice): string
    {
        return view('invoices.pdf', ['invoice' => $invoice->fresh(['items', 'customer.state', 'company.state', 'placeOfSupply']),
            'amountInWords' => 'x', 'style' => 'classic', 'print' => true, 'copyLabels' => ['Original for recipient']])->render();
    }

    private function filed(string $type, string $on, string $month): void
    {
        $this->at($on);
        $this->actingAs($this->user)->from('/')->post(route('finance.returns.filed'), ['return_type' => $type, 'month' => $month, 'filed_on' => substr($on, 0, 10)])
            ->assertSessionHasNoErrors();
    }

    public function test_an_issued_invoice_keeps_the_business_it_was_issued_by(): void
    {
        $this->setUpBooks('2026-12-20 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $inv = $this->issue('i', 'b', '2026-12-20 10:00', [$this->l('Rack', '9403', 1, 1000, 18)]);
        $gstin = $this->company->gstin;
        $name = $this->company->name;

        $this->company->forceFill(['gstin' => null, 'name' => 'New Name LLP', 'state_id' => $this->st['KA']->id, 'phone' => '9811122233'])->save();

        $html = $this->pdf($inv);
        $this->assertStringContainsString($gstin, $html);
        $this->assertStringContainsString(e($name), $html);
        $this->assertStringNotContainsString('New Name LLP', $html);
        $this->assertStringContainsString('9811122233', $html, 'how to reach the business is always today\'s');
        $this->assertSame('Tax Invoice', $inv->fresh()->documentTitle());
        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee($gstin);
        $this->assertSame('New Name LLP', $this->company->fresh()->name, 'reading the invoice saves nothing');
    }

    public function test_joining_composition_does_not_change_invoices_that_charged_gst(): void
    {
        $this->setUpBooks('2027-03-01 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $inv = $this->issue('i', 'b', '2027-03-20 10:00', [$this->l('Rack', '9403', 1, 1000, 18)]);
        $old = $this->issue('o', 'b', '2027-03-21 10:00', [$this->l('Rack', '9403', 1, 1000, 18)]);
        $old->forceFill(['company_snapshot' => null])->save(); // issued before the details were kept
        $this->at('2027-04-02 10:00');
        $this->company->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();

        foreach ([$inv, $old] as $i) {
            $html = $this->pdf($i);
            $this->assertStringContainsString('Tax Invoice', $html);
            $this->assertStringNotContainsString('Bill of Supply', $html);
            $this->assertStringNotContainsString('Composition taxable person', $html);
        }
    }

    public function test_the_last_months_before_composition_still_have_their_returns(): void
    {
        $this->setUpBooks('2027-03-01 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $this->issue('i', 'b', '2027-03-10 10:00', [$this->l('Rack', '9403', 1, 100000, 18)]);
        $this->at('2027-04-02 10:00');
        $this->company->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $me = $this->actingAs($this->user->fresh());

        foreach (['finance.gstr1', 'finance.gstr3b', 'finance.gstr1.export.json', 'finance.gstr1.export'] as $r) {
            if (\Route::has($r)) {
                $me->get(route($r, ['month' => '2027-03']))->assertOk();
            }
        }
        $me->get(route('finance.returns', ['month' => '2027-03']))->assertOk()->assertViewHas('g3b')->assertDontSee('CMP-08 for');
        $me->get(route('finance.returns', ['month' => '2027-04']))->assertOk()->assertViewHas('composition');
        $me->get(route('finance.gstr1', ['month' => '2027-04']))->assertRedirect();
        $me->get(route('finance.returns.annual', ['fy' => 2026]))->assertOk()->assertViewHas('type', 'gstr9');
        $me->get(route('finance.returns.annual', ['fy' => 2027]))->assertOk()->assertViewHas('type', 'gstr4');
    }

    public function test_a_supplier_may_use_the_same_numbers_again_next_year(): void
    {
        $this->setUpBooks('2026-01-05 10:00');
        $this->vendor('v', 'MH', self::BUYER, 'Mumbai Metals');
        $first = $this->bill('v', '2026-02-10 10:00', '1', [$this->l('G', '7208', 1, 10000, 18)]);
        $post = fn () => $this->actingAs($this->user)->post(route('purchases.store'), ['vendor_id' => $this->vend['v']->id, 'bill_number' => '1',
            'bill_date' => $this->today(), 'itc_eligible' => 1, 'reverse_charge' => 0, 'expense_category' => 'purchases', 'items' => [$this->l('G', '7208', 1, 25000, 18)]]);

        $this->at('2026-03-20 10:00');
        $post()->assertSessionHasErrors('bill_number');
        $this->at('2026-04-05 10:00');
        $post()->assertSessionHasNoErrors();
        $second = PurchaseBill::latest('id')->first();
        $post()->assertSessionHasErrors('bill_number');
        $this->assertSame(2, PurchaseBill::count());

        // Their credit notes too.
        foreach ([[$first, '2026-03-20 10:00'], [$second, '2026-05-10 10:00']] as [$bill, $on]) {
            $this->at($on);
            $this->actingAs($this->user)->post(route('purchases.notes.store', $bill), ['kind' => 'credit', 'note_number' => 'CN1',
                'note_date' => $this->today(), 'taxable_value' => 100, 'reason' => 'discount'])->assertSessionHasNoErrors();
        }
        $this->assertSame(2, SupplierNote::count());

        // GSTR-2B for April means the April invoice.
        $this->at('2026-05-15 10:00');
        $this->uploadJson2b(json_encode(['data' => ['gstin' => $this->company->gstin, 'rtnprd' => '042026', 'docdata' => ['b2b' => [['ctin' => self::BUYER,
            'trdnm' => 'MM', 'supprd' => '042026', 'supfildt' => '11-05-2026', 'inv' => [['inum' => '1', 'typ' => 'R', 'dt' => '05-04-2026', 'val' => 29500,
                'pos' => '27', 'rev' => 'N', 'itcavl' => 'Y', 'items' => [['num' => 1, 'rt' => 18, 'txval' => 25000, 'igst' => 0, 'cgst' => 2250, 'sgst' => 2250, 'cess' => 0]]]]]]]]]));
        $m = app(Gstr2bMatcher::class)->match($this->company->fresh(), '2026-04');
        $this->assertCount(1, $m['matched']);
        $this->assertSame($second->id, $m['matched'][0]['bill']->id);
        $this->assertSame([], $m['not_in_2b']);
    }

    public function test_an_expense_recorded_after_its_credit_limit_claims_nothing(): void
    {
        $this->setUpBooks('2027-01-02 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $this->issue('i', 'b', '2027-01-02 10:00', [$this->l('Rack', '9403', 1, 200000, 18)]);
        $before = $this->gstr3bPage('2027-01');
        $add = fn (string $date) => $this->actingAs($this->user)->post(route('finance.expenses.store'), ['entry_date' => $date, 'category' => 'office_supplies',
            'vendor_name' => 'X', 'description' => 'Old', 'amount' => 100000, 'gst_amount' => 18000, 'itc_eligible' => 1])->assertSessionHasNoErrors();

        $add('2025-02-10'); // credit ended with the returns filed by 30 November 2025
        $after = $this->gstr3bPage('2027-01');
        $this->assertSame($before['netCash'], $after['netCash']);
        $this->assertEquals(18000, $this->gstr3bPage('2025-02')['itc_time_barred']['total']);

        $add('2026-12-10'); // in time
        $this->assertEquals(18000, $this->gstr3bPage('2026-12')['itc']['cgst'] + $this->gstr3bPage('2026-12')['itc']['sgst']);
    }

    public function test_a_credit_note_is_not_reversed_from_under_a_later_one(): void
    {
        $this->setUpBooks('2026-12-01 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $inv = $this->issue('i', 'b', '2026-12-01 10:00', [$this->l('Rice', '1006', 1, 10000, 5), $this->l('Rack', '9403', 1, 10000, 18)]);
        $this->at('2026-12-05 10:00');
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), ['credit_note_date' => '2026-12-05', 'reason' => 'sales_return', 'lines' => [$inv->items[1]->id => 1]]);
        $first = CreditNote::latest('id')->first();
        $second = $this->creditNote('c2', 'i', '2026-12-06 10:00', '2026-12-06', 525);

        $this->actingAs($this->user)->delete(route('credit-notes.destroy', $first))->assertSessionHas('error', "Reverse {$second->credit_note_number} first. Its GST was worked out after this credit note.");
        $this->assertModelExists($first);
        $this->actingAs($this->user)->delete(route('credit-notes.destroy', $second))->assertSessionMissing('error');
        $this->actingAs($this->user)->delete(route('credit-notes.destroy', $first))->assertSessionMissing('error');
        $this->assertSame(0, CreditNote::count());
    }

    public function test_a_credit_note_follows_the_amended_invoice(): void
    {
        $this->setUpBooks('2026-10-01 10:00');
        $this->customer('b', 'MH', self::BUYER, 'Buyer');
        $this->customer('w', 'MH', null, 'Walk in');
        $line = [$this->l('Rack', '9403', 1, 10000, 18)];
        $inv = $this->issue('i', 'b', '2026-10-01 10:00', $line);
        $walk = $this->issue('w', 'w', '2026-10-02 10:00', $line);
        $this->filed('gstr1', '2026-11-10 10:00', '2026-10');
        $this->at('2026-11-12 10:00');
        $this->actingAs($this->user)->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'pos_state_id' => $this->st['KA']->id, 'reason' => 'wrong gstin'])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('invoices.amendments.store', $walk), ['document' => 'invoice', 'gstin' => '27AAACR5055K1Z7', 'reason' => 'was registered'])->assertSessionHasNoErrors();
        $this->filed('gstr1', '2026-12-05 10:00', '2026-11');
        $note = $this->creditNote('c1', 'i', '2026-12-10 10:00', '2026-12-10', 1180);
        $this->creditNote('c2', 'w', '2026-12-10 11:00', '2026-12-10', 1180);

        $json = $this->gstr1Json('2026-12');
        $byBuyer = collect($json['cdnr'])->keyBy('ctin');
        $this->assertEqualsCanonicalizing(['29AAACB1234C1ZB', '27AAACR5055K1Z7'], $byBuyer->keys()->all());
        $row = $byBuyer['29AAACB1234C1ZB']['nt'][0];
        $this->assertSame('29', $row['pos']);
        $this->assertEquals(180, $row['itms'][0]['itm_det']['iamt']);
        $this->assertEmpty($json['b2cs'] ?? []);
        $out = $this->gstr3bPage('2026-12')['outward'];
        $this->assertEquals([-180.0, -90.0, -90.0], [$out['igst'], $out['cgst'], $out['sgst']]);
        // The note itself is as it was issued.
        $this->assertEquals([0.0, 90.0, 90.0], [(float) $note->fresh()->total_igst, (float) $note->fresh()->total_cgst, (float) $note->fresh()->total_sgst]);
    }

    public function test_a_year_can_be_refunded_with_an_earned_month_waiting_after_it(): void
    {
        config(['billing.upi_id' => 'shop@okbank']);
        Mail::fake();
        $this->travelTo('2027-04-05 10:00');
        $user = User::factory()->create();
        $user->forceFill(['referred_friends' => 10])->save();
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $plan = app(PlanService::class);
        $paid = $plan->report($user, 12, '100000000001');
        $plan->approve($paid, $admin);
        $this->assertTrue($plan->useReferralMonth($user->fresh()));
        $this->travel(2)->days();

        $this->actingAs($admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertOk();
        $this->actingAs($admin)->post(route('admin.plan-payments.refund', $paid->fresh()), ['refund_for' => 'policy', 'refund_reason' => 'Changed mind', 'refund_reference' => '1'])
            ->assertSessionMissing('error');
        $user->refresh();
        $this->assertSame('refunded', $paid->fresh()->status);
        $this->assertNull($user->plan_ends_on);
        $this->assertSame(0, $user->referral_months_used);
        $this->assertSame(0, PlanPayment::where('status', 'approved')->count());

        // And the month is there to start again.
        $this->assertTrue($plan->useReferralMonth($user));
        $this->assertSame('2027-04-07', $user->fresh()->planPayments()->where('status', 'approved')->first()->starts_on->toDateString());
    }
}
