<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\User;
use App\Support\AdminList;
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

        $recentPosts = Post::with('author')->latest('updated_at')->take(4)->get();

        // Each of the last 30 days, for the chart and the small bars.
        $daily = [
            'users' => $this->daily(User::query()),
            'companies' => $this->daily(Company::query()),
            'customers' => $this->daily(Customer::query()),
            'invoices' => $this->daily(Invoice::query()),
        ];

        $topUsers = User::query()
            ->join('invoices', 'invoices.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email')
            ->selectRaw('COUNT(invoices.id) as invoices_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN invoices.status IN ("final","partially_paid","paid") THEN invoices.grand_total ELSE 0 END), 0) as revenue')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('invoices_count')
            ->limit(6)
            ->get();

        $recentUsers = User::with('companies.state')->latest('created_at')->take(6)->get();
        $recentInvoices = Invoice::with(['user', 'company.state'])->latest('created_at')->latest('id')->take(6)->get();

        $gstRateUsage = DB::table('invoice_items')
            ->selectRaw('gst_rate, COUNT(*) as line_count')
            ->groupBy('gst_rate')
            ->orderByDesc('line_count')
            ->limit(12)
            ->get();

        return view('admin.dashboard', compact('stats', 'daily', 'topUsers', 'recentUsers', 'recentInvoices', 'gstRateUsage', 'recentPosts') + ['figures' => \App\Support\SubscriptionList::figures()]);
    }

    /** How many were added on each of the last 30 days. @return list<array{label: string, count: int}> */
    private function daily(\Illuminate\Database\Eloquent\Builder $query): array
    {
        $from = Carbon::today()->subDays(29);
        $counts = $query->selectRaw('DATE(created_at) as d, COUNT(*) as c')->where('created_at', '>=', $from)->groupBy('d')->toBase()->pluck('c', 'd');

        return array_map(function (int $i) use ($from, $counts) {
            $day = $from->copy()->addDays($i);

            return ['label' => $day->format('d M'), 'count' => (int) ($counts[$day->toDateString()] ?? 0)];
        }, range(0, 29));
    }

    public function users(Request $request): View
    {
        $users = AdminList::users(User::query(), $request)
            ->with('companies.state')
            ->withCount(['companies', 'customers', 'invoices'])
            ->withMin('invoices', 'created_at')
            ->withMax('invoices', 'created_at')
            ->withCasts(['invoices_min_created_at' => 'datetime', 'invoices_max_created_at' => 'datetime'])
            ->selectSub(function ($q) {
                $q->from('invoices')
                    ->whereColumn('invoices.user_id', 'users.id')
                    ->whereIn('status', ['final', 'partially_paid', 'paid'])
                    ->selectRaw('COALESCE(SUM(grand_total), 0)');
            }, 'revenue')
            ->when($request->query('sort') === 'recent-invoice', fn ($q) => $q->orderByDesc('invoices_max_created_at'))
            ->when($request->query('sort') === 'most-invoices', fn ($q) => $q->orderByDesc('invoices_count'))
            ->orderByDesc('users.created_at')
            ->orderByDesc('users.id')
            ->paginate(30)
            ->withQueryString();
        $states = AdminList::states();

        return view('admin.users', compact('users', 'states'));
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
            'companies' => fn ($q) => $q->with('state')->withCount(['customers', 'invoices']),
        ]);
        $signup = $user->isErased() ? null : $user->consents()->whereIn('context', ['signup', 'signup_app'])->oldest('id')->first();
        $firstMade = Invoice::where('user_id', $user->id)->oldest('created_at')->oldest('id')->first();
        $firstIssued = Invoice::where('user_id', $user->id)->whereNotNull('finalized_at')->oldest('finalized_at')->first();
        $lastMade = Invoice::where('user_id', $user->id)->latest('created_at')->latest('id')->first();
        $timeline = array_filter([
            ['Registered', $user->created_at, $signup ? AdminList::device($signup->context, $signup->user_agent) : ($user->google_id ? 'With Google' : null)],
            ['Email verified', $user->email_verified_at, null],
            ['Mobile verified', $user->phone_verified_at, null],
            ['Business details filled', $user->companies->whereNotNull('onboarded_at')->min('onboarded_at'), null],
            ['First invoice made', $firstMade?->created_at, $firstMade ? $firstMade->displayNumber() . ', ' . $user->created_at->diffForHumans($firstMade->created_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) . ' after registering' : null],
            ['First invoice issued', $firstIssued?->finalized_at, $firstIssued?->displayNumber()],
            ['Latest invoice made', $lastMade?->created_at, $lastMade?->displayNumber()],
        ], fn ($row) => $row[1] || in_array($row[0], ['Email verified', 'Business details filled', 'First invoice made', 'First invoice issued'], true));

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

        $account = \App\Support\SubscriptionList::find($user);

        $emails = rescue(fn () => \App\Models\EmailLog::where('to_email', $user->email)->latest('id')->take(8)->get(['id', 'kind', 'to_email', 'subject', 'status', 'created_at']), collect(), false);

        return view('admin.user-detail', compact('user', 'recentInvoices', 'totals', 'timeline', 'signup', 'account', 'emails'));
    }

    public function invoices(Request $request): View
    {
        $invoices = AdminList::period(Invoice::query(), 'invoices.created_at', $request)
            ->with(['user', 'company.state', 'customer'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when((int) $request->query('state'), fn ($q, $id) => $q->whereHas('company', fn ($c) => $c->where('state_id', $id)))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->whereLiteralLike('invoice_number', $s)
                ->orWhereHas('company', fn ($c) => $c->whereLiteralLike('name', $s))
                ->orWhereHas('user', fn ($u) => $u->where(fn ($x) => $x->whereLiteralLike('name', $s)->orWhereLiteralLike('email', $s)))))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $states = AdminList::states();

        return view('admin.invoices', compact('invoices', 'states'));
    }

    public function companies(Request $request): View
    {
        $companies = AdminList::period(Company::query(), 'companies.created_at', $request)
            ->with(['user', 'state'])
            ->withCount(['customers', 'invoices'])
            ->withMax('invoices', 'created_at')
            ->withCasts(['invoices_max_created_at' => 'datetime'])
            ->when((int) $request->query('state'), fn ($q, $id) => $q->where('state_id', $id))
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('name', $s)->orWhereLiteralLike('gstin', $s)->orWhereLiteralLike('city', $s);
            }))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        $states = AdminList::states();

        return view('admin.companies', compact('companies', 'states'));
    }

    public function customers(Request $request): View
    {
        $customers = Customer::query()
            ->with(['user', 'company', 'state'])
            ->withCount('invoices')
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('name', $s)
                    ->orWhereLiteralLike('email', $s)
                    ->orWhereLiteralLike('gstin', $s)
                    ->orWhereHas('company', fn ($co) => $co->whereLiteralLike('name', $s))
                    ->orWhereHas('user', fn ($u) => $u->whereLiteralLike('email', $s));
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
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
        // Whoever used the old password is out everywhere, and the owner is told.
        $user->tokens()->delete();
        $user->endOtherBrowserSessions();
        \App\Support\SignInLimit::newPassword($user->email);
        \App\Mail\AccountSafetyMail::passwordChanged($user);

        AuditLog::record('admin.user.password_reset',
            "{$request->user()->name} reset the password for {$user->name} (#{$user->id})", $user);

        return redirect()->route('admin.users.show', $user)
            ->with('status', "Password reset for {$user->name}.");
    }

    /** Who did what in the panel, and from where. */
    public function activity(Request $request): View
    {
        $kinds = [
            'access' => ['Opening the panel', ['admin.opened', 'admin.locked', 'admin.code_wrong']],
            'accounts' => ['Customer accounts', ['admin.impersonate.start', 'admin.impersonate.stop', 'admin.user.password_reset']],
            'money' => ['Subscriptions', ['plan.payment_approved', 'plan.payment_rejected', 'plan.payment_refunded', 'plan.months_added', 'plan.reminder_sent']],
            'messages' => ['Messages', ['admin.message.sent', 'admin.message.stopped']],
            'downloads' => ['Downloads', ['admin.users.exported', 'admin.subscriptions.exported']],
            'blog' => ['Blog', ['blog.post.created', 'blog.post.updated', 'blog.post.deleted', 'blog.post.toggled']],
            'breaches' => ['Data breaches', ['admin.breach.logged', 'admin.breach.updated', 'admin.breach.notified']],
        ];
        $kind = isset($kinds[$request->query('kind')]) ? $request->query('kind') : null;
        $entries = AuditLog::with('user:id,name,email')
            ->whereIn('action', $kind ? $kinds[$kind][1] : array_merge(...array_column($kinds, 1)))
            ->when((string) $request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w->whereLiteralLike('summary', $s)->orWhereLiteralLike('ip_address', $s)))
            ->orderByDesc('id')->simplePaginate(40)->withQueryString();

        return view('admin.activity', compact('entries', 'kinds', 'kind'));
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
