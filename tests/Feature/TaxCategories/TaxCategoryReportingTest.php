<?php

namespace Tests\Feature\TaxCategories;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\GstAnnualReturn;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Services\Gstr3bBuilder;
use App\Support\ReturnPeriod;
use App\Support\TaxCategory;
use Illuminate\Support\Carbon;

/**
 * Nil rated, exempt and non-GST lines: forced to no tax, and reported apart
 * in GSTR-1 Table 8 (build and JSON), GSTR-3B 3.1(c) / 3.1(e) and GSTR-9
 * Table 5. Figures worked by hand.
 */
class TaxCategoryReportingTest extends TaxCategoryTestCase
{
    public function test_an_exempt_line_charges_no_gst_whatever_rate_was_sent(): void
    {
        $inv = $this->issue($this->registered, [
            $this->line(1000, 18, 'exempt', ['description' => 'Fresh vegetables']),
            $this->line(1000, 18, 'taxable', ['description' => 'Switchboard', 'hsn_sac' => '85371000']),
        ]);

        $exempt = $inv->items->firstWhere('description', 'Fresh vegetables');
        $this->assertSame('exempt', $exempt->tax_category);
        $this->assertEqualsWithDelta(0.0, (float) $exempt->gst_rate, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $exempt->cgst_amount + (float) $exempt->sgst_amount + (float) $exempt->igst_amount, 0.001);
        $this->assertEqualsWithDelta(1000.0, (float) $exempt->total, 0.001);
        // 1,000 @ 18% within the state: 90 + 90.
        $this->assertEqualsWithDelta(180.0, (float) $inv->total_tax, 0.001);
        $this->assertEqualsWithDelta(2180.0, (float) $inv->grand_total, 0.001);
        $this->assertSame('Tax Invoice', $inv->documentTitle());

        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee('Exempt');
    }

    public function test_a_taxable_line_at_zero_percent_is_saved_as_nil_rated(): void
    {
        $inv = $this->issue($this->walkIn, [$this->line(500, 0)]);

        $this->assertSame('nil', $inv->items->first()->tax_category);
        // Rule 49: only nil rated / exempt lines, no tax: a bill of supply.
        $this->assertSame('Bill of Supply', $inv->documentTitle());
    }

    public function test_an_older_zero_percent_line_without_a_category_is_read_as_nil(): void
    {
        $item = new InvoiceItem(['gst_rate' => 0, 'tax_category' => 'taxable']);
        $this->assertSame('nil', $item->taxCategory());
        $this->assertSame('exempt', TaxCategory::effective('exempt', 0));
        $this->assertSame('taxable', TaxCategory::effective(null, 18));
    }

    public function test_table_8_and_gstr_3b_split_nil_exempt_and_non_gst(): void
    {
        // Registered, same state: nil 500, exempt 300, taxable 1,000 @ 18%.
        $this->issue($this->registered, [
            $this->line(500, 0, 'nil', ['description' => 'Rice loose']),
            $this->line(300, 0, 'exempt', ['description' => 'Milk']),
            $this->line(1000, 18, 'taxable', ['description' => 'Switchboard', 'hsn_sac' => '85371000']),
        ]);
        // Walk-in, same state: non-GST 200 (petrol).
        $this->issue($this->walkIn, [$this->line(200, 0, 'non_gst', ['description' => 'Petrol', 'hsn_sac' => '27101241', 'unit' => 'LTR'])]);
        // Unregistered, other state: exempt 400.
        $this->issue($this->outstation, [$this->line(400, 0, 'exempt', ['description' => 'Books', 'hsn_sac' => '49011010', 'unit' => 'NOS'])]);

        [$from, $to] = $this->december();
        $g1 = app(Gstr1Builder::class)->build($this->company, $from, $to);
        $rows = collect($g1['exemp'])->keyBy('description');

        $intraReg = $rows['Intra-State supplies to registered persons'];
        $this->assertEqualsWithDelta(500.0, $intraReg['nil'], 0.001);
        $this->assertEqualsWithDelta(300.0, $intraReg['exempt'], 0.001);
        $this->assertEqualsWithDelta(0.0, $intraReg['non_gst'], 0.001);
        $intraUnreg = $rows['Intra-State supplies to unregistered persons'];
        $this->assertEqualsWithDelta(200.0, $intraUnreg['non_gst'], 0.001);
        $this->assertEqualsWithDelta(0.0, $intraUnreg['nil'], 0.001);
        $interUnreg = $rows['Inter-State supplies to unregistered persons'];
        $this->assertEqualsWithDelta(400.0, $interUnreg['exempt'], 0.001);
        $this->assertEqualsWithDelta(0.0, $interUnreg['nil'], 0.001);

        // 3.1(c) = nil 500 + exempt 300 + 400 = 1,200; of which exempt 700. 3.1(e) = 200.
        $this->assertEqualsWithDelta(1200.0, $g1['summary']['nil'], 0.001);
        $this->assertEqualsWithDelta(700.0, $g1['summary']['exempt'], 0.001);
        $this->assertEqualsWithDelta(200.0, $g1['summary']['non_gst'], 0.001);
        $this->assertEqualsWithDelta(1000.0, $g1['summary']['taxable'], 0.001);
        $this->assertEqualsWithDelta(90.0, $g1['summary']['cgst'], 0.001);
        // Table 8 in all: 500 + 300 + 200 + 400.
        $this->assertEqualsWithDelta(1400.0, $g1['tables']['exemp']['taxable'], 0.001);
        $this->assertSame(3, $g1['tables']['exemp']['records']);
        // No 0% line reaches B2B or B2CS.
        $this->assertCount(1, $g1['b2b']);
        $this->assertSame([], $g1['b2cs']);

        // The portal JSON's nil section.
        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for($from), $g1);
        $nil = collect($json['nil']['inv'])->keyBy('sply_ty');
        $this->assertSame(['sply_ty' => 'INTRAB2B', 'expt_amt' => 300.0, 'nil_amt' => 500.0, 'ngsup_amt' => 0.0], $nil['INTRAB2B']);
        $this->assertSame(200.0, $nil['INTRAB2C']['ngsup_amt']);
        $this->assertSame(400.0, $nil['INTRB2C']['expt_amt']);

