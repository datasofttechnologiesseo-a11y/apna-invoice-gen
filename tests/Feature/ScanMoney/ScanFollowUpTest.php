<?php

namespace Tests\Feature\ScanMoney;

use App\Services\GstAnnualReturn;
use App\Services\Gstr1Builder;
use App\Services\Gstr3bBuilder;
use App\Services\ProfitAndLoss;
use App\Services\StockValuation;
use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Dec2026\Purchases\PurchasesAuditCase;

/** Cases next to the Dec 2026 scan fixes, each worked out by hand. */
class ScanFollowUpTest extends PurchasesAuditCase
{
    private function item(array $x = []): array
    {
        return $x + ['description' => 'Steel', 'hsn_sac' => '73269099', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10000, 'gst_rate' => 18];
    }

    private function b3(string $ym): array
    {
        $f = Carbon::parse($ym . '-01');

        return app(Gstr3bBuilder::class)->build($this->company->fresh(), $f->copy(), $f->copy()->endOfMonth());
    }

    private function fileOctober(): void
    {
        $this->at('2026-11-12 10:00');
        $this->actingAs($this->user)->post(route('finance.returns.filed'), ['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
    }

    /** All 1,800 reversed in November. A 2,360 note in December takes 360 off in 4(A)(5), so 360 of the reversal is undone. */
    public function test_a_credit_note_after_the_rule_37_reversal_does_not_cost_its_credit_twice(): void
    {
        $bill = $this->bill('2026-04-05 10:00', 'B1', [$this->item()]);
        $this->at('2026-12-10 10:00');
        $this->actingAs($this->user)->post(route('purchases.notes.store', $bill), ['kind' => 'credit', 'note_number' => 'SN1', 'note_date' => '2026-12-10',
            'reason' => 'rate_difference', 'taxable_value' => 2000])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-11')['itc_reversed']['total'], 0.01);
        $dec = $this->b3('2026-12');
        $this->assertEqualsWithDelta(360.0, $dec['itc_reclaimed']['total'], 0.01);
        $this->assertEqualsWithDelta(0.0, $dec['itc']['total'], 0.01);

        // Paying the other 9,440 brings back the other 1,440.
        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), ['amount' => 9440, 'method' => 'neft', 'paid_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-12')['itc_reclaimed']['total'], 0.01);
    }

    /** October was filed and paid with the invoice in it; November takes 1,800 off, which December uses. */
    public function test_a_nil_amendment_leaves_the_filed_month_alone_and_carries_forward(): void
    {
        $inv = $this->sell('2026-10-05 10:00', [$this->item()]);
        $this->fileOctober();
        $this->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Order dropped'])->assertSessionHasNoErrors();
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'nil' => 1, 'reason' => 'Order dropped'])->assertSessionHasNoErrors();
        $this->sell('2026-12-05 10:00', [$this->item()]);

        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-10')['netCash']['total'], 0.01);
        $this->assertEqualsWithDelta(-900.0, $this->b3('2026-11')['negative_carry_out']['cgst'], 0.01);
        $this->assertEqualsWithDelta(0.0, $this->b3('2026-12')['netCash']['total'], 0.01);
        // The year: December's sale only, in every table.
        $r = app(GstAnnualReturn::class)->gstr9($this->company->fresh(), 2026);
        $this->assertEqualsWithDelta(10000.0, $r['t4']['N']['taxable'], 0.01);
        $this->assertEqualsWithDelta(900.0, $r['t9']['payable']['cgst'], 0.01);
        $this->assertEqualsWithDelta(1800.0, array_sum($r['t9']['cash']), 0.01);
        // One quarter with both in it is nil too.
        $q = app(Gstr1Builder::class)->build($this->company->fresh(), Carbon::parse('2026-10-01'), Carbon::parse('2026-11-30'));
        $this->assertEqualsWithDelta(0.0, $q['summary']['taxable'], 0.01);
    }

    public function test_an_invoice_cancelled_before_its_return_was_filed_is_not_amended(): void
    {
        $inv = $this->sell('2026-10-05 10:00', [$this->item()]);
        $this->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Order dropped'])->assertSessionHasNoErrors();
        $this->fileOctober();
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'nil' => 1, 'reason' => 'Order dropped'])->assertSessionHasErrors('amendment');
    }

    /** Dated 20 March, booked 10 May: the stock report and the P&L both take it in May. */
    public function test_a_late_booked_purchase_enters_the_stock_report_when_booked(): void
    {
        $this->at('2026-03-01 10:00');
        $p = $this->product('Pipe', 200);
        $this->company->forceFill(['books_locked_until' => '2026-03-31'])->save();
        $this->bill('2026-05-10 10:00', 'LATE', [$this->line($p, 100, 100)], ['bill_date' => '2026-03-20']);

        $row = fn ($from, $to) => collect($this->actingAs($this->user)->get(route('reports.show', ['report' => 'stock-summary', 'from' => $from, 'to' => $to]))->assertOk()->viewData('rows'))->first();
        $this->assertEqualsWithDelta(0.0, $row('2026-03-01', '2026-03-31')['closing'], 0.001);
        $may = $row('2026-05-01', '2026-05-31');
        $this->assertEqualsWithDelta(0.0, $may['opening'], 0.001);
        $this->assertEqualsWithDelta(100.0, $may['in'], 0.001);
        $this->assertEqualsWithDelta(10000.0, $may['value'], 0.01);
        $this->assertEqualsWithDelta(10000.0, app(StockValuation::class)->totalAsOn($this->company, '2026-05-31'), 0.01);
        $pl = app(ProfitAndLoss::class)->summary($this->company->fresh(), Carbon::parse('2026-05-01')->startOfDay(), Carbon::parse('2026-05-31')->endOfDay());
        $this->assertEqualsWithDelta(0.0, $pl['netProfit'], 0.01);
    }
}
