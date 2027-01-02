<?php

namespace Tests\Feature\Audit\Files;

use App\Models\AdvanceRefund;
use App\Models\BankStatementLine;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Services\BankReconciler;
use App\Services\BankStatementReader;
use App\Services\EInvoiceJson;
use App\Services\EwayBillJson;
use App\Services\TallyExport;
use Illuminate\Http\UploadedFile;
use Tests\Feature\TaxCategories\TaxCategoryTestCase;

/** Files made for, or read from, other systems: accounting software, the two GST portals and the bank. */
class AccountingPortalAndBankFilesTest extends TaxCategoryTestCase
{
    private function books(): \SimpleXMLElement
    {
        $xml = simplexml_load_string(app(TallyExport::class)->build($this->company, ...$this->december()));
        $this->assertNotFalse($xml);
        foreach ($xml->xpath('//VOUCHER') as $v) {
            $sum = 0;
            foreach ($v->{'ALLLEDGERENTRIES.LIST'} as $e) {
                $sum += (float) $e->AMOUNT;
                $this->assertSame((float) $e->AMOUNT < 0 ? 'Yes' : 'No', (string) $e->ISDEEMEDPOSITIVE);
            }
            $this->assertEqualsWithDelta(0, $sum, 0.001, "{$v['VCHTYPE']} {$v->VOUCHERNUMBER} balances");
        }

        return $xml;
    }

    /** @return array<string, float> ledger => amount, debits negative */
    private function entries(\SimpleXMLElement $xml, string $type): array
    {
        $out = [];
        foreach ($xml->xpath("//VOUCHER[@VCHTYPE=\"{$type}\"]/ALLLEDGERENTRIES.LIST") as $e) {
            $out[(string) $e->LEDGERNAME] = round(($out[(string) $e->LEDGERNAME] ?? 0) + (float) $e->AMOUNT, 2);
        }

        return $out;
    }

    private function pay(Invoice $invoice, float $amount, string $method): void
    {
        $this->actingAs($this->user)->post(route('invoices.payments', $invoice), ['amount' => $amount, 'received_at' => '2026-12-12', 'method' => $method])
            ->assertSessionHasNoErrors();
    }

    private function advance(string $method): CustomerAdvance
    {
        $this->actingAs($this->user)->post(route('advances.store'), ['customer_id' => $this->registered->id, 'received_on' => '2026-12-05', 'amount' => 5000,
            'method' => $method, 'supply_kind' => 'goods', 'gst_rate' => 18, 'description' => 'Advance'])->assertSessionHasNoErrors();

        return CustomerAdvance::firstOrFail();
    }

