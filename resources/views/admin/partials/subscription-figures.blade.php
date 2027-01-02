{{-- Each figure opens the list behind it. Expects $figures from SubscriptionList::figures(). --}}
<x-admin.figures :rows="[
    ['Active', $figures['active'], 'Paid and running', route('admin.subscriptions.index', ['group' => 'active'])],
    ['Ending soon', $figures['ending'], 'Within 7 days', route('admin.subscriptions.index', ['group' => 'ending'])],
    ['Ended', $figures['ended'], 'Not renewed', route('admin.subscriptions.index', ['group' => 'ended'])],
    ['Early access', $figures['early'], 'Until ' . \Illuminate\Support\Carbon::parse(config('billing.early_until'))->format('d M Y'), route('admin.subscriptions.index', ['group' => 'early'])],
    ['Payments to check', $figures['to_check'], 'Match with the bank', route('admin.plan-payments.index')],
    ['Received', '₹' . inr($figures['received'], 0), 'Confirmed this month', route('admin.plan-payments.index', ['status' => 'approved'])],
]" />
