<?php

namespace Tests\Feature\Api;

use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/**
 * The phone app's e-way bill, e-invoice, advances, recurring invoices and
 * bank matching. The rules are the website's own (tested there); these check
 * the app's doors onto them: shapes, messages, ownership and team roles.
 */
class ComplianceApiTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private Company $biz;
    private User $owner;
    private Customer $patil;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->biz = $this->makeBusiness(['postal_code' => '411001', 'einvoice_enabled' => true]);
        $this->owner = $this->ownerOf($this->biz);
        $this->patil = $this->customerOf($this->biz, '27', ['name' => 'Patil Constructions', 'gstin' => '27PQRST5678K1Z2',
            'address_line1' => 'Plot 12, MIDC', 'city' => 'Mumbai', 'postal_code' => '400093']);
        // ₹10,000 + 18% = ₹11,800
        $this->invoice = $this->webIssued($this->owner, $this->patil, [$this->line(10000)], ['invoice_date' => '2026-10-02']);
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        CompanyMember::create(['company_id' => $this->biz->id, 'user_id' => $user->id, 'email' => $user->email, 'role' => 'staff', 'token' => \Illuminate\Support\Str::random(40), 'accepted_at' => now()]);
        $user->forceFill(['active_company_id' => $this->biz->id])->save();

        return $user;
    }

    /** The owner of another business, who must get nothing of this one. */
    private function stranger(): User
    {
        return $this->ownerOf($this->makeBusiness(['name' => 'Other firm', 'gstin' => null]));
    }

    public function test_the_eway_bill_is_filled_downloaded_and_recorded(): void
    {
        $url = "/api/invoices/{$this->invoice->id}/eway-bill";
        $this->apiAs($this->owner)->getJson($url)->assertOk()
            ->assertJsonPath('data.writable', true)->assertJsonPath('data.ready', false)
            ->assertJsonPath('data.errors', [])->assertJsonPath('data.to.place', 'Mumbai 400093, Maharashtra');
        $this->apiAs($this->owner)->getJson("$url/json")->assertStatus(422)
            ->assertJsonPath('message', 'Fix the points listed before downloading the e-way bill file.');

        $this->apiAs($this->owner)->postJson("$url/transport", ['transport_mode' => 'Cart'])->assertJsonValidationErrors('transport_mode');
        $this->apiAs($this->owner)->postJson("$url/transport", ['transport_mode' => 'Road', 'vehicle_number' => 'mh 12 ab 1234', 'transport_distance_km' => 150])
            ->assertOk()->assertJsonPath('data.ready', true)->assertJsonPath('data.vehicle_number', 'MH12AB1234');

        $file = json_decode($this->body($this->apiAs($this->owner)->get("/api/invoices/{$this->invoice->id}/eway-bill/json")->assertOk()), true);
        $this->assertSame($this->invoice->invoice_number, $file['billLists'][0]['docNo']);

        $this->apiAs($this->owner)->postJson($url, ['eway_bill_number' => '123'])->assertJsonValidationErrors('eway_bill_number');
        $this->apiAs($this->owner)->postJson($url, ['eway_bill_number' => '3510 0123 4567', 'eway_bill_date' => '2026-10-12', 'eway_bill_valid_until' => '2026-10-13'])
            ->assertOk()->assertJsonPath('data.eway_bill_number', '351001234567')->assertJsonPath('data.eway_bill_valid_until', '2026-10-13');
        $this->apiAs($this->owner)->getJson("/api/invoices/{$this->invoice->id}")->assertOk()
            ->assertJsonPath('data.eway_bill_number', '351001234567')->assertJsonPath('data.can.eway_bill', true)
            ->assertJsonPath('data.can.einvoice', true)->assertJsonPath('data.can.repeat', true);
    }

    public function test_the_einvoice_file_the_irn_and_the_month(): void
    {
        $url = "/api/invoices/{$this->invoice->id}/e-invoice";
        $this->apiAs($this->owner)->getJson($url)->assertOk()->assertJsonPath('data.ready', true)->assertJsonPath('data.supply', 'B2B');
        $file = json_decode($this->body($this->apiAs($this->owner)->get("$url/json")->assertOk()), true);
        $this->assertSame($this->invoice->invoice_number, $file[0]['DocDtls']['No']);

        $this->apiAs($this->owner)->getJson('/api/finance/e-invoices?month=2026-10')->assertOk()
            ->assertJsonPath('data.pending', 1)->assertJsonPath('data.rows.0.customer', 'Patil Constructions');
        $this->assertCount(1, json_decode($this->body($this->apiAs($this->owner)->get('/api/finance/e-invoices/json?month=2026-10')->assertOk()), true));
        $this->apiAs($this->owner)->getJson('/api/finance/e-invoices/json?month=2026-08')->assertStatus(422)
            ->assertJsonPath('message', 'No invoices in this period are ready for an IRN.');

        $irn = str_repeat('ab', 32);
        $this->apiAs($this->owner)->postJson($url, ['irn' => 'short'])->assertJsonValidationErrors('irn');
        // The portal's result file, for the whole month.
        $result = UploadedFile::fake()->createWithContent('result.json', json_encode([['AckNo' => 112610036563310, 'AckDt' => '2026-10-11 10:00:00', 'Irn' => $irn, 'DocNo' => $this->invoice->invoice_number]]));
        $res = $this->apiAs($this->owner)->post('/api/finance/e-invoices/import', ['month' => '2026-10', 'result_file' => $result], ['Accept' => 'application/json'])->assertOk();
        $res->assertJsonPath('saved', $res->json('saved'));
        if (! $res->json('saved')) {
            $this->apiAs($this->owner)->postJson($url, ['irn' => $irn, 'irn_ack_number' => '112610036563310'])->assertOk();
        }
        $this->assertSame($irn, $this->invoice->fresh()->irn);

        // Billing staff record an IRN but do not take one off.
        $staff = $this->staff();
        $this->apiAs($staff)->getJson($url)->assertOk()->assertJsonPath('data.can_remove', false);
        $this->apiAs($staff)->deleteJson($url)->assertForbidden();
        $this->apiAs($staff)->getJson('/api/finance/e-invoices')->assertForbidden();
        $this->apiAs($this->owner)->deleteJson($url)->assertOk()->assertJsonPath('data.irn', null);
        $this->assertNull($this->invoice->fresh()->irn);
    }

    public function test_an_advance_is_recorded_set_against_an_invoice_and_refunded(): void
    {
        $this->apiAs($this->owner)->postJson('/api/advances', ['customer_id' => $this->patil->id])->assertJsonValidationErrors(['received_on', 'amount', 'method']);
        // ₹5,900 for services at 18%: value 5,000, CGST 450, SGST 450.
        $a = $this->apiAs($this->owner)->postJson('/api/advances', ['customer_id' => $this->patil->id, 'received_on' => '2026-10-05', 'amount' => 5900,
            'method' => 'upi', 'supply_kind' => 'services', 'gst_rate' => 18])->assertCreated()->json('data');
        $this->assertMoney(5000, $a['taxable_value']);
        $this->assertMoney(450, $a['cgst']);
        $this->assertMoney(5900, $a['remaining']);
        $this->apiAs($this->owner)->getJson('/api/advances')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('open_total', 5900);

        $this->apiAs($this->owner)->getJson("/api/invoices/{$this->invoice->id}/advances")->assertOk()->assertJsonPath('data.0.id', $a['id']);
        $this->apiAs($this->owner)->postJson("/api/invoices/{$this->invoice->id}/adjust-advance", ['customer_advance_id' => $a['id'], 'amount' => 6000])
            ->assertJsonValidationErrors('amount');
        $this->apiAs($this->owner)->postJson("/api/invoices/{$this->invoice->id}/adjust-advance", ['customer_advance_id' => $a['id'], 'amount' => 2950])->assertOk();
        $this->assertMoney(8850, $this->invoice->fresh()->balance);
        $this->apiAs($this->owner)->deleteJson("/api/advances/{$a['id']}")->assertStatus(422)
            ->assertJsonPath('message', 'This advance is adjusted against an invoice. Reverse that receipt on the invoice first.');

        $refund = $this->apiAs($this->owner)->postJson("/api/advances/{$a['id']}/refunds", ['refunded_on' => '2026-10-12', 'amount' => 2950, 'method' => 'upi'])
            ->assertCreated()->assertJsonPath('data.can_refund', false)->json('data.refunds.0');
        $this->assertStringStartsWith('%PDF', $this->body($this->apiAs($this->owner)->get("/api/advances/{$a['id']}/pdf")->assertOk()));
        $this->assertStringStartsWith('%PDF', $this->body($this->apiAs($this->owner)->get("/api/advances/{$a['id']}/refunds/{$refund['id']}/pdf")->assertOk()));
        $this->apiAs($this->staff())->deleteJson("/api/advances/{$a['id']}/refunds/{$refund['id']}")->assertForbidden();
        $this->apiAs($this->owner)->deleteJson("/api/advances/{$a['id']}/refunds/{$refund['id']}")->assertOk()->assertJsonPath('data.remaining', 2950);
    }

    public function test_an_invoice_repeats_pauses_and_stops(): void
    {
        $url = "/api/invoices/{$this->invoice->id}/recurring";
        $this->apiAs($this->owner)->postJson($url, ['frequency' => 'daily', 'next_on' => '2026-10-01'])->assertJsonValidationErrors(['frequency', 'next_on']);
        $id = $this->apiAs($this->owner)->postJson($url, ['frequency' => 'monthly', 'next_on' => '2026-11-02'])->assertCreated()
            ->assertJsonPath('message', 'A draft copy will be made every month, first on 02 Nov 2026.')->json('data.id');
        // Set again on the same invoice: changed, not a second one.
        $this->apiAs($this->owner)->postJson($url, ['frequency' => 'weekly', 'next_on' => '2026-10-19'])->assertOk()->assertJsonPath('data.id', $id);
        $this->apiAs($this->owner)->getJson('/api/recurring-invoices')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.customer', 'Patil Constructions');
        $this->apiAs($this->owner)->postJson("/api/recurring-invoices/{$id}/toggle")->assertOk()->assertJsonPath('data.active', false);
        $this->apiAs($this->staff())->deleteJson("/api/recurring-invoices/{$id}")->assertForbidden();
        $this->apiAs($this->owner)->deleteJson("/api/recurring-invoices/{$id}")->assertOk();
        $this->apiAs($this->owner)->getJson('/api/recurring-invoices')->assertJsonCount(0, 'data');

        $draft = $this->webDraft($this->owner, $this->patil);
        $this->apiAs($this->owner)->postJson("/api/invoices/{$draft->id}/recurring", ['frequency' => 'monthly', 'next_on' => '2026-11-02'])
            ->assertStatus(422)->assertJsonPath('message', 'Repeat an invoice that is issued and not cancelled.');
    }

    public function test_a_bank_statement_is_read_matched_and_undone(): void
    {
        $csv = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n"
            . "10/10/2026,NEFT CR-SBIN0001234-PATIL CONSTRUCTIONS-N283,N283746,,11800.00,111800.00\n"
            . "11/10/2026,SMS CHRG,000111,17.70,,111782.30\n"
            . "12/10/2026,NEFT CR-SOMEONE ELSE,000999,,999.00,112781.30\n";
        $send = fn (string $body) => $this->apiAs($this->owner)->post('/api/bank', ['account_name' => 'HDFC Current', 'file' => UploadedFile::fake()->createWithContent('st.csv', $body)], ['Accept' => 'application/json']);
        $send('not a statement')->assertStatus(422)->assertJsonValidationErrors('file');
        $send($csv)->assertCreated()->assertJsonPath('left', 3);

        $res = $this->apiAs($this->owner)->getJson('/api/bank')->assertOk()->assertJsonPath('counts.unmatched', 3)->assertJsonPath('any_sure', true);
        $this->assertNotEmpty($res->json('categories.0.label'));
        [$else, $charge, $patil] = $res->json('data');
        $this->assertSame($this->invoice->invoice_number, $patil['open_bills'][0]['number']);

        $match = fn (int $id, array $body) => $this->apiAs($this->owner)->postJson("/api/bank/lines/{$id}/match", $body);
        $match($patil['id'], ['candidate' => 'nothing#1'])->assertStatus(422);
        $match($patil['id'], ['candidate' => $patil['open_bills'][0]['key']])->assertOk();
        $this->assertMoney(0, $this->invoice->fresh()->balance);
        $this->assertSame('2026-10-10', Payment::sole()->received_at->toDateString());

        $match($charge['id'], ['candidate' => 'new-expense', 'category' => 'nope'])->assertJsonValidationErrors(['category', 'description']);
        $match($charge['id'], ['candidate' => 'new-expense', 'category' => 'misc', 'description' => 'SMS charges'])->assertOk()
            ->assertJsonPath('message', 'Expense of ₹17.70 added and matched.');
        $match($else['id'], ['candidate' => 'new-expense', 'category' => 'misc', 'description' => 'x'])->assertStatus(422);
        $this->apiAs($this->owner)->postJson("/api/bank/lines/{$else['id']}/ignore")->assertOk();

        $this->apiAs($this->owner)->getJson('/api/bank?status=matched')->assertJsonPath('counts', ['unmatched' => 0, 'matched' => 2, 'ignored' => 1])
            ->assertJsonPath('data.1.matched.party', 'Patil Constructions');
        $this->apiAs($this->owner)->postJson("/api/bank/lines/{$patil['id']}/unmatch")->assertOk();
        // The receipt is in the books now, so it is offered as the match.
        $this->assertCount(1, $this->apiAs($this->owner)->getJson('/api/bank')->json('data.0.suggestions'));
        $this->apiAs($this->owner)->postJson('/api/bank/auto-match')->assertOk()->assertJsonPath('message', '1 more line matched.');
        $this->apiAs($this->owner)->postJson('/api/bank/settle')->assertOk();

        $this->biz->forceFill(['books_locked_until' => '2026-10-11'])->save();
        $this->apiAs($this->owner)->postJson("/api/bank/lines/{$patil['id']}/unmatch")->assertStatus(422);

        $this->apiAs($this->staff())->getJson('/api/bank')->assertForbidden();
        $this->apiAs($this->owner)->deleteJson('/api/bank/statements/' . $res->json('statements.0.id'))->assertOk();
        $this->assertSame(0, BankStatementLine::count());
        $this->assertSame(1, Payment::count());
    }

    public function test_nothing_opens_for_another_business_or_without_signing_in(): void
    {
        $advance = $this->apiAs($this->owner)->postJson('/api/advances', ['customer_id' => $this->patil->id, 'received_on' => '2026-10-05', 'amount' => 500,
            'method' => 'cash', 'supply_kind' => 'goods'])->assertCreated()->json('data.id');
        $repeat = $this->apiAs($this->owner)->postJson("/api/invoices/{$this->invoice->id}/recurring", ['frequency' => 'monthly', 'next_on' => '2026-11-02'])->json('data.id');
        $csv = "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n10/10/2026,NEFT CR-X,N1,,50.00,150.00\n";
        $this->apiAs($this->owner)->post('/api/bank', ['account_name' => 'HDFC', 'file' => UploadedFile::fake()->createWithContent('s.csv', $csv)], ['Accept' => 'application/json'])->assertCreated();
        $line = BankStatementLine::sole();

        $i = $this->invoice->id;
        $calls = [
            ['GET', "/api/invoices/$i/eway-bill"], ['GET', "/api/invoices/$i/eway-bill/json"], ['POST', "/api/invoices/$i/eway-bill/transport"], ['POST', "/api/invoices/$i/eway-bill"],
            ['GET', "/api/invoices/$i/e-invoice"], ['GET', "/api/invoices/$i/e-invoice/json"], ['POST', "/api/invoices/$i/e-invoice"], ['DELETE', "/api/invoices/$i/e-invoice"],
            ['GET', "/api/invoices/$i/advances"], ['POST', "/api/invoices/$i/adjust-advance"], ['POST', "/api/invoices/$i/recurring"],
            ['GET', "/api/advances/$advance"], ['GET', "/api/advances/$advance/pdf"], ['DELETE', "/api/advances/$advance"], ['POST', "/api/advances/$advance/refunds"],
            ['POST', "/api/recurring-invoices/$repeat/toggle"], ['DELETE', "/api/recurring-invoices/$repeat"],
            ['POST', "/api/bank/lines/{$line->id}/match"], ['POST', "/api/bank/lines/{$line->id}/unmatch"], ['POST', "/api/bank/lines/{$line->id}/ignore"], ['DELETE', "/api/bank/statements/{$line->bank_statement_id}"],
        ];
        $stranger = $this->stranger();
        foreach ($calls as [$verb, $url]) {
            $this->assertContains($this->apiAs($stranger)->json($verb, $url)->status(), [403, 404], "$verb $url answered another business");
        }
        $this->assertSame('unmatched', $line->fresh()->status);
        $this->assertNotNull(CustomerAdvance::find($advance));

        $this->app['auth']->forgetGuards();
        foreach (array_merge($calls, [['GET', '/api/bank'], ['POST', '/api/bank'], ['POST', '/api/bank/settle'], ['POST', '/api/bank/auto-match'], ['GET', '/api/advances'], ['POST', '/api/advances'], ['GET', '/api/recurring-invoices'], ['GET', '/api/finance/e-invoices'], ['POST', '/api/finance/e-invoices/import']]) as [$verb, $url]) {
            $this->json($verb, $url)->assertUnauthorized();
        }
    }

    public function test_the_spoken_bill_hands_the_app_whole_records(): void
    {
        $this->productOf($this->biz, ['name' => 'Computers', 'rate' => 40000]);
        $res = $this->apiAs($this->owner)->postJson('/api/invoices/spoken', [
            'text' => 'sold 3 commuters to patel constructions for 90000',
            'alternatives' => ['Sold 3 computers to Patil Constructions for 90000 rupees with GST 18%'],
        ])->assertOk();
        $res->assertJsonPath('data.ok', true)->assertJsonPath('data.customer.record.name', 'Patil Constructions')
            ->assertJsonPath('data.customer.record.state.name', 'Maharashtra')->assertJsonPath('data.lines.0.cess_rate', 0);
        $this->apiAs($this->owner)->postJson('/api/invoices/spoken', ['text' => 'x', 'alternatives' => ['a', 'b', 'c', 'd', 'e']])->assertStatus(422);
    }

    public function test_the_customer_list_says_what_each_one_owes_and_since_when(): void
    {
        $this->invoice->forceFill(['due_date' => \Illuminate\Support\Carbon::parse(Invoice::todayInIndia())->subDays(6)])->save();
        $quiet = $this->customerOf($this->biz, '27', ['name' => 'Quiet Traders']);

        $rows = collect($this->apiAs($this->owner)->getJson('/api/customers')->assertOk()->json('data'))->keyBy('id');
        $this->assertEquals(11800, $rows[$this->patil->id]['outstanding']);
        $this->assertSame(6, $rows[$this->patil->id]['overdue_days']);
        $this->assertEquals(0, $rows[$quiet->id]['outstanding']);
        $this->assertSame(0, $rows[$quiet->id]['overdue_days']);

        // The website's list shows the same amount; a single customer has no such field.
        $this->actingAs($this->owner)->get('/customers')->assertOk()->assertSee('11,800');
        $this->assertArrayNotHasKey('outstanding', $this->apiAs($this->owner)->getJson("/api/customers/{$quiet->id}")->assertOk()->json('data'));
    }
}
