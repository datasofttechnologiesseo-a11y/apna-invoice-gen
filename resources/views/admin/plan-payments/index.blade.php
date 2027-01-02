<x-layouts.admin title="Subscription payments" subtitle="{{ \App\Services\Razorpay::ready() ? 'Online payments confirm themselves. Only payments under To check need you' : 'Match each UPI reference with the bank account, then confirm it' }}">
    @if ($errors->any())<x-flash type="error" :message="$errors->first()" :auto="false" />@endif

    @include('admin.partials.subscription-tabs')
    @include('admin.partials.subscription-figures')

    <div class="my-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="Payment status">
            @foreach (['pending' => 'To check', 'approved' => 'Confirmed', 'rejected' => 'Not found', 'refunded' => 'Refunded'] as $key => $label)
                <a href="{{ route('admin.plan-payments.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif
                   class="inline-flex items-center min-h-[40px] px-4 rounded-lg text-sm font-semibold {{ $status === $key ? 'bg-gray-900 text-white' : 'bg-white ring-1 ring-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
            @endforeach
        </nav>
        @if (\App\Services\PlanInvoice::ready())
            <form method="GET" action="{{ route('admin.plan-payments.export') }}" class="flex flex-wrap items-center gap-2">
                <label for="gst-month" class="text-sm font-medium text-gray-700">GST invoices for</label>
                <input id="gst-month" type="month" name="month" value="{{ now()->format('Y-m') }}" required class="h-10 rounded-lg border-gray-300 text-sm">
                <button class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-white ring-1 ring-gray-300 hover:bg-gray-50 text-gray-800 text-sm font-semibold">Download CSV</button>
            </form>
        @endif
    </div>

    @if (! \App\Services\PlanService::canBePaid())
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">The plan is switched off: set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in the server's .env file to take payments.</p>
    @elseif (! \App\Services\Razorpay::ready())
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">{{ \App\Services\Razorpay::testKeyOnLive() ? 'RAZORPAY_KEY_ID is a test key, so online payment is off. Use the live key.' : 'Online payment is off, so every payment is checked by hand. Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in the server\'s .env file and payments confirm themselves.' }}</p>
    @elseif (config('billing.razorpay_webhook_secret') === '')
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">RAZORPAY_WEBHOOK_SECRET is not set. Payments still confirm themselves, but one where the customer closed the page can take up to 5 minutes.</p>
    @endif

    @if ($problem = \App\Services\OnlinePayments::problem())
        <p role="alert" class="mb-4 rounded-lg border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800"><strong>Customers may not be able to pay.</strong> The last time we asked Razorpay, it failed: {{ $problem }}. If it goes on, check the keys and the IP whitelist in the Razorpay dashboard.</p>
    @endif

    @if ($lookAt->isNotEmpty())
        <section aria-labelledby="look-at" class="mb-4 rounded-xl border border-danger-200 bg-white" data-look-at>
            <h2 id="look-at" class="border-b border-danger-100 px-4 py-3 font-semibold text-danger-800 sm:px-5">Online payments to look at ({{ $lookAt->count() }})</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($lookAt as $o)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900">₹{{ inr($o->amount, 0) }} asked for, payment ID <span class="select-all break-all">{{ $o->gateway_payment_id }}</span></p>
                            <p class="text-gray-600">{{ ['mismatch' => 'The amount paid does not match. Refund it in Razorpay, or add the months by hand.', 'no_account' => 'The account was closed meanwhile. Refund it in Razorpay.'][$o->status] ?? 'Paid, but Razorpay has not confirmed it yet.' }}
                                @if ($o->user)<a href="{{ route('admin.users.show', $o->user) }}" class="font-medium text-brand-700 hover:underline">{{ $o->user->name }}</a>@endif</p>
                        </div>
                        <form method="POST" action="{{ route('admin.plan-orders.update', $o) }}" class="flex flex-wrap gap-2">
                            @csrf
                            @if ($o->status === 'open')<button name="do" value="check" class="min-h-[40px] rounded-lg bg-brand-700 px-4 font-semibold text-white hover:bg-brand-800">Check again</button>@endif
                            <button name="do" value="done" class="min-h-[40px] rounded-lg bg-white px-4 font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">Done</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (\App\Services\PlanService::canBePaid() && ! \App\Services\PlanInvoice::ready())
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">Customers get a plain receipt until BILLING_GSTIN and BILLING_ADDRESS are set in the server's .env file. Once set, payments confirmed before get their GST invoice by email the next morning.</p>
    @endif

    <ul class="bg-white rounded-xl border border-gray-200 shadow-sm divide-y divide-gray-100">
        @forelse ($payments as $p)
            <li class="p-4 sm:px-5 lg:flex lg:items-center lg:justify-between lg:gap-6">
                <div class="min-w-0 text-sm">
                    <p class="font-semibold text-gray-900 text-base tabular-nums">₹{{ inr($p->amount, 0) }} <span class="font-normal text-gray-600 text-sm">for {{ $p->periodLabel() }}</span></p>
                    <p class="mt-0.5 tabular-nums text-gray-900">@if ($p->upi_reference) UPI reference <strong class="select-all">{{ $p->upi_reference }}</strong> @else {{ $p->paidWith() }} @endif</p>
                    <p class="mt-0.5 text-gray-600 break-words">
                        @if ($p->user)
                            <a href="{{ route('admin.users.show', $p->user) }}" class="font-medium text-brand-700 hover:underline">{{ $p->user->name }}</a>, {{ $p->user->email }}{{ $p->user->phone ? ', ' . $p->user->phone : '' }}
                        @else
                            Account closed
                        @endif
                    </p>
                    <p class="mt-0.5 text-gray-500">
                        {{ match (true) { (bool) $p->gateway_payment_id => 'Paid', (bool) $p->paid_by => 'Added', default => 'Sent' } }} {{ $p->created_at->format('d M Y, g:i A') }}@if ($p->ends_on). Plan {{ $p->starts_on->format('d M Y') }} to {{ $p->ends_on->format('d M Y') }}@endif
                        @if ($p->note). Note: {{ $p->note }}@endif
                        @if ($p->admin_note). Your note: {{ $p->admin_note }}@endif
                        @if ($p->invoice_number)<br>GST invoice {{ $p->invoice_number }}, {{ $p->invoice_date->format('d M Y') }}@endif
                        @if ($p->refunded_on)<br>{{ $p->statusLabel() }} {{ $p->refunded_on->format('d M Y') }}{{ $p->refund_reference ? ', reference ' . $p->refund_reference : '' }}. Reason: {{ $p->refund_reason }}@endif
                    </p>
                </div>
                @if (in_array($p->status, ['approved', 'refunded'], true))
                    <div class="mt-3 flex shrink-0 flex-wrap items-start gap-x-4 gap-y-2 text-sm lg:mt-0 lg:max-w-md lg:justify-end">
                        @if ((float) $p->amount > 0 && ($p->status === 'approved' || $p->invoice_number))<a href="{{ route('admin.plan-payments.document', $p) }}" class="inline-flex min-h-[40px] items-center font-semibold text-brand-700 hover:underline">{{ ucfirst($p->documentLabel()) }}</a>@endif
                        @if ($p->credit_note_number)<a href="{{ route('admin.plan-payments.document', [$p, 'credit_note' => 1]) }}" class="inline-flex min-h-[40px] items-center font-semibold text-brand-700 hover:underline">Credit note {{ $p->credit_note_number }}</a>@endif
                        @if ($p->canRefund())
                            <details class="w-full sm:w-auto">
                                <summary class="inline-flex min-h-[40px] cursor-pointer items-center font-semibold text-gray-700 hover:underline">{{ (float) $p->amount > 0 ? 'Refund' : 'Take back' }}</summary>
                                <form method="POST" action="{{ route('admin.plan-payments.refund', $p) }}" class="mt-2 grid gap-2 rounded-lg bg-gray-50 p-3 ring-1 ring-gray-200" x-data="{ busy: false }"
                                      @submit="if (busy || ! confirm(@js(($p->gateway_payment_id ? 'Send ₹' . inr($p->amount, 0) . ' back and email the customer?' : 'Record this and email the customer?') . ' Their subscription becomes shorter by ' . $p->periodLabel() . '. This cannot be undone.'))) { $event.preventDefault() } else { busy = true }">
                                    @csrf
                                    <p class="text-gray-700">{{ $p->gateway_payment_id ? '₹' . inr($p->amount, 0) . ' goes back to the customer through Razorpay as soon as you press Refund' . ($p->invoice_number ? ', and the GST credit note is made.' : '.') : ((float) $p->amount > 0 ? 'First send ₹' . inr($p->amount, 0) . ' back from your UPI app or bank. This only records it' . ($p->invoice_number ? ' and makes the GST credit note.' : '.') : 'Takes these months off the subscription.') }}</p>
                                    @if ((float) $p->amount > 0)
                                        <select name="refund_for" required aria-label="Why it is refunded" class="h-10 rounded-lg border-gray-300 text-sm">
                                            <option value="">Why is it refunded?</option>
                                            @if ($until = $p->refundableUntil())<option value="policy">Asked within {{ config('billing.refund_days') }} days, by {{ $until->format('d M Y') }}</option>@endif
                                            <option value="mistake">Paid twice or charged by mistake</option>
                                        </select>
                                        <p class="text-xs text-gray-600">{{ $until ? 'The customer had to ask by ' . $until->format('d M Y') . '. After that there is no refund.' : 'Refund policy: 1 month is not refundable, unless it was paid by mistake.' }}</p>
                                    @else
                                        <input type="hidden" name="refund_for" value="mistake">
                                    @endif
                                    <input name="refund_reason" required maxlength="120" aria-label="Reason, shown to the customer" placeholder="Reason, shown to the customer" class="h-10 rounded-lg border-gray-300 text-sm">
                                    @if ((float) $p->amount > 0 && ! $p->gateway_payment_id)<input name="refund_reference" maxlength="40" aria-label="Refund reference number" placeholder="Refund reference number" class="h-10 rounded-lg border-gray-300 text-sm">@endif
                                    <button :disabled="busy" class="min-h-[40px] rounded-lg bg-danger-700 px-4 font-semibold text-white hover:bg-danger-800 disabled:opacity-60">{{ match (true) { (bool) $p->gateway_payment_id => 'Refund ₹' . inr($p->amount, 0), (float) $p->amount > 0 => 'Record refund', default => 'Take back months' } }}</button>
                                </form>
                            </details>
                        @elseif ($p->status === 'approved' && (float) $p->amount > 0)
                            <span class="inline-flex min-h-[40px] items-center text-gray-500">To refund, take back the later period first</span>
                        @endif
                    </div>
                @endif
                @if (in_array($p->status, ['pending', 'rejected'], true) && $p->user)
                    <div class="mt-3 lg:mt-0 flex flex-wrap items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('admin.plan-payments.approve', $p) }}" class="flex flex-wrap items-center gap-2" x-data="{ busy: false }" @submit="if (busy || ! confirm(@js('Is the money from ' . $p->user->name . ' in the bank? The subscription starts and the customer is emailed.'))) { $event.preventDefault() } else { busy = true }">
                            @csrf
                            <select name="months" aria-label="Months the money received covers" class="h-10 rounded-lg border-gray-300 text-sm">
                                @foreach (collect(config('billing.months'))->push($p->months)->unique()->sort() as $m)<option value="{{ $m }}" @selected($m === $p->months)>₹{{ inr($m === $p->months ? $p->amount : \App\Services\PlanService::amount($m), 0) }}, {{ $m }} {{ \Illuminate\Support\Str::plural('month', $m) }}</option>@endforeach
                            </select>
                            <button :disabled="busy" class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-money-700 hover:bg-money-800 text-white text-sm font-semibold">Money received</button>
                        </form>
                        @if ($p->status === 'pending')
                            <form method="POST" action="{{ route('admin.plan-payments.reject', $p) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <input name="note" maxlength="200" aria-label="Note for the customer" placeholder="Note for the customer" class="h-10 w-52 rounded-lg border-gray-300 text-sm">
                                <button class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-white ring-1 ring-gray-300 hover:bg-gray-50 text-gray-800 text-sm font-semibold">Not found</button>
                            </form>
                        @endif
                    </div>
                @endif
            </li>
        @empty
            <li class="px-4 py-10 text-center text-gray-500">{{ $status === 'pending' ? 'No payments to check.' : 'Nothing here yet.' }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $payments->links() }}</div>
</x-layouts.admin>
