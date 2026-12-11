<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * A draft saved in March with 18% GST; on 1 April the business moves to the
 * composition scheme (Company settings). Issuing the old draft now prints a
 * "Bill of Supply" that still collects CGST/SGST: s.10(4) forbids it and
 * s.31(3)(c) requires a bill of supply without tax. finalize() re-works a
 * stale draft when the customer's or business's STATE changed
 * (taxBasisIsStale), but not when the business's scheme did.
 */
class StaleCompositionDraftTest extends SalesAuditCase
{
    public function test_draft_saved_before_joining_composition_is_issued_without_tax(): void
    {
        $inv = $this->draft([
            ['description' => 'Cement bag', 'hsn_sac' => '2523', 'quantity' => 10, 'rate' => 1000, 'gst_rate' => 18],
        ]);
        $this->assertEqualsWithDelta(1800.0, (float) $inv->total_tax, 0.001, 'precondition: regular-scheme draft');

        $this->travel(1)->minutes();
        $this->company->forceFill(['composition_dealer' => true])->save();

        $inv = $this->issue($inv);

        $this->assertNotSame('draft', $inv->status, 'precondition: issued');
        $this->assertSame('Bill of Supply', $inv->documentTitle());
        $this->assertEqualsWithDelta(0.0, (float) $inv->total_tax, 0.001, 'a Bill of Supply went out collecting GST');
    }
}
