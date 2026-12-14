<?php

namespace Tests\Feature\Audit\Dec2026\Purchases;

use App\Models\Expense;
use App\Services\Gstr3bBuilder;
use Illuminate\Support\Carbon;

/**
 * s.16(4) is judged against the bill's booked month. When the books are not
 * locked, an old bill entered today is booked in its own (long past, usually
 * already filed) month, so it is never time-barred: its credit is put into a
 * return that was filed long ago and the GST is kept out of cost.
 */
class OldBillTimeBarWithoutLockTest extends PurchasesAuditCase
{
    /**
     * Today 8 Dec 2026, books never locked. A supplier invoice of 10 Jun 2025
     * (FY 2025-26) is found and entered. The last return that could carry its
     * credit was October 2026's (filed by 20 Nov 2026, limit 30 Nov 2026):
     * the credit is lost and the 1,800 of GST is a cost. The app counts it as
     * input credit in June 2025's GSTR-3B and leaves it out of the P&L cost.
     */
    public function test_an_old_bill_entered_after_the_s16_4_limit_is_time_barred_even_without_a_lock(): void
    {
        $this->at('2026-12-08 11:00');
        $this->actingAs($this->user)->post(route('purchases.store'), [
            'vendor_id' => $this->vendor->id, 'bill_number' => 'MM/OLD/1', 'bill_date' => '2025-06-10',
            'itc_eligible' => 1, 'reverse_charge' => 0, 'expense_category' => 'office_supplies',
            'items' => [['description' => 'Steel sheet', 'hsn_sac' => '72085100', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 10000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();

        $june2025 = app(Gstr3bBuilder::class)->build($this->company, Carbon::parse('2025-06-01'), Carbon::parse('2025-06-30')->endOfDay());
        $expense = Expense::where('company_id', $this->company->id)->whereNotNull('purchase_bill_id')->firstOrFail();

        $this->assertFalse((bool) $expense->itc_eligible,
            'the 1,800 GST on a FY 2025-26 bill entered on 8 Dec 2026 is treated as claimable credit, not cost');
        $this->assertEqualsWithDelta(0.0, (float) $june2025['itc']['total'], 0.01,
            'June 2025 GSTR-3B (filed in July 2025) now claims ' . $june2025['itc']['total'] . ' of credit entered in Dec 2026');
    }
}
