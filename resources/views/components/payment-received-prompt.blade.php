@props(['invoice', 'thenReview' => false])

{{--
    Asked once, right after an invoice is issued: has the customer paid?

    Yes (in full or part) records a normal payment through the same route as
    the "Record payment" form (receipt number, duplicate checks, books lock),
    so nothing here can book money the form would refuse. "Not yet" leaves the
    invoice unpaid and offers the next step: send it to the customer.

    Owners and admins can stop the question for the business; it is turned
    back on in Company settings > Invoice defaults.
--}}
@php
    $balance = round((float) $invoice->balance, 2);
    $methods = config('payment_methods.methods', []);
    $today = now()->toDateString();
    $minDate = $invoice->invoice_date?->toDateString() ?? $today;
    $waLink = $invoice->whatsAppShareLink('share');
    $membership = \App\Support\Team::membership();
    $canTurnOff = $membership === null || \App\Models\CompanyMember::allows($membership->role, 'companies.ask-payment-off');
    $customerName = $invoice->billedCustomer()?->name ?? $invoice->customer?->name;
    $alreadyPaid = (float) $invoice->paid_amount > 0.004;
    $refHints = ['upi' => 'UPI transaction ID', 'neft' => 'UTR number', 'rtgs' => 'UTR number', 'imps' => 'IMPS reference', 'cheque' => 'Cheque number', 'card' => 'Card slip number'];
@endphp

