<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseBill;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/**
 * An accountant's check of one month of books (Dec 2026).
 *
 * Kiran Hardware, Pune (27), keeps October 2026 in Apna Invoice. Every entry
 * goes in through the same screens a user fills, and every figure expected
 * here was worked out by hand, on paper, from the vouchers below. Nothing is
 * read back from the app to decide what "right" is.
 *
 * Vouchers
 *   Items     A  PVC pipe 4 inch, 39172390, NOS, 18%, opening 100 at 300
 *             B  Knapsack sprayer, 84248200, NOS, 5%, opening 0
 *   Sales     S1 03 Oct Patil Constructions (27, regd)  20 A at 500            10,000 + 900 + 900        = 11,800
 *             S2 05 Oct Bengaluru Builders (29, regd)   10 A at 500, 4 B at 1,250  10,000 + IGST 1,150   = 11,150
 *             S3 08 Oct Ramesh (27, no GSTIN)           3 B at 1,333.33        3,999.99 + 100 + 100 + 0.01 = 4,200
 *             S4 12 Oct Delhi Decor (07, no GSTIN)      installation 1,00,000  + IGST 18,000             = 1,18,000
 *             S5 20 Oct Patil Constructions             10 A at 500 = 5,900, cancelled 21 Oct
 *             D1 draft, never issued
 *   Receipts  S1 10 Oct 11,800 of which TDS 10 (bank 11,790); S2 18 Oct 5,000; S3 08 Oct cash 4,200
 *   Credit    CN1 22 Oct on S2: 2 A returned             1,000 + IGST 180       = 1,180
 *   Advance   25 Oct Patil Constructions 2,360 for services at 18%  (2,000 + 180 + 180)
 *   Purchases P1 02 Oct Pune Pipes (27, regd)   50 A at 320   16,000 + 1,440 + 1,440 = 18,880
 *             P2 04 Oct Surat Sprayers (24)     20 B at 900   18,000 + IGST 900      = 18,900
 *             P3 09 Oct Pune Pipes, stationery  2,000 + 180 + 180 = 2,360, no input credit
 *   Paid out  P1 15 Oct 10,000; P2 20 Oct 18,900
 *   Supplier credit note 23 Oct on P1: 5 A sent back  1,600 + 288 = 1,888
 *   Expenses  01 Oct rent 15,000; 28 Oct electricity 2,300; 11 Oct cash memo tea 450
 *   Stock     16 Oct 2 A damaged, written off
 */
