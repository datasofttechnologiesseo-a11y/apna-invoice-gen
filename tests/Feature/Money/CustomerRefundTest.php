<?php

namespace Tests\Feature\Money;

use App\Models\Payment;
use Tests\Feature\Audit\Money\MoneyAuditBase;

/**
 * A credit note larger than what was left to pay leaves money owed to the
 * customer. Paying it back is recorded as a refund voucher (RFD-0001), a
 * negative payment, so the balance, cash received and ledger all net it out.
 *
 *   Invoice Rs 1,180, paid in full by NEFT. Credit note Rs 590 (goods
 *   returned). Refund due Rs 590. Pay it back by UPI: balance 0, net
 *   received Rs 590, invoice settled.
 */
class CustomerRefundTest extends MoneyAuditBase
{
    private const LINE = [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]];

    public function test_refund_due_after_a_credit_note_is_paid_back_with_a_voucher(): void
    {
        $inv = $this->issue(self::LINE, now()->subDays(5)->toDateString());
        $this->pay($inv, ['amount' => 1180, 'received_at' => now()->subDays(4)->toDateString(), 'reference_number' => 'UTR1'])->assertSessionHasNoErrors();
        $this->creditNote($inv, ['amount' => 590])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertEqualsWithDelta(-590.00, (float) $inv->balance, 0.001);

        $page = $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringContainsString('id="record-refund"', $page);

        // More than is owed is refused.
        $this->actingAs($this->user)->post(route('invoices.refunds', $inv), [
            'refund_amount' => 590.01, 'refund_method' => 'upi', 'refunded_at' => now()->toDateString(),
        ])->assertSessionHasErrors('refund_amount');

        $this->actingAs($this->user)->post(route('invoices.refunds', $inv), [
            'refund_amount' => 590, 'refund_method' => 'upi', 'refunded_at' => now()->toDateString(), 'refund_reference' => 'UPI778',
        ])->assertSessionHasNoErrors();

        $inv->refresh();
        $this->assertEqualsWithDelta(0.00, (float) $inv->balance, 0.001);
        $this->assertEqualsWithDelta(590.00, (float) $inv->paid_amount, 0.001, 'net received after the refund');
        $this->assertSame('paid', $inv->status);

        $refund = Payment::where('invoice_id', $inv->id)->where('amount', '<', 0)->firstOrFail();
        $this->assertSame('RFD-0001', $refund->receipt_number);
        $this->assertEqualsWithDelta(-590.00, (float) $refund->amount, 0.001);

        // A second refund is refused: nothing is owed now.
        $this->actingAs($this->user)->post(route('invoices.refunds', $inv), [
            'refund_amount' => 1, 'refund_method' => 'cash', 'refunded_at' => now()->toDateString(),
        ])->assertSessionHas('error');

        // The voucher PDF and the invoice page.
        $this->actingAs($this->user)->get(route('payments.receipt', ['payment' => $refund, 'inline' => 1]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $page = $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="record-refund"', $page);
        $this->assertStringContainsString('Receipts and refunds', $page);

        // The customer ledger shows the refund as a debit and closes at nil.
        $ledger = $this->actingAs($this->user)->get(route('customers.ledger', $this->customer))->assertOk();
        $this->assertStringContainsString('Refund paid', $ledger->getContent());
        $entries = $ledger->viewData('entries') ?? null;
        if ($entries) {
            $this->assertEqualsWithDelta(0.00, round($entries->sum('debit') - $entries->sum('credit'), 2), 0.001);
        }
    }

    public function test_no_refund_when_nothing_is_owed(): void
    {
        $inv = $this->issue(self::LINE, now()->subDays(5)->toDateString());
        $this->actingAs($this->user)->post(route('invoices.refunds', $inv), [
            'refund_amount' => 10, 'refund_method' => 'cash', 'refunded_at' => now()->toDateString(),
        ])->assertSessionHas('error');
        $this->assertSame(0, Payment::where('invoice_id', $inv->id)->count());
    }
}
