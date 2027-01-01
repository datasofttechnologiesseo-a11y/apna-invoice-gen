<?php

namespace Tests\Feature;

use App\Models\Quotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

/**
 * "SMS" on the share panels opens the phone's own Messages app with the
 * customer's number and the text filled in. Without a number it is not shown.
 */
class SmsLinkTest extends TestCase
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

    private function assertSmsLink(string $html, string $number): void
    {
        $this->assertStringContainsString('href="sms:+' . $number . '?&amp;body=', $html);
        $this->assertStringNotContainsString('sms-premium', $html);
        $this->assertStringNotContainsString('SMS Soon', $this->flatten($html));
    }

    public function test_the_invoice_share_panel_opens_the_phones_messages(): void
    {
        $inv = $this->webIssued($this->owner, $this->customerOf($this->biz, '27', ['phone' => '98765 00001']));
        $this->assertSmsLink($this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->getContent(), '919876500001');
    }

    public function test_the_quotation_share_panel_opens_the_phones_messages(): void
    {
        $customer = $this->customerOf($this->biz, '27', ['phone' => '98765 00002']);
        $this->actingAs($this->owner)->post(route('quotations.store'), [
            'customer_id' => $customer->id, 'quote_date' => '2026-10-12', 'valid_until' => '2026-11-11', 'currency' => 'INR', 'style' => 'classic',
            'items' => [['description' => 'Steel almirah', 'hsn_sac' => '94031010', 'quantity' => 1, 'unit' => 'NOS', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $quote = Quotation::where('company_id', $this->biz->id)->latest('id')->firstOrFail();
        $this->assertSmsLink($this->actingAs($this->owner)->get(route('quotations.show', $quote))->assertOk()->getContent(), '919876500002');

        $customer->forceFill(['phone' => null])->save();
        $this->get(route('quotations.show', $quote))->assertOk()->assertDontSee('href="sms:', false);
    }
}
