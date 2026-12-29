<?php

namespace Tests\Feature;

use App\Models\BankStatementLine;
use App\Models\User;
use App\Services\BankStatementReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Bank statements as banks give them. The files in tests/Fixtures/bank are
 * made up; each holds the same 75 lines as truth.json: date, narration,
 * reference, money out, money in, balance.
 */
class BankStatementFormatsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'demo1234';

    public static function files(): array
    {
        return collect(['sbi.pdf', 'middle.pdf', 'icici.pdf', 'kotak.pdf', 'left_newest.pdf', 'edge.pdf', 'rotated_view.pdf', 'pw_rc4_40.pdf', 'pw_aes_128.pdf', 'pw_aes_256.pdf',
            'xls_text.xls', 'xls_dates.xls', 'webpage.xls', 'tab_utf16.xls', 'xml2003.xls', 'fixed.txt', 'bank.ofx', 'bank.sta'])
            ->mapWithKeys(fn ($f) => [$f => [$f]])->all();
    }

    private function file(string $name): UploadedFile
    {
        return new UploadedFile(base_path('tests/Fixtures/bank/' . $name), $name, null, null, true);
    }

    #[DataProvider('files')]
    public function test_every_line_is_read_exactly(string $name): void
    {
        $truth = json_decode(file_get_contents(base_path('tests/Fixtures/bank/truth.json')), true);
        $truth = $name === 'left_newest.pdf' ? array_reverse($truth) : $truth;
        $reader = new BankStatementReader();
        $lines = $reader->read($this->file($name), self::PASSWORD);

        $this->assertCount(count($truth), $lines);
        $letters = fn ($s) => preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
        foreach ($truth as $i => [$date, $narration, , $out, $in, $balance]) {
            $l = $lines[$i];
            $this->assertSame([$date, round($out, 2), round($in, 2)], [$l['date'], round($l['debit'], 2), round($l['credit'], 2)], "$name line $i");
            $this->assertSame($letters($narration), $letters($l['description']), "$name line $i");
            if ($l['balance'] !== null) {
                $this->assertEqualsWithDelta($balance, $l['balance'], 0.001, "$name line $i");
            }
        }
        $this->assertSame(0, $reader->unreadable);
        $this->assertSame(0, $reader->doubtful);
    }

    public function test_old_excel_uploads_and_the_same_period_as_pdf_adds_nothing(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();
        $post = fn (string $f) => $this->actingAs($user)->post(route('bank.upload'), ['account_name' => 'SVC Bank', 'file' => $this->file($f)]);

        $post('xls_text.xls')->assertSessionHasNoErrors();
        $this->assertSame(75, BankStatementLine::count());
        $post('middle.pdf')->assertSessionHasNoErrors();
        $this->assertSame(75, BankStatementLine::count());
        $this->assertStringContainsString('Nothing new in this file', session('status'));

        // The same money in another account is another line.
        $this->actingAs($user)->post(route('bank.upload'), ['account_name' => 'Other Bank', 'file' => $this->file('middle.pdf')]);
        $this->assertSame(150, BankStatementLine::count());
    }

    public function test_a_locked_pdf_asks_for_its_password_and_does_not_keep_it(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();
        $send = fn (?string $p) => $this->actingAs($user)->from(route('bank.index'))
            ->post(route('bank.upload'), ['account_name' => 'HDFC', 'file' => $this->file('pw_aes_256.pdf'), 'statement_password' => $p]);

        $send(null)->assertSessionHasErrors(['file' => 'This PDF opens with a password. Enter the password your bank gave for it and upload the file again.']);
        $send('wrong-one')->assertSessionHasErrors('file');
        $this->assertArrayNotHasKey('statement_password', session()->getOldInput());
        $this->assertSame('HDFC', session()->getOldInput('account_name'));
        $this->assertSame(0, BankStatementLine::count());
        $send(self::PASSWORD)->assertSessionHasNoErrors();
        $this->assertSame(75, BankStatementLine::count());
    }

    public function test_the_app_can_send_a_locked_pdf(): void
    {
        $user = User::factory()->create();
        $user->ensureCompany();
        Sanctum::actingAs($user);
        $this->post('/api/bank', ['account_name' => 'HDFC', 'file' => $this->file('pw_aes_128.pdf'), 'statement_password' => self::PASSWORD], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(75, BankStatementLine::count());
    }

    public function test_a_scan_says_what_to_do(): void
    {
        $this->expectExceptionMessage('This PDF is a scan or a photo');
        (new BankStatementReader())->read($this->file('scan.pdf'));
    }

    public function test_an_amount_that_does_not_fit_the_balance_is_pointed_out(): void
    {
        $rows = "Date         Narration            Withdrawal      Deposit      Balance\n"
            . "01/10/2026   OPENING ENTRY                         500.00       500.00\n"
            . "02/10/2026   CHQ PAID                 100.00                    400.00\n"
            . "03/10/2026   UPI SAMPLE                            250.00       700.00\n"
            . "04/10/2026   SMS CHARGES               50.00                    650.00\n";
        $reader = new BankStatementReader();
        $lines = $reader->read(UploadedFile::fake()->createWithContent('s.txt', $rows));
        $this->assertCount(4, $lines);
        $this->assertSame(1, $reader->doubtful);
    }

    /** An overdraft printed without a minus: money in and out stay under their headings. */
    public function test_an_overdraft_does_not_turn_the_sides_round(): void
    {
        $rows = "Date         Narration            Debit           Credit       Balance\n"
            . "01/10/2026   CHQ PAID                 100.00                   5,100.00\n"
            . "02/10/2026   CHQ PAID                 200.00                   5,300.00\n"
            . "03/10/2026   NEFT SAMPLE                         1,000.00      4,300.00\n";
        $lines = (new BankStatementReader())->read(UploadedFile::fake()->createWithContent('od.txt', $rows));
        $this->assertSame([[100.0, 0.0], [200.0, 0.0], [0.0, 1000.0]], array_map(fn ($l) => [$l['debit'], $l['credit']], $lines));
    }

    /** @return array{0: User, 1: \App\Models\Company} */
    private function books(string $csv, array $expenses): array
    {
        $user = User::factory()->create();
        $company = $user->ensureCompany();
        foreach ($expenses as [$date, $amount, $what]) {
            $company->expenses()->create(['user_id' => $user->id, 'entry_date' => $date, 'category' => array_key_first(config('expense_categories')), 'description' => $what,
                'amount' => $amount, 'gst_amount' => 0, 'is_interstate' => false, 'itc_eligible' => true, 'payment_method' => 'bank']);
        }
        $this->actingAs($user)->post(route('bank.upload'), ['account_name' => 'SVC', 'file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Particulars,Debit,Credit,Balance\n" . $csv)])
            ->assertSessionHasNoErrors();

        return [$user, $company];
    }

    public function test_an_entry_goes_to_the_line_of_its_own_date_not_the_first_of_that_amount(): void
    {
        $this->books("24/12/2026,NEFT-SAMPLE,1000,,9000\n26/12/2026,UPI/DR/ADS,1000,,8000\n", [['2026-12-26', 1000, 'Ads']]);
        $this->assertSame(['2026-12-26'], BankStatementLine::where('status', 'matched')->get()->map(fn ($l) => $l->txn_date->toDateString())->all());
    }

    public function test_an_entry_equally_near_two_lines_is_left_to_the_user(): void
    {
        $this->books("24/12/2026,NEFT-SAMPLE,1000,,9000\n26/12/2026,UPI/DR/ADS,1000,,8000\n", [['2026-12-25', 1000, 'Ads']]);
        $this->assertSame(0, BankStatementLine::where('status', 'matched')->count());
    }

    public function test_the_payment_number_is_taken_from_the_narration(): void
    {
        $in = fn ($s) => \App\Services\BankSettlement::referenceIn($s);
        $this->assertSame('630157675974', $in('UPI/CR/630157675974/SAMPLE/UBIN/UPI'));
        $this->assertSame('ICICH26302587773', $in('RTGS-ICICH26302587773-SAMPLE INFO-ICIC'));
        $this->assertSame('SVCB026358244505', $in('NB:NEFT-SVCB026358244505-SAMPLE-KKBK'));
        $this->assertNull($in('BY O/W CLG, 122585,SAMPLE INFONET'));
        $this->assertNull($in('CASH DEPOSIT 9876543210'));
    }

    public function test_a_file_over_the_limit_is_explained_in_plain_words(): void
    {
        $user = User::factory()->create();
        $company = \App\Models\Company::factory()->recycle($user)->create();
        $user->forceFill(['active_company_id' => $company->id])->save();
        $say = 'This file is larger than 10 MB. Download the statement for fewer months and upload each part.';

        $this->actingAs($user)->post(route('bank.upload'), ['account_name' => 'SVC', 'file' => UploadedFile::fake()->create('year.pdf', 10241)])
            ->assertSessionHasErrors(['file' => $say]);
        // Larger than PHP itself accepts: the file never arrives.
        $this->actingAs($user)->post(route('bank.upload'), ['account_name' => 'SVC', 'file' => new UploadedFile(__FILE__, 'year.pdf', null, UPLOAD_ERR_INI_SIZE, true)])
            ->assertSessionHasErrors(['file' => $say]);
        $this->actingAs($user)->get(route('bank.index'))->assertOk()->assertSee('up to 10 MB');
        $this->assertStringContainsString('File too large', view('errors.413')->render());
    }
}
