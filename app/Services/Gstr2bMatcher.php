<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Gstr2bEntry;
use Illuminate\Support\Carbon;

/**
 * Matches one month's GSTR-2B against the purchase invoices in the books.
 *
 * A 2B document and a purchase invoice are the same document when the
 * supplier GSTIN and the invoice number agree (the number compared without
 * spaces, punctuation or leading zeros: "INV/001" = "inv-1"). Then:
 *
 *  - matched       taxable value and tax agree within ₹1
 *  - mismatch      found, but the amounts differ - check before claiming
 *  - missing       in 2B, not in the books - an unrecorded purchase, or credit
 *                  you could claim and haven't
 *  - not_in_2b     in the books for this month, not in this 2B - the supplier
 *                  hasn't filed it yet; hold the credit (s.16(2)(aa))
 *  - no_gstin      purchases from suppliers without a GSTIN - never in 2B
 *  - no_itc        found, but 2B marks its credit not available (itcavl N,
 *                  s.16(2)(aa) / Rule 36(4)): in 2B, yet not claimable
 *
 * An amendment (B2BA, CDNRA) replaces the document it names: the bill is
 * looked up by either number, the original is not listed beside it, and only
 * the difference counts as new credit.
 *
 * Supplier credit / debit notes from 2B (CDNR) are listed on their own,
 * each matched to the supplier note booked on a purchase invoice by the
 * same GSTIN + number rule and the kind of note. Notes in the books for this
 * month that 2B does not show are listed as notes_not_in_2b. Imports and ISD
 * invoices sit in other parts of 2B (IMPG, ISD) and are listed as not_b2b.
 */
class Gstr2bMatcher
{
    public const TOLERANCE = 1.00;

