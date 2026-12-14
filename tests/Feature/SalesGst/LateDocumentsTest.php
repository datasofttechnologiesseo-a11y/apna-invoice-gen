<?php

namespace Tests\Feature\SalesGst;

use App\Models\GstReturnFiling;
use App\Services\Gstr1Builder;
use App\Services\Gstr1Json;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * An invoice dated in October but issued on 20 November, after October's
 * GSTR-1 was filed on 11 November, is not in the filed return. It goes in
 * November's GSTR-1 with its own date (the portal accepts an earlier date in
 * a later return), and October's figures stay as filed.
 *
 * Invoice A: dated 5 Oct, issued 20 Oct, ₹10,000 + CGST 900 + SGST 900.
 * Invoice B: dated 25 Oct, issued 20 Nov, ₹20,000 + CGST 1,800 + SGST 1,800.
 *   October GSTR-1: A only, CGST 900.
 *   November GSTR-1: B (dated 25-10-2026), CGST 1,800.
 */
class LateDocumentsTest extends SalesGstTestCase
{
    private function g1(string $from, string $to): array
    {
        return app(Gstr1Builder::class)->build($this->company, Carbon::parse($from), Carbon::parse($to));
    }

    private function fileOctober(): void
    {
        GstReturnFiling::create([
            'company_id' => $this->company->id, 'user_id' => $this->user->id, 'return_type' => 'gstr1',
            'period_start' => '2026-10-01', 'quarterly' => false, 'filed_on' => '2026-11-11',
        ]);
    }

    public function test_invoice_issued_after_its_month_was_filed_moves_to_the_next_return(): void
    {
        $this->at('2026-10-20 10:00');
        $a = $this->issue($this->draft($this->local, '2026-10-05', 10000));

        $this->fileOctober();

        $this->at('2026-11-20 10:00');
        $b = $this->issue($this->draft($this->local, '2026-10-25', 20000));
        $this->assertEqualsWithDelta(1800.00, (float) $b->total_cgst, 0.001);

        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertSame([$a->invoice_number], collect($oct['b2b'])->pluck('number')->unique()->values()->all());
        $this->assertEqualsWithDelta(900.00, $oct['summary']['cgst'], 0.001, 'October stays as filed');
        $this->assertSame([$b->invoice_number], collect($oct['late']['held_back'])->pluck('number')->all());
        $this->assertSame('Nov 2026', $oct['late']['held_back'][0]['reported_in']);

        $nov = $this->g1('2026-11-01', '2026-11-30');
        $this->assertSame([$b->invoice_number], collect($nov['b2b'])->pluck('number')->unique()->values()->all());
        $this->assertSame('2026-10-25', $nov['b2b'][0]['date']->toDateString(), 'reported with its own date');
        $this->assertEqualsWithDelta(1800.00, $nov['summary']['cgst'], 0.001);
        $this->assertSame([$b->invoice_number], collect($nov['late']['carried_in'])->pluck('number')->all());

        $json = app(Gstr1Json::class)->build($this->company, ReturnPeriod::for(Carbon::parse('2026-11-15')), $nov);
        $this->assertSame('112026', $json['fp']);
        $this->assertSame('25-10-2026', $json['b2b'][0]['inv'][0]['idt']);

        $this->actingAs($this->user)->get(route('finance.gstr1', ['month' => '2026-11']))
            ->assertOk()->assertSee('issued after an earlier GSTR-1 was filed')->assertSee($b->invoice_number);
        $this->actingAs($this->user)->get(route('finance.gstr1', ['month' => '2026-10']))
            ->assertOk()->assertSee('dated in this period are reported later');
        $this->actingAs($this->user)->get(route('finance.gstr1.export.xlsx', ['month' => '2026-11']))->assertOk();
    }

    public function test_invoice_issued_on_or_before_the_filing_day_stays_in_its_month(): void
    {
        $this->fileOctober();
        $this->at('2026-11-11 09:00');
        $inv = $this->issue($this->draft($this->local, '2026-10-30', 10000));

        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertSame([$inv->invoice_number], collect($oct['b2b'])->pluck('number')->unique()->values()->all());
        $this->assertSame([], $this->g1('2026-11-01', '2026-11-30')['b2b']);
    }

    /**
     * Credit note dated 31 Oct, created 15 Nov (after October was filed on
     * 11 Nov) for ₹1,180 on a ₹10,000 + 18% invoice: value 1,000, CGST 90.
     * It goes in November's 9B, not October's.
     */
    public function test_credit_note_created_after_its_month_was_filed_moves_too(): void
    {
        $this->at('2026-10-20 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-10-20', 10000));
        $this->fileOctober();

        $this->at('2026-11-15 10:00');
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => '2026-10-31', 'amount' => 1180, 'reason' => 'rate_correction',
        ])->assertRedirect();
        $cn = \App\Models\CreditNote::firstOrFail();

        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertSame([], $oct['cdnr'], 'October stays as filed');
        $this->assertSame([$cn->credit_note_number], collect($oct['late']['held_back'])->pluck('number')->all());

        $nov = $this->g1('2026-11-01', '2026-11-30');
        $this->assertCount(1, $nov['cdnr']);
        $this->assertEqualsWithDelta(1000.00, $nov['cdnr'][0]['taxable'], 0.001);
        $this->assertEqualsWithDelta(90.00, $nov['cdnr'][0]['cgst'], 0.001);
        $this->assertEqualsWithDelta(-90.00, $nov['summary']['cgst'], 0.001);
    }

    public function test_without_any_filing_nothing_moves(): void
    {
        $this->at('2026-11-20 10:00');
        $inv = $this->issue($this->draft($this->local, '2026-10-25', 10000));

        $oct = $this->g1('2026-10-01', '2026-10-31');
        $this->assertSame([$inv->invoice_number], collect($oct['b2b'])->pluck('number')->unique()->values()->all());
        $this->assertSame([], $oct['late']['held_back']);
        $this->assertSame([], $this->g1('2026-11-01', '2026-11-30')['late']['carried_in']);
    }
}
