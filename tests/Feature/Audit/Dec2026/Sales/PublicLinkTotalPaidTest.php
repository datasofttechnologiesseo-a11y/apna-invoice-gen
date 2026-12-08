<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use App\Http\Controllers\InvoiceShareController;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * The public share page shows "Total paid <grand total>" whenever the balance
 * is nil. After a credit note the customer paid less than the grand total
 * (or nothing at all, on a fully credited bill), so the page tells the
 * customer they paid money they never paid.
 *
 *   Invoice Rs 11,800; credit note Rs 1,180 (post-sale discount); customer
 *   pays Rs 10,620. Public page: "Total paid Rs 11,800". Correct: 10,620.
 */
class PublicLinkTotalPaidTest extends SalesAuditCase
{
    public function test_public_page_does_not_overstate_what_the_customer_paid(): void
    {
        $inv = $this->issue($this->draft([
            ['description' => 'Service', 'hsn_sac' => '998313', 'quantity' => 1, 'rate' => 10000, 'gst_rate' => 18],
        ]));
        $this->assertEqualsWithDelta(11800.0, (float) $inv->grand_total, 0.001);

        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => now()->toDateString(), 'amount' => 1180, 'reason' => 'post_sale_discount',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('invoices.payments', $inv), [
            'amount' => 10620, 'method' => 'upi', 'received_at' => now()->toDateString(), 'reference_number' => 'UTR1',
        ])->assertSessionHasNoErrors();
        $inv->refresh();
        $this->assertEqualsWithDelta(0.0, (float) $inv->balance, 0.001, 'precondition: settled');
        $this->assertEqualsWithDelta(10620.0, (float) $inv->paid_amount, 0.001);

        $page = $this->get(InvoiceShareController::makePublicUrl($inv))->assertOk()->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($page));

        $this->assertStringNotContainsString('Total paid ₹11,800', $text, 'public page says the customer paid the full grand total');
    }

    /**
     * The public page loads the company with only id, name and upi_id, so
     * documentTitle() sees no GSTIN and calls a Tax Invoice (or a composition
     * Bill of Supply) a plain "Invoice" in the page title and the WhatsApp
     * preview, while the PDF behind it says "Tax Invoice".
     */
    public function test_public_page_names_the_document_as_the_pdf_does(): void
    {
        $inv = $this->issue($this->draft([
            ['description' => 'Service', 'hsn_sac' => '998313', 'quantity' => 1, 'rate' => 10000, 'gst_rate' => 18],
        ]));
        $this->assertSame('Tax Invoice', $inv->documentTitle(), 'precondition');

        $page = $this->get(InvoiceShareController::makePublicUrl($inv))->assertOk()->getContent();

        $this->assertStringContainsString('Tax Invoice ' . $inv->invoice_number, $page, 'public page title drops "Tax"');
    }
}
