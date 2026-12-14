<?php

namespace Tests\Feature\SalesGst;

use App\Models\Quotation;
use Laravel\Sanctum\Sanctum;

/**
 * Quotations are in rupees at rate 1 on the website; the API now stores them
 * the same way, whatever currency code the caller sends.
 *
 * One line ₹1,000 + 18% (intra-state): total ₹1,180, in INR.
 */
class QuotationApiCurrencyTest extends SalesGstTestCase
{
    private function payload(array $over = []): array
    {
        return $over + [
            'customer_id' => $this->local->id,
            'quote_date' => '2026-11-10',
            'items' => [['description' => 'Consulting', 'hsn_sac' => '998311', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18]],
        ];
    }

    public function test_api_store_and_update_keep_quotations_in_rupees(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/quotations', $this->payload(['currency' => 'USD']))->assertCreated();
        $q = Quotation::latest('id')->firstOrFail();
        $this->assertSame('INR', $q->currency);
        $this->assertEqualsWithDelta(1.0, (float) $q->exchange_rate, 0.0001);
        $this->assertEqualsWithDelta(1180.00, (float) $q->grand_total, 0.001);

        $this->putJson("/api/quotations/{$q->id}", $this->payload(['currency' => 'EUR']))->assertOk();
        $q->refresh();
        $this->assertSame('INR', $q->currency);
        $this->assertEqualsWithDelta(1.0, (float) $q->exchange_rate, 0.0001);
    }

    public function test_web_store_matches_the_api(): void
    {
        $this->actingAs($this->user)->post(route('quotations.store'), $this->payload(['currency' => 'USD']))->assertRedirect();
        $q = Quotation::latest('id')->firstOrFail();
        $this->assertSame('INR', $q->currency);
        $this->assertEqualsWithDelta(1.0, (float) $q->exchange_rate, 0.0001);
    }
}
