<?php

namespace App\Support;

use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The filters of the super-admin lists (users, companies, invoices), shared
 * with the user download so a file always holds what the list shows.
 */
class AdminList
{
    public const PERIODS = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last-month' => 'Last month'];

    public const ACTIVITY = ['billed' => 'Has made an invoice', 'none' => 'No invoice yet'];

    public const SORTS = ['newest' => 'Newest sign-up', 'recent-invoice' => 'Latest invoice', 'most-invoices' => 'Most invoices'];

    public static function users(Builder $query, Request $request): Builder
    {
        return self::period($query, 'users.created_at', $request)
            ->when($request->query('search'), fn ($q, $s) => $q->where(function ($w) use ($s) {
                $s = (string) $s;
                $w->whereLiteralLike('users.name', $s)->orWhereLiteralLike('users.email', $s)
                    ->orWhereHas('companies', fn ($c) => $c->where(fn ($x) => $x->whereLiteralLike('name', $s)->orWhereLiteralLike('city', $s)));
                // Phone matching: strip non-digits from the query so "98765 43210",
                // "+91 98765-43210" and "9876543210" all find the same user.
                if (($digits = preg_replace('/\D/', '', $s)) !== '') {
                    $w->orWhereLiteralLike('users.phone', $digits);
                }
            }))
            ->when((int) $request->query('state'), fn ($q, $id) => $q->whereHas('companies', fn ($c) => $c->where('state_id', $id)))
            ->when($request->query('activity') === 'billed', fn ($q) => $q->has('invoices'))
            ->when($request->query('activity') === 'none', fn ($q) => $q->doesntHave('invoices'));
    }

    public static function period(Builder $query, string $column, Request $request): Builder
    {
        $now = Carbon::now();
        [$from, $to] = match ($request->query('period')) {
            'today' => [$now->copy()->startOfDay(), null],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), null],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), null],
            'month' => [$now->copy()->startOfMonth(), null],
            'last-month' => [$now->copy()->startOfMonth()->subMonth(), $now->copy()->startOfMonth()],
            default => [null, null],
        };

        return $query->when($from, fn ($q) => $q->where($column, '>=', $from))->when($to, fn ($q) => $q->where($column, '<', $to));
    }

    /** States that have a business, for the filter. @return Collection<int, string> */
    public static function states(): Collection
    {
        return State::whereIn('id', \App\Models\Company::query()->whereNotNull('state_id')->select('state_id'))->orderBy('name')->pluck('name', 'id');
    }

    /** What was used to sign up, in words: "Phone app" or "Website, Chrome on Windows". */
    public static function device(?string $context, ?string $agent): string
    {
        if ($context === 'signup_app') {
            return 'Phone app';
        }
        $pick = function (array $names) use ($agent) {
            foreach ($names as $needle => $name) {
                if (str_contains((string) $agent, $needle)) {
                    return $name;
                }
            }

            return null;
        };
        // Order matters: Edge and Opera also say Chrome, Chrome also says Safari, Android also says Linux.
        $browser = $pick(['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $system = $pick(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux']);

        return 'Website' . ($browser || $system ? ', ' . implode(' on ', array_filter([$browser, $system])) : '');
    }
}
