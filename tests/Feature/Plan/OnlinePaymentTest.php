<?php

namespace Tests\Feature\Plan;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Models\State;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Subscriptions paid in the Razorpay window: they start by themselves, once per payment, whoever reports it first. */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sample-secret';

    private const HOOK = 'sample-hook';

    private User $user;

    private Company $company;

    /** What the pretend Razorpay answers. @var array<string, list<array<string, mixed>>> */
    private array $paid = [];

    private int $orders = 0;

    private bool $down = false;

    private bool $alreadyRefunded = false;

    private int $back = 0;

    private bool $lost = false;

    private bool $refusing = false;

    /** What Razorpay holds, in paise. Null: it does not say. */
    private ?int $balance = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.razorpay_key' => 'rzp_test_sample', 'billing.razorpay_secret' => self::SECRET, 'billing.razorpay_webhook_secret' => self::HOOK,
            'billing.pay_by' => 'by UPI, card or net banking', 'billing.gstin' => '06AAACT2727Q1ZW', 'billing.address' => 'Test Market, Faridabad', 'admin.super_admin_emails' => ['boss@example.test']]);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(fn ($r) => $this->razorpay($r));
        $this->travelTo('2027-01-05 10:00');
        [$this->user, $this->company] = $this->account();
    }

    private function account(): array
    {
        $state = State::firstOrCreate(['gst_code' => '27'], ['name' => 'Maharashtra', 'code' => 'MH']);
        $user = User::factory()->create(['phone' => '9876543210']);
        $company = Company::factory()->recycle($user)->create(['state_id' => $state->id, 'gstin' => null]);
        $user->forceFill(['active_company_id' => $company->id])->save();

        return [$user->fresh(), $company];
    }

    private function razorpay($r)
    {
        if ($this->down) {
            return Http::response(['error' => ['description' => 'The server is down']], 502);
        }
        $this->assertSame('Basic ' . base64_encode('rzp_test_sample:' . self::SECRET), $r->header('Authorization')[0]);
        $path = substr(parse_url($r->url(), PHP_URL_PATH), 4);

        return match (true) {
            $path === 'orders' && $r->method() === 'POST' => Http::response(['id' => 'order_' . ++$this->orders, 'amount' => $r['amount'], 'status' => 'created']),
            $path === 'orders' => Http::response(['items' => []]),
            $path === 'balance' => $this->balance === null ? Http::response(['error' => ['description' => 'Not allowed']], 400) : Http::response(['balance' => $this->balance, 'refund_credits' => 0]),
            (bool) preg_match('~^orders/(\w+)/payments$~', $path, $m) => Http::response(['items' => $this->paid[$m[1]] ?? []]),
            (bool) preg_match('~^payments/(\w+)/capture$~', $path, $m) => $this->capture($m[1]),
            (bool) preg_match('~^payments/(\w+)/refund$~', $path) => $this->refund($r),
            (bool) preg_match('~^payments/(\w+)/refunds$~', $path) => Http::response(['items' => [['id' => 'rfnd_9']]]),
            (bool) preg_match('~^payments/(\w+)$~', $path) => Http::response(['amount_refunded' => $this->alreadyRefunded ? 199900 : $this->back]),
        };
    }

    private function capture(string $id)
    {
        foreach ($this->paid as $order => [$p]) {
            if ($p['id'] === $id) {
                $this->paid[$order][0]['status'] = 'captured';

                return Http::response($this->paid[$order][0]);
            }
        }
    }

    private function refund($r)
    {
        return match (true) {
            $this->lost => Http::response(null, 504),
            $this->refusing => Http::response(['error' => ['description' => 'Refunds cannot be created on your account']], 400),
            $this->alreadyRefunded || $r['amount'] + $this->back > 199900 => Http::response(['error' => ['description' => 'The refund amount is more than what is left']], 400),
            $this->balance !== null && $r['amount'] > $this->balance => Http::response(['error' => ['description' => 'invalid request sent']], 400),
            default => Http::response(['id' => 'rfnd_1', 'status' => 'processed']),
        };
    }

    private function open(int $months = 1, array $with = []): PlanOrder
    {
        $r = $this->actingAs($this->user)->postJson(route('plan.checkout'), ['months' => $months] + $with)->assertOk();

        return PlanOrder::where('gateway_order_id', $r->json('order'))->sole();
    }

    private function entity(PlanOrder $o, string $id = 'pay_A1', string $status = 'captured', array $with = []): array
    {
        return $with + ['id' => $id, 'order_id' => $o->gateway_order_id, 'amount' => $o->paise(), 'currency' => 'INR', 'status' => $status, 'method' => 'upi'];
    }

    private function confirm(PlanOrder $o, string $id = 'pay_A1', ?string $signature = null, array $with = [])
    {
        return $this->postJson(route('plan.checkout.confirm'), $with + ['order' => $o->gateway_order_id, 'payment' => $id,
            'signature' => $signature ?? hash_hmac('sha256', $o->gateway_order_id . '|' . $id, self::SECRET)]);
    }

    /** Razorpay knows the payment it sends a message about, unless told otherwise. */
    private function hook(array $entity, string $event = 'payment.captured', ?string $signature = null, bool $known = true, int $minutesOld = 0)
    {
        if ($known && ! $signature && is_string($entity['order_id'] ?? null)) {
            $this->paid[$entity['order_id']] = [$entity];
        }
        $body = json_encode(['event' => $event, 'created_at' => now()->subMinutes($minutesOld)->getTimestamp(), 'payload' => ['payment' => ['entity' => $entity]]]);

        return $this->call('POST', '/api/razorpay/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, self::HOOK)], $body);
    }

    public function test_paying_starts_the_subscription_with_a_gst_invoice_and_an_email(): void
    {
        $r = $this->actingAs($this->user)->postJson(route('plan.checkout'), ['months' => 12])->assertOk()
            ->assertJsonPath('checkout.amount', 199900)->assertJsonPath('checkout.key', 'rzp_test_sample')->assertJsonPath('checkout.prefill.email', $this->user->email);
        $this->assertStringNotContainsString(self::SECRET, $r->getContent());
        $order = PlanOrder::sole();
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];

        $this->confirm($order)->assertOk()->assertJson(['paid' => true, 'redirect' => route('plan.index')]);
        $p = PlanPayment::sole();
        $this->assertSame(['approved', 'pay_A1', 'upi', '1999.00', 'AI/26-27/00001', '2027-01-05', '2028-01-04', null],
            [$p->status, $p->gateway_payment_id, $p->gateway_method, $p->amount, $p->invoice_number, $p->starts_on->toDateString(), $p->ends_on->toDateString(), $p->reviewed_by]);
        $this->assertSame('paid', app(PlanService::class)->status($this->user->fresh())['state']);
        Mail::assertSentCount(1);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo($this->user->email) && count($m->attachments()) === 1 && str_contains(implode(' ', $m->lines), 'UPI, payment ID pay_A1'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.payment_online']);

        $this->get(route('plan.index'))->assertOk()->assertSee('Payment received. Your subscription runs until 04 Jan 2028.')->assertSee('UPI, payment ID pay_A1, paid')->assertDontSee('UPI reference');
        $this->get(route('plan.receipt', $p))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Paid online. UPI, payment ID pay_A1', view('plan.tax-invoice', ['payment' => $p])->render());
    }

    public function test_the_same_payment_reported_by_everyone_counts_once(): void
    {
        $order = $this->open();
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->hook($this->entity($order))->assertOk();
        $this->hook($this->entity($order), 'order.paid')->assertOk();
        $this->confirm($order)->assertOk()->assertJson(['paid' => true]);
        $this->confirm($order)->assertOk()->assertJson(['paid' => true]);
        $this->artisan('plan:orders')->assertSuccessful();

        $this->assertSame(1, PlanPayment::count());
        $this->assertSame('2027-02-04', $this->user->fresh()->plan_ends_on->toDateString());
        Mail::assertSentCount(1);
    }

    public function test_nobody_gets_months_without_paying(): void
    {
        $order = $this->open(12);
        $this->confirm($order, 'pay_A1', str_repeat('0', 64))->assertStatus(422);
        // Signed for another order.
        $this->confirm($order, 'pay_A1', hash_hmac('sha256', 'order_77|pay_A1', self::SECRET))->assertStatus(422);
        $this->assertNull($order->fresh()->signed_at);
        // Only asking, with nothing paid or a payment that failed.
        $this->postJson(route('plan.checkout.confirm'), ['order' => $order->gateway_order_id])->assertOk()->assertExactJson(['paid' => false]);
        $this->paid[$order->gateway_order_id] = [$this->entity($order, 'pay_F', 'failed')];
        $this->postJson(route('plan.checkout.confirm'), ['order' => $order->gateway_order_id])->assertExactJson(['paid' => false]);
        // A message that is not from Razorpay, or without our secret set.
        $this->hook($this->entity($order), 'payment.captured', 'x')->assertStatus(400);
        config(['billing.razorpay_webhook_secret' => '']);
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => $this->entity($order)]]]);
        $this->hook($this->entity($order), 'payment.captured', hash_hmac('sha256', $body, ''))->assertStatus(400);
        // Too little, another currency, or not taken yet.
        config(['billing.razorpay_webhook_secret' => self::HOOK]);
        foreach ([['amount' => 100], ['currency' => 'USD'], ['amount_refunded' => 100]] as $wrong) {
            $this->hook($this->entity($order, with: $wrong))->assertOk();
            $this->assertSame('mismatch', $order->fresh()->status);
            $order->update(['status' => 'open']);
        }
        $this->assertSame(0, PlanPayment::count());
        // Lengths that are not offered.
        $this->postJson(route('plan.checkout'), ['months' => 2])->assertStatus(422);

        // Someone else's order.
        [$other] = $this->account();
        $this->actingAs($other)->postJson(route('plan.checkout.confirm'), ['order' => $order->gateway_order_id])->assertNotFound();
    }

    public function test_a_message_about_another_website_is_answered_and_left_alone(): void
    {
        $this->hook(['id' => 'pay_Z', 'order_id' => 'order_other', 'amount' => 50000, 'currency' => 'INR', 'status' => 'captured'])->assertOk();
        $this->hook(['id' => 'pay_Z', 'order_id' => null])->assertOk();
        $this->hook(['id' => 'rfnd'], 'refund.processed')->assertOk();
        $this->assertSame(0, PlanPayment::count());
    }

    public function test_a_closed_page_is_picked_up_later(): void
    {
        $order = $this->open();
        $this->paid[$order->gateway_order_id] = [$this->entity($order, 'pay_B', 'authorized')];
        $this->artisan('plan:orders')->expectsOutput('1 started.')->assertSuccessful();
        $this->assertSame('pay_B', PlanPayment::sole()->gateway_payment_id);

        // Three days on it is no longer asked about.
        $late = $this->open();
        $this->paid[$late->gateway_order_id] = [$this->entity($late, 'pay_C')];
        $this->travel(4)->days();
        $this->artisan('plan:orders')->expectsOutput('0 started.');
    }

    public function test_paying_again_after_a_lost_answer_finds_the_first_payment(): void
    {
        $order = $this->open();
        $this->assertSame($order->id, $this->open()->id, 'the same order is used again');
        $this->assertNotSame($order->id, $this->open(12)->id);
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->postJson(route('plan.checkout'), ['months' => 1])->assertOk()->assertJson(['paid' => true, 'redirect' => route('plan.index')]);
        $this->assertSame(1, PlanPayment::count());
    }

    public function test_while_razorpay_is_down(): void
    {
        $order = $this->open();
        $this->down = true;
        // Paid and signed, but the details cannot be fetched: billing is open meanwhile.
        $this->confirm($order)->assertOk()->assertJson(['paid' => false, 'redirect' => route('plan.index')]);
        $this->assertSame('checking', app(PlanService::class)->status($this->user)['state']);
        $this->get(route('plan.index'))->assertOk()->assertSee('is being confirmed')->assertSee('Please do not pay again');
        $this->assertSame(0, PlanPayment::count());

        $this->down = false;
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->postJson(route('plan.checkout.confirm'), ['order' => $order->gateway_order_id])->assertJson(['paid' => true]);
        $this->assertSame('paid', app(PlanService::class)->status($this->user->fresh())['state']);

        $this->down = true;
        [$this->user] = $this->account();
        $this->actingAs($this->user)->postJson(route('plan.checkout'), ['months' => 1])->assertStatus(503)->assertSee('No money was taken');
    }

    public function test_a_signed_payment_that_did_not_go_through_does_not_stay_open(): void
    {
        $order = $this->open();
        $this->confirm($order)->assertJson(['paid' => false]);
        $this->travel(3)->hours();
        $this->artisan('plan:orders');
        $this->assertSame('included', app(PlanService::class)->status($this->user)['state']);
    }

    public function test_it_goes_back_to_the_waiting_draft(): void
    {
        $customer = Customer::factory()->recycle($this->user)->create(['company_id' => $this->company->id, 'state_id' => $this->company->state_id, 'gstin' => null]);
        $this->actingAs($this->user)->post(route('invoices.store'), ['customer_id' => $customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Chair', 'hsn_sac' => '9401', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18, 'unit' => 'Nos']]])->assertSessionHasNoErrors();
        $draft = Invoice::sole();
        $order = $this->open(1, ['invoice' => $draft->id]);
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->confirm($order, with: ['invoice' => $draft->id])->assertJson(['redirect' => route('invoices.show', $draft)]);
    }

    public function test_money_for_a_closed_account_is_reported_to_us(): void
    {
        $order = $this->open();
        $this->user->forceFill(['erased_at' => now()])->save();
        $this->hook($this->entity($order))->assertOk();
        $this->hook($this->entity($order))->assertOk();
        $this->assertSame([0, 'no_account'], [PlanPayment::count(), $order->fresh()->status]);
        Mail::assertSentCount(1);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo('boss@example.test') && str_contains($m->heading, 'Online payment to look at'));
    }

    public function test_an_admin_refund_sends_the_money_back(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.test']);
        $admin->forceFill(['is_super_admin' => true])->save();
        $order = $this->open(12);
        $this->hook($this->entity($order));
        $p = PlanPayment::sole();
        $ask = fn () => $this->actingAs($admin)->post(route('admin.plan-payments.refund', $p), ['refund_for' => 'policy', 'refund_reason' => 'Asked within 7 days']);

        $this->actingAs($admin)->get(route('admin.plan-payments.index', ['status' => 'approved']))->assertOk()->assertSee('goes back to the customer through Razorpay')->assertDontSee('First send');
        $this->down = true;
        $ask()->assertSessionHas('error');
        $this->assertSame('approved', $p->fresh()->status);

        $this->down = false;
        $ask()->assertSessionHas('status');
        $this->assertSame(['refunded', 'rfnd_1', 'AC/26-27/00001'], [$p->fresh()->status, $p->fresh()->refund_reference, $p->fresh()->credit_note_number]);
        $this->assertNull($this->user->fresh()->plan_ends_on);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/pay_A1/refund') && $r['amount'] === 199900 && $r->header('X-Refund-Idempotency')[0] === sprintf('plan-refund-%06d', $p->id));
        $sent = count(Http::recorded());
        $ask()->assertSessionHas('error');
        $this->assertCount($sent, Http::recorded(), 'nothing is sent a second time');
    }

    public function test_a_refund_already_made_in_razorpay_is_only_recorded(): void
    {
        $admin = User::factory()->create(['email' => 'boss@example.test']);
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->hook($this->entity($this->open(12)));
        $this->alreadyRefunded = true;
        $this->actingAs($admin)->post(route('admin.plan-payments.refund', PlanPayment::sole()), ['refund_for' => 'mistake', 'refund_reason' => 'Paid twice'])->assertSessionHas('status');
        $this->assertSame(['refunded', 'rfnd_9'], [PlanPayment::sole()->status, PlanPayment::sole()->refund_reference]);
    }

    public function test_team_members(): void
    {
        $member = User::factory()->create(['email' => 'staff@example.test']);
        foreach (['admin' => 200, 'staff' => 403] as $role => $answer) {
            CompanyMember::query()->delete();
            CompanyMember::forceCreate(['company_id' => $this->company->id, 'user_id' => $member->id, 'email' => $member->email, 'role' => $role, 'accepted_at' => now(), 'invited_by' => $this->user->id] + ['token' => str_repeat('a', 40)]);
            $member->forceFill(['active_company_id' => $this->company->id])->save();
            $r = $this->actingAs($member->fresh())->postJson(route('plan.checkout'), ['months' => 1])->assertStatus($answer);
            $r->assertDontSee($this->user->email);
        }
        $this->assertSame($this->user->id, PlanOrder::sole()->user_id);
    }

    public function test_pages_and_safety_rules_follow_the_switch(): void
    {
        $page = $this->actingAs($this->user)->get(route('plan.index'))->assertOk()->assertSee('Pay now')->assertSee('UPI, card or net banking')->assertDontSee('Enter the UPI reference number')->assertDontSee(self::SECRET);
        $this->assertStringContainsString('https://checkout.razorpay.com', $page->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('razorpay', $this->get(route('dashboard'))->headers->get('Content-Security-Policy'));
        $this->get('/pricing')->assertSee('by UPI, card or net banking')->assertDontSee('12 digit');
        foreach (['/terms', '/privacy', '/security'] as $url) {
            $this->get($url)->assertOk()->assertSee('Razorpay');
        }
        // The old form is closed without a UPI ID.
        $this->post(route('plan.store'), ['months' => 1, 'upi_reference' => '123456789012'])->assertNotFound();

        // A test key never opens the live site's subscriptions.
        $this->app['env'] = 'production';
        $this->artisan('plan:orders', ['--test' => true])->assertFailed();
        $this->assertFalse(app(PlanService::class)->enabled());
        $this->app['env'] = 'testing';
        $this->artisan('plan:orders', ['--test' => true])->expectsOutput('Razorpay accepts this server.')->assertSuccessful();

        config(['billing.razorpay_secret' => '', 'billing.upi_id' => 'shop@okbank']);
        $this->get(route('plan.index'))->assertOk()->assertSee('Enter the UPI reference number')->assertDontSee('Pay now<', false);
        $this->postJson(route('plan.checkout'), ['months' => 1])->assertNotFound();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['email' => 'boss@example.test']);
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    public function test_the_invoice_is_for_the_business_shown_when_paying(): void
    {
        // The owner has another business open in their own login; the member pays while in this one.
        $other = Company::factory()->recycle($this->user)->create(['name' => 'Other Traders', 'state_id' => $this->company->state_id, 'gstin' => null]);
        $this->user->forceFill(['active_company_id' => $other->id])->save();
        $member = User::factory()->create();
        CompanyMember::forceCreate(['company_id' => $this->company->id, 'user_id' => $member->id, 'email' => $member->email, 'role' => 'admin', 'accepted_at' => now(), 'invited_by' => $this->user->id, 'token' => str_repeat('a', 40)]);
        $member->forceFill(['active_company_id' => $this->company->id])->save();
        $this->actingAs($member->fresh())->postJson(route('plan.checkout'), ['months' => 1])->assertOk();

        $this->hook($this->entity(PlanOrder::sole()))->assertOk();
        $this->assertSame($this->company->name, PlanPayment::sole()->billing['buyer']['name']);
        $this->assertNotNull(PlanPayment::sole()->invoice_number);

        // The owner changes the open business after opening the window.
        $this->actingAs($this->user->fresh());
        $order = $this->open();
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->hook($this->entity($order, 'pay_B2'))->assertOk();
        $this->assertSame('Other Traders', PlanPayment::latest('id')->first()->billing['buyer']['name']);
        $this->assertNull($order->fresh()->billing, 'the copy on the order is not kept');
    }

    public function test_a_payment_that_does_not_fit_is_shown_to_us_and_never_opens_billing(): void
    {
        $order = $this->open();
        $this->paid[$order->gateway_order_id] = [$this->entity($order, with: ['amount' => 100])];
        $this->confirm($order)->assertOk();
        $this->assertSame('included', app(PlanService::class)->status($this->user)['state']);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo('boss@example.test') && str_contains(implode(' ', $m->lines), 'pay_A1'));
        Mail::assertSentCount(1);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.plan-payments.index'))->assertOk()->assertSee('Online payments to look at (1)')->assertSee('pay_A1');
        $this->post(route('admin.plan-orders.update', $order), ['do' => 'done'])->assertSessionHas('status');
        $this->get(route('admin.plan-payments.index'))->assertDontSee('Online payments to look at');
        $this->actingAs($this->user)->post(route('admin.plan-orders.update', $order), ['do' => 'done'])->assertForbidden();

        // The fee on top, where the customer pays it, is no reason to refuse.
        $fee = $this->open();
        $this->hook($this->entity($fee, 'pay_Fee', with: ['amount' => $fee->paise() + 470]))->assertOk();
        $this->assertSame('199.00', PlanPayment::sole()->amount);
    }

    public function test_a_paid_order_nobody_could_confirm_reaches_us_and_does_not_stay_open_for_ever(): void
    {
        $order = $this->open();
        $this->down = true;
        $this->confirm($order)->assertJson(['paid' => false]);
        $this->assertSame('checking', app(PlanService::class)->status($this->user)['state']);
        $this->travel(61)->minutes();
        $this->artisan('plan:orders');
        $this->artisan('plan:orders');
        // A real command does this by itself when it ends; Laravel leaves it out in tests.
        app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
        Mail::assertSentCount(1);
        Mail::assertSent(PlanMail::class, fn ($m) => $m->hasTo('boss@example.test'));
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.plan-payments.index'))->assertSee('Customers may not be able to pay.')->assertSee('Check again');

        $this->travel(4)->days();
        $this->assertSame('included', app(PlanService::class)->status($this->user)['state']);
        $this->down = false;
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->artisan('plan:orders')->expectsOutput('1 started.');
        $this->assertSame('paid', app(PlanService::class)->status($this->user->fresh())['state']);
        $this->actingAs($admin)->get(route('admin.plan-payments.index'))->assertDontSee('Customers may not be able to pay.')->assertDontSee('Online payments to look at');
    }

    public function test_paying_on_an_order_opened_hours_ago(): void
    {
        $order = $this->open();
        $this->travel(5)->hours();
        $this->assertSame($order->id, $this->open()->id);
        // Razorpay does not list it yet: still being confirmed, and not forgotten.
        $this->confirm($order)->assertJson(['paid' => false, 'redirect' => route('plan.index')]);
        $this->assertSame('checking', app(PlanService::class)->status($this->user)['state']);
        $this->travel(5)->minutes();
        $this->paid[$order->gateway_order_id] = [$this->entity($order)];
        $this->artisan('plan:orders')->expectsOutput('1 started.');
    }

    public function test_an_old_message_about_money_already_returned_starts_nothing(): void
    {
        $order = $this->open();
        $this->paid[$order->gateway_order_id] = [$this->entity($order, status: 'refunded')];
        $this->hook($this->entity($order), known: false, minutesOld: 300)->assertOk();
        $this->assertSame(0, PlanPayment::count());
        // No answer from Razorpay: a fresh message is enough, an old one has to come again.
        $this->down = true;
        $this->hook($this->entity($order), minutesOld: 300)->assertStatus(500);
        $this->assertSame(0, PlanPayment::count());
        $this->hook($this->entity($order))->assertOk();
        $this->assertSame(1, PlanPayment::count());
    }

    public function test_money_going_back_outside_our_admin_page_is_told_to_us_once(): void
    {
        $order = $this->open(12);
        $this->hook($this->entity($order));
        foreach ([1, 2] as $_) {
            $this->hook($this->entity($order), 'refund.processed')->assertOk();
            $this->hook(['id' => 'pay_A1'], 'payment.dispute.created')->assertOk();
        }
        Mail::assertSent(PlanMail::class, 3); // the customer's own, and one of each kind to us
        $this->assertSame('approved', PlanPayment::sole()->status);
    }

    public function test_a_refund_that_fails_later_is_told_to_us_once(): void
    {
        $this->hook($this->entity($this->open(12)));
        $p = PlanPayment::sole();
        $this->actingAs($this->admin())->post(route('admin.plan-payments.refund', $p), ['refund_for' => 'policy', 'refund_reason' => 'Asked within 7 days'])->assertSessionHas('status');
        $ours = fn () => Mail::sent(PlanMail::class, fn ($m) => $m->hasTo('boss@example.test') && str_contains($m->envelope()->subject, 'did not go through'))->count();
        foreach ([1, 2] as $_) {
            $this->hook(['id' => $p->gateway_payment_id], 'refund.failed')->assertOk();
        }
        $this->assertSame(1, $ours());
        $this->hook(['id' => 'pay_of_another_site'], 'refund.failed')->assertOk();
        $this->assertSame(1, $ours());
        $this->assertSame('refunded', $p->fresh()->status);
    }

    public function test_a_slow_address_lookup_does_not_stop_the_payment(): void
    {
        $asked = 0;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function ($r) use (&$asked) {
            if (++$asked < 3) {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Resolving timed out after 4000 milliseconds');
            }

            return $this->razorpay($r);
        });
        $this->actingAs($this->user)->postJson(route('plan.checkout'), ['months' => 1])->assertOk()->assertJsonStructure(['order', 'checkout']);
        $this->assertSame(3, $asked);

        // Sent, and no answer came: not sent a second time by itself.
        PlanOrder::query()->delete();
        $asked = 0;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () use (&$asked) {
            $asked++;
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out after 15000 milliseconds with 0 bytes received');
        });
        $this->actingAs($this->user)->postJson(route('plan.checkout'), ['months' => 1])->assertStatus(503);
        $this->assertSame(1, $asked);
    }

    public function test_a_refund_without_an_answer_is_not_called_refused(): void
    {
        $this->hook($this->entity($this->open(12)));
        $p = PlanPayment::sole();
        $ask = fn () => $this->actingAs(User::where('email', 'boss@example.test')->first() ?? $this->admin())->post(route('admin.plan-payments.refund', $p), ['refund_for' => 'policy', 'refund_reason' => 'Asked within 7 days']);
        $this->lost = true;
        $ask();
        $this->assertStringContainsString('we do not know yet', session('error'));
        $this->assertStringNotContainsString('Nothing was refunded', session('error'));
        $this->assertSame('approved', $p->fresh()->status);

        // A part went back from the dashboard meanwhile: only the rest is sent.
        $this->lost = false;
        $this->back = 10000;
        $ask()->assertSessionHas('status');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/refund') && $r['amount'] === 189900);
        $this->assertSame('refunded', $p->fresh()->status);
    }

    public function test_a_refund_above_the_razorpay_balance_says_so(): void
    {
        $this->hook($this->entity($this->open(12)));
        $p = PlanPayment::sole();
        $admin = $this->admin();
        $ask = fn () => $this->actingAs($admin)->post(route('admin.plan-payments.refund', $p), ['refund_for' => 'policy', 'refund_reason' => 'Asked within 7 days']);

        $this->balance = 58292;
        $ask();
        $this->assertStringContainsString('It has ₹582.92 and this refund needs ₹1,999.', session('error'));
        $this->assertStringNotContainsString('invalid request', session('error'));
        $this->assertSame('approved', $p->fresh()->status);

        // Refused for another reason: Razorpay's own words.
        $this->balance = 210000;
        $this->back = 100;
        $this->refusing = true;
        $ask();
        $this->assertStringContainsString('Razorpay answered 400', session('error'));

        // Topped up: the same button now works.
        $this->refusing = false;
        $this->back = 0;
        $ask()->assertSessionHas('status');
        $this->assertSame('refunded', $p->fresh()->status);
    }

    public function test_the_page_is_calm_when_signed_out_after_paying(): void
    {
        $this->actingAs($this->user)->get(route('plan.index'))->assertOk()
            ->assertSee('You were signed out, so sign in again to see it.')->assertSee('See my subscription')
            ->assertDontSee('We have not been able to confirm it');
    }

    public function test_a_later_period_added_during_a_refund_does_not_lose_the_record(): void
    {
        $this->hook($this->entity($this->open(12)));
        $p = PlanPayment::sole();
        $this->hook($this->entity($this->open(), 'pay_B2'));
        $this->assertSame('2028-02-04', $this->user->fresh()->plan_ends_on->toDateString());
        $this->assertFalse(app(PlanService::class)->refund($p, $this->admin(), 'Asked', null));
        $this->assertTrue(app(PlanService::class)->refund($p, User::where('email', 'boss@example.test')->sole(), 'Asked', 'rfnd_1', true));
        $this->assertSame('refunded', $p->fresh()->status);
        $this->assertNotNull($p->fresh()->credit_note_number);
        $this->assertSame('2028-02-04', $this->user->fresh()->plan_ends_on->toDateString(), 'the period on the later GST invoice stays');
    }

    public function test_switched_off_or_not_needed(): void
    {
        $order = $this->open();
        // An empty secret signs nothing.
        config(['billing.razorpay_secret' => '']);
        $this->confirm($order, 'pay_A1', hash_hmac('sha256', $order->gateway_order_id . '|pay_A1', ''))->assertNotFound();
        $this->assertFalse(\App\Services\Razorpay::signedPayment('a', 'b', hash_hmac('sha256', 'a|b', '')));
        $this->assertNull($order->fresh()->signed_at);

        config(['billing.razorpay_secret' => self::SECRET]);
        $this->user->forceFill(['lifetime_free_at' => now()])->save();
        $this->actingAs($this->user->fresh())->postJson(route('plan.checkout'), ['months' => 1])->assertStatus(422);
        $this->actingAs($this->admin())->get(route('admin.subscriptions.index'))->assertOk()->assertDontSee('The plan is switched off');
    }
}
