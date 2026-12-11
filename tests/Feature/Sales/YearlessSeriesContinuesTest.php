<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * A number series without the year in it ("INV-0001") cannot start again
 * on 1 April: INV-0001 already exists. It carries on (INV-0003 after
 * INV-0002), and the preview on the form says so. A series with the year
 * ({FY}) still restarts at 0001.
 */
class YearlessSeriesContinuesTest extends SalesAuditCase
{
    private const ITEM = [['description' => 'Cable', 'hsn_sac' => '8544', 'quantity' => 1, 'rate' => 100, 'gst_rate' => 18]];

    public function test_yearless_series_carries_on_into_the_new_financial_year(): void
    {
        $this->company->forceFill(['invoice_number_format' => null, 'invoice_prefix' => 'INV', 'invoice_number_padding' => 4])->save();

        Carbon::setTestNow('2027-03-30 10:00:00');
        $a = $this->issue($this->draft(self::ITEM));
        $b = $this->issue($this->draft(self::ITEM));
        $this->assertSame(['INV-0001', 'INV-0002'], [$a->invoice_number, $b->invoice_number]);

        Carbon::setTestNow('2027-04-02 10:00:00');
        $this->assertSame('INV-0003', $this->company->fresh()->nextInvoiceNumber());
        $c = $this->issue($this->draft(self::ITEM));
        $this->assertSame('INV-0003', $c->invoice_number);

        Carbon::setTestNow();
    }

    public function test_series_with_the_year_restarts_each_april(): void
    {
        $this->company->forceFill(['invoice_number_format' => 'INV/{FY_SHORT}/{N}', 'invoice_number_padding' => 4])->save();

        Carbon::setTestNow('2027-03-30 10:00:00');
        $this->assertSame('INV/26-27/0001', $this->issue($this->draft(self::ITEM))->invoice_number);

        Carbon::setTestNow('2027-04-02 10:00:00');
        $this->assertSame('INV/27-28/0001', $this->issue($this->draft(self::ITEM))->invoice_number);

        Carbon::setTestNow();
    }
}