<div x-data="{
        open: false,
        step: 'ask',
        full: true,
        amount: @js(plain_amount($balance)),
        method: 'cash',
        dontAsk: false,
        balance: {{ $balance }},
        refHints: @js($refHints),
        choose(full) {
            this.full = full;
            this.amount = full ? @js(plain_amount($balance)) : '';
            this.step = 'pay';
            this.$nextTick(() => (full ? this.$refs.method : this.$refs.amount)?.focus());
        },
        finish() {
            if (this.dontAsk) {
                fetch(@js(route('companies.ask-payment-off')), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
                }).catch(() => {});
            }
            this.open = false;
            window.dispatchEvent(new CustomEvent('payment-prompt-done'));
        },
        get tooMuch() { return parseFloat(this.amount) > this.balance + 0.001; },
     }"
     x-init="setTimeout(() => open = true, 400)"
     x-show="open"
     x-cloak
     @keydown.escape.window="if (open) finish()"
     class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="paid-prompt-title">

    <div x-show="open" x-transition.opacity @click="finish()" class="absolute inset-0 bg-gray-900/50"></div>

    <div x-show="open" x-transition
         class="relative w-full sm:max-w-md max-h-[92vh] overflow-y-auto bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-black/10">

        <div class="px-5 pt-5 pb-4 border-b border-gray-100">
            <div class="flex items-start gap-3">
                <span class="shrink-0 w-10 h-10 rounded-full bg-money-50 text-money-700 flex items-center justify-center" aria-hidden="true">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm text-gray-500">{{ ucfirst($invoice->docWord()) }} {{ $invoice->invoice_number }} issued</p>
                    <h2 id="paid-prompt-title" class="text-lg font-semibold text-gray-900 leading-snug">
                        {{ $alreadyPaid ? 'Has ' . $customerName . ' paid the balance?' : 'Has ' . $customerName . ' paid?' }}
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-600">
                        {{ $alreadyPaid ? 'Balance' : 'Amount' }} <span class="font-mono font-semibold text-gray-900 tabular-nums">₹{{ inr($balance) }}</span>
                        @if ($invoice->due_date && $invoice->due_date->gt($invoice->invoice_date))
                            · due {{ $invoice->due_date->format('d M Y') }}
                        @endif
                    </p>
                </div>
            </div>
        </div>

        {{-- Step 1: the question --}}
        <div x-show="step === 'ask'" class="p-5 space-y-2.5">
            <button type="button" @click="choose(true)"
                    class="w-full flex items-center justify-between gap-3 rounded-xl border border-gray-200 px-4 py-3 text-left hover:border-brand-600 hover:bg-brand-50 focus:outline-none focus:ring-2 focus:ring-brand-600">
                <span>
                    <span class="block font-semibold text-gray-900">Yes, paid in full</span>
                    <span class="block text-sm text-gray-500">Record ₹{{ inr($balance) }} and issue a receipt</span>
                </span>
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <button type="button" @click="choose(false)"
                    class="w-full flex items-center justify-between gap-3 rounded-xl border border-gray-200 px-4 py-3 text-left hover:border-brand-600 hover:bg-brand-50 focus:outline-none focus:ring-2 focus:ring-brand-600">
                <span>
                    <span class="block font-semibold text-gray-900">Part payment</span>
                    <span class="block text-sm text-gray-500">Record what was received; the rest stays due</span>
                </span>
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <button type="button" @click="step = 'later'"
                    class="w-full flex items-center justify-between gap-3 rounded-xl border border-gray-200 px-4 py-3 text-left hover:border-gray-400 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand-600">
                <span>
                    <span class="block font-semibold text-gray-900">Not yet</span>
                    <span class="block text-sm text-gray-500">Keep it in Unpaid until the money comes in</span>
                </span>
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>

        {{-- Step 2: what was received --}}
        <form x-show="step === 'pay'" x-cloak method="POST" action="{{ route('invoices.payments', $invoice) }}" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="from_issue_prompt" value="1">
            @if ($thenReview)
                <input type="hidden" name="then_review" value="1">
            @endif

            <div>
                <label for="pp-amount" class="block text-sm font-medium text-gray-700">Amount received (₹)</label>
                <input x-ref="amount" id="pp-amount" name="amount" type="number" inputmode="decimal" step="0.01" min="0.01" max="{{ $balance }}" required
                       x-model="amount" :readonly="full"
                       :class="full ? 'bg-gray-50' : ''"
                       class="mt-1 block w-full h-11 border-gray-300 rounded-md shadow-sm text-right font-mono text-base focus:border-brand-600 focus:ring-brand-600">
                <p x-show="tooMuch" x-cloak class="mt-1 text-xs font-medium text-danger-700">More than the ₹{{ inr($balance) }} owed on this invoice.</p>
                <button type="button" x-show="full" @click="full = false; $nextTick(() => $refs.amount.select())" class="mt-1 text-xs font-medium text-brand-700 hover:underline">Change amount</button>
            </div>

            <fieldset>
                <legend class="block text-sm font-medium text-gray-700">How was it paid?</legend>
                <div class="mt-1.5 grid grid-cols-4 gap-1.5">
                    @foreach ($methods as $code => $m)
                        <label class="relative">
                            <input type="radio" name="method" value="{{ $code }}" x-model="method" class="peer sr-only" @if ($loop->first) x-ref="method" @endif>
                            <span class="flex h-10 items-center justify-center rounded-md border border-gray-300 text-sm text-gray-700 cursor-pointer peer-checked:border-brand-700 peer-checked:bg-brand-50 peer-checked:text-brand-800 peer-checked:font-semibold peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600">{{ $m['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="pp-date" class="block text-sm font-medium text-gray-700">Date received</label>
                    <input id="pp-date" name="received_at" type="date" value="{{ $today < $minDate ? $minDate : $today }}" min="{{ $minDate }}" max="{{ $today }}" required
                           class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                </div>
                <div x-show="method !== 'cash'" x-cloak>
                    <label for="pp-ref" class="block text-sm font-medium text-gray-700">Reference <span class="font-normal text-gray-400">(optional)</span></label>
                    <input id="pp-ref" name="reference_number" type="text" maxlength="80" :placeholder="refHints[method] || ''"
                           class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm font-mono text-sm focus:border-brand-600 focus:ring-brand-600">
                </div>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <button type="button" @click="step = 'ask'" class="h-11 px-4 rounded-md border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">Back</button>
                <button type="submit" :disabled="!amount || parseFloat(amount) <= 0 || tooMuch"
                        class="flex-1 h-11 rounded-md bg-brand-700 text-white text-sm font-semibold hover:bg-brand-800 disabled:opacity-50 disabled:cursor-not-allowed">
                    Save payment and issue receipt
                </button>
            </div>
        </form>

        {{-- Step 3: not paid yet - the next step is to send the bill --}}
        <div x-show="step === 'later'" x-cloak class="p-5 space-y-3">
            <p class="text-sm text-gray-700">
                It stays in <strong>Unpaid</strong>@if ($invoice->due_date && $invoice->due_date->gt($invoice->invoice_date)) and moves to <strong>Overdue</strong> after {{ $invoice->due_date->format('d M Y') }}@endif.
                Record the payment from this page when it comes in.
            </p>
            @if ($waLink)
                <a href="{{ $waLink }}" target="_blank" rel="noopener" @click="finish()"
                   class="w-full h-11 inline-flex items-center justify-center gap-2 rounded-md bg-money-700 text-white text-sm font-semibold hover:bg-money-800">
                    Send the invoice on WhatsApp
                </a>
            @endif
            <a href="{{ route('invoices.pdf', $invoice) }}" @click="finish()"
               class="w-full h-11 inline-flex items-center justify-center rounded-md border border-gray-300 text-sm font-medium text-gray-800 hover:bg-gray-50">
                Download PDF
            </a>
            <button type="button" @click="finish()" class="w-full h-10 text-sm font-medium text-gray-600 hover:text-gray-900">Done</button>
        </div>

        <div class="px-5 py-3 border-t border-gray-100 flex items-center justify-between gap-3 text-xs text-gray-500">
            @if ($canTurnOff)
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" x-model="dontAsk" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                    Don't ask after issuing
                </label>
            @else
                <span></span>
            @endif
            <button type="button" @click="finish()" class="font-medium text-gray-600 hover:text-gray-900" x-show="step === 'ask'">Skip</button>
        </div>
    </div>
</div>
