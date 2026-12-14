<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseBill;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Dec 2026 audit: purchases, input credit, stock and the P&L. One regular
 * dealer in Maharashtra, one local GSTIN customer and one local GSTIN vendor,
 * everything written through the real routes.
 */
abstract class PurchasesAuditCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected Customer $customer;
    protected Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-01 10:00');
        $mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Audit Traders',
            'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false, 'einvoice_enabled' => false,
            'onboarded_at' => now(),
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->customer = Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $mh->id, 'gstin' => '27AAACR5055K1Z7', 'name' => 'Raj Traders',
        ]);
        $this->vendor = $this->company->vendors()->create([
            'user_id' => $this->user->id, 'name' => 'Mumbai Metals', 'state_id' => $mh->id, 'gstin' => '27PQRST1234U1Z1',
        ]);
    }

    protected function at(string $ist): void
    {
        $this->travelTo(Carbon::parse($ist, 'Asia/Kolkata'));
    }

    protected function today(): string
    {
        return now('Asia/Kolkata')->toDateString();
    }

    protected function product(string $name, float $rate, float $opening = 0, ?float $cost = null): Product
    {
        $this->actingAs($this->user)->post(route('products.store'), array_filter([
            'name' => $name, 'kind' => 'goods', 'hsn_sac' => '73269099', 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => 18,
            'is_active' => 1, 'track_stock' => 1, 'opening_stock' => $opening, 'purchase_rate' => $cost,
        ], fn ($v) => $v !== null))->assertSessionHasNoErrors();

        return Product::where('company_id', $this->company->id)->where('name', $name)->firstOrFail();
    }

    protected function line(Product $p, float $qty, float $rate): array
    {
        return ['product_id' => $p->id, 'description' => $p->name, 'hsn_sac' => $p->hsn_sac, 'quantity' => $qty,
            'unit' => $p->unit, 'rate' => $rate, 'gst_rate' => 18];
    }

    protected function bill(string $when, string $number, array $items, array $extra = []): PurchaseBill
    {
        $this->at($when);
        $this->actingAs($this->user)->post(route('purchases.store'), array_merge([
            'vendor_id' => $this->vendor->id, 'bill_number' => $number, 'bill_date' => $this->today(),
            'itc_eligible' => 1, 'reverse_charge' => 0, 'payment_method' => 'neft', 'items' => $items,
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return PurchaseBill::where('company_id', $this->company->id)->latest('id')->firstOrFail();
    }

    protected function sell(string $when, array $items): Invoice
    {
        $this->at($when);
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->customer->id, 'invoice_date' => $this->today(), 'items' => $items,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $inv = Invoice::where('company_id', $this->company->id)->latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors()->assertRedirect();

        return $inv->fresh();
    }

    protected function creditNote(Invoice $inv, string $when, float $amount): CreditNote
    {
        $this->at($when);
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => $this->today(), 'amount' => $amount, 'reason' => 'rate_correction',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return CreditNote::latest('id')->firstOrFail();
    }

    /** The P&L screen's view data for a custom period. */
    protected function pnl(string $from, string $to): array
    {
        return $this->actingAs($this->user)
            ->get(route('finance.index', ['period' => 'custom', 'from' => $from, 'to' => $to]))
            ->assertOk()->original->getData();
    }

    /** Stock Summary rows keyed by item name. */
    protected function stockSummary(array $query = []): array
    {
        $rows = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'stock-summary'] + $query))
            ->assertOk()->viewData('rows');

        return collect($rows)->keyBy('name')->all();
    }
}