class AccountantBooksDec2026Test extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private $owner;
    private array $doc = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->travelTo(Carbon::parse('2026-11-05 11:00:00', 'Asia/Kolkata'));
        $this->biz = $this->makeBusiness(['name' => 'Kiran Hardware']);
        $this->owner = $this->ownerOf($this->biz);
        $this->enterOctober();
    }

    private function post_(string $route, $param, array $data)
    {
        return $this->actingAs($this->owner)->post($param === null ? route($route) : route($route, $param), $data)->assertSessionHasNoErrors();
    }

    private function enterOctober(): void
    {
        $o = $this->owner;
        $this->post_('products.store', null, ['name' => 'PVC pipe 4 inch', 'kind' => 'goods', 'hsn_sac' => '39172390', 'unit' => 'NOS', 'rate' => 500, 'gst_rate' => 18, 'is_active' => 1, 'track_stock' => 1, 'opening_stock' => 100, 'purchase_rate' => 300]);
        $this->post_('products.store', null, ['name' => 'Knapsack sprayer', 'kind' => 'goods', 'hsn_sac' => '84248200', 'unit' => 'NOS', 'rate' => 1250, 'gst_rate' => 5, 'is_active' => 1, 'track_stock' => 1, 'opening_stock' => 0]);
        $a = Product::where('name', 'PVC pipe 4 inch')->firstOrFail();
        $b = Product::where('name', 'Knapsack sprayer')->firstOrFail();
        $lineA = fn (float $qty) => ['product_id' => $a->id, 'description' => 'PVC pipe 4 inch', 'hsn_sac' => '39172390', 'quantity' => $qty, 'unit' => 'NOS', 'rate' => 500, 'gst_rate' => 18];
        $lineB = fn (float $qty, float $rate) => ['product_id' => $b->id, 'description' => 'Knapsack sprayer', 'hsn_sac' => '84248200', 'quantity' => $qty, 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => 5];

        $patil = $this->customerOf($this->biz, '27', ['name' => 'Patil Constructions', 'gstin' => '27AAACT2727Q1ZW']);
        $blr = $this->customerOf($this->biz, '29', ['name' => 'Bengaluru Builders', 'gstin' => '29ABCDE1234F1ZW', 'phone' => '9876500002', 'email' => null]);
        $ramesh = $this->customerOf($this->biz, '27', ['name' => 'Ramesh', 'phone' => '9876500003', 'email' => null]);
        $delhi = $this->customerOf($this->biz, '07', ['name' => 'Delhi Decor', 'phone' => '9876500004', 'email' => null]);

        // Purchases first: the goods have to be on the shelf before they are sold.
        $this->post_('vendors.store', null, ['name' => 'Pune Pipes', 'gstin' => '27PQRST5678K1Z2', 'phone' => '02024400001']);
        $this->post_('vendors.store', null, ['name' => 'Surat Sprayers', 'gstin' => '24ABCDE1234F1Z6', 'phone' => '02612440002']);
        $pp = Vendor::where('name', 'Pune Pipes')->firstOrFail();
        $ss = Vendor::where('name', 'Surat Sprayers')->firstOrFail();
        $this->post_('purchases.store', null, ['vendor_id' => $pp->id, 'bill_number' => 'PP/101', 'bill_date' => '2026-10-02', 'itc_eligible' => 1,
            'items' => [['product_id' => $a->id, 'description' => 'PVC pipe 4 inch', 'hsn_sac' => '39172390', 'quantity' => 50, 'unit' => 'NOS', 'rate' => 320, 'gst_rate' => 18]]]);
        $this->post_('purchases.store', null, ['vendor_id' => $ss->id, 'bill_number' => 'SS/77', 'bill_date' => '2026-10-04', 'itc_eligible' => 1,
            'items' => [['product_id' => $b->id, 'description' => 'Knapsack sprayer', 'hsn_sac' => '84248200', 'quantity' => 20, 'unit' => 'NOS', 'rate' => 900, 'gst_rate' => 5]]]);
        $this->post_('purchases.store', null, ['vendor_id' => $pp->id, 'bill_number' => 'PP/118', 'bill_date' => '2026-10-09', 'itc_eligible' => 0, 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Stationery', 'hsn_sac' => '48201090', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 2000, 'gst_rate' => 18]]]);
        $p1 = PurchaseBill::where('bill_number', 'PP/101')->firstOrFail();
        $p2 = PurchaseBill::where('bill_number', 'SS/77')->firstOrFail();
        $p3 = PurchaseBill::where('bill_number', 'PP/118')->firstOrFail();

        $s1 = $this->webIssued($o, $patil, [$lineA(20)], ['invoice_date' => '2026-10-03', 'due_date' => '2026-11-02']);
        $s2 = $this->webIssued($o, $blr, [$lineA(10), $lineB(4, 1250)], ['invoice_date' => '2026-10-05', 'due_date' => '2026-11-04']);
        $s3 = $this->webIssued($o, $ramesh, [$lineB(3, 1333.33)], ['invoice_date' => '2026-10-08', 'due_date' => '2026-10-08']);
        $s4 = $this->webIssued($o, $delhi, [['description' => 'Pipe installation at site', 'hsn_sac' => '995461', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 100000, 'gst_rate' => 18]], ['invoice_date' => '2026-10-12', 'due_date' => '2026-10-27']);
        $s5 = $this->webIssued($o, $patil, [$lineA(10)], ['invoice_date' => '2026-10-20', 'due_date' => '2026-11-19']);
        $this->post_('invoices.cancel', $s5, ['cancellation_reason' => 'Order withdrawn by the customer']);
        $d1 = $this->webDraft($o, $patil, [$lineA(1)], ['invoice_date' => '2026-10-30']);

        $this->webPay($o, $s1, 11800, ['method' => 'neft', 'received_at' => '2026-10-10', 'tds_amount' => 10, 'tds_section' => '194Q', 'tds_rate' => 0.1])->assertSessionHasNoErrors();
        $this->webPay($o, $s2, 5000, ['method' => 'upi', 'received_at' => '2026-10-18'])->assertSessionHasNoErrors();
        $this->webPay($o, $s3, 4200, ['method' => 'cash', 'received_at' => '2026-10-08'])->assertSessionHasNoErrors();

        $pipeLine = $s2->items()->where('product_id', $a->id)->firstOrFail();
        $this->post_('credit-notes.store', $s2, ['credit_note_date' => '2026-10-22', 'reason' => 'sales_return', 'lines' => [$pipeLine->id => 2]]);

        $this->post_('advances.store', null, ['customer_id' => $patil->id, 'received_on' => '2026-10-25', 'amount' => 2360, 'method' => 'upi',
            'reference_number' => 'UTR-ADV-1', 'supply_kind' => 'services', 'gst_rate' => 18, 'description' => 'Site survey, to be billed in November']);

        $this->post_('purchases.payments.store', $p1, ['amount' => 10000, 'method' => 'neft', 'paid_on' => '2026-10-15', 'reference_number' => 'UTR-PP-1']);
        $this->post_('purchases.payments.store', $p2, ['amount' => 18900, 'method' => 'neft', 'paid_on' => '2026-10-20']);
        $p1Line = $p1->items()->firstOrFail();
        $this->post_('purchases.notes.store', $p1, ['kind' => 'credit', 'note_number' => 'PP/CN/9', 'note_date' => '2026-10-23', 'reason' => 'purchase_return',
            'taxable_value' => 1600, 'tax' => 288, 'returned' => [$p1Line->id => 5]]);

        $this->post_('finance.expenses.store', null, ['entry_date' => '2026-10-01', 'category' => 'rent', 'description' => 'Shop rent October', 'amount' => 15000, 'payment_method' => 'bank']);
        $this->post_('finance.expenses.store', null, ['entry_date' => '2026-10-28', 'category' => 'utilities', 'description' => 'Electricity bill', 'amount' => 2300, 'payment_method' => 'cash']);
        $this->post_('finance.cash-memos.store', null, ['memo_date' => '2026-10-11', 'seller_name' => 'Ganesh Tea Stall', 'payment_mode' => 'cash', 'gst_rate' => 0, 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Tea and snacks for staff', 'quantity' => 1, 'rate' => 450]]]);

        $this->post_('products.stock.adjust', $a, ['direction' => 'out', 'quantity' => 2, 'moved_on' => '2026-10-16', 'reason' => 'Damaged in the godown']);

        $this->doc = compact('a', 'b', 'patil', 'blr', 'ramesh', 'delhi', 'pp', 'ss', 'p1', 'p2', 'p3', 's1', 's2', 's3', 's4', 's5', 'd1');
    }

    private function csv(string $report, array $q = []): array
    {
        return $this->csvRows($this->actingAs($this->owner)->get(route('reports.export', ['report' => $report, 'format' => 'csv'] + $q))->assertOk());
    }

    /** A register's rows keyed by its column headings; the last one is the Total row. */
    private function register(string $report, array $q = ['from' => '2026-10-01', 'to' => '2026-10-31']): array
    {
        $rows = $this->csv($report, $q);
        $head = $rows[4];
        $out = [];
        foreach (array_slice($rows, 5) as $r) {
            if (count($r) === count($head)) {
                $out[] = array_combine($head, $r);
            }
        }

        return $out;
    }

    private function page(string $route, $p = []): string
    {
        return $this->flatten($this->actingAs($this->owner)->get(route($route, $p))->assertOk()->getContent());
    }

    private const OCT = ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'];

    public function test_each_voucher_carries_the_figures_worked_by_hand(): void
    {
        $want = [
            // taxable, cgst, sgst, igst, round off, total, received, credited, balance, status
            's1' => [10000, 900, 900, 0, 0, 11800, 11800, 0, 0, 'paid'],
            's2' => [10000, 0, 0, 1150, 0, 11150, 5000, 1180, 4970, 'partially_paid'],
            's3' => [3999.99, 100, 100, 0, 0.01, 4200, 4200, 0, 0, 'paid'],
            's4' => [100000, 0, 0, 18000, 0, 118000, 0, 0, 118000, 'final'],
        ];
        foreach ($want as $k => [$tx, $c, $s, $i, $ro, $g, $paid, $cr, $bal, $status]) {
            $inv = $this->doc[$k]->fresh();
            $this->assertMoney($tx, $inv->subtotal, "$k taxable");
            $this->assertMoney($c, $inv->total_cgst, "$k CGST");
            $this->assertMoney($s, $inv->total_sgst, "$k SGST");
            $this->assertMoney($i, $inv->total_igst, "$k IGST");
            $this->assertMoney($ro, $inv->round_off, "$k round off");
            $this->assertMoney($g, $inv->grand_total, "$k total");
            $this->assertMoney($paid, $inv->paid_amount, "$k received");
            $this->assertMoney($cr, $inv->credited_amount, "$k credited");
            $this->assertMoney($bal, $inv->balance, "$k balance");
            $this->assertSame($status, $inv->status, "$k status");
        }
        $this->assertSame('cancelled', $this->doc['s5']->fresh()->status);
        $this->assertSame('draft', $this->doc['d1']->fresh()->status);
        $this->assertNull($this->doc['d1']->fresh()->invoice_number, 'a draft takes no number from the series');

        foreach (['p1' => [16000, 1440, 1440, 0, 18880, 10000, 6992, 'partial'], 'p2' => [18000, 0, 0, 900, 18900, 18900, 0, 'paid'], 'p3' => [2000, 180, 180, 0, 2360, 0, 2360, 'unpaid']] as $k => [$tx, $c, $s, $i, $g, $paid, $bal, $status]) {
            $b = $this->doc[$k]->fresh();
            $this->assertMoney($tx, $b->subtotal, "$k taxable");
            $this->assertMoney($c, $b->total_cgst, "$k CGST");
            $this->assertMoney($s, $b->total_sgst, "$k SGST");
            $this->assertMoney($i, $b->total_igst, "$k IGST");
            $this->assertMoney($g, $b->grand_total, "$k total");
            $this->assertMoney($paid, $b->paid_amount, "$k paid");
            $this->assertMoney($bal, $b->balance, "$k balance");
            $this->assertSame($status, $b->status, "$k status");
        }
        $cn = CreditNote::sole();
        $this->assertMoney(1000, $cn->taxable_value);
        $this->assertMoney(180, $cn->total_igst);
        $this->assertMoney(1180, $cn->amount);
        $adv = CustomerAdvance::sole();
        $this->assertMoney(2000, $adv->taxable_value);
        $this->assertMoney(180, $adv->cgst);
        $this->assertMoney(180, $adv->sgst);
        $this->assertMoney(0, $adv->igst);
    }

    public function test_the_day_book_lists_every_voucher_once_and_only_money_that_moved(): void
    {
        $rows = collect($this->register('day-book'));
        $t = $rows->pop();
        // In: 11,790 + 5,000 + 4,200 + advance 2,360. Out: 10,000 + 18,900 + 15,000 + 2,300 + 450.
        $this->assertSame(['23350.00', '46650.00'], [$t['Money In'], $t['Money Out']]);
        $this->assertEquals([
            'Invoice' => 4, 'Invoice (cancelled)' => 1, 'Credit note' => 1, 'Purchase invoice' => 3, 'Supplier credit note' => 1,
            'Payment received' => 3, 'Advance received' => 1, 'Payment made' => 2, 'Expense' => 2, 'Cash memo' => 1,
        ], $rows->countBy('Entry')->all());

        // One day: a bill and the cash for it, on two lines.
        $day = collect($this->register('day-book', ['from' => '2026-10-08', 'to' => '2026-10-08']));
        $this->assertSame(['Invoice', 'Payment received', ''], $day->pluck('Entry')->all());
        $this->assertSame('4200.00', $day->last()['Money In']);

        // No dates: today (5 November), and nothing was entered for it.
        $this->actingAs($this->owner)->get(route('reports.show', 'day-book'))->assertOk()->assertSee('value="2026-11-05"', false)->assertSee('Yesterday');
        $this->actingAs($this->owner)->get(route('reports.index'))->assertOk()->assertSee('Day book');
        foreach (['xlsx', 'pdf', 'print'] as $format) {
            $this->actingAs($this->owner)->get(route('reports.export', ['report' => 'day-book', 'format' => $format, 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();
        }
    }

    public function test_the_registers_add_up_to_the_vouchers(): void
    {
        $sales = $this->register('sales-register');
        $t = end($sales);
        $this->assertSame('Total', $t['Invoice No.']);
        // 10,000 + 10,000 + 3,999.99 + 1,00,000; the cancelled bill adds nothing, the draft is not listed.
        $this->assertSame(['123999.99', '1000.00', '1000.00', '19150.00', '145150.00', '21000.00', '1180.00', '122970.00'],
            [$t['Taxable'], $t['CGST'], $t['SGST/UTGST'], $t['IGST'], $t['Invoice Value'], $t['Received'], $t['Credit Notes'], $t['Balance']]);
        $this->assertCount(6, $sales, 'five numbered invoices and the total; no draft');
        $cancelled = collect($sales)->first(fn ($r) => $r['Invoice No.'] === 'INV-0005');
        $this->assertSame(['0.00', '0.00', 'Cancelled'], [$cancelled['Taxable'], $cancelled['Invoice Value'], $cancelled['Status']]);

        $t = collect($this->register('purchase-register'))->last();
        $this->assertSame(['36000.00', '1620.00', '1620.00', '900.00', '3780.00', '40140.00', '-1888.00', '28900.00', '9352.00'],
            [$t['Taxable'], $t['CGST'], $t['SGST/UTGST'], $t['IGST'], $t['ITC Claimable'], $t['Payable'], $t['Supplier notes'], $t['Paid'], $t['Balance']]);

        $t = collect($this->register('receipts'))->last();
        // 11,800 + 5,000 + 4,200 on invoices and the 2,360 advance; TDS 10 never reached the bank.
        $this->assertSame(['23360.00', '10.00', '23350.00'], [$t['Amount Received'], $t['TDS Deducted'], $t['Net Received']]);
        $this->assertSame('28900.00', collect($this->register('vendor-payments'))->last()['Amount']);

        $t = collect($this->register('credit-notes'))->last();
        $this->assertSame(['1000.00', '0.00', '0.00', '180.00', '1180.00'], [$t['Taxable'], $t['CGST'], $t['SGST/UTGST'], $t['IGST'], $t['Amount']]);
        $t = collect($this->register('supplier-notes'))->last();
        $this->assertSame(['-1600.00', '-144.00', '-144.00', '-288.00', '-1888.00'], [$t['Taxable'], $t['CGST'], $t['SGST/UTGST'], $t['ITC Effect'], $t['Amount']]);

        $expenses = $this->register('expenses');
        $t = end($expenses);
        // 15,000 + 16,000 + 18,000 + 2,000 + 450 - 1,600 + 2,300; GST 2,880 + 900 + 360 - 288.
        $this->assertSame(['52150.00', '3852.00', '56002.00'], [$t['Amount'], $t['GST'], $t['Total']]);
        // A purchase invoice nothing has been paid on was bought on credit, not paid from the bank.
        $this->assertSame('On credit', collect($expenses)->first(fn ($r) => str_contains($r['Description'], 'PP/118'))['Payment Mode']);
        $this->assertSame('NEFT', collect($expenses)->first(fn ($r) => str_contains($r['Description'], 'PP/101 from'))['Payment Mode']);
        $this->assertSame('450.00', collect($this->register('cash-memos'))->last()['Total']);
    }

    public function test_gstr1_is_what_the_vouchers_say(): void
    {
        $g = json_decode($this->body($this->actingAs($this->owner)->get(route('finance.gstr1.export.json', ['month' => '2026-10']))->assertOk()), true);
        $this->assertSame('102026', $g['fp']);

        // 4A: the two registered buyers, rate by rate.
        $b2b = collect($g['b2b'])->keyBy('ctin');
        $this->assertSame(['27AAACT2727Q1ZW', '29ABCDE1234F1ZW'], $b2b->keys()->sort()->values()->all());
        $s1 = $b2b['27AAACT2727Q1ZW']['inv'][0];
        $this->assertSame(['INV-0001', '03-10-2026', '27', 'N'], [$s1['inum'], $s1['idt'], $s1['pos'], $s1['rchrg']]);
        $this->assertEquals(11800, $s1['val']);
        $this->assertEquals(['txval' => 10000, 'rt' => 18, 'iamt' => 0, 'camt' => 900, 'samt' => 900, 'csamt' => 0], $s1['itms'][0]['itm_det']);
        $s2 = collect($b2b['29ABCDE1234F1ZW']['inv'][0]['itms'])->pluck('itm_det')->keyBy(fn ($d) => (string) (float) $d['rt']);
        $this->assertEquals([5000, 900], [$s2['18']['txval'], $s2['18']['iamt']]);
        $this->assertEquals([5000, 250], [$s2['5']['txval'], $s2['5']['iamt']]);

        // 5: an unregistered buyer in another state, over one lakh.
        $this->assertSame('07', $g['b2cl'][0]['pos']);
        $this->assertEquals([118000, 100000, 18000], [$g['b2cl'][0]['inv'][0]['val'], $g['b2cl'][0]['inv'][0]['itms'][0]['itm_det']['txval'], $g['b2cl'][0]['inv'][0]['itms'][0]['itm_det']['iamt']]);
        // 7: the walk-in sale, by state and rate.
        $this->assertCount(1, $g['b2cs']);
        $this->assertEquals(['INTRA', '27', 3999.99, 5, 100, 100], [$g['b2cs'][0]['sply_ty'], $g['b2cs'][0]['pos'], $g['b2cs'][0]['txval'], $g['b2cs'][0]['rt'], $g['b2cs'][0]['camt'], $g['b2cs'][0]['samt']]);
        // 9B: the sales return.
        $nt = $g['cdnr'][0]['nt'][0];
        $this->assertSame(['29ABCDE1234F1ZW', 'C', 'CRN-0001', '22-10-2026'], [$g['cdnr'][0]['ctin'], $nt['ntty'], $nt['nt_num'], $nt['nt_dt']]);
        $this->assertEquals([1180, 1000, 180], [$nt['val'], $nt['itms'][0]['itm_det']['txval'], $nt['itms'][0]['itm_det']['iamt']]);
        // 11A: tax on the advance for services.
        $this->assertEquals(['27', 'INTRA', 18, 2000, 180, 180], [$g['at'][0]['pos'], $g['at'][0]['sply_ty'], $g['at'][0]['itms'][0]['rt'], $g['at'][0]['itms'][0]['ad_amt'], $g['at'][0]['itms'][0]['camt'], $g['at'][0]['itms'][0]['samt']]);
        // 12: quantities and values net of the return. Pipes 20 + 10 - 2.
        $hsn = collect($g['hsn']['hsn_b2b'])->keyBy('hsn_sc');
        $this->assertEquals([28, 14000, 720, 900, 900], [$hsn['39172390']['qty'], $hsn['39172390']['txval'], $hsn['39172390']['iamt'], $hsn['39172390']['camt'], $hsn['39172390']['samt']]);
        $this->assertEquals([4, 5000, 250], [$hsn['84248200']['qty'], $hsn['84248200']['txval'], $hsn['84248200']['iamt']]);
        $c = collect($g['hsn']['hsn_b2c'])->keyBy('hsn_sc');
        $this->assertEquals([100000, 18000], [$c['995461']['txval'], $c['995461']['iamt']]);
        $this->assertEquals([3, 3999.99, 100, 100], [$c['84248200']['qty'], $c['84248200']['txval'], $c['84248200']['camt'], $c['84248200']['samt']]);
        // 13: five numbers used, one cancelled.
        $docs = collect($g['doc_issue']['doc_det'])->keyBy('doc_num');
        $this->assertEquals(['INV-0001', 'INV-0005', 5, 1, 4], array_values(array_intersect_key($docs[1]['docs'][0], array_flip(['from', 'to', 'totnum', 'cancel', 'net_issue']))));
        // Every taxable rupee of the file is a rupee of the sales register, less the return.
        $file = collect($g['b2b'])->flatMap(fn ($p) => $p['inv'])->flatMap(fn ($i) => $i['itms'])->sum(fn ($i) => $i['itm_det']['txval'])
            + $g['b2cl'][0]['inv'][0]['itms'][0]['itm_det']['txval'] + $g['b2cs'][0]['txval'] - $nt['itms'][0]['itm_det']['txval'];
        $this->assertMoney(122999.99, $file);

        // The cross-check on the GSTR-1 page is the 3.1(a) row of GSTR-3B, advance included.
        $page = $this->page('finance.gstr1', ['month' => '2026-10']);
        $this->assertStringContainsString('(4A + 5 + 7 − 9B + 11A − 11B, excluding reverse charge) 1,25,000 18,970 1,180 1,180', $page);
    }

    public function test_gstr3b_charges_and_sets_off_the_tax_by_the_rules(): void
    {
        $t = $this->page('finance.gstr3b', ['month' => '2026-10']);
        // 3.1(a): 1,23,999.99 - 1,000 returned + 2,000 advance; IGST 19,150 - 180; CGST and SGST 1,000 + 180.
        $this->assertStringContainsString('(a) Outward taxable supplies (other than zero rated, nil rated and exempted) 1,24,999.99 18,970.00 1,180.00 1,180.00', $t);
        // 4(A)(5): IGST 900; CGST and SGST 1,440 - 144 sent back. The stationery's 360 is not claimed.
        $this->assertStringContainsString('900.00 1,296.00 1,296.00', $t);
        // Section 49: IGST credit on IGST; CGST credit on CGST, the 116 left over on IGST; SGST the same.
        $this->assertStringContainsString('from IGST credit −900.00', $t);
        $this->assertStringContainsString('from CGST credit −116.00 −1,180.00', $t);
        $this->assertStringContainsString('from SGST credit −116.00 – −1,180.00', $t);
        // 18,970 - 900 - 116 - 116.
        $this->assertStringContainsString('Net cash payable 17,838.00 0.00 0.00', $t);
        $this->assertStringContainsString('Cash to pay ₹17,838.00', $t);

        // The GST summary of the P&L says the same amount.
        $pnl = app(\App\Services\ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')->endOfDay());
        $this->assertMoney(17838, $pnl['gstPayable']);
        $this->assertStringContainsString('GST collected ₹21,330', $this->page('finance.index', self::OCT + ['view' => 'gst']));
    }

    public function test_what_customers_owe_and_what_is_owed_to_suppliers(): void
    {
        $aging = $this->register('receivables-aging');
        $this->assertSame(['Delhi Decor', '9', '118000.00'], array_values(array_intersect_key($aging[0], array_flip(['Customer', 'Oldest (days)', 'Total']))));
        $this->assertSame(['Bengaluru Builders', '1', '4970.00'], array_values(array_intersect_key($aging[1], array_flip(['Customer', 'Oldest (days)', 'Total']))));
        // 4,970 + 1,18,000: the sales register's balance.
        $this->assertSame('122970.00', end($aging)['Total']);
        $this->assertSame('9352.00', collect($this->register('payables-aging'))->last()['Total']);
        $this->assertSame('122970.00', collect($this->register('customers'))->last()['Outstanding']);
        $this->assertSame('9352.00', collect($this->register('vendors'))->last()['Payable']);

        $blr = $this->page('customers.ledger', $this->doc['blr']);
        $this->assertStringContainsString('Total invoiced ₹11,150 Received ₹5,000 Credit notes ₹1,180 Outstanding ₹4,970', $blr);
        $this->assertStringContainsString('Closing balance ₹11,150 ₹6,180 ₹4,970 Dr', $blr);
        // The advance sits as a credit, shown as one, not as a negative amount.
        $patil = $this->page('customers.ledger', $this->doc['patil']);
        $this->assertStringContainsString('Outstanding ₹2,360 Cr', $patil);
        $this->assertStringContainsString('Closing balance ₹11,800 ₹14,160 ₹2,360 Cr', $patil);
        $this->assertStringNotContainsString('INV-0005', $patil, 'a cancelled bill is not a debit');

        $pp = $this->page('vendors.ledger', $this->doc['pp']);
        // 18,880 + 2,360 billed; 10,000 paid; 1,888 sent back.
        $this->assertStringContainsString('Total billed ₹21,240 Paid ₹10,000 Credit notes ₹1,888 Payable ₹9,352 Cr', $pp);

        $dash = $this->page('dashboard');
        $this->assertStringContainsString('Outstanding receivables ₹1,22,970', $dash);
        $this->assertStringContainsString('Payables ₹9,352', $dash);
        // The cancelled bill is in the recent list as cancelled, never among "issued".
        $bell = substr($dash, (int) strpos($dash, 'Issued in last 24 hours'), 400);
        $this->assertStringNotContainsString('INV-0005', $bell);
    }

    public function test_stock_and_profit_follow_the_goods(): void
    {
        $stock = collect($this->register('stock-summary'))->keyBy('Item');
        // Pipes: 100 + 50 bought + 2 returned by the customer + 10 back from the cancelled bill
        //        - 20 - 10 - 10 sold - 5 sent back to the supplier - 2 damaged = 115.
        $this->assertSame(['100', '62', '47', '115'], [$stock['PVC pipe 4 inch']['Opening'], $stock['PVC pipe 4 inch']['In'], $stock['PVC pipe 4 inch']['Out'], $stock['PVC pipe 4 inch']['Closing']]);
        // Average cost (100 x 300 + 50 x 320 - 1,600 sent back) / 145 = 306.21; 115 x 306.2069 = 35,213.79.
        $this->assertSame(['306.21', '35213.79'], [$stock['PVC pipe 4 inch']['Valued at'], $stock['PVC pipe 4 inch']['Stock Value']]);
        // Sprayers: 20 bought - 4 - 3 sold = 13 at 900.
        $this->assertSame(['0', '20', '7', '13', '900.00', '11700.00'], array_values(array_intersect_key($stock['Knapsack sprayer'], array_flip(['Opening', 'In', 'Out', 'Closing', 'Valued at', 'Stock Value']))));
        $this->assertSame('46913.79', $stock['Total']['Stock Value']);

        // The goods of a cancelled bill are back on the shelf from the bill's own date,
        // as the bill is out of that month's sales.
        $back = \App\Models\StockMovement::where('kind', 'sale_cancelled')->sole();
        $this->assertSame('2026-10-20', $back->moved_on->toDateString());
        $this->assertMoney(10, $back->quantity);
        $this->assertMoney(115, $this->doc['a']->fresh()->stockOnHand());
        // The item's own page values the shelf the same way as the summary.
        $this->assertStringContainsString('In stock now 115 NOS Stock value ₹35,214 At average purchase cost ₹306.21', $this->page('products.stock', $this->doc['a']));

        // Profit: sales 1,22,999.99 less (15,000 rent + 32,400 goods + 2,810 office + 2,300 power = 52,510),
        // plus stock up from 30,000 to 46,913.79.
        $pnl = app(\App\Services\ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')->endOfDay());
        $this->assertMoney(122999.99, $pnl['revenue']['taxable']);
        $this->assertMoney(52510, $pnl['expense']['taxable']);
        $this->assertMoney(30000, $pnl['stock']['opening']);
        $this->assertMoney(46913.79, $pnl['stock']['closing']);
        $this->assertMoney(87403.78, $pnl['netProfit']);
        $this->assertStringContainsString('Net profit ₹87,404', $this->page('finance.index', self::OCT));
    }

    public function test_cash_is_what_reached_and_left_the_bank(): void
    {
        $pnl = app(\App\Services\ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')->endOfDay());
        // In: 11,790 + 5,000 + 4,200 on bills, 2,360 advance. The TDS of 10 is not cash.
        $this->assertMoney(23350, $pnl['revenue']['cash_in']);
        // Out: 10,000 + 18,900 to suppliers, 15,000 rent, 2,300 power, 450 tea.
        $this->assertMoney(46650, $pnl['expense']['cash_out']);
        $this->assertMoney(-23300, $pnl['cashInHand']);
        $t = $this->page('finance.index', self::OCT + ['view' => 'cash']);
        $this->assertStringContainsString('Cash received ₹23,350', $t);
        $this->assertStringContainsString('Cash spent ₹46,650', $t);
        $this->assertStringContainsString('Net cash flow -₹23,300', $t);
        // The register shows the same receipts gross of TDS.
        $this->assertMoney(23360, $pnl['revenue']['received']);
    }

    public function test_november_sets_the_advance_against_its_bill(): void
    {
        $n1 = $this->webIssued($this->owner, $this->doc['patil'], [['description' => 'Site survey', 'hsn_sac' => '998311', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 5000, 'gst_rate' => 18]], ['invoice_date' => '2026-11-03', 'due_date' => '2026-12-03']);
        $this->post_('invoices.advances.adjust', $n1, ['customer_advance_id' => CustomerAdvance::sole()->id, 'amount' => 2360]);
        $n1->refresh();
        // 5,000 + 450 + 450 = 5,900, less the 2,360 already paid.
        $this->assertMoney(5900, $n1->grand_total);
        $this->assertMoney(3540, $n1->balance);

        // GSTR-3B for November taxes only what the advance had not already paid tax on.
        $t = $this->page('finance.gstr3b', ['month' => '2026-11']);
        $this->assertStringContainsString('(a) Outward taxable supplies (other than zero rated, nil rated and exempted) 3,000.00 0.00 270.00 270.00', $t);
        $this->assertStringContainsString('Cash to pay ₹540.00', $t);
        $this->assertStringContainsString('(4A + 5 + 7 − 9B + 11A − 11B, excluding reverse charge) 3,000 0 270 270', $this->page('finance.gstr1', ['month' => '2026-11']));
        $this->assertStringContainsString('Closing balance ₹17,700 ₹14,160 ₹3,540 Dr', $this->page('customers.ledger', $this->doc['patil']));

        // Setting the advance off moves no money: November's cash in is nil, October's is unchanged.
        $nov = app(\App\Services\ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());
        $this->assertMoney(0, $nov['revenue']['cash_in']);
        $oct = app(\App\Services\ProfitAndLoss::class)->summary($this->biz, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31')->endOfDay());
        $this->assertMoney(23350, $oct['revenue']['cash_in']);
        // Over the two months the tax on the advance is charged once.
        $this->assertMoney(17838 + 540, $oct['gstPayable'] + $nov['gstPayable']);
    }

    public function test_every_statement_prints(): void
    {
        $o = $this->owner;
        foreach ([
            route('invoices.pdf', $this->doc['s2']), route('credit-notes.pdf', CreditNote::sole()), route('purchases.pdf', $this->doc['p1']),
            route('advances.pdf', CustomerAdvance::sole()), route('customers.ledger.pdf', $this->doc['blr']), route('vendors.ledger.pdf', $this->doc['pp']),
            route('finance.aging.export.pdf'), route('finance.gstr3b.export.pdf', ['month' => '2026-10']), route('finance.pnl.export.pdf', self::OCT),
            route('reports.export', ['report' => 'sales-register', 'format' => 'pdf', 'from' => '2026-10-01', 'to' => '2026-10-31']),
        ] as $url) {
            $this->assertIsPdf($this->actingAs($o)->get($url));
        }
        $this->actingAs($o)->get(route('finance.gstr1.export.xlsx', ['month' => '2026-10']))->assertOk();
        $this->actingAs($o)->get(route('finance.export.tally', self::OCT))->assertOk();
    }

    /** Working paper: print what every report says, to be tallied by hand. */
    public function test_dump_the_books(): void
    {
        $out = getenv('ACCOUNTANT_DUMP');
        if (! $out) {
            $this->markTestSkipped('set ACCOUNTANT_DUMP to a file path to print the reports');
        }
        $oct = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $w = [];
        foreach (['s1', 's2', 's3', 's4', 's5', 'd1'] as $k) {
            $i = $this->doc[$k]->fresh();
            $w[] = "$k {$i->invoice_number} status={$i->status} taxable={$i->subtotal} cgst={$i->total_cgst} sgst={$i->total_sgst} igst={$i->total_igst} round={$i->round_off} grand={$i->grand_total} paid={$i->paid_amount} credited={$i->credited_amount} balance={$i->balance}";
        }
        foreach (['p1', 'p2', 'p3'] as $k) {
            $w[] = "$k " . json_encode($this->doc[$k]->fresh()->only(['bill_number', 'status', 'subtotal', 'taxable_value', 'total_cgst', 'total_sgst', 'total_igst', 'grand_total', 'paid_amount', 'balance', 'itc_eligible']));
        }
        $w[] = 'CN ' . json_encode(CreditNote::first()?->only(['credit_note_number', 'taxable_value', 'total_cgst', 'total_sgst', 'total_igst', 'amount']));
        $w[] = 'ADV ' . json_encode(CustomerAdvance::first()?->toArray());
        foreach (['sales-register', 'purchase-register', 'credit-notes', 'supplier-notes', 'receipts', 'vendor-payments', 'receivables-aging', 'payables-aging', 'hsn-summary', 'stock-summary', 'expenses', 'cash-memos', 'customers', 'vendors', 'products'] as $r) {
            $w[] = "\n=== $r";
            foreach ($this->csv($r, $oct) as $row) {
                $w[] = implode(' | ', $row);
            }
        }
        $get = fn (string $route, $p = []) => $this->flatten($this->actingAs($this->owner)->get(route($route, $p))->assertOk()->getContent());
        $cut = fn (string $t) => preg_replace('/^.*?(?=Kiran Hardware)/s', '', $t, 1);
        $w[] = "\n=== GSTR-1 page\n" . $get('finance.gstr1', ['month' => '2026-10']);
        $w[] = "\n=== GSTR-1 json\n" . $this->body($this->actingAs($this->owner)->get(route('finance.gstr1.export.json', ['month' => '2026-10']))->assertOk());
        $w[] = "\n=== GSTR-3B page\n" . $get('finance.gstr3b', ['month' => '2026-10']);
        $w[] = "\n=== P&L page\n" . $get('finance.index', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']);
        $w[] = "\n=== Aging page\n" . $get('finance.aging');
        foreach (['patil', 'blr', 'ramesh', 'delhi'] as $c) {
            $w[] = "\n=== ledger $c\n" . $get('customers.ledger', $this->doc[$c]);
        }
        foreach (['pp', 'ss'] as $v) {
            $w[] = "\n=== vendor ledger $v\n" . $get('vendors.ledger', $this->doc[$v]);
        }
        $w[] = "\n=== dashboard\n" . $get('dashboard');
        $w[] = "\n=== stock A\n" . $get('products.stock', $this->doc['a']);
        $w[] = "\n=== cash tab\n" . $get('finance.index', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'view' => 'cash']);
        $w[] = "\n=== gst tab\n" . $get('finance.index', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31', 'view' => 'gst']);
        // November: the advance is set against the bill it was taken for.
        $n1 = $this->webIssued($this->owner, $this->doc['patil'], [['description' => 'Site survey', 'hsn_sac' => '998311', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 5000, 'gst_rate' => 18]], ['invoice_date' => '2026-11-03', 'due_date' => '2026-12-03']);
        $this->post_('invoices.advances.adjust', $n1, ['customer_advance_id' => CustomerAdvance::firstOrFail()->id, 'amount' => 2360]);
        $i = $n1->fresh();
        $w[] = "\n=== N1 grand={$i->grand_total} paid={$i->paid_amount} balance={$i->balance} status={$i->status}";
        $w[] = "\n=== GSTR-1 nov\n" . $get('finance.gstr1', ['month' => '2026-11']);
        $w[] = "\n=== GSTR-3B nov\n" . $get('finance.gstr3b', ['month' => '2026-11']);
        $w[] = "\n=== ledger patil nov\n" . $get('customers.ledger', $this->doc['patil']);
        $w[] = "\n=== aging nov\n" . $get('finance.aging');
        file_put_contents($out, implode("\n", $w));
        $this->assertTrue(true);
    }
}
