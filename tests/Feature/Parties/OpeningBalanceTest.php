<?php

namespace Tests\Feature\Parties;

use App\Models\Customer;
use App\Models\Vendor;
use App\Reports\PayablesAging;
use App\Reports\ReceivablesAging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Purchases\Concerns\BuildsPurchaseBooks;
use Tests\TestCase;

/**
 * Opening balances of customers and vendors: entered on the party's form,
 * the first line of its ledger, counted in aging, settled by recording money
 * against it, and never cut below what was already settled.
 */
class OpeningBalanceTest extends TestCase
{
    use BuildsPurchaseBooks;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooks();
    }

    public function test_customer_opening_balance_shows_in_ledger_aging_and_settles(): void
    {
        $this->actingAs($this->user)->post(route('customers.store'), [
            'name' => 'Kulkarni Traders', 'state_id' => $this->mh->id, 'country' => 'India',
            'opening_balance' => '25000', 'opening_balance_on' => '2026-04-01',
        ])->assertSessionHasNoErrors();
        $customer = Customer::where('name', 'Kulkarni Traders')->firstOrFail();
        $this->assertEqualsWithDelta(25000.0, (float) $customer->opening_balance, 0.001);
        $this->assertSame('2026-04-01', $customer->opening_balance_on->toDateString());

        $page = $this->actingAs($this->user)->get(route('customers.ledger', $customer))->assertOk();
        $page->assertSee('Opening balance (owed when the books started here)')->assertSee('Record payment received');
        $this->assertEqualsWithDelta(25000.0, $page->viewData('totals')['outstanding'], 0.001);

        $aging = collect((new ReceivablesAging($this->company->fresh(), request()))->rows());
        $this->assertEqualsWithDelta(25000.0, $aging->firstWhere('party', 'Kulkarni Traders')['b90'], 0.001);

        // More than is left is refused; part is recorded.
        $this->post(route('customers.opening-payments.store', $customer), ['amount' => 30000, 'paid_on' => '2026-11-10', 'method' => 'neft'])
            ->assertSessionHasErrors('amount');
        $this->post(route('customers.opening-payments.store', $customer), ['amount' => 10000, 'paid_on' => '2026-11-10', 'method' => 'neft', 'reference_number' => 'UTR1'])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(15000.0, $this->get(route('customers.ledger', $customer))->viewData('totals')['outstanding'], 0.001);

        // The opening balance cannot drop below what has been received.
        $this->put(route('customers.update', $customer), [
            'name' => 'Kulkarni Traders', 'state_id' => $this->mh->id, 'country' => 'India', 'opening_balance' => '5000',
        ])->assertSessionHasErrors('opening_balance');

        // A customer without one is untouched by all of this.
        $this->post(route('customers.store'), ['name' => 'Plain Buyer', 'state_id' => $this->mh->id, 'country' => 'India'])->assertSessionHasNoErrors();
        $plain = Customer::where('name', 'Plain Buyer')->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $plain->opening_balance, 0.001);
        $this->assertNull($plain->opening_balance_on);
        $this->get(route('customers.ledger', $plain))->assertOk()->assertDontSee('Record payment received');
    }

    public function test_vendor_opening_balance_counts_in_payables_and_ledger(): void
    {
        $this->actingAs($this->user)->post(route('vendors.store'), [
            'name' => 'Nashik Steel', 'state_id' => $this->mh->id, 'opening_balance' => '40000',
        ])->assertSessionHasNoErrors();
        $vendor = Vendor::where('name', 'Nashik Steel')->firstOrFail();
        $this->assertSame(now('Asia/Kolkata')->toDateString(), $vendor->opening_balance_on->toDateString());

        $this->bill($vendor);
        $ledger = $this->get(route('vendors.ledger', $vendor))->assertOk();
        $this->assertEqualsWithDelta(51800.0, $ledger->viewData('totals')['closing'], 0.001);

        $payables = collect((new PayablesAging($this->company->fresh(), request()))->rows());
        $this->assertEqualsWithDelta(51800.0, $payables->firstWhere('party', 'Nashik Steel')['total'], 0.001);

        $this->post(route('vendors.opening-payments.store', $vendor), ['amount' => 40000, 'paid_on' => now()->toDateString(), 'method' => 'rtgs'])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(11800.0, $this->get(route('vendors.ledger', $vendor))->viewData('totals')['closing'], 0.001);
        $this->get(route('vendors.ledger', $vendor))->assertSee('Settled.');

        $payment = \App\Models\OpeningBalancePayment::firstOrFail();
        $this->delete(route('vendors.opening-payments.destroy', [$vendor, $payment]))->assertSessionHas('status');
        $this->assertEqualsWithDelta(51800.0, $this->get(route('vendors.ledger', $vendor))->viewData('totals')['closing'], 0.001);
    }
}
