<?php

namespace App\Services;

use App\Models\Company;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use App\Rules\ValidGstin;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * The checks a CA runs before filing a period's GSTR-1 and GSTR-3B, from the
 * figures the two builders already made. Each finding is a soft warning with
 * the page that fixes it; only a period that cannot be filed at all (no
 * GSTIN, not over yet, past the three-year limit) is a "stop".
 *
 * @phpstan-type Finding array{level: 'stop'|'check'|'note', return: string, title: string, detail: string, link: ?array{0: string, 1: string}}
 */
class GstFilingChecks
{
    /**
     * @param  array  $g1  Gstr1Builder::build() for the period
     * @param  array  $g3b  Gstr3bBuilder::build() for the period
     * @return list<array>
     */
    public function run(Company $company, ReturnPeriod $period, array $g1, array $g3b): array
    {
        $out = [];
        $add = function (string $level, string $return, string $title, string $detail, ?array $link = null) use (&$out) {
            $out[] = compact('level', 'return', 'title', 'detail', 'link');
        };
        $today = Carbon::parse(Invoice::todayInIndia());
        $from = $period->start->toDateString();
        $to = $period->end->toDateString();

        if (! $company->gstin) {
            $add('stop', 'all', 'GSTIN is not set', 'Returns are filed against a GSTIN. Add it in company settings to download the GSTR-1 file.',
                ['Company settings', route('company.edit')]);
        }
        if ($period->end->gte($today)) {
            $add('stop', 'all', 'This period is not over yet', 'The portal opens the return once the period ends on ' . $period->end->format('d M Y') . '. Figures here can still change.');
        }
        // Sections 37(5) and 39(11), in force from the July 2025 tax period:
        // a return cannot be filed three years after its due date.
        $barred = $period->gstr3bDue($company->state?->gst_code)->copy()->addYears(3);
        if ($barred->lt($today)) {
            $add('stop', 'all', 'Past the three-year filing limit', 'GSTR-1 and GSTR-3B cannot be filed more than three years after the due date (Sections 37(5) and 39(11) of the CGST Act).');
        }

        $drafts = $company->invoices()->where('status', 'draft')->whereBetween('invoice_date', [$from, $to . ' 23:59:59'])->count();
        if ($drafts > 0) {
            $add('check', 'gstr1', $drafts . ' draft ' . ($drafts === 1 ? 'invoice is' : 'invoices are') . ' dated in this period',
                'Drafts are not in the return. Issue the ones you gave to customers, delete the rest.',
                ['Open drafts', route('invoices.index', ['status' => 'draft', 'from' => $from, 'to' => $to])]);
        }

        $live = $company->invoices()
            ->where(fn ($q) => $q->whereNotNull('finalized_at')->orWhereIn('status', ['final', 'partially_paid', 'paid']))
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereBetween('invoice_date', [$from, $to . ' 23:59:59'])
            ->with(['items', 'customer.state', 'company'])
            ->get();

        // Table 12: HSN on every line, 4 digits up to ₹5 crore turnover and 6
        // above it (Notification 78/2020-CT). A business that has turned on
        // e-invoicing is above ₹5 crore, so it needs 6.
        $minDigits = $company->einvoice_enabled ? 6 : 4;
        $missing = $short = [];
        foreach ($live as $inv) {
            foreach ($inv->items as $item) {
                $code = preg_replace('/\D+/', '', (string) $item->hsn_sac);
                if ($code === '') {
                    $missing[$inv->invoice_number] = true;
                } elseif (strlen($code) < $minDigits) {
                    $short[$inv->invoice_number] = true;
                }
            }
        }
        if ($missing) {
            $add('check', 'gstr1', 'HSN or SAC missing on ' . count($missing) . ' ' . (count($missing) === 1 ? 'invoice' : 'invoices'),
                'Table 12 needs an HSN or SAC for every line. ' . $this->sample(array_keys($missing)) . '. Add the code to the item so future invoices carry it.',
                ['Items', route('products.index')]);
        }
        if ($short) {
            $add('check', 'gstr1', 'HSN shorter than ' . $minDigits . ' digits on ' . count($short) . ' ' . (count($short) === 1 ? 'invoice' : 'invoices'),
                ($minDigits === 6 ? 'Above ₹5 crore turnover' : 'Up to ₹5 crore turnover') . ' the HSN needs at least ' . $minDigits . ' digits (Notification 78/2020-CT). ' . $this->sample(array_keys($short)) . '.',
                ['Items', route('products.index')]);
        }

        // B2B rows go to the buyer's GSTR-2B: a GSTIN that fails its check
        // digit is rejected by the portal and the buyer loses the credit.
        $badGstin = $live->filter(function ($inv) {
            $gstin = strtoupper(trim((string) $inv->billedCustomer()?->gstin));

            return $gstin !== '' && ! ValidGstin::hasValidChecksum($gstin);
        });
        if ($badGstin->isNotEmpty()) {
            $add('check', 'gstr1', 'Customer GSTIN looks wrong on ' . $badGstin->count() . ' ' . ($badGstin->count() === 1 ? 'invoice' : 'invoices'),
                'The check digit does not match, so the portal will reject these rows. ' . $this->sample($badGstin->pluck('invoice_number')->all()) . '. Correct the GSTIN with the customer.');
        }

        // Reverse charge is paid by a registered buyer. Without a GSTIN the
        // supply falls in Table 7 with no tax on it at all.
        $rcmNoGstin = $live->filter(fn ($inv) => $inv->reverse_charge && ! $inv->isZeroRated() && blank($inv->billedCustomer()?->gstin));
        if ($rcmNoGstin->isNotEmpty()) {
            $add('check', 'gstr1', 'Reverse charge without a customer GSTIN on ' . $rcmNoGstin->count() . ' ' . ($rcmNoGstin->count() === 1 ? 'invoice' : 'invoices'),
                'Only a registered customer can pay the tax under reverse charge. ' . $this->sample($rcmNoGstin->pluck('invoice_number')->all()) . '. Add the GSTIN if the customer has one. If not, cancel the invoice and charge GST on a fresh one.');
        }

        // GST 2.0 (rates notified for 22 September 2025): the 12% and 28%
        // slabs were folded into 5%, 18% and 40%. Tobacco and pan
        // masala followed on 1 February 2026, when compensation cess ended.
        // A few items may differ, so this is a check, not a stop.
        $oldSlab = $live->filter(fn ($inv) => $inv->invoice_date->gte('2025-09-22')
            && $inv->items->contains(fn ($i) => in_array((float) $i->gst_rate, [12.0, 28.0], true)));
        if ($oldSlab->isNotEmpty()) {
            $add('check', 'gstr1', '12% or 28% GST on ' . $oldSlab->count() . ' ' . ($oldSlab->count() === 1 ? 'invoice' : 'invoices'),
                'From 22 September 2025 most goods moved from 12% to 5% and from 28% to 18% or 40%. Tobacco and pan masala moved to 40% on 1 February 2026. Bricks, fly ash blocks and roofing tiles can still be 12%. ' . $this->sample($oldSlab->pluck('invoice_number')->all()) . '. If the rate is wrong, issue a credit note and a fresh invoice.',
                ['Items', route('products.index')]);
        }

        // Cancelled in this period, but already reported in an earlier GSTR-1
        // that was filed: the portal still has it at full value.
        $cancelledAfterFiling = $company->invoices()->where('status', 'cancelled')
            ->whereBetween('cancelled_at', [$from, $to . ' 23:59:59'])
            ->where('invoice_date', '<', $from)
            ->get()
            ->filter(fn ($inv) => ($f = $inv->filedGstr1()) && $f->filed_on->copy()->endOfDay()->lt($inv->cancelled_at))
            // Already amended to nil (Gstr1Amendments): nothing left to do.
            ->reject(fn ($inv) => \App\Services\Gstr1Amendments::available()
                && \App\Models\Gstr1Amendment::where('invoice_id', $inv->id)->whereNull('credit_note_id')->where('kind', 'nil')->exists());
        if ($cancelledAfterFiling->isNotEmpty()) {
            $add('check', 'gstr1', $cancelledAfterFiling->count() . ' ' . ($cancelledAfterFiling->count() === 1 ? 'invoice was' : 'invoices were') . ' cancelled after being filed',
                'An earlier GSTR-1 reported them, and cancelling here does not change the portal. Open each invoice and record a nil amendment (Table 9A), or issue a credit note. ' . $this->sample($cancelledAfterFiling->pluck('invoice_number')->all()) . '.');
        }

        // Goods shipped to another state while the place of supply stayed with
        // the buyer's state. Right when delivered to a third person on the
        // buyer's instructions (s.10(1)(b) IGST Act); wrong when the buyer
        // takes delivery there (s.10(1)(a)), and then the tax type is wrong.
        $shipElsewhere = $live->filter(fn ($inv) => ! $inv->isExport()
            && $inv->ship_to_state_id && $inv->place_of_supply_state_id
            && (int) $inv->ship_to_state_id !== (int) $inv->place_of_supply_state_id
            && $inv->items->contains(fn ($i) => ! str_starts_with(preg_replace('/\D+/', '', (string) $i->hsn_sac), '99')));
        if ($shipElsewhere->isNotEmpty()) {
            $add('check', 'gstr1', 'Goods shipped to another state on ' . $shipElsewhere->count() . ' ' . ($shipElsewhere->count() === 1 ? 'invoice' : 'invoices'),
                'The place of supply is the buyer\'s state, but the goods went to another state. That is right when you delivered to someone else on the buyer\'s instructions (Section 10(1)(b) of the IGST Act). If the buyer took delivery there, the place of supply is that state and the tax type may be wrong; issue a credit note and a fresh invoice. ' . $this->sample($shipElsewhere->pluck('invoice_number')->all()) . '.');
        }

        // An invoice dated in a month whose GSTR-1 was already filed, but
        // issued after that, is not on the portal. It goes in the next GSTR-1
        // filed, which is this one if it is still open.
        // The build now carries such documents into this return itself (see
        // Gstr1LateDocuments), so they only need a heads-up here.
        if (isset($g1['late'])) {
            $carried = collect($g1['late']['carried_in'] ?? []);
            if ($carried->isNotEmpty()) {
                $add('check', 'gstr1', $carried->count() . ' ' . ($carried->count() === 1 ? 'document' : 'documents') . ' issued after an earlier GSTR-1 was filed',
                    'They are in this GSTR-1 with their own date, and in the JSON and Excel. Check them before you upload. ' . $this->sample($carried->pluck('number')->all()) . '.');
            }
        }
        $filedGstr1 = isset($g1['late']) ? collect() : GstReturnFiling::where('company_id', $company->id)->whereIn('return_type', ['gstr1', 'iff'])
            ->where('period_start', '<', $from)->where('filed_on', '<=', $to)->get();
        if ($filedGstr1->isNotEmpty()) {
            // Said in the first GSTR-1 open when it was issued: one issued
            // before the previous period's GSTR-1 was filed belonged there.
            $prevStart = $period->start->copy()->subMonthsNoOverflow($period->quarterly ? 3 : 1)->toDateString();
            $prevFiled = GstReturnFiling::where('company_id', $company->id)->where('return_type', 'gstr1')
                ->whereDate('period_start', $prevStart)->where('quarterly', $period->quarterly)->value('filed_on');
            $issuedFrom = $prevFiled ? Carbon::parse($prevFiled)->endOfDay() : $period->start->copy()->startOfDay();
            $late = collect();
            foreach ($filedGstr1 as $f) {
                $pEnd = $f->quarterly ? $f->period_start->copy()->addMonthsNoOverflow(2)->endOfMonth() : $f->period_start->copy()->endOfMonth();
                $late = $late->merge($company->invoices()->whereNotIn('status', ['draft', 'cancelled'])
                    ->whereBetween('invoice_date', [$f->period_start->toDateString(), $pEnd->toDateString() . ' 23:59:59'])
                    ->where('finalized_at', '>', $f->filed_on->copy()->endOfDay())
                    ->where('finalized_at', '>', $issuedFrom)
                    ->where('finalized_at', '<=', $to . ' 23:59:59')
                    ->pluck('invoice_number'));
            }
            $late = $late->unique()->values();
            if ($late->isNotEmpty()) {
                $add('check', 'gstr1', $late->count() . ' ' . ($late->count() === 1 ? 'invoice' : 'invoices') . ' issued after that month\'s GSTR-1 was filed',
                    'They are not on the portal yet. Add them to this period\'s GSTR-1 on the portal with their own date; the file here follows invoice dates and leaves them out. ' . $this->sample($late->all()) . '.');
            }
        }

        if ($company->einvoice_enabled) {
            $noIrn = $live->filter(fn ($inv) => ! $inv->irn && EInvoiceJson::covers($inv));
            if ($noIrn->isNotEmpty()) {
                $add('check', 'gstr1', $noIrn->count() . ' B2B ' . ($noIrn->count() === 1 ? 'invoice has' : 'invoices have') . ' no IRN',
                    'Above the e-invoice limit, a B2B invoice without an IRN is not a valid invoice (Rule 48(5)). E-invoiced documents fill GSTR-1 on the portal by themselves; upload only the rest.',
                    ['E-invoices', route('finance.einvoices', $period->query())]);
            }
        }

        $g2b = $g3b['itc_2b'] ?? null;
        if (! $g2b || ($g2b['not_uploaded'] ?? [])) {
            $months = $g2b['not_uploaded'] ?? [$period->start->format('Y-m')];
            $add('check', 'gstr3b', 'GSTR-2B not uploaded for ' . collect($months)->map(fn ($m) => Carbon::createFromFormat('!Y-m', $m)->format('M Y'))->join(', ', ' and '),
                'Credit is allowed only on supplier invoices that appear in GSTR-2B (Section 16(2)(aa)). Download it from the portal and upload it to check your ITC.',
                ['GSTR-2B match', route('finance.gstr2b', ['month' => $months[0]])]);
        } elseif ((float) ($g2b['not_in_2b']['total'] ?? 0) > 0) {
            $add('check', 'gstr3b', '₹' . inr($g2b['not_in_2b']['total']) . ' of ITC is not in GSTR-2B yet',
                'Hold this credit until the supplier files. Claim ₹' . inr($g2b['confirmed']['total']) . ', the credit GSTR-2B confirms.',
                ['GSTR-2B match', route('finance.gstr2b', ['month' => $g2b['uploaded'][0] ?? $period->start->format('Y-m')])]);
        }
        if ((float) ($g3b['itc_no_gstin'] ?? 0) > 0) {
            $add('check', 'gstr3b', '₹' . inr($g3b['itc_no_gstin']) . ' of ITC is on bills without a supplier GSTIN',
                'Credit needs a tax invoice from a registered supplier. Add the GSTIN, or mark those entries not eligible for ITC.',
                ['GSTR-3B', route('finance.gstr3b', $period->query())]);
        }
        if ((float) ($g3b['itc_reversed']['total'] ?? 0) > 0) {
            $add('note', 'gstr3b', '₹' . inr($g3b['itc_reversed']['total']) . ' of ITC reversed under Rule 37',
                'Suppliers not paid within 180 days. It is in Table 4(B)(2). Record the payments you have made and it comes back.',
                ['GSTR-3B', route('finance.gstr3b', $period->query())]);
        }
        if ((float) ($g3b['itc_time_barred']['total'] ?? 0) > 0) {
            $add('note', 'gstr3b', '₹' . inr($g3b['itc_time_barred']['total']) . ' of ITC is past the Section 16(4) time limit',
                'It is left out of Table 4. Credit on an invoice can be taken only until 30 November after the end of its financial year.');
        }

        // Rule 59(6) and Section 39(10): GSTR-1 needs the earlier GSTR-1, and
        // GSTR-3B needs this period's GSTR-1 and the earlier GSTR-3B. Said only
        // once the business tracks filings here, so it is not noise.
        $tracked = GstReturnFiling::where('company_id', $company->id)->exists();
        if ($tracked) {
            $prev = ReturnPeriod::for($period->start->copy()->subMonthsNoOverflow($period->quarterly ? 3 : 1), $period->quarterly);
            $filed = GstReturnFiling::where('company_id', $company->id)->whereDate('period_start', $prev->start->toDateString())
                ->where('quarterly', $prev->quarterly)->pluck('return_type')->all();
            $missingPrev = array_values(array_diff(['gstr1', 'gstr3b'], $filed));
            if ($missingPrev) {
                $add('note', 'all', 'Not marked filed for ' . $prev->label() . ': ' . implode(' and ', array_map(fn ($t) => GstReturnFiling::TYPES[$t], $missingPrev)),
                    'The portal files returns in order. An earlier return still open blocks this one.',
                    ['Open ' . $prev->label(), route('finance.returns', $prev->query())]);
            }
        }

        return $out;
    }

    private function sample(array $numbers): string
    {
        $shown = array_slice($numbers, 0, 3);
        $rest = count($numbers) - count($shown);

        return 'Invoice ' . implode(', ', $shown) . ($rest > 0 ? ' and ' . $rest . ' more' : '');
    }
}
