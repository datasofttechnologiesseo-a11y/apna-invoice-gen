{{-- Pay on this page in the Razorpay window. The subscription starts by itself. --}}
<section x-data="planPay(@js(['start' => route('plan.checkout'), 'confirm' => route('plan.checkout.confirm'), 'plan' => route('plan.index'), 'months' => $chosen, 'invoice' => $draft?->id, 'email' => $email]))"
         x-show="pay" @if ($folded) x-cloak @endif @pageshow.window="if ($event.persisted) busy = false" aria-labelledby="plan-pay" id="pay"
         class="overflow-hidden rounded-xl bg-white ring-1 ring-gray-200 lg:grid lg:grid-cols-5">
    <div class="border-b border-gray-200 px-5 py-4 sm:px-8 lg:col-span-5">
        <h2 id="plan-pay" class="font-display text-lg font-extrabold text-gray-900">{{ match (true) { (bool) $waiting || $confirming => 'Pay for more months', $status['state'] === 'paid' => 'Add more months', default => $verb } }}</h2>
        @if ($status['state'] === 'notice' && ! $waiting)<p class="mt-1 text-sm text-gray-600">Pay now and your months start on {{ $day($status['notice_until']->copy()->addDay()) }}, after the days you already have.</p>@endif
    </div>
    <div class="space-y-7 p-5 sm:p-8 lg:col-span-3">
        @include('plan.partials.months')
    </div>
    <div class="flex flex-col items-center justify-center border-t border-gray-200 bg-gray-50 p-5 text-center sm:p-8 lg:col-span-2 lg:border-l lg:border-t-0">
        <img src="{{ asset('brand/dst-logo.webp') }}" width="932" height="320" alt="{{ $payee }}" class="h-auto w-40 rounded-lg bg-white px-3 py-2.5 ring-1 ring-gray-200">
        @foreach ($options as $o)
            <div x-show="months === {{ $o['months'] }}" @if ($o['months'] !== $chosen) x-cloak @endif class="mt-5">
                <p class="font-display text-4xl font-extrabold tabular-nums text-gray-900">₹{{ inr($o['amount'], 0) }}</p>
                <p class="mt-1 text-sm text-gray-600">for {{ $o['label'] }}, GST included</p>
                @if ($o['save'])<p class="mt-1 text-sm font-semibold text-money-800"><s class="font-normal text-gray-600">₹{{ inr($o['full'], 0) }}</s> You save ₹{{ inr($o['save'], 0) }}</p>@endif
            </div>
        @endforeach
        <button type="button" x-show="! note" @click="open()" :disabled="busy" :aria-busy="busy" data-pay-online
                class="mt-5 flex min-h-[52px] w-full max-w-xs items-center justify-center gap-2 rounded-lg bg-brand-700 px-6 text-base font-bold text-white hover:bg-brand-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-70">
            <svg x-show="busy" x-cloak class="h-5 w-5 animate-spin motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span x-text="busy ? step : 'Pay now'">Pay now</span>
        </button>
        <p x-show="error" x-cloak x-text="error" role="alert" class="mt-3 max-w-xs text-sm font-medium text-danger-700"></p>
        <div role="status" class="w-full max-w-xs">
            <template x-if="note">
                <div class="mt-5 rounded-lg bg-brand-50 p-4 text-left ring-1 ring-brand-200">
                    <p class="font-display font-extrabold text-brand-900">Payment received</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-800" x-text="note"></p>
                    <a href="{{ route('plan.index') }}" class="mt-2 inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-800 underline">See my subscription</a>
                </div>
            </template>
        </div>
        <p class="mt-3 text-sm text-gray-700">UPI, card or net banking</p>
        <p class="mt-1 max-w-xs text-xs leading-relaxed text-gray-600">Paid to {{ $payee }} through Razorpay. Your subscription starts at once. It does not renew by itself and no money is taken automatically.</p>
    </div>
</section>
