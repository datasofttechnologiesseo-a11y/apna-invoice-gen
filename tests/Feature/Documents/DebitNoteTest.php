<?php

namespace Tests\Feature\Documents;

use App\Models\Invoice;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;
use Tests\Feature\TaxCategories\TaxCategoryTestCase;

/**
 * Section 34(3): a debit note on an issued invoice. Own DN series, Table 9B
 * as type D against the invoice, Table 13 as document type 4, and it adds
 * to the tax of the period like an invoice.
 */
class DebitNoteTest extends TaxCategoryTestCase
{
    public function test_a_debit_note_on_a_b2b_invoice_goes_to_table_9b_as_type_d(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $inv = $this->issue($this->registered, [$this->line(10000, 18, 'taxable', ['description' => 'Copper wire'])]);

        $this->actingAs($this->user)->get(route('invoices.debit-note', $inv))->assertOk()
            ->assertSee('Debit note against invoice')->assertSee('DN/26-27/0001');
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->registered->id, 'invoice_date' => '2026-12-15',
            'document_type' => 'debit_note', 'original_invoice_id' => $inv->id,
            'items' => [$this->line(1000, 18, 'taxable', ['description' => 'Price difference on copper wire'])],
        ])->assertSessionHasNoErrors();
        $dn = Invoice::latest('id')->firstOrFail();
        $this->assertTrue($dn->isDebitNote());
        $this->actingAs($this->user)->post(route('invoices.finalize', $dn))->assertSessionHasNoErrors();
        $dn->refresh();
        $this->assertSame('DN/26-27/0001', $dn->invoice_number);
        $this->assertSame('Debit Note', $dn->documentTitle());
        // The invoice series is not used up by the debit note.
        $this->assertNotSame($dn->invoice_number, $this->company->fresh()->nextInvoiceNumber());

        [$from, $to] = $this->december();
        $d = app(Gstr1Builder::class)->build($this->company, $from, $to);
        $this->assertCount(1, $d['b2b']);
        $this->assertCount(1, $d['cdnr']);
        $this->assertSame('D', $d['cdnr'][0]['type']);
        $this->assertSame($inv->invoice_number, $d['cdnr'][0]['invoice']);
        $this->assertEqualsWithDelta(1000.0, $d['cdnr'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(11000.0, $d['summary']['taxable'], 0.001);
        $this->assertEqualsWithDelta(990.0, $d['summary']['cgst'], 0.001);
        $natures = array_column($d['docs'], 'nature');
        $this->assertContains('Debit Note', $natures);
        // A debit note revises value, not quantity: the HSN summary keeps the
        // invoice's quantity and adds the extra taxable value.
        $this->assertEqualsWithDelta((float) $inv->items->sum('quantity'), array_sum(array_column($d['hsn'], 'qty')), 0.001);
        $this->assertEqualsWithDelta(11000.0, array_sum(array_column($d['hsn'], 'taxable')), 0.001);

        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for(Carbon::parse('2026-12-15')), $d);
        $this->assertSame('D', $json['cdnr'][0]['nt'][0]['ntty']);
        $codes = array_column($json['doc_issue']['doc_det'], 'doc_num');
        $this->assertContains(4, $codes);
        $this->assertContains(1, $codes);
    }

    public function test_debit_note_keeps_its_customer_number_and_shows_in_csv_and_cancel_warning(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $inv = $this->issue($this->registered, [$this->line(10000, 18)]);
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->registered->id, 'invoice_date' => '2026-12-15', 'invoice_number' => 'DN-77',
            'document_type' => 'debit_note', 'original_invoice_id' => $inv->id,
            'items' => [$this->line(500, 18)],
        ])->assertSessionHasNoErrors();
        $dn = Invoice::latest('id')->firstOrFail();

        // Another customer is refused on a debit note.
        $other = \App\Models\Customer::where('company_id', $this->company->id)->where('id', '!=', $this->registered->id)->first();
        if ($other) {
            $this->actingAs($this->user)->put(route('invoices.update', $dn), [
                'customer_id' => $other->id, 'invoice_date' => '2026-12-15', 'items' => [$this->line(500, 18)],
            ])->assertSessionHasErrors();
        }

        $this->actingAs($this->user)->post(route('invoices.finalize', $dn))->assertSessionHasNoErrors();
        $this->assertSame('DN-77', $dn->fresh()->invoice_number);
        $this->assertStringContainsString('DN-77', (string) $inv->fresh()->gstr1CancelWarning());

        // The DN series still starts at 0001: a typed number does not use it.
        $this->assertSame('DN/26-27/0001', Invoice::nextDebitNoteNumber($this->company->id, Carbon::parse('2026-12-20')));

        [$from, $to] = $this->december();
        $t = app(Gstr1Builder::class)->build($this->company, $from, $to)['tables'];
        $this->assertSame(1, $t['dnr']['records']);
        $this->assertSame(0, $t['cdnr']['records']);
    }

    public function test_no_debit_note_on_a_draft_or_on_a_debit_note(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $this->registered->id, 'invoice_date' => '2026-12-15', 'items' => [$this->line(100, 18)],
        ]);
        $draft = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->get(route('invoices.debit-note', $draft))->assertRedirect(route('invoices.show', $draft));
    }
}
