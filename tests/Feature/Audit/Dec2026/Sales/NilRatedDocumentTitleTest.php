<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Rule 49 CGST Rules: a registered person supplying exempted (nil-rated)
 * goods issues a bill of supply instead of a tax invoice. The GSTR-1 CSV
 * export already labels such an invoice "Bill of Supply", but the invoice
 * page, PDF and print all title the same document "Tax Invoice", because
 * Invoice::documentTitle() only looks at the GSTIN and the composition flag.
 *
 *   One line: fresh tomatoes, HSN 0702, 0% -> PDF "Tax Invoice",
 *   GSTR-1 CSV "Bill of Supply". Correct: "Bill of Supply" on both.
 */
class NilRatedDocumentTitleTest extends SalesAuditCase
{
    public function test_all_nil_rated_invoice_is_titled_as_the_gstr1_export_calls_it(): void
    {
        $inv = $this->issue($this->draft([
            ['description' => 'Fresh tomatoes', 'hsn_sac' => '0702', 'quantity' => 100, 'unit' => 'KGS', 'rate' => 30, 'gst_rate' => 0],
        ]));
        $this->assertNotSame('draft', $inv->status, 'precondition: issued');

        $csv = $this->actingAs($this->user)->get(route('invoices.gstr1', [
            'from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString(),
        ]))->streamedContent();
        $row = collect(explode("\n", $csv))->first(fn ($l) => str_starts_with($l, $inv->invoice_number . ','));
        $this->assertNotNull($row, 'precondition: invoice in the CSV');
        $this->assertStringContainsString('Bill of Supply', $row, 'precondition: CSV calls it a bill of supply');

        $this->assertSame('Bill of Supply', $inv->documentTitle(), 'the PDF/page title says "Tax Invoice" for a nil-rated bill of supply');
    }
}
