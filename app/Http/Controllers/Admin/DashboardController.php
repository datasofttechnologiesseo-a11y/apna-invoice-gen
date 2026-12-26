<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $now = Carbon::now();
        $weekAgo = $now->copy()->subDays(7);
        $monthStart = $now->copy()->startOfMonth();

        $stats = [
            'users' => [
                'total' => User::count(),
                'new_week' => User::where('created_at', '>=', $weekAgo)->count(),
                'new_month' => User::where('created_at', '>=', $monthStart)->count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
            ],
            'companies' => [
                'total' => Company::count(),
                'new_week' => Company::where('created_at', '>=', $weekAgo)->count(),
                'onboarded' => Company::whereNotNull('onboarded_at')->count(),
            ],
            'customers' => [
                'total' => Customer::count(),
                'new_week' => Customer::where('created_at', '>=', $weekAgo)->count(),
            ],
            'invoices' => [
                'total' => Invoice::count(),
                'drafts' => Invoice::where('status', 'draft')->count(),
                'finalized' => Invoice::whereIn('status', ['final', 'partially_paid', 'paid'])->count(),
                'paid' => Invoice::where('status', 'paid')->count(),
                'cancelled' => Invoice::where('status', 'cancelled')->count(),
                'new_week' => Invoice::where('created_at', '>=', $weekAgo)->count(),
                'new_month' => Invoice::where('created_at', '>=', $monthStart)->count(),
            ],
            'revenue' => [
                'grand_total_all_time' => (float) Invoice::whereIn('status', ['final', 'partially_paid', 'paid'])->sum('grand_total'),
                'collected_all_time' => (float) Invoice::sum('paid_amount'),
                'outstanding' => (float) Invoice::whereIn('status', ['final', 'partially_paid'])->sum('balance'),
                'this_month_billed' => (float) Invoice::whereIn('status', ['final', 'partially_paid', 'paid'])
                    ->where('finalized_at', '>=', $monthStart)->sum('grand_total'),
            ],
            'blog' => [
                'total' => Post::count(),
                'published' => Post::where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', $now)->count(),
                'drafts' => Post::where('status', 'draft')->count(),
                'scheduled' => Post::where('status', 'published')->whereNotNull('published_at')->where('published_at', '>', $now)->count(),
                'views' => (int) Post::sum('view_count'),
            ],
        ];

        $recentPosts = Post::with('author')->latest('updated_at')->take(6)->get();

        // Daily invoice trend (last 30 days)
        $trendRows = Invoice::query()
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->where('created_at', '>=', $now->copy()->subDays(29)->startOfDay())
            ->groupBy('d')
            ->orderBy('d')
            ->get()
            ->keyBy('d');

        $trend = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i)->toDateString();
            $trend[] = [
                'date' => $day,
                'label' => Carbon::parse($day)->format('d M'),
                'count' => (int) ($trendRows[$day]->c ?? 0),
            ];
        }

        $topUsers = User::query()
            ->leftJoin('invoices', 'invoices.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email')
            ->selectRaw('COUNT(invoices.id) as invoices_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN invoices.status IN ("final","partially_paid","paid") THEN invoices.grand_total ELSE 0 END), 0) as revenue')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('invoices_count')
            ->limit(10)
            ->get();

        $recentUsers = User::latest('created_at')->take(10)->get();

        $gstRateUsage = DB::table('invoice_items')
            ->selectRaw('gst_rate, COUNT(*) as line_count')
            ->groupBy('gst_rate')
            ->orderByDesc('line_count')
            ->limit(12)
            ->get();

        return view('admin.dashboard', compact('stats', 'trend', 'topUsers', 'recentUsers', 'gstRateUsage', 'recentPosts'));
    }

    public function users(Request $request): View
    {
        $users = User::query()
            ->withCount(['companies', 'customers', 'invoices'])
            ->selectSub(function ($q) {
                $q->from('invoices')
                    ->whereColumn('invoices.user_id', 'users.id')
                    ->whereIn('status', ['final', 'partially_paid', 'paid'])
                    ->selectRaw('COALESCE(SUM(grand_total), 0)');
            }, 'revenue')
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('users.name', $s)->orWhereLiteralLike('users.email', $s);
                // Phone matching: strip non-digits from the query so "98765 43210",
                // "+91 98765-43210" and "9876543210" all find the same user.
                if (($digits = preg_replace('/\D/', '', $s)) !== '') {
                    $w->orWhereLiteralLike('users.phone', $digits);
                }
            }))
            ->orderByDesc('users.created_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.users', compact('users'));
    }

    /**
     * Download registered users as Excel or CSV: verified ones by default,
     * everyone with ?scope=all, narrowed by the list's search. Logged in the
     * audit trail, since it is a bulk export of personal data.
     */
    public function exportUsers(Request $request, \App\Services\ReportExporter $exporter): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $report = new \App\Reports\AdminUserList($request);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        AuditLog::record('admin.users.exported', $report->title() . ' downloaded as ' . strtoupper($format)
            . (filled($request->query('search')) ? ' (search: ' . \Illuminate\Support\Str::limit((string) $request->query('search'), 40) . ')' : ''));

        return $format === 'csv' ? $exporter->csv($report) : $exporter->xlsx($report);
    }

    public function userDetail(User $user): View
    {
        $user->load([
            'companies' => fn ($q) => $q->withCount(['customers', 'invoices']),
        ]);

        $recentInvoices = Invoice::where('user_id', $user->id)
            ->with(['customer', 'company'])
            ->latest('id')
            ->take(20)
            ->get();

        $totals = [
            'invoices' => Invoice::where('user_id', $user->id)->count(),
            'customers' => Customer::where('user_id', $user->id)->count(),
            'companies' => $user->companies->count(),
            'revenue' => (float) Invoice::where('user_id', $user->id)
                ->whereIn('status', ['final', 'partially_paid', 'paid'])
                ->sum('grand_total'),
        ];

        return view('admin.user-detail', compact('user', 'recentInvoices', 'totals'));
    }

    public function invoices(Request $request): View
    {
        $invoices = Invoice::query()
            ->with(['user', 'company', 'customer'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('invoice_number', $s);
            }))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.invoices', compact('invoices'));
    }

    public function companies(Request $request): View
    {
        $companies = Company::query()
            ->with(['user', 'state'])
            ->withCount(['customers', 'invoices'])
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('name', $s)->orWhereLiteralLike('gstin', $s);
            }))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.companies', compact('companies'));
    }

    public function customers(Request $request): View
    {
        $customers = Customer::query()
            ->with(['user', 'company', 'state'])
            ->withCount('invoices')
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('name', $s)
                    ->orWhereLiteralLike('email', $s)
                    ->orWhereLiteralLike('gstin', $s);
            }))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.customers', compact('customers'));
    }

    public function impersonate(Request $request, User $user): RedirectResponse
    {
        // Guarded twice: middleware gate AND re-checked here in case of route change.
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_if($user->isSuperAdmin(), 403, 'Cannot impersonate another super admin.');
        abort_if($user->id === $request->user()->id, 422, 'Cannot impersonate yourself.');

        // Log BEFORE switching identity so the entry is attributed to the
        // super-admin (record() reads auth()->user()), not the impersonated user.
        AuditLog::record('admin.impersonate.start',
            "{$request->user()->name} started impersonating {$user->name} (#{$user->id})", $user);

        $originalId = $request->user()->id;
        // Set before the login, so opening an account here does not sign its owner out (App\Support\OnePlace).
        $request->session()->put('impersonator_id', $originalId);
        Auth::login($user);

        return redirect()->route('dashboard')
            ->with('status', "Now viewing the app as {$user->name}.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_if($user->id === $request->user()->id, 422, 'Use the normal account settings to change your own password.');
        abort_if($user->isSuperAdmin(), 403, 'Cannot reset another super admin\'s password.');

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        AuditLog::record('admin.user.password_reset',
            "{$request->user()->name} reset the password for {$user->name} (#{$user->id})", $user);

        return redirect()->route('admin.users.show', $user)
            ->with('status', "Password reset for {$user->name}.");
    }

    public function stopImpersonate(Request $request): RedirectResponse
    {
        $originalId = $request->session()->get('impersonator_id');
        abort_unless($originalId, 404);

        $original = User::find($originalId);
        abort_unless($original && $original->isSuperAdmin(), 403);

        Auth::login($original);
        $request->session()->forget('impersonator_id');
        // The account just left may have been a team member's.
        app()->forgetInstance('team.member');
        app()->forgetInstance('team.membership');

        // Now back as the super-admin, so this entry is attributed to them.
        AuditLog::record('admin.impersonate.stop', "{$original->name} stopped impersonating and returned to their super-admin account");

        return redirect()->route('admin.users')->with('status', 'Returned to your super-admin account.');
    }
}
