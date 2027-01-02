<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use App\Services\CompositionReturns;
use App\Services\GstAnnualReturn;
use App\Services\GstFilingChecks;
use App\Services\Gstr1Builder;
use App\Services\Gstr3bBuilder;
use App\Support\ReturnPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The GST filing centre: every return of a period in filing order, with the
 * figures, the checks a CA runs first, the way to file each one on the free
 * GST portal, and a record of what has been filed (date and ARN). Nothing is
 * sent to GSTN from here.
 */
class GstReturnsController extends Controller
{
    /** IFF takes B2B invoices of up to ₹50 lakh in a month (Rule 59(2)). */
    public const IFF_LIMIT = 5000000;

    public function index(Request $request, Gstr1Builder $gstr1, Gstr3bBuilder $gstr3b, GstFilingChecks $checks, CompositionReturns $composition): View
    {
        $company = $request->user()->ensureCompany();
        $period = ReturnPeriod::fromRequest($request);
        $filings = $this->filings($company, $period);

        if (CompositionReturns::covers($company, $period->end)) {
            $cmp = $composition->cmp08($company, $period);

            return view('finance.gst-returns', [
                'company' => $company,
                'period' => $cmp['period'],
                'composition' => $cmp,
                'filings' => $this->filings($company, $cmp['period']),
                'changed' => $this->changed($this->filings($company, $cmp['period']), ['cmp08' => $this->figures('cmp08', $cmp)]),
                'checks' => [],
                'fy' => $this->fyOf($cmp['period']->start),
            ]);
        }

        $g1 = $gstr1->build($company, $period->start, $period->end);
        $g3b = $gstr3b->build($company, $period->start, $period->end);
        $found = $checks->run($company, $period, $g1, $g3b);

        // A QRMP quarter: IFF (optional) and PMT-06 for its first two months.
        $months = [];
        if ($period->quarterly) {
            foreach ([0, 1] as $i) {
                $month = ReturnPeriod::for($period->start->copy()->addMonthsNoOverflow($i));
                $m1 = $gstr1->build($company, $month->start, $month->end);
                $m3b = $gstr3b->build($company, $month->start, $month->end);
                $iffValue = round(array_sum(array_column(array_column($m1['b2b'], null, 'number'), 'value')), 2);
                $months[] = [
                    'period' => $month,
                    'b2b' => count(array_unique(array_column($m1['b2b'], 'number'))),
                    'cdnr' => count(array_unique(array_column(array_filter($m1['cdnr'], fn ($r) => ($r['type'] ?? 'C') !== 'D'), 'number'))),
                    'dnr' => count(array_unique(array_column(array_filter($m1['cdnr'], fn ($r) => ($r['type'] ?? 'C') === 'D'), 'number'))),
                    'iff_value' => $iffValue,
                    'iff_due' => $month->end->copy()->addDay()->startOfDay()->day(13),
                    'pmt06' => (float) $m3b['netCash']['total'],
                    'pmt06_due' => $month->end->copy()->addDay()->startOfDay()->day(25),
                    'filings' => $this->filings($company, $month),
                ];
            }
        }

        $current = [
            'gstr1' => $this->figures('gstr1', $g1),
            'gstr3b' => $this->figures('gstr3b', $g3b),
        ];

        return view('finance.gst-returns', [
            'company' => $company,
            'period' => $period,
            'g1' => $g1,
            'g3b' => $g3b,
            'checks' => $found,
            'months' => $months,
            'filings' => $filings,
            'changed' => $this->changed($filings, $current),
            'gstr1Due' => $period->gstr1Due(),
            'gstr3bDue' => $period->gstr3bDue($company->state?->gst_code),
            'fy' => $this->fyOf($period->start),
        ]);
    }

