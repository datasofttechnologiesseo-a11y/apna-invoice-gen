<?php

namespace Tests\Feature\ScanMoney;

use App\Models\Payment;
use App\Services\EwayBillJson;
use App\Services\GstAnnualReturn;
use App\Services\Gstr3bBuilder;
use App\Services\TallyExport;
use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Dec2026\Purchases\PurchasesAuditCase;

/** Scan Dec 2026: Tally, e-way bill, GSTR-9. Each test asserts the CORRECT figure. */
class ScanExportsTest extends PurchasesAuditCase
{
    private function item(array $x = []): array
    {
        return $x + ['description' => 'Steel', 'hsn_sac' => '73269099', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10000, 'gst_rate' => 18];
    }

    /** 11,800 settled: 10,800 in the bank, 1,000 TDS. The party is credited 11,800. */
    public function test_tally_receipt_with_tds_credits_the_party_with_the_gross_only(): void
    {
        $inv = $this->sell('2026-10-05 10:00', [$this->item()]);
        $this->actingAs($this->user)->post(route('invoices.payments', $inv), ['amount' => 11800, 'tds_amount' => 1000, 'method' => 'neft', 'received_at' => '2026-10-05'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(10800.0, Payment::firstOrFail()->netReceived(), 0.01);
        $xml = simplexml_load_string(app(TallyExport::class)->build($this->company, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')));
        $got = [];
        foreach ($xml->xpath('//VOUCHER[@VCHTYPE="Receipt"]/ALLLEDGERENTRIES.LIST') as $e) {
            $got[(string) $e->LEDGERNAME] = (float) $e->AMOUNT;
        }
        $this->assertEqualsWithDelta(11800.0, $got['Raj Traders'], 0.01);
        $this->assertEqualsWithDelta(-10800.0, $got['Bank Account'], 0.01);
        $this->assertEqualsWithDelta(-1000.0, $got['TDS Receivable'], 0.01);
    }

    /** Coal: 20,000 at 5% with Rs 400 a tonne cess on 10 t = 4,000. */
    public function test_eway_bill_carries_compensation_cess(): void
    {
        $inv = $this->sell('2026-10-05 10:00', [$this->item(['hsn_sac' => '27011920', 'quantity' => 10, 'rate' => 2000, 'gst_rate' => 5, 'tax_category' => 'taxable', 'cess_rate' => 0, 'cess_per_unit' => 400])]);
        $this->assertEqualsWithDelta(25000.0, (float) $inv->grand_total, 0.01);
        $b = app(EwayBillJson::class)->build($inv);
        $this->assertEqualsWithDelta(400.0, $b['itemList'][0]['cessNonAdvol'], 0.01);
        $this->assertEqualsWithDelta(4000.0, $b['TotNonAdvolVal'], 0.01);
        $this->assertEqualsWithDelta(0.0, $b['OthValue'], 0.01);
    }

    /** October invoice filed, cancelled in November, amended to nil there: the year is nil, not minus one invoice. */
    public function test_gstr9_does_not_take_a_cancelled_and_amended_invoice_off_twice(): void
    {
        $inv = $this->sell('2026-10-05 10:00', [$this->item()]);
        $this->at('2026-11-12 10:00');
        $this->actingAs($this->user)->post(route('finance.returns.filed'), ['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Order dropped'])->assertSessionHasNoErrors();
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'nil' => 1, 'reason' => 'Order dropped'])->assertSessionHasNoErrors();
        $this->at('2027-04-05 10:00');
        $r = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertEqualsWithDelta(0.0, $r['t9']['payable']['cgst'], 0.01, 'Table 9 tax payable for the year');
        $this->assertEqualsWithDelta(0.0, array_sum(array_column($r['hsn'], 'taxable')), 0.01, 'Table 17');
    }

    /** Place of supply amended from Maharashtra to another state in November: CGST/SGST 900 each go negative and must reach December. */
    public function test_negative_tax_from_an_amendment_is_carried_to_the_next_month(): void
    {
        $ka = \App\Models\State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $inv = $this->sell('2026-10-05 10:00', [$this->item()]);
        $this->at('2026-11-12 10:00');
        $this->actingAs($this->user)->post(route('finance.returns.filed'), ['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'pos_state_id' => $ka->id, 'reason' => 'Wrong branch'])->assertSessionHasNoErrors();
        $this->sell('2026-12-05 10:00', [$this->item()]);
        $b = fn ($ym) => app(Gstr3bBuilder::class)->build($this->company->fresh(), Carbon::parse("$ym-01"), Carbon::parse("$ym-01")->endOfMonth());
        $this->assertEqualsWithDelta(-900.0, $b('2026-11')['negative_carry_out']['cgst'], 0.01);
        $this->assertEqualsWithDelta(0.0, $b('2026-12')['netCash']['total'], 0.01);
    }
}
