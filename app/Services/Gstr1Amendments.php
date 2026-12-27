<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\GstReturnFiling;
use App\Models\Gstr1Amendment;
use App\Models\Invoice;
use App\Models\State;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Amending a document already reported in a filed GSTR-1, as the portal
 * allows it (Tables 9A, 9C and 10), without touching the document:
 *
 *  - B2B and SEZ invoices: a wrong GSTIN or place of supply goes in 9A (B2BA);
 *  - B2C large invoices: a wrong place of supply in 9A (B2CLA), and a buyer
 *    who turns out to be registered in B2BA;
 *  - B2C others: the original month's figure for the place of supply is
 *    revised in Table 10 (B2CSA); a buyer with a GSTIN is then reported in
 *    Table 4A of this month;
 *  - credit notes to registered buyers: 9C (CDNRA);
 *  - any of these cancelled after filing: amended to nil value.
 *
 * A change in value is not an amendment here: that is a credit or debit
 * note (Section 34). Exports are amended on the portal.
 *
 * The amendment is reported in the GSTR-1 of the month it is recorded in,
 * which must still be open, and no later than 30 November after the end of
 * the financial year of the document (Section 37(3) proviso).
 */
class Gstr1Amendments
{
    private static ?bool $available = null;

    public static function available(): bool
    {
        return self::$available ??= Schema::hasTable('gstr1_amendments');
    }

    /** The filed GSTR-1 (or IFF) a document was reported in, or null. */
    public function filedIn(Invoice|CreditNote $doc): ?GstReturnFiling
    {
        if ($doc instanceof Invoice) {
            return $doc->filedGstr1();
        }
        $month = $doc->credit_note_date->copy()->startOfMonth();
        $issued = $doc->created_at?->copy()->startOfDay();

        return GstReturnFiling::where('company_id', $doc->company_id)->whereIn('return_type', ['gstr1', 'iff'])
            ->whereDate('period_start', '<=', $month->toDateString())->get()
            ->first(fn ($f) => $this->filingEnd($f)->gte($month) && (! $issued || $f->filed_on->copy()->endOfDay()->gte($issued)));
    }

    /** The latest amendment of a document, if any. */
    public function of(Invoice|CreditNote $doc): ?Gstr1Amendment
    {
        if (! self::available()) {
            return null;
        }

        return Gstr1Amendment::where($doc instanceof Invoice ? 'invoice_id' : 'credit_note_id', $doc->id)
            ->latest('id')->first();
    }

    /** Last day an amendment of this document can be reported (s.37(3) proviso). */
    public static function deadline(Carbon $documentDate): Carbon
    {
        $fyEnd = $documentDate->month >= 4 ? $documentDate->year + 1 : $documentDate->year;

        return Carbon::create($fyEnd, 11, 30)->endOfDay();
    }

    /** Why this document cannot be amended here (null when it can). */
    public function problem(Invoice|CreditNote $doc, ?Carbon $on = null): ?string
    {
        $on ??= Carbon::parse(Invoice::todayInIndia());
        if (! self::available()) {
            return 'Amendments are not set up on this server yet.';
        }
        $inv = $doc instanceof CreditNote ? $doc->invoice : $doc;
        if (! $inv || $inv->isDraft()) {
            return 'Only an issued document can be amended.';
        }
        if (! $filing = $this->filedIn($doc)) {
            return 'This is not in a GSTR-1 marked as filed. Until it is filed, correct it in the return itself.';
        }
        // Cancelled before the return was filed: it was never reported, and
        // an amendment would take off tax that was not declared.
        if ($inv->isCancelled() && $inv->cancelled_at && $inv->cancelled_at->lt($filing->filed_on->copy()->startOfDay())) {
            return 'This invoice was cancelled before the GSTR-1 for its month was filed, so that return does not have it. There is nothing to amend.';
        }
        if ($inv->isExport()) {
            return 'Export invoices are amended in Table 9A (EXPA) on the GST portal.';
        }
        if ($doc instanceof CreditNote) {
            $snap = app(Gstr1Builder::class)->snapshot($doc);
            if (! in_array($snap['kind'], ['b2b', 'sez'], true)) {
                return 'Only credit notes to registered buyers (Table 9B) are amended here.';
            }
        }
        if ($this->of($doc)) {
            return 'This already has an amendment. Remove it first to record a different one.';
        }
        $date = $doc instanceof CreditNote ? $doc->credit_note_date : $doc->invoice_date;
        if ($on->gt(self::deadline($date))) {
            return 'The time to amend it ended on ' . self::deadline($date)->format('d M Y') . ' (Section 37(3)). Use a credit note instead.';
        }
        if ($this->periodFiled($doc->company, $on)) {
            return 'GSTR-1 for ' . $on->format('F Y') . ' is already marked filed. An amendment goes in a return that is still open.';
        }

        return null;
    }

