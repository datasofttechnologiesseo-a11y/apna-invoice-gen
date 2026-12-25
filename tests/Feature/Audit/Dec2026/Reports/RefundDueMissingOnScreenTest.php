<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * /reports/receivables-aging renders reports.partials.aging, which shows only
 * the buckets and Total. The Excel/CSV/PDF of the same report carry two more
 * columns, "Refund due" and "Net (ledger)", and a different bottom line
 * (944 here against 1,180 on screen). A customer owed a refund shows on
 * screen as a row of dashes with Rs 0 and 0 invoices.
 */
class RefundDueMissingOnScreenTest extends ReportsAuditCase
{
    public function test_screen_shows_the_refund_and_net_the_export_carries(): void
    {
        $inv = $this->issue($this->customer, '2026-11-10', 1000);
        $this->pay($inv, '2026-11-12', 1180);
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => '2026-11-20', 'amount' => 236, 'reason' => 'post_sale_discount',
        ])->assertSessionHasNoErrors();
        $this->issue($this->makeCustomer('Rao Industries', '27AAACR5678B1Z2'), '2026-11-10', 1000);

        $csv = $this->csvRows($this->export('receivables-aging', 'csv'));
        $total = collect($csv)->first(fn ($r) => ($r[0] ?? null) === 'Total');
        $this->assertSame(['1180.00', '-236.00', '0.00', '944.00'], array_slice($total, 8, 4), 'precondition: export total, refund, advance, net');

        $html = $this->actingAs($this->user)->get(route('reports.show', 'receivables-aging'))->getContent();
        $this->assertStringContainsString('Refund due', $html, 'Screen omits the Refund due column the export has.');
        $this->assertStringContainsString('944', $html, 'Screen never shows the net 944 the export totals to.');
    }
}
