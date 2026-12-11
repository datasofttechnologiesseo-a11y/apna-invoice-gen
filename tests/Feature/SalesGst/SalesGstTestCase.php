<?php

namespace Tests\Feature\SalesGst;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A Maharashtra business with one Maharashtra and one Gujarat customer.
 */
abstract class SalesGstTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected State $mh;
    protected State $gj;
    protected Customer $local;
    protected Customer $gujarat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mh = State::firstOrCreate(['gst_code' => '27'], State::factory()->raw(['gst_code' => '27', 'name' => 'Maharashtra']));
        $this->gj = State::firstOrCreate(['gst_code' => '24'], State::factory()->raw(['gst_code' => '24', 'name' => 'Gujarat']));
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id,
            'state_id' => $this->mh->id,
            'gstin' => '27ABCDE1234F1Z5',
            'invoice_prefix' => 'INV',
            'invoice_counter' => 0,
            'onboarded_at' => now(),
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();

        $this->local = Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id,
            'state_id' => $this->mh->id, 'gstin' => '27FGHIJ5678K1Z3', 'name' => 'Pune Traders',
        ]);
        $this->gujarat = Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id,
            'state_id' => $this->gj->id, 'gstin' => '24AAACG1234A1Z5', 'name' => 'Surat Mills',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function at(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when, 'Asia/Kolkata'));
    }

    /** A draft with one ₹$rate line at 18%, through the web form. */
    protected function draft(Customer $customer, string $date, float $rate, array $extra = []): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $customer->id,
            'invoice_date' => $date,
            'due_date' => $date,
            'items' => [[
                'description' => 'Consulting', 'hsn_sac' => '998311',
                'quantity' => 1, 'rate' => $rate, 'gst_rate' => 18,
            ]],
        ] + $extra)->assertSessionHasNoErrors()->assertRedirect();

        return Invoice::latest('id')->first();
    }

    protected function issue(Invoice $invoice): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.finalize', $invoice))->assertSessionHasNoErrors();

        return $invoice->fresh();
    }
}
