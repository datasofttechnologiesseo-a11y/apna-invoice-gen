<?php

namespace Tests\Feature\ScanMoney;

use App\Models\AdvanceAdjustment;
use App\Models\CustomerAdvance;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Gstr1Builder;
use App\Services\Gstr3bBuilder;
use Illuminate\Support\Carbon;
use Tests\Feature\SalesGst\SalesGstTestCase;

/** Scan Dec 2026: advances. Each test asserts the CORRECT figure. */
class ScanAdvancesTest extends SalesGstTestCase
{
    private function advance(string $on, float $amount = 11800, array $over = []): CustomerAdvance
    {
        $this->actingAs($this->user)->post(route('advances.store'), $over + [
            'customer_id' => $this->local->id, 'received_on' => $on, 'amount' => $amount, 'method' => 'neft',
            'supply_kind' => 'services', 'gst_rate' => 18,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return CustomerAdvance::latest('id')->firstOrFail();
    }

    private function refund(CustomerAdvance $a, string $on, float $amount): void
    {
        $this->actingAs($this->user)->post(route('advances.refunds.store', $a), [
            'refunded_on' => $on, 'amount' => $amount, 'method' => 'neft',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function adjust(Invoice $i, CustomerAdvance $a, float $amount)
    {
        return $this->actingAs($this->user)->post(route('invoices.advances.adjust', $i), ['customer_advance_id' => $a->id, 'amount' => $amount]);
    }

    private function b3(string $ym): array
    {
        $from = Carbon::parse($ym . '-01');

        return app(Gstr3bBuilder::class)->build($this->company->fresh(), $from->copy(), $from->copy()->endOfMonth());
    }

    /** 11,800 in October (tax 1,800); 5,900 refunded and 5,900 adjusted in November: 1,800 comes back in all, 900 each. */
    public function test_adjusting_the_rest_after_a_part_refund_takes_back_only_its_own_tax(): void
    {
        $this->at('2026-10-10 10:00');
        $a = $this->advance('2026-10-10');
        $this->at('2026-11-05 10:00');
        $this->refund($a, '2026-11-05', 5900);
        $inv = $this->issue($this->draft($this->local, '2026-11-05', 10000));
        $this->adjust($inv, $a, 5900)->assertSessionHas('status');

        $adj = AdvanceAdjustment::firstOrFail();
        $nov = app(Gstr1Builder::class)->build($this->company, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
        $this->assertEqualsWithDelta(1800.0, $nov['atadj'][0]['cgst'] + $nov['atadj'][0]['sgst'], 0.01, 'Table 11B takes back more tax than the advance carried');
        $this->assertEqualsWithDelta(900.0, (float) $adj->cgst + (float) $adj->sgst, 0.01);
    }

    public function test_an_advance_can_be_adjusted_again_after_an_earlier_adjustment_is_reversed(): void
    {
        $this->at('2026-10-10 10:00');
        $a = $this->advance('2026-10-10');
        $inv = $this->issue($this->draft($this->local, '2026-10-10', 10000));
        $this->adjust($inv, $a, 3000)->assertSessionHas('status');
        $this->adjust($inv, $a, 2000)->assertSessionHas('status');
        $this->actingAs($this->user)->delete(route('payments.destroy', Payment::where('amount', 3000)->firstOrFail()))->assertSessionHas('status');
        $this->adjust($inv, $a, 3000)->assertRedirect()->assertSessionHas('status');
        $this->assertEqualsWithDelta(5000.0, (float) $inv->fresh()->paid_amount, 0.01);
    }

    /** Refunding an advance in a month with no sales leaves 1,800 of negative liability; December's 1,800 must absorb it. */
    public function test_tax_on_a_refunded_advance_is_carried_as_negative_liability(): void
    {
        $this->at('2026-10-10 10:00');
        $a = $this->advance('2026-10-10');
        $this->at('2026-11-05 10:00');
        $this->refund($a, '2026-11-05', 11800);
        $this->at('2026-12-05 10:00');
        $this->issue($this->draft($this->local, '2026-12-05', 10000));

        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-10')['netCash']['total'], 0.01);
        $this->assertEqualsWithDelta(-900.0, $this->b3('2026-11')['negative_carry_out']['cgst'], 0.01);
        $this->assertEqualsWithDelta(0.0, $this->b3('2026-12')['netCash']['total'], 0.01, 'the refunded advance tax was lost');
    }

    /** November: credit note tax -1,800 is used up by advance tax +1,800, so nothing carries to December. */
    public function test_a_credit_note_already_absorbed_by_advance_tax_is_not_carried_again(): void
    {
        $this->at('2026-10-10 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-10-10', 10000));
        $this->at('2026-11-05 10:00');
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), ['credit_note_date' => '2026-11-05', 'amount' => 11800, 'reason' => 'rate_correction'])->assertSessionHasNoErrors();
        $this->advance('2026-11-05');
        $this->at('2026-12-05 10:00');
        $this->issue($this->draft($this->local, '2026-12-05', 10000));

        $this->assertEqualsWithDelta(0.0, $this->b3('2026-11')['netCash']['total'], 0.01);
        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-12')['netCash']['total'], 0.01, 'the credit note came off twice');
    }

    /** The 7-day cache of credit brought forward must notice an advance recorded later. */
    public function test_credit_brought_forward_is_reworked_when_an_advance_is_recorded(): void
    {
        $this->at('2026-10-05 10:00');
        $v = $this->company->vendors()->create(['user_id' => $this->user->id, 'name' => 'V', 'state_id' => $this->mh->id, 'gstin' => '27PQRST1234U1Z1']);
        $this->actingAs($this->user)->post(route('purchases.store'), ['vendor_id' => $v->id, 'bill_number' => 'B1', 'bill_date' => '2026-10-05', 'itc_eligible' => 1,
            'items' => [['description' => 'x', 'hsn_sac' => '73269099', 'quantity' => 1, 'rate' => 10000, 'gst_rate' => 18]]])->assertSessionHasNoErrors();
        $this->at('2026-11-05 10:00');
        $this->issue($this->draft($this->local, '2026-11-05', 10000));
        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-11')['itc_carry_in']['total'], 0.01);
        $this->advance('2026-10-20'); // October now uses the 1,800
        $this->assertEqualsWithDelta(0.0, $this->b3('2026-10')['itc_carried']['total'], 0.01);
        $this->assertEqualsWithDelta(1800.0, $this->b3('2026-11')['netCash']['total'], 0.01, 'stale credit still set off');
    }

    public function test_a_customer_with_an_advance_in_a_filed_return_cannot_be_deleted(): void
    {
        $this->at('2026-10-10 10:00');
        $a = $this->advance('2026-10-10');
        $this->at('2026-11-12 10:00');
        $this->actingAs($this->user)->post(route('finance.returns.filed'), ['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->assertSame(1, GstReturnFiling::count());
        $this->delete(route('advances.destroy', $a))->assertSessionHas('error');
        $this->delete(route('customers.destroy', $this->local));
        $this->assertDatabaseHas('customer_advances', ['id' => $a->id]);
    }

    /** An adjustment moves no money, so it is not a bank receipt. */
    public function test_an_advance_adjustment_is_not_offered_as_a_bank_receipt(): void
    {
        $this->at('2026-10-10 10:00');
        $a = $this->advance('2026-10-10');
        $this->at('2026-11-20 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-11-20', 10000));
        $this->adjust($inv, $a, 5000)->assertSessionHas('status');
        $s = \App\Models\BankStatement::create(['user_id' => $this->user->id, 'company_id' => $this->company->id, 'account_name' => 'Bank', 'file_name' => 'a.csv']);
        $l = \App\Models\BankStatementLine::create(['company_id' => $this->company->id, 'bank_statement_id' => $s->id, 'txn_date' => '2026-11-21', 'description' => 'NEFT CR OTHER PARTY', 'credit' => 5000, 'debit' => 0, 'status' => 'unmatched', 'line_hash' => 'h1']);
        $this->assertSame(0, app(\App\Services\BankReconciler::class)->autoMatch($this->company));
        $this->assertSame('unmatched', $l->fresh()->status);
    }
}
