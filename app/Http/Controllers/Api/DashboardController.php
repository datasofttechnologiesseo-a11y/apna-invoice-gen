<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceListResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Home-screen summary for the mobile app: headline KPIs + recent invoices.
 */
class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $company = $request->user()->ensureCompany();
        $now = now();
        // Built from the year, not by setting the month: on the 31st,
        // month(4) rolls over to 1 May and April's sales dropped out.
        $fyStart = \Illuminate\Support\Carbon::create($now->month >= 4 ? $now->year : $now->year - 1, 4, 1)->startOfDay();

        $issued = ['final', 'partially_paid', 'paid'];

        $outstanding = (float) $company->invoices()
            ->whereIn('status', ['final', 'partially_paid'])
            ->where('balance', '>', 0)
            ->sum('balance');

        $overdue = (float) $company->invoices()
            ->overdueOn(\App\Models\Invoice::todayInIndia())
            ->sum('balance');

        // Incl. GST and net of credit notes, as the website's sales tile.
        $net = \Illuminate\Support\Facades\DB::raw('grand_total - credited_amount');
        $revenueFy = (float) $company->invoices()
            ->whereIn('status', $issued)
            ->whereDate('invoice_date', '>=', $fyStart->toDateString())
            ->sum($net);

        $revenueThisMonth = (float) $company->invoices()
            ->whereIn('status', $issued)
            ->whereYear('invoice_date', $now->year)
            ->whereMonth('invoice_date', $now->month)
            ->sum($net);

        $recent = $company->invoices()
            ->with('customer:id,name')
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'company' => ['id' => $company->id, 'name' => $company->name],
                'kpis' => [
                    'outstanding' => round($outstanding, 2),
                    'overdue' => round($overdue, 2),
                    'revenue_fy' => round($revenueFy, 2),
                    'revenue_this_month' => round($revenueThisMonth, 2),
                ],
                'counts' => [
                    'invoices' => $company->invoices()->count(),
                    'drafts' => $company->invoices()->where('status', 'draft')->count(),
                    'customers' => $company->customers()->count(),
                    'products' => $company->products()->where('is_active', true)->count(),
                    'quotations_awaiting' => $company->quotations()->where('status', 'sent')->count(),
                ],
                'recent_invoices' => InvoiceListResource::collection($recent),
            ],
        ]);
    }
}
