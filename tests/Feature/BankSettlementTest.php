<?php

namespace Tests\Feature;

use App\Models\BankStatementLine;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Models\Vendor;
use App\Services\BankSettlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/**
 * Upload the current account statement; the money that came in for open
 * invoices and went out for open purchase invoices is recorded on them.
 *
 *   S1 Patil Constructions   11,800  open    <- 10/10 NEFT CR PATIL CONSTRUCTIONS 11,800   sure: full balance, named
 *   S2 Mehta Interiors        5,900  open    <- 12/10 UPI CR MEHTA 2,000                   part payment, named
 *   S3 Joshi Hardware         4,720  open    <- 14/10 IMPS CR 4720 (no name)               full balance only: offered, not sure
 *   S4 Rao Builders           4,720  open       same amount as S3: the 14/10 line offers both
 *   P1 Pune Pipes (PP/101)   18,880  unpaid  <- 15/10 RTGS DR PUNE PIPES 18,880           sure
 *   16/10 NEFT CR SOMEONE ELSE 999: nothing open for it
 */
class BankSettlementTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private $owner;
    private array $s = [];
    private PurchaseBill $p1;

    private const CSV = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n"
        . "10/10/2026,NEFT CR-SBIN0001234-PATIL CONSTRUCTIONS-N283,N283746,,11800.00,111800.00\n"
        . "12/10/2026,UPI CR-MEHTA INTERIORS-612345,612345,,2000.00,113800.00\n"
        . "14/10/2026,IMPS CR-777123,777123,,4720.00,118520.00\n"
        . "15/10/2026,RTGS DR-PUNE PIPES-UTIBR52026,UTIBR52026,18880.00,,99640.00\n"
        . "16/10/2026,NEFT CR-SOMEONE ELSE,000999,,999.00,100639.00\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->biz = $this->makeBusiness(['name' => 'Kiran Hardware']);
        $this->owner = $this->ownerOf($this->biz);
        $mk = fn ($name, $rate, $gst = 18) => $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['name' => $name, 'email' => null]),
            [$this->line($rate, $gst)], ['invoice_date' => '2026-10-02']);
        $this->s = [
            'patil' => $mk('Patil Constructions', 10000),
            'mehta' => $mk('Mehta Interiors', 5000),
            'joshi' => $mk('Joshi Hardware', 4000),
            'rao' => $mk('Rao Builders', 4000),
        ];
        $this->actingAs($this->owner)->post(route('vendors.store'), ['name' => 'Pune Pipes', 'gstin' => '27PQRST5678K1Z2'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('purchases.store'), ['vendor_id' => Vendor::sole()->id, 'bill_number' => 'PP/101', 'bill_date' => '2026-10-02', 'itc_eligible' => 1,
            'items' => [['description' => 'PVC pipe', 'hsn_sac' => '39172390', 'quantity' => 50, 'unit' => 'NOS', 'rate' => 320, 'gst_rate' => 18]]])->assertSessionHasNoErrors();
        $this->p1 = PurchaseBill::sole();

        $this->actingAs($this->owner)->post(route('bank.upload'), ['account_name' => 'HDFC Current', 'file' => UploadedFile::fake()->createWithContent('statement.csv', self::CSV)])
            ->assertSessionHasNoErrors();
    }

    private function bankLine(string $date): BankStatementLine
    {
        return BankStatementLine::whereDate('txn_date', $date)->sole();
    }

    public function test_each_line_offers_the_open_bill_it_pays(): void
    {
        $b = app(BankSettlement::class);
        $patil = $b->openBills($this->bankLine('2026-10-10'));
        $this->assertSame([$this->s['patil']->invoice_number], $patil->pluck('number')->all());
        $this->assertTrue($patil[0]['sure']);

        // A part payment is offered only because the narration names the customer.
        $mehta = $b->openBills($this->bankLine('2026-10-12'));
        $this->assertSame([$this->s['mehta']->invoice_number], $mehta->pluck('number')->all());
        $this->assertFalse($mehta[0]['exact']);
        $this->assertFalse($mehta[0]['sure']);

        // Two invoices of exactly 4,720 and no name: both offered, neither sure.
        $imps = $b->openBills($this->bankLine('2026-10-14'));
        $this->assertEqualsCanonicalizing([$this->s['joshi']->invoice_number, $this->s['rao']->invoice_number], $imps->pluck('number')->all());
        $this->assertNull($b->sureBill($this->bankLine('2026-10-14')));

        $this->assertSame(['PP/101'], $b->openBills($this->bankLine('2026-10-15'))->pluck('number')->all());
        $this->assertTrue($b->openBills($this->bankLine('2026-10-16'))->isEmpty());

        $page = $this->flatten($this->actingAs($this->owner)->get(route('bank.index'))->assertOk()->getContent());
        $this->assertStringContainsString('Record sure payments on bills', $page);
        $this->assertStringContainsString('Payment for an invoice? Invoice ' . $this->s['patil']->invoice_number . ' · Patil Constructions', $page);
        $this->assertStringContainsString('Payment of a purchase invoice? Purchase invoice PP/101 · Pune Pipes', $page);
        $this->assertStringContainsString('part payment · named in the narration', $page);
        $this->assertStringContainsString('No receipt or invoice found for this amount.', $page);
    }

    public function test_one_click_records_the_receipt_and_ticks_the_line(): void
    {
        $line = $this->bankLine('2026-10-12');
        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.lines.match', $line), ['candidate' => BankSettlement::INVOICE . '#' . $this->s['mehta']->id])
            ->assertRedirect(route('bank.index'))->assertSessionHas('status');

        $inv = $this->s['mehta']->fresh();
        $this->assertMoney(2000, $inv->paid_amount);
        $this->assertMoney(3900, $inv->balance);
        $this->assertSame('partially_paid', $inv->status);
        $p = Payment::sole();
        $this->assertSame(['2026-10-12', 'upi', '612345'], [$p->received_at->toDateString(), $p->method, $p->reference_number]);
        $this->assertNotNull($p->receipt_number);
        $line->refresh();
        $this->assertSame(['matched', $p->getMorphClass(), $p->id], [$line->status, $line->matched_type, $line->matched_id]);

        // Clicking again (a second tab) records nothing more.
        $this->actingAs($this->owner)->post(route('bank.lines.match', $line), ['candidate' => BankSettlement::INVOICE . '#' . $this->s['mehta']->id])->assertStatus(422);
        $this->assertSame(1, Payment::count());
    }

    public function test_one_click_pays_the_supplier(): void
    {
        $line = $this->bankLine('2026-10-15');
        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.lines.match', $line), ['candidate' => BankSettlement::BILL . '#' . $this->p1->id])
            ->assertSessionHas('status', 'Payment recorded on purchase invoice PP/101 and matched.');
        $bill = $this->p1->fresh();
        $this->assertSame('paid', $bill->status);
        $this->assertMoney(0, $bill->balance);
        $pay = PurchasePayment::sole();
        $this->assertSame(['2026-10-15', 'rtgs', 'UTIBR52026'], [$pay->paid_on->toDateString(), $pay->method, $pay->reference_number]);
        $this->assertSame('matched', $line->fresh()->status);
        // The vendor ledger and payables follow.
        $this->assertStringContainsString('Payable ₹0', $this->flatten($this->actingAs($this->owner)->get(route('vendors.ledger', $bill->vendor_id))->getContent()));
    }

    public function test_record_all_records_only_the_sure_lines(): void
    {
        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.settle-sure'))
            ->assertSessionHas('status', '2 bills updated from the statement. Each payment is recorded and its bank line matched.');

        $this->assertSame('paid', $this->s['patil']->fresh()->status);
        $this->assertSame('paid', $this->p1->fresh()->status);
        // The part payment and the two look-alike invoices wait for the user.
        foreach (['mehta', 'joshi', 'rao'] as $k) {
            $this->assertSame('final', $this->s[$k]->fresh()->status, $k);
        }
        $this->assertSame(3, BankStatementLine::where('status', 'unmatched')->count());
        // Pressing it again records nothing twice.
        $this->actingAs($this->owner)->post(route('bank.settle-sure'));
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, PurchasePayment::count());
    }

    public function test_a_receipt_already_entered_is_matched_not_recorded_again(): void
    {
        $this->webPay($this->owner, $this->s['patil'], 11800, ['method' => 'neft', 'received_at' => '2026-10-10'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('bank.settle-sure'));
        $this->assertSame(1, Payment::where('invoice_id', $this->s['patil']->id)->count());
        $this->assertSame('matched', $this->bankLine('2026-10-10')->status);
    }

    public function test_locked_books_and_other_businesses_are_refused(): void
    {
        $this->biz->forceFill(['books_locked_until' => '2026-10-31'])->save();
        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.lines.match', $this->bankLine('2026-10-10')), ['candidate' => BankSettlement::INVOICE . '#' . $this->s['patil']->id])
            ->assertSessionHas('error');
        $this->assertSame(0, Payment::count());

        $this->biz->forceFill(['books_locked_until' => null])->save();
        $stranger = $this->makeBusiness(['name' => 'Other Firm', 'gstin' => '29ABCDE1234F1ZW', 'state_id' => $this->state('29')->id]);
        $this->actingAs($this->ownerOf($stranger))->post(route('bank.lines.match', $this->bankLine('2026-10-10')), ['candidate' => BankSettlement::INVOICE . '#' . $this->s['patil']->id])
            ->assertForbidden();
        // A bill of another business cannot be named on this business's line.
        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.lines.match', $this->bankLine('2026-10-10')), ['candidate' => BankSettlement::INVOICE . '#999999'])
            ->assertSessionHas('error');
        $this->assertSame(0, Payment::count());
    }

    private function upload(string $csv): void
    {
        $this->actingAs($this->owner)->post(route('bank.upload'), ['account_name' => 'HDFC Current', 'file' => UploadedFile::fake()->createWithContent('more.csv', $csv)])
            ->assertSessionHasNoErrors();
    }

    private const HEAD = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n";

    /** Review finding: only the oldest 200 open invoices were looked at. */
    public function test_every_open_invoice_is_looked_at(): void
    {
        $other = $this->customerOf($this->biz, '27', ['name' => 'Desai Electricals', 'email' => null]);
        for ($i = 0; $i < 205; $i++) {
            \App\Models\Invoice::create([
                'user_id' => $this->owner->id, 'company_id' => $this->biz->id, 'customer_id' => $other->id,
                'invoice_number' => 'OLD-' . $i, 'invoice_date' => '2026-09-01', 'status' => 'final',
                'subtotal' => 10000, 'total_tax' => 1800, 'grand_total' => 11800, 'balance' => 11800, 'paid_amount' => 0,
            ]);
        }
        $new = $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['name' => 'Kulkarni Builders', 'email' => null]),
            [$this->line(5000)], ['invoice_date' => '2026-10-05']);
        $this->upload(self::HEAD . "20/10/2026,NEFT CR-KULKARNI BUILDERS-N1,N1,,5900.00,1000.00\n");
        // Mehta's ₹5,900 invoice is offered too (same amount); Kulkarni's, named in the narration, comes first and is sure.
        $offers = app(BankSettlement::class)->openBills($this->bankLine('2026-10-20'));
        $this->assertSame($new->invoice_number, $offers[0]['number']);
        $this->assertTrue($offers[0]['sure']);
        $this->assertNotContains('OLD-0', $offers->pluck('number')->all());
    }

    /** Review finding: a customer who kept TDS back left ₹200 "due" for good. */
    public function test_tds_kept_by_the_customer_settles_the_invoice(): void
    {
        // Patil: ₹10,000 + 18% = ₹11,800; 2% TDS on ₹10,000 = ₹200; the bank got ₹11,600.
        $this->upload(self::HEAD . "21/10/2026,NEFT CR-ABCD0001-SOMEONE-N9,N999,,11600.00,1000.00\n");
        $line = $this->bankLine('2026-10-21');
        $offer = app(BankSettlement::class)->openBills($line)->first(fn ($d) => $d['number'] === $this->s['patil']->invoice_number);
        $this->assertSame([200.0, 2.0], [$offer['tds'], $offer['tds_rate']]);
        $this->assertFalse($offer['sure']);
        $this->assertStringContainsString('₹200 TDS kept by the customer (2%)', $this->flatten($this->actingAs($this->owner)->get(route('bank.index'))->getContent()));

        $this->actingAs($this->owner)->from(route('bank.index'))->post(route('bank.lines.match', $line), ['candidate' => $offer['key']])->assertSessionHas('status');
        $inv = $this->s['patil']->fresh();
        $this->assertSame('paid', $inv->status);
        $p = Payment::sole();
        $this->assertSame([11800.0, 200.0], [(float) $p->amount, (float) $p->tds_amount]);
    }

    /** Review finding: money entered as an advance or old dues could be recorded again on an invoice. */
    public function test_money_already_entered_elsewhere_is_not_recorded_again(): void
    {
        $this->actingAs($this->owner)->post(route('vendors.store'), ['name' => 'Unused', 'gstin' => null]);
        \App\Models\OpeningBalancePayment::create(['company_id' => $this->biz->id, 'party_type' => 'customer', 'party_id' => $this->s['patil']->customer_id,
            'paid_on' => '2026-10-08', 'amount' => 11800, 'method' => 'neft', 'reference_number' => null]);
        $line = $this->bankLine('2026-10-10');
        $this->assertStringContainsString('already entered on 08 Oct 2026', (string) app(BankSettlement::class)->alreadyEntered($line));
        $this->assertNull(app(BankSettlement::class)->sureBill($line));
        $page = $this->flatten($this->actingAs($this->owner)->get(route('bank.index'))->getContent());
        $this->assertStringContainsString('If this bank line is that money, do not record it again.', $page);

        // An older receipt (a cheque that cleared late) blocks it too.
        \App\Models\OpeningBalancePayment::query()->delete();
        $this->webPay($this->owner, $this->s['rao'], 4720, ['method' => 'cheque', 'received_at' => '2026-10-03', 'reference_number' => '000123'])->assertSessionHasNoErrors();
        $this->assertNotNull(app(BankSettlement::class)->alreadyEntered($this->bankLine('2026-10-14')));
    }

    /** Review finding: a number inside a UTR or a word inside a UPI handle made a match "sure". */
    public function test_names_and_numbers_are_whole_words_of_the_narration(): void
    {
        $axis = $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['name' => 'Axis Interiors', 'email' => null]), [$this->line(1000)], ['invoice_date' => '2026-10-02']);
        $this->upload(self::HEAD
            . "22/10/2026,UPI/CR/6123/RAMESH/ramesh@okaxis,6123,,1180.00,1.00\n"
            . "23/10/2026,NEFT CR-AXIS INTERIORS-N77,N77,,1180.00,2.00\n");
        $b = app(BankSettlement::class);
        $this->assertFalse($b->openBills($this->bankLine('2026-10-22'))->firstWhere('number', $axis->invoice_number)['named']);
        $this->assertTrue($b->openBills($this->bankLine('2026-10-23'))->firstWhere('number', $axis->invoice_number)['named']);

        $vendor = Vendor::sole();
        $this->actingAs($this->owner)->post(route('purchases.store'), ['vendor_id' => $vendor->id, 'bill_number' => '1045', 'bill_date' => '2026-10-02', 'itc_eligible' => 1,
            'items' => [['description' => 'Bend', 'hsn_sac' => '39174000', 'quantity' => 10, 'unit' => 'NOS', 'rate' => 50, 'gst_rate' => 18]]])->assertSessionHasNoErrors();
        $this->upload(self::HEAD
            . "24/10/2026,NEFT DR-N283104512,N283104512,590.00,,3.00\n"
            . "25/10/2026,NEFT DR-BILL 1045,X1,590.00,,4.00\n");
        $this->assertFalse($b->openBills($this->bankLine('2026-10-24'))->firstWhere('number', '1045')['named']);
        $this->assertTrue($b->openBills($this->bankLine('2026-10-25'))->firstWhere('number', '1045')['named']);
    }

    /** Review finding: the bank page read every line's matches again for each line. */
    public function test_the_bank_page_reads_the_books_a_fixed_number_of_times_per_line(): void
    {
        $rows = '';
        for ($i = 1; $i <= 60; $i++) {
            $rows .= sprintf("%02d/11/2026,UPI CR-PERSON%d,R%d,,%d.00,1.00\n", ($i % 28) + 1, $i, $i, 100 + $i);
        }
        $this->upload(self::HEAD . $rows);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->actingAs($this->owner)->get(route('bank.index'))->assertOk();
        // 50 lines on the page: about 4 reads each for the suggestions, not one per line of the account.
        $this->assertLessThan(400, count(\Illuminate\Support\Facades\DB::getQueryLog()));
    }

    /** Review finding: old dues collected or paid were missing from cash in and out. */
    public function test_cash_counts_old_dues_collected_and_paid(): void
    {
        $pnl = fn () => app(\App\Services\ProfitAndLoss::class)->summary($this->biz->fresh(), \Illuminate\Support\Carbon::parse('2026-10-01'), \Illuminate\Support\Carbon::parse('2026-10-31')->endOfDay());
        $before = $pnl();
        \App\Models\OpeningBalancePayment::create(['company_id' => $this->biz->id, 'party_type' => 'customer', 'party_id' => $this->s['patil']->customer_id,
            'paid_on' => '2026-10-08', 'amount' => 50000, 'method' => 'neft']);
        \App\Models\OpeningBalancePayment::create(['company_id' => $this->biz->id, 'party_type' => 'vendor', 'party_id' => Vendor::sole()->id,
            'paid_on' => '2026-10-09', 'amount' => 7000, 'method' => 'neft']);
        $after = $pnl();
        $this->assertMoney($before['revenue']['cash_in'] + 50000, $after['revenue']['cash_in']);
        $this->assertMoney($before['expense']['cash_out'] + 7000, $after['expense']['cash_out']);
        $this->assertMoney($before['cashInHand'] + 43000, $after['cashInHand']);
    }

    public function test_the_method_is_read_from_the_narration(): void
    {
        $this->assertSame('upi', BankSettlement::method('UPI/CR/612345/MEHTA'));
        $this->assertSame('rtgs', BankSettlement::method('RTGS DR-PUNE PIPES'));
        $this->assertSame('imps', BankSettlement::method('IMPS-777123'));
        $this->assertSame('cheque', BankSettlement::method('CLG CHQ 000123 PATIL'));
        $this->assertSame('neft', BankSettlement::method('NEFT CR-SBIN'));
    }
}
