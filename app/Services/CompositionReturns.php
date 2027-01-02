<?php

namespace App\Services;

use App\Models\Company;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * Returns of a composition dealer (Section 10): the quarterly CMP-08
 * statement of tax payable and the annual GSTR-4. They take the place of
 * GSTR-1 and GSTR-3B for such a business.
 *
 * Rates and the turnover they apply to are those of Rule 7, CGST Rules; the
 * tax is half central and half state. A composition dealer charges no tax on
 * its bill of supply, so the figures come from the value of its supplies, as
 * GSTR-1 groups them (credit notes netted), not from tax on the invoices.
 */
class CompositionReturns
{
    /** base: 'taxable' = taxable supplies only; 'all' = all supplies in the State, exempt included. */
    public const SCHEMES = [
        'trader' => ['label' => 'Trader: 1% of taxable turnover', 'short' => 'Trader', 'rate' => 1.0, 'base' => 'taxable'],
        'manufacturer' => ['label' => 'Manufacturer: 1% of turnover', 'short' => 'Manufacturer', 'rate' => 1.0, 'base' => 'all'],
        'restaurant' => ['label' => 'Restaurant service: 5% of turnover', 'short' => 'Restaurant service', 'rate' => 5.0, 'base' => 'all'],
        'services' => ['label' => 'Services under Section 10(2A): 6% of taxable turnover', 'short' => 'Section 10(2A) supplier', 'rate' => 6.0, 'base' => 'taxable'],
    ];

    public function __construct(private Gstr1Builder $gstr1, private Gstr3bBuilder $gstr3b)
    {
    }

    /** CMP-08 for the quarter that contains $period's start. */
    public function cmp08(Company $company, ReturnPeriod $period): array
    {
        $quarter = $period->quarterly ? $period : ReturnPeriod::for($period->start, true);
        $g1 = $this->gstr1->build($company, $quarter->start, $quarter->end);
        $g3b = $this->gstr3b->build($company, $quarter->start, $quarter->end);

        $scheme = self::SCHEMES[$company->composition_scheme] ?? null;
        $taxable = round((float) $g1['summary']['taxable'] + (float) $g1['summary']['zero_taxable'] + (float) $g1['summary']['rcm_taxable'], 2);
        $exempt = round((float) $g1['summary']['nil'], 2);
        $base = $scheme ? ($scheme['base'] === 'all' ? $taxable + $exempt : $taxable) : 0.0;
        $head = $scheme ? round($base * $scheme['rate'] / 200, 2) : 0.0;

        $outward = ['value' => round($taxable + $exempt, 2), 'igst' => 0.0, 'cgst' => $head, 'sgst' => $head];
        $rcm = $g3b['rcm_inward'];
        $payable = [
            'igst' => round((float) $rcm['igst'], 2),
            'cgst' => round($head + (float) $rcm['cgst'], 2),
            'sgst' => round($head + (float) $rcm['sgst'], 2),
        ];
        $payable['total'] = round($payable['igst'] + $payable['cgst'] + $payable['sgst'], 2);

        return [
            'period' => $quarter,
            'scheme' => $scheme,
            'scheme_key' => $scheme ? $company->composition_scheme : null,
            'taxable_turnover' => $taxable,
            'exempt_turnover' => $exempt,
            'base' => round($base, 2),
            'outward' => $outward,
            'rcm' => $rcm,
            'payable' => $payable,
            'invoices' => $g1['summary']['invoices'],
            'credit_notes' => $g1['summary']['credit_notes'],
            // 18th of the month after the quarter (Rule 62(1)(i)).
            'due' => $quarter->end->copy()->addDay()->startOfDay()->day(18),
        ];
    }

    /**
     * The first day a composition dealer's books follow the scheme; null when
     * it is not on it. The business may have been a regular taxpayer before:
     * up to its last invoice that charged GST it was, since a dealer cannot
     * collect tax. A regular taxpayer joins the scheme from 1 April (Rule
     * 3(3)), so it starts with the financial year after that invoice, or, when
     * that has not come yet, with the next month. Earlier figures stay.
     */
    public static function since(Company $company): ?Carbon
    {
        if (! $company->composition_dealer) {
            return null;
        }
        $last = $company->invoices()->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->where('total_tax', '>', 0)->max('invoice_date');

        if (! $last) {
            return Carbon::create(2017, 7, 1)->startOfDay();
        }
        $last = Carbon::parse($last);
        $april = Carbon::create($last->month >= 4 ? $last->year + 1 : $last->year, 4, 1)->startOfDay();

        return $april->isFuture() ? $last->copy()->startOfMonth()->addMonth() : $april;
    }

