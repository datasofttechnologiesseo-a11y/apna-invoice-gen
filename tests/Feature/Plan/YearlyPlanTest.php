<?php

namespace Tests\Feature\Plan;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\PlanPayment;
use App\Models\State;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Two plans: ₹199 a month and ₹1,999 a year. */
class YearlyPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-05 10:00');
        config(['billing.upi_id' => 'shop@okbank', 'billing.gstin' => '06AAACT2727Q1ZW', 'billing.address' => 'Test Market, Faridabad', 'admin.super_admin_emails' => ['boss@example.test']]);
        State::firstOrCreate(['gst_code' => '06'], ['name' => 'Haryana', 'code' => 'HR']);
        $state = State::firstOrCreate(['gst_code' => '27'], ['name' => 'Maharashtra', 'code' => 'MH']);
        $this->user = User::factory()->create(['phone' => '9876543210']);
        $company = Company::factory()->recycle($this->user)->create(['state_id' => $state->id, 'gstin' => null]);
        $this->user->forceFill(['active_company_id' => $company->id])->save();
        $this->admin = User::factory()->create(['email' => 'boss@example.test']);
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_only_a_month_or_a_year_can_be_bought(): void
    {
        $this->assertSame([[1, 199, 0], [12, 1999, 389]], array_map(fn ($p) => [$p['months'], $p['amount'], $p['save']], PlanService::periods()));
        $this->assertSame('The yearly plan is ₹1,999 and saves ₹389.', config('billing.yearly_text'));

        $this->actingAs($this->user);
        $this->post(route('plan.store'), ['months' => 24, 'upi_reference' => '123456789012'])->assertSessionHasErrors('months');
        $this->get(route('plan.index'))->assertOk()->assertSee('Monthly')->assertSee('Yearly')->assertSee('₹1,999')
            ->assertSee('am=1999.00', false)->assertDontSee('3 months')->assertDontSee('6 months');
        $this->assertSame(0, PlanPayment::count());
    }

    /** They had the page open from before, and the money is already with us. */
    public function test_three_months_paid_by_upi_on_the_old_page_can_still_be_told(): void
    {
        $this->actingAs($this->user)->post(route('plan.store'), ['months' => 3, 'upi_reference' => '100000000033'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $p = PlanPayment::firstOrFail();
        $this->assertSame([3, 597, 'pending'], [$p->months, (int) $p->amount, $p->status]);
        $this->actingAs($this->admin)->post(route('admin.plan-payments.approve', $p), ['months' => 3])->assertSessionHasNoErrors();
        $this->assertSame('approved', $p->fresh()->status);
    }

    public function test_the_yearly_gst_invoice_shows_the_discount_and_adds_up(): void
    {
        $plans = app(PlanService::class);
        $p = $plans->report($this->user, 12, '100000000001');
        $plans->approve($p, $this->admin);
        $p->refresh();
        $this->assertSame(['1999.00', '2028-01-04'], [$p->amount, $p->ends_on->toDateString()]);
        $this->assertEquals(389, $p->billing['discount']);
        $this->assertEquals(['rate' => 18, 'taxable' => 1694.07, 'igst' => 304.93, 'cgst' => 0, 'sgst' => 0], $p->billing['tax']);
        // 2,388 less 389, both without the GST in them.
        $html = view('plan.tax-invoice', ['payment' => $p])->render();
        foreach (['Price before discount', '2,023.73', '- 329.66', '1,694.07', '304.93', '1,999.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // The credit note is for what was charged, and a monthly invoice has no discount.
        $this->actingAs($this->admin)->post(route('admin.plan-payments.refund', $p), ['refund_for' => 'policy', 'refund_reason' => 'Asked within 7 days'])->assertSessionHas('status');
        $this->assertStringNotContainsString('discount', view('plan.tax-invoice', ['payment' => $p->fresh(), 'credit' => true])->render());
        $m = $plans->report($this->user, 1, '100000000002');
        $plans->approve($m, $this->admin);
        $this->assertArrayNotHasKey('discount', $m->fresh()->billing);
    }

    /** Sent before the prices changed: 3 months, or a year at ₹2,388. Confirmed as paid. */
    public function test_a_payment_sent_at_the_old_price_is_confirmed_as_it_was_paid(): void
    {
        foreach ([[3, 597, '2027-04-04', '100000000003'], [12, 2388, '2028-04-04', '100000000004']] as [$months, $amount, $end, $ref]) {
            $p = (new PlanPayment)->forceFill(['user_id' => $this->user->id, 'months' => $months, 'amount' => $amount, 'upi_reference' => $ref, 'status' => 'pending']);
            $p->save();
            $this->actingAs($this->admin)->get(route('admin.plan-payments.index'))->assertOk()->assertSee('₹' . inr($amount, 0) . ", {$months} months");
            $this->post(route('admin.plan-payments.approve', $p), ['months' => $months])->assertSessionHasNoErrors()->assertSessionHas('status');
            $p->refresh();
            $this->assertSame([number_format($amount, 2, '.', ''), $end], [$p->amount, $p->ends_on->toDateString()]);
            $this->assertArrayNotHasKey('discount', $p->billing);
        }
    }

    public function test_the_two_prices_are_told_the_same_everywhere(): void
    {
        foreach (['/', '/pricing', '/refund', '/terms', '/press'] as $name) {
            $html = $this->get($name)->assertOk()->getContent();
            $this->assertStringContainsString('₹199', $html, $name);
            $this->assertStringContainsString('₹1,999', $html, $name);
            $this->assertDoesNotMatchRegularExpression('/3, 6 or 12|3 months cost|2,388 a year/', $html, $name);
        }
        $this->get(route('pages.pricing'))->assertSee('"price":"1999.00"', false)->assertSee('"price":"199.00"', false);
        $this->assertStringContainsString('₹1,999', PlanMail::usedUp($this->user)->render());
    }
}
