{{-- The subscription at a glance, on the dashboard: where the account stands,
     how much is used or how long is left, and the one next step. When it is
     needed already, the panel at the top of the page (plan-notice) says so. --}}
@php
    $plan = \App\Support\Team::can('plan.index') ? app(\App\Services\PlanService::class)->forPage(auth()->user()) : ['state' => 'off'];
    $price = (int) config('billing.price');
    $day = fn ($d) => $d->format('d M Y');
    $daysTo = fn ($d) => max(0, (int) now()->startOfDay()->diffInDays($d->copy()->startOfDay(), false)) + 1;
    $soon = $plan['ending_soon'] ?? false;

    // [badge, heading, line under it, button, last day of the period]
    $card = match ($plan['state']) {
        'notice' => ['Full access', 'Nothing to pay until ' . $day($plan['notice_until']),
            'Make as many invoices and quotations as you like. From ' . $day($plan['notice_until']->copy()->addDay()) . " a subscription is ₹{$price} a month, GST included.",
            $daysTo($plan['notice_until']) <= (int) config('billing.notice_days') ? 'Subscribe' : 'See the subscription', $plan['notice_until']],
        'included' => ['Included', "{$plan['left']} of {$plan['included']} invoices and {$plan['quotes_left']} of {$plan['quotes_included']} quotations left",
            "They come with your account. After them a subscription is ₹{$price} a month, GST included.", 'Subscribe', null],
        'paid' => [$soon ? 'Ends soon' : 'Active', 'Subscription active until ' . $day($plan['ends_on']),
            $soon ? 'Renew now and you lose no days.' : 'As many invoices and quotations as you need, for all your businesses.',
            $soon ? 'Renew now' : 'Manage', $plan['ends_on']],
        'checking' => ['Being checked', 'We are checking your payment', 'You can go on billing. We will email you the dates and a receipt.', 'See its progress', null],
        'lifetime' => ['Active', 'No subscription fee, for life', 'You earned this by referring a friend.', 'See the subscription', null],
        default => null,
    };
@endphp
@if ($card)
    @php
        [$badge, $heading, $detail, $button, $until] = $card;
        $left = $until ? $daysTo($until) : null;
        $urgent = $soon || ($plan['state'] === 'notice' && $left <= (int) config('billing.notice_days'));
    @endphp
    <section aria-labelledby="subscription-title" data-subscription-card
             @class(['rounded-xl bg-white p-5 ring-1 sm:flex sm:items-center sm:gap-5', 'ring-accent-300' => $urgent, 'ring-gray-200' => ! $urgent])>
        <span @class(['mb-3 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md sm:mb-0',
            'from-accent-600 to-accent-800' => $urgent, 'from-brand-700 to-brand-900' => ! $urgent]) aria-hidden="true">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 16L3 6l5.5 4L12 4l3.5 6L21 6l-2 10H5zm0 4h14"/></svg>
        </span>
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-600">Subscription
                <span @class(['rounded-full px-2.5 py-0.5 text-xs font-bold', 'bg-accent-100 text-accent-900' => $urgent, 'bg-money-100 text-money-900' => ! $urgent])>{{ $badge }}</span>
            </p>
            <h2 id="subscription-title" class="mt-1 font-display text-lg font-extrabold leading-snug text-gray-900">{{ $heading }}</h2>
            <p class="mt-0.5 text-sm text-gray-600">{{ $detail }}</p>
        </div>
        @if ($plan['state'] === 'included')
            <div class="mt-4 sm:mt-0 sm:w-48 sm:shrink-0"><x-plan-meter :plan="$plan" /></div>
        @elseif ($left)
            <p class="mt-3 shrink-0 sm:mt-0 sm:text-center"><span class="font-display text-2xl font-extrabold tabular-nums text-gray-900">{{ $left }}</span> <span class="text-sm text-gray-600 sm:block">{{ \Illuminate\Support\Str::plural('day', $left) }} left</span></p>
        @endif
        <a href="{{ route('plan.index') }}" @class(['mt-4 inline-flex min-h-[44px] w-full shrink-0 items-center justify-center rounded-lg px-5 text-sm font-semibold sm:mt-0 sm:w-auto',
            'bg-brand-700 text-white hover:bg-brand-800' => $urgent || $plan['state'] === 'included',
            'bg-white text-brand-800 ring-1 ring-gray-300 hover:bg-gray-50' => ! $urgent && $plan['state'] !== 'included'])>{{ $button }}</a>
    </section>
@endif
