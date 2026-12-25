<?php

namespace App\Services;

use App\Models\Company;
use App\Support\ReturnPeriod;
use Illuminate\Support\Carbon;

/**
 * GSTR-9, the annual return, from the same builds as the year's GSTR-1 and
 * GSTR-3B, so it agrees with what was filed through the year:
 *
 *  - Tables 4 and 5 (outward supplies) from one GSTR-1 build of the year,
 *    split the way the portal fills them from GSTR-1.
 *  - Table 6 (ITC availed), 7 (reversals) and 9 (tax paid) as the sum of the
 *    year's GSTR-3B returns, monthly or quarterly as the business files.
 *  - Table 17 (HSN of outward supplies) from GSTR-1 Table 12.
 *
 * What the app does not record (deemed exports, amendments, the split of ITC into inputs, capital goods and input
 * services) is left at nil and said on the page.
 */
class GstAnnualReturn
{
    public function __construct(private Gstr1Builder $gstr1, private Gstr3bBuilder $gstr3b)
    {
    }

    public function gstr9(Company $company, int $fyStart, bool $quarterly = false): array
    {
        $from = Carbon::create($fyStart, 4, 1)->startOfDay();
        $to = Carbon::create($fyStart + 1, 3, 31)->endOfDay();
        $g1 = $this->gstr1->build($company, $from, $to);

        $zero = fn () => ['taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'cess' => 0.0];
        $add = function (array &$row, array $r, float $sign = 1.0) {
            foreach (['taxable', 'igst', 'cgst', 'sgst', 'cess'] as $k) {
                $row[$k] += $sign * abs((float) ($r[$k] ?? 0));
            }
        };

        // Table 4: supplies on which tax is payable.
        $t4 = array_fill_keys(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'I', 'J'], null);
        foreach ($t4 as $k => $_) {
            $t4[$k] = $zero();
        }
        foreach (array_merge($g1['b2cs'], $g1['b2cl']) as $r) {
            // B2CS rows already net the credit notes on small B2C invoices,
            // and can be negative: keep the sign.
            foreach (['taxable', 'igst', 'cgst', 'sgst', 'cess'] as $h) {
                $t4['A'][$h] += (float) ($r[$h] ?? 0);
            }
        }
        // Table 5: supplies on which no tax is payable.
        $t5 = array_fill_keys(['A', 'B', 'C', 'D', 'E', 'F', 'H', 'I'], 0.0);

        foreach ($g1['b2b'] as $r) {
            if (($r['inv_typ'] ?? 'R') === 'SEWP') {
                $add($t4['D'], $r);
            } elseif (($r['inv_typ'] ?? 'R') === 'SEWOP') {
                $t5['B'] += (float) $r['taxable'];
            } elseif (($r['rcm'] ?? 'N') === 'Y') {
                $t5['C'] += (float) $r['taxable'];
            } else {
                $add($t4['B'], $r);
            }
        }
        foreach ($g1['exp'] as $r) {
            if ($r['exp_typ'] === 'WPAY') {
                $add($t4['C'], $r);
            } else {
                $t5['A'] += (float) $r['taxable'];
            }
        }
        // 4F: advances for services with tax paid and no invoice in the year.
        foreach ($g1['at'] ?? [] as $r) {
            $add($t4['F'], $r);
        }
        // Notes in Table 9B: credit notes reduce (4I, 5H), sales debit notes
        // add (4J, 5I).
        foreach ($g1['cdnr'] as $r) {
            $typ = $r['inv_typ'] ?? 'R';
            $debit = ($r['type'] ?? 'C') === 'D';
            if ($typ === 'SEWOP' || ($r['rcm'] ?? 'N') === 'Y') {
                $t5[$debit ? 'I' : 'H'] += abs((float) $r['taxable']);
            } else {
                $add($t4[$debit ? 'J' : 'I'], $r);
            }
        }
        foreach ($g1['cdnur'] as $r) {
            $debit = ($r['type'] ?? 'C') === 'D';
            if (($r['ur_type'] ?? '') === 'EXPWOP') {
                $t5[$debit ? 'I' : 'H'] += abs((float) $r['taxable']);
            } else {
                $add($t4[$debit ? 'J' : 'I'], $r);
            }
        }
        foreach ($g1['exemp'] as $r) {
            $t5['D'] += (float) $r['exempt'];
            $t5['E'] += (float) $r['nil'];
            $t5['F'] += (float) $r['non_gst'];
        }

        // The year's GSTR-3B returns.
        $periods = [];
        for ($p = $from->copy(); $p->lt($to); $p = $p->copy()->addMonthsNoOverflow($quarterly ? 3 : 1)) {
            $periods[] = ReturnPeriod::for($p, $quarterly);
        }
        $heads = ['igst', 'cgst', 'sgst'];
        $itcRcm = $itcOther = $reversed = $reclaimed = $payable = $cash = $byItc = array_fill_keys($heads, 0.0);
        // Table 7C: Rule 42 reversals accepted in the year's GSTR-3B returns.
        $reversed42 = array_fill_keys($heads, 0.0);
        // Table 7D: Rule 43 reversals (capital goods), kept out of 7C.
        $reversed43 = array_fill_keys($heads, 0.0);
        // Table 6E (import of goods), 6F (import of services), 6G (ISD), and
        // 7H: credit notes from suppliers larger than the month's 4(A)(5).
        $itcImpGoods = $itcImpServices = $itcIsd = $reversedNotes = array_fill_keys($heads, 0.0);
        foreach ($periods as $period) {
            $d = $this->gstr3b->build($company, $period->start, $period->end);
            $t4['G']['taxable'] += (float) $d['rcm_inward']['taxable'];
            foreach ($heads as $h) {
                $t4['G'][$h] += (float) $d['rcm_inward'][$h];
                $itcRcm[$h] += (float) $d['itc_rcm'][$h];
                $itcOther[$h] += (float) $d['itc_other'][$h];
                $reversed[$h] += (float) $d['itc_reversed'][$h];
                $r43 = (float) ($d['itc_reversed_rule43'][$h] ?? 0);
                $reversed42[$h] += (float) ($d['itc_reversed_rule42'][$h] ?? 0) - $r43;
                $reversed43[$h] += $r43;
                $itcImpGoods[$h] += (float) ($d['itc_import_goods'][$h] ?? 0);
                $itcImpServices[$h] += (float) ($d['itc_import_services'][$h] ?? 0);
                $itcIsd[$h] += (float) ($d['itc_isd'][$h] ?? 0);
                $reversedNotes[$h] += (float) ($d['itc_reversed_notes'][$h] ?? 0);
                $reclaimed[$h] += (float) ($d['itc_reclaimed'][$h] ?? 0);
                // Tax payable is what the year's output and reverse charge came
                // to; paid is cash plus credit, reverse charge in cash.
                $payable[$h] += (float) $d['liability'][$h] + (float) $d['rcm_inward'][$h];
                $cash[$h] += (float) $d['netCash'][$h];
                $byItc[$h] += (float) $d['itc_used'][$h];
            }
        }

        $round = fn (array $a) => array_map(fn ($v) => round((float) $v, 2), $a);
        $t4 = array_map($round, $t4);
        $t5 = $round($t5);
        $sumRows = function (array $keys) use ($t4, $zero) {
            $s = $zero();
            foreach ($keys as $k) {
                foreach ($s as $h => $_) {
                    $s[$h] += $t4[$k][$h];
                }
            }

            return array_map(fn ($v) => round($v, 2), $s);
        };
        $t4['H'] = $sumRows(['A', 'B', 'C', 'D', 'E', 'F', 'G']);
        $t4['N'] = array_map(fn ($h) => round($t4['H'][$h] - $t4['I'][$h] + $t4['J'][$h], 2), array_combine(array_keys($zero()), array_keys($zero())));
        $t5['G'] = round($t5['A'] + $t5['B'] + $t5['C'] + $t5['D'] + $t5['E'] + $t5['F'], 2);
        $t5['N'] = round($t5['G'] - $t5['H'] + $t5['I'], 2);
        $t5['O'] = round($t5['N'] + $t4['N']['taxable'] - $t4['G']['taxable'], 2);

        $itc = [
            'A' => $round(array_map(fn ($h) => $itcRcm[$h] + $itcOther[$h] + $itcImpGoods[$h] + $itcImpServices[$h] + $itcIsd[$h], array_combine($heads, $heads))),
            'B' => $round($itcOther),
            'CD' => $round($itcRcm),
            'E' => $round($itcImpGoods),
            'F' => $round($itcImpServices),
            'G' => $round($itcIsd),
            'reclaimed' => $round($reclaimed),
        ];
        $t7 = ['A' => $round($reversed), 'C' => $round($reversed42), 'D' => $round($reversed43), 'H' => $round($reversedNotes)];
        $t7['net'] = $round(array_map(fn ($h) => $itc['A'][$h] - $t7['A'][$h] - $t7['C'][$h] - $t7['D'][$h] - $t7['H'][$h], array_combine($heads, $heads)));

        // Table 17: HSN of outward supplies, both GSTR-1 tabs together.
        $hsn = [];
        foreach ($g1['hsn'] as $r) {
            $key = $r['hsn'] . '|' . $r['uqc'] . '|' . $r['rate'];
            $hsn[$key] ??= ['hsn' => $r['hsn'], 'description' => $r['description'], 'uqc' => $r['uqc'], 'qty' => 0.0, 'rate' => $r['rate'],
                'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
            foreach (['qty', 'taxable', 'igst', 'cgst', 'sgst'] as $k) {
                $hsn[$key][$k] += (float) $r[$k];
            }
        }
        $hsn = array_values(array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r), $hsn));
        usort($hsn, fn ($a, $b) => [$a['hsn'], $a['rate']] <=> [$b['hsn'], $b['rate']]);

        // Cash and credit used can add up to more than the tax payable: credit
        // given back when suppliers' credit notes were larger than the month's
        // credit is paid with the return. Shown so the row adds up.
        $givenBack = array_map(fn ($h) => max(0.0, round($cash[$h] + $byItc[$h] - $payable[$h], 2)), array_combine($heads, $heads));

        return [
            'fy' => $fyStart,
            'from' => $from,
            'to' => $to,
            'quarterly' => $quarterly,
            't4' => $t4,
            't5' => $t5,
            'itc' => $itc,
            't7' => $t7,
            't9' => ['payable' => $round($payable), 'cash' => $round($cash), 'itc' => $round($byItc), 'given_back' => $givenBack],
            'hsn' => $hsn,
            'turnover' => $t5['O'],
            // 31 December after the year (Section 44, Rule 80).
            'due' => Carbon::create($fyStart + 1, 12, 31),
        ];
    }
}
