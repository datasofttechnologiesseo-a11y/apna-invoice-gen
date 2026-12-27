<?php

namespace Tests\Feature;

use App\Models\CashMemo;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\Expense;
use App\Models\GstItcReversal;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseBill;
use App\Models\Quotation;
use App\Models\Vendor;
use App\Services\CompositionReturns;
use App\Services\GstFilingChecks;
use App\Services\Gstr1Builder;
use App\Services\Gstr3bBuilder;
use App\Services\ProfitAndLoss;
use App\Services\StockValuation;
use App\Support\ReturnPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/** Accounts and GST faults found in the December 2026 deep check, each with figures worked by hand. */
class DeepCheckPartTwoDec2026Test extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private $owner;
    private Product $fan;
    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->travelTo(Carbon::parse('2026-11-20 11:00:00', 'Asia/Kolkata'));
        $this->biz = $this->makeBusiness();
        $this->owner = $this->ownerOf($this->biz);
        $this->fan = $this->productOf($this->biz, ['name' => 'Fan', 'track_stock' => true, 'opening_stock' => 0, 'purchase_rate' => null]);
        $this->actingAs($this->owner)->post(route('vendors.store'), ['name' => 'Pune Pipes', 'gstin' => '27PQRST5678K1Z2'])->assertSessionHasNoErrors();
        $this->vendor = Vendor::sole();
    }

    private function buy(float $qty, float $rate, array $more = []): PurchaseBill
    {
        $this->actingAs($this->owner)->post(route('purchases.store'), $more + [
            'vendor_id' => $this->vendor->id, 'bill_number' => 'B/' . (PurchaseBill::count() + 1), 'bill_date' => '2026-11-02', 'itc_eligible' => 1,
            'items' => [['product_id' => $this->fan->id, 'description' => 'Fan', 'hsn_sac' => '84145120', 'quantity' => $qty, 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();

        return PurchaseBill::latest('id')->firstOrFail();
    }

    private function pnl(): array
    {
        return app(ProfitAndLoss::class)->summary($this->biz->fresh(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());
    }

    public function test_a_composition_dealer_gets_no_input_credit_and_bears_its_own_tax(): void
    {
        // A bill ticked as claimable before the business went into the scheme.
        $this->buy(10, 1000);
        $this->biz->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $this->owner->refresh();
        $second = $this->buy(10, 1000);
        $this->assertFalse($second->itc_eligible, 'the tick is not taken from a composition dealer');

        $this->webIssued($this->owner, $this->customerOf($this->biz), [$this->line(50000, 18, 1)], ['invoice_date' => '2026-11-05']);

        $p = $this->pnl();
        // 20,000 goods + 3,600 GST on them + 1% of 50,000 turnover.
        $this->assertMoney(500, $p['expense']['composition_tax']);
        $this->assertMoney(24100, $p['expense']['taxable']);
        $this->assertMoney(0, $p['expense']['gst_itc']);
        $this->assertMoney(500, $p['gstPayable']);
        // Nothing sold from stock: 20 fans at 1,180.
        $this->assertMoney(23600, $p['stock']['closing']);
        $this->assertMoney(49500, $p['netProfit']);

        $rows = app(ProfitAndLoss::class)->byCategory($this->biz->fresh(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay(), $p['expense']);
        $this->assertMoney(24100, $rows->sum('total'));
        $this->actingAs($this->owner)->get(route('finance.index', ['view' => 'gst']))->assertOk()->assertSee('CMP-08');
        $this->actingAs($this->owner)->get(route('finance.expenses.create'))->assertOk();
        $this->actingAs($this->owner)->get(route('purchases.create'))->assertOk()->assertSee('A composition dealer cannot claim input credit');
    }

    public function test_supplier_notes_change_what_the_stock_cost(): void
    {
        $bill = $this->buy(10, 1000);
        $cost = fn () => app(StockValuation::class)->asOn($this->biz, '2026-11-30')[$this->fan->id];
        $this->assertMoney(1000, $cost()['cost']);

        // Rate difference: 100 a fan too much.
        $this->actingAs($this->owner)->post(route('purchases.notes.store', $bill), ['kind' => 'credit', 'note_number' => 'CN/1', 'note_date' => '2026-11-05',
            'reason' => 'rate_difference', 'taxable_value' => 1000, 'tax' => 180])->assertSessionHasNoErrors();
        $this->assertMoney(900, $cost()['cost']);
        $this->assertMoney(9000, $cost()['value']);

        // Two sent back at 900 leave the average where it was.
        $this->actingAs($this->owner)->post(route('purchases.notes.store', $bill), ['kind' => 'credit', 'note_number' => 'CN/2', 'note_date' => '2026-11-06',
            'reason' => 'purchase_return', 'taxable_value' => 1800, 'tax' => 324, 'returned' => [$bill->items()->sole()->id => 2]])->assertSessionHasNoErrors();
        $this->assertMoney(900, $cost()['cost']);
        $this->assertMoney(7200, $cost()['value']);
        $this->assertMoney(0, $this->pnl()['netProfit'], 'buying, a correction and a return are no profit and no loss');
    }

    public function test_credit_reversed_for_exempt_supplies_is_a_cost_and_adds_to_the_gst_due(): void
    {
        $this->buy(10, 1000);
        $before = $this->pnl();
        GstItcReversal::create(['company_id' => $this->biz->id, 'user_id' => $this->owner->id, 'rule' => GstItcReversal::RULE_42,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'igst' => 0, 'cgst' => 200, 'sgst' => 200, 'working' => []]);
        $after = $this->pnl();
        $this->assertMoney($before['netProfit'] - 400, $after['netProfit']);
        $this->assertMoney($before['gstPayable'] + 400, $after['gstPayable']);
    }

    public function test_a_quotation_becomes_an_invoice_with_the_items_tax_category(): void
    {
        $this->fan->forceFill(['tax_category' => 'exempt', 'gst_rate' => 0, 'rate' => 100])->save();
        $customer = $this->customerOf($this->biz);
        $this->actingAs($this->owner)->post(route('quotations.store'), ['customer_id' => $customer->id, 'quote_date' => '2026-11-10', 'type' => 'quotation',
            'items' => [['product_id' => $this->fan->id, 'description' => 'Fan', 'hsn_sac' => '84145120', 'quantity' => 2, 'unit' => 'NOS', 'rate' => 100, 'gst_rate' => 0]]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('quotations.convert', Quotation::sole()))->assertSessionHasNoErrors();
        $this->assertSame('exempt', Invoice::sole()->items()->sole()->tax_category);
    }

    public function test_reverse_charge_to_a_customer_without_gstin_is_pointed_out_before_filing(): void
    {
        $c = $this->customerOf($this->biz, '27', ['gstin' => null]);
        $this->webIssued($this->owner, $c, null, ['invoice_date' => '2026-11-05', 'reverse_charge' => 1]);
        $period = ReturnPeriod::for(Carbon::parse('2026-11-01'));
        $found = app(GstFilingChecks::class)->run($this->biz, $period, app(Gstr1Builder::class)->build($this->biz, $period->start, $period->end), app(Gstr3bBuilder::class)->build($this->biz, $period->start, $period->end));
        $this->assertStringContainsString('Reverse charge without a customer GSTIN', implode(' ', array_column($found, 'title')));
    }

    public function test_old_dues_are_in_the_aging_page_its_files_and_the_app(): void
    {
        $c = $this->customerOf($this->biz, '27', ['name' => 'Old Dues Stores']);
        $c->forceFill(['opening_balance' => 5000, 'opening_balance_on' => '2026-08-01'])->save();
        $this->actingAs($this->owner)->get(route('finance.aging'))->assertOk()->assertSee('Old Dues Stores')->assertSee('Opening balance')->assertViewHas('summary', fn ($s) => $s['total'] == 5000 && $s['b90_plus'] == 5000);
        $this->assertStringContainsString('Opening balance', $this->body($this->actingAs($this->owner)->get('/finance/aging/export/csv')));
        $this->apiAs($this->owner)->getJson('/api/finance/aging')->assertOk()->assertJsonPath('summary.total', 5000);
    }

    public function test_an_advance_counts_as_money_in_on_the_day_it_came_and_not_again(): void
    {
        $c = $this->customerOf($this->biz);
        $this->actingAs($this->owner)->post(route('advances.store'), ['customer_id' => $c->id, 'received_on' => '2026-10-10', 'amount' => 1180, 'method' => 'upi', 'supply_kind' => 'services', 'gst_rate' => 18, 'description' => 'Booking'])->assertSessionHasNoErrors();
        $inv = $this->webIssued($this->owner, $c, null, ['invoice_date' => '2026-11-18']);
        $this->actingAs($this->owner)->post(route('invoices.advances.adjust', $inv), ['customer_advance_id' => CustomerAdvance::sole()->id, 'amount' => 1180])->assertSessionHasNoErrors();

        $this->assertMoney(0, $inv->fresh()->balance);
        $receipts = fn (string $from, string $to) => collect($this->csvRows($this->actingAs($this->owner)->get(route('reports.export', ['report' => 'receipts', 'format' => 'csv', 'from' => $from, 'to' => $to]))));
        $this->assertTrue($receipts('2026-10-01', '2026-10-31')->contains(fn ($r) => in_array('Advance', $r, true) && in_array('1180.00', $r, true)));
        $this->assertFalse($receipts('2026-11-01', '2026-11-30')->contains(fn ($r) => in_array('1180.00', $r, true)), 'setting it off moves no money');
        $in = app(\App\Services\MoneyReceived::class);
        $this->assertSame(['total' => 1180.0, 'count' => 1], $in->between($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')));
        $this->assertSame(['total' => 0.0, 'count' => 0], $in->between($this->biz, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')));
        $this->assertSame(['2026-10' => 1180.0], $in->byMonth($this->biz, Carbon::parse('2026-04-01')));
    }

    public function test_a_supplier_bill_is_late_only_from_the_day_after_it_is_due(): void
    {
        $bill = $this->buy(1, 100, ['due_date' => '2026-11-20']);
        $this->assertFalse($bill->fresh()->isOverdue());
        $this->travelTo(Carbon::parse('2026-11-21 09:00:00', 'Asia/Kolkata'));
        $this->assertTrue($bill->fresh()->isOverdue());
    }

    public function test_gstr4_takes_bills_by_the_date_booked_and_import_of_services_on_its_own(): void
    {
        $this->biz->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $bill = $this->buy(1, 1000);
        $bill->forceFill(['bill_date' => '2026-03-28', 'booked_on' => '2026-11-02'])->save();
        $this->buy(1, 2000)->forceFill(['bill_type' => PurchaseBill::TYPE_IMPORT_SERVICES, 'reverse_charge' => true])->save();
        $in = app(CompositionReturns::class)->gstr4($this->biz->fresh(), 2026)['inward'];
        $this->assertMoney(1000, $in['4A']['taxable']);
        $this->assertMoney(2000, $in['4D']['taxable']);
        $this->assertSame(0, $in['4B']['count']);
    }

    public function test_a_cash_memo_made_in_the_app_claims_no_credit_unless_asked(): void
    {
        $memo = ['memo_date' => '2026-11-10', 'seller_name' => 'Ganesh Hardware', 'payment_mode' => 'cash', 'gst_rate' => 18, 'items' => [['description' => 'Paint', 'quantity' => 1, 'rate' => 100]]];
        $this->apiAs($this->owner)->postJson('/api/cash-memos', $memo)->assertCreated();
        $this->assertFalse((bool) CashMemo::sole()->itc_eligible);
        $this->assertFalse((bool) Expense::sole()->itc_eligible);
    }

    public function test_the_app_gets_the_same_business_details_at_login_as_later_and_finds_customers_by_phone(): void
    {
        $this->customerOf($this->biz, '27', ['name' => 'Phone Finds Me', 'phone' => '9876501234']);
        $me = $this->apiAs($this->owner)->getJson('/api/me')->assertOk()->json('active_company');
        $this->assertSame($this->biz->state_id, $me['state_id']);
        $this->owner->forceFill(['password' => bcrypt('secret-pass-1')])->save();
        $this->app['auth']->forgetGuards();
        $this->assertSame($me, $this->postJson('/api/auth/login', ['email' => $this->owner->email, 'password' => 'secret-pass-1', 'device_name' => 't'])->assertOk()->json('active_company'));
        $this->apiAs($this->owner)->getJson('/api/customers?search=98765 01234')->assertOk()->assertJsonPath('data.0.name', 'Phone Finds Me');
        $this->apiAs($this->owner)->getJson('/api/products/search?q=Fan')->assertOk()->assertJsonStructure([['tax_category', 'cess_rate', 'cess_per_unit']]);
    }
}
