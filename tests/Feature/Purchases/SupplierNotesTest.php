<?php

namespace Tests\Feature\Purchases;

use App\Models\Expense;
use App\Models\Gstr2bEntry;
use App\Models\PurchaseBill;
use App\Models\SupplierNote;
use App\Models\Vendor;
use App\Services\Gstr2bMatcher;
use App\Services\ProfitAndLoss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Purchases\Concerns\BuildsPurchaseBooks;
use Tests\TestCase;

/**
 * Credit and debit notes received from suppliers (s.34 CGST Act), worked by
 * hand. Books of a Maharashtra dealer, today 20 Nov 2026.
 *
 *  Mumbai Metals (MH)  PB-1  5 Nov  10,000 + CGST 900 + SGST 900 = 11,800
 *    Credit note CN-1 15 Nov, taxable 2,000, GST left blank:
 *      GST at the invoice's own rate 1,800 / 10,000 = 18% -> 360, split 180 / 180
 *      Note value 2,360. Owed to the supplier 11,800 - 2,360 = 9,440.
 *      GSTR-3B Nov, 4(A)(5): CGST 900 - 180 = 720, SGST 720 (netted, as the
 *      portal's auto-drafted 3B nets 2B credit notes).
 *      P&L Nov: purchases 10,000 - 2,000 = 8,000; credit 1,800 - 360 = 1,440.
 */
class SupplierNotesTest extends TestCase
{
    use BuildsPurchaseBooks;
    use RefreshDatabase;