    public function test_an_advance_is_cash_on_the_day_it_came_and_setting_it_off_moves_none(): void
    {
        $advance = $this->advance('cash');
        $invoice = $this->issue($this->registered, [$this->line(1000, 18)]);
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $invoice), ['customer_advance_id' => $advance->id, 'advance_id' => $advance->id, 'amount' => 1180])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('advances.refunds.store', $advance), ['refunded_on' => '2026-12-15', 'amount' => 820, 'method' => 'neft'])
            ->assertSessionHasNoErrors();

        $xml = $this->books();
        $this->assertSame(['Raj Traders' => 5000.0, 'Cash' => -5000.0], $this->entries($xml, 'Receipt'));
        $this->assertSame(['Raj Traders' => 0.0], $this->entries($xml, 'Journal'));
        $this->assertSame(['Raj Traders' => -820.0, 'Bank Account' => 820.0], $this->entries($xml, 'Payment'));
        $this->assertSame('20261205', (string) $xml->xpath('//VOUCHER[@VCHTYPE="Receipt"]')[0]->DATE);
    }

    public function test_a_customer_called_cash_is_not_the_cash_book_and_names_differ_by_more_than_capitals(): void
    {
        $this->walkIn->update(['name' => 'CASH']);
        $invoice = $this->issue($this->walkIn->fresh(), [$this->line(1000, 18)]);
        $this->pay($invoice, 1180, 'cash');
        $this->assertSame(['CASH (customer)' => 1180.0, 'Cash' => -1180.0], $this->entries($this->books(), 'Receipt'));

        $this->walkIn->update(['name' => 'RAJ TRADERS']);
        $this->issue($this->registered, [$this->line(500, 18)]);
        $this->issue($this->walkIn->fresh(), [$this->line(700, 18)]);
        $names = array_map(fn ($n) => mb_strtolower((string) $n), $this->books()->xpath('//LEDGER/@NAME'));
        $this->assertSame($names, array_unique($names));
    }

    public function test_a_refund_is_a_payment_and_cess_given_back_goes_to_cess(): void
    {
        $invoice = $this->issue($this->registered, [$this->line(1000, 40, 'taxable', ['cess_rate' => 12])]);
        $this->pay($invoice, 1520, 'upi');
        $this->actingAs($this->user)->post(route('credit-notes.store', $invoice), ['credit_note_date' => '2026-12-12', 'reason' => 'post_sale_discount', 'amount' => 1520])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('invoices.refunds', $invoice), ['refund_amount' => 1520, 'refunded_at' => '2026-12-13', 'refund_method' => 'upi'])
            ->assertSessionHasNoErrors();

        $xml = $this->books();
        $note = $this->entries($xml, 'Credit Note');
        $this->assertSame(-120.0, $note['Output Cess']);
        $this->assertArrayNotHasKey('Round Off', $note);
        $this->assertSame(['Raj Traders' => -1520.0, 'Bank Account' => 1520.0], $this->entries($xml, 'Payment'));
    }

    public function test_portal_files_carry_the_business_as_printed_on_the_invoice(): void
    {
        $this->company->forceFill(['postal_code' => null])->save();
        $invoice = $this->issue($this->registered, [$this->line(1000, 18)]);
        $was = $this->company->fresh();
        $this->company->forceFill(['name' => 'New Name Pvt Ltd', 'gstin' => '27ZZZZZ9999Z1Z5', 'postal_code' => '400001'])->save();
        $invoice = Invoice::findOrFail($invoice->id);

        $seller = app(EInvoiceJson::class)->build($invoice)['SellerDtls'];
        $eway = app(EwayBillJson::class)->build($invoice);
        $this->assertSame([$was->gstin, $was->name], [$seller['Gstin'], $seller['LglNm']]);
        $this->assertSame([$was->gstin, $was->name], [$eway['userGstin'], $eway['fromTrdName']]);
        $this->assertSame([400001, 400001], [$seller['Pin'], $eway['fromPincode']], 'a PIN code left blank then is filled from today');
    }

    public function test_an_exempt_bill_of_supply_needs_no_e_invoice_and_travels_as_one(): void
    {
        $invoice = $this->issue($this->registered, [$this->line(1000, 0, 'exempt')]);
        $this->assertSame('Bill of Supply', $invoice->documentTitle());
        $this->assertFalse(EInvoiceJson::covers($invoice));
        $this->assertStringContainsString('bill of supply', implode(' ', app(EInvoiceJson::class)->check($invoice)['errors']));
        $this->assertSame('BIL', app(EwayBillJson::class)->build($invoice)['docType']);
        $this->assertTrue(EInvoiceJson::covers($this->issue($this->registered, [$this->line(1000, 18)])));
    }

    private function file(string $text, string $name = 's.csv'): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'bank'), $text);

        return new UploadedFile($path, $name, 'text/plain', null, true);
    }

    private function upload(string $text, string $name = 's.csv'): void
    {
        $this->actingAs($this->user)->post(route('bank.upload'), ['account_name' => 'HDFC', 'file' => $this->file($text, $name)])->assertSessionHasNoErrors();
    }

    public function test_a_line_already_on_file_does_not_hide_another_of_the_same_money(): void
    {
        $head = "Date,Narration,Debit,Credit,Balance\n";
        $ram = "18/12/2026,CHQ 1 RAM,500.00,,500.00\n";
        $back = "18/12/2026,CHQ 1 RETURN,,500.00,1000.00\n";
        $this->upload($head . $ram . $back);
        $this->upload($head . "18/12/2026,CHQ 2 SHYAM,500.00,,500.00\n" . $back . $ram);
        $this->assertEqualsCanonicalizing(['CHQ 1 RAM', 'CHQ 1 RETURN', 'CHQ 2 SHYAM'], BankStatementLine::pluck('description')->all());
    }

    public function test_the_same_days_in_a_file_without_balances_are_not_saved_twice(): void
    {
        $ofx = fn (string $lines) => "OFXHEADER:100\n<OFX><BANKTRANLIST>{$lines}</BANKTRANLIST></OFX>";
        $line = fn (string $day, string $amount, string $name) => "<STMTTRN><TRNTYPE>X<DTPOSTED>{$day}<TRNAMT>{$amount}<FITID>{$day}<NAME>{$name}</STMTTRN>";
        $this->upload("Date,Narration,Ref,Debit,Credit,Balance\n15/12/2026,UPI RAM,1,,500.00,1500.00\n16/12/2026,NEFT X,2,200.00,,1300.00\n");
        $this->upload($ofx($line('20261215', '500.00', 'UPI RAM') . $line('20261215', '500.00', 'UPI SITA') . $line('20261216', '-200.00', 'NEFT X')), 's.ofx');
        $this->assertEqualsCanonicalizing(['UPI RAM', 'NEFT X', 'UPI SITA'], BankStatementLine::pluck('description')->all());
    }

    public function test_an_advance_paid_back_matches_its_bank_line(): void
    {
        $advance = $this->advance('upi');
        $this->actingAs($this->user)->post(route('advances.refunds.store', $advance), ['refunded_on' => '2026-12-10', 'amount' => 5000, 'method' => 'neft', 'reference_number' => 'N123456'])
            ->assertSessionHasNoErrors();
        $this->upload("Date,Narration,Debit,Credit,Balance\n05/12/2026,UPI RAJ TRADERS,,5000.00,6000.00\n10/12/2026,NEFT N123456 RAJ TRADERS,5000.00,,1000.00\n");
        $line = BankStatementLine::where('debit', '>', 0)->firstOrFail();
        $this->assertSame('matched', $line->status);
        $this->assertInstanceOf(AdvanceRefund::class, $line->matched);
        $this->assertStringContainsString('Advance paid back', BankReconciler::label($line->matched));
        $this->get(route('bank.index', ['account' => 'HDFC']))->assertOk();
    }

    public function test_opening_and_closing_rows_and_a_minus_at_the_end_are_read_right(): void
    {
        $read = fn (string $text) => array_map(fn ($l) => [$l['debit'], $l['credit'], $l['balance']], (new BankStatementReader())->read($this->file($text)));
        $this->assertSame([[0.0, 500.0, 10500.0]], $read("Date,Particulars,Debit,Credit,Balance\n01/12/2026,Opening Balance,,10000,10000\n01/12/2026,UPI,,500.00,10500\n31/12/2026,Closing Balance,,10500,10500\n"));
        $this->assertSame([[1500.0, 0.0, 100.0], [0.0, 200.0, 300.0]], $read("Date,Narration,Amount,Balance\n01/12/2026,NEFT,\"1,500.00-\",100\n02/12/2026,UPI,200.00,300\n"));
        $this->assertSame([[250.0, 0.0, 750.0]], $read("Tran Date,CHQNO,PARTICULARS,DR,CR,BAL,SOL\n01-12-2026,,UPI/P2M,250.00,,750.00,123\n"));
    }
}
