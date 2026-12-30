<?php

namespace Tests\Feature;

use App\Models\BankStatementLine;
use App\Models\Expense;
use App\Models\OtherReceipt;
use App\Services\BankLineSorter;
use App\Services\ProfitAndLoss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/** Expenses and other income taken from the statement, checked and recorded together. */
class BankSortTest extends TestCase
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

    /** @param array<int, array{0: string, 1: float, 2?: string}> $lines narration, amount (minus is money out), date */
    private function statement(array $lines): void
    {
        $csv = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n";
        $balance = 900000;
        foreach ($lines as $i => $l) {
            $balance += $l[1];
            $csv .= ($l[2] ?? '10/10/2026') . ",{$l[0]},R{$i}," . ($l[1] < 0 ? -$l[1] . ',' : ',' . $l[1]) . ",{$balance}\n";
        }
        $this->post(route('bank.upload'), ['account_name' => 'HDFC', 'file' => UploadedFile::fake()->createWithContent('s' . md5($csv) . '.csv', $csv)])->assertSessionHasNoErrors();
    }

    private function review(): array
    {
        return app()->make(BankLineSorter::class)->review($this->biz->fresh());
    }

    /** @return array<string, array> by narration */
    private function rows(): array
    {
        return $this->review()['rows']->keyBy(fn ($r) => $r['line']->description)->all();
    }

    private function save(array $choices)
    {
        return $this->actingAs($this->owner)->post(route('bank.sort.store'), ['pick' => array_keys($choices), 'as' => $choices]);
    }

    private function id(string $text): int
    {
        return BankStatementLine::where('description', $text)->latest('id')->firstOrFail()->id;
    }

    public function test_lines_are_recognised_from_the_wording(): void
    {
        $want = [
            'BANK CHARGES INCL GST' => [-236, 'bank_charges', true], 'NEFT CHRG INCL GST SEP' => [-17.7, 'bank_charges', true],
            'UPI-RAMESH PATIL-LABOUR CHARGES' => [-900, 'bank_charges', false], 'DTDC COURIER CHARGES' => [-150, 'courier', true],
            'NEFT-SUNITA JOSHI-SHOP RENT OCT' => [-18000, 'rent', true], 'SALARY SEP ANIL' => [-15000, 'salaries', true],
            'MSEDCL BILLDESK' => [-3400, 'utilities', true], 'UPI/HPCL PUMP/PUNE' => [-1200, 'fuel', true],
            'ATM CASH WDL PUNE' => [-5000, 'ignore', true], 'GST PAYMENT CPIN 2610' => [-22000, 'ignore', false], 'CBDT TAX PAYMENT' => [-9000, 'ignore', false],
            'HDFC LOAN EMI 044' => [-12500, null, false], 'UPI/PARENT TEACHER/X' => [-333, null, false], 'UPI/ROHAN' => [-444, null, false],
            'INT.PD 01-07-26 TO 30-09-26' => [1243.5, 'interest', true], 'CASHBACK UPI' => [51, 'incentive', true], 'INCOME TAX REFUND AY26' => [7100, 'tax_refund', true],
            'BY CASH PUNE' => [30000, 'cash_deposit', false], 'RTGS CR VERMA PROJECTS' => [440000, null, false],
        ];
        $this->statement(array_map(fn ($k) => [$k, $want[$k][0]], array_keys($want)));
        $rows = $this->rows();
        foreach ($want as $text => [, $as, $tick]) {
            $this->assertSame([$as, $tick], [$rows[$text]['as'], $rows[$text]['tick']], $text);
        }
    }

    public function test_one_button_records_every_ticked_line(): void
    {
        $this->statement([['BANK CHARGES INCL GST', -236], ['SHOP RENT OCT', -18000], ['INT.PD SAVINGS', 1243.5], ['ATM CASH WDL', -5000], ['UPI/ROHAN', 50000]]);
        $this->get(route('bank.index'))->assertOk()->assertSee(route('bank.sort'));
        $this->get(route('bank.sort'))->assertOk()->assertSee('Record ticked lines')->assertSee('UPI/ROHAN');

        $this->save([$this->id('BANK CHARGES INCL GST') => 'bank_charges', $this->id('SHOP RENT OCT') => 'rent', $this->id('INT.PD SAVINGS') => 'interest', $this->id('ATM CASH WDL') => 'ignore'])
            ->assertRedirect(route('bank.sort'))->assertSessionHas('status', '2 expenses of ₹18,236 added, 1 receipt of ₹1,243.50 added, 1 line left out of the books.');

        $rent = Expense::where('category', 'rent')->sole();
        $this->assertSame(['2026-10-10', '18000.00', 'bank'], [$rent->entry_date->toDateString(), $rent->amount, $rent->payment_method]);
        $this->assertSame('unmatched', BankStatementLine::where('description', 'UPI/ROHAN')->sole()->status);
        $pnl = app(ProfitAndLoss::class)->summary($this->biz->fresh(), Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $this->assertEqualsWithDelta(1243.5 - 18236, $pnl['netProfit'], 0.01);

        // The entry deleted: the line is back to sort.
        $rent->delete();
        $this->get(route('bank.sort'))->assertOk()->assertSee('SHOP RENT OCT');
    }

    public function test_the_choice_is_remembered_for_the_party(): void
    {
        $this->statement([['UPI-MAHESH GUPTA-mahesh.g@okaxis-635412789012-OCT', -2500], ['UPI/ROHAN/1', -100]]);
        $this->save([$this->id('UPI-MAHESH GUPTA-mahesh.g@okaxis-635412789012-OCT') => 'repairs', $this->id('UPI/ROHAN/1') => 'food']);

        $this->statement([['UPI-MAHESH GUPTA-mahesh.g@ybl-998877665544-NOV', -2600, '11/10/2026'], ['UPI/ROHAN/2', -120, '11/10/2026'], ['UPI-MAHESH GUPTA-IN', 700, '11/10/2026']]);
        $rows = $this->rows();
        $this->assertSame(['repairs', true], [$rows['UPI-MAHESH GUPTA-mahesh.g@ybl-998877665544-NOV']['as'], $rows['UPI-MAHESH GUPTA-mahesh.g@ybl-998877665544-NOV']['tick']]);
        // One first name can be two people.
        $this->assertSame(['food', false], [$rows['UPI/ROHAN/2']['as'], $rows['UPI/ROHAN/2']['tick']]);
        // Money from the same person is not that expense.
        $this->assertNull($rows['UPI-MAHESH GUPTA-IN']['as']);

        // Corrected on the expense itself, that is learned; two different answers are not ticked.
        Expense::where('category', 'repairs')->update(['category' => 'contractor']);
        $this->assertSame('contractor', $this->rows()['UPI-MAHESH GUPTA-mahesh.g@ybl-998877665544-NOV']['as']);
        $this->save([$this->id('UPI-MAHESH GUPTA-mahesh.g@ybl-998877665544-NOV') => 'travel']);
        $this->statement([['UPI-MAHESH GUPTA-DEC', -2700, '12/10/2026']]);
        $this->assertSame(['travel', false], [$this->rows()['UPI-MAHESH GUPTA-DEC']['as'], $this->rows()['UPI-MAHESH GUPTA-DEC']['tick']]);
    }

    public function test_another_business_does_not_see_or_teach_these_choices(): void
    {
        $this->statement([['UPI-MAHESH GUPTA-A', -2500]]);
        $line = $this->id('UPI-MAHESH GUPTA-A');
        $other = $this->makeBusiness(['name' => 'Other', 'gstin' => null]);
        $this->actingAs($this->ownerOf($other))->post(route('bank.sort.store'), ['pick' => [$line], 'as' => [$line => 'rent']])->assertSessionHas('error');
        $this->assertSame(0, Expense::count());
        $this->save([$line => 'repairs']);

        $this->biz = $other;
        $this->owner = $this->ownerOf($other);
        $this->actingAs($this->owner);
        $this->statement([['UPI-MAHESH GUPTA-B', -2500]]);
        $this->assertNull($this->rows()['UPI-MAHESH GUPTA-B']['as']);
    }

    public function test_money_that_may_be_in_the_books_is_left_to_the_bank_screen(): void
    {
        $invoice = $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['name' => 'Patil Constructions', 'email' => null]), [$this->line(10000, 18)], ['invoice_date' => '2026-10-02']);
        $this->statement([['NEFT PATIL CONSTRUCTIONS CASHBACK', 11800], ['SHOP RENT', -500], ['NEFT PATIL CONSTRUCTIONS', 50000]]);
        $line = $this->id('NEFT PATIL CONSTRUCTIONS CASHBACK');
        $review = $this->review();
        $this->assertSame(1, $review['elsewhere']);
        $this->assertNotContains($line, $review['rows']->pluck('line.id')->all());
        $this->save([$line => 'incentive'])->assertSessionHas('error');
        $this->assertSame(0, OtherReceipt::count());
        $this->assertEqualsWithDelta(11800, (float) $invoice->fresh()->balance, 0.01);
        // A customer's money is not guessed to be other income.
        $this->assertStringContainsString('your customer Patil Constructions', $this->rows()['NEFT PATIL CONSTRUCTIONS']['note']);

        // The rent entered by hand after the list was opened: not added twice.
        $this->biz->expenses()->create(['user_id' => $this->owner->id, 'entry_date' => '2026-10-09', 'category' => 'rent', 'description' => 'Rent', 'amount' => 500, 'gst_amount' => 0, 'payment_method' => 'upi']);
        $this->save([$this->id('SHOP RENT') => 'rent'])->assertSessionHas('error');
        $this->assertSame(1, Expense::count());
    }

    public function test_a_line_is_recorded_once_and_wrong_types_are_refused(): void
    {
        $this->statement([['SHOP RENT', -18000], ['INT.PD', 90], ['TEA', -20], ['TEA', -20]]);
        $rent = $this->id('SHOP RENT');
        $this->save([$rent => 'rent']);
        $this->save([$rent => 'rent'])->assertSessionHas('error');
        $this->assertSame(1, Expense::count());

        $this->save([$this->id('INT.PD') => 'rent'])->assertSessionHas('error');
        $this->save([$this->id('INT.PD') => 'nonsense'])->assertSessionHas('error');
        $this->save([$this->id('INT.PD') => ''])->assertSessionHas('error');
        $this->post(route('bank.sort.store'), [])->assertSessionHasErrors('pick');
        $this->assertSame(0, OtherReceipt::count());

        // Two equal payments on one day are two expenses.
        $this->save(BankStatementLine::where('description', 'TEA')->pluck('id')->mapWithKeys(fn ($id) => [$id => 'food'])->all());
        $this->assertSame(2, Expense::where('category', 'food')->count());
    }

    public function test_locked_books_are_not_changed(): void
    {
        $this->statement([['SHOP RENT', -18000]]);
        $this->biz->forceFill(['books_locked_until' => '2026-10-10'])->save();
        $this->assertSame([0, 1], [$this->review()['rows']->count(), $this->review()['locked']]);
        $this->owner = $this->owner->fresh();
        $this->save([$this->id('SHOP RENT') => 'rent'])->assertSessionHas('error');
        $this->assertSame(0, Expense::count());
    }

    public function test_a_long_statement_is_shown_in_parts_quickly(): void
    {
        $this->statement(array_map(fn ($i) => ["UPI/PARTY NUMBER {$i}", -100 - $i], range(1, 300)));
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $review = $this->review();
        $this->assertSame([BankLineSorter::SHOWN, 240], [$review['rows']->count(), $review['more']]);
        $this->assertLessThan(BankLineSorter::SHOWN * 10, count(\Illuminate\Support\Facades\DB::getQueryLog()));
    }
}
