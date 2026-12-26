<?php

namespace App\Http\Controllers;

use App\Reports\Report;
use App\Services\ReportExporter;
use Illuminate\Http\Request;

/**
 * GET /reports/{report}/{format} - every list's Excel / CSV / PDF / Print
 * button lands here with that screen's filters in the query string.
 */
class ReportController extends Controller
{
    /** On-screen rows before the page asks you to export instead. */
    public const SCREEN_LIMIT = 500;

    /** Reports hub: every report, grouped, with one-click period exports. */
    public function index(Request $request)
    {
        $company = $request->user()->ensureCompany();
        $groups = collect(config('reports.registry'))
            ->map(fn ($class, $key) => ['key' => $key, 'report' => new $class($company, $request)])
            ->groupBy(fn ($r) => $r['report']->group());

        return view('reports.index', [
            'company' => $company,
            'groups' => $groups,
            'presets' => self::presets(),
        ]);
    }

    /** One report on screen, with period presets and the export toolbar. */
    public function show(Request $request, ReportExporter $exporter, string $report)
    {
        $instance = self::make($request, $report);
        ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'truncated' => $truncated] = $exporter->screen($instance, self::SCREEN_LIMIT);

        return view('reports.show', [
            'key' => $report,
            'report' => $instance,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'truncated' => $truncated,
            'limit' => self::SCREEN_LIMIT,
            'presets' => $report === 'day-book' ? $this->dayPresets() + self::presets() : self::presets(),
            // Amounts in rupees and paise, as on the PDF, print and Excel
            // versions: rows rounded to whole rupees one by one did not add
            // up to the total shown under them (101 + 101, Total 201).
            'fmt' => fn (array $col, mixed $value) => $exporter->displayValue($col, $value),
        ]);
    }

    /**
     * The name a report has on screen: the same words as the menu
     * ("Payments received", "Items"). The report classes keep their own
     * titles for file names and printed headings.
     */
    public static function screenTitle(string $key, ?Report $report = null): string
    {
        return [
            'day-book' => 'Day book',
            'sales-register' => 'Sales register',
            'purchase-register' => 'Purchase register',
            'quotations' => 'Quotations',
            'credit-notes' => 'Credit notes',
            'receipts' => 'Payments received',
            'vendor-payments' => 'Payments made',
            'customers' => 'Customers',
            'products' => 'Items',
            'vendors' => 'Vendors',
            'receivables-aging' => 'Receivables aging',
            'payables-aging' => 'Payables aging',
            'hsn-summary' => 'HSN summary (GSTR-1 Table 12)',
            'stock-summary' => 'Stock summary',
            'supplier-notes' => 'Supplier credit and debit notes',
            'cash-memos' => 'Cash memos',
            'bank-lines' => 'Bank reconciliation',
        ][$key] ?? ($report?->title() ?? $key);
    }

    /** A day book is read a day at a time. */
    private function dayPresets(): array
    {
        return [
            'today' => ['label' => 'Today', 'from' => now(), 'to' => now()],
            'yesterday' => ['label' => 'Yesterday', 'from' => now()->subDay(), 'to' => now()->subDay()],
        ];
    }

    /** Indian business periods: month, quarter and April-March financial year. */
    public static function presets(): array
    {
        $today = now();
        $fyStart = $today->copy()->setDate($today->month >= 4 ? $today->year : $today->year - 1, 4, 1)->startOfDay();
        // FY quarters run Apr-Jun, Jul-Sep, Oct-Dec, Jan-Mar: take the quarter
        // from the calendar month. Counting months from 1 April came out a
        // fraction short in a quarter's first month (5.98 months to 1 Oct)
        // and gave the quarter before.
        $monthsFromApr = ($today->month + 12 - 4) % 12;
        $qStart = $fyStart->copy()->addMonths(intdiv($monthsFromApr, 3) * 3);

        return [
            'this_month' => ['label' => 'This month', 'from' => $today->copy()->startOfMonth(), 'to' => $today->copy()->endOfMonth()],
            'last_month' => ['label' => 'Last month', 'from' => $today->copy()->subMonthNoOverflow()->startOfMonth(), 'to' => $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => ['label' => 'This quarter', 'from' => $qStart->copy(), 'to' => $qStart->copy()->addMonths(3)->subDay()],
            'this_fy' => ['label' => 'This FY ' . $fyStart->format('Y') . '-' . $fyStart->copy()->addYear()->format('y'), 'from' => $fyStart->copy(), 'to' => $fyStart->copy()->addYear()->subDay()],
            'last_fy' => ['label' => 'Last FY ' . $fyStart->copy()->subYear()->format('Y') . '-' . $fyStart->format('y'), 'from' => $fyStart->copy()->subYear(), 'to' => $fyStart->copy()->subDay()],
        ];
    }

    /** The report named in the URL, for the open business; 404 for an unknown key. */
    public static function make(Request $request, string $report): Report
    {
        $class = config('reports.registry.' . $report);
        abort_unless($class && is_subclass_of($class, Report::class), 404);

        // A day book with no dates chosen is today's.
        if ($report === 'day-book' && ! $request->filled('from') && ! $request->filled('to')) {
            $request->query->add(['from' => now()->toDateString(), 'to' => now()->toDateString()]);
        }

        return new $class($request->user()->ensureCompany(), $request);
    }

    public function export(Request $request, ReportExporter $exporter, string $report, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf', 'print'], true), 404);
        $instance = self::make($request, $report);

        \App\Models\AuditLog::record('report.exported', $instance->title() . ' · ' . strtoupper($format), null);

        return match ($format) {
            'xlsx' => $exporter->xlsx($instance),
            'csv' => $exporter->csv($instance),
            'pdf' => $exporter->pdf($instance),
            'print' => $exporter->print($instance),
        };
    }
}
