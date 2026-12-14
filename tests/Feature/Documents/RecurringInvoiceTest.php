<?php

namespace Tests\Feature\Documents;

use App\Models\Invoice;
use App\Models\RecurringInvoice;
use Illuminate\Support\Carbon;
use Tests\Feature\TaxCategories\TaxCategoryTestCase;

/** Recurring invoices make draft copies on their dates, never issued ones. */
class RecurringInvoiceTest extends TaxCategoryTestCase
{
    public function test_a_monthly_schedule_makes_dated_drafts_and_can_be_paused(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $inv = $this->issue($this->registered, [$this->line(25000, 18, 'taxable', ['description' => 'Office rent', 'hsn_sac' => '997212'])]);
        $this->actingAs($this->user)->get(route('invoices.show', $inv))->assertOk()->assertSee('Repeat this invoice');

        $this->actingAs($this->user)->post(route('invoices.recurring.store', $inv), [
            'frequency' => 'monthly', 'next_on' => '2026-12-31',
        ])->assertSessionHas('status');
        $r = RecurringInvoice::firstOrFail();

        // Nothing is due yet.
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $this->assertSame(1, Invoice::count());

        // The server missed some months: each draft is made, on its own day,
        // and the 31st comes back after February.
        $this->travelTo(Carbon::parse('2027-02-28 07:00'));
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $drafts = Invoice::where('status', 'draft')->orderBy('invoice_date')->get();
        $this->assertSame(['2026-12-31', '2027-01-31', '2027-02-28'], $drafts->map(fn ($d) => $d->invoice_date->toDateString())->all());
        $this->assertNull($drafts[0]->invoice_number);
        $this->assertEqualsWithDelta(29500.0, (float) $drafts[0]->grand_total, 0.01);
        $this->assertSame('2027-03-31', $r->fresh()->next_on->toDateString());

        // Paused: nothing more. Resumed later: no back-fill.
        $this->actingAs($this->user)->post(route('recurring-invoices.toggle', $r));
        $this->travelTo(Carbon::parse('2027-04-02 07:00'));
        $this->artisan('invoices:run-recurring');
        $this->assertSame(4, Invoice::count());
        $this->actingAs($this->user)->post(route('recurring-invoices.toggle', $r));
        $this->assertSame('2027-04-30', $r->fresh()->next_on->toDateString());
        $this->actingAs($this->user)->get(route('recurring-invoices.index'))->assertOk()->assertSee('Every month');
    }

    public function test_running_twice_on_one_day_makes_one_draft(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $inv = $this->issue($this->registered, [$this->line(1000, 18)]);
        $this->actingAs($this->user)->post(route('invoices.recurring.store', $inv), ['frequency' => 'monthly', 'next_on' => '2026-12-15']);
        $this->travelTo(Carbon::parse('2026-12-15 07:00'));
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $this->assertSame(1, Invoice::where('status', 'draft')->count());

        // A schedule saved back to a date it already made (last_run_on) is
        // moved on, not made again.
        $r = RecurringInvoice::firstOrFail();
        $r->forceFill(['next_on' => '2026-12-15'])->save();
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $this->assertSame(1, Invoice::where('status', 'draft')->count());
        $this->assertSame('2027-01-15', $r->fresh()->next_on->toDateString());
    }

    public function test_a_schedule_with_an_end_date_stops(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $inv = $this->issue($this->registered, [$this->line(1000, 18)]);
        $this->actingAs($this->user)->post(route('invoices.recurring.store', $inv), [
            'frequency' => 'weekly', 'next_on' => '2026-12-11', 'ends_on' => '2026-12-20',
        ]);
        $this->travelTo(Carbon::parse('2027-01-30 07:00'));
        $this->artisan('invoices:run-recurring');
        $this->assertSame(2, Invoice::where('status', 'draft')->count()); // 11th and 18th
        $this->assertFalse(RecurringInvoice::firstOrFail()->active);
    }
}
