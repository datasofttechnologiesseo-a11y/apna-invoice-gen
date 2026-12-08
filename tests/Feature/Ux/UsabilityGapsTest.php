<?php

namespace Tests\Feature\Ux;

use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Usability gaps closed in Dec 2026: duplicates for quotations and expenses,
 * a date filter on quotations, the standard Export menu on expenses, cash
 * memos, e-invoices and bank lines, the annual return PDF, WhatsApp reminders
 * on aging, the report cards on phones and bulk actions on the invoice list.
 */
class UsabilityGapsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09 11:00:00'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'address_line1' => 'Shop 4, Laxmi Road', 'city' => 'Pune', 'postal_code' => '411030',
            'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->customer = Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $this->mh->id,
            'name' => 'Raj Traders', 'gstin' => '27AAACR5055K1Z7', 'address_line1' => 'Plot 12, MIDC', 'city' => 'Mumbai',
            'postal_code' => '400093', 'phone' => '98220 12345', 'email' => 'raj@traders.test',
        ]);
    }

    private function issueInvoice(string $date = '2026-12-05', float $rate = 1000): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->customer->id, 'invoice_date' => $date,
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();

        return $invoice->fresh();
    }

    private function quote(array $attrs = []): Quotation
    {
        $this->actingAs($this->user)->post(route('quotations.store'), $attrs + [
            'customer_id' => $this->customer->id, 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-16',
            'subject' => 'Wiring for new shop',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 2, 'unit' => 'NOS', 'rate' => 500, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();

        return Quotation::latest('id')->firstOrFail();
    }

    private function csvLines(string $csv): array
    {
        return array_map('str_getcsv', array_filter(explode("\n", str_replace("\r", '', ltrim($csv, "\xEF\xBB\xBF")))));
    }

    // ---- 1. Quotations ---------------------------------------------------

    public function test_duplicating_a_quotation_makes_a_new_draft_and_leaves_the_original(): void
    {
        $original = $this->quote();
        $this->actingAs($this->user)->post(route('quotations.send', $original));
        $original->refresh();

        $res = $this->actingAs($this->user)->post(route('quotations.duplicate', $original));
        $copy = Quotation::latest('id')->firstOrFail();

        $res->assertRedirect(route('quotations.edit', $copy));
        $this->assertNotSame($original->id, $copy->id);
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->quote_number);
        $this->assertSame('2026-12-09', $copy->quote_date->toDateString());
        $this->assertSame('2026-12-24', $copy->valid_until->toDateString(), 'same 15-day validity');
        $this->assertSame('Wiring for new shop', $copy->subject);
        $this->assertCount(1, $copy->items);
        $this->assertEquals(1180.0, (float) $copy->grand_total);
        $this->assertSame('sent', $original->fresh()->status, 'the original is untouched');
        $this->assertNotNull($original->fresh()->quote_number);

        $this->actingAs($this->user)->get(route('quotations.edit', $copy))->assertOk()->assertSee('Quotation copied to a new draft');
        $this->actingAs($this->user)->get(route('quotations.show', $original))->assertOk()->assertSee(route('quotations.duplicate', $original), false);
        $this->actingAs($this->user)->get(route('quotations.index'))->assertOk()->assertSee('Duplicate');
    }

    public function test_someone_else_cannot_duplicate_a_quotation(): void
    {
        $q = $this->quote();
        $this->actingAs(User::factory()->create())->post(route('quotations.duplicate', $q))->assertForbidden();
    }

    public function test_the_quotation_list_filters_by_date_with_presets(): void
    {
        $this->quote(['quote_date' => '2026-12-02', 'valid_until' => '2026-12-30', 'subject' => 'December job']);
        $this->quote(['quote_date' => '2026-05-10', 'valid_until' => '2026-06-30', 'subject' => 'May job']);
        $this->quote(['quote_date' => '2026-02-10', 'valid_until' => '2026-03-30', 'subject' => 'Last FY job']);

        $count = fn (array $q) => $this->actingAs($this->user)->get(route('quotations.index', $q))->assertOk()->viewData('quotations')->total();
        $this->assertSame(3, $count([]));
        $this->assertSame(1, $count(['from' => '2026-12-01', 'to' => '2026-12-31']));
        $this->assertSame(2, $count(['from' => '2026-04-01', 'to' => '2027-03-31']));
        $this->assertSame(3, $count(['from' => 'not-a-date']), 'junk widens, never fails');

        $this->actingAs($this->user)->get(route('quotations.index'))
            ->assertSee('This month')->assertSee('This FY')
            ->assertSee(e(route('quotations.index', ['from' => '2026-04-01', 'to' => '2027-03-31'])), false);
    }

    // ---- 2. Expenses and cash memos ------------------------------------------

    public function test_expenses_export_through_the_standard_toolbar_with_the_screen_period(): void
    {
        $this->actingAs($this->user)->post(route('finance.expenses.store'), [
            'entry_date' => '2026-12-03', 'category' => 'rent', 'description' => 'Shop rent December', 'vendor_name' => 'Joshi Estates',
            'amount' => 15000, 'gst_amount' => 2700, 'itc_eligible' => '1', 'payment_method' => 'bank',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('finance.expenses.store'), [
            'entry_date' => '2026-10-03', 'category' => 'rent', 'description' => 'Shop rent October',
            'amount' => 15000, 'gst_amount' => 0, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get(route('finance.expenses'))->assertOk()
            ->assertSee(route('reports.export', ['report' => 'expenses', 'format' => 'xlsx']), false);

        // Default period is this month, as on screen.
        $csv = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'expenses', 'format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Shop rent December', $body);
        $this->assertStringNotContainsString('Shop rent October', $body);
        $total = collect($this->csvLines($body))->last(fn ($r) => ($r[0] ?? null) === 'Total');
        $this->assertSame('17700.00', $total[6]);

        $fy = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'expenses', 'format' => 'csv', 'period' => 'this_fy']))->streamedContent();
        $this->assertStringContainsString('Shop rent October', $fy);

        $xlsx = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'expenses', 'format' => 'xlsx']));
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        $pdf = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'expenses', 'format' => 'pdf']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->user)->get(route('reports.export', ['report' => 'expenses', 'format' => 'print']))->assertOk()->assertSee('Shop rent December');
    }

    public function test_duplicating_an_expense_opens_a_filled_new_expense_form(): void
    {
        $this->actingAs($this->user)->post(route('finance.expenses.store'), [
            'entry_date' => '2026-11-03', 'category' => 'rent', 'description' => 'Shop rent November', 'vendor_name' => 'Joshi Estates',
            'amount' => 15000, 'gst_amount' => 2700, 'itc_eligible' => '1', 'payment_method' => 'bank',
        ])->assertSessionHasNoErrors();
        $expense = Expense::latest('id')->firstOrFail();
        $before = Expense::count();

        $this->actingAs($this->user)->get(route('finance.expenses'))->assertOk()->assertDontSee(route('finance.expenses.duplicate', $expense), false);
        $this->actingAs($this->user)->get(route('finance.expenses', ['period' => 'this_fy']))->assertSee(route('finance.expenses.duplicate', $expense), false);

        $this->actingAs($this->user)->get(route('finance.expenses.duplicate', $expense))->assertOk()
            ->assertSee('Copy of the expense dated 03 Nov 2026')
            ->assertSee('Shop rent November')->assertSee('Joshi Estates')
            ->assertSee('value="2026-12-09"', false)
            ->assertSee(route('finance.expenses.store'), false);
        $this->assertSame($before, Expense::count(), 'nothing is saved until the form is saved');

        $this->actingAs(User::factory()->create())->get(route('finance.expenses.duplicate', $expense))->assertForbidden();
    }

    public function test_cash_memos_export_through_the_standard_toolbar(): void
    {
        $this->actingAs($this->user)->post(route('finance.cash-memos.store'), [
            'memo_date' => '2026-12-04', 'seller_name' => 'Ganesh Hardware', 'payment_mode' => 'cash',
            'items' => [['description' => 'Screws', 'quantity' => 2, 'rate' => 150]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get(route('finance.cash-memos.index'))->assertOk()
            ->assertSee(route('reports.export', ['report' => 'cash-memos', 'format' => 'csv']), false);

        $res = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'cash-memos', 'format' => 'csv']));
        $res->assertOk();
        $rows = $this->csvLines($res->streamedContent());
        $this->assertTrue(collect($rows)->contains(fn ($r) => in_array('Ganesh Hardware', $r, true)));
        $total = collect($rows)->last(fn ($r) => ($r[0] ?? null) === 'Total');
        $this->assertSame('300.00', $total[9]);
        $this->actingAs($this->user)->get(route('reports.export', ['report' => 'cash-memos', 'format' => 'xlsx']))->assertOk();
        $this->actingAs($this->user)->get(route('reports.export', ['report' => 'cash-memos', 'format' => 'pdf']))->assertOk();
    }

    // ---- 3. Annual return ----------------------------------------------------

    public function test_the_annual_return_downloads_and_prints_as_a_pdf(): void
    {
        $this->issueInvoice('2026-06-10');

        $this->actingAs($this->user)->get(route('finance.returns.annual', ['fy' => 2026]))->assertOk()
            ->assertSee(route('finance.returns.annual.pdf', ['fy' => 2026]), false)
            ->assertSee(e(route('finance.returns.annual.pdf', ['fy' => 2026, 'inline' => 1])), false)
            ->assertSee('aria-label="Breadcrumb"', false);

        $pdf = $this->actingAs($this->user)->get(route('finance.returns.annual.pdf', ['fy' => 2026]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('gstr9-fy-2026-27.pdf', $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $inline = $this->actingAs($this->user)->get(route('finance.returns.annual.pdf', ['fy' => 2026, 'inline' => 1]));
        $inline->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));
    }

    public function test_the_annual_return_pdf_works_for_a_composition_dealer(): void
    {
        $this->company->forceFill(['composition_dealer' => true])->save();
        $res = $this->actingAs($this->user)->get(route('finance.returns.annual.pdf', ['fy' => 2025]));
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('gstr4-fy-2025-26.pdf', $res->headers->get('Content-Disposition'));
    }

    // ---- 4. E-invoices -------------------------------------------------------

    public function test_the_e_invoice_list_exports_with_irn_and_acknowledgement(): void
    {
        $this->company->forceFill(['einvoice_enabled' => true])->save();
        $inv = $this->issueInvoice('2026-11-10');
        $irn = str_repeat('ab12', 16);
        $inv->forceFill(['irn' => $irn, 'irn_ack_number' => '112610036563310', 'irn_ack_date' => '2026-11-10 14:05:00'])->save();

        $this->actingAs($this->user)->get(route('finance.einvoices', ['month' => '2026-11']))->assertOk()
            ->assertSee(route('reports.export', ['report' => 'e-invoices', 'format' => 'xlsx', 'month' => '2026-11']), false)
            ->assertSee('aria-label="Breadcrumb"', false);

        $res = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'e-invoices', 'format' => 'csv', 'month' => '2026-11']));
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $rows = $this->csvLines($res->streamedContent());
        $head = collect($rows)->first(fn ($r) => ($r[0] ?? null) === 'Invoice No.');
        $this->assertSame(['Invoice No.', 'Date', 'Customer', 'GSTIN', 'Invoice Value', 'IRN', 'Ack No.', 'Ack Date', 'Status'], $head);
        $row = collect($rows)->first(fn ($r) => ($r[0] ?? null) === $inv->invoice_number);
        $this->assertNotNull($row);
        $this->assertSame('27AAACR5055K1Z7', $row[3]);
        $this->assertSame('1180.00', $row[4]);
        $this->assertSame($irn, $row[5]);
        $this->assertSame('112610036563310', $row[6]);
        $this->assertSame('10-11-2026', $row[7]);
        $this->assertSame('IRN recorded', $row[8]);

        // Another month leaves it out.
        $other = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'e-invoices', 'format' => 'csv', 'month' => '2026-10']))->streamedContent();
        $this->assertStringNotContainsString($irn, $other);

        $xlsx = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'e-invoices', 'format' => 'xlsx', 'month' => '2026-11']));
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));
    }

    // ---- 5. Bank reconciliation -------------------------------------------

    public function test_bank_lines_export_with_their_match_status(): void
    {
        $st = BankStatement::create(['company_id' => $this->company->id, 'user_id' => $this->user->id, 'account_name' => 'HDFC Current',
            'file_name' => 'stmt.csv', 'period_from' => '2026-12-01', 'period_to' => '2026-12-08', 'lines_count' => 2]);
        BankStatementLine::create(['company_id' => $this->company->id, 'bank_statement_id' => $st->id, 'txn_date' => '2026-12-02',
            'description' => 'NEFT CR RAJ TRADERS', 'reference' => 'N111', 'debit' => 0, 'credit' => 1180, 'balance' => 5180, 'status' => 'unmatched', 'line_hash' => 'a1']);
        BankStatementLine::create(['company_id' => $this->company->id, 'bank_statement_id' => $st->id, 'txn_date' => '2026-12-03',
            'description' => 'SMS CHARGES', 'reference' => null, 'debit' => 15, 'credit' => 0, 'balance' => 5165, 'status' => 'ignored', 'line_hash' => 'a2']);

        $this->actingAs($this->user)->get(route('bank.index'))->assertOk()
            ->assertSee(route('reports.export', ['report' => 'bank-lines', 'format' => 'csv']), false)
            ->assertSee('aria-label="Breadcrumb"', false);

        $all = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'bank-lines', 'format' => 'csv', 'status' => 'all']));
        $all->assertOk();
        $rows = $this->csvLines($all->streamedContent());
        $neft = collect($rows)->first(fn ($r) => ($r[2] ?? null) === 'NEFT CR RAJ TRADERS');
        $this->assertSame('To review', $neft[7]);
        $this->assertSame('HDFC Current', $neft[1]);
        $this->assertSame('Ignored', collect($rows)->first(fn ($r) => ($r[2] ?? null) === 'SMS CHARGES')[7]);

        // The default tab, as on screen, is "To review".
        $body = $this->actingAs($this->user)->get(route('reports.export', ['report' => 'bank-lines', 'format' => 'csv']))->streamedContent();
        $this->assertStringContainsString('NEFT CR RAJ TRADERS', $body);
        $this->assertStringNotContainsString('SMS CHARGES', $body);
        $this->actingAs($this->user)->get(route('reports.export', ['report' => 'bank-lines', 'format' => 'xlsx', 'status' => 'all']))->assertOk();
    }

    // ---- 6. Breadcrumbs ----------------------------------------------------

    public function test_breadcrumbs_on_filing_centre_and_expenses(): void
    {
        $this->actingAs($this->user)->get(route('finance.returns'))->assertOk()->assertSee('aria-label="Breadcrumb"', false);
        $this->actingAs($this->user)->get(route('finance.expenses'))->assertOk()->assertSee('aria-label="Breadcrumb"', false);
    }

    // ---- 7. Aging ------------------------------------------------------------

    public function test_aging_has_a_whatsapp_reminder_only_for_customers_with_a_phone(): void
    {
        $this->issueInvoice('2026-09-01');
        $noPhone = Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $this->mh->id,
            'name' => 'Silent Buyer', 'gstin' => null, 'phone' => null,
        ]);
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $noPhone->id, 'invoice_date' => '2026-12-01',
            'items' => [['description' => 'Bulb', 'hsn_sac' => '85395000', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 100, 'gst_rate' => 18]],
        ]);
        $this->actingAs($this->user)->post(route('invoices.finalize', Invoice::latest('id')->first()));

        $html = $this->actingAs($this->user)->get(route('finance.aging'))->assertOk()->getContent();
        $this->assertStringContainsString('https://wa.me/919822012345?text=', $html);
        $this->assertStringContainsString(e(rawurlencode('Namaste Raj Traders, this is a reminder from Sharma Electricals that ₹1,180')), $html);
        $this->assertStringContainsString('Remind Raj Traders on WhatsApp', $html);
        $this->assertStringNotContainsString('Remind Silent Buyer on WhatsApp', $html);
    }

    // ---- 8. Reports on phones ----------------------------------------------

    public function test_report_registers_have_a_card_list_for_phones(): void
    {
        $inv = $this->issueInvoice();
        $html = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'sales-register', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('<ul class="sm:hidden space-y-2"', $html);
        $this->assertStringContainsString('hidden sm:block bg-white rounded-xl', $html);
        $this->assertMatchesRegularExpression('/<dt class="text-gray-500">Invoice Value<\/dt>\s*<dd[^>]*>₹1,180(\.00)?<\/dd>/', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, e($inv->invoice_number)), 'in the cards and the table');
    }

    // ---- 9. Bulk actions on invoices -----------------------------------------

    public function test_bulk_download_zips_the_selected_issued_invoices(): void
    {
        $a = $this->issueInvoice('2026-12-01');
        $b = $this->issueInvoice('2026-12-02', 2000);
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->customer->id, 'invoice_date' => '2026-12-03',
            'items' => [['description' => 'Draft line', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10, 'gst_rate' => 18]],
        ]);
        $draft = Invoice::latest('id')->firstOrFail();
        $this->assertTrue($draft->isDraft());

        $this->actingAs($this->user)->get(route('invoices.index'))->assertOk()
            ->assertSee('form="invoice-bulk"', false)->assertSee(route('invoices.bulk-pdf'), false)
            ->assertSee('Select all invoices on this page');

        $res = $this->actingAs($this->user)->post(route('invoices.bulk-pdf'), ['ids' => [$a->id, $b->id, $draft->id, $a->id]]);
        $res->assertOk();
        $this->assertSame('application/zip', $res->headers->get('Content-Type'));
        $file = $res->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame(['invoice-' . $a->filenameSafeNumber() . '.pdf', 'invoice-' . $b->filenameSafeNumber() . '.pdf'], $names);
        $this->assertStringStartsWith('%PDF', $zip->getFromIndex(0));
        $zip->close();
    }

    public function test_bulk_download_refuses_bad_selections(): void
    {
        $mine = $this->issueInvoice();
        $this->actingAs($this->user)->from(route('invoices.index'))->post(route('invoices.bulk-pdf'), ['ids' => []])
            ->assertRedirect(route('invoices.index'))->assertSessionHas('error');
        $this->actingAs($this->user)->from(route('invoices.index'))->post(route('invoices.bulk-pdf'), ['ids' => range(1, 51)])
            ->assertSessionHas('error', 'Select up to 50 invoices at a time.');

        // Someone else's invoice ids give them nothing.
        $this->actingAs(User::factory()->create())->from('/invoices')->post(route('invoices.bulk-pdf'), ['ids' => [$mine->id]])
            ->assertRedirect('/invoices')->assertSessionHas('error');
    }

    public function test_bulk_reminders_email_the_customers_who_owe(): void
    {
        Mail::fake();
        $owed = $this->issueInvoice('2026-11-01');
        $paid = $this->issueInvoice('2026-11-02');
        $this->actingAs($this->user)->post(route('invoices.payments', $paid), [
            'amount' => 1180, 'method' => 'upi', 'received_at' => '2026-11-05',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->from(route('invoices.index'))
            ->post(route('invoices.bulk-remind'), ['ids' => [$owed->id, $paid->id]])
            ->assertRedirect(route('invoices.index'))
            ->assertSessionHas('status', 'Payment reminder emailed for 1 invoice. Skipped: 1 invoice with nothing to pay.');

        $this->assertDatabaseHas('invoice_reminders', ['invoice_id' => $owed->id, 'channel' => 'email', 'status' => 'sent']);
        $this->assertDatabaseMissing('invoice_reminders', ['invoice_id' => $paid->id, 'status' => 'sent']);
    }

    public function test_team_roles_reach_the_new_actions(): void
    {

        $this->assertTrue(CompanyMember::allows('staff', 'invoices.bulk-pdf'));
        $this->assertTrue(CompanyMember::allows('staff', 'invoices.bulk-remind'));
        $this->assertTrue(CompanyMember::allows('staff', 'quotations.duplicate'));
        $this->assertFalse(CompanyMember::allows('staff', 'finance.expenses.duplicate'));
        $this->assertFalse(CompanyMember::allows('staff', 'finance.returns.annual.pdf'));
        $this->assertTrue(CompanyMember::allows('accountant', 'finance.returns.annual.pdf'));
        $this->assertTrue(CompanyMember::allows('accountant', 'finance.expenses.duplicate'));
        $this->assertTrue(CompanyMember::allows('accountant', 'reports.export'));
    }

    // ---- 10. Wording ---------------------------------------------------------

    public function test_purchase_invoice_wording_is_used_on_public_pages(): void
    {
        $this->assertStringNotContainsStringIgnoringCase('purchase bill', (string) config('faqs.0.items.purchases.q', '') . json_encode(config('faqs')));
        $this->assertStringNotContainsStringIgnoringCase('purchase bills', json_encode(config('onboarding')));
    }
}
