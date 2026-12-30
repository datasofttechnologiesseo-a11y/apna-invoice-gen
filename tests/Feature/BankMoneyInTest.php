<?php

namespace Tests\Feature;

use App\Models\BankStatementLine;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Models\OtherReceipt;
use App\Models\Payment;
use App\Services\ProfitAndLoss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/** Money that came into the bank with nothing in the books for it yet. */
class BankMoneyInTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->biz = $this->makeBusiness(['name' => 'Kiran Hardware']);
        $this->owner = $this->ownerOf($this->biz);
        $this->actingAs($this->owner);
    }

    private function bankLine(float $amount, string $text = 'RTGS CR-SOMEONE', string $date = '10/10/2026'): BankStatementLine
    {
        $csv = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n{$date},{$text},UTR{$amount},," . number_format($amount, 2, '.', '') . ",900000.00\n"
            . "{$date},ATM CASH,,1.00,,899999.00\n";
        $this->post(route('bank.upload'), ['account_name' => 'HDFC', 'file' => UploadedFile::fake()->createWithContent("s{$amount}.csv", $csv)])->assertSessionHasNoErrors();

        return BankStatementLine::where('credit', $amount)->latest('id')->firstOrFail();
    }

    private function sale(string $name, float $rate, string $date = '2026-10-02'): Invoice
    {
        return $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['name' => $name, 'email' => null]), [$this->line($rate, 18)], ['invoice_date' => $date]);
    }

    public function test_the_screen_offers_every_choice(): void
    {
        $this->bankLine(440000);
        $this->get(route('bank.index'))->assertOk()
            ->assertSee('Link to an invoice')->assertSee('Create invoice')->assertSee('Customer advance')->assertSee('Other income')->assertSee('Ignore line');
    }

    public function test_link_to_any_open_invoice_as_a_part_payment(): void
    {
        $inv = $this->sale('Patil Constructions', 10000); // 11,800 due
        $line = $this->bankLine(5000);
        $this->post(route('bank.lines.match', $line), ['candidate' => 'settle-invoice#' . $inv->id])->assertSessionHasNoErrors();
        $this->assertSame('matched', $line->fresh()->status);
        $this->assertEqualsWithDelta(6800, (float) $inv->fresh()->balance, 0.01);
    }

    public function test_an_invoice_smaller_than_the_money_or_of_another_business_is_refused(): void
    {
        $small = $this->sale('Small', 1000);
        $line = $this->bankLine(5000);
        $this->post(route('bank.lines.match', $line), ['candidate' => 'settle-invoice#' . $small->id]);
        $this->assertSame('unmatched', $line->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_invoice_made_from_a_line_is_paid_and_matched_when_issued(): void
    {
        $cust = $this->customerOf($this->biz, '27', ['name' => 'Verma Traders', 'email' => null]);
        $line = $this->bankLine(440000, 'RTGS CR-VERMA TRADERS');
        $this->get(route('invoices.create', ['bank_line' => $line->id]))->assertOk()
            ->assertSee('name="bank_line" value="' . $line->id . '"', false)->assertSee('372881.36')->assertSee('2026-10-10');

        $this->post(route('invoices.store'), ['customer_id' => $cust->id, 'invoice_date' => '2026-10-10', 'bank_line' => $line->id,
            'items' => [$this->line(372881.36, 18)]])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->first();
        $this->assertSame('unmatched', $line->fresh()->status);
        $this->get(route('bank.index'))->assertSee('A draft invoice is waiting for this money');

        $this->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $line->refresh();
        $this->assertSame('matched', $line->status);
        $this->assertTrue($line->matched->is(Payment::sole()));
        $this->assertEqualsWithDelta(440000, (float) Payment::sole()->amount, 1);
    }

    public function test_a_smaller_invoice_is_issued_and_the_line_stays_to_review(): void
    {
        $cust = $this->customerOf($this->biz, '27', ['name' => 'Verma Traders', 'email' => null]);
        $line = $this->bankLine(50000);
        $this->post(route('invoices.store'), ['customer_id' => $cust->id, 'invoice_date' => '2026-10-10', 'bank_line' => $line->id, 'items' => [$this->line(1000, 18)]]);
        $inv = Invoice::latest('id')->first();
        $this->post(route('invoices.finalize', $inv))->assertSessionHas('status', fn ($s) => str_contains($s, 'was not matched'));
        $this->assertSame('final', $inv->fresh()->status);
        $this->assertSame('unmatched', $line->fresh()->status);
    }

    public function test_money_also_typed_as_paid_amount_is_recorded_once(): void
    {
        $cust = $this->customerOf($this->biz, '27', ['name' => 'Verma Traders', 'email' => null]);
        $line = $this->bankLine(11800);
        $this->post(route('invoices.store'), ['customer_id' => $cust->id, 'invoice_date' => '2026-10-10', 'bank_line' => $line->id, 'paid_amount' => 11800, 'items' => [$this->line(10000, 18)]])->assertSessionHasNoErrors();
        $this->post(route('invoices.finalize', Invoice::latest('id')->first()));
        $this->assertSame(1, Payment::count());
        $this->assertNotSame('cash', Payment::sole()->method);
        $this->assertTrue($line->fresh()->matched->is(Payment::sole()));
    }

    public function test_customer_advance_from_a_line_uses_the_bank_amount_and_date(): void
    {
        $cust = $this->customerOf($this->biz, '27', ['name' => 'Verma Traders', 'email' => null]);
        $line = $this->bankLine(50000, 'UPI CR-VERMA TRADERS');
        $this->get(route('advances.create', ['bank_line' => $line->id]))->assertOk()->assertSee('50000');
        $post = ['bank_line' => $line->id, 'customer_id' => $cust->id, 'received_on' => '2026-10-12', 'amount' => 5, 'method' => 'upi', 'supply_kind' => 'goods'];
        $this->post(route('advances.store'), $post)->assertSessionHasNoErrors()->assertRedirect(route('bank.index'));
        $adv = CustomerAdvance::sole();
        $this->assertSame([50000.0, '2026-10-10'], [(float) $adv->amount, $adv->received_on->toDateString()]);
        $this->assertTrue($line->fresh()->matched->is($adv));
        // It stays matched when the screen is opened again, and is not recorded twice.
        $this->get(route('bank.index', ['status' => 'matched']))->assertSee($adv->voucher_number);
        $this->assertSame('matched', $line->fresh()->status);
        $this->post(route('advances.store'), $post);
        $this->assertSame(1, CustomerAdvance::count());
    }

    private function outLine(float $amount, string $text = 'UPI DR-SHYAM STORES'): BankStatementLine
    {
        $csv = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n10/10/2026,{$text},UT{$amount}," . number_format($amount, 2, '.', '') . ",,90000.00\n11/10/2026,CASH DEP,,,1.00,90001.00\n";
        $this->post(route('bank.upload'), ['account_name' => 'HDFC', 'file' => UploadedFile::fake()->createWithContent("o{$amount}.csv", $csv)])->assertSessionHasNoErrors();

        return BankStatementLine::where('debit', $amount)->firstOrFail();
    }

    public function test_cash_memo_from_a_money_out_line(): void
    {
        $line = $this->outLine(1500);
        $this->get(route('bank.index'))->assertOk()->assertSee('Link to a purchase invoice')->assertSee('Add purchase invoice')->assertSee('Create cash memo')->assertSee('Add as expense');
        $this->get(route('finance.cash-memos.create', ['bank_line' => $line->id]))->assertOk()->assertSee('1500')->assertSee('2026-10-10')->assertSee('name="bank_line"', false);
        $memo = fn ($rate) => ['bank_line' => $line->id, 'memo_date' => '2026-10-10', 'seller_name' => 'Shyam Stores', 'payment_mode' => 'upi', 'gst_rate' => 0,
            'items' => [['description' => 'Tea', 'quantity' => 1, 'rate' => $rate]]];
        $this->post(route('finance.cash-memos.store'), $memo(1000))->assertSessionHasNoErrors();
        $this->assertSame('unmatched', $line->fresh()->status);
        $this->post(route('finance.cash-memos.store'), $memo(1500))->assertSessionHasNoErrors();
        $this->assertSame('matched', $line->fresh()->status);
        // A second tab saves nothing.
        $this->post(route('finance.cash-memos.store'), $memo(1500))->assertSessionHasErrors('bank_line');
        $this->assertSame(2, \App\Models\CashMemo::count());
    }

    public function test_purchase_invoice_from_and_linked_to_a_money_out_line(): void
    {
        $this->post(route('vendors.store'), ['name' => 'Shyam Stores', 'gstin' => '27PQRST5678K1Z2'])->assertSessionHasNoErrors();
        $vendor = \App\Models\Vendor::sole();
        $line = $this->outLine(1180);
        $this->get(route('purchases.create', ['bank_line' => $line->id]))->assertOk()->assertSee('name="bank_line"', false)->assertSee('1180');
        $bill = fn ($no, $paid, $id) => ['vendor_id' => $vendor->id, 'bill_number' => $no, 'bill_date' => '2026-10-01', 'itc_eligible' => 1, 'paid_now' => $paid, 'paid_on' => '2026-10-10',
            'payment_method' => 'upi', 'bank_line' => $id, 'items' => [['description' => 'Pipes', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]]];
        $this->post(route('purchases.store'), $bill('A1', 1180, $line->id))->assertSessionHasNoErrors();
        $this->assertTrue($line->fresh()->matched->is(\App\Models\PurchasePayment::sole()));
        $this->post(route('purchases.store'), $bill('A2', 1180, $line->id))->assertSessionHasErrors('bank_line');
        $this->assertSame(1, \App\Models\PurchaseBill::count());

        // An open one, linked by hand for a part payment.
        $this->post(route('purchases.store'), $bill('A3', 0, null))->assertSessionHasNoErrors();
        $open = \App\Models\PurchaseBill::where('bill_number', 'A3')->sole();
        $part = $this->outLine(500, 'NEFT DR-UNKNOWN');
        $this->post(route('bank.lines.match', $part), ['candidate' => 'settle-bill#' . $open->id])->assertSessionHasNoErrors();
        $this->assertSame('matched', $part->fresh()->status);
        $this->assertEqualsWithDelta(680, (float) $open->fresh()->balance, 0.01);
    }

    /** The line is matched in another tab after this request has read it. */
    public function test_a_double_click_adds_one_expense(): void
    {
        $line = $this->outLine(236, 'SMS CHARGES');
        $done = false;
        BankStatementLine::retrieved(function ($l) use ($line, &$done) {
            if (! $done && $l->id === $line->id) {
                $done = true;
                \Illuminate\Support\Facades\DB::table('bank_statement_lines')->where('id', $line->id)->update(['status' => 'matched']);
            }
        });
        $this->post(route('bank.lines.match', $line), ['candidate' => 'new-expense', 'line_id' => $line->id, 'category' => 'misc', 'description' => 'SMS charges'])
            ->assertSessionHas('error', 'This bank line was matched a moment ago.');
        $this->assertTrue($done);
        $this->assertSame(0, \App\Models\Expense::count());
    }

    public function test_interest_adds_to_profit_and_capital_does_not(): void
    {
        $interest = $this->bankLine(1200, 'INT PD');
        $capital = $this->bankLine(100000, 'NEFT CR-OWNER');
        $own = $this->bankLine(7000, 'NEFT CR-OWN ACCOUNT');
        foreach ([[$interest, 'interest'], [$capital, 'capital'], [$own, 'own_transfer']] as [$l, $cat]) {
            $this->post(route('bank.lines.match', $l), ['candidate' => 'new-income', 'line_id' => $l->id, 'category' => $cat, 'description' => 'x'])->assertSessionHasNoErrors();
        }
        $this->assertSame(3, OtherReceipt::count());
        $s = app(ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $this->assertEqualsWithDelta(1200, $s['netProfit'], 0.01);
        $this->assertEqualsWithDelta(101200, $s['cashInHand'], 0.01);

        $q = ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'];
        $this->get(route('finance.index', $q))->assertOk()->assertSee('Plus other income');
        $this->get(route('finance.other-income.index'))->assertOk()->assertSee('Interest received');
        $this->get(route('bank.index', ['status' => 'matched']))->assertOk()->assertSee('Interest received');
        $this->get(route('reports.show', ['report' => 'day-book'] + $q))->assertOk()->assertSee('Interest received');
        // Undo keeps the entry and offers it again; deleting the entry frees the line.
        $this->post(route('bank.lines.unmatch', $interest));
        $this->assertSame('unmatched', $interest->fresh()->status);
        $this->get(route('bank.index'))->assertSee('Found in your books');
        $row = OtherReceipt::where('category', 'capital')->sole();
        $this->delete(route('finance.other-income.destroy', $row));
        $this->get(route('bank.index'));
        $this->assertSame('unmatched', $capital->fresh()->status);
    }

    public function test_income_needs_a_category_and_respects_the_books_lock(): void
    {
        $line = $this->bankLine(1200);
        $this->post(route('bank.lines.match', $line), ['candidate' => 'new-income', 'line_id' => $line->id, 'description' => 'x'])->assertSessionHasErrorsIn('income', ['category']);
        $this->biz->forceFill(['books_locked_until' => '2026-10-31'])->save();
        $this->post(route('bank.lines.match', $line), ['candidate' => 'new-income', 'line_id' => $line->id, 'category' => 'interest', 'description' => 'x'])->assertSessionHasErrorsIn('income', ['description']);
        $this->assertSame(0, OtherReceipt::count());
        // The new invoice is offered with today's date, not one inside the locked books.
        $this->get(route('invoices.create', ['bank_line' => $line->id]))->assertOk()->assertSee('value="' . now()->toDateString() . '"', false);
    }

    public function test_other_income_by_hand_add_change_and_privacy(): void
    {
        $data = ['category' => 'interest', 'amount' => 500, 'received_on' => '2026-10-05', 'method' => 'bank', 'description' => 'FD interest'];
        $this->post(route('finance.other-income.store'), $data)->assertSessionHasNoErrors();
        $row = OtherReceipt::sole();
        $this->patch(route('finance.other-income.update', $row), ['amount' => 600] + $data)->assertSessionHasNoErrors();
        $this->assertSame(600.0, (float) $row->fresh()->amount);
        $other = $this->ownerOf($this->makeBusiness(['name' => 'Other Co']));
        $this->actingAs($other)->patch(route('finance.other-income.update', $row), $data)->assertForbidden();
        $this->actingAs($other)->delete(route('finance.other-income.destroy', $row))->assertForbidden();
    }

    public function test_the_app_lists_open_invoices_and_kinds_of_income(): void
    {
        $this->sale('Patil Constructions', 10000);
        $line = $this->bankLine(5000);
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $this->getJson('/api/bank')->assertOk()->assertJsonPath('open_invoices.0.party', 'Patil Constructions')->assertJsonFragment(['value' => 'interest']);
        $this->postJson("/api/bank/lines/{$line->id}/match", ['candidate' => 'new-income', 'category' => 'loan', 'description' => 'Bank loan'])->assertOk();
        $this->assertSame('matched', $line->fresh()->status);
    }
}
