<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Invoices and credit notes issued after the GSTR-1 for their own month was
 * marked filed. The portal cannot take them in a return already filed, so
 * they go in the next GSTR-1 (or IFF) that was still open when they were
 * issued, with their own date. That is where this puts them:
 *
 *  - the GSTR-1 build of that open period picks them up (b2b, b2cs, cdnr,
 *    HSN, Table 13, and so GSTR-3B 3.1 of that period too);
 *  - the build of their own, filed period leaves them out, so the filed
 *    figures stay as filed and nothing is counted twice.
 *
 * "Filed before it was issued" is read by day, as GstFilingChecks reads it:
 * a document issued on the day the return was filed counts as in it. A
 * month is closed once a GSTR-1 or IFF covering it is marked filed. Only
 * businesses that mark returns filed in the app are affected at all.
 *
 * Amendments (9A/9C/10) are separate records (Gstr1Amendments): the
 * document itself never changes.
 */
class Gstr1LateDocuments
{
    /**
     * Apply to one build. Returns the invoices and notes the period reports,
     * and what moved: ['carried_in' => [...], 'held_back' => [...]] with
     * number, date, kind ('invoice' or 'credit_note') and the period it
     * belongs to.
     *
     * @return array{0: Collection, 1: Collection, 2: array}
     */
    public function apply(Company $company, Carbon $from, Carbon $to, Collection $issued, Collection $notes,
        array $invoiceWith = [], array $noteWith = []): array
    {
        $empty = ['carried_in' => [], 'held_back' => [], 'late_numbers' => []];
        $filings = $this->filings($company, $to);
        if ($filings->isEmpty()) {
            return [$issued, $notes, $empty];
        }
        $info = $empty;

        // Held back: dated in this period, issued after their month was filed,
        // and reported in a later period outside this one.
        $keep = function ($doc, string $kind) use ($filings, $from, $to, &$info) {
            [$date, $at, $number] = $this->facts($doc, $kind);
            $month = $this->reportMonth($date, $at, $filings);
            if ($month === $date->format('Y-m')) {
                return true; // not late
            }
            $info['late_numbers'][] = $number;
            if ($this->monthIn($month, $from, $to)) {
                return true; // late, but reported in this same (quarterly) period
            }
            $info['held_back'][] = $this->row($kind === 'invoice' && method_exists($doc, 'isDebitNote') && $doc->isDebitNote() ? 'debit_note' : $kind, $number, $date, $month);

            return false;
        };
        $issued = $issued->filter(fn ($inv) => $keep($inv, 'invoice'))->values();
        $notes = $notes->filter(fn ($cn) => $keep($cn, 'credit_note'))->values();

        // Carried in: dated before this period, issued after their month was
        // filed, and the first open return after that is this one.
        $earlier = $filings->filter(fn ($f) => $f->period_start->lt($from));
        if ($earlier->isNotEmpty()) {
            $lateInvoices = $company->invoices()
                ->where('status', '!=', 'draft')
                ->whereNotNull('finalized_at')
                ->whereDate('invoice_date', '<', $from->toDateString())
                ->where(function ($q) use ($earlier) {
                    foreach ($earlier as $f) {
                        $q->orWhere(fn ($w) => $w->whereBetween('invoice_date', [$f->period_start->toDateString(), $this->periodEnd($f)->toDateString() . ' 23:59:59'])
                            ->where('finalized_at', '>', $f->filed_on->copy()->endOfDay()));
                    }
                })
                ->with($invoiceWith)
                ->get()
                ->filter(function ($inv) use ($filings, $from, $to, &$info) {
                    $month = $this->reportMonth($inv->invoice_date, $inv->finalized_at, $filings);
                    if ($month === $inv->invoice_date->format('Y-m') || ! $this->monthIn($month, $from, $to)) {
                        return false;
                    }
                    $info['carried_in'][] = $this->row($inv->isDebitNote() ? 'debit_note' : 'invoice', (string) $inv->invoice_number, $inv->invoice_date, $month);
                    $info['late_numbers'][] = (string) $inv->invoice_number;

                    return true;
                });

            $lateNotes = CreditNote::where('company_id', $company->id)
                ->whereDate('credit_note_date', '<', $from->toDateString())
                ->where(function ($q) use ($earlier) {
                    foreach ($earlier as $f) {
                        $q->orWhere(fn ($w) => $w->whereBetween('credit_note_date', [$f->period_start->toDateString(), $this->periodEnd($f)->toDateString() . ' 23:59:59'])
                            ->where('created_at', '>', $f->filed_on->copy()->endOfDay()));
                    }
                })
                ->with($noteWith)
                ->get()
                ->filter(function ($cn) use ($filings, $from, $to, &$info) {
                    if ($cn->relationLoaded('invoice') && $cn->invoice === null) {
                        return false;
                    }
                    $month = $this->reportMonth($cn->credit_note_date, $cn->created_at, $filings);
                    if ($month === $cn->credit_note_date->format('Y-m') || ! $this->monthIn($month, $from, $to)) {
                        return false;
                    }
                    $info['carried_in'][] = $this->row('credit_note', (string) $cn->credit_note_number, $cn->credit_note_date, $month);
                    $info['late_numbers'][] = (string) $cn->credit_note_number;

                    return true;
                });

            $issued = $issued->concat($lateInvoices)->values();
            $notes = $notes->concat($lateNotes)->values();
        }
        $info['late_numbers'] = array_values(array_unique($info['late_numbers']));

        return [$issued, $notes, $info];
    }