    /** GSTR-9 (or GSTR-4 for a composition dealer) for a financial year. */
    public function annual(Request $request, GstAnnualReturn $annual, CompositionReturns $composition): View
    {
        $company = $request->user()->ensureCompany();
        $fy = (int) $request->input('fy', $this->fyOf(now()->subYear()));
        $latest = $this->fyOf(Carbon::parse(Invoice::todayInIndia()));
        $fy = max(2017, min($fy, $latest));
        $quarterly = $request->input('frequency') === 'quarterly';

        $onScheme = CompositionReturns::covers($company, Carbon::create($fy + 1, 3, 31));
        $data = $onScheme
            ? ['gstr4' => $composition->gstr4($company, $fy)]
            : ['gstr9' => $annual->gstr9($company, $fy, $quarterly)];
        $type = $onScheme ? 'gstr4' : 'gstr9';
        $filing = GstReturnFiling::where('company_id', $company->id)->where('return_type', $type)
            ->whereDate('period_start', Carbon::create($fy, 4, 1)->toDateString())->first();

        return view('finance.gst-annual', $data + [
            'company' => $company,
            'fy' => $fy,
            'latestFy' => $latest,
            'quarterly' => $quarterly,
            'filing' => $filing,
            'type' => $type,
        ]);
    }

