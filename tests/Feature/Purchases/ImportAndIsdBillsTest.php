<?php

namespace Tests\Feature\Purchases;

use App\Models\Expense;
use App\Models\PurchaseBill;
use App\Models\Vendor;
use App\Services\GstAnnualReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Purchases\Concerns\BuildsPurchaseBooks;
use Tests\TestCase;

/**
 * Imports and ISD invoices in GSTR-3B Table 4(A), worked by hand. A
 * Maharashtra dealer; today 20 Nov 2026.
 *
 *  Import of goods, BOE 1234567 of 3 Nov, INNSA1: 100,000, IGST 18% = 18,000
 *    -> 4(A)(1). IGST is paid at customs, so the supplier is owed 100,000.
 *  Import of services, 6 Nov: 10,000, IGST 1,800 under reverse charge
 *    (s.5(3) IGST Act) -> liability 3.1(d), credit 4(A)(2), not 4(A)(3).
 *  ISD invoice from our own head office, 7 Nov: 20,000, CGST 1,800 +
 *    SGST 1,800 -> 4(A)(4). Nothing is owed to anyone.
 */
class ImportAndIsdBillsTest extends TestCase
{
    use BuildsPurchaseBooks;
    use RefreshDatabase;

    private Vendor $abroad;
    private Vendor $headOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooks();
        $this->abroad = $this->vendor($this->foreign, null, 'Shenzhen Steel Co');
        $this->headOffice = $this->vendor($this->mh, '27ABCDE1234F2Z9', 'Our head office (ISD)');
    }

    private function importGoods(array $extra = []): PurchaseBill
    {
        return $this->bill($this->abroad, array_merge([
            'bill_number' => 'SZ-2026-88', 'bill_date' => '2026-11-03', 'bill_type' => 'import_goods',
            'bill_of_entry_number' => '1234567', 'bill_of_entry_date' => '2026-11-03', 'port_code' => 'innsa1',
            'items' => [['description' => 'HR coils', 'hsn_sac' => '7208', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 100000, 'gst_rate' => 18]],
        ], $extra));
    }

    public function test_import_of_goods_goes_to_4a1_and_owes_the_value_only(): void
    {
        $bill = $this->importGoods();

        $this->assertSame('import_goods', $bill->bill_type);
        $this->assertSame('INNSA1', $bill->port_code);
        $this->assertSame('1234567', $bill->bill_of_entry_number);
        $this->assertSame(18000.0, (float) $bill->total_igst);
        $this->assertSame(0.0, (float) $bill->total_cgst);
        $this->assertFalse((bool) $bill->reverse_charge);
        $this->assertSame(100000.0, (float) $bill->grand_total);
        $this->assertSame(100000.0, (float) $bill->balance);

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(18000.0, $r['itc_import_goods']['igst']);
        $this->assertSame(0.0, $r['itc_other']['igst']);
        $this->assertSame(0.0, $r['itc_rcm']['igst']);
        // No GSTIN by nature: not flagged as a no-GSTIN credit risk.
        $this->assertSame(0.0, $r['itc_no_gstin']);
        $this->assertSame(0.0, $r['rcm_inward']['igst']);
        $this->assertSame(18000.0, $r['itc']['igst']);

        $g9 = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertSame(18000.0, (float) $g9['itc']['E']['igst']);
        $this->assertSame(18000.0, (float) $g9['itc']['A']['igst']);

        $this->actingAs($this->user)->get(route('purchases.show', $bill))->assertOk()->assertSee('1234567')->assertSee('INNSA1');
    }

    public function test_import_of_goods_needs_the_bill_of_entry(): void
    {
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'vendor_id' => $this->abroad->id, 'bill_number' => 'SZ-1', 'bill_date' => '2026-11-03', 'bill_type' => 'import_goods',
            'itc_eligible' => 1, 'port_code' => 'IN-1',
            'items' => [['description' => 'HR coils', 'hsn_sac' => '7208', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasErrors(['bill_of_entry_number', 'bill_of_entry_date', 'port_code']);
        $this->assertSame(0, PurchaseBill::count());
    }

    public function test_import_of_services_is_reverse_charge_in_4a2(): void
    {
        $bill = $this->bill($this->abroad, [
            'bill_number' => 'AWS-11', 'bill_date' => '2026-11-06', 'bill_type' => 'import_services',
            'items' => [['description' => 'Cloud hosting', 'hsn_sac' => '998315', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10000, 'gst_rate' => 18]],
        ]);
        $this->assertTrue((bool) $bill->reverse_charge);
        $this->assertSame(1800.0, (float) $bill->total_igst);
        $this->assertSame(10000.0, (float) $bill->grand_total);

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(1800.0, $r['rcm_inward']['igst']);
        $this->assertSame(1800.0, $r['itc_import_services']['igst']);
        $this->assertSame(0.0, $r['itc_rcm']['igst']);
        $this->assertSame(0.0, $r['itc_other']['igst']);
        // Paid in cash under 3.1(d); the credit is taken in the same return.
        $this->assertSame(1800.0, $r['netCash']['igst']);
        $this->assertSame(1800.0, $r['itc']['igst']);

        $g9 = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertSame(1800.0, (float) $g9['itc']['F']['igst']);
    }

    public function test_isd_invoice_goes_to_4a4_and_owes_nothing(): void
    {
        $bill = $this->bill($this->headOffice, [
            'bill_number' => 'ISD/26/7', 'bill_date' => '2026-11-07', 'bill_type' => 'isd',
            'items' => [['description' => 'Common credit distributed', 'hsn_sac' => '998599', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 20000, 'gst_rate' => 18]],
        ]);
        $this->assertSame(1800.0, (float) $bill->total_cgst);
        $this->assertSame(1800.0, (float) $bill->total_sgst);
        $this->assertSame(0.0, (float) $bill->grand_total);
        $this->assertSame(0.0, (float) $bill->balance);
        $this->assertSame('paid', $bill->status);
        // Not a purchase: no cost in the P&L, only the credit.
        $mirror = Expense::where('purchase_bill_id', $bill->id)->sole();
        $this->assertSame(0.0, (float) $mirror->amount);

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(1800.0, $r['itc_isd']['cgst']);
        $this->assertSame(1800.0, $r['itc_isd']['sgst']);
        $this->assertSame(0.0, $r['itc_other']['cgst']);
        $this->assertSame(3600.0, $r['itc']['total']);

        $g9 = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertSame(1800.0, (float) $g9['itc']['G']['cgst']);
    }

    /**
     * Rule 37 is about paying the supplier within 180 days; an import's
     * credit rests on the bill of entry and duty paid at customs. Two bills
     * of 10 Apr 2026 left unpaid: day 180 is 7 Oct, so the reversal is in the
     * return for November. November reverses only the
     * Karnataka supplier's IGST of 1,800, not the import's 18,000.
     */
    public function test_rule_37_does_not_reverse_imports(): void
    {
        $this->importGoods(['bill_date' => '2026-04-10', 'bill_of_entry_date' => '2026-04-10']);
        $ka = $this->vendor($this->ka, '29VWXYZ1234A1Z2', 'Mysore Motors');
        $regular = $this->bill($ka, ['bill_number' => 'MM-1', 'bill_date' => '2026-04-10']);
        $this->assertSame('regular', $regular->bill_type);

        $r37 = app(\App\Services\Gstr3bBuilder::class)->rule37($this->company->fresh(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());
        $this->assertSame(1800.0, $r37['reversed']['igst']);
        $this->assertSame(1, $r37['bills']);
    }

    public function test_existing_style_bill_without_a_type_is_a_supplier_invoice(): void
    {
        $bill = $this->bill($this->vendor($this->mh, '27PQRST1234U1Z1', 'Mumbai Metals'), ['bill_number' => 'PB-1']);
        $this->assertSame('regular', $bill->bill_type);
        $this->assertTrue($bill->isRegularType());

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(900.0, $r['itc_other']['cgst']);
        $this->assertSame(0.0, $r['itc_import_goods']['igst'] + $r['itc_isd']['cgst']);
    }
}
