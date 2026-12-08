<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Quotation;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Payment terms: a new invoice is due 15 days after its date unless the
 * business chose other terms or the customer has its own credit period.
 * After issuing, the app asks whether the customer has paid, and a "yes"
 * records an ordinary payment with a receipt.
 */
class PaymentTermsAndPaidPromptTest extends SalesAuditCase
{
    private const ITEM = [['description' => 'Steel rods', 'hsn_sac' => '7214', 'quantity' => 2, 'rate' => 1000, 'gst_rate' => 18]];

    private function dueDateOnForm(?int $customerId = null): ?string
    {
        $html = $this->actingAs($this->user)
            ->get(route('invoices.create', $customerId ? ['customer_id' => $customerId] : []))
            ->assertOk()->getContent();
        preg_match('/id="due_date" name="due_date" type="date"\s+value="([^"]*)"/', $html, $m);

        return $m[1] ?? null;
    }

    public function test_new_invoice_is_due_15_days_after_its_date_by_default(): void
    {
        $this->assertSame(now()->addDays(15)->toDateString(), $this->dueDateOnForm());
    }

    public function test_business_terms_and_customer_credit_period_set_the_due_date(): void
    {
        $this->company->forceFill(['default_due_days' => 30])->save();
        $this->assertSame(now()->addDays(30)->toDateString(), $this->dueDateOnForm($this->outside->id));

        $this->local->forceFill(['credit_days' => 7])->save();
        $this->assertSame(now()->addDays(7)->toDateString(), $this->dueDateOnForm($this->local->id));

        // Due on receipt (0 days) is a real choice, not "no terms".
        $this->local->forceFill(['credit_days' => 0])->save();
        $this->assertSame(now()->toDateString(), $this->dueDateOnForm($this->local->id));
    }

    public function test_payment_terms_are_saved_from_settings_and_customer_form(): void
    {
        $page = $this->actingAs($this->user)->get(route('companies.edit', $this->company))->assertOk()->getContent();
        $this->assertStringContainsString('name="default_due_days"', $page);

        $this->actingAs($this->user)->patch(route('companies.update', $this->company), [
            'name' => $this->company->name, 'gstin' => $this->company->gstin, 'state_id' => $this->mh->id,
            'country' => 'India', 'default_currency' => 'INR', 'invoice_prefix' => 'INV', 'invoice_number_padding' => 4,
            'default_due_days' => 45, 'ask_payment_on_issue' => '0',
        ])->assertSessionHasNoErrors();
        $this->company->refresh();
        $this->assertSame(45, $this->company->default_due_days);
        $this->assertFalse($this->company->ask_payment_on_issue);

        // A form without the fields (onboarding) leaves them alone.
        $this->actingAs($this->user)->patch(route('companies.update', $this->company), [
            'name' => $this->company->name, 'gstin' => $this->company->gstin, 'state_id' => $this->mh->id,
            'country' => 'India', 'default_currency' => 'INR', 'invoice_prefix' => 'INV', 'invoice_number_padding' => 4,
        ])->assertSessionHasNoErrors();
        $this->assertSame(45, $this->company->fresh()->default_due_days);
        $this->assertFalse($this->company->fresh()->ask_payment_on_issue);

        $this->actingAs($this->user)->put(route('customers.update', $this->local), [
            'name' => $this->local->name, 'gstin' => '', 'state_id' => $this->mh->id,
            'country' => 'India', 'credit_days' => 60,
        ])->assertSessionHasNoErrors();
        $this->assertSame(60, $this->local->fresh()->credit_days);

        // Blank = back to the business's usual terms.
        $this->actingAs($this->user)->put(route('customers.update', $this->local), [
            'name' => $this->local->name, 'gstin' => '', 'state_id' => $this->mh->id,
            'country' => 'India', 'credit_days' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->local->fresh()->credit_days);
    }

    public function test_api_invoice_without_a_due_date_follows_the_terms_and_null_still_means_none(): void
    {
        Sanctum::actingAs($this->user);
        $this->local->forceFill(['credit_days' => 10])->save();

        $this->postJson('/api/invoices', [
            'customer_id' => $this->local->id, 'invoice_date' => '2026-12-01', 'items' => self::ITEM,
        ])->assertCreated();
        $this->assertSame('2026-12-11', Invoice::latest('id')->first()->due_date->toDateString());

        $this->postJson('/api/invoices', [
            'customer_id' => $this->local->id, 'invoice_date' => '2026-12-01', 'due_date' => null, 'items' => self::ITEM,
        ])->assertCreated();
        $this->assertNull(Invoice::latest('id')->first()->due_date);
    }

    public function test_quotation_converted_to_an_invoice_gets_the_customers_terms(): void
    {
        $this->outside->forceFill(['credit_days' => 45])->save();
        $quote = Quotation::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'customer_id' => $this->outside->id,
            'status' => 'accepted',
        ]);
        $quote->items()->create(['description' => 'Pipes', 'hsn_sac' => '7306', 'quantity' => 1, 'rate' => 500, 'gst_rate' => 18, 'amount' => 500, 'tax' => 90, 'total' => 590]);