    /**
     * The month (Y-m) whose return reports a document dated $date and issued
     * at $issuedAt: its own month, unless that month's GSTR-1 was already
     * filed; then the first later month still open at $issuedAt.
     */
    public function reportMonth(Carbon $date, ?Carbon $issuedAt, Collection $filings): string
    {
        $month = $date->copy()->startOfMonth();
        if (! $issuedAt) {
            return $month->format('Y-m');
        }
        // Bounded: returns cannot be filed more than three years late.
        for ($i = 0; $i < 48 && $this->closedAt($month, $issuedAt, $filings); $i++) {
            $month = $month->copy()->addMonthNoOverflow();
        }

        return $month->format('Y-m');
    }

    /** GSTR-1 and IFF filings of the company up to the end of $to. */
    public function filings(Company $company, Carbon $to): Collection
    {
        return GstReturnFiling::where('company_id', $company->id)
            ->whereIn('return_type', ['gstr1', 'iff'])
            ->whereDate('period_start', '<=', $to->toDateString())
            ->get();
    }

    /**
     * Closed for a document issued at $issuedAt: the return was filed before
     * that day AND the filing was already recorded here. A business that
     * types in last year's invoices today and then records the old returns
     * as filed must not see every one of them moved into the current
     * GSTR-1, which would report them twice on the portal.
     */
    private function closedAt(Carbon $month, Carbon $issuedAt, Collection $filings): bool
    {
        return $filings->contains(function ($f) use ($month, $issuedAt) {
            if (! ($f->period_start->lte($month) && $this->periodEnd($f)->gte($month))) {
                return false;
            }
            $closedFrom = $f->filed_on->copy()->endOfDay();
            if ($f->created_at && $f->created_at->gt($closedFrom)) {
                $closedFrom = $f->created_at->copy();
            }

            return $closedFrom->lt($issuedAt);
        });
    }

    private function periodEnd(GstReturnFiling $f): Carbon
    {
        return $f->quarterly && $f->return_type === 'gstr1'
            ? $f->period_start->copy()->addMonthsNoOverflow(2)->endOfMonth()
            : $f->period_start->copy()->endOfMonth();
    }

    private function monthIn(string $month, Carbon $from, Carbon $to): bool
    {
        return $month >= $from->format('Y-m') && $month <= $to->format('Y-m');
    }

    /** @return array{0: Carbon, 1: ?Carbon, 2: string} */
    private function facts($doc, string $kind): array
    {
        return $kind === 'invoice'
            ? [$doc->invoice_date, $doc->finalized_at, (string) $doc->invoice_number]
            : [$doc->credit_note_date, $doc->created_at, (string) $doc->credit_note_number];
    }

    private function row(string $kind, string $number, Carbon $date, string $month): array
    {
        return ['kind' => $kind, 'number' => $number, 'date' => $date->copy(),
            'reported_in' => Carbon::createFromFormat('!Y-m', $month)->format('M Y')];
    }
}
