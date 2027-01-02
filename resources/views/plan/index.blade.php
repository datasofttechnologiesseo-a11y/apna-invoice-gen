@php
    $price = (int) config('billing.price');
    $payee = config('billing.payee');
    $email = config('billing.email');
    $day = fn ($d) => $d->format('d M Y');

    // Registered before 2027, the open months are over and nothing was paid yet.
    $overEarly = $status['early'] && $status['state'] === 'needed' && ! $status['ends_on'];

    // [tone, heading, line under it]
    [$tone, $heading, $detail] = match ($status['state']) {
        'lifetime' => ['money', 'No subscription fee, for life', 'You earned this by referring a friend. Make as many invoices and quotations as you like.'],
        'paid' => [$status['ending_soon'] ? 'accent' : 'money', 'Subscription active until ' . $day($status['ends_on']),
            $status['ending_soon'] ? 'Renew now and the new period starts the day after. You lose no days.' : 'Make as many invoices and quotations as you like. You can pay for more months at any time, and they are added to the end.'],
        'checking' => ['brand', 'We are checking your payment', 'You can issue invoices and make quotations in the meantime. We will email you when it is confirmed.'],
        'notice' => ['brand', 'Nothing to pay until ' . $day($status['notice_until']),
            'You registered early, so make as many invoices and quotations as you like. From ' . $day($status['notice_until']->copy()->addDay()) . ' a subscription is needed for new ones. If you subscribe before then, your months start on that day and you lose nothing.'],
        'included' => ['brand', "{$status['left']} of {$status['included']} invoices and {$status['quotes_left']} of {$status['quotes_included']} quotations left", 'These come with your account. After them a subscription is ₹' . $price . ' a month, GST included. Draft invoices, proforma invoices and delivery challans are not counted.'],
        'needed' => $overEarly ? ['accent', 'Subscribe to continue invoicing', \App\Services\PlanService::earlyOverMessage($status['notice_until']) . ' A subscription is now needed for new invoices and quotations. Drafts, old invoices, reports and downloads stay open.' . ($draft ? ' Your draft is saved.' : '')]
            : ['accent', $status['ends_on'] ? 'Your subscription ended on ' . $day($status['ends_on']) : 'You have used your ' . $status['included'] . ' included invoices',
            ($status['can_quote'] && ! $status['ends_on'] ? "Subscribe to continue invoicing. You can still make {$status['quotes_left']} " . \Illuminate\Support\Str::plural('quotation', $status['quotes_left']) . '. ' : ($status['ends_on'] ? 'Renew' : 'Subscribe') . ' to continue invoicing. ') . 'Drafts, old invoices, reports and downloads stay open.' . ($draft ? ' Your draft is saved.' : '')],
        default => ['brand', 'No subscription is needed yet', 'You can issue invoices as usual. We will tell you here before that changes.'],
    };
    $badge = [
        'lifetime' => 'Active', 'paid' => $status['ending_soon'] ? 'Ends soon' : 'Active', 'checking' => 'Payment being checked',
        'notice' => 'Full access', 'included' => 'Included with your account', 'needed' => $status['ends_on'] ? 'Ended' : 'Subscription needed',
    ][$status['state']] ?? 'Not needed';
    $badgeTone = ['money' => 'bg-money-100 text-money-900', 'brand' => 'bg-brand-100 text-brand-900', 'accent' => 'bg-accent-300 text-accent-950'][$tone];
    $verb = $status['ends_on'] ? 'Renew' : 'Subscribe';
    $waiting = $payments->firstWhere('status', 'pending');
    $folded = ! $errors->any() && ($waiting || $confirming || ($status['state'] === 'paid' && ! $status['ending_soon']));
    $chosen = in_array((int) old('months'), config('billing.months'), true) ? (int) old('months') : 1;
    $showPay = $options !== [] && $status['state'] !== 'lifetime';