    public function match(Company $company, string $period): array
    {
        $month = Carbon::createFromFormat('!Y-m', $period);
        $entries = Gstr2bEntry::where('company_id', $company->id)->where('period', $period)
            ->orderBy('supplier_name')->orderBy('document_date')->get();

        // Books: bills from the last two years can turn up in a late 2B.
        $bills = $company->purchaseBills()->with('vendor:id,name,gstin')
            ->whereDate('bill_date', '>=', $month->copy()->subMonths(24)->startOfMonth())
            ->whereDate('bill_date', '<=', $month->copy()->endOfMonth())
            ->get();
        $index = [];
        foreach ($bills as $b) {
            if ($b->vendor?->gstin) {
                $index[$this->key($b->vendor->gstin, $b->bill_number)][] = $b;
            }
        }

        $out = ['matched' => [], 'mismatch' => [], 'missing' => [], 'not_in_2b' => [], 'no_gstin' => [], 'notes' => [], 'no_itc' => [],
            'notes_not_in_2b' => [], 'not_b2b' => []];
        $seen = [];
        $noteIndex = $this->supplierNoteIndex($company, $month);
        $seenNotes = [];
        [$replaced, $countedBefore] = $this->amended($company, $period, $entries);
        foreach ($entries as $e) {
            if (isset($replaced[$e->id])) {
                continue;
            }
            if ($e->kind !== 'invoice') {
                $kind = $e->kind === 'debit_note' ? 'debit' : 'credit';
                $note = $this->inBooks($noteIndex, $kind . '|', 'note_date', $e);
                if ($note) {
                    $seenNotes[$note->id] = true;
                }
                $out['notes'][] = ['entry' => $e, 'note' => $note,
                    'tax_diff' => $note ? round($e->tax() - $note->tax(), 2) : null];

                continue;
            }
            $bill = $this->inBooks($index, '', 'bill_date', $e);
            if (! $bill) {
                // The same number from another year: not this invoice, unless
                // its date was typed wrong in the books.
                $out['missing'][] = ['entry' => $e, 'other_year' => $index[$this->key($e->supplier_gstin, $e->document_number)][0] ?? null];

                continue;
            }
            $seen[$bill->id] = true;
            $taxDiff = round($e->tax() - (float) $bill->total_tax, 2);
            $valueDiff = round((float) $e->taxable_value - (float) $bill->subtotal, 2);
            $row = ['entry' => $e, 'bill' => $bill, 'taxable_diff' => $valueDiff, 'tax_diff' => $taxDiff];
            if (! $e->itc_available) {
                // The document is in 2B, but its credit is not available to
                // you: not "matched", however well the amounts agree.
                $out['no_itc'][] = $row;
            } elseif (abs($taxDiff) <= self::TOLERANCE && abs($valueDiff) <= self::TOLERANCE) {
                $out['matched'][] = $row;
            } else {
                $out['mismatch'][] = $row;
            }
        }

        foreach ($bills as $b) {
            if (isset($seen[$b->id]) || $b->bill_date->format('Y-m') !== $period) {
                continue;
            }
            if (! $b->isRegularType()) {
                $out['not_b2b'][] = ['bill' => $b];

                continue;
            }
            if (! $b->vendor?->gstin) {
                $out['no_gstin'][] = ['bill' => $b];
            } else {
                $out['not_in_2b'][] = ['bill' => $b];
            }
        }

        foreach ($noteIndex as $notes) {
            foreach ($notes as $n) {
                if (! isset($seenNotes[$n->id]) && $n->note_date->format('Y-m') === $period) {
                    $out['notes_not_in_2b'][$n->id] = ['note' => $n];
                }
            }
        }
        $out['notes_not_in_2b'] = array_values($out['notes_not_in_2b']);

        $tax = fn (array $rows, string $from) => round(array_sum(array_map(
            fn ($r) => $from === 'entry' ? $r['entry']->tax() : (float) $r['bill']->total_tax, $rows)), 2);

        $out['summary'] = [
            'period' => $period,
            'uploaded' => $entries->isNotEmpty(),
            'uploaded_at' => $entries->max('created_at'),
            'documents' => $entries->count(),
            'itc_in_2b' => round($entries->where('kind', 'invoice')->where('itc_available', true)->reject(fn ($e) => isset($replaced[$e->id]))
                ->sum(fn ($e) => $e->tax() - ($countedBefore[$e->id] ?? 0.0)), 2),
            'counts' => array_map('count', array_intersect_key($out, array_flip(['matched', 'mismatch', 'missing', 'not_in_2b', 'no_gstin', 'notes']))),
            'tax' => [
                'matched' => $tax($out['matched'], 'entry'),
                'mismatch' => $tax($out['mismatch'], 'entry'),
                'missing' => $tax($out['missing'], 'entry'),
                'not_in_2b' => $tax($out['not_in_2b'], 'bill'),
                'no_gstin' => $tax($out['no_gstin'], 'bill'),
            ],
            // Kept out of 'counts' and 'tax', whose keys callers read as they are.
            'no_itc' => ['count' => count($out['no_itc']), 'tax' => $tax($out['no_itc'], 'entry')],
            // Supplier notes: in 2B and booked, in 2B only, booked only.
            'supplier_notes' => [
                'matched' => count(array_filter($out['notes'], fn ($r) => $r['note'] !== null)),
                'missing' => count(array_filter($out['notes'], fn ($r) => $r['note'] === null)),
                'not_in_2b' => count($out['notes_not_in_2b']),
            ],
        ];

        return $out;
    }

    /**
     * Supplier notes booked on purchase invoices from the last two years, by
     * kind and the matcher's key, for suppliers with a GSTIN.
     *
     * @return array<string, array<int, \App\Models\SupplierNote>>
     */
    private function supplierNoteIndex(Company $company, Carbon $month): array
    {
        if (! \App\Models\SupplierNote::available()) {
            return [];
        }
        $index = [];
        \App\Models\SupplierNote::where('company_id', $company->id)
            ->whereDate('note_date', '>=', $month->copy()->subMonths(24)->startOfMonth())
            ->whereDate('note_date', '<=', $month->copy()->endOfMonth())
            ->with('purchaseBill.vendor:id,name,gstin')
            ->orderBy('note_date')->orderBy('id')
            ->get()
            ->each(function ($n) use (&$index) {
                $gstin = $n->purchaseBill?->vendor?->gstin;
                if ($gstin) {
                    $index[$n->kind . '|' . $this->key($gstin, $n->note_number)][] = $n;
                }
            });

        return $index;
    }

