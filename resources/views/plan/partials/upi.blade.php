{{-- Without Razorpay keys: pay by UPI, send the reference, and we match it with the bank. --}}
<form method="POST" action="{{ route('plan.store') }}" x-data="{ months: {{ $chosen }}, copied: false }" x-show="pay" @if ($folded) x-cloak @endif
      class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden lg:grid lg:grid-cols-5">
    @csrf
    @if ($draft)<input type="hidden" name="invoice" value="{{ $draft->id }}">@endif
    <div class="border-b border-gray-200 px-5 py-4 sm:px-8 lg:col-span-5">
        <h2 class="font-display text-lg font-extrabold text-gray-900">{{ match (true) { (bool) $waiting => 'Pay for more months', $status['state'] === 'paid' => 'Add more months', default => $verb . ' in 3 steps' } }}</h2>
        @if ($status['state'] === 'notice' && ! $waiting)<p class="mt-1 text-sm text-gray-600">Pay now and your months start on {{ $day($status['notice_until']->copy()->addDay()) }}, after the days you already have.</p>@endif
    </div>

    <div class="p-5 sm:p-8 lg:col-span-3 space-y-7">
        @include('plan.partials.months')

        <div>
            <h2 class="font-semibold text-gray-900">2. Pay {{ $payee }} by UPI</h2>
            <p class="mt-1 text-sm text-gray-600">Scan the QR code with any UPI app. The amount is filled in for you.</p>
            {{-- On a phone the QR code is of little use: open the app with the amount instead. --}}
            @foreach ($options as $o)
                <a href="{{ $o['link'] }}" x-show="months === {{ $o['months'] }}" @if ($o['months'] !== $chosen) x-cloak @endif
                   class="sm:hidden mt-3 flex min-h-[48px] items-center justify-center rounded-lg bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800">Pay ₹{{ inr($o['amount'], 0) }} in my UPI app</a>
            @endforeach
            <p class="sm:hidden mt-2 text-xs text-gray-600">If your app does not accept the link, copy the UPI ID and pay the amount shown.</p>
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
            <p class="mt-2 text-sm text-gray-600">We match it with our bank account and email you once it is confirmed. Your subscription does not renew by itself and no money is taken automatically.</p>
        </div>
    </div>

    <div class="p-5 sm:p-8 lg:col-span-2 bg-gray-50 border-t lg:border-t-0 lg:border-l border-gray-200 flex flex-col items-center justify-center text-center">
        <img src="{{ asset('brand/dst-logo.webp') }}" width="932" height="320" alt="{{ $payee }}" class="mb-5 h-auto w-44 rounded-lg bg-white px-3 py-2.5 ring-1 ring-gray-200">
        @foreach ($options as $o)
            <div x-show="months === {{ $o['months'] }}" @if ($o['months'] !== $chosen) x-cloak @endif>
                <img src="{{ $o['qr'] }}" width="240" height="240" alt="UPI QR code to pay ₹{{ inr($o['amount'], 0) }} to {{ $payee }}" class="mx-auto rounded-lg bg-white p-3 ring-1 ring-gray-200">
                <p class="mt-4 font-display text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ inr($o['amount'], 0) }}</p>
                <p class="text-sm text-gray-600">for {{ $o['label'] }}, GST included</p>
                @if ($o['save'])<p class="mt-1 text-sm font-semibold text-money-800"><s class="font-normal text-gray-600">₹{{ inr($o['full'], 0) }}</s> You save ₹{{ inr($o['save'], 0) }}</p>@endif
            </div>
        @endforeach
        <p class="mt-4 text-sm font-medium text-gray-700">{{ $payee }}</p>
    </div>
</form>
