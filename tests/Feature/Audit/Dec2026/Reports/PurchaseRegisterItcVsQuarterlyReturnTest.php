<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

use App\Services\Gstr3bBuilder;
use Illuminate\Support\Carbon;

/**
 * PurchaseRegister's "ITC Claimable" asks isItcTimeBarred() with no period,
 * i.e. against the end of the booked MONTH. GSTR-3B asks it against the end
 * of the return period. For a QRMP filer the October-December return is past
 * the s.16(4) limit (31 Oct after the bill's FY) while October alone is not,
 * so for the same Oct-Dec range the register says Rs 1,800 is claimable and
 * the quarterly GSTR-3B claims nothing and lists it as time-barred.
 */
class PurchaseRegisterItcVsQuarterlyReturnTest extends ReportsAuditCase
{
    public function test_register_itc_for_a_quarter_equals_the_quarterly_return(): void
    {
        // A QRMP filer: its last GSTR-3B marked filed was a quarter's.
        \App\Models\GstReturnFiling::create(['company_id' => $this->company->id, 'return_type' => 'gstr3b',
            'period_start' => '2026-07-01', 'quarterly' => true, 'filed_on' => '2026-10-22', 'user_id' => $this->user->id]);
        $v = $this->makeVendor('Alpha Metals', '27AAACA1111F1Z1');
        $bill = $this->bill($v, '2026-10-20', 'AM/25-26/0099', 10000, 18, ['paid_now' => 11800]);
        // FY 2025-26 bill, booked on 20 Oct 2026 (its own month was locked).
        $bill->forceFill(['bill_date' => '2025-05-10', 'booked_on' => '2026-10-20'])->save();

        $q3b = app(Gstr3bBuilder::class)->build($this->company, Carbon::parse('2026-10-01'), Carbon::parse('2026-12-31')->endOfDay());
        $this->assertEqualsWithDelta(1800.00, $q3b['itc_time_barred']['total'], 0.001, 'precondition: Q3 return treats it as time-barred');

        $reg = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'purchase-register', 'from' => '2026-10-01', 'to' => '2026-12-31']))->viewData('totals');
        $this->assertEqualsWithDelta(0.00, $reg['itc'], 0.001, 'Purchase register shows time-barred credit as claimable for the quarter.');
    }
}