    private Vendor $metals;
    private Vendor $motors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooks();
        $this->metals = $this->vendor($this->mh, '27PQRST1234U1Z1', 'Mumbai Metals');
        $this->motors = $this->vendor($this->ka, '29VWXYZ1234A1Z2', 'Mysore Motors');
    }

    public function test_credit_note_reduces_what_is_owed_the_credit_and_the_expense(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1']);
        $this->assertSame(11800.0, (float) $bill->grand_total);

        $this->note($bill, ['taxable_value' => 2000])->assertSessionHasNoErrors()->assertRedirect(route('purchases.show', $bill));

        $note = SupplierNote::sole();
        $this->assertSame([2000.0, 180.0, 180.0, 0.0, 2360.0], [
            (float) $note->taxable_value, (float) $note->total_cgst, (float) $note->total_sgst, (float) $note->total_igst, (float) $note->amount,
        ]);

        $bill->refresh();
        $this->assertSame(2360.0, (float) $bill->credited_amount);
        $this->assertSame(9440.0, (float) $bill->balance);
        $this->assertSame(9440.0, $bill->netTotal());

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(720.0, $r['itc_other']['cgst']);
        $this->assertSame(720.0, $r['itc_other']['sgst']);
        $this->assertSame(360.0, $r['itc_supplier_notes']['credit']['total']);
        $this->assertSame(0.0, $r['itc_reversed_notes']['total']);
        $this->assertSame(1440.0, $r['itc']['total']);

        $pnl = app(ProfitAndLoss::class)->summary($this->company->fresh(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());
        $this->assertSame(8000.0, $pnl['expense']['taxable']);
        $this->assertSame(1440.0, $pnl['expense']['gst_itc']);
        // A note is not money paid: cash out is unchanged (nothing paid yet).
        $this->assertSame(0.0, $pnl['expense']['cash_out']);

        // Shown on the purchase page.
        $this->actingAs($this->user)->get(route('purchases.show', $bill))->assertOk()
            ->assertSee('CN-1')->assertSee('Supplier credit and debit notes');
    }

    /**
     * Karnataka supplier, 10 Oct: 10,000 + IGST 1,800, credit claimed in October.
     * Whole invoice credited by a note of 10 Nov. November's 4(A)(5) has no
     * other IGST, so it cannot absorb 1,800: the excess goes to 4(B)(2).
     * November: 4(A)(5) IGST 0, 4(B)(2) 1,800, net 4(C) IGST -1,800.
     * October's figures do not move.
     */
    public function test_credit_note_larger_than_the_months_credit_goes_to_4b2(): void
    {
        $bill = $this->bill($this->motors, ['bill_number' => 'MM-77', 'bill_date' => '2026-10-10']);
        $this->assertSame(1800.0, (float) $bill->total_igst);
        $october = $this->gstr3b('2026-10-01', '2026-10-31');

        $this->note($bill, ['note_date' => '2026-11-10', 'taxable_value' => 10000])->assertSessionHasNoErrors();
        $this->assertSame(11800.0, (float) SupplierNote::sole()->amount);
        $this->assertSame(0.0, (float) $bill->fresh()->balance);

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(0.0, $r['itc_other']['igst']);
        $this->assertSame(1800.0, $r['itc_reversed_notes']['igst']);
        $this->assertSame(-1800.0, $r['itc']['igst']);

        $this->assertSame($october['itc'], $this->gstr3b('2026-10-01', '2026-10-31')['itc']);
        $this->assertSame(1800.0, $october['itc_other']['igst']);
    }

    /**
     * Karnataka supplier, 5 Nov: 5,000 + IGST 900 = 5,900. Debit note DN-4 of
     * 12 Nov: 1,000 + IGST 180 = 1,180. 4(A)(5) IGST 900 + 180 = 1,080; owed
     * 5,900 + 1,180 = 7,080.
     */
    public function test_debit_note_adds_credit_and_what_is_owed(): void
    {
        $bill = $this->bill($this->motors, ['items' => [
            ['description' => 'Bearings', 'hsn_sac' => '8482', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 5000, 'gst_rate' => 18],
        ]]);
        $this->note($bill, ['kind' => 'debit', 'note_number' => 'DN-4', 'note_date' => '2026-11-12', 'reason' => 'rate_increase',
            'taxable_value' => 1000, 'tax' => 180])->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame(1180.0, (float) $bill->debited_amount);
        $this->assertSame(7080.0, (float) $bill->balance);

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(1080.0, $r['itc_other']['igst']);
        $this->assertSame(180.0, $r['itc_supplier_notes']['debit']['igst']);
    }

    /**
     * s.16(4) for a debit note runs from the note's own date (Finance Act
     * 2020). Note dated 10 Jun 2024 (FY 2024-25, limit the return for
     * Oct 2025), its month locked, so it is booked today, 20 Nov 2026: past
     * the limit. Its IGST of 180 is shown as time-barred, not claimed, and
     * the expense ledger carries it as cost.
     */
    public function test_debit_note_past_section_16_4_is_not_claimed(): void
    {
        $bill = $this->bill($this->motors, ['bill_number' => 'OLD-1', 'bill_date' => '2024-05-01', 'items' => [
            ['description' => 'Bearings', 'hsn_sac' => '8482', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 5000, 'gst_rate' => 18],
        ]]);
        $this->company->forceFill(['books_locked_until' => '2025-12-31'])->save();

        $this->note($bill, ['kind' => 'debit', 'note_number' => 'DN-OLD', 'note_date' => '2024-06-10', 'reason' => 'additional_charges',
            'taxable_value' => 1000, 'tax' => 180])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, 'time-barred'));

        $note = SupplierNote::sole();
        $this->assertSame('2026-11-20', $note->booked_on->toDateString());
        $this->assertTrue($note->isItcTimeBarred());

        $r = $this->gstr3b('2026-11-01', '2026-11-30');
        $this->assertSame(180.0, $r['itc_supplier_notes']['time_barred']['igst']);
        $this->assertSame(0.0, $r['itc_supplier_notes']['debit']['total']);
        $this->assertSame(0.0, $r['itc']['igst']);

        $mirror = Expense::findOrFail($note->expense_id);
        $this->assertSame('2026-11-20', $mirror->entry_date->toDateString());
        $this->assertFalse((bool) $mirror->itc_eligible);
        $this->assertSame(1000.0, (float) $mirror->amount);
    }

    public function test_notes_that_the_law_or_the_invoice_do_not_allow_are_refused(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1']);

        // More than the invoice: 12,000 of a 10,000 invoice.
        $this->note($bill, ['taxable_value' => 12000])->assertSessionHasErrors('taxable_value');
        // Dated before the invoice.
        $this->note($bill, ['note_date' => '2026-11-01', 'taxable_value' => 100])->assertSessionHasErrors('note_date');
        // In the future.
        $this->note($bill, ['note_date' => '2026-11-25', 'taxable_value' => 100])->assertSessionHasErrors('note_date');
        // The same note twice ("CN 1" is "CN-1" to the matcher).
        $this->note($bill, ['taxable_value' => 1000])->assertSessionHasNoErrors();
        $this->note($bill, ['note_number' => 'CN 1', 'taxable_value' => 500])->assertSessionHasErrors('note_number');
        // GST beyond 28% of the value.
        $this->note($bill, ['note_number' => 'CN-2', 'taxable_value' => 100, 'tax' => 50])->assertSessionHasErrors();
        $this->assertSame(1, SupplierNote::count());

        // Reverse charge: the bill itself is corrected, not noted.
        $rcm = $this->bill($this->metals, ['bill_number' => 'RCM-1', 'reverse_charge' => 1]);
        $this->note($rcm, ['note_number' => 'CN-9', 'taxable_value' => 100])
            ->assertRedirect(route('purchases.show', $rcm))->assertSessionHas('error');
        $this->assertSame(1, SupplierNote::count());
    }

    public function test_removing_a_note_restores_the_bill_and_a_noted_bill_cannot_be_deleted(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1']);
        $this->note($bill, ['taxable_value' => 2000])->assertSessionHasNoErrors();
        $note = SupplierNote::sole();

        $this->actingAs($this->user)->delete(route('purchases.destroy', $bill))->assertSessionHas('error');
        $this->assertNotNull($bill->fresh());

        $this->actingAs($this->user)->delete(route('purchases.notes.destroy', [$bill, $note]))->assertSessionHasNoErrors();
        $this->assertSame(0, SupplierNote::count());
        $bill->refresh();
        $this->assertSame(0.0, (float) $bill->credited_amount);
        $this->assertSame(11800.0, (float) $bill->balance);
        $this->assertSame(0, Expense::where('purchase_bill_id', $bill->id)->where('amount', '<', 0)->count());
    }

    /**
     * GSTR-2B for November lists Mumbai Metals' credit note CN-1 (CGST 180,
     * SGST 180). CN-1 is booked and matches to the paisa; CN-2 (1,000 + 180)
     * is booked but not in 2B yet.
     */
    public function test_gstr2b_credit_notes_match_booked_supplier_notes(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1']);
        $this->note($bill, ['taxable_value' => 2000])->assertSessionHasNoErrors();
        $this->note($bill, ['note_number' => 'CN-2', 'note_date' => '2026-11-16', 'taxable_value' => 1000])->assertSessionHasNoErrors();
        Gstr2bEntry::create([
            'company_id' => $this->company->id, 'period' => '2026-11', 'kind' => 'credit_note',
            'supplier_gstin' => '27PQRST1234U1Z1', 'supplier_name' => 'Mumbai Metals', 'document_number' => 'CN/1',
            'document_date' => '2026-11-15', 'document_value' => 2360, 'taxable_value' => 2000,
            'igst' => 0, 'cgst' => 180, 'sgst' => 180, 'cess' => 0, 'reverse_charge' => false, 'itc_available' => true,
        ]);

        $m = app(Gstr2bMatcher::class)->match($this->company->fresh(), '2026-11');
        $this->assertCount(1, $m['notes']);
        $this->assertSame('CN-1', $m['notes'][0]['note']->note_number);
        $this->assertSame(0.0, $m['notes'][0]['tax_diff']);
        $this->assertSame(['CN-2'], array_map(fn ($r) => $r['note']->note_number, $m['notes_not_in_2b']));
        $this->assertSame(['matched' => 1, 'missing' => 0, 'not_in_2b' => 1], $m['summary']['supplier_notes']);
    }

    public function test_supplier_note_register_and_purchase_register(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1']);
        $this->note($bill, ['taxable_value' => 2000])->assertSessionHasNoErrors();
        $other = $this->bill($this->motors, ['bill_number' => 'MM-1']);
        $this->note($other, ['kind' => 'debit', 'note_number' => 'DN-1', 'reason' => 'rate_increase', 'taxable_value' => 500])->assertSessionHasNoErrors();

        $rows = $this->actingAs($this->user)
            ->get(route('reports.show', ['report' => 'supplier-notes', 'from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertOk()->viewData('rows');
        $this->assertCount(2, $rows);
        $byNo = collect($rows)->keyBy('number');
        $this->assertSame([-2000.0, -180.0, -180.0, -360.0, -2360.0],
            [$byNo['CN-1']['taxable'], $byNo['CN-1']['cgst'], $byNo['CN-1']['sgst'], $byNo['CN-1']['itc'], $byNo['CN-1']['amount']]);
        // Debit note, GST blank: 500 x 18% = 90 IGST.
        $this->assertSame([500.0, 90.0, 90.0, 590.0],
            [$byNo['DN-1']['taxable'], $byNo['DN-1']['igst'], $byNo['DN-1']['itc'], $byNo['DN-1']['amount']]);

        $purchases = collect($this->actingAs($this->user)
            ->get(route('reports.show', ['report' => 'purchase-register', 'from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertOk()->viewData('rows'))->keyBy('number');
        $this->assertSame(-2360.0, (float) $purchases['PB-1']['notes']);
        $this->assertSame(590.0, (float) $purchases['MM-1']['notes']);
    }

    public function test_goods_returned_on_a_credit_note_come_out_of_stock(): void
    {
        $vendor = $this->vendor($this->mh, '27PQRST1234U1Z1', 'Pune Cables');
        $wire = $this->company->products()->create([
            'user_id' => $this->user->id, 'name' => 'Copper wire', 'kind' => 'goods', 'hsn_sac' => '85444999',
            'unit' => 'NOS', 'rate' => 2500, 'gst_rate' => 18, 'track_stock' => true, 'opening_stock' => 0,
        ]);
        $bill = $this->bill($vendor, ['items' => [
            ['product_id' => $wire->id, 'description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => 10, 'unit' => 'NOS', 'rate' => 2000, 'gst_rate' => 18],
        ]]);
        $ledger = app(\App\Services\StockLedger::class);
        $this->assertEqualsWithDelta(10.0, $ledger->onHand($wire), 0.001);
        $itemId = $bill->items()->first()->id;

        // The form offers the line; more than was bought is refused.
        $this->actingAs($this->user)->get(route('purchases.notes.create', $bill))->assertOk()->assertSee('Quantity sent back');
        $this->note($bill, ['taxable_value' => 22000, 'returned' => [$itemId => 11]])->assertSessionHasErrors("returned.$itemId");

        $this->note($bill, ['taxable_value' => 6000, 'returned' => [$itemId => 3]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(7.0, $ledger->onHand($wire), 0.001);
        $this->assertEqualsWithDelta(7.0, $ledger->returnableLines($bill->fresh())[$itemId]['left'], 0.001);

        // A price reduction moves no stock, whatever is sent.
        $this->note($bill, ['note_number' => 'CN-2', 'reason' => 'rate_difference', 'taxable_value' => 1000, 'returned' => [$itemId => 2]])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(7.0, $ledger->onHand($wire), 0.001);

        // Removing the return puts the goods back.
        $note = SupplierNote::where('note_number', 'CN-1')->firstOrFail();
        $this->actingAs($this->user)->delete(route('purchases.notes.destroy', [$bill, $note]))->assertSessionHas('status');
        $this->assertEqualsWithDelta(10.0, $ledger->onHand($wire), 0.001);
    }
}
