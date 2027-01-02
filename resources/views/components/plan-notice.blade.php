{{-- What the plan needs from the customer, on the dashboard and the invoice and
     quotation screens: a strip while a few are left or a renewal is near, and a
     subscribe panel once they are used up. A new invoice opens with a popup
     then, so nobody types a whole bill before finding out. --}}
@php
    $line = null;
    $stop = null;
    if (request()->routeIs('dashboard', 'invoices.index', 'invoices.create', 'invoices.edit', 'invoices.show', 'quotations.index', 'quotations.create', 'quotations.edit', 'quotations.show') && auth()->check()) {
        $plan = app(\App\Services\PlanService::class)->forPage(auth()->user());
        $canPay = \App\Support\Team::can('plan.index');
        $price = (int) config('billing.price');
        // Invoices and quotations are counted separately. The dashboard speaks of the one that runs out first.
        $quotes = request()->routeIs('quotations.*') || (request()->routeIs('dashboard') && $plan['quotes_left'] < $plan['left']);
        $limited = in_array($plan['state'], ['included', 'needed'], true);
        $left = $plan[$quotes ? 'quotes_left' : 'left'];
        $word = $quotes ? 'quotation' : 'invoice';
        $ended = $plan['ends_on']?->format('d M Y');
        $overEarly = $plan['early'] && $plan['state'] === 'needed' && ! $ended;
        // The dashboard has its own subscription card for everything short of a stop.
        $strip = ! ($canPay && request()->routeIs('dashboard'));

        if ($limited && ($quotes ? ! $plan['can_quote'] : $plan['state'] === 'needed')) {
            $stop = [
                $overEarly ? rtrim(\App\Services\PlanService::earlyOverMessage($plan['notice_until']), '.') : ($ended ? "Your subscription ended on {$ended}" : "You have used your {$plan[$quotes ? 'quotes_included' : 'included']} included {$word}s"),
                ($ended ? 'Renew' : 'Subscribe') . ($quotes ? ' to make new quotations.' : ' to continue invoicing.'),
                $quotes ? 'You can still open, send and convert the ones you have.' : 'You can still save drafts, and everything you have made stays open.',
            ];
        } else {
            $line = ! $strip ? null : match (true) {
                $limited && $left <= max(2, intdiv($plan[$quotes ? 'quotes_included' : 'included'], 4)) => ["{$left} included " . \Illuminate\Support\Str::plural($word, $left) . ' left.', "After that a subscription is ₹{$price} a month, GST included.", 'See the subscription'],
                $plan['state'] === 'notice' && now()->diffInDays($plan['notice_until']) <= (int) config('billing.notice_days') => [
                    'From ' . $plan['notice_until']->copy()->addDay()->format('d M Y') . ' a subscription is needed for new invoices and quotations.', "It is ₹{$price} a month, GST included.", 'See the subscription'],
                $plan['ending_soon'] => ['Your subscription ends on ' . $ended . '.', 'Renew now and you lose no days.', 'Renew'],
                default => null,
            };
        }
        // Come back to this draft after paying.
        $draft = request()->routeIs('invoices.show', 'invoices.edit') ? request()->route('invoice') : null;
        $subscribeUrl = route('plan.index', $draft instanceof \App\Models\Invoice && $draft->isDraft() ? ['invoice' => $draft->id] : []);
        $button = ($ended ? 'Renew' : 'Subscribe') . " for ₹{$price} a month";
    }
@endphp
@if ($line)
    <div class="bg-accent-50 border-b border-accent-200 text-accent-900 print:hidden" role="status" data-plan-notice>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-between gap-x-6 gap-y-1 text-sm">
            <p><strong class="font-semibold">{{ $line[0] }}</strong> {{ $line[1] }}</p>
            @if ($canPay)<a href="{{ $subscribeUrl }}" class="font-semibold underline underline-offset-2 hover:no-underline py-1">{{ $line[2] }}</a>@endif
        </div>
    </div>
@elseif ($stop)
    <div class="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-6 lg:px-8 print:hidden" data-plan-notice data-plan-stop>
        <section aria-labelledby="plan-stop" class="rounded-2xl bg-gradient-to-br from-brand-800 to-brand-950 p-5 text-white shadow-lg shadow-brand-950/15 sm:flex sm:items-center sm:justify-between sm:gap-8 sm:p-6">
            <div class="min-w-0">
                <h2 id="plan-stop" class="font-display text-lg font-extrabold leading-snug">{{ $stop[0] }}</h2>
                <p class="mt-1 text-sm text-brand-50">{{ $stop[1] }} {{ $canPay ? $stop[2] : 'Ask the owner of the business. You can still save drafts.' }}</p>
            </div>
            @if ($canPay)
                <div class="mt-4 shrink-0 sm:mt-0 sm:text-center">
                    <a href="{{ $subscribeUrl }}" class="inline-flex min-h-[44px] w-full items-center justify-center rounded-lg bg-accent-400 px-5 text-sm font-bold text-accent-950 transition hover:bg-accent-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:w-auto">{{ $button }}</a>
                    <p class="mt-1.5 text-center text-xs text-brand-50">GST included, paid {{ config('billing.pay_by') }}</p>
                </div>
            @endif
        </section>
    </div>
    @if ($canPay && request()->routeIs('invoices.create'))
        <div x-data="{ open: false,
                 init() { try { this.open = sessionStorage.getItem('planAsked') !== '1' } catch (e) { this.open = true } if (this.open) this.$nextTick(() => this.$refs.go.focus()) },
                 close() { this.open = false; try { sessionStorage.setItem('planAsked', '1') } catch (e) {} } }"
             x-show="open" x-cloak @keydown.escape.window="open && close()"
             class="fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-center print:hidden" role="dialog" aria-modal="true" aria-labelledby="plan-ask">
            <div class="absolute inset-0 bg-gray-950/60" @click="close()"></div>
            <div class="relative max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl bg-white shadow-2xl">
                <div class="bg-gradient-to-br from-brand-800 to-brand-950 px-6 py-6 text-white">
                    <h2 id="plan-ask" class="font-display text-xl font-extrabold leading-snug">{{ $stop[0] }}</h2>
                    <p class="mt-1.5 text-sm text-brand-50">{{ $stop[1] }}</p>
                    <p class="mt-4"><span class="font-display text-4xl font-extrabold tabular-nums">₹{{ $price }}</span> <span class="text-sm text-brand-50">a month, GST included</span></p>
                </div>
                <div class="px-6 py-5">
                    <ul class="space-y-2.5 text-sm text-gray-700">
                        @foreach (['As many invoices and quotations as you need', 'All your businesses and your team on one subscription', 'Pay ' . config('billing.pay_by') . ' and continue at once', 'No automatic payments. You renew when you choose'] as $point)
                            <li class="flex gap-2.5"><svg class="mt-0.5 h-4 w-4 shrink-0 text-money-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $point }}</li>
                        @endforeach
                    </ul>
                    <a x-ref="go" href="{{ $subscribeUrl }}" class="mt-5 flex min-h-[48px] items-center justify-center rounded-lg bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">{{ $ended ? 'Renew now' : 'Subscribe now' }}</a>
                    <button type="button" @click="close()" class="mt-2 flex min-h-[44px] w-full items-center justify-center rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-100">Save a draft for now</button>
                </div>
            </div>
        </div>
    @endif
@endif
