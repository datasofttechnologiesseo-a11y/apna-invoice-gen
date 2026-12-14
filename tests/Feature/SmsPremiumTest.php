<?php

namespace Tests\Feature;

use App\Models\Quotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/**
 * "SMS" on the share panels is kept for the Premium plan: it opens a pop-up
 * saying so, sends nothing, and names no price.
 */
class SmsPremiumTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    private $biz;
    private $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWorkflow();
        $this->biz = $this->makeBusiness(['name' => 'Kiran Hardware']);
        $this->owner = $this->ownerOf($this->biz);
    }

    private function assertPremiumPopUp(string $html): void
    {
        $page = $this->flatten($html);
        $this->assertStringContainsString("\$dispatch('open-modal', 'sms-premium')", $html);
        $this->assertStringContainsString('SMS Premium', $page);
        $this->assertStringContainsString('SMS is part of the Premium plan', $page);
        $this->assertStringContainsString('Premium is coming soon.', $page);
        $this->assertStringContainsString('https://wa.me/917428693901?text=', $html);
        $this->assertStringNotContainsString('href="sms:', $html);
        $this->assertDoesNotMatchRegularExpression('/Premium[^<]{0,80}₹/u', $page, 'no price is named');
    }

    public function test_the_invoice_share_panel_shows_sms_as_premium(): void
    {
        $inv = $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['phone' => '98765 00001']));
        $this->assertPremiumPopUp($this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->getContent());
    }

    public function test_the_quotation_share_panel_shows_sms_as_premium(): void
    {
        $customer = $this->customerOf($this->biz, '27');
        $this->actingAs($this->owner)->post(route('quotations.store'), [
            'customer_id' => $customer->id, 'quote_date' => '2026-10-12', 'valid_until' => '2026-11-11', 'currency' => 'INR', 'style' => 'classic',
            'items' => [['description' => 'Steel almirah', 'hsn_sac' => '94031010', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $quote = Quotation::where('company_id', $this->biz->id)->latest('id')->firstOrFail();
        $this->assertPremiumPopUp($this->actingAs($this->owner)->get(route('quotations.show', $quote))->assertOk()->getContent());
    }
}
