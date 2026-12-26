@php
    $price = (int) config('billing.price');
    $payee = config('billing.payee');
    $email = config('billing.email');
    $day = fn ($d) => $d->format('d M Y');

    // [tone, heading, line under it]
    [$tone, $heading, $detail] = match ($status['state']) {
        'lifetime' => ['money', 'No subscription fee, for life', 'You earned this by referring a friend. Make as many invoices and quotations as you like.'],
        'paid' => [$status['ending_soon'] ? 'accent' : 'money', 'Plan active until ' . $day($status['ends_on']),
            $status['ending_soon'] ? 'Renew now and the new period starts the day after. You lose no days.' : 'Make as many invoices and quotations as you like. You can pay for more months at any time, and they are added to the end.'],
        'checking' => ['brand', 'We are checking your payment', 'You can issue invoices and make quotations in the meantime. We will email you when it is confirmed.'],
        'notice' => ['brand', 'Nothing to pay until ' . $day($status['notice_until']),
            "You registered early. After that date the plan is needed once you have issued {$status['included']} invoices or made {$status['quotes_included']} quotations. You have issued {$status['issued']} and made {$status['quotes']} so far. If you pay before then, your months start on " . $day($status['notice_until']->copy()->addDay()) . '.'],
        'included' => ['brand', "{$status['left']} of {$status['included']} invoices and {$status['quotes_left']} of {$status['quotes_included']} quotations left", 'These come with your account. After them the plan is ₹' . $price . ' a month, GST included. Draft invoices, proforma invoices and delivery challans are not counted.'],
        'needed' => ['accent', $status['ends_on'] ? 'Your plan ended on ' . $day($status['ends_on']) : 'You have used the ' . $status['included'] . ' included invoices',
            ($status['can_quote'] && ! $status['ends_on'] ? "Pay for the plan to issue more. You can still make {$status['quotes_left']} " . \Illuminate\Support\Str::plural('quotation', $status['quotes_left']) . '. ' : 'Pay for the plan to make more. ') . 'Drafts, old invoices, reports and downloads stay open.' . ($draft ? ' Your draft is saved.' : '')],
        default => ['brand', 'No plan is needed yet', 'You can issue invoices as usual. We will tell you here before that changes.'],
    };
    $tones = [
        'money' => 'bg-money-50 border-money-200 text-money-900',
        'brand' => 'bg-brand-50 border-brand-200 text-brand-900',
        'accent' => 'bg-accent-50 border-accent-200 text-accent-900',
    ];
    $chosen = (int) old('months', 1);
    $showPay = $options !== [] && $status['state'] !== 'lifetime';
