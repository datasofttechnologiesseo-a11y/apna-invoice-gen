<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The invoice form is laid out as the invoice it makes: letterhead, bill to,
 * items, totals with the discount, bank details and signature on one sheet.
 * On a computer the save buttons sit in a bar under the top bar; nothing is
 * fixed to the foot of the page there any more.
 */
class InvoiceSheetFormTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $state = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->recycle($this->user)->create([
            'name' => 'Sharma Electricals', 'state_id' => $state->id, 'address_line1' => 'Shop 14, Laxmi Road', 'city' => 'Pune',
            'bank_name' => 'HDFC Bank', 'bank_account_number' => '50200012345678', 'upi_id' => 'sharma@hdfcbank',
            'invoice_prefix' => 'INV', 'invoice_counter' => 0,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->customer = Customer::factory()->recycle($this->user)->recycle($this->company)
            ->create(['name' => 'Deshmukh Builders', 'address_line1' => 'College Road', 'state_id' => $state->id]);
    }

    private function form(string $url): string
    {
        return $this->actingAs($this->user)->get($url)->assertOk()->getContent();
    }

    private function store(array $extra = []): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), array_merge([
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'items' => [['description' => 'Ceiling fan', 'hsn_sac' => '8414', 'quantity' => 2, 'rate' => 5000, 'gst_rate' => 18]],
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_the_sheet_reads_top_to_bottom_like_the_printed_invoice(): void
    {
        $html = $this->form(route('invoices.create'));
        $sheet = substr($html, strpos($html, 'class="invoice-sheet'));

        $this->assertStringContainsString('invoice-sheet', $html);
        $at = -1;
        foreach (['Shop 14, Laxmi Road', 'x-text="docTitle"', 'Bill to', 'id="invoice_number"', 'id="invoice_date"', 'id="due_date"',
            'id="invoice_discount_input"', 'Taxable value', 'Grand total', 'Amount in words', 'id="terms"', 'id="notes"',
            '50200012345678', 'sharma@hdfcbank', 'Authorised signatory', 'id="more-options"'] as $part) {
            $pos = strpos($sheet, $part);
            $this->assertNotFalse($pos, $part . ' is missing');
            $this->assertGreaterThan($at, $pos, $part . ' is out of order');
            $at = $pos;
        }
    }

    public function test_save_buttons_are_on_top_on_a_computer_and_at_the_foot_on_a_phone(): void
    {
        $html = $this->form(route('invoices.create'));

        $this->assertStringContainsString('invoice-action-bar hidden lg:flex sticky top-14', $html);
        $this->assertStringNotContainsString('bottom-action-bar', $html);
        $this->assertStringContainsString('lg:hidden fixed inset-x-0 bottom-0', $html);
        // Top bar, phone bar, and once after the last field for keyboard users.
        $this->assertSame(3, substr_count($html, "submitForm('issue')\""));
        $this->assertStringContainsString('lg:sr-only lg:focus-within:not-sr-only', $html);
    }

    public function test_the_customer_address_is_there_for_the_bill_to_block(): void
    {
        $this->assertStringContainsString('College Road', $this->form(route('invoices.create')));
    }

    public function test_the_discount_comes_off_before_gst(): void
    {
        $invoice = $this->store(['invoice_discount' => 1000]);

        $this->assertEquals(9000, (float) $invoice->subtotal);
        $this->assertEquals(1620, (float) $invoice->total_tax);
        $this->assertEquals(10620, (float) $invoice->grand_total);
        $this->assertStringContainsString('discountInput: 1000', $this->form(route('invoices.edit', $invoice)));
    }

    public function test_an_issued_invoice_keeps_its_title_and_shows_no_issue_button(): void
    {
        $invoice = $this->store();
        $this->actingAs($this->user)->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();
        $html = $this->form(route('invoices.edit', $invoice->fresh()));

        $this->assertStringContainsString($invoice->fresh()->documentTitle(), $html);
        $this->assertStringNotContainsString('x-text="docTitle"', $html);
        $this->assertStringNotContainsString("submitForm('issue')\"", $html);
        $this->assertStringContainsString('Save changes', $html);
    }

    public function test_a_business_without_address_or_bank_is_offered_the_place_to_add_them(): void
    {
        $this->company->forceFill(['address_line1' => null, 'address_line2' => null, 'city' => null,
            'bank_name' => null, 'bank_account_number' => null, 'upi_id' => null])->save();
        $html = $this->form(route('invoices.create'));

        $this->assertStringContainsString('Add your business address', $html);
        $this->assertStringContainsString('Add bank or UPI details', $html);
    }

    public function test_a_draft_has_an_edit_button_beside_its_name_and_an_issued_invoice_does_not(): void
    {
        $invoice = $this->store();
        $html = $this->form(route('invoices.show', $invoice));
        $this->assertStringContainsString('id="edit-draft-button"', $html);
        $this->assertStringContainsString('Edit invoice', $html);
        $this->assertStringNotContainsString('Edit draft', $html);

        $this->actingAs($this->user)->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();
        $html = $this->form(route('invoices.show', $invoice->fresh()));
        $this->assertStringNotContainsString('id="edit-draft-button"', $html);
        $this->assertStringContainsString('Edit details', $html);
    }

    public function test_an_issued_invoice_shows_the_customer_it_was_issued_to(): void
    {
        $invoice = $this->store();
        $this->actingAs($this->user)->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();
        $this->customer->update(['name' => 'Renamed Traders', 'address_line1' => 'New Road']);

        $html = $this->form(route('invoices.edit', $invoice->fresh()));
        $billTo = substr($html, strpos($html, '>Bill to<'), 900);
        $this->assertStringContainsString('Deshmukh Builders', $billTo);
        $this->assertStringContainsString('College Road', $billTo);
        $this->assertStringNotContainsString('Renamed Traders', $billTo);
    }

    public function test_staff_who_cannot_open_company_settings_are_not_sent_there(): void
    {
        $this->company->forceFill(['address_line1' => null, 'address_line2' => null, 'city' => null,
            'bank_name' => null, 'bank_account_number' => null, 'upi_id' => null])->save();
        $staff = User::factory()->create();
        \App\Models\CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $staff->id, 'email' => $staff->email,
            'role' => 'staff', 'token' => \App\Models\CompanyMember::newToken(), 'invited_by' => $this->user->id, 'accepted_at' => now()]);
        $staff->forceFill(['active_company_id' => $this->company->id])->save();

        $html = $this->actingAs($staff)->get(route('invoices.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Sharma Electricals', $html);
        $this->assertStringNotContainsString('Add your business address', $html);
        $this->assertStringNotContainsString('Add bank or UPI details', $html);
    }

    public function test_the_title_matches_the_business_before_the_page_script_runs(): void
    {
        $this->company->forceFill(['gstin' => '27ABKPS4821M1Z3'])->save();
        $this->assertMatchesRegularExpression('/x-text="docTitle"\s*>\s*Tax Invoice</', $this->form(route('invoices.create')));
        $this->company->forceFill(['gstin' => null])->save();
        $this->assertMatchesRegularExpression('/x-text="docTitle"\s*>\s*Invoice</', $this->form(route('invoices.create')));
    }
}
