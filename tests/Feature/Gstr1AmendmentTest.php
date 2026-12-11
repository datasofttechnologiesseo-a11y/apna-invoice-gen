<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Gstr1Amendment;
use App\Models\Invoice;
use App\Models\State;
use App\Models\User;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Support\ReturnPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Amending a document already in a filed GSTR-1 (Tables 9A, 10), without
 * changing the document. October is filed on 10 November; amendments are
 * recorded on 12 November and reported in November's GSTR-1.
 *
 * Invoice: 10 m copper wire at Rs 1,000, 18% = taxable 10,000, CGST 900 +
 * SGST 900 within Maharashtra.
 */
class Gstr1AmendmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;
    private State $mh;
    private State $ka;
    private Customer $buyer;
    private Customer $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-05 11:00:00'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'invoice_prefix' => 'INV', 'invoice_counter' => 0, 'composition_dealer' => false, 'einvoice_enabled' => false,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $make = fn (?string $gstin, string $name) => Customer::factory()->create([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $this->mh->id, 'gstin' => $gstin, 'name' => $name,
        ]);
        $this->buyer = $make('27AAACR5055K1Z7', 'Raj Traders');
        $this->walkIn = $make(null, 'Walk-in buyer');
    }

    private function issue(Customer $c, float $qty = 10): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $c->id, 'invoice_date' => '2026-10-05',
            'items' => [['description' => 'Copper wire', 'hsn_sac' => '85444999', 'quantity' => $qty, 'unit' => 'MTR', 'rate' => 1000, 'gst_rate' => 18]],
        ])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();

        return $inv->fresh();
    }

    private function fileOctober(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 11:00:00'));
        $this->actingAs($this->user)->from(route('finance.returns', ['month' => '2026-10']))
            ->post(route('finance.returns.filed'), ['return_type' => 'gstr1', 'month' => '2026-10', 'filed_on' => '2026-11-10'])
            ->assertSessionHasNoErrors();
    }

    private function november(): array
    {
        return app(Gstr1Builder::class)->build($this->company->fresh(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
    }

    public function test_wrong_gstin_and_place_of_supply_go_in_b2ba_with_the_tax_heads_moved(): void
    {
        $inv = $this->issue($this->buyer);
        // Not filed yet: correct it in the return itself.
        $this->actingAs($this->user)->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'reason' => 'GSTIN typed wrong'])
            ->assertSessionHasErrors('amendment');
        $this->fileOctober();
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('GSTR-1 amendment')->assertSee('Record an amendment');

        $this->post(route('invoices.amendments.store', $inv), [
            'document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'pos_state_id' => $this->ka->id, 'reason' => 'Billed the Bengaluru branch',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(1, Gstr1Amendment::count());
        // The invoice itself is unchanged.
        $this->assertSame('27AAACR5055K1Z7', $inv->fresh()->billedCustomer()->gstin);

        $d = $this->november();
        $this->assertCount(1, $d['b2ba']);
        $row = $d['b2ba'][0];
        $this->assertSame([$inv->invoice_number, '29AAACB1234C1ZB', '29-Karnataka'], [$row['onumber'], $row['gstin'], $row['pos']]);
        $this->assertEqualsWithDelta(10000.0, $row['taxable'], 0.001);
        $this->assertEqualsWithDelta(1800.0, $row['igst'], 0.001);
        $this->assertEqualsWithDelta(0.0, $row['cgst'], 0.001);
        // GSTR-3B of November: IGST 1,800 in, CGST and SGST 900 each out.
        $this->assertEqualsWithDelta(1800.0, $d['summary']['igst'], 0.001);
        $this->assertEqualsWithDelta(-900.0, $d['summary']['cgst'], 0.001);
        $this->assertEqualsWithDelta(0.0, $d['summary']['taxable'], 0.001);
        $this->assertSame(1, $d['tables']['b2ba']['records']);

        $json = app(Gstr1Json::class)->build($this->company->fresh(), ReturnPeriod::for(Carbon::parse('2026-11-15')), $d);
        $this->assertSame('29AAACB1234C1ZB', $json['b2ba'][0]['ctin']);
        $this->assertSame($inv->invoice_number, $json['b2ba'][0]['inv'][0]['oinum']);
        $this->assertSame('29', $json['b2ba'][0]['inv'][0]['pos']);

        // October as filed does not change.
        $oct = app(Gstr1Builder::class)->build($this->company->fresh(), Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $this->assertSame('27AAACR5055K1Z7', $oct['b2b'][0]['gstin']);

        // One amendment per document; removing it is allowed while November is open.
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '27AAACR5055K1Z7', 'reason' => 'Second try'])
            ->assertSessionHasErrors('amendment');
        $this->delete(route('invoices.amendments.destroy', [$inv, Gstr1Amendment::first()]))->assertSessionHas('status');
        $this->assertSame([], $this->november()['b2ba']);
    }

    public function test_cancelled_b2c_invoice_is_amended_to_nil_in_table_10_and_clears_the_check(): void
    {
        $inv = $this->issue($this->walkIn);
        $this->issue($this->walkIn, 5);
        $this->fileOctober();
        $this->post(route('invoices.cancel', $inv), ['cancellation_reason' => 'Order called off'])->assertSessionHasNoErrors();

        $this->travelTo(Carbon::parse('2026-12-05 11:00:00'));
        $this->get(route('finance.returns', ['month' => '2026-11']))->assertSee('1 invoice was cancelled after being filed');

        // Amendments go in an open month: November is still open on 5 Dec.
        $this->travelTo(Carbon::parse('2026-11-25 11:00:00'));
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'nil' => 1, 'reason' => 'Cancelled after filing'])
            ->assertSessionHasNoErrors();

        $d = $this->november();
        $this->assertCount(1, $d['b2csa']);
        $row = $d['b2csa'][0];
        $this->assertSame(['2026-10', '27-Maharashtra'], [$row['omon'], $row['pos']]);
        // October had 15,000 to walk-in buyers; revised to 5,000.
        $this->assertEqualsWithDelta(5000.0, $row['taxable'], 0.001);
        $this->assertEqualsWithDelta(450.0, $row['cgst'], 0.001);
        $this->assertEqualsWithDelta(-10000.0, $d['summary']['taxable'], 0.001);
        $this->assertEqualsWithDelta(-900.0, $d['summary']['sgst'], 0.001);
        $this->assertEqualsWithDelta(-10000.0, collect($d['hsn'])->firstWhere('hsn', '85444999')['taxable'], 0.001);

        $this->travelTo(Carbon::parse('2026-12-05 11:00:00'));
        $this->get(route('finance.returns', ['month' => '2026-11']))->assertDontSee('cancelled after being filed');

        // A live invoice is not amended to nil: that is a credit note.
        $live = Invoice::where('status', '!=', 'cancelled')->firstOrFail();
        $this->travelTo(Carbon::parse('2026-11-25 11:00:00'));
        $this->post(route('invoices.amendments.store', $live), ['document' => 'invoice', 'nil' => 1, 'reason' => 'Wrong'])
            ->assertSessionHasErrors('nil');
    }

    public function test_b2c_buyer_who_had_a_gstin_moves_to_b2b_this_month(): void
    {
        $inv = $this->issue($this->walkIn);
        $this->fileOctober();
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '27AAACR5055K1Z7', 'reason' => 'Buyer gave GSTIN late'])
            ->assertSessionHasNoErrors();

        $d = $this->november();
        // Table 10: October's walk-in figure revised to nil; Table 4A: the invoice, with its own date.
        $this->assertEqualsWithDelta(0.0, $d['b2csa'][0]['taxable'], 0.001);
        $this->assertSame([$inv->invoice_number, '27AAACR5055K1Z7', '2026-10-05'], [$d['b2b'][0]['number'], $d['b2b'][0]['gstin'], $d['b2b'][0]['date']->toDateString()]);
        $this->assertEqualsWithDelta(0.0, $d['summary']['taxable'], 0.001);
        $hsn = collect($d['hsn']);
        $this->assertEqualsWithDelta(10000.0, $hsn->firstWhere('tab', 'B2B')['taxable'], 0.001);
        $this->assertEqualsWithDelta(-10000.0, $hsn->firstWhere('tab', 'B2C')['taxable'], 0.001);
    }

    public function test_the_time_limit_and_staff_are_respected(): void
    {
        $inv = $this->issue($this->buyer);
        $this->fileOctober();
        // FY 2026-27: amendments up to 30 November 2027.
        $this->travelTo(Carbon::parse('2027-12-02 11:00:00'));
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'reason' => 'Too late'])
            ->assertSessionHasErrors('amendment');
        $this->assertSame(0, Gstr1Amendment::count());
    }

    public function test_a_credit_note_to_a_wrong_gstin_goes_in_cdnra(): void
    {
        $inv = $this->issue($this->buyer);
        $this->travelTo(Carbon::parse('2026-10-20 11:00:00'));
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => '2026-10-20', 'amount' => 1180, 'reason' => array_key_first(config('credit_note_reasons')),
        ])->assertRedirect();
        $cn = \App\Models\CreditNote::firstOrFail();
        $this->fileOctober();

        $this->post(route('invoices.amendments.store', $inv), ['document' => 'cn:' . $cn->id, 'gstin' => '29AAACB1234C1ZB', 'reason' => 'Note sent to the wrong branch'])
            ->assertSessionHasNoErrors();
        $d = $this->november();
        $this->assertCount(1, $d['cdnra']);
        $this->assertSame([$cn->credit_note_number, '29AAACB1234C1ZB'], [$d['cdnra'][0]['onumber'], $d['cdnra'][0]['gstin']]);
        $this->assertEqualsWithDelta(1000.0, $d['cdnra'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(0.0, $d['summary']['taxable'], 0.001);
        $json = app(Gstr1Json::class)->build($this->company->fresh(), ReturnPeriod::for(Carbon::parse('2026-11-15')), $d);
        $this->assertSame($cn->credit_note_number, $json['cdnra'][0]['nt'][0]['ont_num']);
    }

    /**
     * Found by using the app (December 2026). The message after saving read
     * "Amendment of recorded": inside the model `$this->original` is
     * Eloquent's own copy of the row, not the `original` column, so the
     * document number came back empty and every amendment was labelled 9A.
     */
    public function test_the_saved_message_names_the_document_and_its_table(): void
    {
        $inv = $this->issue($this->buyer);
        $this->travelTo(Carbon::parse('2026-10-20 11:00:00'));
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => '2026-10-20', 'amount' => 1180, 'reason' => array_key_first(config('credit_note_reasons')),
        ])->assertRedirect();
        $cn = \App\Models\CreditNote::firstOrFail();
        $this->fileOctober();

        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1ZB', 'reason' => 'GSTIN typed wrong'])
            ->assertSessionHas('status', "Amendment of {$inv->invoice_number} recorded. It goes in Table 9A (B2BA) of the GSTR-1 for November 2026.");
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'cn:' . $cn->id, 'gstin' => '29AAACB1234C1ZB', 'reason' => 'Note sent to the wrong branch'])
            ->assertSessionHas('status', "Amendment of {$cn->credit_note_number} recorded. It goes in Table 9C (CDNRA) of the GSTR-1 for November 2026.");

        $first = Gstr1Amendment::whereNull('credit_note_id')->firstOrFail();
        $this->assertSame($inv->invoice_number, $first->documentNumber());
        $this->assertSame('Table 9C (CDNRA)', Gstr1Amendment::whereNotNull('credit_note_id')->firstOrFail()->tableLabel());
        $this->delete(route('invoices.amendments.destroy', [$inv, $first]))
            ->assertSessionHas('status', "Amendment of {$inv->invoice_number} removed.");
    }

    /**
     * The form opens with the buyer's GSTIN as billed. A number saved before
     * the checksum rule must not stop a place of supply correction.
     */
    public function test_a_place_of_supply_correction_is_not_stopped_by_the_gstin_already_on_the_invoice(): void
    {
        $this->buyer->forceFill(['gstin' => '27AAACR5055K1Z0'])->saveQuietly();   // fails today's checksum
        $inv = $this->issue($this->buyer->fresh());
        $this->fileOctober();

        $this->actingAs($this->user)->post(route('invoices.amendments.store', $inv), [
            'document' => 'invoice', 'gstin' => '27AAACR5055K1Z0', 'pos_state_id' => $this->ka->id, 'reason' => 'Goods went to Karnataka',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(1, Gstr1Amendment::count());
        Gstr1Amendment::query()->delete();

        // A GSTIN that was changed is still checked.
        $this->post(route('invoices.amendments.store', $inv), ['document' => 'invoice', 'gstin' => '29AAACB1234C1Z0', 'reason' => 'GSTIN typed wrong'])
            ->assertSessionHasErrors('gstin');
    }
}