@endphp
<x-app-layout title="Subscription">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'All settings', 'href' => route('settings.index')],
            ['label' => 'Subscription'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Subscription</h1>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Sent here from a draft: the panel below already says why. --}}
            @unless ($draft && $status['state'] === 'needed')<x-flash />@endunless

            <section aria-labelledby="plan-now" class="rounded-2xl bg-gradient-to-br from-brand-800 to-brand-950 p-5 sm:p-8 text-white shadow-lg shadow-brand-950/15 lg:grid lg:grid-cols-5 lg:items-center lg:gap-10">
                <div class="lg:col-span-3">
                <p class="inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $badgeTone }}">{{ $badge }}</p>
                <h2 id="plan-now" class="mt-3 font-display font-extrabold text-2xl leading-snug">{{ $heading }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-brand-50">{{ $detail }}</p>
                @if ($draft)
                    <p class="mt-3 text-sm">
                        Waiting to be issued: <a href="{{ route('invoices.show', $draft) }}" class="font-semibold underline underline-offset-2 hover:no-underline">draft for {{ $draft->customer?->name }}, ₹{{ inr($draft->grand_total) }}</a>
                    </p>
                @endif
                </div>
                <div class="mt-6 rounded-xl bg-white/10 p-4 ring-1 ring-white/15 sm:p-5 lg:col-span-2 lg:mt-0">
                    @if (in_array($status['state'], ['included', 'needed'], true) && ! $status['ends_on'] && ! $overEarly)
                        <x-plan-meter :plan="$status" dark />
                        <p class="mt-4 border-t border-white/15 pt-3 text-sm text-brand-50"><strong class="font-display text-xl font-extrabold text-white tabular-nums">₹{{ $price }}</strong> a month after that, GST included. {{ config('billing.yearly_text') }}</p>
                    @else
                        <dl class="space-y-2.5 text-sm">
                            @foreach (array_filter([
                                'Price' => $status['state'] === 'lifetime' ? null : "₹{$price} a month or ₹" . inr(config('billing.yearly_price'), 0) . ' a year',
                                'Subscribe from' => $status['state'] === 'notice' ? $day($status['notice_until']->copy()->addDay()) : null,
                                'Last day' => $status['ends_on'] ? $day($status['ends_on']) : null,
                                'Days left' => match ($status['state']) {
                                    'paid' => (string) ((int) now()->startOfDay()->diffInDays($status['ends_on']) + 1),
                                    'notice' => (string) ((int) now()->startOfDay()->diffInDays($status['notice_until']) + 1),
                                    default => null,
                                },
                                'Invoices issued' => (string) $status['issued'],
                                'Quotations made' => (string) $status['quotes'],
                            ], fn ($v) => $v !== null) as $k => $v)
                                <div class="flex items-baseline justify-between gap-4"><dt class="text-brand-50">{{ $k }}</dt><dd class="font-semibold tabular-nums text-right">{{ $v }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </section>

            @if ($waiting)
                <section aria-labelledby="plan-progress" class="bg-white rounded-xl ring-1 ring-gray-200 p-5 sm:p-6">
                    <h2 id="plan-progress" class="font-semibold text-gray-900">Your payment of ₹{{ inr($waiting->amount, 0) }} for {{ $waiting->periodLabel() }}</h2>
                    <ol class="mt-4 grid gap-4 sm:grid-cols-3">
                        @foreach ([
                            ['Details received', $waiting->created_at->format('d M Y, g:i A'), 'done'],
                            ['Matching with our bank', 'Reference ' . $waiting->upi_reference, 'now'],
                            ['Subscription starts', 'We email you the dates and a ' . ($billTo ? 'GST invoice' : 'receipt'), 'next'],
                        ] as $i => [$step, $note, $at])
                            <li class="flex gap-3" @if ($at === 'now') aria-current="step" @endif>
                                <span @class(['flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                    'bg-money-700 text-white' => $at === 'done', 'bg-brand-700 text-white ring-4 ring-brand-100' => $at === 'now', 'bg-gray-100 text-gray-600' => $at === 'next'])>
                                    @if ($at === 'done')<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg><span class="sr-only">Done</span>@else{{ $i + 1 }}@endif
                                </span>
                                <span class="min-w-0 text-sm"><span class="block font-semibold text-gray-900">{{ $step }}</span><span class="block text-gray-600 break-words">{{ $note }}</span></span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($confirming)
                <section aria-labelledby="plan-confirming" class="flex items-start gap-4 rounded-xl bg-white p-5 ring-1 ring-gray-200 sm:p-6" data-plan-confirming
                         x-data="planWait(@js(['url' => route('plan.checkout.confirm'), 'order' => $confirming->gateway_order_id]))">
                    <svg class="mt-0.5 h-6 w-6 shrink-0 animate-spin text-brand-700 motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <div class="text-sm">
                        <h2 id="plan-confirming" class="font-semibold text-gray-900">Your payment of ₹{{ inr($confirming->amount, 0) }} is being confirmed</h2>
                        <p class="mt-1 text-gray-600">This takes a few minutes at most, and we email you when it is done. Please do not pay again. You can leave this page.</p>
                    </div>
                </section>
            @endif

            @if ($referralMonths > 0)
                <form method="POST" action="{{ route('plan.referral-month') }}" class="p-5 rounded-xl border border-money-200 bg-money-50 sm:flex sm:items-center sm:justify-between sm:gap-6">
                    @csrf
                    <div>
                        <h2 class="font-display font-bold text-lg text-money-900">You have {{ $referralMonths }} {{ \Illuminate\Support\Str::plural('month', $referralMonths) }} from referring friends</h2>
                        <p class="mt-1 text-sm text-money-900">Start one now and it runs from {{ $day($referralPeriod[0]) }} to {{ $day($referralPeriod[1]) }}. Nothing to pay. You can also keep it for later.</p>
                    </div>
                    <button type="submit" class="mt-4 sm:mt-0 shrink-0 inline-flex items-center justify-center min-h-[44px] px-5 rounded-md bg-money-700 hover:bg-money-800 text-white font-semibold">Start 1 month</button>
                </form>
            @endif

            @if ($showPay)
                {{-- Folded while a payment is being checked, so nobody pays the same month twice, and while there is nothing to renew yet. --}}
                <div x-data="{ pay: @js(! $folded) }">
                <button type="button" x-show="!pay" x-cloak @click="pay = true" class="flex min-h-[48px] w-full items-center justify-center rounded-xl bg-white px-5 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-brand-50">Pay for more months</button>
                @include($online ? 'plan.partials.online' : 'plan.partials.upi')
                </div>
            @endif

            @if ($showPay)
                <section aria-labelledby="plan-has" class="bg-white rounded-xl ring-1 ring-gray-200 p-5 sm:p-8">
                    <h2 id="plan-has" class="font-display text-lg font-extrabold text-gray-900">What your subscription covers</h2>
                    <ul class="mt-4 grid gap-x-8 gap-y-3 text-sm text-gray-700 sm:grid-cols-2">
                        @foreach (['As many GST invoices and quotations as you need', 'All your businesses and your team', 'GSTR-1, GSTR-2B match and GSTR-3B figures', 'E-invoice and e-way bill files', 'Stock, purchases, expenses and bank matching', 'The website and the phone app'] as $point)
                            <li class="flex gap-2.5"><svg class="mt-0.5 h-4 w-4 shrink-0 text-money-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $point }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-5 border-t border-gray-100 pt-4 text-sm text-gray-600">If you do not renew, nothing is deleted. Old invoices, drafts, reports, returns and downloads stay open.</p>
                </section>
            @endif

            @if ($payments->isNotEmpty())
                <section aria-labelledby="plan-payments" class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                    <h2 id="plan-payments" class="px-5 sm:px-6 py-4 font-semibold text-gray-900 border-b border-gray-200">Your payments</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($payments as $p)
                            <li class="px-5 sm:px-6 py-3.5 flex flex-wrap items-start justify-between gap-x-6 gap-y-1">
                                <div class="min-w-0">
                                    <p class="font-semibold text-gray-900 tabular-nums">₹{{ inr($p->amount, 0) }} <span class="font-normal text-gray-600">for {{ $p->periodLabel() }}</span></p>
                                    <p class="text-gray-600 tabular-nums">{{ match (true) { (bool) $p->gateway_payment_id => $p->paidWith() . ', paid', (bool) $p->upi_reference => "Reference {$p->upi_reference}, sent", (bool) $p->paid_by => $p->paidWith() . ', added', default => 'For referring friends, started' } }} {{ $p->created_at->format('d M Y') }}</p>
                                    @if ($p->status === 'rejected')
                                        <p class="mt-1 text-danger-700">{{ $p->note ?: 'We could not find this payment.' }} If the amount left your account, write to <a class="underline" href="mailto:{{ $email }}">{{ $email }}</a>.</p>
                                    @endif
                                    @if ($p->status === 'refunded')
                                        <p class="mt-1 text-gray-700">{{ $p->statusLabel() }} on {{ $day($p->refunded_on) }}{{ $p->refund_reference ? ', reference ' . $p->refund_reference : '' }}. {{ $p->refund_reason }}</p>
                                    @endif
                                </div>
                                <div class="sm:text-right">
                                    <p class="font-semibold {{ ['approved' => 'text-money-700', 'rejected' => 'text-danger-700'][$p->status] ?? 'text-gray-700' }}">{{ $p->statusLabel() }}</p>
                                    @if ($p->starts_on && $p->status === 'approved')<p class="text-gray-600">{{ $day($p->starts_on) }} to {{ $day($p->ends_on) }}</p>@endif
                                    @if (($p->status === 'approved' || $p->invoice_number) && (float) $p->amount > 0 && ! \App\Support\Team::isMember())<a href="{{ route('plan.receipt', $p) }}" class="inline-flex min-h-[32px] items-center font-semibold text-brand-700 hover:underline">Download {{ $p->documentLabel() }}</a>@endif
                                    @if ($p->credit_note_number && ! \App\Support\Team::isMember())<br><a href="{{ route('plan.receipt', [$p, 'credit_note' => 1]) }}" class="inline-flex min-h-[32px] items-center font-semibold text-brand-700 hover:underline">Download GST credit note</a>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <p class="text-sm text-gray-600">
                Questions about a payment? Write to <a href="mailto:{{ $email }}" class="font-semibold text-brand-700 hover:underline">{{ $email }}</a>.
                @if ($status['state'] !== 'lifetime' && \App\Support\Team::can('referrals.index'))
                    <a href="{{ route('referrals.index') }}" class="font-semibold text-brand-700 hover:underline">Refer a friend</a> and get 1 month of the plan at no charge once {{ \App\Services\ReferralRewards::friends() }} have joined and issued an invoice.
                @endif
                See the <a href="{{ route('pages.refund') }}" class="font-semibold text-brand-700 hover:underline">refund policy</a>.
            </p>
        </div>
    </div>
    @if ($online)@include('plan.partials.script')@endif
</x-app-layout>
