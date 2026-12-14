<?php

namespace Tests\Feature\TaxCategories;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Shared set-up for the tax category, cess and Rule 42 tests: a registered
 * business in Maharashtra, a registered buyer in the same state, a walk-in
 * buyer in the same state and an unregistered buyer in Karnataka. Dates sit
 * in December 2026, after the all-nil "Bill of Supply" rule came in.
 */
abstract class TaxCategoryTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected State $mh;
    protected State $ka;
    protected Customer $registered;
    protected Customer $walkIn;
    protected Customer $outstation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 11:00:00'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'address_line1' => 'Shop 4, Laxmi Road', 'city' => 'Pune', 'postal_code' => '411030', 'phone' => '+91 98220 12345',
            'email' => 'accounts@sharma.test', 'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false,
            'einvoice_enabled' => true,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $make = fn (State $s, ?string $gstin, string $name, string $pin) => Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $s->id, 'gstin' => $gstin,
            'name' => $name, 'address_line1' => 'Plot 12, MIDC', 'city' => 'Mumbai', 'postal_code' => $pin, 'country' => 'India',
            'phone' => null, 'email' => null,
        ]);
        $this->registered = $make($this->mh, '27AAACR5055K1Z7', 'Raj Traders', '400093');
        $this->walkIn = $make($this->mh, null, 'Walk-in buyer', '411001');
        $this->outstation = $make($this->ka, null, 'Bengaluru buyer', '560058');
    }

    /** Save a draft through the form and issue it. */
    protected function issue(Customer $c, array $items, array $extra = []): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), array_merge([
            'customer_id' => $c->id, 'invoice_date' => '2026-12-10', 'items' => $items,
        ], $extra))->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();

        return $inv->fresh(['items', 'company.state', 'customer.state', 'placeOfSupply']);
    }

    protected function line(float $rate, float $gst, string $category = 'taxable', array $extra = []): array
    {
        return array_merge([
            'description' => 'Item', 'hsn_sac' => '10063020', 'quantity' => 1, 'unit' => 'KGS',
            'rate' => $rate, 'gst_rate' => $gst, 'tax_category' => $category,
        ], $extra);
    }

    protected function december(): array
    {
        return [Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')];
    }
}