@endphp
<x-app-layout title="Plan and billing">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'All settings', 'href' => route('settings.index')],
            ['label' => 'Plan and billing'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Plan and billing</h1>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Sent here from a draft: the panel below already says why. --}}
            @unless ($draft && $status['state'] === 'needed')<x-flash />@endunless

            <div class="p-5 border rounded-xl {{ $tones[$tone] }}">
                <h2 class="font-display font-bold text-lg">{{ $heading }}</h2>
                <p class="mt-1 text-sm max-w-3xl">{{ $detail }}</p>
                @if ($draft)
                    <p class="mt-3 text-sm">
                        Waiting to be issued: <a href="{{ route('invoices.show', $draft) }}" class="font-semibold underline underline-offset-2 hover:no-underline">draft for {{ $draft->customer?->name }}, ₹{{ inr($draft->grand_total) }}</a>
                    </p>
                @endif
            </div>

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
                <form method="POST" action="{{ route('plan.store') }}" x-data="{ months: {{ $chosen }}, copied: false }"
                      class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden lg:grid lg:grid-cols-5">
                    @csrf
                    @if ($draft)<input type="hidden" name="invoice" value="{{ $draft->id }}">@endif

                    <div class="p-5 sm:p-8 lg:col-span-3 space-y-7">
                        <fieldset>
                            <legend class="font-semibold text-gray-900">1. Choose how long to pay for</legend>
                            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
                                @foreach ($options as $o)
                                    <label class="relative cursor-pointer">
                                        <input type="radio" name="months" value="{{ $o['months'] }}" x-model.number="months" class="peer sr-only" @checked($o['months'] === $chosen)>
                                        <span class="block rounded-lg ring-1 ring-gray-300 px-3 py-3 text-center peer-checked:ring-2 peer-checked:ring-brand-700 peer-checked:bg-brand-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-600">
                                            <span class="block text-sm text-gray-600">{{ $o['label'] }}</span>
                                            <span class="block mt-0.5 font-semibold text-gray-900 tabular-nums">₹{{ inr($o['amount'], 0) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('months')" class="mt-2" />
                            <p class="mt-2 text-sm text-gray-600">₹{{ $price }} a month, GST included. One plan covers all your businesses and your team.</p>
                        </fieldset>

                        <div>
                            <h2 class="font-semibold text-gray-900">2. Pay {{ $payee }} by UPI</h2>
                            <p class="mt-1 text-sm text-gray-600">Scan the QR code with any UPI app. The amount is filled in for you.</p>
                            <dl class="mt-3 text-sm divide-y divide-gray-100 border-y border-gray-100">
                                <div class="flex items-center justify-between gap-4 py-2.5">
                                    <dt class="text-gray-600">UPI ID</dt>
                                    <dd class="flex items-center gap-2 min-w-0">
                                        <span class="font-semibold text-gray-900 break-all">{{ config('billing.upi_id') }}</span>
                                        <button type="button" @click="copyText(@js(config('billing.upi_id'))).then(ok => { if (ok) { copied = true; setTimeout(() => copied = false, 2000) } })"
                                                class="shrink-0 inline-flex items-center min-h-[36px] px-2.5 rounded-md ring-1 ring-gray-300 text-xs font-semibold text-gray-800 hover:bg-gray-50" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between gap-4 py-2.5">
                                    <dt class="text-gray-600">Paying to</dt>
                                    <dd class="font-semibold text-gray-900 text-right">{{ config('billing.payee') }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div>
                            <label for="upi_reference" class="font-semibold text-gray-900">3. Enter the UPI reference number</label>
                            <p id="upi-ref-hint" class="mt-1 text-sm text-gray-600">12 digits, in the payment details of your UPI app. Some apps call it UTR.</p>
                            <div class="mt-3 flex flex-col sm:flex-row gap-3">
                                <x-text-input id="upi_reference" name="upi_reference" :value="old('upi_reference')" inputmode="numeric" autocomplete="off" maxlength="16" required
                                              aria-describedby="upi-ref-hint" class="w-full sm:w-64 tabular-nums" />
                                <button type="submit" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-md bg-brand-700 hover:bg-brand-800 text-white font-semibold">Send payment details</button>
                            </div>
                            <x-input-error :messages="$errors->get('upi_reference')" class="mt-2" />
                            <p class="mt-2 text-sm text-gray-600">We match it with our bank account and email you once it is confirmed. The plan does not renew by itself and no money is taken automatically.</p>
                        </div>
                    </div>

                    <div class="p-5 sm:p-8 lg:col-span-2 bg-gray-50 border-t lg:border-t-0 lg:border-l border-gray-200 flex flex-col items-center justify-center text-center">
                        @foreach ($options as $o)
                            <div x-show="months === {{ $o['months'] }}" @if ($o['months'] !== $chosen) x-cloak @endif>
                                <img src="{{ $o['qr'] }}" width="240" height="240" alt="UPI QR code to pay ₹{{ inr($o['amount'], 0) }} to {{ $payee }}" class="mx-auto rounded-lg bg-white p-3 ring-1 ring-gray-200">
                                <p class="mt-4 font-display text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ inr($o['amount'], 0) }}</p>
                                <p class="text-sm text-gray-600">for {{ $o['label'] }}</p>
                                <a href="{{ $o['link'] }}" class="sm:hidden mt-4 inline-flex items-center justify-center min-h-[44px] px-5 rounded-md bg-white ring-1 ring-gray-300 text-sm font-semibold text-gray-900">Open my UPI app</a>
                            </div>
                        @endforeach
                        <p class="mt-4 text-sm font-medium text-gray-700">{{ $payee }}</p>
                        <p class="sm:hidden mt-1 text-xs text-gray-600">If your app does not accept the link, copy the UPI ID and pay the amount shown.</p>
                    </div>
                </form>
            @endif

            @if ($payments->isNotEmpty())
                <section aria-labelledby="plan-payments" class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                    <h2 id="plan-payments" class="px-5 sm:px-6 py-4 font-semibold text-gray-900 border-b border-gray-200">Your payments</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($payments as $p)
                            <li class="px-5 sm:px-6 py-3.5 flex flex-wrap items-start justify-between gap-x-6 gap-y-1">
                                <div class="min-w-0">
                                    <p class="font-semibold text-gray-900 tabular-nums">₹{{ inr($p->amount, 0) }} <span class="font-normal text-gray-600">for {{ $p->periodLabel() }}</span></p>
                                    <p class="text-gray-600 tabular-nums">{{ $p->upi_reference ? "Reference {$p->upi_reference}, sent" : 'For referring friends, started' }} {{ $p->created_at->format('d M Y') }}</p>
                                    @if ($p->status === 'rejected')
                                        <p class="mt-1 text-danger-700">{{ $p->note ?: 'We could not find this payment.' }} If the amount left your account, write to <a class="underline" href="mailto:{{ $email }}">{{ $email }}</a>.</p>
                                    @endif
                                </div>
                                <div class="sm:text-right">
                                    <p class="font-semibold {{ ['approved' => 'text-money-700', 'rejected' => 'text-danger-700'][$p->status] ?? 'text-gray-700' }}">{{ $p->statusLabel() }}</p>
                                    @if ($p->starts_on)<p class="text-gray-600">{{ $day($p->starts_on) }} to {{ $day($p->ends_on) }}</p>@endif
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
</x-app-layout>
