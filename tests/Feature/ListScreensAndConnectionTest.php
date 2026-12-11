<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The list screens share one look and keep the rarely used and the
 * irreversible actions in a row menu; the dashboard compares this month with
 * the same days of last month; and the app says so when the internet drops
 * instead of losing what was typed.
 */
class ListScreensAndConnectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 0, 0, 'Asia/Kolkata'));
        $this->user = User::factory()->create();
        $this->company = Company::factory()->recycle($this->user)->create();
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function issued(array $attrs = []): Invoice
    {
        return Invoice::factory()->recycle($this->user)->finalized()->create(array_merge([
            'company_id' => $this->company->id,
            'invoice_date' => '2026-12-05',
            'grand_total' => 1180,
            'balance' => 1180,
            'paid_amount' => 0,
            'credited_amount' => 0,
        ], $attrs));
    }

    public function test_an_invoice_row_opens_on_click_and_keeps_cancel_in_its_menu(): void
    {
        $invoice = $this->issued();

        $html = $this->actingAs($this->user)->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertStringContainsString('class="list-table', $html);
        $this->assertStringContainsString('data-href="' . route('invoices.show', $invoice) . '"', $html);
        // The money action stays on the row; cancelling sits in the menu and
        // still goes through the dialog that asks for a reason.
        $this->assertStringContainsString('Record payment', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('Cancel invoice', $html);
        $this->assertStringContainsString('data-cancel-trigger', $html);
        $this->assertStringContainsString('id="cancel-invoice-modal"', $html);
    }

    public function test_a_draft_can_be_deleted_from_its_row_menu_and_asks_first(): void
    {
        Invoice::factory()->recycle($this->user)->create(['company_id' => $this->company->id, 'status' => 'draft']);

        $this->actingAs($this->user)->get(route('invoices.index'))->assertOk()
            ->assertSee('Edit draft')
            ->assertSee('Delete draft')
            ->assertSee('The draft and its line items will be deleted. This cannot be undone.');
    }

    public function test_the_invoice_list_offers_ready_made_periods(): void
    {
        $this->issued();

        $html = $this->actingAs($this->user)
            ->get(route('invoices.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Period"', $html);
        $this->assertMatchesRegularExpression('/<option value="2026-12-01\|2026-12-31" selected>This month<\/option>/', $html);
        $this->assertStringContainsString('<option value="2026-11-01|2026-11-30" >Last month</option>', $html);
        $this->assertStringContainsString('<option value="2026-04-01|2027-03-31" >This financial year</option>', $html);
        $this->assertStringContainsString('<option value="2025-04-01|2026-03-31" >Last financial year</option>', $html);
    }

    public function test_dates_outside_the_ready_made_periods_show_as_custom(): void
    {
        $this->issued();

        $html = $this->actingAs($this->user)
            ->get(route('invoices.index', ['from' => '2026-12-03', 'to' => '2026-12-07']))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="custom" selected>Custom dates<\/option>/', $html);
    }

    public function test_the_dashboard_compares_sales_with_the_same_days_of_last_month(): void
    {
        // 1 to 9 Nov: 1,000. 1 to 9 Dec: 1,500. A bill later in November is
        // outside the days compared.
        $this->issued(['invoice_date' => '2026-11-04', 'grand_total' => 1000, 'balance' => 1000]);
        $this->issued(['invoice_date' => '2026-11-25', 'grand_total' => 9000, 'balance' => 9000]);
        $this->issued(['invoice_date' => '2026-12-05', 'grand_total' => 1500, 'balance' => 1500]);

        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertSee('50% up on 1–9 Nov');
    }

    public function test_the_dashboard_shows_no_comparison_without_sales_last_month(): void
    {
        $this->issued(['invoice_date' => '2026-12-05']);

        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertDontSee('up on 1–9 Nov')
            ->assertDontSee('down on 1–9 Nov');
    }

    public function test_the_on_screen_invoice_has_a_stacked_item_list_for_narrow_screens_and_keeps_the_table_for_print(): void
    {
        $invoice = $this->issued();

        $html = $this->actingAs($this->user)->get(route('invoices.show', $invoice))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Items"', $html);
        $this->assertStringContainsString('print:!hidden', $html);
        $this->assertStringContainsString('print:!block', $html);
    }

    public function test_wide_registers_become_stacked_blocks_on_a_phone(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('table.stack-sm td[data-label]::before', $css);
        // Screen only: a printed register keeps its table.
        $this->assertStringContainsString('@media screen and (max-width: 639px)', $css);

        foreach (['finance/expenses', 'finance/aging', 'advances/index', 'customers/ledger', 'purchases/show'] as $view) {
            $source = file_get_contents(resource_path("views/{$view}.blade.php"));
            $this->assertStringContainsString('stack-sm', $source, $view);
            $this->assertStringContainsString('data-label="', $source, $view);
        }
    }

    public function test_the_offline_page_stands_on_its_own(): void
    {
        $page = file_get_contents(public_path('offline.html'));

        $this->assertStringContainsString('No internet connection', $page);
        // Nothing to fetch: it is shown exactly when fetching fails.
        $this->assertDoesNotMatchRegularExpression('/<link\b|<img\b|<script\b[^>]*\bsrc=|https?:\/\//i', $page);
    }

    public function test_the_service_worker_only_falls_back_for_page_loads_and_never_caches_pages(): void
    {
        $worker = file_get_contents(public_path('service-worker.js'));

        $this->assertStringContainsString("const OFFLINE_PAGE = '/offline.html';", $worker);
        $this->assertStringContainsString("if (req.mode === 'navigate')", $worker);
        // Forms being sent are still left to the network untouched.
        $this->assertStringContainsString("if (req.method !== 'GET') return;", $worker);
        $this->assertLessThan(
            strpos($worker, "if (req.mode === 'navigate')"),
            strpos($worker, "if (req.method !== 'GET') return;"),
        );
    }

    public function test_a_form_is_held_back_when_there_is_no_connection(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString('navigator.onLine === false', $js);
        $this->assertStringContainsString('Nothing was sent and what you typed is still here.', $js);
        // A computer running the app locally is reachable without internet.
        $this->assertStringContainsString("['localhost', '127.0.0.1', '[::1]']", $js);
    }

    public function test_the_menu_groups_can_be_folded(): void
    {
        $html = $this->actingAs($this->user)->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-controls="nav-group-sales"', $html);
        $this->assertStringContainsString('id="nav-group-reports"', $html);
        // The group of the page on screen is opened for this visit.
        $this->assertStringContainsString('x-init="openGroup(', $html);
    }
}
