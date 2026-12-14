<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Company settings offer {YYYY} in the invoice number format. {YYYY} is the
 * CALENDAR year of the invoice date, but the counter restarts on 1 April
 * (financial year). January-March bills of FY 2026-27 and April-December
 * bills of FY 2027-28 therefore share the "INV/2027/" series: the new
 * year's counter runs into numbers January already used and jumps over
 * them, leaving a hole in FY 2027-28's series (Rule 46(b): consecutive,
 * unique for the financial year; GSTR-1 Table 13 range vs count).
 *
 *   FY 26-27 counter at 3 on 15 Jan 2027: INV/2027/0004, INV/2027/0005.
 *   FY 27-28 from 1 Apr 2027: 0001, 0002, 0003, then 0006 (0004-0005 skipped).
 */
class CalendarYearTokenSeriesTest extends SalesAuditCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bill(string $date): string
    {
        return (string) $this->issue($this->draft(
            [['description' => 'Item', 'hsn_sac' => '8471', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]],
            null, ['invoice_date' => $date]
        ))->invoice_number;
    }

    public function test_new_financial_year_series_has_no_holes(): void
    {
        $this->company->forceFill([
            'invoice_number_format' => 'INV/{YYYY}/{N}', 'invoice_number_padding' => 4,
            'invoice_counter' => 3, 'invoice_counter_fy' => 2026,
        ])->save();

        Carbon::setTestNow('2027-01-15 11:00:00');
        $jan = [$this->bill('2027-01-15'), $this->bill('2027-01-15')];
        $this->assertSame('0005', substr($jan[1], -4), 'precondition: FY 26-27 series continues');

        Carbon::setTestNow('2027-04-02 11:00:00');
        $fy2728 = [];
        foreach (range(1, 4) as $i) {
            $fy2728[] = $this->bill('2027-04-02');
        }

        $this->assertSame(['0001', '0002', '0003', '0004'], array_map(fn ($n) => substr($n, -4), $fy2728),
            'FY 2027-28 series skips numbers used in Jan-Mar: ' . implode(', ', $fy2728));
    }
}
