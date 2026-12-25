<?php

namespace Tests\Feature\ScanMoney;

use App\Services\Gstr3bBuilder;
use App\Services\ProfitAndLoss;
use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Dec2026\Purchases\PurchasesAuditCase;

/** Scan Dec 2026: purchases, credit reversals and stock. Each test asserts the CORRECT figure. */
class ScanPurchasesTest extends PurchasesAuditCase
{
    private function item(float $rate, float $gst = 18, array $x = []): array
    {
        return $x + ['description' => 'Steel', 'hsn_sac' => '73269099', 'quantity' => 1, 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => $gst];
    }

    private function note($bill, string $date, float $taxable, string $kind = 'credit'): void
    {
        $this->actingAs($this->user)->post(route('purchases.notes.store', $bill), ['kind' => $kind, 'note_number' => 'SN-' . $date, 'note_date' => $date,
            'reason' => $kind === 'credit' ? 'rate_difference' : 'rate_increase', 'taxable_value' => $taxable])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function b3(string $ym): array
    {
        $f = Carbon::parse($ym . '-01');

        return app(Gstr3bBuilder::class)->build($this->company->fresh(), $f->copy(), $f->copy()->endOfMonth());
    }

    /** Bill 11,800; credit note 2,360; the other 9,440 paid in time. Nothing is owed, so Rule 37 reverses nothing. */
    public function test_rule_37_does_not_reverse_again_what_a_supplier_credit_note_took_off(): void
    {
        $bill = $this->bill('2026-04-05 10:00', 'B1', [$this->item(10000)]);
        $this->at('2026-04-20 10:00');
        $this->note($bill, '2026-04-20', 2000);
        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), ['amount' => 9440, 'method' => 'neft', 'paid_on' => '2026-04-20'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $bill->fresh()->status);
        $this->at('2026-12-01 10:00');
        // 180 days end 2 Oct 2026: return of November.
        $this->assertEqualsWithDelta(1440.0, $this->b3('2026-04')['itc']['total'], 0.01);
        $this->assertEqualsWithDelta(0.0, $this->b3('2026-11')['itc_reversed']['total'], 0.01, 'credit on the credit-noted part reversed twice');
    }

    /** Unpaid bill with a 20% credit note: 1,440 of credit is left, so at most 1,440 can be reversed. */
    public function test_rule_37_never_reverses_more_than_the_credit_still_held(): void
    {
        $bill = $this->bill('2026-04-05 10:00', 'B1', [$this->item(10000)]);
        $this->at('2026-04-20 10:00');
        $this->note($bill, '2026-04-20', 2000);
        $this->at('2026-12-01 10:00');
        $this->assertEqualsWithDelta(1440.0, $this->b3('2026-11')['itc_reversed']['total'], 0.01);
    }

    /** Half the sales exempt; a 10,000 bill wholly credited back in the same month: no common credit, no Rule 42 reversal. */
    public function test_rule_42_works_on_credit_net_of_supplier_credit_notes(): void
    {
        $this->sell('2026-10-05 10:00', [$this->item(5000), $this->item(5000, 0, ['tax_category' => 'exempt'])]);
        $bill = $this->bill('2026-10-06 10:00', 'B1', [$this->item(10000)]);
        $this->note($bill, '2026-10-06', 10000);
        $this->actingAs($this->user)->post(route('finance.gstr3b.rule42.accept'), ['month' => '2026-10'])->assertSessionHasNoErrors();
        $d = $this->b3('2026-10');
        $this->assertEqualsWithDelta(0.5, $d['rule42']['ratio'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $d['itc']['total'], 0.01, 'credit already given back is reversed again');
    }

    /** March bill recorded in May with March locked: March's closing stock and its cost must fall in the same period. */
    public function test_a_late_booked_purchase_does_not_change_the_profit_of_the_locked_year(): void
    {
        $this->at('2026-03-01 10:00');
        $p = $this->product('Pipe', 200);
        $this->at('2026-05-10 10:00');
        $pl = fn () => app(ProfitAndLoss::class)->summary($this->company->fresh(), Carbon::parse('2025-04-01')->startOfDay(), Carbon::parse('2026-03-31')->endOfDay());
        $before = $pl()['netProfit'];
        $this->company->forceFill(['books_locked_until' => '2026-03-31'])->save();
        $this->bill('2026-05-10 10:00', 'LATE', [$this->line($p, 100, 100)], ['bill_date' => '2026-03-20']);
        $this->assertSame('2026-05-10', \App\Models\PurchaseBill::first()->booked_on->toDateString());
        $this->assertEqualsWithDelta($before, $pl()['netProfit'], 0.01, 'profit of a locked year moved');
    }
}