    /**
     * Record an amendment. $input: nil (bool), gstin, pos_state_id, reason.
     */
    public function record(Invoice|CreditNote $doc, array $input): Gstr1Amendment
    {
        $on = Carbon::parse(Invoice::todayInIndia());
        if ($problem = $this->problem($doc, $on)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amendment' => $problem]);
        }
        $company = $doc->company;
        $builder = app(Gstr1Builder::class);
        $original = $builder->snapshot($doc);
        $filing = $this->filedIn($doc);
        $original['filed_from'] = $filing->period_start->toDateString();
        $original['filed_to'] = $this->filingEnd($filing)->toDateString();
        $original['omon'] = substr($original['filed_to'], 0, 7);
        $original['filed_on'] = $filing->filed_on->toDateString();

        $nil = ! empty($input['nil']);
        $gstin = strtoupper(trim((string) ($input['gstin'] ?? '')));
        $posState = ! empty($input['pos_state_id']) ? State::find($input['pos_state_id']) : null;
        $inv = $doc instanceof CreditNote ? $doc->invoice : $doc;

        if ($nil) {
            if (! $inv->isCancelled()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['nil' => 'Only a cancelled invoice is amended to nil. To reduce a live one, issue a credit note.']);
            }
            $revised = array_merge($original, ['kind' => 'nil', 'value' => 0.0, 'rows' => [], 'hsn' => [],
                'zero' => ['nil' => 0.0, 'exempt' => 0.0, 'non_gst' => 0.0]]);
        } else {
            $revised = $this->revise($company, $original, $gstin, $posState);
            // B2CLA carries the original place of supply only: the portal
            // has no way to change it (a B2C large invoice turned B2B can be).
            if ($original['kind'] === 'b2cl' && $revised['pos'] !== $original['pos'] && $revised['kind'] !== 'b2b') {
                throw \Illuminate\Validation\ValidationException::withMessages(['pos_state_id' => 'The GST portal does not change the place of supply of a B2C large invoice. Issue a credit note for it and a new invoice.']);
            }
            if ($revised['gstin'] === $original['gstin'] && $revised['pos'] === $original['pos']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['gstin' => 'Change the GSTIN or the place of supply, or nothing is amended.']);
            }
        }

        return Gstr1Amendment::create([
            'company_id' => $doc->company_id,
            'invoice_id' => $inv->id,
            'credit_note_id' => $doc instanceof CreditNote ? $doc->id : null,
            'amended_on' => $on->toDateString(),
            'kind' => $nil ? Gstr1Amendment::KIND_NIL : Gstr1Amendment::KIND_DETAILS,
            'revised_gstin' => $nil ? null : ($revised['gstin'] !== $original['gstin'] ? $revised['gstin'] : null),
            'revised_pos_state_id' => $nil ? null : ($revised['pos'] !== $original['pos'] ? $posState?->id : null),
            'original' => $original,
            'revised' => $revised,
            'reason' => isset($input['reason']) ? mb_substr(trim((string) $input['reason']), 0, 200) : null,
        ]);
    }

    /** Why an amendment cannot be removed (its return is filed), or null. */
    public function deleteProblem(Gstr1Amendment $a): ?string
    {
        if ($this->periodFiled($a->invoice?->company ?? \App\Models\Company::find($a->company_id), $a->amended_on)) {
            return 'It was reported in a GSTR-1 already marked filed, so it stays.';
        }

        return null;
    }

    /** The revised details: new GSTIN and/or place of supply, with tax heads and tables to match. */
    private function revise(Company $company, array $o, string $gstin, ?State $posState): array
    {
        $r = $o;
        if ($gstin !== '' && $gstin !== $o['gstin']) {
            $r['gstin'] = $gstin;
            $r['kind'] = in_array($o['kind'], ['b2b', 'sez'], true) ? $o['kind'] : 'b2b';
        }
        if ($posState && $posState->gst_code . '-' . $posState->name !== $o['pos']) {
            $r['pos'] = $posState->gst_code . '-' . $posState->name;
        }
        $home = (string) ($company->state?->gst_code ?? substr((string) $company->gstin, 0, 2));
        $r['interstate'] = $o['kind'] === 'sez' ? true : substr($r['pos'], 0, 2) !== $home;
        if ($r['kind'] === 'b2cl' && ! $r['interstate']) {
            $r['kind'] = 'b2cs'; // now within the state: no longer B2C large
        }
        $flip = $r['interstate'] !== (bool) $o['interstate'];
        $heads = function (array $g) use ($r) {
            $total = round((float) $g['igst'] + (float) $g['cgst'] + (float) $g['sgst'], 2);
            if ($r['interstate']) {
                return array_merge($g, ['igst' => $total, 'cgst' => 0.0, 'sgst' => 0.0]);
            }
            $half = round($total / 2, 2);

            return array_merge($g, ['igst' => 0.0, 'cgst' => $half, 'sgst' => round($total - $half, 2)]);
        };
        if ($flip) {
            $r['rows'] = array_map($heads, $r['rows']);
        }
        $registered = ! empty($r['gstin']);
        $r['exemp_key'] = ($r['interstate'] ? 'Inter' : 'Intra') . '-State supplies to ' . ($registered ? 'registered' : 'unregistered') . ' persons';
        $tab = in_array($r['kind'], ['b2b', 'sez'], true) ? 'B2B' : 'B2C';
        $hsn = [];
        foreach ($r['hsn'] as $key => $row) {
            $row['tab'] = $tab;
            $hsn[$tab . substr($key, strpos($key, '|'))] = $flip ? $heads($row) : $row;
        }
        $r['hsn'] = $hsn;

        return $r;
    }

    private function periodFiled(?Company $company, Carbon $on): bool
    {
        if (! $company) {
            return false;
        }
        $month = $on->copy()->startOfMonth();

        return GstReturnFiling::where('company_id', $company->id)->whereIn('return_type', ['gstr1', 'iff'])
            ->whereDate('period_start', '<=', $month->toDateString())->get()
            ->contains(fn ($f) => $this->filingEnd($f)->gte($month));
    }

    private function filingEnd(GstReturnFiling $f): Carbon
    {
        return $f->quarterly && $f->return_type === 'gstr1'
            ? $f->period_start->copy()->addMonthsNoOverflow(2)->endOfMonth()
            : $f->period_start->copy()->endOfMonth();
    }
}
