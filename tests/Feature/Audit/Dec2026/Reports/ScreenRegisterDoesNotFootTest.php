<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * ReportController::show formats every amount, rows and total alike, with
 * rupees() (whole rupees, half up). Two invoices of Rs 100.50 show as 101
 * and 101 with a Total of 201: the on-screen register does not foot, and
 * the screen Total (201) differs from the sum a reader adds up (202).
 */
class ScreenRegisterDoesNotFootTest extends ReportsAuditCase
{
    public function test_screen_rows_add_up_to_the_screen_total(): void
    {
        $this->issue($this->customer, '2026-11-10', 100.50, 0);
        $this->issue($this->customer, '2026-11-11', 100.50, 0);
        $res = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'sales-register', 'from' => '2026-11-01', 'to' => '2026-11-30']));
        $fmt = $res->viewData('fmt');
        $col = ['key' => 'taxable', 'type' => 'money'];
        $num = fn ($v) => (float) str_replace(',', '', $fmt($col, $v));

        $shownRows = array_sum(array_map(fn ($r) => $num($r['taxable']), $res->viewData('rows')));
        $shownTotal = $num($res->viewData('totals')['taxable']);

        $this->assertEqualsWithDelta($shownRows, $shownTotal, 0.001, "Rows shown add to {$shownRows}, Total shown {$shownTotal}");
    }
}
