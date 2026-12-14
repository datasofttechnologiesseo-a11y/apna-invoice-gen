<?php

namespace Tests\Feature\Documents;

use App\Services\TallyExport;
use Illuminate\Support\Carbon;
use Tests\Feature\TaxCategories\TaxCategoryTestCase;

/** The Tally XML parses, makes the ledgers, and every voucher balances. */
class TallyExportTest extends TaxCategoryTestCase
{
    public function test_sales_credit_notes_and_receipts_export_balanced(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 10:00'));
        $inv = $this->issue($this->registered, [
            $this->line(1000.25, 18, 'taxable', ['description' => 'Cable']),
            $this->line(400, 5, 'taxable', ['description' => 'Tape']),
        ]);
        $this->issue($this->walkIn, [$this->line(300, 0, 'exempt', ['description' => 'Vegetables'])]);
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => '2026-12-12', 'reason' => 'post_sale_discount', 'amount' => 118,
        ]);
        $this->actingAs($this->user)->post(route('invoices.payments', $inv), [
            'amount' => 500, 'received_at' => '2026-12-12', 'method' => 'upi',
        ]);

        [$from, $to] = $this->december();
        $xml = app(TallyExport::class)->build($this->company, $from, $to);
        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);

        $ledgers = array_map('strval', $doc->xpath('//LEDGER/@NAME'));
        $this->assertContains('Raj Traders', $ledgers);
        $this->assertContains('Sales @ 18%', $ledgers);
        $this->assertContains('Sales @ 5%', $ledgers);
        $this->assertContains('Output CGST', $ledgers);
        $this->assertContains('Sales exempt or nil rated', $ledgers);

        $types = [];
        foreach ($doc->xpath('//VOUCHER') as $v) {
            $types[] = (string) $v['VCHTYPE'];
            $sum = 0.0;
            foreach ($v->{'ALLLEDGERENTRIES.LIST'} as $e) {
                $sum += (float) $e->AMOUNT;
            }
            $this->assertEqualsWithDelta(0.0, $sum, 0.001, 'Voucher ' . $v->VOUCHERNUMBER . ' does not balance');
        }
        $this->assertSame(2, count(array_keys($types, 'Sales')));
        $this->assertContains('Receipt', $types);
        $this->assertContains('Credit Note', $types);

        $this->actingAs($this->user)->get(route('finance.export.tally', ['period' => 'this_month']))
            ->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    }
}
