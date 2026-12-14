<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Illuminate\Support\Carbon;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * Rule 46(b): an invoice number is at most 16 characters (and the IRP
 * rejects a longer DocDtls.No). The setup wizard gives a 4-5 character
 * prefix the series "{prefix}/{FY_SHORT}/{N}" - "SHARM/26-27/0001" is
 * exactly 16. Company::renderNumber() only shortens a number that uses
 * {FY}, so the 10,000th bill of the year is "SHARM/26-27/10000" (17).
 */
class ShortYearNumberLengthTest extends SalesAuditCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-13 11:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_wizard_short_year_series_stays_within_16_characters_past_9999(): void
    {
        $this->company->forceFill(['invoice_number_format' => null])->save();
        $this->actingAs($this->user)->post(route('onboarding.business.save'), [
            'name' => 'Sharma Traders', 'state_id' => $this->mh->id, 'country' => 'India',
            'default_currency' => 'INR', 'invoice_prefix' => 'SHARM',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->company->refresh();
        $this->assertSame('SHARM/{FY_SHORT}/{N}', $this->company->invoice_number_format, 'precondition: wizard series');
        $this->company->forceFill([
            'gstin' => '27ABCDE1234F1Z5', 'invoice_counter' => 9999, 'invoice_counter_fy' => 2026,
        ])->save();

        $inv = $this->issue($this->draft([
            ['description' => 'Item', 'hsn_sac' => '8471', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18],
        ]));

        $this->assertLessThanOrEqual(16, strlen((string) $inv->invoice_number),
            "Rule 46(b) allows 16 characters; issued \"{$inv->invoice_number}\" (" . strlen((string) $inv->invoice_number) . ')');
    }
}
