<?php

namespace Tests\Feature\Documents;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Proforma invoices and delivery challans: kept with quotations, each with
 * its own title and number series, never in a GST return, and convertible
 * to an invoice.
 */
class ProformaAndChallanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 10:00'));
        $this->user = User::factory()->create();
        $mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $company = Company::factory()->create(['user_id' => $this->user->id, 'state_id' => $mh->id]);
        $this->user->forceFill(['active_company_id' => $company->id])->save();
        $this->customer = Customer::factory()->create(['user_id' => $this->user->id, 'company_id' => $company->id, 'state_id' => $mh->id]);
    }

    private function make(string $type, array $extra = []): Quotation
    {
        $this->actingAs($this->user)->post(route('quotations.store'), array_merge([
            'doc_type' => $type, 'customer_id' => $this->customer->id, 'quote_date' => '2026-12-10',
            'items' => [['description' => 'Steel racks', 'hsn_sac' => '94032090', 'quantity' => 4, 'unit' => 'NOS', 'rate' => 2500, 'discount' => 0, 'gst_rate' => 18]],
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return Quotation::latest('id')->firstOrFail();
    }

    public function test_a_proforma_has_its_own_title_series_and_converts_to_an_invoice(): void
    {
        $this->actingAs($this->user)->get(route('quotations.create', ['type' => 'proforma']))->assertOk()
            ->assertSee('New proforma invoice')->assertSee('PI/26-27/0001');
        $pi = $this->make('proforma');
        $this->assertSame('proforma', $pi->docType());
        $this->actingAs($this->user)->post(route('quotations.send', $pi))->assertSessionHas('status');
        $pi->refresh();
        $this->assertSame('PI/26-27/0001', $pi->quote_number);
        $this->actingAs($this->user)->get(route('quotations.show', $pi))->assertOk()->assertSee('Proforma Invoice PI/26-27/0001');
        $this->actingAs($this->user)->get(route('quotations.pdf', $pi))->assertOk();

        // The quote series is left alone.
        $this->assertStringNotContainsString('PI/', $pi->company->fresh()->nextQuoteNumber());

        $this->actingAs($this->user)->post(route('quotations.convert', $pi))->assertRedirect();
        $this->assertSame(1, Invoice::count());
        $this->assertEqualsWithDelta(11800.0, (float) Invoice::first()->grand_total, 0.01);
    }

    public function test_sending_twice_or_emailing_a_draft_proforma_keeps_its_own_series(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $pi = $this->make('proforma');
        $this->actingAs($this->user)->post(route('quotations.share.email', $pi), [
            'to' => 'buyer@example.com', 'subject' => 'Proforma', 'body' => 'Please find it attached.',
        ])->assertRedirect();
        $pi->refresh();
        $this->assertSame('PI/26-27/0001', $pi->quote_number);
        $this->assertSame('sent', $pi->status);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\QuotationMail::class, function ($m) {
            $html = $m->render();

            return str_contains($html, 'Proforma Invoice PI/26-27/0001') && ! str_contains($html, 'Quotation summary');
        });
        $this->actingAs($this->user)->get(route('quotations.pdf', $pi))->assertOk();

        // A second Mark as sent (a double click) changes nothing.
        $this->assertFalse($pi->markSent());
        $this->assertSame('PI/26-27/0001', $pi->fresh()->quote_number);
        $this->assertStringContainsString('Proforma Invoice PI/26-27/0001', $pi->shareMessageText());
        $this->assertStringNotContainsString('Quotation', $pi->shareMessageText());
    }

    public function test_a_delivery_challan_records_its_purpose(): void
    {
        $dc = $this->make('challan', ['challan_purpose' => 'job_work']);
        $this->assertSame('Job work', $dc->challanPurposeLabel());
        $this->assertNull($dc->valid_until);
        $this->actingAs($this->user)->post(route('quotations.send', $dc));
        $this->assertSame('DC/26-27/0001', $dc->fresh()->quote_number);
        $this->actingAs($this->user)->get(route('quotations.show', $dc))->assertOk()->assertSee('Delivery Challan DC/26-27/0001');
        $this->actingAs($this->user)->get(route('quotations.edit', $dc))->assertStatus(302);
        // A plain quotation is still a quotation.
        $q = $this->make('quotation');
        $this->assertTrue($q->isQuote());
        $this->assertNull($q->challan_purpose);
    }
}