    /**
     * Whether a period ending on this day is filed under the scheme. The last
     * months as a regular taxpayer still need their GSTR-1 and GSTR-3B after
     * the business has joined it.
     */
    public static function covers(Company $company, \Carbon\CarbonInterface $periodEnd): bool
    {
        return ($since = self::since($company)) !== null && $since->lte($periodEnd);
    }

    /**
     * Tax a composition dealer owes on its turnover of any period, at its
     * scheme's rate (nil until a scheme is chosen). It cannot be collected
     * from customers (Section 10(4)), so it is a cost of the business.
     */
    public function turnoverTax(Company $company, Carbon $from, Carbon $to): float
    {
        $scheme = self::SCHEMES[$company->composition_scheme] ?? null;
        $since = $scheme ? self::since($company) : null;
        if (! $since || $since->gt($to)) {
            return 0.0;
        }
        $s = $this->gstr1->build($company, $from->copy()->max($since), $to->copy())['summary'];
        $base = (float) $s['taxable'] + (float) $s['zero_taxable'] + (float) $s['rcm_taxable']
            + ($scheme['base'] === 'all' ? (float) $s['nil'] : 0.0);

        return round(round($base * $scheme['rate'] / 200, 2) * 2, 2);
    }

    /** GSTR-4 for the financial year starting 1 April $fyStart. */
    public function gstr4(Company $company, int $fyStart): array
    {
        $quarters = [];
        $sum = ['value' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'rcm_taxable' => 0.0, 'total' => 0.0];
        foreach ([4, 7, 10, 1] as $month) {
            $year = $month === 1 ? $fyStart + 1 : $fyStart;
            $q = $this->cmp08($company, ReturnPeriod::for(Carbon::create($year, $month, 1), true));
            $quarters[] = $q;
            $sum['value'] += $q['outward']['value'];
            $sum['cgst'] += $q['payable']['cgst'];
            $sum['sgst'] += $q['payable']['sgst'];
            $sum['igst'] += $q['payable']['igst'];
            $sum['rcm_taxable'] += (float) $q['rcm']['taxable'];
            $sum['total'] += $q['payable']['total'];
        }
        $sum = array_map(fn ($v) => round($v, 2), $sum);

        // Table 4: inward supplies of the year, by who the supplier is and
        // whether the business paid the tax under reverse charge.
        $from = Carbon::create($fyStart, 4, 1)->startOfDay();
        $to = Carbon::create($fyStart + 1, 3, 31)->endOfDay();
        // By the date booked, as the CMP-08 quarters above take them.
        $bills = $company->purchaseBills()->whereBetween(\Illuminate\Support\Facades\DB::raw('COALESCE(booked_on, bill_date)'), [$from, $to])->with('vendor')->get();
        $group = fn ($set) => [
            'count' => $set->count(),
            'taxable' => round((float) $set->sum('subtotal'), 2),
            'igst' => round((float) $set->sum('total_igst'), 2),
            'cgst' => round((float) $set->sum('total_cgst'), 2),
            'sgst' => round((float) $set->sum('total_sgst'), 2),
        ];
        [$imports, $bills] = $bills->partition(fn ($b) => $b->type() === \App\Models\PurchaseBill::TYPE_IMPORT_SERVICES);
        $registered = $bills->filter(fn ($b) => filled($b->vendor?->gstin));
        $inward = [
            '4A' => $group($registered->where('reverse_charge', false)),
            '4B' => $group($registered->where('reverse_charge', true)),
            '4C' => $group($bills->filter(fn ($b) => blank($b->vendor?->gstin))),
            '4D' => $group($imports),
        ];

        return [
            'fy' => $fyStart,
            'quarters' => $quarters,
            'total' => $sum,
            'inward' => $inward,
            // 30 June after the year, from FY 2024-25 (Rule 62(1)(ii)).
            'due' => Carbon::create($fyStart + 1, $fyStart >= 2024 ? 6 : 4, 30),
        ];
    }
}