    /**
     * Which documents of this 2B are replaced by an amendment in the same 2B,
     * and the credit an earlier month's 2B already gave on an amended invoice.
     *
     * @return array{0: array<int, true>, 1: array<int, float>}
     */
    private function amended(Company $company, string $period, \Illuminate\Support\Collection $entries): array
    {
        $replaced = $before = [];
        $amendments = $entries->filter(fn ($e) => $e->is_amendment && $e->original_number);
        if ($amendments->isEmpty()) {
            return [$replaced, $before];
        }
        $earlier = Gstr2bEntry::where('company_id', $company->id)->where('period', '<', $period)
            ->whereIn('supplier_gstin', $amendments->pluck('supplier_gstin')->unique()->values())
            ->orderByDesc('period')->orderByDesc('id')->get();
        foreach ($amendments as $a) {
            $original = fn ($e) => $e->id !== $a->id && $e->kind === $a->kind && $this->isOriginalOf($e, $a);
            foreach ($entries->filter(fn ($e) => $e->id < $a->id)->filter($original) as $e) {
                $replaced[$e->id] = true;
            }
            $last = $earlier->first($original);
            if ($last && $last->itc_available) {
                $before[$a->id] = $last->tax();
            }
        }

        return [$replaced, $before];
    }

    /** True when amendment $a replaces document $e. */
    public function isOriginalOf(Gstr2bEntry $e, Gstr2bEntry $a): bool
    {
        return $a->is_amendment && $a->original_number
            && $this->key((string) $e->supplier_gstin, (string) $e->document_number) === $this->key((string) $a->supplier_gstin, (string) $a->original_number)
            && self::sameYear($e->document_date, $a->original_date);
    }

    /** The bill or note in the books a 2B document means: by its number, or by the one it amends. */
    private function inBooks(array $index, string $prefix, string $field, Gstr2bEntry $e): mixed
    {
        $gstin = (string) $e->supplier_gstin;

        return $this->sameDocument($index[$prefix . $this->key($gstin, (string) $e->document_number)] ?? [], $field, $e->document_date)
            ?? ($e->is_amendment && $e->original_number
                ? $this->sameDocument($index[$prefix . $this->key($gstin, (string) $e->original_number)] ?? [], $field, $e->original_date)
                : null);
    }

    /**
     * Of the documents in the books with this supplier and number, the one 2B
     * means. Suppliers start again from 1 each April, so the number can repeat:
     * the same date first, then the same financial year. One from another year
     * is a different document.
     */
    private function sameDocument(array $found, string $field, ?\Carbon\CarbonInterface $date): mixed
    {
        if (! $date) {
            return $found[0] ?? null;
        }

        return collect($found)->first(fn ($d) => $d->{$field}->isSameDay($date))
            ?? collect($found)->first(fn ($d) => self::sameYear($d->{$field}, $date));
    }

    /**
     * Two dates that can be one document: the same financial year, or within
     * a month of each other (31 March typed as 1 April). A missing date fits.
     */
    public static function sameYear(?\Carbon\CarbonInterface $a, ?\Carbon\CarbonInterface $b): bool
    {
        $fy = fn ($d) => $d->month >= 4 ? $d->year : $d->year - 1;

        return ! $a || ! $b || $fy($a) === $fy($b) || abs($a->diffInDays($b)) <= 31;
    }

    /** Supplier GSTIN + invoice number, compared loosely. */
    public function key(string $gstin, string $number): string
    {
        // Leading zeros go part by part, before the separators: "DC/2026/0117"
        // and "DC-2026-117" are the same invoice ("DC2026117"). Stripping the
        // separators first glued "2026" to "0117" and the zeros survived.
        $parts = preg_split('/[^A-Z0-9]+/', strtoupper($number), -1, PREG_SPLIT_NO_EMPTY);
        $n = implode('', array_map(fn ($p) => preg_replace('/(?<![0-9])0+(?=[0-9])/', '', $p), $parts));

        return strtoupper(trim($gstin)) . '|' . $n;
    }
}