        $this->actingAs($this->user)->post(route('quotations.convert', $quote));
        $invoice = Invoice::where('quotation_id', $quote->id)->first() ?? Invoice::latest('id')->first();
        $this->assertSame(now()->addDays(45)->toDateString(), $invoice->due_date->toDateString());
    }

    public function test_issuing_asks_whether_it_was_paid_and_yes_records_a_receipt(): void
    {
        $draft = $this->draft(self::ITEM);
        $this->actingAs($this->user)->post(route('invoices.finalize', $draft))->assertSessionHas('ask_payment', true);
        $invoice = $draft->fresh();

        // The question shows once, on the page the issue lands on.
        $page = $this->actingAs($this->user)->withSession(['ask_payment' => true])
            ->get(route('invoices.show', $invoice))->assertOk()->getContent();
        $this->assertStringContainsString('id="paid-prompt-title"', $page);
        $this->assertStringContainsString('Yes, paid in full', $page);
        $this->assertStringNotContainsString('id="paid-prompt-title"',
            $this->actingAs($this->user)->get(route('invoices.show', $invoice))->getContent());

        // Part payment by UPI from the question: an ordinary payment.
        $this->actingAs($this->user)->post(route('invoices.payments', $invoice), [
            'amount' => 1000, 'method' => 'upi', 'received_at' => now()->toDateString(),
            'reference_number' => '634512987001', 'from_issue_prompt' => 1, 'then_review' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('just_paid')->assertSessionHas('review_invite', true);

        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertEqualsWithDelta(1360.00, (float) $invoice->balance, 0.001);
        $payment = $invoice->payments()->first();
        $this->assertNotNull($payment->receipt_number);

        // The next step after paying: send or print the receipt.
        $page = $this->actingAs($this->user)->withSession(['just_paid' => $payment->id])
            ->get(route('invoices.show', $invoice))->assertOk()->getContent();
        $this->assertStringContainsString('Receipt ' . $payment->receipt_number, $page);
        $this->assertStringContainsString('is still due on this invoice', $page);

        // The rest in full: settled, and no more than what is owed is accepted.
        $this->actingAs($this->user)->post(route('invoices.payments', $invoice), [
            'amount' => 1360.01, 'method' => 'cash', 'received_at' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->actingAs($this->user)->post(route('invoices.payments', $invoice), [
            'amount' => 1360, 'method' => 'cash', 'received_at' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_no_question_when_already_settled_or_turned_off(): void
    {
        // Advance on the draft covers the whole bill: nothing to ask.
        $draft = $this->draft(self::ITEM, null, ['paid_amount' => 2360, 'paid_method' => 'cash']);
        $this->actingAs($this->user)->post(route('invoices.finalize', $draft))->assertSessionHas('ask_payment', false);
        $this->assertSame('paid', $draft->fresh()->status);

        // "Don't ask after issuing".
        $this->actingAs($this->user)->postJson(route('companies.ask-payment-off'))->assertOk();
        $this->assertFalse($this->company->fresh()->ask_payment_on_issue);
        $draft = $this->draft(self::ITEM);
        $this->actingAs($this->user)->post(route('invoices.finalize', $draft))->assertSessionHas('ask_payment', false);
    }

    public function test_adding_a_customer_or_vendor_offers_the_next_step(): void
    {
        $this->actingAs($this->user)->post(route('customers.store'), [
            'name' => 'Gupta Hardware', 'state_id' => $this->mh->id, 'country' => 'India',
        ])->assertSessionHasNoErrors();
        $customer = \App\Models\Customer::where('name', 'Gupta Hardware')->firstOrFail();
        $action = session('status_action');
        $this->assertSame(route('invoices.create', ['customer_id' => $customer->id]), $action['href']);

        // The flash keeps the link on screen (no auto-dismiss) and the form
        // opens with that customer picked.
        $page = $this->actingAs($this->user)->withSession(['status' => 'Customer added.', 'status_action' => $action])
            ->get(route('customers.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Create an invoice for Gupta Hardware', $page);

        $vendor = \App\Models\Vendor::create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'name' => 'Ajmera Steel', 'state_id' => $this->mh->id,
        ]);
        $form = $this->actingAs($this->user)->get(route('purchases.create', ['vendor_id' => $vendor->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/vendorId[^,]*"' . $vendor->id . '"/', $form);
    }
}
