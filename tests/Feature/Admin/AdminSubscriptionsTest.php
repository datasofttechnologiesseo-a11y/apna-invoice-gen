<?php

namespace Tests\Feature\Admin;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\PlanReminder;
use App\Models\User;
use App\Services\PlanService;
use App\Support\SubscriptionList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The admin sees every subscription, its dates to the minute, and the reminders sent. */
class AdminSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.upi_id' => 'shop@okbank', 'billing.gstin' => '']);
        Mail::fake();
        $this->travelTo('2027-05-01 11:30');
        $this->admin = $this->account('Admin Person', '2026-01-01');
        $this->admin->forceFill(['is_super_admin' => true, 'lifetime_free_at' => now()])->save();
    }

    private function account(string $name, string $registered = '2027-04-01 09:00', ?string $ends = null): User
    {
        $u = User::factory()->create(['name' => $name, 'phone' => '9876500001']);
        $u->forceFill(['created_at' => $registered, 'plan_ends_on' => $ends])->save();
        Company::factory()->recycle($u)->create();

        return $u->fresh();
    }

    private function describe(User $u): array
    {
        return SubscriptionList::describe(SubscriptionList::find($u));
    }

    public function test_every_account_is_listed_with_its_status_and_filtered(): void
    {
        $people = [
            'active' => $this->account('Asha Active', ends: '2027-07-01'), 'ending' => $this->account('Esha Ending', ends: '2027-05-04'),
            'ended' => $this->account('Omar Over', ends: '2027-04-20'), 'early_over' => $this->account('Early Eka', '2026-12-31 23:59'),
            'included' => $this->account('Nina New'),
        ];
        foreach ($people as $state => $u) {
            $this->assertSame($state, $this->describe($u)['state']);
        }

        $this->assertSame('4 days left', $this->describe($people['ending'])['note']); // 1 to 4 May
        $this->assertSame('11 days ago', $this->describe($people['ended'])['note']);

        $names = fn (?string $group) => SubscriptionList::query(new Request(array_filter(['group' => $group])))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Asha Active', 'Esha Ending'], $names('active'));
        $this->assertSame(['Esha Ending'], $names('ending'));
        $this->assertSame(['Early Eka', 'Omar Over'], $names('ended'));
        $this->assertSame([], $names('early'));
        $this->assertSame(['Nina New'], $names('included'));
        $this->assertSame(['Admin Person'], $names('lifetime'));
        $this->assertCount(6, $names(null));

        $this->actingAs($this->admin)->get(route('admin.subscriptions.index'))->assertOk()
            ->assertSeeInOrder(['Asha Active', 'Esha Ending', 'Omar Over'])->assertSee('01 Jul 2027')->assertSee('11:59 PM')
            ->assertSee('Included invoices')->assertSee('Early access ended');
        $this->get(route('admin.subscriptions.index', ['group' => 'ending', 'search' => 'nobody']))->assertOk()->assertSee('No accounts here.');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Payments to check');

        $this->travelTo('2027-03-31 23:00');
        $this->assertSame('early', $this->describe($people['early_over'])['state']);
        $this->assertSame(['Early Eka'], $names('early'));
    }

    public function test_dates_are_exact_and_a_paid_month_shows_its_payment(): void
    {
        $u = $this->account('Asha');
        $plans = app(PlanService::class);
        $p = $plans->report($u, 1, '111111111111');
        $this->assertTrue($this->describe($u)['pending']);
        $this->actingAs($this->admin)->get(route('admin.subscriptions.index'))->assertSee('Payment to check');
        $plans->approve($p, $this->admin);
        $plans->approve($plans->report($u, 1, '222222222222'), $this->admin); // renewed early: runs on

        $s = $this->describe($u->fresh());
        $this->assertSame('2027-05-01 11:30:00', $s['start']->toDateTimeString());
        $this->assertSame('2027-06-30 23:59:59', $s['end']->toDateTimeString());
        $this->assertSame('2027-06-25 10:00:00', $s['next_reminder']->toDateTimeString());
        $this->assertSame(398.0, $s['paid']);
        $this->get(route('admin.users.show', $u))->assertOk()->assertSee('01 May 2027, 11:30 AM to 31 May 2027, 11:59 PM')
            ->assertSee('01 Jun 2027, 12:00 AM to 30 Jun 2027, 11:59 PM')->assertSee('222222222222');
        $csv = $this->get(route('admin.subscriptions.export', ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Asha', $csv);
        $this->assertStringStartsWith('PK', $this->get(route('admin.subscriptions.export'))->assertOk()->streamedContent());
    }

    public function test_an_early_payment_waits_for_its_first_day(): void
    {
        $this->travelTo('2027-02-01 10:30');
        $u = $this->account('Early Payer', '2026-12-01');
        $plans = app(PlanService::class);
        $plans->approve($plans->report($u, 1, '333333333333'), $this->admin);
        $s = $this->describe($u->fresh());
        $this->assertSame(['starting', '2027-04-01 00:00:00', '2027-04-30 23:59:59'], [$s['state'], $s['start']->toDateTimeString(), $s['end']->toDateTimeString()]);
        $this->assertSame('Starts in 59 days', $s['note']);
    }

    public function test_automatic_reminders_are_kept_and_not_repeated(): void
    {
        $u = $this->account('Esha', ends: '2027-05-06');
        $this->artisan('plan:emails');
        $this->artisan('plan:emails');
        Mail::assertSent(PlanMail::class, 1);
        $r = $u->planReminders()->sole();
        $this->assertSame(['ending', true, null], [$r->kind, $r->sent, $r->sent_by]);
        $this->assertSame('2027-05-05 10:00:00', $this->describe($u)['next_reminder']->toDateTimeString());
        $this->actingAs($this->admin)->get(route('admin.users.show', $u))->assertSee('Subscription ending')->assertSee('Automatic');
    }

    public function test_an_admin_sends_one_reminder_a_day_by_hand(): void
    {
        $u = $this->account('Omar', ends: '2027-04-20');
        $this->actingAs($this->admin)->get(route('admin.subscriptions.index'))->assertSee('Send reminder')->assertSee('https://wa.me/919876500001');
        $this->post(route('admin.subscriptions.remind', $u))->assertSessionHas('status');
        $this->post(route('admin.subscriptions.remind', $u))->assertSessionHas('error');
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($u->email) && str_contains($m->heading, 'ended on 20 Apr 2027'));
        Mail::assertSent(PlanMail::class, 1);
        $this->assertSame($this->admin->id, $u->planReminders()->sole()->sent_by);

        $fine = $this->account('Asha', ends: '2027-12-31');
        $this->post(route('admin.subscriptions.remind', $fine))->assertSessionHas('error');
        $unverified = $this->account('Uma', ends: '2027-04-20');
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->post(route('admin.subscriptions.remind', $unverified))->assertSessionHas('error');
        Mail::assertSent(PlanMail::class, 1);
    }

    public function test_a_failed_email_is_noted_as_failed(): void
    {
        $u = $this->account('Omar', ends: '2027-04-20');
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail server down'));
        $this->actingAs($this->admin)->post(route('admin.subscriptions.remind', $u))->assertSessionHas('error');
        $this->assertFalse($u->planReminders()->sole()->sent);
        $this->get(route('admin.users.show', $u))->assertSee('Not sent, email failed');
    }

    public function test_every_reminder_renders_for_the_account_it_fits(): void
    {
        config(['billing.included_invoices' => 0]);
        $used = $this->account('Used Up');
        $this->assertSame('used_up', $this->describe($used)['state']);
        $this->assertTrue(PlanReminder::deliver($used, PlanReminder::kindFor($used)));
        Mail::assertSent(PlanMail::class, fn ($m) => str_contains($m->render(), 'come with your Apna Invoice account'));
    }

    public function test_team_members_are_not_listed_or_asked_to_pay(): void
    {
        $owner = $this->account('Owner', ends: '2027-06-30');
        $this->travelTo('2027-03-26 10:00');
        $staff = User::factory()->create(['name' => 'Staff Person']);
        $staff->forceFill(['created_at' => '2026-12-01'])->save();
        CompanyMember::create(['company_id' => $owner->companies()->first()->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 'tok', 'invited_by' => $owner->id, 'accepted_at' => now()]);
        $this->artisan('plan:emails');
        Mail::assertNotSent(PlanMail::class, fn ($m) => $m->hasTo($staff->email));
        $this->actingAs($this->admin)->get(route('admin.subscriptions.index'))->assertDontSee('Staff Person');
        $this->get(route('admin.users.show', $staff))->assertOk()->assertDontSee('id="subscription"', false);
        $this->post(route('admin.subscriptions.remind', $staff))->assertSessionHas('error');
    }

    public function test_an_admin_adds_months_by_hand_once_per_form(): void
    {
        config(['billing.gstin' => '27AAPFU0939F1ZV']);
        $u = $this->account('Omar', ends: '2027-05-10');
        $url = route('admin.subscriptions.months', $u);
        $this->actingAs($this->admin)->get(route('admin.users.show', $u))->assertSee('Add months by hand')->assertSee('12 months, ₹1,999, to 10 May 2028');

        $form = ['months' => 12, 'paid_by' => 'cash', 'admin_note' => 'Paid at the shop <b>', 'ends_on' => '2027-05-10'];
        $this->post($url, $form)->assertSessionHas('status');
        $this->post($url, $form)->assertSessionHas('error'); // a double click
        $p = $u->planPayments()->sole();
        $this->assertSame(['1999.00', 'AI/27-28/00001', '2028-05-10', $this->admin->id], [$p->amount, $p->invoice_number, $p->ends_on->toDateString(), $p->reviewed_by]);
        $this->assertSame('2028-05-10', $u->fresh()->plan_ends_on->toDateString());
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($u->email) && str_contains($m->render(), 'cash payment of ₹1999.00') && count($m->attachments()) === 1);
        $this->assertStringContainsString('Paid by cash', view('plan.tax-invoice', ['payment' => $p])->render());

        $this->post($url, ['months' => 1, 'paid_by' => 'none', 'ends_on' => '2028-05-10'])->assertSessionHas('status');
        $gift = $u->planPayments()->latest('id')->first();
        $this->assertSame(['0.00', null], [$gift->amount, $gift->invoice_number]);
        Mail::assertSent(PlanMail::class, fn ($m) => str_contains($m->render(), 'at no charge') && $m->attachments() === []);
        $this->get(route('admin.users.show', $u))->assertSee('Your note: Paid at the shop <b>')->assertSee('No charge');
        $this->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertOk()->assertSee('Cash');
        $this->assertStringContainsString('Cash', $this->get(route('admin.plan-payments.export', ['month' => '2027-05']))->streamedContent());

        $this->post($url, ['months' => 2, 'paid_by' => 'card', 'ends_on' => '2027-09-10'])->assertSessionHasErrors(['months', 'paid_by']);
        app(PlanService::class)->report($u, 1, '444444444444');
        $this->post($url, ['months' => 1, 'paid_by' => 'bank', 'ends_on' => $u->fresh()->plan_ends_on->toDateString()])->assertSessionHas('error');

        $this->actingAs($u->fresh())->get(route('plan.index'))->assertOk()->assertSee('Cash, added')->assertSee('No charge, added')->assertDontSee('Paid at the shop');
        $this->post($url, $form)->assertForbidden();
    }

    public function test_months_paid_by_bank_transfer_without_a_gstin_get_a_receipt(): void
    {
        $u = $this->account('Nina');
        $this->actingAs($this->admin)->post(route('admin.subscriptions.months', $u), ['months' => 1, 'paid_by' => 'bank'])->assertSessionHas('status');
        $p = $u->planPayments()->sole();
        $html = view('plan.receipt', ['payment' => $p, 'user' => $u, 'company' => null])->render();
        $this->assertStringContainsString('Bank transfer', $html);
        $this->assertStringNotContainsString('UPI', $html);
        $this->assertSame('active', $this->describe($u->fresh())['state']);
    }

    public function test_only_an_admin_gets_in(): void
    {
        $u = $this->account('Asha');
        $this->actingAs($u)->get(route('admin.subscriptions.index'))->assertForbidden();
        $this->get(route('admin.subscriptions.export'))->assertForbidden();
        $this->post(route('admin.subscriptions.remind', $u))->assertForbidden();
    }
}
