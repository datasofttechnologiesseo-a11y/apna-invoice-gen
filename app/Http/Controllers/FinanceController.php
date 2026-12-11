<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel, $periodKey] = $this->resolvePeriod($request);
        $view = in_array($request->query('view'), ['accrual', 'cash', 'gst'], true)
            ? $request->query('view')
            : 'accrual';

        // ── Headline figures (shared with the mobile API) ──
        $pnl = app(\App\Services\ProfitAndLoss::class)->summary($company, $periodStart, $periodEnd);
        ['revenue' => $revenue, 'expense' => $expense, 'netProfit' => $netProfit, 'margin' => $margin,
            'cashInHand' => $cashInHand, 'gstPayable' => $gstPayable, 'stock' => $stock] = $pnl;
        $expensesInPeriod = $company->expenses()
            ->whereBetween('entry_date', [$periodStart, $periodEnd]);

        // ── 12-month trend ──
        $trend = $this->monthlyTrend($company, $periodEnd);

        // ── Expenses by category ──
        // Each category includes the GST that cannot be claimed back (blocked
        // credit, s.17(5)), as the headline expense figure does, so the
        // categories add up to that figure to the rupee.
        $byCategory = (clone $expensesInPeriod)
            ->select('category', DB::raw('SUM(amount + CASE WHEN itc_eligible = 0 THEN COALESCE(gst_amount, 0) ELSE 0 END) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) use ($expense) {
                $cfg = config('expense_categories.' . $row->category, ['label' => ucfirst($row->category), 'color' => '#6b7280']);
                return [
                    'category' => $row->category,
                    'label' => $cfg['label'],
                    'color' => $cfg['color'],
                    'total' => (float) $row->total,
                    'count' => $row->count,
                    'share' => $expense['taxable'] > 0 ? (float) $row->total / $expense['taxable'] * 100 : 0,
                ];
            });

        // ── Top 10 expenses ──
        $topExpenses = (clone $expensesInPeriod)
            ->orderByDesc('amount')
            ->limit(10)
            ->get();

        return view('finance.index', compact(
            'company', 'periodStart', 'periodEnd', 'periodLabel', 'periodKey', 'view',
            'revenue', 'expense', 'netProfit', 'margin', 'cashInHand', 'gstPayable', 'stock',
            'trend', 'byCategory', 'topExpenses'
        ));
    }

    public function expenses(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel, $periodKey] = $this->resolvePeriod($request);

        $base = $this->filteredExpensesQuery($company, $request, $periodStart, $periodEnd);

        $expenses = (clone $base)
            ->with('purchaseBill:id,paid_amount')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Aggregates over the same filtered set (not paginated — full period totals)
        $totals = (clone $base)
            ->selectRaw('SUM(amount) as taxable, SUM(gst_amount) as gst, SUM(CASE WHEN itc_eligible = 1 THEN COALESCE(gst_amount, 0) ELSE 0 END) as itc, COUNT(*) as cnt')
            ->first();

        $byCategory = (clone $base)
            ->selectRaw('category, SUM(amount) as taxable, SUM(gst_amount) as gst, COUNT(*) as cnt')
            ->groupBy('category')
            ->orderByDesc('taxable')
            ->get()
            ->map(function ($r) {
                $cfg = config('expense_categories.' . $r->category, ['label' => ucfirst($r->category), 'color' => '#6b7280']);
                return [
                    'category' => $r->category,
                    'label' => $cfg['label'],
                    'color' => $cfg['color'],
                    'taxable' => (float) $r->taxable,
                    'gst' => (float) $r->gst,
                    'count' => (int) $r->cnt,
                ];
            });

        $summary = [
            'taxable' => (float) ($totals->taxable ?? 0),
            'gst' => (float) ($totals->gst ?? 0),
            // GST on entries marked ITC eligible: what can be claimed back.
            'itc_claimable' => round((float) ($totals->itc ?? 0), 2),
            'count' => (int) ($totals->cnt ?? 0),
        ];
        $summary['cash_out'] = $summary['taxable'] + $summary['gst'];

        return view('finance.expenses', compact(
            'company', 'expenses', 'periodStart', 'periodEnd', 'periodLabel', 'periodKey',
            'summary', 'byCategory'
        ));
    }

    public function expensesPdf(Request $request): Response
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel, $periodKey] = $this->resolvePeriod($request);

        $rows = $this->filteredExpensesQuery($company, $request, $periodStart, $periodEnd)
            ->orderBy('entry_date')->orderBy('id')->get();

        $byCategory = $rows->groupBy('category')->map(function ($items, $cat) {
            $cfg = config('expense_categories.' . $cat, ['label' => ucfirst($cat)]);
            return [
                'label' => $cfg['label'],
                'taxable' => (float) $items->sum('amount'),
                'gst' => (float) $items->sum('gst_amount'),
                'count' => $items->count(),
            ];
        })->sortByDesc('taxable')->values();

        $summary = [
            'taxable' => (float) $rows->sum('amount'),
            'gst' => (float) $rows->sum('gst_amount'),
            'count' => $rows->count(),
        ];
        $summary['cash_out'] = $summary['taxable'] + $summary['gst'];
        $summaryWords = NumberToWords::indianRupees($summary['cash_out']);

        $filters = [
            'category' => $request->query('category'),
            'search' => $request->query('search'),
        ];

        $pdf = Pdf::loadView('finance.expenses-report', compact(
            'company', 'rows', 'byCategory', 'summary', 'summaryWords',
            'periodStart', 'periodEnd', 'periodLabel', 'filters'
        ))->setPaper('a4', 'portrait');

        $filename = 'expenses-' . $periodStart->format('Ymd') . '-' . $periodEnd->format('Ymd') . '.pdf';
        return $pdf->download($filename);
    }

    public function expensesCsv(Request $request): StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel] = $this->resolvePeriod($request);

        $rows = $this->filteredExpensesQuery($company, $request, $periodStart, $periodEnd)
            ->orderBy('entry_date')->orderBy('id')->get();

        $filename = 'expenses-' . $periodStart->format('Ymd') . '-' . $periodEnd->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows, $company, $periodLabel, $periodStart, $periodEnd) {
            $out = fopen('php://output', 'w');
            // BOM so Excel opens UTF-8 cleanly with ₹ etc
            fwrite($out, "\xEF\xBB\xBF");

            // Header rows for CA — company + period context first
            csv_put($out, ["Expense Statement"]);
            csv_put($out, ["Company", $company->name . ($company->gstin ? ' (GSTIN: ' . $company->gstin . ')' : '')]);
            csv_put($out, ["Period", $periodLabel . ' [' . $periodStart->format('d-M-Y') . ' to ' . $periodEnd->format('d-M-Y') . ']']);
            csv_put($out, ["Generated on", now()->format('d-M-Y H:i')]);
            csv_put($out, []);

            // Column headers
            csv_put($out, [
                'S.No.', 'Date', 'Category', 'Vendor / Paid To', 'Description',
                'Taxable (Rs.)', 'GST/ITC (Rs.)', 'Total (Rs.)', 'Payment Mode', 'Reference', 'Notes',
            ]);

            $i = 0; $totalTaxable = 0; $totalGst = 0;
            foreach ($rows as $e) {
                $i++;
                $taxable = (float) $e->amount;
                $gst = (float) $e->gst_amount;
                $totalTaxable += $taxable;
                $totalGst += $gst;
                csv_put($out, [
                    $i,
                    $e->entry_date->format('d-M-Y'),
                    config('expense_categories.' . $e->category . '.label', ucfirst($e->category)),
                    $e->vendor_name,
                    $e->description,
                    number_format($taxable, 2, '.', ''),
                    number_format($gst, 2, '.', ''),
                    number_format($taxable + $gst, 2, '.', ''),
                    strtoupper((string) $e->payment_method),
                    $e->reference_number,
                    str_replace(["\r", "\n"], ' ', (string) $e->notes),
                ]);
            }

            // Totals row
            csv_put($out, []);
            csv_put($out, [
                '', '', '', '', 'TOTAL',
                number_format($totalTaxable, 2, '.', ''),
                number_format($totalGst, 2, '.', ''),
                number_format($totalTaxable + $totalGst, 2, '.', ''),
                '', '', '',
            ]);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Receivables aging report
    |--------------------------------------------------------------------------
    | The single most-asked weekly question for every Indian SME owner:
    | "Who owes me what, and how old is the debt?"
    |
    | Buckets follow Indian accounting convention:
    |   - Current (not yet due, or due ≤ 30 days)
    |   - 31–60 days past due
    |   - 61–90 days past due
    |   - 91+ days past due (write-off candidates / recovery)
    |
    | The base date for "days overdue" is the invoice's due_date if set;
    | otherwise we fall back to invoice_date so we never miss an open balance.
    */

    public function aging(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        $today = now()->startOfDay();

        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid'])
            ->where('balance', '>', 0)
            ->with('customer')
            ->orderBy('due_date')
            ->get();

        $rows = $this->bucketAging($invoices, $today);

        // Aggregate per customer for the headline view (one row per customer)
        $byCustomer = $rows->groupBy('customer_id')->map(function ($group, $custId) use ($today) {
            $first = $group->first();
            return [
                'customer_id' => $custId,
                'name' => $first['customer_name'],
                'gstin' => $first['customer_gstin'],
                'invoice_count' => $group->count(),
                'oldest_days' => $group->max('days_overdue'),
                'total' => round($group->sum('balance'), 2),
                'current' => round($group->where('bucket', 'current')->sum('balance'), 2),
                'b30_60' => round($group->where('bucket', '30-60')->sum('balance'), 2),
                'b60_90' => round($group->where('bucket', '60-90')->sum('balance'), 2),
                'b90_plus' => round($group->where('bucket', '90+')->sum('balance'), 2),
            ];
        })->sortByDesc('total')->values();

        $summary = [
            'customers'   => $byCustomer->count(),
            'invoices'    => $rows->count(),
            'total'       => round($rows->sum('balance'), 2),
            'current'     => round($rows->where('bucket', 'current')->sum('balance'), 2),
            'b30_60'      => round($rows->where('bucket', '30-60')->sum('balance'), 2),
            'b60_90'      => round($rows->where('bucket', '60-90')->sum('balance'), 2),
            'b90_plus'    => round($rows->where('bucket', '90+')->sum('balance'), 2),
        ];

        return view('finance.aging', compact('company', 'rows', 'byCustomer', 'summary', 'today'));
    }

    public function agingPdf(Request $request): Response
    {
        $company = $request->user()->ensureCompany();
        $today = now()->startOfDay();

        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid'])
            ->where('balance', '>', 0)
            ->with('customer')
            ->orderBy('due_date')->get();

        $rows = $this->bucketAging($invoices, $today);
        $byCustomer = $rows->groupBy('customer_id')->map(function ($group, $custId) {
            $first = $group->first();
            return [
                'name' => $first['customer_name'],
                'gstin' => $first['customer_gstin'],
                'invoice_count' => $group->count(),
                'oldest_days' => $group->max('days_overdue'),
                'total' => round($group->sum('balance'), 2),
                'current' => round($group->where('bucket', 'current')->sum('balance'), 2),
                'b30_60' => round($group->where('bucket', '30-60')->sum('balance'), 2),
                'b60_90' => round($group->where('bucket', '60-90')->sum('balance'), 2),
                'b90_plus' => round($group->where('bucket', '90+')->sum('balance'), 2),
            ];
        })->sortByDesc('total')->values();

        $summary = [
            'customers'   => $byCustomer->count(),
            'invoices'    => $rows->count(),
            'total'       => round($rows->sum('balance'), 2),
            'current'     => round($rows->where('bucket', 'current')->sum('balance'), 2),
            'b30_60'      => round($rows->where('bucket', '30-60')->sum('balance'), 2),
            'b60_90'      => round($rows->where('bucket', '60-90')->sum('balance'), 2),
            'b90_plus'    => round($rows->where('bucket', '90+')->sum('balance'), 2),
        ];

        $pdf = Pdf::loadView('finance.aging-pdf', compact('company', 'rows', 'byCustomer', 'summary', 'today'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('receivables-aging-' . $today->format('Ymd') . '.pdf');
    }

    /**
     * The P&L statement for the period on screen, as a PDF (?inline=1 to
     * print) or CSV. The same figures as the screen (ProfitAndLoss).
     */
    public function pnlPdf(Request $request): Response
    {
        $data = $this->pnlStatement($request);
        $pdf = Pdf::loadView('finance.pnl-pdf', $data)->setPaper('a4');
        $name = 'profit-and-loss-' . $data['periodStart']->format('Ymd') . '-' . $data['periodEnd']->format('Ymd') . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    public function pnlCsv(Request $request): StreamedResponse
    {
        $d = $this->pnlStatement($request);
        $name = 'profit-and-loss-' . $d['periodStart']->format('Ymd') . '-' . $d['periodEnd']->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($d) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $m = fn ($v) => number_format((float) $v, 2, '.', '');
            csv_put($out, ['Profit and loss']);
            csv_put($out, ['Business', $d['company']->name . ($d['company']->gstin ? ' (GSTIN ' . $d['company']->gstin . ')' : '')]);
            csv_put($out, ['Period', $d['periodStart']->format('d-m-Y') . ' to ' . $d['periodEnd']->format('d-m-Y')]);
            csv_put($out, []);
            csv_put($out, ['Particulars', 'Amount (Rs.)']);
            csv_put($out, ['Sales (taxable value, net of credit notes)', $m($d['revenue']['taxable'])]);
            csv_put($out, ['Opening stock', $m($d['stock']['opening'])]);
            if ((float) $d['stock']['added'] > 0) {
                csv_put($out, ['Stock added by a count', $m($d['stock']['added'])]);
            }
            foreach ($d['byCategory'] as $c) {
                csv_put($out, ['Expense: ' . $c['label'], $m($c['total'])]);
            }
            csv_put($out, ['Total expenses', $m($d['expense']['taxable'])]);
            csv_put($out, ['Closing stock', $m($d['stock']['closing'])]);
            csv_put($out, [$d['netProfit'] >= 0 ? 'Net profit' : 'Net loss', $m($d['netProfit'])]);
            csv_put($out, ['Margin (%)', number_format((float) $d['margin'], 2, '.', '')]);
            csv_put($out, []);
            csv_put($out, ['GST collected on sales', $m($d['revenue']['gst_collected'])]);
            if (abs((float) $d['revenue']['gst_on_advances']) >= 0.01) {
                csv_put($out, ['GST on advances received (less adjusted and refunded)', $m($d['revenue']['gst_on_advances'])]);
            }
            csv_put($out, ['Input tax credit on purchases and expenses', $m($d['expense']['gst_itc'])]);
            csv_put($out, ['Net GST (before set-off)', $m($d['gstPayable'])]);
            csv_put($out, []);
            csv_put($out, ['Money received (receipts, advances and old dues, after TDS)', $m($d['revenue']['cash_in'])]);
            csv_put($out, ['Money paid out', $m($d['expense']['cash_out'])]);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function pnlStatement(Request $request): array
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel] = $this->resolvePeriod($request);
        $pnl = app(\App\Services\ProfitAndLoss::class)->summary($company, $periodStart, $periodEnd);
        $byCategory = $company->expenses()->whereBetween('entry_date', [$periodStart, $periodEnd])
            ->select('category', DB::raw('SUM(amount + CASE WHEN itc_eligible = 0 THEN COALESCE(gst_amount, 0) ELSE 0 END) as total'))
            ->groupBy('category')->orderByDesc('total')->get()
            ->map(fn ($row) => [
                'label' => config('expense_categories.' . $row->category . '.label', ucfirst((string) $row->category)),
                'total' => (float) $row->total,
            ]);

        return $pnl + compact('company', 'periodStart', 'periodEnd', 'periodLabel', 'byCategory');
    }

    public function agingCsv(Request $request): StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        $today = now()->startOfDay();

        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid'])
            ->where('balance', '>', 0)
            ->with('customer')
            ->orderBy('due_date')->get();

        $rows = $this->bucketAging($invoices, $today);
        $filename = 'receivables-aging-' . $today->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows, $company, $today) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            csv_put($out, ["Receivables Aging Report"]);
            csv_put($out, ["Company", $company->name . ($company->gstin ? ' (GSTIN: ' . $company->gstin . ')' : '')]);
            csv_put($out, ["As on", $today->format('d-M-Y')]);
            csv_put($out, []);
            csv_put($out, [
                'S.No.', 'Customer', 'Customer GSTIN', 'Invoice No.', 'Invoice Date',
                'Due Date', 'Days Overdue', 'Bucket', 'Grand Total (Rs.)', 'Paid (Rs.)', 'Credit Notes (Rs.)', 'Balance (Rs.)',
            ]);
            $i = 0;
            foreach ($rows as $r) {
                $i++;
                csv_put($out, [
                    $i,
                    $r['customer_name'],
                    $r['customer_gstin'],
                    $r['invoice_number'],
                    $r['invoice_date']?->format('d-M-Y'),
                    $r['due_date']?->format('d-M-Y'),
                    $r['days_overdue'],
                    $r['bucket'],
                    number_format((float) $r['grand_total'], 2, '.', ''),
                    number_format((float) $r['paid_amount'], 2, '.', ''),
                    // Grand total - paid - credit notes = balance, so the row adds up.
                    number_format((float) $r['credited_amount'], 2, '.', ''),
                    number_format((float) $r['balance'], 2, '.', ''),
                ]);
            }
            csv_put($out, []);
            csv_put($out, ['', '', '', '', '', '', '', 'TOTAL', '', '', '', number_format((float) $rows->sum('balance'), 2, '.', '')]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Compute days overdue + bucket for each open invoice. Shared by the
     * view, PDF and CSV endpoints — single source of bucket truth.
     */
    private function bucketAging($invoices, Carbon $today)
    {
        return $invoices->map(function ($inv) use ($today) {
            $base = $inv->due_date ?? $inv->invoice_date ?? $today;
            $days = (int) max(0, $today->diffInDays($base, false) * -1);
            // Bucket the same way Tally and Zoho Books do — "current" includes
            // not-yet-due and ≤30 days overdue; sub-₹5cr owners think in "this month vs older"
            if ($days <= 30) {
                $bucket = 'current';
            } elseif ($days <= 60) {
                $bucket = '30-60';
            } elseif ($days <= 90) {
                $bucket = '60-90';
            } else {
                $bucket = '90+';
            }
            return [
                'invoice_id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'invoice_date' => $inv->invoice_date,
                'due_date' => $inv->due_date,
                'customer_id' => $inv->customer_id,
                'customer_name' => $inv->customer?->name ?? '—',
                'customer_gstin' => $inv->customer?->gstin,
                'grand_total' => (float) $inv->grand_total,
                'paid_amount' => (float) $inv->paid_amount,
                'credited_amount' => (float) $inv->credited_amount,
                'balance' => (float) $inv->balance,
                'days_overdue' => $days,
                'bucket' => $bucket,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | GSTR-3B summary report
    |--------------------------------------------------------------------------
    | Self-declaration return that every GST-registered taxpayer files monthly
    | (or quarterly under QRMP). We compute the figures for the most-used
    | sections from the data already in the books:
    |
    |   Section 3.1(a) — Outward taxable supplies (other than zero/nil/exempt)
    |   Section 3.1(d) — Inward supplies liable to reverse charge
    |   Section 4(A)(5) — ITC available (from purchase invoices + cash memos)
    |   Section 6.1     — Net tax payable
    |
    | This is a HELPER, not a filing tool — the user (or their CA) cross-checks
    | the figures against GSTR-1 and ITC ledgers before filing.
    */

    /**
     * GSTR-1 for a month (or QRMP quarter): the table-wise summary on screen,
     * and the offline-tool Excel workbook. Same build as GSTR-3B 3.1, so the
     * two returns agree to the paisa.
     */
    public function gstr1(Request $request): View|RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = \App\Support\ReturnPeriod::fromRequest($request);
        if ($company->composition_dealer) {
            return $this->compositionRedirect($period);
        }
        $data = app(\App\Services\Gstr1Builder::class)->build($company, $period->start, $period->end);
        $iffMonths = $this->iffFiled($company, $period);

        return view('finance.gstr1', $data + [
            'company' => $company,
            'period' => $period,
            'dueDate' => $period->gstr1Due(),
            'iffMonths' => $iffMonths,
            'iffValue' => $period->quarterly ? null : $this->iffValue($data),
        ]);
    }

    public function gstr1Xlsx(Request $request): StreamedResponse|RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $period = \App\Support\ReturnPeriod::fromRequest($request);
        if ($company->composition_dealer) {
            return redirect()->route('finance.returns', $period->query())
                ->with('error', 'A composition dealer files CMP-08 and GSTR-4, not GSTR-1.');
        }
        $data = $this->gstr1ForFile($company, $period, $request->boolean('iff'));

        return app(\App\Services\Gstr1Workbook::class)->download($company, $period, $data);
    }

    /**
     * GSTR-1 as the JSON the GST portal takes under Prepare Offline > Upload.
     * With ?iff=1 (a month, for a QRMP filer) it is the IFF file: B2B
     * invoices and their credit notes only, as IFF takes nothing else.
     */
    public function gstr1Json(Request $request)
    {
        $company = $request->user()->ensureCompany();
        $period = \App\Support\ReturnPeriod::fromRequest($request);
        $iff = $request->boolean('iff') && ! $period->quarterly;
        if (! $company->gstin) {
            return redirect()->route('finance.gstr1', $period->query())
                ->with('error', 'GSTIN is not set. Add it in Company settings to download the GSTR-1 file.');
        }
        if ($company->composition_dealer) {
            return redirect()->route('finance.returns', $period->query())
                ->with('error', 'A composition dealer files CMP-08 and GSTR-4, not GSTR-1.');
        }
        $data = $this->gstr1ForFile($company, $period, $iff);
        $json = app(\App\Services\Gstr1Json::class)->build($company, $period, $data);

        return response()->streamDownload(function () use ($json) {
            echo json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        }, ($iff ? 'IFF_' : 'GSTR1_') . strtoupper($company->gstin) . '_' . $period->end->format('mY') . '.json', ['Content-Type' => 'application/json']);
    }

    /**
     * The GSTR-1 build that goes into a file. IFF carries B2B and CDNR only.
     * A quarterly return leaves out the B2B invoices and notes of the months
     * already filed through IFF: the portal has them, and a second copy is
     * rejected as a duplicate.
     */
    private function gstr1ForFile($company, \App\Support\ReturnPeriod $period, bool $iff): array
    {
        $data = app(\App\Services\Gstr1Builder::class)->build($company, $period->start, $period->end);
        if ($iff && ! $period->quarterly) {
            foreach (['b2cl', 'b2cs', 'cdnur', 'exp', 'exemp', 'hsn', 'docs', 'at', 'atadj'] as $key) {
                $data[$key] = [];
            }

            return $data;
        }
        $months = $this->iffFiled($company, $period);
        if ($months) {
            // A document issued after that IFF was filed is not on the portal yet:
            // it stays in the file (see Gstr1LateDocuments).
            $late = $data['late']['late_numbers'] ?? [];
            $inIff = fn (array $r) => isset($r['date']) && in_array($r['date']->format('Y-m'), $months, true)
                && ! in_array((string) ($r['number'] ?? ''), $late, true);
            $data['b2b'] = array_values(array_filter($data['b2b'], fn ($r) => ! $inIff($r)));
            $data['cdnr'] = array_values(array_filter($data['cdnr'], fn ($r) => ! $inIff($r)));
        }

        return $data;
    }

    /** Months of a QRMP quarter (Y-m) whose IFF is marked filed. */
    private function iffFiled($company, \App\Support\ReturnPeriod $period): array
    {
        if (! $period->quarterly) {
            return [];
        }

        return \App\Models\GstReturnFiling::where('company_id', $company->id)->where('return_type', 'iff')
            ->whereBetween('period_start', [$period->start->toDateString(), $period->end->toDateString()])
            ->get()->map(fn ($f) => $f->period_start->format('Y-m'))->all();
    }

    /** Value of the B2B invoices of a month, for IFF's ₹50 lakh limit. */
    private function iffValue(array $data): float
    {
        $values = [];
        foreach ($data['b2b'] as $r) {
            $values[$r['number']] = (float) $r['value'];
        }

        return round(array_sum($values), 2);
    }

    public function gstr3b(Request $request): View|RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel, $period] = $this->resolveGstr3bPeriod($request);
        if ($company->composition_dealer) {
            return $this->compositionRedirect($period);
        }

        $data = $this->buildGstr3b($company, $periodStart, $periodEnd);

        // Which credit paid which tax (Table 6.1): the builder's own set-off,
        // so the totals are the ones on screen (net ITC after Rule 37).
        $setOffMatrix = $data['set_off_matrix'];

        return view('finance.gstr3b', array_merge($data, [
            'setOffMatrix' => $setOffMatrix,
            'company' => $company,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'periodLabel' => $periodLabel,
            'period' => $period,
            'dueDate' => $period->gstr3bDue($company->state?->gst_code),
        ]));
    }

    public function gstr3bPdf(Request $request): Response
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel, $period] = $this->resolveGstr3bPeriod($request);

        $data = $this->buildGstr3b($company, $periodStart, $periodEnd);

        $pdf = Pdf::loadView('finance.gstr3b-pdf', array_merge($data, [
            'company' => $company,
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'periodLabel' => $periodLabel,
            'dueDate' => $period->gstr3bDue($company->state?->gst_code),
        ]))->setPaper('a4', 'portrait');

        return $pdf->download('gstr3b-' . $periodStart->format('Ym') . ($period->quarterly ? '-q' : '') . '.pdf');
    }

    public function gstr3bCsv(Request $request): StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        [$periodStart, $periodEnd, $periodLabel] = $this->resolveGstr3bPeriod($request);

        $data = $this->buildGstr3b($company, $periodStart, $periodEnd);
        $filename = 'gstr3b-' . $periodStart->format('Ym') . (str_contains($periodLabel, '(Q') ? '-q' : '') . '.csv';

        return response()->streamDownload(function () use ($data, $company, $periodLabel, $periodStart, $periodEnd) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            csv_put($out, ["GSTR-3B Summary (computed from books)"]);
            csv_put($out, ["Company", $company->name . ($company->gstin ? ' (GSTIN: ' . $company->gstin . ')' : '')]);
            csv_put($out, ["Period", $periodLabel . ' [' . $periodStart->format('d-M-Y') . ' to ' . $periodEnd->format('d-M-Y') . ']']);
            csv_put($out, ["Generated on", now()->format('d-M-Y H:i')]);
            csv_put($out, []);

            $n = fn ($v) => number_format((float) $v, 2, '.', '');
            $heads = fn (string $label, array $h) => [$label, $n($h['igst']), $n($h['cgst']), $n($h['sgst'])];

            // 3.1 — Outward + reverse-charge supplies
            csv_put($out, ['Table 3.1: Outward supplies and inward supplies liable to reverse charge']);
            csv_put($out, ['Nature of supplies', 'Taxable value (Rs.)', 'IGST (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'Cess (Rs.)']);
            $a = $data['outward'];
            $d = $data['rcm_inward'];
            csv_put($out, ['(a) Outward taxable supplies (other than zero rated, nil rated and exempted)',
                $n($a['taxable']), $n($a['igst']), $n($a['cgst']), $n($a['sgst']), $n($data['outward_cess'] ?? 0)]);
            csv_put($out, ['(b) Outward taxable supplies (zero rated)', $n($data['outward_zero']['taxable']), $n($data['outward_zero']['igst']), '0.00', '0.00', $n($data['outward_zero_cess'] ?? 0)]);
            csv_put($out, ['(c) Other outward supplies (Nil rated, exempted)', $n($data['outward_nil']), '', '', '', '']);
            csv_put($out, ['(d) Inward supplies (liable to reverse charge)',
                $n($d['taxable']), $n($d['igst']), $n($d['cgst']), $n($d['sgst']), '0.00']);
            csv_put($out, ['(e) Non-GST outward supplies', $n($data['outward_non_gst'] ?? 0), '', '', '', '']);
            csv_put($out, []);

            // 4 — ITC
            csv_put($out, ['Table 4: Eligible ITC']);
            csv_put($out, ['Details', 'IGST (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'Cess (Rs.)']);
            foreach (['(A)(1) Import of goods' => 'itc_import_goods', '(A)(2) Import of services' => 'itc_import_services'] as $label => $key) {
                if (array_sum($data[$key] ?? []) != 0) {
                    csv_put($out, [...$heads($label, $data[$key]), '0.00']);
                }
            }
            csv_put($out, [...$heads('(A)(3) Inward supplies liable to reverse charge', $data['itc_rcm']), '0.00']);
            if (array_sum($data['itc_isd'] ?? []) != 0) {
                csv_put($out, [...$heads('(A)(4) Inward supplies from ISD', $data['itc_isd']), '0.00']);
            }
            csv_put($out, [...$heads('(A)(5) All other ITC', $data['itc_other']), '0.00']);
            if (($data['itc_reclaimed']['total'] ?? 0) > 0) {
                csv_put($out, [...$heads('of which re-claimed under Rule 37 (supplier paid after 180 days)', $data['itc_reclaimed']), '0.00']);
            }
            if (($data['itc_reversed_rule42']['total'] ?? 0) > 0) {
                csv_put($out, [...$heads('(B)(1) ITC reversed: Rules 42 and 43 (credit used for exempt supplies)', $data['itc_reversed_rule42']), '0.00']);
            }
            csv_put($out, [...$heads('(B)(2) ITC reversed: Rule 37 (supplier not paid within 180 days)', $data['itc_reversed']), '0.00']);
            if (($data['itc_reversed_notes']['total'] ?? 0) > 0) {
                csv_put($out, [...$heads("(B)(2) ITC reversed: suppliers' credit notes above the month's other credit", $data['itc_reversed_notes']), '0.00']);
            }
            csv_put($out, [...$heads('(C) Net ITC available (A – B)', $data['itc']), '0.00']);
            if (($data['itc_time_barred']['total'] ?? 0) > 0) {
                csv_put($out, [...$heads('Time-barred (s.16(4)), not claimed', $data['itc_time_barred']), '0.00']);
            }
            csv_put($out, []);

            // 6.1 — Payment of tax
            csv_put($out, ['Table 6.1: Payment of tax']);
            csv_put($out, ['Description', 'IGST (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)']);
            csv_put($out, $heads('Tax on outward supplies [3.1(a) + (b)]', $data['liability']));
            if (array_sum($data['negative_carry_in']) < 0) {
                csv_put($out, $heads('Negative liability from earlier periods', $data['negative_carry_in']));
            }
            // A reversal larger than the credit leaves 4(C) below nil in a head:
            // that part is tax to pay (the portal adds it in Table 6.1).
            $itcBelowNil = array_map(fn ($v) => max(0.0, -(float) $v), array_intersect_key($data['itc'], array_flip(['igst', 'cgst', 'sgst'])));
            if (array_sum($itcBelowNil) > 0) {
                csv_put($out, $heads('Add: net ITC below nil [4(C)]', $itcBelowNil));
            }
            if (($data['itc_carry_in']['total'] ?? 0) > 0) {
                csv_put($out, $heads('ITC brought forward from earlier periods', $data['itc_carry_in']));
            }
            csv_put($out, $heads('Paid through ITC (s.49(5) / Rule 88A order)', $data['itc_used']));
            csv_put($out, $heads('Reverse charge on inward supplies [3.1(d)] - cash only', $d));
            csv_put($out, $heads('Net cash payable', $data['netCash']));
            csv_put($out, ['Total cash to deposit', $n($data['netCash']['total'])]);
            csv_put($out, $heads('ITC carried forward to next period', $data['itc_carried']));
            if (array_sum($data['negative_carry_out']) < 0) {
                csv_put($out, $heads('Negative liability carried to next period', $data['negative_carry_out']));
            }
            csv_put($out, []);

            $g2b = $data['itc_2b'] ?? null;
            if ($g2b && ! $g2b['not_uploaded']) {
                csv_put($out, ['GSTR-2B confirms', $n($g2b['confirmed']['total'])]);
                if ((float) $g2b['not_in_2b']['total'] > 0) {
                    csv_put($out, ['Not in GSTR-2B yet (hold, Section 16(2)(aa))', $n($g2b['not_in_2b']['total'])]);
                    csv_put($out, ['Cash to deposit claiming only confirmed ITC', $n($g2b['cash_if_2b_only']['total'])]);
                }
                if ((float) $g2b['unchecked']['total'] > 0) {
                    csv_put($out, ['Expenses and cash memos not matched to GSTR-2B', $n($g2b['unchecked']['total'])]);
                }
            } else {
                csv_put($out, ['GSTR-2B', 'Not uploaded for this period. Match Table 4 with GSTR-2B before filing (Section 16(2)(aa)).']);
            }
            if ((float) ($data['itc_no_gstin'] ?? 0) > 0) {
                csv_put($out, ['ITC on bills without a supplier GSTIN', $n($data['itc_no_gstin'])]);
            }
            csv_put($out, []);
            csv_put($out, ['Note', 'Computed from your books. Check it against GSTR-1 and GSTR-2B before filing on the GST portal.']);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A composition dealer files CMP-08 and GSTR-4, not GSTR-1 or GSTR-3B,
     * and takes no input tax credit (Section 10(4)): send it to the filing
     * centre, which shows its own returns.
     */
    private function compositionRedirect(\App\Support\ReturnPeriod $period): RedirectResponse
    {
        return redirect()->route('finance.returns', $period->query())
            ->with('status', 'You are on the composition scheme, so you file CMP-08 every quarter and GSTR-4 every year, not GSTR-1 or GSTR-3B.');
    }

    /** The GSTR-3B figures for a period - see App\Services\Gstr3bBuilder. */
    private function buildGstr3b($company, Carbon $from, Carbon $to): array
    {
        return app(\App\Services\Gstr3bBuilder::class)->build($company, $from, $to);
    }

    /**
     * GSTR-3B is filed for a calendar month. We default to the previous month
     * (since the current month isn't yet closed for filing on the 20th).
     */
    /** [start, end, label, ReturnPeriod] - a month, or a QRMP quarter. */
    private function resolveGstr3bPeriod(Request $request): array
    {
        $period = \App\Support\ReturnPeriod::fromRequest($request);

        return [$period->start, $period->end, $period->label(), $period];
    }

    /**
     * Build the filtered expenses query (period + category + free-text search)
     * shared by the index, PDF and CSV endpoints.
     */
    private function filteredExpensesQuery($company, Request $request, Carbon $from, Carbon $to)
    {
        return $company->expenses()
            ->whereBetween('entry_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->category, fn ($q, $c) => $q->where('category', $c))
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('description', $s)
                    ->orWhereLiteralLike('vendor_name', $s)
                    ->orWhereLiteralLike('reference_number', $s);
            }));
    }

    public function createExpense(Request $request): View
    {
        // Prefilled when coming from a bank statement line ("Add as expense").
        $expense = new Expense([
            'entry_date' => $request->date('entry_date')?->toDateString() ?? now()->toDateString(),
            'payment_method' => 'bank',
            'amount' => $request->filled('amount') ? round((float) $request->query('amount'), 2) : null,
            'description' => mb_substr((string) $request->query('description', ''), 0, 255) ?: null,
            'reference_number' => mb_substr((string) $request->query('reference', ''), 0, 50) ?: null,
        ]);
        return view('finance.entry-form', compact('expense'));
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->validated($request);

        if ($company->isBooksLockedOn($data['entry_date'])) {
            return redirect()->back()->withInput()
                ->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the expense after that.");
        }

        $expense = $company->expenses()->create(array_merge($data, ['user_id' => $user->id]));

        AuditLog::record('expense.created',
            "Expense ₹" . inr($expense->amount) . " · " . ($expense->vendor_name ?: $expense->description),
            $expense
        );

        return redirect()->route('finance.expenses')
            ->with('status', "Expense of ₹" . inr($expense->amount) . " added.");
    }

    public function editExpense(Request $request, Expense $expense): View|RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        if ($source = $this->mirroredSource($expense, 'edit')) {
            return $source;
        }
        return view('finance.entry-form', compact('expense'));
    }

    /**
     * "Duplicate": the new-expense form filled in from an existing entry and
     * dated today. Nothing is saved until the user saves the form. Entries
     * written by a purchase invoice or cash memo are copied from there.
     */
    public function duplicateExpense(Request $request, Expense $expense): View|RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        if ($source = $this->mirroredSource($expense, 'edit')) {
            return $source;
        }
        $duplicateOf = $expense;
        $expense = new Expense($expense->only([
            'category', 'vendor_name', 'description', 'amount', 'gst_amount',
            'is_interstate', 'itc_eligible', 'payment_method', 'notes',
        ]) + ['entry_date' => now()->toDateString()]);

        return view('finance.entry-form', compact('expense', 'duplicateOf'));
    }

    /**
     * An expense row written by a cash memo or a purchase invoice is a mirror
     * of that document: changing it alone would put the P&L, the document and
     * GSTR-3B out of step (deleting a bill's row dropped the cost but kept the
     * input credit). Send the user to the document instead.
     */
    private function mirroredSource(Expense $expense, string $action): ?RedirectResponse
    {
        if ($expense->purchase_bill_id) {
            return redirect()->route($action === 'edit' ? 'purchases.edit' : 'purchases.show', $expense->purchase_bill_id)
                ->with('error', 'This entry comes from a purchase invoice. ' . ($action === 'delete' ? 'Delete' : 'Change') . ' the purchase invoice instead.');
        }
        if ($expense->cash_memo_id) {
            return redirect()->route($action === 'edit' ? 'finance.cash-memos.edit' : 'finance.cash-memos.show', $expense->cash_memo_id)
                ->with('error', 'This entry comes from a cash memo. ' . ($action === 'delete' ? 'Delete' : 'Change') . ' the cash memo instead.');
        }

        return null;
    }

    public function updateExpense(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        if ($source = $this->mirroredSource($expense, 'edit')) {
            return $source;
        }
        $company = $expense->company;
        if ($company->isBooksLockedOn($expense->entry_date)) {
            return redirect()->back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This expense cannot be edited.");
        }

        $data = $this->validated($request);
        if ($company->isBooksLockedOn($data['entry_date'])) {
            return redirect()->back()->withInput()
                ->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. Choose a later date for this expense.");
        }

        $before = $expense->only(['amount', 'gst_amount', 'category', 'vendor_name', 'description', 'entry_date']);
        $expense->update($data);
        AuditLog::record('expense.updated',
            "Expense #{$expense->id} updated · ₹" . inr($expense->amount),
            $expense,
            ['before' => $before, 'after' => $expense->only(['amount', 'gst_amount', 'category', 'vendor_name', 'description', 'entry_date'])]
        );
        return redirect()->route('finance.expenses')->with('status', 'Expense updated.');
    }

    public function destroyExpense(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        if ($source = $this->mirroredSource($expense, 'delete')) {
            return $source;
        }
        $company = $expense->company;
        if ($company->isBooksLockedOn($expense->entry_date)) {
            return redirect()->back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This expense cannot be deleted.");
        }
        AuditLog::record('expense.deleted',
            "Expense #{$expense->id} deleted · ₹" . inr($expense->amount) . " · " . ($expense->vendor_name ?: $expense->description),
            $expense,
            $expense->toArray()
        );
        $expense->delete();

        return redirect()->route('finance.expenses')->with('status', 'Expense deleted.');
    }

    /**
     * Single-expense voucher PDF.
     *
     * - If the expense was created via a Cash Memo, redirect to the memo's PDF
     *   (the memo IS the canonical voucher).
     * - If it mirrors a purchase invoice, redirect to that invoice: what was
     *   paid, when and how is on its page. A voucher printed "Total Cash Out"
     *   with a payment mode for a bill that may be unpaid, and for a
     *   reverse-charge bill counted the tax as paid to the vendor.
     * - Otherwise generate an "Expense Voucher" PDF on the fly.
     * - ?inline=1 streams to browser (View). Otherwise forces download.
     */
    public function expensePdf(Request $request, Expense $expense): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($expense->user_id === $request->user()->id, 403);

        if ($expense->cash_memo_id) {
            return redirect()->route('finance.cash-memos.pdf', $expense->cash_memo_id);
        }
        if ($expense->purchase_bill_id) {
            return redirect()->route('purchases.show', $expense->purchase_bill_id);
        }

        $expense->load('company.state');
        $amountInWords = NumberToWords::indianRupees(
            (float) $expense->amount + (float) $expense->gst_amount
        );

        $pdf = Pdf::loadView('finance.expense-voucher', compact('expense', 'amountInWords'))
            ->setPaper('a4', 'portrait');

        $filename = 'expense-voucher-' . $expense->id . '-' . $expense->entry_date->format('Ymd') . '.pdf';

        return $request->boolean('inline')
            ? $pdf->stream($filename)
            : $pdf->download($filename);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'category' => ['required', 'string', 'in:' . implode(',', array_keys(config('expense_categories')))],
            'vendor_name' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'gst_amount' => ['nullable', 'numeric', 'min:0'],
            'is_interstate' => ['nullable', 'boolean'],
            'itc_eligible' => ['nullable', 'boolean'],
            'payment_method' => ['nullable', 'string', 'in:cash,bank,upi,card,cheque,other'],
            'reference_number' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        // gst_amount is validated as nullable but its DB column is NOT NULL default 0.
        // Coerce empty / null to 0 so Laravel doesn't insert a literal NULL that
        // bypasses the column default and triggers a 1048 integrity violation.
        $data['gst_amount'] = $data['gst_amount'] ?? 0;

        // Same coercion for is_interstate — checkbox is absent from the request body
        // when unchecked, but DB column is NOT NULL with default false.
        $data['is_interstate'] = $request->boolean('is_interstate');

        // ITC eligibility: the form ships a hidden "0" plus the checkbox, so an
        // unticked box reads as not-eligible (blocked credit per §17(5)).
        $data['itc_eligible'] = $request->boolean('itc_eligible');
        Expense::assertGstWithinSlab((float) $data['amount'], (float) $data['gst_amount']);

        return $data;
    }

    /**
     * Resolve a period from the request. Supports every common Indian-accountant
     * range: today, yesterday, this/last week, this/last month, this/last
     * (Indian-fiscal) quarter, this/last fiscal half-year, this/last financial
     * year (Apr–Mar), this/last calendar year, year-to-date, and custom.
     *
     * Quarters and half-years follow the *Indian financial-year* convention:
     *   Q1 Apr–Jun · Q2 Jul–Sep · Q3 Oct–Dec · Q4 Jan–Mar
     *   H1 Apr–Sep · H2 Oct–Mar
     *
     * Custom uses ?from=&to= (YYYY-MM-DD, inclusive on both ends).
     */
    /**
     * Parse a ?from / ?to query value into a date, falling back rather than
     * throwing.
     *
     * These arrive from links, bookmarks and hand-edited URLs - the dashboard's
     * spend bars link straight in with ?period=custom - so a mistyped date has
     * to widen the range back to its default, not 500 the page. Same rule the
     * invoice list already follows.
     */
    private function parseCustomDate(?string $value, Carbon $fallback): Carbon
    {
        if (blank($value)) {
            return $fallback;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /** Public so App\Reports\ExpenseRegister exports exactly the period on screen. */
    public function resolvePeriod(Request $request): array
    {
        $key = $request->query('period', 'this_month');
        $now = Carbon::now();

        // Indian financial year (Apr 1 → Mar 31)
        $fyStart = $now->copy()->month >= 4
            ? Carbon::create($now->year, 4, 1)->startOfDay()
            : Carbon::create($now->year - 1, 4, 1)->startOfDay();
        $fyEnd = $fyStart->copy()->addYear()->subDay()->endOfDay();

        // Indian fiscal quarter for "now" (Q1 starts 1 Apr)
        $monthsFromApr = ($now->month + 12 - 4) % 12; // 0..11 from 1 Apr
        $qIdx = intdiv($monthsFromApr, 3); // 0..3 → Q1..Q4
        $qStart = $fyStart->copy()->addMonths($qIdx * 3);
        $qEnd = $qStart->copy()->addMonths(3)->subDay()->endOfDay();
        $qLabel = ['Q1 (Apr–Jun)', 'Q2 (Jul–Sep)', 'Q3 (Oct–Dec)', 'Q4 (Jan–Mar)'][$qIdx];

        // Indian fiscal half-year (H1 Apr–Sep, H2 Oct–Mar)
        $hIdx = intdiv($monthsFromApr, 6); // 0 or 1
        $hStart = $fyStart->copy()->addMonths($hIdx * 6);
        $hEnd = $hStart->copy()->addMonths(6)->subDay()->endOfDay();
        $hLabel = $hIdx === 0 ? 'H1 (Apr–Sep)' : 'H2 (Oct–Mar)';

        return match ($key) {
            'today' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                'Today · ' . $now->format('d M Y'),
                $key,
            ],
            'yesterday' => [
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                'Yesterday · ' . $now->copy()->subDay()->format('d M Y'),
                $key,
            ],
            'this_week' => [
                $now->copy()->startOfWeek(Carbon::MONDAY),
                $now->copy()->endOfWeek(Carbon::SUNDAY),
                'This week · ' . $now->copy()->startOfWeek(Carbon::MONDAY)->format('d M') . ' – ' . $now->copy()->endOfWeek(Carbon::SUNDAY)->format('d M Y'),
                $key,
            ],
            'last_week' => [
                $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY),
                $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY),
                'Last week · ' . $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->format('d M') . ' – ' . $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->format('d M Y'),
                $key,
            ],
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
                'Last month · ' . $now->copy()->subMonthNoOverflow()->format('M Y'),
                $key,
            ],
            'this_quarter' => [
                $qStart,
                $qEnd,
                'This quarter · ' . $qLabel . ' ' . $qStart->format('Y'),
                $key,
            ],
            'last_quarter' => [
                $qStart->copy()->subMonths(3),
                $qStart->copy()->subDay()->endOfDay(),
                'Last quarter · ' . ['Q1 (Apr–Jun)', 'Q2 (Jul–Sep)', 'Q3 (Oct–Dec)', 'Q4 (Jan–Mar)'][($qIdx + 3) % 4] . ' ' . $qStart->copy()->subMonths(3)->format('Y'),
                $key,
            ],
            'this_half' => [
                $hStart,
                $hEnd,
                'This half-year · ' . $hLabel . ' ' . $hStart->format('Y'),
                $key,
            ],
            'last_half' => [
                $hStart->copy()->subMonths(6),
                $hStart->copy()->subDay()->endOfDay(),
                'Last half-year · ' . ($hIdx === 0 ? 'H2 (Oct–Mar)' : 'H1 (Apr–Sep)') . ' ' . $hStart->copy()->subMonths(6)->format('Y'),
                $key,
            ],
            'this_fy' => [
                $fyStart,
                $fyEnd,
                'This FY · ' . $fyStart->format('Y') . '–' . $fyEnd->format('y'),
                $key,
            ],
            'last_fy' => [
                $fyStart->copy()->subYear(),
                $fyEnd->copy()->subYear(),
                'Last FY · ' . $fyStart->copy()->subYear()->format('Y') . '–' . $fyEnd->copy()->subYear()->format('y'),
                $key,
            ],
            'this_year' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
                'This calendar year · ' . $now->format('Y'),
                $key,
            ],
            'last_year' => [
                $now->copy()->subYear()->startOfYear(),
                $now->copy()->subYear()->endOfYear(),
                'Last calendar year · ' . $now->copy()->subYear()->format('Y'),
                $key,
            ],
            'ytd' => [
                $fyStart,
                $now->copy()->endOfDay(),
                'Financial year to date · FY ' . $fyStart->format('Y') . '–' . $fyEnd->format('y') . ' (till ' . $now->format('d M Y') . ')',
                $key,
            ],
            'custom' => [
                $this->parseCustomDate($request->query('from'), $now->copy()->startOfMonth())->startOfDay(),
                $this->parseCustomDate($request->query('to'), $now->copy())->endOfDay(),
                'Custom period',
                $key,
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
                'This month · ' . $now->format('M Y'),
                'this_month',
            ],
        };
    }

    /**
     * Last 12 months of revenue (invoice subtotal) vs expenses (expense amount).
     * Grouped in PHP so the query is portable (MySQL + SQLite alike).
     */
    private function monthlyTrend($company, Carbon $pivot): array
    {
        return app(\App\Services\ProfitAndLoss::class)->monthlyTrend($company, $pivot);
    }
}
