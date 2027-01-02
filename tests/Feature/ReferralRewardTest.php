<?php

namespace Tests\Feature;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PlanPayment;
use App\Models\Referral;
use App\Models\State;
use App\Models\User;
use App\Services\ReferralRewards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The referral offer: refer a friend, and when they issue their first invoice
 * it counts; ten of them give you a month of the plan. A sign-up or a draft does not count.
 */
class ReferralRewardTest extends TestCase
{
    use RefreshDatabase;

    private User $referrer;
    private User $friend;
    private Invoice $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $state = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->referrer = User::factory()->create(['name' => 'Arbaz']);
        $this->referrer->ensureReferralCode();

        $this->friend = User::factory()->create(['name' => 'Rahul Traders', 'referred_by_user_id' => $this->referrer->id]);
        Referral::create([
            'referrer_user_id' => $this->referrer->id, 'referee_user_id' => $this->friend->id,
            'referral_code' => $this->referrer->referral_code, 'reward_status' => 'pending', 'signed_up_at' => now(),
        ]);

        $company = Company::factory()->create(['user_id' => $this->friend->id, 'state_id' => $state->id, 'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'onboarded_at' => now()]);
        $this->friend->forceFill(['active_company_id' => $company->id])->save();
        $customer = Customer::factory()->create(['user_id' => $this->friend->id, 'company_id' => $company->id, 'state_id' => $state->id]);

        $this->actingAs($this->friend)->post(route('invoices.store'), [
            'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Goods', 'hsn_sac' => '72085100', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $this->draft = Invoice::latest('id')->firstOrFail();
    }

    private function friendIssues(): void
    {
        $this->actingAs($this->friend)->post(route('invoices.finalize', $this->draft))->assertSessionHasNoErrors();
    }

    private function counted(): int
    {
        return $this->referrer->fresh()->referred_friends;
    }

    public function test_a_sign_up_or_a_draft_does_not_count(): void
    {
        $this->assertSame('pending', Referral::first()->reward_status);
        $this->assertSame(0, $this->counted());
    }

    public function test_the_friends_first_issued_invoice_counts_once_and_says_so(): void
    {
        Mail::fake();
        $this->friendIssues();

        $this->assertSame('rewarded', Referral::first()->reward_status);
        $this->assertSame(1, $this->counted());
        $this->assertNull($this->referrer->fresh()->lifetime_free_at);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->referrer->email) && $m->heading === '1 of 10 friends have joined with your code' && str_contains($m->render(), 'Rahul Traders'));

        $second = $this->draft->replicate(['invoice_number', 'finalized_at']);
        $second->status = 'draft';
        $second->save();
        $second->update(['finalized_at' => now(), 'status' => 'final']);
        $this->assertSame(1, $this->counted());
        Mail::assertSentCount(1);

        // The friend closing their account takes nothing away.
        Referral::query()->delete();
        $this->assertSame(1, $this->counted());
    }

    public function test_ten_friends_give_one_month_to_start_when_the_owner_likes(): void
    {
        Mail::fake();
        config(['billing.upi_id' => 'shop@okbank']);
        $this->travelTo('2027-01-10 10:00');
        $this->referrer->forceFill(['referred_friends' => 9, 'created_at' => now()])->save();
        $this->actingAs($this->referrer->fresh())->get(route('plan.index'))->assertDontSee('Start 1 month');
        $this->post(route('plan.referral-month'))->assertSessionHas('error');

        $this->friendIssues();
        $this->assertSame(1, ReferralRewards::monthsLeft($this->referrer->fresh()));
        Mail::assertSent(PlanMail::class, fn ($m) => $m->heading === 'You have earned 1 month of Apna Invoice');
        $this->assertNull($this->referrer->fresh()->plan_ends_on, 'nothing starts by itself');

        $this->actingAs($this->referrer->fresh())->get(route('referrals.index'))->assertOk()->assertSee('You have 1 month to use.');
        $this->get(route('plan.index'))->assertOk()->assertSee('Start 1 month')->assertSee('10 Jan 2027 to 09 Feb 2027');
        $this->post(route('plan.referral-month'))->assertSessionHas('status');
        $this->assertSame('2027-02-09', $this->referrer->fresh()->plan_ends_on->toDateString());
        $this->actingAs($this->referrer->fresh())->post(route('plan.referral-month'))->assertSessionHas('error');
        $this->assertSame('2027-02-09', $this->referrer->fresh()->plan_ends_on->toDateString());
        $this->actingAs($this->referrer->fresh())->get(route('plan.index'))->assertSee('For referring friends, started')->assertDontSee('Start 1 month');

        // Twenty friends: a second month, after the first. Neither has a UPI reference.
        $this->referrer->fresh()->forceFill(['referred_friends' => 20])->save();
        $this->actingAs($this->referrer->fresh())->post(route('plan.referral-month'))->assertSessionHas('status');
        $this->assertSame('2027-03-09', $this->referrer->fresh()->plan_ends_on->toDateString());
        $this->assertSame(2, PlanPayment::whereNull('upi_reference')->where('amount', 0)->count());

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertOk()->assertSee('Month earned by referring friends');
    }

    public function test_for_an_early_account_the_month_starts_after_the_open_period(): void
    {
        config(['billing.upi_id' => 'shop@okbank']);
        $this->travelTo('2026-12-28 10:00');
        $this->referrer->forceFill(['referred_friends' => 10, 'created_at' => '2026-11-01'])->save();
        $this->actingAs($this->referrer->fresh())->post(route('plan.referral-month'))->assertSessionHas('status');
        $this->assertSame('2027-04-30', $this->referrer->fresh()->plan_ends_on->toDateString());
    }

    public function test_a_second_account_of_the_same_person_does_not_count(): void
    {
        $this->referrer->forceFill(['phone' => '+919876543210'])->save();
        $this->friend->forceFill(['phone' => '9876543210'])->save();
        $this->friendIssues();
        $this->assertSame('disqualified', Referral::first()->reward_status);
        $this->assertSame(0, $this->counted());
        $this->actingAs($this->referrer->fresh())->get(route('referrals.index'))->assertSee('Not eligible');
    }

    public function test_the_same_gstin_does_not_count_either(): void
    {
        $gstin = '27AAPFU0939F1ZV';
        Company::where('user_id', $this->friend->id)->update(['gstin' => $gstin]);
        Company::factory()->create(['user_id' => $this->referrer->id, 'gstin' => $gstin]);
        app(ReferralRewards::class)->invoiceIssuedBy($this->friend->id);
        $this->assertSame('disqualified', Referral::first()->reward_status);
    }

    public function test_friends_who_signed_up_under_the_old_offer_still_earn_what_was_promised(): void
    {
        Referral::first()->forceFill(['offer' => 'lifetime'])->save();
        $this->friendIssues();
        $this->assertTrue($this->referrer->fresh()->hasLifetimeFreeAccess());
        $this->actingAs($this->referrer->fresh())->get(route('referrals.index'))->assertOk()
            ->assertSee('Your account has no subscription fee, for life.')
            ->assertSee('when Rahul Traders issued their first invoice', false);
    }

    public function test_a_mail_failure_does_not_stop_the_friends_invoice(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail down'));
        $this->friendIssues();
        $this->assertNotNull($this->draft->fresh()->finalized_at);
        $this->assertSame(1, $this->counted());
    }

    public function test_the_app_gets_the_offer_and_the_count(): void
    {
        $this->friendIssues();
        Sanctum::actingAs($this->referrer->fresh());
        $this->getJson('/api/referrals')->assertOk()
            ->assertJsonPath('friends_counted', 1)->assertJsonPath('friends_needed', 10)->assertJsonPath('months_left', 0)
            ->assertJsonPath('lifetime_free', false)->assertJsonPath('stats.rewarded', 1);
    }

    public function test_every_page_states_the_new_offer_and_none_the_old_one(): void
    {
        foreach (['/', '/pricing', '/terms'] as $url) {
            $text = html_entity_decode(strip_tags($this->get($url)->assertOk()->getContent()), ENT_QUOTES);
            if ($url !== '/') { // the home page is kept short and leaves it to Pricing
                $this->assertMatchesRegularExpression('/10 (friends|people).{0,260}(1|one) month/s', $text, $url);
            }
            $this->assertDoesNotMatchRegularExpression('/1% off|never pay (a subscription|the monthly) fee|One friend is enough/i', $text, $url);
        }
        foreach (['referrals.index', 'help', 'settings.index'] as $route) {
            $this->actingAs($this->referrer)->get(route($route))->assertOk()->assertSee('1 month of the plan', false)->assertDontSee('never pay a subscription fee');
        }
    }

    public function test_someone_who_was_not_referred_earns_nothing_for_anyone(): void
    {
        $loner = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $loner->id, 'status' => 'draft', 'finalized_at' => null]);
        $invoice->update(['finalized_at' => now(), 'status' => 'final']);

        $this->assertSame(0, User::where('referred_friends', '>', 0)->count());
    }
}
