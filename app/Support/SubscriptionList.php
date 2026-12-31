<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Every account and how its subscription stands, for the admin: the list, the
 * download and the box on a user's page say the same because they all ask here.
 * Team members have no subscription of their own, so they are left out.
 */
class SubscriptionList
{
    public const SOON_DAYS = 7;

    public const GROUPS = ['active' => 'Active', 'ending' => 'Ending within 7 days', 'ended' => 'Ended, not renewed',
        'early' => 'Early access', 'included' => 'Included invoices', 'lifetime' => 'No end date'];

    public const SORTS = ['newest' => 'Newest sign-up', 'ends' => 'Ends first'];

    public static function accounts(): Builder
    {
        return User::query()->whereNull('users.erased_at')->ownAccounts();
    }

    public static function inGroup(Builder $query, ?string $group): Builder
    {
        $today = now()->toDateString();
        $early = config('billing.early_before');
        $earlyOpen = $today <= config('billing.early_until');
        if (! isset(self::GROUPS[$group])) {
            return $query;
        }
        if ($group === 'lifetime') {
            return $query->whereNotNull('lifetime_free_at');
        }
        $query->whereNull('lifetime_free_at');

        return match ($group) {
            'active' => $query->whereDate('plan_ends_on', '>=', $today),
            'ending' => $query->whereDate('plan_ends_on', '>=', $today)->whereDate('plan_ends_on', '<=', now()->addDays(self::SOON_DAYS)->toDateString()),
            'ended' => $query->where(fn ($q) => $q->whereDate('plan_ends_on', '<', $today)
                ->when(! $earlyOpen, fn ($w) => $w->orWhere(fn ($x) => $x->whereNull('plan_ends_on')->where('users.created_at', '<', $early)))),
            'early' => $query->whereNull('plan_ends_on')->where('users.created_at', '<', $early)->when(! $earlyOpen, fn ($q) => $q->whereRaw('1 = 0')),
            'included' => $query->whereNull('plan_ends_on')->where('users.created_at', '>=', $early),
        };
    }

    public static function query(Request $request): Builder
    {
        $group = (string) $request->query('group');
        $endsFirst = $request->query('sort') === 'ends' || (! $request->query('sort') && $group === 'ending');

        return self::inGroup(AdminList::users(self::accounts(), $request), $group)
            ->with(['planPayments' => fn ($q) => $q->orderBy('id'), 'planReminders' => fn ($q) => $q->latest('id')])
            ->withCount(['invoices as issued_count' => fn ($q) => $q->whereNotNull('finalized_at')
                ->when(Invoice::documentTypesReady(), fn ($w) => $w->where('document_type', 'invoice'))])
            // Subscribers come before accounts that never subscribed.
            ->when($request->query('sort') !== 'newest', fn ($q) => $q->orderByRaw('plan_ends_on is null')->orderBy('plan_ends_on', $endsFirst ? 'asc' : 'desc'))
            ->orderByDesc('users.created_at')->orderByDesc('users.id');
    }

    /** One account, with everything describe() needs. Null for a team member or a closed account. */
    public static function find(User $user): ?User
    {
        return self::query(new Request)->whereKey($user->id)->first();
    }

    /** @return array<string, int|float> */
    public static function figures(): array
    {
        $count = fn (string $group) => self::inGroup(self::accounts(), $group)->count();

        return [
            'active' => $count('active'), 'ending' => $count('ending'), 'ended' => $count('ended'), 'early' => $count('early'),
            'to_check' => PlanPayment::where('status', 'pending')->count(),
            'received' => (float) PlanPayment::where('status', 'approved')->where('reviewed_at', '>=', now()->startOfMonth())->sum('amount'),
        ];
    }

