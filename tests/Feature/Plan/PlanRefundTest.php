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

/** Money returned to a subscriber: the months go, the invoice stays, a credit note is given. */
class PlanRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.upi_id' => 'shop@okbank', 'billing.gstin' => '06AAACT2727Q1ZW', 'billing.address' => 'Test Market, Faridabad']);
        Mail::fake();
        $this->travelTo('2027-01-05 10:00');
        $state = State::firstOrCreate(['gst_code' => '27'], ['name' => 'Maharashtra', 'code' => 'MH']);
        $this->user = User::factory()->create();
        Company::factory()->recycle($this->user)->create(['state_id' => $state->id, 'gstin' => null]);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    private function paid(string $reference, int $months = 1): PlanPayment
    {
        $p = app(PlanService::class)->report($this->user, $months, $reference);
        app(PlanService::class)->approve($p, $this->admin);

        return $p->fresh();
    }

    private function refund(PlanPayment $p, array $with = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.plan-payments.refund', $p), $with + ['refund_for' => 'mistake', 'refund_reason' => 'Paid twice', 'refund_reference' => '700000000001']);
    }

    public function test_a_payment_made_twice_is_refunded_with_a_credit_note(): void
    {
        $first = $this->paid('100000000001');
        $second = $this->paid('100000000002');
        $this->assertSame('2027-03-04', $this->user->fresh()->plan_ends_on->toDateString());

        // The earlier one is under a later period, so it cannot go first.
        $this->refund($first)->assertSessionHas('error');
        $this->assertSame('approved', $first->fresh()->status);
        $this->refund($second, ['refund_reason' => ''])->assertSessionHasErrors('refund_reason');

        $this->refund($second)->assertSessionHas('status', 'Recorded. The subscription now ends on 04 Feb 2027.');
        $second->refresh();
        $this->assertSame(['refunded', 'AC/26-27/00001', 'AI/26-27/00002'], [$second->status, $second->credit_note_number, $second->invoice_number]);
        $this->assertSame('2027-02-04', $this->user->fresh()->plan_ends_on->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.payment_refunded']);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email) && $m->heading === 'Your refund of ₹199.00' && count($m->attachments()) === 1);
        $this->assertStringContainsString('runs until 04 Feb 2027', PlanMail::refunded($second)->render());

        // Not a second time, and it cannot be confirmed again.
        $this->refund($second)->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.plan-payments.approve', $second))->assertSessionHas('error');

        // Both papers stay open to the customer and to us, and to nobody else.
        $html = view('plan.tax-invoice', ['payment' => $second, 'credit' => true])->render();
        foreach (['Credit note', 'AC/26-27/00001', 'Against tax invoice AI/26-27/00002', 'Reason: Paid twice', 'Total refunded', '168.64', '30.36'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->actingAs($this->user->fresh())->get(route('plan.index'))->assertOk()->assertSee('Refunded on 05 Jan 2027')->assertSee('Download GST credit note');
        $this->get(route('plan.receipt', [$second, 'credit_note' => 1]))->assertDownload('Apna-Invoice-GST-credit-note-AC-26-27-00001.pdf');
        $this->get(route('plan.receipt', $second))->assertDownload('Apna-Invoice-GST-invoice-AI-26-27-00002.pdf');
        $this->get(route('plan.receipt', [$first, 'credit_note' => 1]))->assertNotFound();
        $this->get(route('admin.plan-payments.document', $second))->assertForbidden();
        $this->post(route('admin.plan-payments.refund', $first))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('plan.receipt', [$second, 'credit_note' => 1]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.plan-payments.document', [$second, 'credit_note' => 1]))->assertOk();
        $this->get(route('admin.plan-payments.index', ['status' => 'refunded']))->assertOk()->assertSee('AC/26-27/00001')->assertSee('Paid twice');
        $this->get(route('admin.users.show', $this->user))->assertOk()->assertSee('Refunded');

        // For filing: the invoice as it was, and the credit note taken off.
        $csv = $this->get(route('admin.plan-payments.export', ['month' => '2027-01']))->streamedContent();
        $this->assertMatchesRegularExpression('~AC/26-27/00001"?,05-01-2027.*-168\.64,-30\.36,.*-199\.00,100000000002,"Credit note",AI/26-27/00002~', $csv);
        $this->assertSame(1, substr_count($csv, 'AI/26-27/00002,05-01-2027'));
    }

    public function test_refunding_the_only_payment_puts_the_account_back_where_it_was(): void
    {
        $p = $this->paid('100000000003', 12);
        $this->refund($p, ['refund_reference' => ''])->assertSessionHas('status', 'Recorded. The account has no subscription now.');
        $this->assertNull($this->user->fresh()->plan_ends_on);
        $this->assertSame('included', app(PlanService::class)->status($this->user->fresh())['state']);
        $this->actingAs($this->user->fresh())->get(route('plan.index'))->assertOk()->assertSee('Subscribe in 3 steps');
        // They can pay again, and the numbers run on.
        $this->assertSame('AI/26-27/00002', $this->paid('100000000004')->invoice_number);
    }

    /** 1 month is never refunded for a change of mind; 3, 6 and 12 are, when asked for within 7 days. */
    public function test_the_refund_policy_is_followed_and_told_everywhere(): void
    {
        $this->actingAs($this->user)->get(route('plan.index'))->assertSee('1 month is not refundable')->assertSee('within 7 days of paying');
        $this->get(route('pages.refund'))->assertOk()->assertSee('A subscription bought for 1 month is not refundable')
            ->assertSee('3, 6 or 12 months at once')->assertSee('within 7 days of paying')->assertDontSee('14 days');
        $this->get(route('pages.pricing'))->assertOk()->assertSee('1 month is not refundable')->assertDontSee('within 14 days');

        $month = $this->paid('100000000007');
        $this->actingAs($this->admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertSee('1 month is not refundable')->assertDontSee('Asked within 7 days');
        $this->refund($month, ['refund_for' => 'policy'])->assertSessionHasErrors('refund_for');
        $this->assertSame('approved', $month->fresh()->status);

        $long = $this->paid('100000000008', 3);
        $this->assertSame('2027-01-12', $long->refundableUntil()->toDateString());
        $this->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertSee('Asked within 7 days, by 12 Jan 2027');
        $this->refund($long, ['refund_for' => 'policy'])->assertSessionHas('status');
        $this->assertSame('refunded', $long->fresh()->status);
    }

    public function test_without_our_gstin_there_is_a_refund_but_no_credit_note(): void
    {
        config(['billing.gstin' => '']);
        $p = $this->paid('100000000005');
        $this->refund($p)->assertSessionHas('status');
        $this->assertNull($p->fresh()->credit_note_number);
        $this->assertSame([], PlanMail::refunded($p->fresh())->attachments());
        $this->actingAs($this->user->fresh())->get(route('plan.receipt', $p))->assertNotFound();
        $this->get(route('plan.index'))->assertOk()->assertSee('Refunded on')->assertDontSee('Download GST credit note');
    }

    public function test_months_given_by_mistake_are_taken_back(): void
    {
        $p = app(PlanService::class)->addByHand($this->user, 3, 'none', null, null, $this->admin);
        $this->actingAs($this->admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertOk()->assertSee('Take back months');
        $this->refund($p)->assertSessionHas('status');
        $this->assertSame('Cancelled', $p->fresh()->statusLabel());
        $this->assertNull($p->fresh()->credit_note_number);
        $this->assertNull($this->user->fresh()->plan_ends_on);
    }

    /** 12 months chosen, ₹199 received: confirmed for 1 month, on an invoice of ₹199. */
    public function test_a_payment_is_confirmed_for_what_was_received(): void
    {
        $p = app(PlanService::class)->report($this->user, 12, '100000000006');
        $this->actingAs($this->admin)->post(route('admin.plan-payments.approve', $p), ['months' => 2])->assertSessionHasErrors('months');
        $this->post(route('admin.plan-payments.approve', $p), ['months' => 1])->assertSessionHas('status');
        $p->refresh();
        $this->assertSame([1, '199.00', '2027-02-04'], [$p->months, $p->amount, $p->ends_on->toDateString()]);
        $this->assertSame(168.64, $p->billing['tax']['taxable']);
    }

    public function test_subscribe_is_offered_while_a_new_account_is_set_up(): void
    {
        $new = User::factory()->create();
        $this->actingAs($new)->get(route('onboarding.business'))->assertOk()->assertSee('data-subscribe', false);
    }

    public function test_subscribe_on_the_public_pages_leads_to_the_payment_page(): void
    {
        foreach (['/', '/pricing', '/features', '/faq', '/how-to-use'] as $page) {
            $this->get($page)->assertOk()->assertSee('href="' . route('subscribe') . '"', false);
        }

        // New here: an account, the business name, then paying.
        $this->get('/subscribe')->assertRedirect(route('register'));
        $this->get(route('register'))->assertOk()->assertSee('To subscribe for ₹199 a month, create your account first');
        $new = User::factory()->create();
        $state = State::firstWhere('gst_code', '27');
        $this->actingAs($new)->post(route('onboarding.business.save'), ['name' => 'New Traders', 'state_id' => $state->id, 'country' => 'India', 'default_currency' => 'INR'])->assertRedirect(route('plan.index'));
        // Only the first time.
        $this->post(route('onboarding.business.save'), ['name' => 'New Traders', 'state_id' => $state->id, 'country' => 'India', 'default_currency' => 'INR'])->assertRedirect(route('onboarding.customer'));
        $this->get('/subscribe')->assertRedirect(route('plan.index'));

        // Nobody who has paid is asked again.
        $this->paid('100000000010', 3);
        $this->actingAs($this->user->fresh())->get('/pricing')->assertOk()->assertDontSee('data-subscribe', false)->assertSee('See your subscription');
    }

    public function test_an_existing_customer_logs_in_and_lands_on_the_payment_page(): void
    {
        $this->get('/subscribe');
        $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password'])->assertRedirect(route('plan.index'));
    }

    public function test_subscribe_is_not_offered_when_it_leads_nowhere(): void
    {
        // Sent a payment that is still being checked: do not ask for a second one.
        app(PlanService::class)->report($this->user, 3, '100000000077');
        $this->actingAs($this->user)->get('/pricing')->assertOk()->assertDontSee('href="' . route('subscribe') . '"', false);

        // Billing staff do not pay for the account; the owner's CA may.
        PlanPayment::query()->delete();
        $company = $this->user->ensureCompany();
        foreach (['staff' => false, 'accountant' => true] as $role => $offered) {
            $member = User::factory()->create();
            \App\Models\CompanyMember::create(['company_id' => $company->id, 'user_id' => $member->id, 'email' => $member->email,
                'role' => $role, 'token' => \App\Models\CompanyMember::newToken(), 'invited_by' => $this->user->id, 'accepted_at' => now()]);
            $member->forceFill(['active_company_id' => $company->id])->save();
            $page = $this->actingAs($member->fresh())->get('/pricing')->assertOk();
            $offered ? $page->assertSee('data-subscribe', false) : $page->assertDontSee('data-subscribe', false);
            $this->get('/plan')->assertStatus($offered ? 200 : 302);
        }

        // No UPI ID on the server: nothing to pay to.
        auth()->logout();
        config(['billing.upi_id' => '']);
        foreach (['/', '/pricing', '/features'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('href="' . route('subscribe') . '"', false);
        }
        $this->get('/subscribe')->assertRedirect(route('register'));
        $this->get(route('register'))->assertDontSee('To subscribe for');
    }
}
