<?php

namespace Tests\Feature\Plan;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PlanPayment;
use App\Models\Quotation;
use App\Models\State;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Five invoices and five quotations come with an account, then ₹199 a month by
 * UPI. Accounts from before 2027 need no plan until the end of the financial year.
 */
class MonthlyPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.upi_id' => 'shop@okbank', 'billing.upi_account_name' => 'Test Holder']);
        Mail::fake();
        $this->travelTo('2027-01-05 10:00');
        [$this->user, $this->company, $this->customer] = $this->account();
    }

    private function account(): array
    {
        $state = State::firstOrCreate(['gst_code' => '27'], ['name' => 'Maharashtra', 'code' => 'MH']);
        $user = User::factory()->create();
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id, 'gstin' => null]);
        $user->forceFill(['active_company_id' => $company->id])->save();
        $customer = Customer::factory()->recycle($user)->create(['company_id' => $company->id, 'state_id' => $state->id, 'gstin' => null]);

        return [$user->fresh(), $company, $customer];
    }

    private function draft(): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Chair', 'hsn_sac' => '9401', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18, 'unit' => 'Nos']],
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->first();
    }

    private function issue(int $n = 1): void
    {
        for ($i = 0; $i < $n; $i++) {
            $inv = $this->draft();
            $this->post(route('invoices.finalize', $inv));
            $this->assertNotNull($inv->fresh()->finalized_at, 'invoice ' . ($i + 1));
        }
    }

    private function refused(): Invoice
    {
        $inv = $this->draft();
        $this->post(route('invoices.finalize', $inv))->assertRedirect(route('plan.index', ['invoice' => $inv->id]))->assertSessionHas('warning');
        $this->assertTrue($inv->fresh()->isDraft());

        return $inv;
    }

    private function admin(): User
    {
        $a = User::factory()->create();
        $a->forceFill(['is_super_admin' => true])->save();

        return $a;
    }

    public function test_five_invoices_then_the_plan_is_needed_on_the_web_and_in_the_app(): void
    {
        $this->issue(5);
        $inv = $this->refused();
        $this->get(route('plan.index', ['invoice' => $inv->id]))->assertOk()
            ->assertSee('You have used the 5 included invoices')->assertSee('shop@okbank')->assertSee('Test Holder')
            ->assertSee('₹199')->assertSee('₹2,388')->assertSee('Datasoft Technologies');
        // Everything else stays open.
        $this->get(route('invoices.pdf', Invoice::whereNotNull('finalized_at')->first()))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee('data-plan-notice', false);

        Sanctum::actingAs($this->user);
        $this->postJson("/api/invoices/{$inv->id}/finalize")->assertStatus(422)->assertJson(['code' => 'plan_needed']);
        $body = $this->getJson('/api/plan')->assertOk()->assertJson(['state' => 'needed', 'can_issue' => false, 'issued' => 5, 'left' => 0])->getContent();
        $this->assertStringNotContainsString('shop@okbank', $body);
    }

    /** Another document takes the last place after the first check, before this one's turn. */
    private function someoneElseIsQuicker(callable $what): void
    {
        $this->app->instance(\App\Services\PlanService::class, new class($what) extends \App\Services\PlanService
        {
            public function __construct(private $what) {}

            public function oneAtATime(User $user, callable $save): mixed
            {
                ($this->what)();

                return parent::oneAtATime($user, $save);
            }
        });
    }

    public function test_the_sixth_invoice_is_refused_even_when_two_are_issued_at_the_same_moment(): void
    {
        $this->issue(4);
        $other = $this->draft();
        $web = $this->draft();
        $app = $this->draft();
        $this->someoneElseIsQuicker(fn () => $other->forceFill(['status' => 'final', 'invoice_number' => 'X-5', 'finalized_at' => now()])->save());

        $this->post(route('invoices.finalize', $web))->assertRedirect(route('plan.index', ['invoice' => $web->id]))->assertSessionHas('warning');
        $this->assertTrue($web->fresh()->isDraft());

        $other->forceFill(['status' => 'draft', 'finalized_at' => null])->save();
        Sanctum::actingAs($this->user);
        $this->postJson("/api/invoices/{$app->id}/finalize")->assertStatus(422)->assertJson(['code' => 'plan_needed']);
        $this->assertTrue($app->fresh()->isDraft());
    }

    public function test_without_a_upi_id_nobody_is_limited(): void
    {
        config(['billing.upi_id' => '']);
        $this->issue(6);
        $this->get(route('plan.index'))->assertOk()->assertSee('No plan is needed yet');
        $this->post(route('plan.store'), ['months' => 1, 'upi_reference' => '123456789012'])->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('data-plan-notice', false);
    }

    public function test_paying_opens_issuing_at_once_and_confirming_starts_the_month(): void
    {
        $this->issue(5);
        $inv = $this->refused();
        $this->post(route('plan.store'), ['months' => 3, 'upi_reference' => '1234 5678 9012', 'invoice' => $inv->id])
            ->assertRedirect(route('invoices.show', $inv))->assertSessionHasNoErrors();
        $payment = PlanPayment::sole();
        $this->assertSame(['597.00', '123456789012', 'pending'], [(string) $payment->amount, $payment->upi_reference, $payment->status]);
        $this->post(route('invoices.finalize', $inv));
        $this->assertFalse($inv->fresh()->isDraft());

        $this->travelTo('2027-01-31 10:00');
        $this->actingAs($this->admin())->get(route('admin.plan-payments.index'))->assertOk()->assertSee('123456789012');
        $this->post(route('admin.plan-payments.approve', $payment))->assertSessionHas('status');
        $this->assertSame('2027-04-30', $this->user->fresh()->plan_ends_on->toDateString());
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email));

        // Confirmed twice by mistake: no extra months.
        $this->post(route('admin.plan-payments.approve', $payment))->assertSessionHas('error');
        $this->assertSame('2027-04-30', $this->user->fresh()->plan_ends_on->toDateString());
    }

    public function test_a_renewal_runs_on_from_the_current_end_and_an_ended_plan_asks_again(): void
    {
        $this->issue(5);
        $plans = app(PlanService::class);
        $this->travelTo('2027-02-10');
        $this->user->forceFill(['plan_ends_on' => '2027-02-12'])->save();
        $this->assertTrue($plans->status($this->user)['ending_soon']);
        $plans->approve($plans->report($this->user, 1, '111111111111'), $this->admin());
        $this->assertSame('2027-03-12', $this->user->fresh()->plan_ends_on->toDateString());

        $this->user->refresh();
        $this->travelTo('2027-03-12 23:00');
        $this->assertTrue($plans->canIssue($this->user), 'the last day counts');
        $this->travelTo('2027-03-13 00:01');
        $this->assertFalse($plans->canIssue($this->user));
        $this->refused();
        $this->get(route('plan.index'))->assertSee('Your plan ended on 12 Mar 2027');
    }

    public function test_a_payment_not_found_closes_issuing_and_the_next_one_waits_for_the_check(): void
    {
        $this->issue(5);
        $plans = app(PlanService::class);
        $first = $plans->report($this->user, 1, '222222222222');
        $this->assertTrue($plans->canIssue($this->user));
        $this->actingAs($this->admin())->post(route('admin.plan-payments.reject', $first), ['note' => 'No such payment on 5 Jan.']);
        $this->assertFalse($plans->canIssue($this->user));
        $this->actingAs($this->user)->get(route('plan.index'))->assertSee('No such payment on 5 Jan.');

        $this->post(route('plan.store'), ['months' => 1, 'upi_reference' => '333333333333'])->assertRedirect(route('plan.index'));
        $this->assertFalse($plans->canIssue($this->user));
        // Found after all.
        $this->assertTrue($plans->approve($first, $this->admin()));
        $this->assertTrue($plans->canIssue($this->user->fresh()));
        // Confirmed once, the account is trusted again: a late renewal opens at once.
        $this->travel(3)->months();
        $plans->reject(PlanPayment::where('upi_reference', '333333333333')->first(), $this->admin(), null);
        $fourth = $plans->report($this->user, 1, '666666666666');
        $this->assertFalse($plans->canIssue($this->user->fresh()));
        $plans->approve($fourth, $this->admin());
        $this->travel(2)->months();
        $plans->report($this->user, 1, '777777777777');
        $this->assertTrue($plans->canIssue($this->user->fresh()));
    }

    public function test_a_reference_number_is_used_once_and_must_have_12_digits(): void
    {
        [$other] = $this->account();
        app(PlanService::class)->report($other, 1, '444444444444');
        $this->actingAs($this->user);
        foreach (['444444444444', '12345', '', 'abcdefghijkl'] as $bad) {
            $this->from(route('plan.index'))->post(route('plan.store'), ['months' => 1, 'upi_reference' => $bad])->assertSessionHasErrors('upi_reference');
        }
        $this->post(route('plan.store'), ['months' => 2, 'upi_reference' => '555555555555'])->assertSessionHasErrors('months');
        $this->assertSame(1, PlanPayment::count());
    }

    public function test_a_referral_reward_and_the_notice_for_existing_customers_are_honoured(): void
    {
        $this->registeredEarly();
        $this->issue(6);
        $this->get(route('plan.index'))->assertSee('Nothing to pay until 31 Mar 2027')->assertSee('You have issued 6 and made 0 so far')->assertSee('your months start on 01 Apr 2027');
        // The reminder shows in the last 30 days only.
        $this->get(route('dashboard'))->assertDontSee('data-plan-notice', false);
        $this->travelTo('2027-03-10');
        $this->get(route('dashboard'))->assertSee('From 01 Apr 2027 a monthly plan is needed for new invoices and quotations');
        $this->travelTo('2027-03-31 23:59:30');
        $this->issue();
        $this->travelTo('2027-04-01 00:00:10');
        $this->refused();

        $this->user->forceFill(['lifetime_free_at' => now()])->save();
        $this->issue();
        $this->get(route('plan.index'))->assertSee('No subscription fee, for life')->assertDontSee('shop@okbank');
    }

    private function registeredEarly(string $at = '2026-12-20 10:00'): void
    {
        $this->user->forceFill(['created_at' => $at])->save();
        $this->user->refresh();
    }

    private function quote(string $type = 'quotation'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user)->post(route('quotations.store'), $this->quoteData() + ['doc_type' => $type]);
    }

    /** Each one differs, or saving it again counts as a double click. */
    private function quoteData(): array
    {
        static $n = 0;

        return ['subject' => 'Quote ' . ++$n, 'customer_id' => $this->customer->id, 'quote_date' => now()->toDateString(),
            'items' => [['description' => 'Chair', 'hsn_sac' => '9401', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18, 'unit' => 'Nos']]];
    }

    public function test_the_last_minute_of_2026_is_early_and_the_first_of_2027_is_not(): void
    {
        $this->registeredEarly('2026-12-31 23:59:59');
        $this->assertSame('2027-03-31', PlanService::earlyUntil($this->user)->toDateString());
        $this->assertSame('notice', app(PlanService::class)->status($this->user)['state']);
        $this->registeredEarly('2027-01-01 00:00:00');
        $this->assertNull(PlanService::earlyUntil($this->user));
        $this->assertSame('included', app(PlanService::class)->status($this->user)['state']);
    }

    public function test_five_quotations_then_the_plan_is_needed_on_the_web_and_in_the_app(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->quote()->assertSessionHasNoErrors();
        }
        $this->assertSame(5, Quotation::count());
        $first = Quotation::first();

        $this->get(route('quotations.create'))->assertRedirect(route('plan.index'))->assertSessionHas('warning');
        $this->post(route('quotations.duplicate', $first))->assertRedirect(route('plan.index'));
        $this->from(route('quotations.create'))->quote()->assertSessionHasErrors('doc_type');
        // What was typed comes back with the message.
        $this->get(route('quotations.create'))->assertOk()->assertSee('You have made the 5 quotations that come with your account');
        Sanctum::actingAs($this->user);
        $this->postJson('/api/quotations', $this->quoteData())->assertStatus(422)->assertJson(['code' => 'plan_needed']);
        $this->getJson('/api/plan')->assertJson(['state' => 'included', 'can_issue' => true, 'can_quote' => false, 'quotes' => 5, 'quotes_left' => 0]);
        $this->assertSame(5, Quotation::count());

        // Proforma invoices and challans are not counted, nor a way around the count.
        $this->actingAs($this->user)->get(route('quotations.create', ['type' => 'proforma']))->assertOk();
        $this->quote('proforma')->assertSessionHasNoErrors();
        $proforma = Quotation::latest('id')->first();
        $this->put(route('quotations.update', $proforma), $this->quoteData() + ['doc_type' => 'quotation'])->assertSessionHasErrors('doc_type');
        $this->assertSame('proforma', $proforma->fresh()->docType());

        // The ones already made stay open, and invoices have their own count.
        $this->put(route('quotations.update', $first), ['subject' => 'Changed'] + $this->quoteData())->assertSessionHasNoErrors();
        $this->assertSame('Changed', $first->fresh()->subject);
        $this->get(route('quotations.index'))->assertOk()->assertSee('data-plan-notice', false);
        $this->get(route('plan.index'))->assertSee('5 of 5 invoices and 0 of 5 quotations left');
        $this->issue();

        app(PlanService::class)->report($this->user, 1, '888888888888');
        $this->quote()->assertSessionHasNoErrors();
        $this->assertSame(7, Quotation::count());
    }

    public function test_early_accounts_make_any_number_of_quotations_until_the_end_of_march(): void
    {
        $this->registeredEarly();
        for ($i = 0; $i < 7; $i++) {
            $this->quote()->assertSessionHasNoErrors();
        }
        $this->assertSame(7, Quotation::count());
        $this->travelTo('2027-04-01 00:00:10');
        $this->get(route('quotations.create'))->assertRedirect(route('plan.index'));
    }

    public function test_months_an_early_account_pays_for_start_after_the_open_period(): void
    {
        $this->registeredEarly();
        $plans = app(PlanService::class);
        $plans->approve($plans->report($this->user, 1, '121212121212'), $this->admin());
        $this->assertSame('2027-04-30', $this->user->fresh()->plan_ends_on->toDateString());
        $this->assertSame('2027-04-01', PlanPayment::sole()->starts_on->toDateString());
        $plans->approve($plans->report($this->user, 1, '131313131313'), $this->admin());
        $this->assertSame('2027-05-31', $this->user->fresh()->plan_ends_on->toDateString());
    }

    public function test_staff_are_told_to_ask_the_owner_for_more_quotations(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->quote();
        }
        $staff = User::factory()->create();
        CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 't', 'invited_by' => $this->user->id, 'accepted_at' => now()]);
        $staff->forceFill(['active_company_id' => $this->company->id])->save();
        $this->actingAs($staff->fresh())->get(route('quotations.create'))->assertRedirect(route('quotations.index'))->assertSessionHas('error');
    }

    public function test_the_public_offer_shows_until_the_end_of_2026_only(): void
    {
        auth()->logout();
        $line = 'Register by 31 December 2026 and pay nothing until 31 March 2027.';
        $this->travelTo('2026-12-31 23:59:00');
        foreach (['/', '/pricing', '/register'] as $url) {
            $this->get($url)->assertOk()->assertSee($line);
        }
        $this->travelTo('2027-01-01 00:00:00');
        foreach (['/', '/pricing', '/register'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-early-offer', false);
        }
        $this->get('/pricing')->assertSee('First 5 invoices and 5 quotations included');
    }

    public function test_all_businesses_of_an_owner_count_together_and_staff_are_told_to_ask(): void
    {
        $this->issue(4);
        $second = Company::factory()->recycle($this->user)->create(['state_id' => $this->company->state_id, 'gstin' => null]);
        Invoice::whereNotNull('finalized_at')->first()->replicate()->forceFill(['company_id' => $second->id, 'invoice_number' => 'B-1'])->save();
        $inv = $this->refused();

        $staff = User::factory()->create();
        CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 't', 'invited_by' => $this->user->id, 'accepted_at' => now()]);
        $staff->forceFill(['active_company_id' => $this->company->id])->save();
        $this->actingAs($staff->fresh())->from(route('invoices.show', $inv))->post(route('invoices.finalize', $inv))
            ->assertRedirect(route('invoices.show', $inv))->assertSessionHasErrors('finalize');
        $this->actingAs($staff->fresh())->get(route('invoices.show', $inv))->assertOk()->assertSee('Ask the owner of the business')->assertDontSee('See the plan');
    }

    public function test_only_an_admin_can_confirm_payments(): void
    {
        $p = app(PlanService::class)->report($this->user, 1, '666666666666');
        $this->actingAs($this->user)->post(route('admin.plan-payments.approve', $p))->assertForbidden();
        $this->get(route('admin.plan-payments.index'))->assertForbidden();
        $this->assertSame('pending', $p->fresh()->status);
    }

    public function test_emails_go_out_once_and_only_when_asked(): void
    {
        $this->registeredEarly();
        $this->artisan('plan:emails')->assertSuccessful();
        $this->artisan('plan:emails --notice --dry-run')->expectsOutput('1 would be sent.');
        Mail::assertNothingSent();
        $this->artisan('plan:emails --notice');
        $this->artisan('plan:emails --notice');
        Mail::assertSentCount(1);

        $this->user->forceFill(['plan_ends_on' => now()->addDays(5)])->save();
        $this->artisan('plan:emails');
        Mail::assertSentCount(2);
        foreach ([PlanMail::introduced($this->user->fresh()), PlanMail::endingSoon($this->user->fresh())] as $mail) {
            $this->assertDoesNotMatchRegularExpression('/\bfree\b/i', $mail->render());
        }
    }
}
