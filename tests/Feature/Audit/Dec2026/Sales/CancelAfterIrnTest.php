<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Rule 48(4) e-invoicing: once an IRN is generated the invoice can be
 * cancelled on the IRP only within 24 hours (and only in full); after that it
 * stays in the IRP and auto-populates GSTR-1, and the only correction is a
 * credit note (s.34). The app lets an e-invoiced bill be cancelled at any
 * time, silently, with no mention of the IRN: the books then drop a supply
 * that the IRP and GSTR-1 still report.
 *
 *   Invoice INV-0001, IRN acknowledged three days ago -> Cancel -> status
 *   "cancelled", excluded from the app's GSTR-1. Correct: refuse (or at
 *   least warn) and point to a credit note.
 */
class CancelAfterIrnTest extends SalesAuditCase
{
    public function test_e_invoice_older_than_24_hours_is_not_silently_cancelled(): void
    {
        $inv = $this->issue($this->draft([
            ['description' => 'Steel rods', 'hsn_sac' => '7214', 'quantity' => 10, 'rate' => 5000, 'gst_rate' => 18],
        ]));
        $inv->forceFill([
            'irn' => str_repeat('ab', 32),
            'irn_ack_number' => '112410000000001',
            'irn_ack_date' => now()->subDays(3),
        ])->save();

        // Past 24 hours: no cancel dialog, the menu points to a credit note,
        // and a cancel request is refused.
        $page = $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->getContent();
        $this->assertFalse(strpos($page, 'id="cancel-invoice-modal"'), 'cancel dialog offered for an e-invoice past 24 hours');
        $this->assertStringContainsString('Issue a credit note instead', $page);

        $this->actingAs($this->user)->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Wrong buyer billed']);
        $this->assertNotSame('cancelled', $inv->fresh()->status, 'an e-invoice past the 24-hour IRP window was cancelled');

        // Within 24 hours the dialog says to cancel the IRN on the portal too.
        $inv->forceFill(['irn_ack_date' => now()->subHours(3)])->save();
        $page = $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->getContent();
        $dialog = substr($page, (int) strpos($page, 'id="cancel-invoice-modal"'), 4000);
        $this->assertStringContainsString('Cancel its IRN on the e-invoice portal too', $dialog);
    }
}
