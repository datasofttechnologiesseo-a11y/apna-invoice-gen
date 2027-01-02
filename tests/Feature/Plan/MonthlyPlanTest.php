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
 * Twenty invoices and twenty quotations come with an account, then ₹199 a month.
 * The tests below count to five, which is quicker; the real numbers have their own test.
 * Accounts from before 2027 have no limit until 31 March 2027 and need a
 * subscription from 1 April, whatever they made before.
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
        config(['billing.upi_id' => 'shop@okbank', 'billing.gstin' => '', 'billing.included_invoices' => 5, 'billing.included_quotations' => 5]);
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

    /** Owner's rule, 2 January 2027: 20 and 20 with every feature, then a subscription. */
    public function test_twenty_invoices_and_twenty_quotations_come_with_a_new_account(): void
    {
        config(['billing.included_invoices' => (require config_path('billing.php'))['included_invoices'], 'billing.included_quotations' => (require config_path('billing.php'))['included_quotations']]);
        $this->actingAs($this->user)->get(route('plan.index'))->assertSee('20 of 20 invoices and 20 of 20 quotations left');
        $this->issue(14);
        $this->get(route('invoices.index'))->assertDontSee('data-plan-notice', false);
        $this->issue();
        $this->get(route('invoices.index'))->assertSee('5 included invoices left.');
        $this->issue(5);
        $this->refused();
        $this->get(route('plan.index'))->assertSee('You have used your 20 included invoices');
        for ($i = 1; $i <= 20; $i++) {
            $this->travel(1)->minutes();
            $this->quote()->assertSessionHasNoErrors();
        }
        $this->assertSame(20, Quotation::count());
        $this->get(route('quotations.create'))->assertRedirect(route('plan.index'))
            ->assertSessionHas('warning', 'You have made the 20 quotations that come with your account. A subscription is needed to make more.');

        // Paying opens both again.
        $plans = app(PlanService::class);
        $plans->approve($plans->report($this->user, 1, '141414141414'), $this->admin());
        $this->user = $this->user->fresh();
        $this->issue();
        $this->get(route('quotations.create'))->assertOk();
    }

    public function test_five_invoices_then_the_plan_is_needed_on_the_web_and_in_the_app(): void
    {
        $this->issue(5);
        $inv = $this->refused();
        $this->get(route('plan.index', ['invoice' => $inv->id]))->assertOk()
            ->assertSee('You have used your 5 included invoices')->assertSee('shop@okbank')->assertSee('Paying to')
            ->assertSee('₹199')->assertSee('₹1,999')->assertSee('save ₹389')->assertSee('Datasoft Technologies');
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
        $this->get(route('plan.index'))->assertOk()->assertSee('No subscription is needed yet');
        $this->post(route('plan.store'), ['months' => 1, 'upi_reference' => '123456789012'])->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('data-plan-notice', false);
    }

    public function test_paying_opens_issuing_at_once_and_confirming_starts_the_month(): void
    {
        $this->issue(5);
        $inv = $this->refused();
        $this->post(route('plan.store'), ['months' => 12, 'upi_reference' => '1234 5678 9012', 'invoice' => $inv->id])
            ->assertRedirect(route('invoices.show', $inv))->assertSessionHasNoErrors();
        $payment = PlanPayment::sole();
        $this->assertSame(['1999.00', '123456789012', 'pending'], [(string) $payment->amount, $payment->upi_reference, $payment->status]);
        $this->post(route('invoices.finalize', $inv));
        $this->assertFalse($inv->fresh()->isDraft());

        $this->travelTo('2027-01-31 10:00');
        $this->actingAs($this->admin())->get(route('admin.plan-payments.index'))->assertOk()->assertSee('123456789012');
        $this->post(route('admin.plan-payments.approve', $payment))->assertSessionHas('status');
        $this->assertSame('2028-01-30', $this->user->fresh()->plan_ends_on->toDateString());
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email));

        // Confirmed twice by mistake: no extra months.
        $this->post(route('admin.plan-payments.approve', $payment))->assertSessionHas('error');
        $this->assertSame('2028-01-30', $this->user->fresh()->plan_ends_on->toDateString());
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
        $this->get(route('plan.index'))->assertSee('Your subscription ended on 12 Mar 2027');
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
        $this->get(route('plan.index'))->assertSee('Nothing to pay until 31 Mar 2027')->assertSee('make as many invoices and quotations as you like')->assertSee('From 01 Apr 2027 a subscription is needed');
        // The reminder shows in the last 30 days only.
        $this->get(route('dashboard'))->assertDontSee('data-plan-notice', false);
        $this->travelTo('2027-03-10');
        $this->get(route('dashboard'))->assertSee('From 01 Apr 2027 a subscription is ₹199 a month');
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

    /** The owner withdrew the "register by 31 December 2026" offer; accounts that already have it keep it. */
    public function test_subscribe_is_on_every_page_until_the_account_is_paid_up(): void
    {
        $pages = ['dashboard', 'customers.index', 'invoices.index', 'settings.index'];
        foreach (['2026-12-31 10:00', '2027-01-05 10:00'] as $registered) {
            $user = User::factory()->create();
            $user->forceFill(['created_at' => $registered])->save();
            Company::factory()->recycle($user)->create();
            $this->travelTo('2027-01-06 10:00');
            foreach ($pages as $page) {
                $this->actingAs($user->fresh())->get(route($page))->assertOk()->assertSee('data-subscribe', false);
            }
            // The way to pay is open at once, not behind another button.
            $this->get(route('plan.index'))->assertOk()->assertSee('Subscribe in 3 steps')->assertSee('pay: true', false)->assertDontSee('data-subscribe', false);

            $user->forceFill(['plan_ends_on' => '2027-12-31'])->save();
            $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('data-subscribe', false);
        }
        // No way to pay is set up: customers are not asked, and the admin is told why.
        config(['billing.upi_id' => '']);
        $user->forceFill(['plan_ends_on' => null, 'is_super_admin' => true])->save();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertDontSee('data-subscribe', false);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Subscriptions are switched off');
    }

    public function test_no_public_page_mentions_the_withdrawn_offer(): void
    {
        auth()->logout();
        foreach (['2026-12-31 20:00:00', '2027-01-05 10:00:00'] as $now) {
            $this->travelTo($now);
            foreach (['/', '/start', '/pricing', '/register', '/terms', '/how-to-use', '/features'] as $url) {
                $html = html_entity_decode(strip_tags($this->get($url)->assertOk()->content()));
                $this->assertDoesNotMatchRegularExpression('/register(ed)? (by|up to|before)|pay nothing until|31 March 2027|1 April 2027/i', $html, $url);
            }
        }
        $this->get('/pricing')->assertSee('First 5 invoices and 5 quotations included');
        // The handbook on the website and its PDF are both made from this file.
        $this->assertDoesNotMatchRegularExpression('/31 March 2027|1 April 2027|31 December 2026/', file_get_contents(config_path('handbook.php')));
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
        $this->actingAs($staff->fresh())->get(route('invoices.show', $inv))->assertOk()->assertSee('Ask the owner of the business')->assertDontSee('Subscribe for');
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

    public function test_the_whole_way_from_the_last_included_invoice_to_a_receipt(): void
    {
        $this->issue(4);
        $this->get(route('dashboard'))->assertSee('1 of 5 invoices and 5 of 5 quotations left')->assertSee('4 of 5 used')->assertDontSee('data-plan-stop', false);
        $this->issue();

        // Used up: the panel everywhere, a popup before typing a new invoice, drafts still saved.
        $this->get(route('dashboard'))->assertSee('data-plan-stop', false)->assertSee('Subscribe to continue invoicing.')->assertSee('Subscribe for ₹199 a month');
        $this->get(route('invoices.create'))->assertSee('id="plan-ask"', false)->assertSee('Save a draft for now');
        $draft = $this->refused();
        $this->get(route('invoices.show', $draft))->assertSee(route('plan.index', ['invoice' => $draft->id]));

        // Paid and reported: back on the draft, which can now be issued.
        $this->post(route('plan.store'), ['months' => 12, 'upi_reference' => '4321 0987 6543', 'invoice' => $draft->id])->assertRedirect(route('invoices.show', $draft));
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email) && $m->heading === 'We have your payment details');
        $this->get(route('plan.index'))->assertSee('Matching with our bank')->assertSee('432109876543')->assertDontSee('Download receipt');
        $this->post(route('invoices.finalize', $draft))->assertSessionHasNoErrors();
        $this->assertNotNull($draft->fresh()->finalized_at);

        // No receipt before the money is found.
        $payment = PlanPayment::sole();
        $this->get(route('plan.receipt', $payment))->assertNotFound();
        $this->actingAs($this->admin())->post(route('admin.plan-payments.approve', $payment))->assertSessionHas('status');
        Mail::assertSent(PlanMail::class, fn ($m) => $m->heading === 'Your Apna Invoice subscription is active'
            && $m->hasTo($this->user->email) && count($m->attachments()) === 1);

        $this->actingAs($this->user->fresh())->get(route('plan.index'))->assertSee('Subscription active until 04 Jan 2028')->assertSee('Download receipt')->assertDontSee('Matching with our bank');
        $this->get(route('dashboard'))->assertDontSee('data-plan-notice', false)->assertDontSee('data-plan-meter', false);
        $pdf = $this->get(route('plan.receipt', $payment))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $html = view('plan.receipt', ['payment' => $payment->fresh(), 'user' => $this->user, 'company' => $this->company])->render();
        foreach ([$payment->receiptNumber(), '&#8377; 1,999', '432109876543', '05 Jan 2027 to 04 Jan 2028', 'not a tax invoice'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        // Nobody else can open it.
        [$other] = $this->account();
        $this->actingAs($other)->get(route('plan.receipt', $payment))->assertNotFound();
    }

    public function test_an_early_account_has_no_limit_until_31_march_and_must_subscribe_from_1_april(): void
    {
        $this->registeredEarly('2026-12-31 23:59:59');
        $this->issue(7);
        $this->get(route('dashboard'))->assertOk()->assertSee('data-subscription-card', false)
            ->assertSee('Nothing to pay until 31 Mar 2027')->assertSee('From 01 Apr 2027')->assertDontSee('data-plan-stop', false)
            ->assertSee('data-subscribe', false)->assertDontSee('of 5 used')
            // The side menu asks only in the last weeks; the top bar has the button all along.
            ->assertDontSee('data-plan-meter', false);
        $this->get(route('plan.index'))->assertOk()->assertSee('Subscribe from')->assertSee('01 Apr 2027')->assertDontSee('of 5 used');
        $this->travelTo('2027-03-31 23:59:00');
        $this->issue();
        $this->get(route('invoices.index'))->assertSee('From 01 Apr 2027 a subscription is needed')->assertSee('data-plan-meter', false)->assertSee('Subscribe for ₹199 a month');

        $this->travelTo('2027-04-01 00:00:10');
        app()->forgetScopedInstances();
        $draft = $this->refused();
        $this->get(route('dashboard'))->assertSee('data-plan-stop', false)->assertSee('Your early access ended on 31 Mar 2027')
            ->assertSee('Subscribe for ₹199 a month')->assertDontSee('data-subscription-card', false)->assertDontSee('of 5 used');
        $this->get(route('plan.index'))->assertSee('Subscribe to continue invoicing')->assertDontSee('of 5 used');
        $this->get(route('invoices.show', $draft))->assertOk();
        $this->get(route('reports.index'))->assertOk();
        $this->post(route('plan.store'), ['months' => 1, 'upi_reference' => '777777777777'])->assertSessionHasNoErrors();
        $this->post(route('invoices.finalize', $draft))->assertSessionHasNoErrors();
        $this->assertNotNull($draft->fresh()->finalized_at);
    }

    public function test_an_early_account_that_made_nothing_gets_no_included_invoices_in_april(): void
    {
        $this->registeredEarly();
        $this->travelTo('2027-04-01 09:00');
        $s = app(PlanService::class)->status($this->user);
        $this->assertSame(['needed', false, false, 0, 0], [$s['state'], $s['can_issue'], $s['can_quote'], $s['left'], $s['quotes_left']]);
        $this->actingAs($this->user)->get(route('quotations.create'))->assertRedirect(route('plan.index'))->assertSessionHas('warning', 'Your early access ended on 31 Mar 2027. Subscribe to make a new quotation.');
        Sanctum::actingAs($this->user);
        $this->getJson('/api/plan')->assertJson(['state' => 'needed', 'early' => true, 'can_quote' => false]);

        // Registered a second into 2027: five of each, also in April.
        $this->registeredEarly('2027-01-01 00:00:00');
        $s = app(PlanService::class)->status($this->user);
        $this->assertSame(['included', true, true, 5, 5], [$s['state'], $s['can_issue'], $s['can_quote'], $s['left'], $s['quotes_left']]);
    }

    public function test_early_accounts_are_emailed_around_31_march_unless_they_subscribed(): void
    {
        $this->registeredEarly();
        [$paid] = $this->account();
        $paid->forceFill(['created_at' => '2026-11-01', 'plan_ends_on' => '2027-06-30'])->save();
        [$waiting] = $this->account();
        $waiting->forceFill(['created_at' => '2026-11-01'])->save();
        app(PlanService::class)->report($waiting, 1, '565656565656');
        $this->account(); // registered in 2027
        $sent = [];
        foreach (['2027-03-25', '2027-03-26', '2027-03-30', '2027-03-31', '2027-04-01', '2027-04-02'] as $day) {
            $this->travelTo("{$day} 10:00");
            Mail::fake();
            $this->artisan('plan:emails')->assertSuccessful();
            foreach (Mail::sent(PlanMail::class) as $m) {
                $this->assertTrue($m->hasTo($this->user->email));
                $this->assertDoesNotMatchRegularExpression('/\bfree\b/i', $m->render());
                $sent[] = [$day, $m->heading];
            }
        }
        $this->assertSame([
            ['2027-03-26', 'Subscribe by 31 Mar 2027 to go on billing'],
            ['2027-03-30', 'Subscribe by 31 Mar 2027 to go on billing'],
            ['2027-04-01', 'Subscribe to continue invoicing'],
        ], $sent);
    }

    public function test_a_confirmed_payment_gets_a_numbered_gst_invoice_that_never_changes(): void
    {
        config(['billing.gstin' => '06AAACT2727Q1ZW', 'billing.address' => 'Test Market, Faridabad']);
        State::firstOrCreate(['gst_code' => '06'], ['name' => 'Haryana', 'code' => 'HR']);
        $plans = app(PlanService::class);
        $admin = $this->admin();

        // Maharashtra pays IGST.
        $this->actingAs($this->user)->get(route('plan.index'))->assertSee('Your GST invoice will be made out to')->assertSee($this->company->name);
        $a = $plans->report($this->user, 1, '100000000001');
        $this->assertNull($a->invoice_number);
        $plans->approve($a, $admin);
        $a->refresh();
        $this->assertSame('AI/26-27/00001', $a->invoice_number);
        $this->assertEquals(['rate' => 18, 'taxable' => 168.64, 'igst' => 30.36, 'cgst' => 0, 'sgst' => 0], $a->billing['tax']);

        // Haryana pays CGST and SGST; the number runs on.
        [$local, $company] = $this->account();
        $company->update(['state_id' => State::firstWhere('gst_code', '06')->id]);
        $b = $plans->report($local, 3, '100000000002');
        $plans->approve($b, $admin);
        $b->refresh();
        $this->assertSame('AI/26-27/00002', $b->invoice_number);
        $this->assertEquals(['rate' => 18, 'taxable' => 505.94, 'igst' => 0, 'cgst' => 45.53, 'sgst' => 45.53], $b->billing['tax']);
        foreach ([199, 597, 1194, 1999, 2388] as $paid) {
            foreach ([true, false] as $inter) {
                $t = \App\Services\PlanInvoice::tax($paid, $inter);
                $this->assertEqualsWithDelta($paid, $t['taxable'] + $t['igst'] + $t['cgst'] + $t['sgst'], 0.001);
            }
        }

        // A payment we did not find keeps no customer details; found later, it gets its invoice.
        [$late] = $this->account();
        $x = $plans->report($late, 1, '100000000009');
        $this->assertTrue($plans->reject($x, $admin, null));
        $this->assertNull($x->fresh()->billing);
        $plans->approve($x->fresh(), $admin);
        $this->assertSame('AI/26-27/00003', $x->fresh()->invoice_number);

        // Issued: a later change of name does not reach it.
        $old = $this->company->name;
        $this->company->update(['name' => 'Renamed Traders']);
        $html = view('plan.tax-invoice', ['payment' => $a->fresh()])->render();
        foreach (['Tax invoice', 'AI/26-27/00001', '06AAACT2727Q1ZW', 'Maharashtra (27)', '997331', '168.64', '30.36', '199.00', e($old)] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Renamed Traders', $html);
        $this->get(route('plan.index'))->assertSee('Download GST invoice');
        $this->get(route('plan.receipt', $a))->assertOk()->assertDownload('Apna-Invoice-GST-invoice-AI-26-27-00001.pdf');
        $this->assertStringContainsString('Your GST invoice is attached', PlanMail::confirmed($a)->render());

        // Next financial year starts at 1 again. A month from referrals has no invoice.
        $this->travelTo('2027-04-02');
        $c = $plans->report($this->user, 1, '100000000003');
        $plans->approve($c, $admin);
        $this->assertSame('AI/27-28/00001', $c->fresh()->invoice_number);

        $csv = $this->actingAs($admin)->get(route('admin.plan-payments.export', ['month' => '2027-01']))->assertOk()->streamedContent();
        $this->assertStringContainsString('AI/26-27/00002', $csv);
        $this->assertStringContainsString('06-Haryana', $csv);
        $this->assertStringNotContainsString('AI/27-28', $csv);
        $this->actingAs($this->user)->get(route('admin.plan-payments.export', ['month' => '2027-01']))->assertForbidden();
    }

    public function test_payments_confirmed_before_the_gstin_was_set_get_their_invoice_once(): void
    {
        $plans = app(PlanService::class);
        $p = $plans->report($this->user, 1, '200000000001');
        $admin = $this->admin();
        $plans->approve($p, $admin);
        $this->assertNull($p->fresh()->invoice_number);
        $this->user->forceFill(['referred_friends' => 10])->save();
        $this->assertTrue($plans->useReferralMonth($this->user));
        $this->artisan('plan:invoices')->assertSuccessful();
        Mail::assertNothingSent();
        $this->actingAs($admin)->get(route('admin.plan-payments.index'))->assertSee('BILLING_GSTIN');

        config(['billing.gstin' => '06AAACT2727Q1ZW', 'billing.address' => 'Test Market, Faridabad']);
        $this->artisan('plan:invoices')->expectsOutput('1 issued.');
        $this->artisan('plan:invoices')->expectsOutput('0 issued.');
        $this->assertSame('AI/26-27/00001', $p->fresh()->invoice_number);
        Mail::assertSentCount(1);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email) && count($m->attachments()) === 1 && str_contains($m->render(), 'AI/26-27/00001'));
        $this->actingAs($admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertSee('GST invoice AI/26-27/00001')->assertDontSee('BILLING_GSTIN');
    }

    public function test_renewal_emails_go_five_days_and_one_day_before_and_the_day_after(): void
    {
        $this->user->forceFill(['plan_ends_on' => '2027-02-10'])->save();
        $sent = [];
        foreach (['2027-02-04', '2027-02-05', '2027-02-06', '2027-02-09', '2027-02-10', '2027-02-11', '2027-02-12'] as $day) {
            $this->travelTo("{$day} 10:00");
            Mail::fake();
            $this->artisan('plan:emails')->assertSuccessful();
            foreach (Mail::sent(PlanMail::class) as $m) {
                $sent[$day] = $m->heading;
            }
        }
        $this->assertSame([
            '2027-02-05' => 'Your Apna Invoice subscription ends on 10 Feb 2027',
            '2027-02-09' => 'Your Apna Invoice subscription ends on 10 Feb 2027',
            '2027-02-11' => 'Your Apna Invoice subscription ended on 10 Feb 2027',
        ], $sent);

        $this->actingAs($this->admin())->get(route('admin.plan-payments.index', ['status' => 'renewals']))->assertRedirect(route('admin.subscriptions.index', ['group' => 'ending']));
        $this->get(route('admin.subscriptions.index', ['group' => 'ended']))->assertOk()
            ->assertSee($this->user->email)->assertSee('10 Feb 2027');
        $this->actingAs($this->user->fresh());
        app()->forgetScopedInstances();
        $this->issue(5);
        $this->get(route('dashboard'))->assertSee('Your subscription ended on 10 Feb 2027')->assertSee('Renew for ₹199 a month');
    }
}
