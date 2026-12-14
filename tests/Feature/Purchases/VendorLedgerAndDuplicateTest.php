<?php

namespace Tests\Feature\Purchases;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Purchases\Concerns\BuildsPurchaseBooks;
use Tests\TestCase;

/**
 * Vendor ledger, worked by hand (Cr = we owe the vendor):
 *
 *   5 Nov  PB-1 purchase invoice  10,000 + 900 + 900   Cr 11,800   bal 11,800 Cr
 *  10 Nov  payment                                     Dr  5,000   bal  6,800 Cr
 *  15 Nov  credit note CN-1, 2,000 + 180 + 180         Dr  2,360   bal  4,440 Cr
 *
 * From 12 Nov: opening 6,800 Cr, closing 4,440 Cr.
 */
class VendorLedgerAndDuplicateTest extends TestCase
{
    use BuildsPurchaseBooks;
    use RefreshDatabase;

    private Vendor $metals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooks();
        $this->metals = $this->vendor($this->mh, '27PQRST1234U1Z1', 'Mumbai Metals');
    }

    private function books(): \App\Models\PurchaseBill
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1', 'due_date' => '2026-12-05']);
        $this->actingAs($this->user)->post(route('purchases.payments.store', $bill), [
            'amount' => 5000, 'method' => 'neft', 'paid_on' => '2026-11-10',
        ])->assertSessionHasNoErrors();
        $this->note($bill, ['taxable_value' => 2000])->assertSessionHasNoErrors();

        return $bill->fresh();
    }

    public function test_ledger_runs_bills_payments_and_notes_to_the_balance_owed(): void
    {
        $bill = $this->books();
        $this->assertSame(4440.0, (float) $bill->balance);

        $res = $this->actingAs($this->user)->get(route('vendors.ledger', $this->metals))->assertOk()
            ->assertSee('PB-1')->assertSee('CN-1');
        $entries = $res->viewData('entries');
        $this->assertSame(['bill', 'payment', 'credit_note'], $entries->pluck('type')->all());
        $this->assertSame([11800.0, 6800.0, 4440.0], $entries->pluck('balance')->all());
        $t = $res->viewData('totals');
        $this->assertSame([0.0, 11800.0, 5000.0, 2360.0, 0.0, 4440.0],
            [$t['opening'], $t['billed'], $t['paid'], $t['credit_notes'], $t['debit_notes'], $t['closing']]);
        // Closing agrees with what the purchase invoices say is owed.
        $this->assertSame((float) $this->metals->purchaseBills()->sum('balance'), $t['closing']);

        $period = $this->actingAs($this->user)->get(route('vendors.ledger', [$this->metals, 'from' => '2026-11-12', 'to' => '2026-11-30']))->assertOk();
        $this->assertSame(6800.0, $period->viewData('totals')['opening']);
        $this->assertSame(4440.0, $period->viewData('totals')['closing']);
        $this->assertSame(['credit_note'], $period->viewData('entries')->pluck('type')->all());
    }

    public function test_ledger_pdf_downloads_and_prints_inline(): void
    {
        $this->books();

        $download = $this->actingAs($this->user)->get(route('vendors.ledger.pdf', [$this->metals, 'from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('vendor-ledger-mumbai-metals-20261101-20261130.pdf', $download->headers->get('Content-Disposition'));

        $inline = $this->actingAs($this->user)->get(route('vendors.ledger.pdf', [$this->metals, 'inline' => 1]))->assertOk();
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));
    }

    public function test_another_business_cannot_see_the_ledger(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('vendors.ledger', $this->metals))->assertStatus(403);
    }

    public function test_duplicate_opens_the_form_filled_in_with_a_blank_number_and_todays_date(): void
    {
        $bill = $this->bill($this->metals, ['bill_number' => 'PB-1', 'due_date' => '2026-12-05', 'items' => [
            ['description' => 'Steel sheets', 'hsn_sac' => '7208', 'quantity' => 4, 'unit' => 'NOS', 'rate' => 2500, 'gst_rate' => 18],
            ['description' => 'Cutting charges', 'hsn_sac' => '998898', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 500, 'gst_rate' => 18],
        ]]);

        $res = $this->actingAs($this->user)->get(route('purchases.duplicate', $bill))->assertOk()
            ->assertSee('Steel sheets')->assertSee('Cutting charges');
        $copy = $res->viewData('bill');
        $this->assertNull($copy->bill_number);
        $this->assertFalse($copy->exists);
        $this->assertSame('2026-11-20', $copy->bill_date->toDateString());
        // Same 30-day credit period as 5 Nov -> 5 Dec.
        $this->assertSame('2026-12-20', $copy->due_date->toDateString());
        $this->assertSame($this->metals->id, $copy->vendor_id);
        $this->assertSame('PB-1', $res->viewData('duplicateOf')->bill_number);
        $this->assertCount(2, $res->viewData('items'));
        // Nothing saved by opening it.
        $this->assertSame(1, \App\Models\PurchaseBill::count());
    }
}
