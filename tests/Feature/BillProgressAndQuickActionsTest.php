<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillProgressAndQuickActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 12:00:00');
        $this->user = User::factory()->create();
        $this->company = Company::factory()->recycle($this->user)->create(['onboarded_at' => now()]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->customer = Customer::factory()->recycle($this->user)->recycle($this->company)->create(['name' => 'Deshmukh Builders']);
        $this->actingAs($this->user);
    }

    private function bill(array $fields): Invoice
    {
        $inv = Invoice::factory()->recycle($this->user)->recycle($this->company)->recycle($this->customer)->create();
        $inv->forceFill($fields + ['invoice_date' => '2026-12-01', 'finalized_at' => '2026-12-01 10:30:00', 'credited_amount' => 0])->saveQuietly();

        return $inv;
    }

    private function text(string $url): string
    {
        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $this->get($url)->assertOk()->getContent()))));
    }

    public function test_the_money_bar_splits_what_is_billed(): void
    {
        $this->bill(['status' => 'paid', 'grand_total' => 5000, 'paid_amount' => 5000, 'balance' => 0, 'due_date' => '2026-12-10']);
        $this->bill(['status' => 'final', 'grand_total' => 3000, 'paid_amount' => 0, 'balance' => 3000, 'due_date' => '2026-12-20']);
        $this->bill(['status' => 'final', 'grand_total' => 2000, 'paid_amount' => 0, 'balance' => 2000, 'due_date' => '2026-12-27']);
        $this->bill(['status' => 'draft', 'grand_total' => 9000, 'paid_amount' => 0, 'balance' => 9000, 'finalized_at' => null]);

        $all = $this->text(route('invoices.index'));
        $this->assertStringContainsString('Paid or credited ₹5,000', $all);
        $this->assertStringContainsString('Not due yet ₹2,000', $all);
        $this->assertStringContainsString('Overdue ₹3,000', $all);
        $this->assertStringNotContainsString('Not due yet', $this->text(route('invoices.index', ['status' => 'draft'])));
    }

    public function test_each_bill_shows_how_far_it_has_come(): void
    {
        $late = $this->bill(['status' => 'partially_paid', 'grand_total' => 3000, 'paid_amount' => 1000, 'balance' => 2000, 'due_date' => '2026-12-20']);
        $page = $this->text(route('invoices.show', $late));
        $this->assertStringContainsString('10:30 AM', $page);
        $this->assertStringContainsString('Overdue 7 days', $page);
        $this->assertStringContainsString('₹1,000 so far', $page);

        $draft = $this->bill(['status' => 'draft', 'finalized_at' => null, 'grand_total' => 900, 'paid_amount' => 0, 'balance' => 900]);
        $this->assertStringContainsString('Next step', $this->text(route('invoices.show', $draft)));

        $cancelled = $this->bill(['status' => 'cancelled', 'cancelled_at' => now(), 'grand_total' => 900, 'paid_amount' => 0, 'balance' => 0]);
        $this->get(route('invoices.show', $cancelled))->assertOk()->assertDontSee('Progress of this');
    }

    public function test_the_dashboard_starts_the_daily_work_in_one_tap(): void
    {
        $this->bill(['status' => 'final', 'grand_total' => 3000, 'paid_amount' => 0, 'balance' => 3000]);
        $this->get(route('dashboard'))->assertOk()->assertSee('aria-label="Quick actions"', false)
            ->assertSee(e(route('invoices.create', ['speak' => 1])), false)->assertSee('Receive payment')->assertSee('Add expense');
        $this->get(route('reports.index'))->assertOk()->assertSee('Day book');
    }
}
