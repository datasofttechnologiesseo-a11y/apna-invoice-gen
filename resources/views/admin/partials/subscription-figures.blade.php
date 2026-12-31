{{-- Each figure opens the list behind it. Expects $figures from SubscriptionList::figures(). --}}
<ul class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
    @foreach ([
        ['Active', $figures['active'], 'Paid and running', route('admin.subscriptions.index', ['group' => 'active'])],
        ['Ending soon', $figures['ending'], 'Within 7 days', route('admin.subscriptions.index', ['group' => 'ending'])],
        ['Ended', $figures['ended'], 'Not renewed', route('admin.subscriptions.index', ['group' => 'ended'])],
        ['Early access', $figures['early'], 'Until ' . \Illuminate\Support\Carbon::parse(config('billing.early_until'))->format('d M Y'), route('admin.subscriptions.index', ['group' => 'early'])],
        ['Payments to check', $figures['to_check'], 'Match with the bank', route('admin.plan-payments.index')],
        ['Received', '₹' . inr($figures['received'], 0), 'Confirmed this month', route('admin.plan-payments.index', ['status' => 'approved'])],
    ] as [$k, $v, $sub, $href])
        <li><a href="{{ $href }}" class="block h-full rounded-xl border border-gray-200 bg-white p-4 transition hover:border-brand-400 hover:shadow-md">
            <span class="block text-sm font-semibold text-gray-600">{{ $k }}</span>
            <span class="mt-1 block font-display text-2xl font-extrabold text-gray-900 tabular-nums">{{ $v }}</span>
            <span class="mt-0.5 block text-xs text-gray-500">{{ $sub }}</span>
        </a></li>
    @endforeach
</ul>