        // GSTR-3B.
        $g3b = app(Gstr3bBuilder::class)->build($this->company, $from, $to);
        $this->assertEqualsWithDelta(1200.0, $g3b['outward_nil'], 0.001);
        $this->assertEqualsWithDelta(200.0, $g3b['outward_non_gst'], 0.001);
        $this->actingAs($this->user)->get(route('finance.gstr3b', ['month' => '2026-12']))->assertOk()
            ->assertSee('Non-GST outward supplies');

        // GSTR-9 Table 5: D exempt, E nil, F non-GST.
        $g9 = app(GstAnnualReturn::class)->gstr9($this->company, 2026);
        $this->assertEqualsWithDelta(700.0, $g9['t5']['D'], 0.001);
        $this->assertEqualsWithDelta(500.0, $g9['t5']['E'], 0.001);
        $this->assertEqualsWithDelta(200.0, $g9['t5']['F'], 0.001);
    }

    public function test_a_credit_note_on_an_exempt_invoice_comes_off_exempt_not_nil(): void
    {
        $inv = $this->issue($this->outstation, [$this->line(400, 0, 'exempt', ['description' => 'Books', 'hsn_sac' => '49011010', 'unit' => 'NOS'])]);
        \App\Models\CreditNote::create([
            'company_id' => $this->company->id, 'user_id' => $this->user->id, 'invoice_id' => $inv->id,
            'credit_note_number' => 'CRN-0001', 'credit_note_date' => '2026-12-15', 'reason' => 'price_reduction',
            'taxable_value' => 100, 'total_cgst' => 0, 'total_sgst' => 0, 'total_igst' => 0, 'amount' => 100,
        ]);

        [$from, $to] = $this->december();
        $g1 = app(Gstr1Builder::class)->build($this->company, $from, $to);
        $inter = collect($g1['exemp'])->firstWhere('description', 'Inter-State supplies to unregistered persons');
        // 400 exempt less the 100 credited.
        $this->assertEqualsWithDelta(300.0, $inter['exempt'], 0.001);
        $this->assertEqualsWithDelta(0.0, $inter['nil'], 0.001);
        $this->assertEqualsWithDelta(300.0, $g1['summary']['nil'], 0.001);
        $this->assertEqualsWithDelta(300.0, $g1['summary']['exempt'], 0.001);
    }

    public function test_the_retired_slab_warning_is_on_the_form_and_soft(): void
    {
        $this->actingAs($this->user)->get(route('invoices.create'))->assertOk()
            ->assertSee('Since 22 Sep 2025 most goods moved from 12% to 5% and from 28% to 18% or 40%.', false)
            ->assertSee('retiredSlab(item)', false);

        // A 12% line still saves: a warning, never a block.
        $inv = $this->issue($this->registered, [$this->line(1000, 12, 'taxable', ['hsn_sac' => '85371000'])]);
        $this->assertEqualsWithDelta(120.0, (float) $inv->total_tax, 0.001);
    }

    public function test_an_item_carries_its_tax_type_and_cess_to_the_invoice_form(): void
    {
        $this->actingAs($this->user)->post(route('products.store'), [
            'name' => 'Pan masala 10 g', 'kind' => 'goods', 'hsn_sac' => '21069020', 'unit' => 'NOS',
            'rate' => 10, 'gst_rate' => 28, 'tax_category' => 'taxable', 'cess_rate' => 60,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('products.store'), [
            'name' => 'Fresh milk', 'kind' => 'goods', 'hsn_sac' => '04011000', 'unit' => 'LTR',
            'rate' => 60, 'gst_rate' => 0, 'tax_category' => 'exempt',
        ])->assertSessionHasNoErrors();

        $found = collect($this->actingAs($this->user)->getJson(route('products.search', ['q' => '']))->assertOk()->json())->keyBy('name');
        $this->assertSame('exempt', $found['Fresh milk']['tax_category']);
        $this->assertEqualsWithDelta(60.0, $found['Pan masala 10 g']['cess_rate'], 0.001);
        $this->assertSame('taxable', $found['Pan masala 10 g']['tax_category']);
    }
}