    /**
     * The annual return's figures on screen as a PDF, for the CA or the file.
     * ?inline=1 opens it in the browser to print.
     */
    public function annualPdf(Request $request, GstAnnualReturn $annual, CompositionReturns $composition): \Illuminate\Http\Response
    {
        $company = $request->user()->ensureCompany();
        $company->loadMissing('state');
        $fy = (int) $request->input('fy', $this->fyOf(now()->subYear()));
        $latest = $this->fyOf(Carbon::parse(Invoice::todayInIndia()));
        $fy = max(2017, min($fy, $latest));
        $quarterly = $request->input('frequency') === 'quarterly';
        $type = CompositionReturns::covers($company, Carbon::create($fy + 1, 3, 31)) ? 'gstr4' : 'gstr9';
        $data = $type === 'gstr4'
            ? ['gstr4' => $composition->gstr4($company, $fy)]
            : ['gstr9' => $annual->gstr9($company, $fy, $quarterly)];
        $filing = GstReturnFiling::where('company_id', $company->id)->where('return_type', $type)
            ->whereDate('period_start', Carbon::create($fy, 4, 1)->toDateString())->first();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('finance.gst-annual-pdf', $data + [
            'company' => $company,
            'fy' => $fy,
            'quarterly' => $quarterly,
            'filing' => $filing,
            'type' => $type,
        ])->setPaper('a4', 'portrait');

        $filename = $type . '-fy-' . $fy . '-' . substr((string) ($fy + 1), -2) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /** Record that a return was filed on the portal: date and ARN. */
    public function markFiled(Request $request, Gstr1Builder $gstr1, Gstr3bBuilder $gstr3b, CompositionReturns $composition, GstAnnualReturn $annual): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $request->merge(['arn' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('arn')))]);
        $data = $request->validate([
            'return_type' => ['required', 'in:' . implode(',', array_keys(GstReturnFiling::TYPES))],
            'month' => ['required', 'date_format:Y-m'],
            'frequency' => ['nullable', 'in:monthly,quarterly'],
            'filed_on' => ['required', 'date', 'before_or_equal:today'],
            'arn' => ['nullable', 'regex:/^[A-Z0-9]{15}$/'],
        ], [
            'filed_on.before_or_equal' => 'The filing date cannot be in the future.',
            'arn.regex' => 'The ARN is 15 letters and digits, as on the acknowledgement.',
        ]);

        $type = $data['return_type'];
        $start = Carbon::createFromFormat('!Y-m', $data['month']);
        $annualType = in_array($type, ['gstr9', 'gstr4'], true);
        // CMP-08 is always for a quarter; GSTR-1 and GSTR-3B follow the filing
        // frequency; IFF and PMT-06 are for a month.
        $quarterly = $type === 'cmp08'
            || (in_array($type, ['gstr1', 'gstr3b'], true) && ($data['frequency'] ?? null) === 'quarterly');
        $period = $annualType ? null : ReturnPeriod::for($start, $quarterly);
        $periodStart = $annualType ? Carbon::create($this->fyOf($start), 4, 1) : $period->start;
        $periodEnd = $annualType ? $periodStart->copy()->addYear()->subDay() : $period->end;

        if (Carbon::parse($data['filed_on'])->lte($periodEnd)) {
            throw ValidationException::withMessages(['filed_on' => 'A return is filed after its period ends, on or after ' . $periodEnd->copy()->addDay()->format('d M Y') . '.']);
        }

        $figures = match ($type) {
            'gstr1', 'iff' => $this->figures('gstr1', $gstr1->build($company, $periodStart, $periodEnd)),
            'gstr3b', 'pmt06' => $this->figures('gstr3b', $gstr3b->build($company, $periodStart, $periodEnd)),
            'cmp08' => $this->figures('cmp08', $composition->cmp08($company, $period)),
            default => null,
        };

        GstReturnFiling::updateOrCreate(
            ['company_id' => $company->id, 'return_type' => $type, 'period_start' => $periodStart->toDateString(),
                'quarterly' => (bool) $period?->quarterly],
            ['filed_on' => $data['filed_on'], 'arn' => $data['arn'] ?: null, 'figures' => $figures, 'user_id' => $request->user()->id],
        );
        $label = GstReturnFiling::TYPES[$type] . ' for ' . ($annualType ? 'FY ' . $periodStart->year . '-' . substr((string) ($periodStart->year + 1), -2) : $period->label());
        AuditLog::record('gst.return_filed', $label . ' marked filed' . ($data['arn'] ? ' (ARN ' . $data['arn'] . ')' : ''), $company, ['return_type' => $type, 'arn' => $data['arn'] ?: null]);

        return back()->with('status', $label . ' marked as filed.');
    }

    public function unmarkFiled(Request $request, GstReturnFiling $filing): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        abort_unless($filing->company_id === $company->id, 403);
        $label = $filing->label() . ' for ' . $filing->period_start->format('M Y');
        $filing->delete();
        AuditLog::record('gst.return_unfiled', $label . ' no longer marked filed', $company, ['return_type' => $filing->return_type]);

        return back()->with('status', $label . ' is no longer marked as filed.');
    }

    /** Filings of the period, by return type. */
    private function filings($company, ReturnPeriod $period): array
    {
        return GstReturnFiling::where('company_id', $company->id)
            ->whereDate('period_start', $period->start->toDateString())
            ->get()
            ->filter(fn ($f) => in_array($f->return_type, ['iff', 'pmt06'], true) || $f->quarterly === $period->quarterly || $f->return_type === 'cmp08')
            ->keyBy('return_type')->all();
    }

    /** The totals kept with a filing, to notice when the books change later. */
    private function figures(string $type, array $d): array
    {
        return match ($type) {
            'gstr1' => [
                'taxable' => round((float) $d['summary']['taxable'] + (float) $d['summary']['zero_taxable'] + (float) $d['summary']['nil'] + (float) ($d['summary']['non_gst'] ?? 0) + (float) $d['summary']['rcm_taxable'], 2),
                'tax' => round((float) $d['summary']['igst'] + (float) $d['summary']['cgst'] + (float) $d['summary']['sgst'] + (float) $d['summary']['zero_igst'], 2),
            ],
            'gstr3b' => [
                'tax' => round((float) $d['liability']['igst'] + (float) $d['liability']['cgst'] + (float) $d['liability']['sgst'], 2),
                'itc' => round((float) $d['itc']['igst'] + (float) $d['itc']['cgst'] + (float) $d['itc']['sgst'], 2),
                'cash' => round((float) $d['netCash']['total'], 2),
            ],
            'cmp08' => ['value' => (float) $d['outward']['value'], 'tax' => (float) $d['payable']['total']],
            default => [],
        };
    }

    /**
     * Returns marked filed whose figures in the books are no longer the ones
     * filed: an invoice edited, cancelled or added afterwards.
     *
     * @return array<string, array{then: array, now: array}>
     */
    private function changed(array $filings, array $current): array
    {
        $out = [];
        foreach ($current as $type => $now) {
            $then = $filings[$type]?->figures ?? null;
            if (! $then) {
                continue;
            }
            foreach ($now as $k => $v) {
                if (abs((float) ($then[$k] ?? 0) - (float) $v) >= 1) {
                    $out[$type] = ['then' => $then, 'now' => $now];
                    break;
                }
            }
        }

        return $out;
    }

    private function fyOf($date): int
    {
        return $date->month >= 4 ? $date->year : $date->year - 1;
    }
}
