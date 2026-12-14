<?php

namespace Tests\Feature\Audit\Dec2026\Money;

use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Services\BankStatementReader;
use Tests\Feature\Audit\Money\MoneyAuditBase;

/**
 * Dec 2026 money-in / money-out audit. Each test is a concrete input that
 * produces a wrong figure today. Standard sale: 1 x 1,000 @ 18% = Rs 1,180.
 */
class MoneyInOutAuditTest extends MoneyAuditBase
{
    private const LINE = [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]];

    private function purchaseBill(): PurchaseBill
    {
        $vendor = $this->company->vendors()->create([
            'user_id' => $this->user->id, 'name' => 'Mumbai Metals', 'state_id' => $this->company->state_id, 'gstin' => '27PQRST1234U1Z1',
        ]);
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'vendor_id' => $vendor->id, 'bill_number' => 'MM/77', 'bill_date' => '2026-09-10', 'itc_eligible' => 1, 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Steel sheet', 'hsn_sac' => '72085100', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();

        return PurchaseBill::latest('id')->firstOrFail();
    }

    /**
     * Rs 500 paid to the vendor in cash (no reference), Save clicked twice.
     * Sales receipts refuse the repeat (Invoice::recentDuplicatePayment);
     * vendor payments book it twice: paid 1,000, payable 180 instead of 680.
     */
    public function test_a_double_clicked_cash_payment_to_a_vendor_is_booked_once(): void
    {
        $bill = $this->purchaseBill();
        $pay = ['amount' => 500, 'method' => 'cash', 'paid_on' => '2026-09-20'];

        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), $pay)->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), $pay);

        $this->assertSame(1, PurchasePayment::where('purchase_bill_id', $bill->id)->count(), 'one cash payment booked as two');
        $this->assertEqualsWithDelta(680.00, (float) $bill->fresh()->balance, 0.001);
    }

    /**
     * Rs 1,180 paid to the vendor by NEFT, then the purchase invoice is
     * deleted. The payment cascades away: the Rs 1,180 that left the bank is
     * gone from the vendor payment register and the P&L cash out, and its
     * bank line drops back to "to review". The money paid is an advance to
     * the vendor until refunded; it cannot just vanish.
     */
    public function test_deleting_a_paid_purchase_invoice_does_not_erase_the_money_paid(): void
    {
        $bill = $this->purchaseBill();
        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), [
            'amount' => 1180, 'method' => 'neft', 'paid_on' => '2026-09-20', 'reference_number' => 'N700000000001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->delete(route('purchases.destroy', $bill));

        $this->assertSame(1, PurchasePayment::count(), 'a vendor payment of Rs 1,180 disappeared with its bill');
    }

    /**
     * A statement with one signed Amount column and a "Transaction Type"
     * column of DR / CR. The type column is not recognised, so every
     * withdrawal is read as a deposit: Rs 1,180 paid out shows as money in.
     */
    public function test_a_statement_with_a_transaction_type_column_reads_withdrawals_as_money_out(): void
    {
        $lines = (new BankStatementReader())->parse([
            ['Txn Date', 'Description', 'Amount (INR)', 'Transaction Type', 'Balance'],
            ['20/09/2026', 'NEFT-N700000000001-MUMBAI METALS', '1,180.00', 'DR', '8,820.00'],
            ['21/09/2026', 'UPI-PATIL TRADERS', '500.00', 'CR', '9,320.00'],
        ]);

        $this->assertEqualsWithDelta(1180.00, $lines[0]['debit'], 0.001, 'the NEFT payment out was read as a deposit');
        $this->assertEqualsWithDelta(0.00, $lines[0]['credit'], 0.001);
        $this->assertEqualsWithDelta(500.00, $lines[1]['credit'], 0.001);
    }

    /**
     * Rs 1,180 invoice, nothing received, credit note for the full Rs 1,180
     * (goods returned). The invoice is marked "Paid" though not a rupee came
     * in: the Paid tab and the status on the invoice and customer screens say
     * the customer paid.
     */
    public function test_an_invoice_wiped_out_by_a_credit_note_is_not_marked_paid(): void
    {
        $inv = $this->issue(self::LINE);
        $this->creditNote($inv, ['amount' => 1180])->assertSessionHasNoErrors();

        $fresh = $inv->fresh();
        $this->assertEqualsWithDelta(0.00, (float) $fresh->paid_amount, 0.001);
        // Stored as paid (nothing is owed, and 20+ queries and the mobile API
        // read that status), but read as "Credited" and kept off the Paid tab.
        $this->assertSame('Credited', $fresh->statusLabel(), 'a fully credited invoice with no receipt shows as Paid');
        $paidTab = $this->actingAs($this->user)->get(route('invoices.index', ['status' => 'paid']))->assertOk();
        $this->assertFalse($paidTab->viewData('invoices')->getCollection()->contains('id', $inv->id), 'credited invoice listed under Paid');
    }

    /**
     * Rs 1,180 invoice dated 1 May with the due date left blank, unpaid on
     * 30 Sep. Receivables aging (the report the dashboard tile opens) ages it
     * from the invoice date: 152 days, 90+ bucket. The dashboard tile says
     * "Nothing overdue" and the ring puts it under "due", as do the invoice
     * list's Overdue tab and reminders: the two screens disagree on the same rupees.
     */
    public function test_an_invoice_without_a_due_date_is_overdue_on_the_dashboard_as_in_aging(): void
    {
        $this->issue(self::LINE, '2026-05-01', null);

        $aging = $this->actingAs($this->user)->get(route('finance.aging'))->assertOk();
        $this->assertEqualsWithDelta(1180.00, (float) $aging->viewData('summary')['b90_plus'], 0.001);

        $dash = $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
        $this->assertEqualsWithDelta(1180.00, (float) $dash->viewData('stats')['outstanding_overdue'], 0.001,
            'dashboard says nothing overdue; aging has it 152 days past due');
    }

    /**
     * Invoice A Rs 1,180 unpaid. Invoice B Rs 1,180 paid in full, then a
     * Rs 500 credit note: Rs 500 is owed back to the customer. The invoice
     * list's "To receive" total nets the refund against A and shows 680; the
     * dashboard, the Unpaid tab and Receivables aging all say 1,180 (the
     * comment on the list total says it is the same figure).
     */
    public function test_invoice_list_to_receive_does_not_net_off_a_refund_due(): void
    {
        $this->issue(self::LINE);
        $b = $this->issue(self::LINE);
        $this->pay($b, ['amount' => 1180, 'received_at' => '2026-09-20', 'reference_number' => 'N1'])->assertSessionHasNoErrors();
        $this->creditNote($b, ['amount' => 500])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-500.00, (float) $b->fresh()->balance, 0.001);

        $dash = $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
        $this->assertEqualsWithDelta(1180.00, (float) $dash->viewData('stats')['outstanding'], 0.001);

        $list = $this->actingAs($this->user)->get(route('invoices.index'))->assertOk();
        $this->assertEqualsWithDelta(1180.00, (float) $list->viewData('listTotals')->balance, 0.001,
            'To receive shows 680: the Rs 500 refund owed is netted against an unrelated receivable');
    }
}
