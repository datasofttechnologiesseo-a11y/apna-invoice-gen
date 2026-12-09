<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\State;
use App\Models\User;
use App\Services\CompositionReturns;
use App\Services\GstAnnualReturn;
use App\Services\Gstr1Builder;
use App\Support\ReturnPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The GST filing centre: the period's returns with their checks, the record
 * of what was filed, IFF for quarterly filers, the composition returns
 * (CMP-08, GSTR-4) and the annual return (GSTR-9).
 */
class GstFilingCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private State $ka;
    private Customer $buyer;
    private Customer $outstation;
    private Customer $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 11:00:00'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false, 'einvoice_enabled' => false,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $make = fn (State $s, ?string $gstin, string $name) => Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $s->id, 'gstin' => $gstin, 'name' => $name,
        ]);
        $this->buyer = $make($this->mh, '27AAACR5055K1Z7', 'Raj Traders');
        $this->outstation = $make($this->ka, '29AAACB1234C1Z5', 'Bengaluru Wires');
        $this->walkIn = $make($this->mh, null, 'Walk-in buyer');
    }

    private function issue(Customer $c, string $date, float $rate = 1000, float $gst = 18, string $hsn = '85444999', float $qty = 10): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $c->id, 'invoice_date' => $date,
            'items' => [['description' => 'Copper wire', 'hsn_sac' => $hsn, 'quantity' => $qty, 'unit' => 'MTR', 'rate' => $rate, 'gst_rate' => $gst]],
        ])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();

        return $inv->fresh();
    }

    private function markFiled(array $data)
    {
        return $this->actingAs($this->user)->from(route('finance.returns', ['month' => '2026-10']))
            ->post(route('finance.returns.filed'), $data);
    }

    public function test_the_filing_centre_shows_the_period_returns_and_their_checks(): void
    {
        $this->issue($this->buyer, '2026-10-05');
        $this->issue($this->walkIn, '2026-10-12', 500, 18, '85');
        // A draft dated in the period is not in the return: said as a check.
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->buyer->id, 'invoice_date' => '2026-10-20',
            'items' => [['description' => 'Draft', 'hsn_sac' => '8544', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18]],
        ]);

        $page = $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk();
        $page->assertSee('GSTR-1')->assertSee('GSTR-3B')->assertSee('GSTR-2B');
        $page->assertSee('1 draft invoice is dated in this period');
        $page->assertSee('HSN shorter than 4 digits on 1 invoice');
        $page->assertSee('GSTR-2B not uploaded for Oct 2026');
        $page->assertSee('services.gst.gov.in', false);
        $page->assertSee('Mark as filed');
        // GSTR-1 due on the 11th, GSTR-3B on the 20th of the next month.
        $page->assertSee('11 Nov 2026')->assertSee('20 Nov 2026');

        // A period that is not over yet cannot be filed.
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-11']))->assertOk()
            ->assertSee('This period is not over yet');
        // Quarterly view renders, with the IFF months of the quarter.
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-07', 'frequency' => 'quarterly']))->assertOk()
            ->assertSee('IFF')->assertSee('PMT-06');
    }

    public function test_marking_a_return_filed_keeps_the_date_arn_and_figures_and_can_be_undone(): void
    {
        $this->issue($this->buyer, '2026-10-05');

        $this->markFiled(['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10', 'arn' => 'aa 2711 2600 1234 5'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $filing = GstReturnFiling::firstOrFail();
        $this->assertSame('AA2711260012345', $filing->arn, 'ARN kept in capitals without spaces');
        $this->assertSame('2026-11-10', $filing->filed_on->toDateString());
        $this->assertFalse($filing->quarterly);
        $this->assertEqualsWithDelta(10000.0, $filing->figures['taxable'], 0.001);
        $this->assertEqualsWithDelta(1800.0, $filing->figures['tax'], 0.001);
        $this->assertDatabaseHas('audit_logs', ['action' => 'gst.return_filed']);

        $page = $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk();
        $page->assertSee('Filed on 10 Nov 2026')->assertSee('AA2711260012345');

        // An invoice added to the period after filing is flagged.
        $this->issue($this->buyer, '2026-10-25', 2000);
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk()
            ->assertSee('Changed after filing: tax was ₹1,800.00, now ₹5,400.00', false);

        $this->actingAs($this->user)->post(route('finance.returns.unfiled', $filing))->assertSessionHas('status');
        $this->assertDatabaseCount('gst_return_filings', 0);
    }

    public function test_the_dashboard_shows_what_is_filed_and_composition_dealers_get_cmp08(): void
    {
        $this->issue($this->buyer, '2026-10-05');
        $this->markFiled(['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertSee('Filed on 10 Nov')->assertSee(route('finance.returns', ['month' => '2026-10']), false)
            ->assertSee('GSTR-3B for October 2026', false);

        // 14 Oct: CMP-08 for July to September is due on the 18th.
        $this->travelTo(Carbon::parse('2026-10-14 11:00:00'));
        $this->company->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertSee('CMP-08 for')->assertDontSee('GSTR-3B for September 2026');
    }

    public function test_late_issued_invoices_and_old_gst_slabs_are_flagged_before_filing(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 11:00:00'));
        $this->issue($this->buyer, '2026-10-05');
        $this->actingAs($this->user)->from(route('finance.returns', ['month' => '2026-09']))->post(route('finance.returns.filed'),
            ['return_type' => 'gstr1', 'month' => '2026-09', 'filed_on' => '2026-10-11'])->assertSessionHasNoErrors();
        // Dated in September, issued in November: after September's GSTR-1
        // was filed and recorded here.
        $this->travelTo(Carbon::parse('2026-11-05 11:05:00'));
        $late = $this->issue($this->buyer, '2026-09-28', 1000, 12);

        // October's GSTR-1 (due 11 Nov) was still open when it was issued, so
        // it is reported there, with its own September date.
        $this->travelTo(Carbon::parse('2026-11-06 11:00:00'));
        $page = $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk();
        $page->assertSee('1 document issued after an earlier GSTR-1 was filed', false)->assertSee($late->invoice_number);
        $this->travelTo(Carbon::parse('2026-12-02 11:00:00'));
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-11']))->assertOk()
            ->assertDontSee('1 document issued after an earlier GSTR-1 was filed', false);

        // Once November's GSTR-1 is filed, December does not repeat it.
        $this->actingAs($this->user)->from(route('finance.returns', ['month' => '2026-11']))->post(route('finance.returns.filed'),
            ['return_type' => 'gstr1', 'month' => '2026-11', 'filed_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2027-01-05 11:00:00'));
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-12']))->assertOk()
            ->assertDontSee('issued after an earlier GSTR-1 was filed', false);

        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-09']))->assertOk()
            ->assertSee('12% or 28% GST on 1 invoice');
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk()
            ->assertDontSee('12% or 28% GST');
    }

    public function test_goods_shipped_to_another_state_with_the_buyers_place_of_supply_are_flagged(): void
    {
        $gj = State::factory()->create(['gst_code' => '24', 'name' => 'Gujarat']);
        $shipped = $this->issue($this->buyer, '2026-10-06');
        $shipped->forceFill(['ship_to_state_id' => $gj->id, 'ship_to_city' => 'Surat'])->save();
        // Services billed with a ship-to elsewhere are not goods movement.
        $service = $this->issue($this->buyer, '2026-10-07', 1000, 18, '998719');
        $service->forceFill(['ship_to_state_id' => $gj->id])->save();
        // Ship-to in the buyer's own state: nothing to check.
        $local = $this->issue($this->buyer, '2026-10-08');
        $local->forceFill(['ship_to_state_id' => $this->mh->id])->save();

        $page = $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-10']))->assertOk();
        $page->assertSee('Goods shipped to another state on 1 invoice')->assertSee($shipped->invoice_number)
            ->assertSee('Section 10(1)(b)');
    }

    public function test_cancelling_an_invoice_already_in_a_filed_gstr1_warns_and_is_flagged_next_month(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 11:00:00'));
        $inv = $this->issue($this->buyer, '2026-10-05');
        // Before October's GSTR-1 is due or filed: no warning.
        $this->assertNull($inv->gstr1CancelWarning());

        $this->travelTo(Carbon::parse('2026-11-12 11:00:00'));
        $this->markFiled(['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $warning = $inv->fresh()->gstr1CancelWarning();
        $this->assertStringContainsString('was filed on 10 Nov 2026 with this invoice in it', $warning);
        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee('with this invoice in it');

        // It is a warning, not a block: the cancel goes through.
        $this->actingAs($this->user)->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Order called off'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $inv->fresh()->status);

        $this->travelTo(Carbon::parse('2026-12-05 11:00:00'));
        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-11']))->assertOk()
            ->assertSee('1 invoice was cancelled after being filed')->assertSee($inv->invoice_number);
    }

    public function test_a_filing_record_is_validated(): void
    {
        $this->markFiled(['return_type' => 'gstr3b', 'month' => '2026-10', 'filed_on' => '2026-11-25'])
            ->assertSessionHasErrors('filed_on');  // future
        $this->markFiled(['return_type' => 'gstr3b', 'month' => '2026-10', 'filed_on' => '2026-10-31'])
            ->assertSessionHasErrors('filed_on');  // before the period ended
        $this->markFiled(['return_type' => 'gstr3b', 'month' => '2026-10', 'filed_on' => '2026-11-15', 'arn' => 'AB12'])
            ->assertSessionHasErrors('arn');
        $this->markFiled(['return_type' => 'gstr7', 'month' => '2026-10', 'filed_on' => '2026-11-15'])
            ->assertSessionHasErrors('return_type');
        $this->assertDatabaseCount('gst_return_filings', 0);

        // Quarterly GSTR-1 is one record for the quarter; GSTR-9 for the year.
        $this->markFiled(['return_type' => 'gstr1', 'month' => '2026-07', 'frequency' => 'quarterly', 'filed_on' => '2026-10-13'])
            ->assertSessionHasNoErrors();
        $this->markFiled(['return_type' => 'gstr9', 'month' => '2025-04', 'filed_on' => '2026-11-15'])->assertSessionHasNoErrors();
        $this->assertSame([['gstr1', '2026-07-01', true], ['gstr9', '2025-04-01', false]],
            GstReturnFiling::orderBy('id')->get()->map(fn ($f) => [$f->return_type, $f->period_start->toDateString(), $f->quarterly])->all());
    }

    public function test_billing_staff_and_other_businesses_cannot_reach_the_filings(): void
    {
        $this->markFiled(['return_type' => 'gstr3b', 'month' => '2026-10', 'filed_on' => '2026-11-15'])->assertSessionHasNoErrors();
        $filing = GstReturnFiling::firstOrFail();

        $staff = User::factory()->create();
        CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $staff->id, 'email' => $staff->email, 'role' => 'staff', 'token' => 'tok-1', 'accepted_at' => now()]);
        $staff->forceFill(['active_company_id' => $this->company->id])->save();
        $this->assertNotSame(200, $this->actingAs($staff)->get(route('finance.returns'))->status());
        $this->actingAs($staff)->post(route('finance.returns.unfiled', $filing));
        $this->assertDatabaseCount('gst_return_filings', 1);

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('finance.returns.unfiled', $filing))->assertForbidden();
        $this->assertDatabaseCount('gst_return_filings', 1);
    }

    public function test_iff_carries_only_b2b_and_a_quarterly_file_leaves_out_months_already_filed_through_iff(): void
    {
        $july = $this->issue($this->buyer, '2026-07-10');
        $this->issue($this->walkIn, '2026-07-12', 500);
        $aug = $this->issue($this->outstation, '2026-08-05');

        $iff = json_decode($this->actingAs($this->user)->get(route('finance.gstr1.export.json', ['month' => '2026-07', 'iff' => 1]))
            ->assertOk()->streamedContent(), true);
        $this->assertSame([$july->invoice_number], array_column($iff['b2b'][0]['inv'], 'inum'));
        $this->assertArrayNotHasKey('b2cs', $iff);
        $this->assertArrayNotHasKey('hsn', $iff);
        $this->assertArrayNotHasKey('doc_issue', $iff);

        $this->markFiled(['return_type' => 'iff', 'month' => '2026-07', 'filed_on' => '2026-08-13'])->assertSessionHasNoErrors();
        $quarter = json_decode($this->actingAs($this->user)->get(route('finance.gstr1.export.json', ['month' => '2026-07', 'frequency' => 'quarterly']))
            ->assertOk()->streamedContent(), true);
        $numbers = collect($quarter['b2b'])->flatMap(fn ($c) => array_column($c['inv'], 'inum'))->all();
        $this->assertSame([$aug->invoice_number], $numbers, 'July went through IFF, so only August is in the quarterly B2B');
        $this->assertArrayHasKey('b2cs', $quarter, 'B2C stays in the quarterly return');

        $this->actingAs($this->user)->get(route('finance.gstr1', ['month' => '2026-07', 'frequency' => 'quarterly']))->assertOk()
            ->assertSee('IFF is marked filed for July');
    }

    public function test_composition_dealers_get_cmp08_instead_of_gstr1_and_gstr3b(): void
    {
        $this->company->forceFill(['composition_dealer' => true, 'composition_scheme' => 'trader'])->save();
        $this->issue($this->buyer, '2026-07-10', 1000, 18, '8544', 100);   // 1,00,000 taxable goods
        $this->issue($this->walkIn, '2026-08-10', 1000, 0, '1006', 20);    // 20,000 exempt goods (0%)

        $this->actingAs($this->user)->get(route('finance.gstr1', ['month' => '2026-07']))->assertRedirect(route('finance.returns', ['month' => '2026-07']));
        $this->actingAs($this->user)->get(route('finance.gstr3b', ['month' => '2026-07']))->assertRedirect(route('finance.returns', ['month' => '2026-07']));
        $this->actingAs($this->user)->get(route('finance.gstr1.export.json', ['month' => '2026-07']))->assertRedirect();

        $q = app(CompositionReturns::class)->cmp08($this->company->fresh(), ReturnPeriod::for(Carbon::create(2026, 8, 1), true));
        $this->assertEqualsWithDelta(100000.0, $q['taxable_turnover'], 0.001);
        $this->assertEqualsWithDelta(20000.0, $q['exempt_turnover'], 0.001);
        // Trader: 1% of taxable turnover, half central and half state (Rule 7).
        $this->assertEqualsWithDelta(500.0, $q['payable']['cgst'], 0.001);
        $this->assertEqualsWithDelta(500.0, $q['payable']['sgst'], 0.001);
        $this->assertSame('2026-10-18', $q['due']->toDateString());

        // Restaurant: 5% of all turnover, exempt included.
        $this->company->forceFill(['composition_scheme' => 'restaurant'])->save();
        $q = app(CompositionReturns::class)->cmp08($this->company->fresh(), ReturnPeriod::for(Carbon::create(2026, 7, 1), true));
        $this->assertEqualsWithDelta(3000.0, $q['payable']['cgst'], 0.001);
        // Services under Section 10(2A): 6% of taxable turnover.
        $this->company->forceFill(['composition_scheme' => 'services'])->save();
        $q = app(CompositionReturns::class)->cmp08($this->company->fresh(), ReturnPeriod::for(Carbon::create(2026, 7, 1), true));
        $this->assertEqualsWithDelta(3000.0, $q['payable']['sgst'], 0.001);

        $this->actingAs($this->user)->get(route('finance.returns', ['month' => '2026-07']))->assertOk()
            ->assertSee('CMP-08')->assertDontSee('Download JSON');
        $this->actingAs($this->user)->get(route('finance.returns.annual', ['fy' => 2026]))->assertOk()->assertSee('GSTR-4');

        $g4 = app(CompositionReturns::class)->gstr4($this->company->fresh(), 2026);
        $this->assertSame('2027-06-30', $g4['due']->toDateString());
    }

    public function test_the_composition_category_is_saved_from_company_settings(): void
    {
        $this->actingAs($this->user)->get(route('companies.edit', $this->company))->assertOk()->assertSee('composition_scheme', false);
        $this->company->forceFill(['composition_dealer' => true])->save();
        $this->actingAs($this->user)->patch(route('company.update'), array_merge($this->companyForm(), [
            'composition_dealer' => '1', 'composition_scheme' => 'manufacturer',
        ]));
        $this->assertSame('manufacturer', $this->company->fresh()->composition_scheme);

        $this->actingAs($this->user)->patch(route('company.update'), array_merge($this->companyForm(), [
            'composition_dealer' => '1', 'composition_scheme' => 'bakery',
        ]))->assertSessionHasErrors('composition_scheme');
    }

    private function companyForm(): array
    {
        $c = $this->company->fresh();

        return [
            'name' => $c->name, 'gstin' => $c->gstin, 'state_id' => $c->state_id, 'address_line1' => $c->address_line1 ?: 'Shop 4',
            'city' => $c->city ?: 'Pune', 'postal_code' => $c->postal_code ?: '411030', 'email' => $c->email ?: 'a@b.test',
            'phone' => $c->phone ?: '9822012345', 'invoice_prefix' => $c->invoice_prefix ?: 'INV', 'country' => 'India', 'default_currency' => 'INR', 'invoice_number_padding' => 4,
        ];
    }

    public function test_gstr9_agrees_with_the_years_gstr1_and_gstr3b(): void
    {
        $this->travelTo(Carbon::parse('2027-05-10 11:00:00'));
        $this->issue($this->buyer, '2026-05-10');                        // B2B intra 10,000 / 900 + 900
        $this->issue($this->outstation, '2026-09-10', 2000);              // B2B inter 20,000 / 3,600
        $this->issue($this->walkIn, '2026-12-10', 500);                   // B2C 5,000 / 450 + 450
        $this->issue($this->walkIn, '2027-02-10', 100, 0, '1006');        // nil 1,000

        $y = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertEqualsWithDelta(5000.0, $y['t4']['A']['taxable'], 0.001);
        $this->assertEqualsWithDelta(30000.0, $y['t4']['B']['taxable'], 0.001);
        $this->assertEqualsWithDelta(3600.0, $y['t4']['B']['igst'], 0.001);
        $this->assertEqualsWithDelta(1350.0, $y['t4']['N']['cgst'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $y['t5']['E'], 0.001);
        $this->assertEqualsWithDelta(36000.0, $y['turnover'], 0.001, '5O: taxable 35,000 plus nil 1,000');

        // Table 9 tax payable is the year's output tax, the sum of the 3B returns.
        foreach (['igst' => 3600.0, 'cgst' => 1350.0, 'sgst' => 1350.0] as $h => $v) {
            $this->assertEqualsWithDelta($v, $y['t9']['payable'][$h], 0.001, "9 {$h}");
            $this->assertEqualsWithDelta($y['t4']['N'][$h], $y['t9']['payable'][$h], 0.001);
        }
        $this->assertSame('2027-12-31', $y['due']->toDateString());

        $this->actingAs($this->user)->get(route('finance.returns.annual', ['fy' => 2026]))->assertOk()
            ->assertSee('GSTR-9')->assertSee('Table 4')->assertSee('31 Dec 2027');
    }

    public function test_b2cl_limit_and_hsn_codes_follow_the_portal(): void
    {
        // ₹2.5 lakh before 1 August 2024, ₹1 lakh from then.
        $this->assertSame(250000, Gstr1Builder::b2clLimit('2024-07-31'));
        $this->assertSame(100000, Gstr1Builder::b2clLimit('2024-08-01'));
        $this->assertSame('85444999', Gstr1Builder::hsnCode(' 8544.49 99 '));
        $this->assertSame('9983-AB', Gstr1Builder::hsnCode('9983-AB'), 'a code with letters is left as typed');

        // An inter-state sale to an unregistered buyer of ₹1.5 lakh is B2CL now.
        $this->issue(Customer::factory()->create(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $this->ka->id, 'gstin' => null]),
            '2026-10-10', 15000);
        $g = app(Gstr1Builder::class)->build($this->company->fresh(), Carbon::create(2026, 10, 1), Carbon::create(2026, 10, 31)->endOfDay());
        $this->assertCount(1, $g['b2cl']);
        $this->assertCount(0, $g['b2cs']);
    }

    public function test_rule_37_reverses_in_the_tax_period_after_the_180th_day(): void
    {
        $bill = new PurchaseBill(['bill_date' => '2026-04-08']);
        // Day 180 is 5 Oct 2026: reverse in the November return, or the
        // January quarter for a quarterly filer.
        $this->assertSame('2026-11-01', $bill->rule37ReversalOn()->toDateString());
        $this->assertSame('2027-01-01', $bill->rule37ReversalOn(true)->toDateString());
    }
}
