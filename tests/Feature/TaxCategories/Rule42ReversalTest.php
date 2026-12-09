<?php

namespace Tests\Feature\TaxCategories;

use App\Models\GstItcReversal;
use App\Models\GstReturnFiling;
use App\Models\PurchaseBill;
use App\Services\Gstr3bBuilder;
use App\Services\Rule42Reversal;

/**
 * Rule 42: common credit reversed in the ratio of exempt to total turnover.
 *
 * December 2026, hand working:
 *   Sales     taxable 6,000 (B2B, 18%) + exempt 4,000 (B2C)  =>  E/F = 4,000 / 10,000 = 40%
 *   Purchases (one bill, within the state, all at 18%)
 *     common         10,000  CGST 900  SGST 900
 *     exempt only     1,000  CGST  90  SGST  90   (T2, reversed in full)
 *     taxable only    2,000  CGST 180  SGST 180   (T4, kept)
 *   C2 = 900 per head; D1 = 40% x 900 = 360 per head
 *   Reversal = T2 + D1 = 90 + 360 = 450 per head, 900 in all
 *   4(A)(5) CGST 1,170 less 4(B)(1) 450 = 720 net.
 */
class Rule42ReversalTest extends TaxCategoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $vendor = $this->company->vendors()->create([
            'user_id' => $this->user->id, 'name' => 'Mumbai Metals', 'state_id' => $this->mh->id, 'gstin' => '27PQRST1234U1Z1',
        ]);

        $this->issue($this->registered, [$this->line(6000, 18, 'taxable', ['description' => 'Switchboard', 'hsn_sac' => '85371000'])]);
        $this->issue($this->walkIn, [$this->line(4000, 0, 'exempt', ['description' => 'Fresh vegetables', 'hsn_sac' => '07099990'])]);

        $buy = fn (string $what, float $rate, string $use) => [
            'description' => $what, 'hsn_sac' => '73269099', 'quantity' => 1, 'unit' => 'NOS',
            'rate' => $rate, 'gst_rate' => 18, 'itc_use' => $use,
        ];
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'vendor_id' => $vendor->id, 'bill_number' => 'MM/26-27/0451', 'bill_date' => '2026-12-05',
            'itc_eligible' => 1, 'reverse_charge' => 0, 'payment_method' => 'neft', 'expense_category' => 'office_supplies',
            'items' => [
                $buy('Shop fittings', 10000, 'common'),
                $buy('Vegetable crates', 1000, 'exempt'),
                $buy('Switchboard parts', 2000, 'taxable'),
            ],
        ])->assertSessionHasNoErrors();
    }

    private function g3b(): array
    {
        [$from, $to] = $this->december();

        return app(Gstr3bBuilder::class)->build($this->company, $from, $to);
    }

    public function test_the_purchase_lines_keep_how_the_credit_is_used(): void
    {
        $uses = PurchaseBill::where('company_id', $this->company->id)->firstOrFail()->items->pluck('itc_use', 'description');
        $this->assertSame('common', $uses['Shop fittings']);
        $this->assertSame('exempt', $uses['Vegetable crates']);
        $this->assertSame('taxable', $uses['Switchboard parts']);
    }

    public function test_the_working_matches_the_hand_figures(): void
    {
        $r = $this->g3b()['rule42'];

        $this->assertEqualsWithDelta(4000.0, $r['turnover']['exempt'], 0.001);
        $this->assertEqualsWithDelta(10000.0, $r['turnover']['total'], 0.001);
        $this->assertEqualsWithDelta(0.4, $r['ratio'], 0.000001);
        $this->assertEqualsWithDelta(180.0, $r['credit']['exempt_only']['total'], 0.001);
        $this->assertEqualsWithDelta(360.0, $r['credit']['taxable_only']['total'], 0.001);
        $this->assertEqualsWithDelta(1800.0, $r['credit']['common']['total'], 0.001);
        $this->assertEqualsWithDelta(360.0, $r['d1']['cgst'], 0.001);
        $this->assertEqualsWithDelta(450.0, $r['reversal']['cgst'], 0.001);
        $this->assertEqualsWithDelta(450.0, $r['reversal']['sgst'], 0.001);
        $this->assertEqualsWithDelta(0.0, $r['reversal']['igst'], 0.001);
        $this->assertEqualsWithDelta(900.0, $r['reversal']['total'], 0.001);
        $this->assertTrue($r['applies']);
        $this->assertNull($r['accepted']);
    }

    public function test_a_sale_taxed_under_reverse_charge_counts_as_exempt_turnover(): void
    {
        // Section 17(3): the value of exempt supply includes supplies on which
        // the recipient pays the tax under reverse charge. ₹5,000 of GTA
        // service billed under RCM: E = 4,000 + 5,000, F = 15,000.
        $this->issue($this->registered, [$this->line(5000, 5, 'taxable', ['description' => 'Goods transport', 'hsn_sac' => '996511'])],
            ['reverse_charge' => 1]);
        $r = $this->g3b()['rule42'];
        $this->assertEqualsWithDelta(5000.0, $r['turnover']['rcm'], 0.001);
        $this->assertEqualsWithDelta(9000.0, $r['turnover']['exempt'], 0.001);
        $this->assertEqualsWithDelta(15000.0, $r['turnover']['total'], 0.001);
        $this->assertEqualsWithDelta(0.6, $r['ratio'], 0.000001);
    }

    public function test_it_comes_off_the_credit_only_once_accepted_and_can_be_removed(): void
    {
        // Shown, not yet taken.
        $before = $this->g3b();
        $this->assertEqualsWithDelta(1170.0, $before['itc']['cgst'], 0.001);
        $this->assertEqualsWithDelta(0.0, $before['itc_reversed_rule42']['total'], 0.001);
        $this->actingAs($this->user)->get(route('finance.gstr3b', ['month' => '2026-12']))->assertOk()
            ->assertSee('Rule 42: credit to reverse for exempt sales')->assertSee('Add to 4(B)(1)');

        $this->actingAs($this->user)->post(route('finance.gstr3b.rule42.accept', ['month' => '2026-12']))
            ->assertRedirect()->assertSessionHas('status');
        $after = $this->g3b();
        $this->assertEqualsWithDelta(450.0, $after['itc_reversed_rule42']['cgst'], 0.001);
        $this->assertEqualsWithDelta(900.0, $after['itc_reversed_rule42']['total'], 0.001);
        $this->assertEqualsWithDelta(720.0, $after['itc']['cgst'], 0.001);
        $this->assertEqualsWithDelta(720.0, $after['itc']['sgst'], 0.001);
        $this->assertFalse($after['rule42']['changed_since']);
        $this->actingAs($this->user)->get(route('finance.gstr3b', ['month' => '2026-12']))->assertOk()
            ->assertSee('Remove from 4(B)(1)');

        // Rule 42(2) year end: the year's working equals what was accepted.
        $annual = app(Rule42Reversal::class)->annual($this->company, 2026);
        $this->assertEqualsWithDelta(900.0, $annual['reversal']['total'], 0.001);
        $this->assertEqualsWithDelta(0.0, $annual['difference']['total'], 0.001);
        $this->assertSame('2027-09-30', $annual['due_by']->toDateString());

        $this->actingAs($this->user)->post(route('finance.gstr3b.rule42.remove', ['month' => '2026-12']))->assertRedirect();
        $this->assertEqualsWithDelta(1170.0, $this->g3b()['itc']['cgst'], 0.001);
        $this->assertSame(0, GstItcReversal::count());
    }

    public function test_a_period_marked_filed_is_left_alone(): void
    {
        GstReturnFiling::create(['company_id' => $this->company->id, 'return_type' => 'gstr3b',
            'period_start' => '2026-12-01', 'quarterly' => false, 'filed_on' => '2026-12-20', 'user_id' => $this->user->id]);

        $this->actingAs($this->user)->post(route('finance.gstr3b.rule42.accept', ['month' => '2026-12']))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, GstItcReversal::count());
        $this->assertEqualsWithDelta(1170.0, $this->g3b()['itc']['cgst'], 0.001);
    }

    /**
     * Rule 43: a cutting machine of 60,000 bought on 5 Dec 2026 for both
     * kinds of sale, CGST 5,400 + SGST 5,400. One month of its five-year
     * life is in December: Tm = 5,400 / 60 = 90 per head. Te = 40% x 90 = 36
     * per head, 72 in all. Rule 42 is unchanged (the machine is not common
     * credit there) and the full 10,800 is still taken in 4(A).
     */
    public function test_capital_goods_for_all_sales_reverse_a_sixtieth_a_month_under_rule_43(): void
    {
        $vendor = $this->company->vendors()->firstOrFail();
        $before = $this->g3b();
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'vendor_id' => $vendor->id, 'bill_number' => 'MM/26-27/0460', 'bill_date' => '2026-12-05',
            'itc_eligible' => 1, 'reverse_charge' => 0, 'payment_method' => 'neft', 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Cutting machine', 'hsn_sac' => '84615011', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 60000, 'gst_rate' => 18, 'itc_use' => 'capital']],
        ])->assertSessionHasNoErrors();

        $g = $this->g3b();
        $this->assertEqualsWithDelta($before['rule42']['reversal']['total'], $g['rule42']['reversal']['total'], 0.001);
        $this->assertEqualsWithDelta($before['itc']['cgst'] + 5400, $g['itc']['cgst'], 0.001);
        $r = $g['rule43'];
        $this->assertEqualsWithDelta(90.0, $r['tr']['cgst'], 0.001);
        $this->assertEqualsWithDelta(36.0, $r['reversal']['cgst'], 0.001);
        $this->assertEqualsWithDelta(72.0, $r['reversal']['total'], 0.001);
        $this->actingAs($this->user)->get(route('finance.gstr3b', ['month' => '2026-12']))->assertOk()
            ->assertSee('Rule 43: capital goods used for exempt sales too');

        $this->post(route('finance.gstr3b.rule43.accept', ['month' => '2026-12']))->assertSessionHas('status');
        $after = $this->g3b();
        $this->assertEqualsWithDelta(36.0, $after['itc_reversed_rule42']['cgst'], 0.001);
        $this->assertEqualsWithDelta($before['itc']['cgst'] + 5400 - 36, $after['itc']['cgst'], 0.001);

        // Five years on, nothing is left to spread.
        $later = app(\App\Services\Rule43Reversal::class)->forPeriod($this->company, \Illuminate\Support\Carbon::parse('2031-12-01'), \Illuminate\Support\Carbon::parse('2031-12-31'), 0.4, []);
        $this->assertEqualsWithDelta(0.0, $later['reversal']['total'], 0.001);
        $last = app(\App\Services\Rule43Reversal::class)->forPeriod($this->company, \Illuminate\Support\Carbon::parse('2031-11-01'), \Illuminate\Support\Carbon::parse('2031-11-30'), 0.4, []);
        $this->assertEqualsWithDelta(72.0, $last['reversal']['total'], 0.001);

        $this->post(route('finance.gstr3b.rule43.remove', ['month' => '2026-12']))->assertSessionHas('status');
        $this->assertEqualsWithDelta(0.0, $this->g3b()['itc_reversed_rule42']['cgst'], 0.001);
    }
}