    /**
     * How one account from query() stands.
     *
     * @return array{state: string, label: string, tone: string, note: ?string, start: ?Carbon, end: ?Carbon, pending: bool, paid: float, last: ?PlanPayment, next_reminder: ?Carbon, last_reminder: ?\App\Models\PlanReminder, due: bool, can_add: bool, can_remind: bool}
     */
    public static function describe(User $user): array
    {
        $today = now()->startOfDay();
        $approved = $user->planPayments->where('status', 'approved')->whereNotNull('ends_on');
        $ends = $user->plan_ends_on;
        $early = PlanService::earlyUntil($user);
        $included = (int) config('billing.included_invoices');
        $issued = (int) $user->issued_count;
        $running = $approved->filter(fn ($p) => $p->ends_on->gte($today));
        $first = $running->sortBy('starts_on')->first() ?? $approved->sortByDesc('ends_on')->first();
        $start = $first ? self::startOf($first) : null;

        [$state, $label, $tone, $note] = match (true) {
            $user->hasLifetimeFreeAccess() => ['lifetime', 'No end date', 'brand', 'Earned by referring friends'],
            $ends !== null && $ends->lt($today) => ['ended', 'Ended', 'danger', self::days($ends, $today) . ' ago'],
            $ends !== null && $start?->gt(now()) => ['starting', 'Paid, not started', 'brand', 'Starts in ' . self::days($today, $start)],
            $ends !== null && $today->diffInDays($ends) <= self::SOON_DAYS => ['ending', 'Ending soon', 'accent', $ends->equalTo($today) ? 'Last day today' : self::left($ends)],
            $ends !== null => ['active', 'Active', 'money', self::left($ends)],
            $early !== null && $today->lte($early) => ['early', 'Early access', 'gray', self::left($early)],
            $early !== null => ['early_over', 'Early access ended', 'danger', 'Not subscribed yet'],
            $issued >= $included => ['used_up', 'Included invoices used', 'accent', 'Not subscribed yet'],
            default => ['included', 'Included invoices', 'gray', "{$issued} of {$included} used"],
        };

        if ($ends === null) {
            $start = $state === 'lifetime' ? $user->lifetime_free_at : $user->created_at;
        }
        $end = $state === 'lifetime' ? null : ($ends ?? $early)?->copy()->endOfDay();
        $pending = $user->planPayments->contains('status', 'pending');
        $due = config('billing.upi_id') !== '' && ! $pending
            && (in_array($state, ['ending', 'ended', 'early', 'early_over', 'used_up'], true) || ($state === 'active' && $today->diffInDays($ends) <= 30));

        return [
            'state' => $state, 'label' => $label, 'tone' => $tone, 'note' => $note, 'start' => $start, 'end' => $end,
            'pending' => $pending,
            'paid' => (float) $approved->sum('amount'),
            'last' => $approved->where('amount', '>', 0)->sortByDesc('reviewed_at')->first(),
            'next_reminder' => $state === 'lifetime' || ($pending && ! $ends) ? null : self::nextReminder($user, $end),
            'last_reminder' => $user->planReminders->first(),
            'due' => $due,
            'can_add' => config('billing.upi_id') !== '' && ! $pending && $state !== 'lifetime',
            'can_remind' => $due && $user->email_verified_at !== null,
        ];
    }

    /** A month confirmed for the same day runs from that moment, any other from midnight. */
    public static function startOf(PlanPayment $p): Carbon
    {
        return $p->reviewed_at?->isSameDay($p->starts_on) ? $p->reviewed_at : $p->starts_on->copy()->startOfDay();
    }

    /** When the morning email (plan:emails, 10 AM) goes to this account next. */
    private static function nextReminder(User $user, ?Carbon $end): ?Carbon
    {
        if (! $end || ! $user->email_verified_at || config('billing.upi_id') === '') {
            return null;
        }

        return collect([...config('billing.email_days'), -1])
            ->map(fn ($days) => $end->copy()->subDays($days)->setTime(10, 0))
            ->filter(fn ($at) => $at->isFuture())->sort()->first();
    }

    /** What to send on WhatsApp, or null without a number. */
    public static function whatsApp(User $user, array $s): ?string
    {
        if (! $s['due'] || ! ($digits = Invoice::whatsAppNumber($user->phone))) {
            return null;
        }
        $text = "Hello {$user->name}, " . match ($s['state']) {
            'ended' => 'your Apna Invoice subscription ended on ' . $s['end']->format('d M Y') . '. Renew it here: ',
            'early_over' => 'your early access to Apna Invoice ended on ' . $s['end']->format('d M Y') . '. Subscribe here to go on billing: ',
            'early' => 'your early access to Apna Invoice runs until ' . $s['end']->format('d M Y') . '. Subscribe here to go on billing after that: ',
            'used_up' => 'you have used the invoices that come with your Apna Invoice account. Subscribe here to issue more: ',
            default => 'your Apna Invoice subscription ends on ' . $s['end']->format('d M Y') . '. Renew it here: ',
        } . route('plan.index');

        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
    }

    /** Today counts, as on the customer's own page. */
    private static function left(Carbon $end): string
    {
        return self::days(now(), $end->copy()->addDay()) . ' left';
    }

    private static function days(Carbon $from, Carbon $to): string
    {
        $n = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());

        return $n . ($n === 1 ? ' day' : ' days');
    }
}
