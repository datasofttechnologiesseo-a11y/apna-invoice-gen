<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CompositionReturns;
use App\Services\DashboardSummary;
use App\Services\PlanService;
use App\Services\ProfitAndLoss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** What the last review before going live found, each kept from coming back. */
class GoLiveReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    private Customer $customer;

    private State $state;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-20 11:00');
        $this->state = State::firstOrCreate(['gst_code' => '27'], ['name' => 'Maharashtra', 'code' => 'MH']);
        $this->user = User::factory()->create();
        [$this->company, $this->customer] = $this->business('Sharma Electricals', 'Gupta Stores');
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->user = $this->user->fresh();
    }

    private function business(string $name, string $customer): array
    {
        $company = Company::factory()->recycle($this->user)->create(['name' => $name, 'state_id' => $this->state->id, 'gstin' => null]);

        return [$company, Customer::factory()->recycle($this->user)->create(['name' => $customer, 'company_id' => $company->id, 'state_id' => $this->state->id, 'gstin' => null])];
    }

    private function draft(array $item = [], array $more = []): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), $this->form($item, $more))->assertSessionHasNoErrors();

        return Invoice::latest('id')->first();
    }

    private function form(array $item = [], array $more = []): array
    {
        return $more + ['customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(),
            'items' => [$item + ['description' => 'Fan', 'hsn_sac' => '8414', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18, 'unit' => 'Nos']]];
    }

    private function issued(array $item = [], array $more = []): Invoice
    {
        $invoice = $this->draft($item, $more);
        $this->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();

        return $invoice->fresh();
    }

    public function test_the_plan_page_does_not_show_a_member_a_draft_of_another_business(): void
    {
        $first = $this->company;
        [$other, $secret] = $this->business('Second Shop', 'Secret Customer');
        $this->user->forceFill(['active_company_id' => $other->id])->save();
        $this->user = $this->user->fresh();
        $this->customer = $secret;
        $draft = $this->draft();
        $member = User::factory()->create(['active_company_id' => $first->id]);
        CompanyMember::create(['company_id' => $first->id, 'user_id' => $member->id, 'email' => $member->email, 'role' => 'accountant', 'token' => 'x', 'accepted_at' => now()]);

        $this->actingAs($member->fresh())->get(route('plan.index', ['invoice' => $draft->id]))->assertOk()->assertDontSee('Secret Customer');
        $this->actingAs($this->user)->get(route('plan.index', ['invoice' => $draft->id]))->assertOk()->assertSee('Secret Customer');
    }

    public function test_a_plan_month_is_never_short_and_a_malformed_reference_is_a_form_error(): void
    {
        config(['billing.upi_id' => 'shop@okbank']);
        $plans = app(PlanService::class);
        foreach (['2027-01-31' => '2027-02-28', '2027-05-31' => '2027-06-30', '2027-07-10' => '2027-08-09'] as $from => $to) {
            $this->travelTo($from . ' 10:00');
            $user = User::factory()->create()->fresh();
            $payment = $plans->report($user, 1, str_pad((string) $user->id, 12, '7'));
            $plans->approve($payment, $this->user);
            $this->assertSame([$from, $to], [$payment->starts_on->toDateString(), $payment->ends_on->toDateString()]);
        }
        $this->actingAs($this->user)->post(route('plan.store'), ['months' => 1, 'upi_reference' => ['x']])->assertSessionHasErrors('upi_reference');
    }

    public function test_forty_percent_and_nil_rates_print_in_full(): void
    {
        $invoice = $this->issued(['description' => 'Pan masala', 'rate' => 100000, 'gst_rate' => 40]);
        $this->get(route('invoices.show', $invoice))->assertSee('40%')->assertDontSee('SGST 4%', false);
        $html = view('invoices.pdf', ['invoice' => $invoice->load(['items', 'customer', 'company']), 'amountInWords' => 'x'])->render();
        $this->assertMatchesRegularExpression('/<td class="tr mono">\s*40\s*</', $html);
        $this->assertDoesNotMatchRegularExpression('/<td class="tr mono">\s*4\s*</', $html);

        $source = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source .= file_get_contents($file->getPathname());
        }
        $this->assertStringNotContainsString('rtrim(rtrim(inr(', $source, 'inr() already drops ".00", so this eats the zero of 40.');
    }

    public function test_joining_the_composition_scheme_leaves_earlier_months_as_they_were(): void
    {
        $this->travelTo('2026-02-10 10:00');
        $this->issued(['rate' => 200000]);
        Expense::forceCreate(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'entry_date' => '2026-02-12', 'category' => 'misc', 'description' => 'Repairs',
            'amount' => 100000, 'gst_amount' => 18000, 'itc_eligible' => true, 'payment_method' => 'cash']);
        $this->travelTo('2026-05-10 10:00');
        [$from, $to] = [Carbon::parse('2026-02-01')->startOfDay(), Carbon::parse('2026-02-28')->endOfDay()];
        $pl = app(ProfitAndLoss::class);
        $before = $pl->summary($this->company->fresh(), $from, $to);
        $this->assertEquals(100000, $before['netProfit']);

        $this->company->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $this->user = $this->user->fresh();
        $this->issued(['rate' => 50000]);
        $company = $this->company->fresh();
        $after = $pl->summary($company, $from, $to);
        $this->assertSame([$before['netProfit'], $before['gstPayable']], [$after['netProfit'], $after['gstPayable']]);
        $this->assertEqualsWithDelta($after['expense']['taxable'], $pl->byCategory($company, $from, $to, $after['expense'])->sum('total'), 0.01);

        $may = [Carbon::parse('2026-05-01')->startOfDay(), Carbon::parse('2026-05-31')->endOfDay()];
        $this->assertEquals(500, app(CompositionReturns::class)->turnoverTax($company, ...$may));
        $this->assertEquals(500, $pl->summary($company, ...$may)['expense']['composition_tax']);
        $trend = collect($pl->monthlyTrend($company, Carbon::parse('2026-05-10')))->keyBy('ym');
        $this->assertEquals([100000, 500], [$trend['2026-02']['expenses'], $trend['2026-05']['expenses']]);
    }

    public function test_every_screen_shows_the_same_outstanding_with_an_old_due(): void
    {
        $this->issued();
        $this->customer->forceFill(['opening_balance' => 5000, 'opening_balance_on' => '2026-04-01'])->save();
        $onlyOld = Customer::factory()->recycle($this->user)->create(['name' => 'Old Dues Traders', 'company_id' => $this->company->id]);
        $onlyOld->forceFill(['opening_balance' => 9000, 'opening_balance_on' => '2026-12-01'])->save();

        $summary = DashboardSummary::for($this->company->fresh());
        $this->actingAs($this->user);
        $this->assertEquals(15180, $summary->stats()['outstanding']);
        $this->assertEquals(15180, array_sum(array_column($summary->aging(), 'amount')));
        $this->assertSame([['Old Dues Traders', 9000.0], ['Gupta Stores', 6180.0]], $summary->whoOwes()->map(fn ($c) => [$c->name, (float) $c->owed])->all());
        $this->assertEquals(15180, app(ProfitAndLoss::class)->summary($this->company->fresh(), now()->startOfMonth(), now()->endOfMonth())['revenue']['outstanding']);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.kpis.outstanding', fn ($v) => (float) $v === 15180.0);
    }

    public function test_impossible_figures_are_a_form_error_on_purchases_and_cash_memos(): void
    {
        $vendor = Vendor::create(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => 'Vendor', 'country' => 'India', 'state_id' => $this->state->id]);
        $item = fn ($q, $r) => [['description' => 'Wire', 'quantity' => $q, 'rate' => $r, 'gst_rate' => 18]];
        // A barcode scanned into the quantity box, and two allowed figures whose product is not.
        foreach ([[8901234567890, 100], [999999999, 999999]] as [$q, $r]) {
            $bill = ['vendor_id' => $vendor->id, 'bill_number' => 'B1', 'bill_date' => '2027-01-05', 'items' => $item($q, $r)];
            $memo = ['memo_date' => '2027-01-05', 'seller_name' => 'Shop', 'payment_mode' => 'cash', 'items' => $item($q, $r)];
            $this->actingAs($this->user)->post(route('purchases.store'), $bill)->assertSessionHasErrors();
            $this->post(route('finance.cash-memos.store'), $memo)->assertSessionHasErrors();
            Sanctum::actingAs($this->user);
            $this->postJson('/api/purchases', $bill)->assertStatus(422);
            $this->postJson('/api/cash-memos', $memo)->assertStatus(422);
        }
        $this->assertSame([0, 0], [DB::table('purchase_bills')->count(), DB::table('cash_memos')->count()]);
    }

    // ---- Working without internet ---------------------------------------

    private function offline(string $id, string $route, array $data = [], $param = [], array $headers = [])
    {
        $key = $this->actingAs($this->user)->getJson(route('offline.session'))->json('key');

        return $this->withHeaders($headers + ['X-Offline-Id' => $id, 'X-Offline-Key' => $key])->post(route($route, $param), $data);
    }

    public function test_a_message_from_another_page_is_not_taken_for_the_answer(): void
    {
        $draft = $this->draft();
        config(['billing.upi_id' => 'shop@okbank', 'billing.included_invoices' => 0]);
        $this->user->forceFill(['created_at' => '2027-01-02'])->save();
        $this->withSession(['status' => 'Customer saved.', '_flash' => ['old' => ['status'], 'new' => []]]);
        $answer = $this->offline('entry-id-0001', 'invoices.finalize', [], $draft);
        $answer->assertStatus(422);
        $this->assertStringNotContainsString('Customer saved', $answer->getContent());
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_a_save_that_arrived_without_a_reply_is_not_made_again_when_sent_later(): void
    {
        $form = $this->form([], ['form_key' => 'the-form-itself']);
        $this->actingAs($this->user)->post(route('invoices.store'), $form + ['post_save_action' => 'issue']);
        $invoice = Invoice::sole();
        $this->post(route('invoices.finalize', $invoice));
        $number = $invoice->fresh()->invoice_number;

        $this->offline('entry-id-0002', 'invoices.store', $form)->assertOk()->assertJsonPath('url', route('invoices.show', $invoice));
        $this->offline('entry-id-0002:i', 'invoices.finalize', [], $invoice)->assertOk();
        $this->assertSame(1, Invoice::count());
        $this->assertSame($number, $invoice->fresh()->invoice_number);
    }

    public function test_a_payment_entered_again_offline_is_compared_with_the_time_it_was_entered(): void
    {
        $invoice = $this->issued();
        $pay = ['amount' => 300, 'method' => 'cash', 'received_at' => now()->toDateString()];
        $this->post(route('invoices.payments', $invoice), $pay)->assertSessionHasNoErrors();
        $entered = now()->addMinutes(2)->utc()->format('Y-m-d\TH:i:s.v\Z');
        $this->travel(3)->hours();
        $this->offline('entry-id-0003', 'invoices.payments', $pay, $invoice, ['X-Offline-At' => $entered])->assertStatus(422);
        $this->assertSame(1, $invoice->payments()->count());
        // Really a second payment, made hours later.
        $this->offline('entry-id-0004', 'invoices.payments', $pay, $invoice, ['X-Offline-At' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')])->assertOk();
        $this->assertSame(2, $invoice->payments()->count());
    }

    public function test_only_a_page_sent_back_for_correction_carries_the_entry_id(): void
    {
        $this->actingAs($this->user)->from(route('customers.create'))->post(route('customers.store'), ['name' => '', '_offline_id' => 'entry-id-0005']);
        $this->get(route('customers.create'))->assertSee('entry-id-0005');
        $this->get(route('customers.create'))->assertDontSee('entry-id-0005');
    }

    public function test_a_session_begun_by_remember_me_is_kept_so_its_token_works(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session');
        $this->app->forgetInstance('session.store');
        $this->user->forceFill(['remember_token' => 'remember-this-one'])->save();
        $guard = \Illuminate\Support\Facades\Auth::guard('web');
        $cookie = $this->user->id . '|remember-this-one|' . $guard->hashPasswordForCookie($this->user->password ?? '');
        $this->withCredentials()->withCookie($guard->getRecallerName(), $cookie)->getJson(route('offline.session'))->assertOk();
        $this->assertSame(1, DB::table('sessions')->count());
    }
}
