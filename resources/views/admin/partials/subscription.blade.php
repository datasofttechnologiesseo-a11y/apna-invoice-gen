{{-- One account's subscription, on its user page. $u comes from SubscriptionList::find(). --}}
@php $s = \App\Support\SubscriptionList::describe($u); @endphp
<section id="subscription" class="scroll-mt-24 rounded-xl border border-gray-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-4 sm:px-5">
        <h2 class="font-display font-bold text-gray-900">Subscription</h2>
        <div class="flex flex-wrap gap-2"><x-admin.subscription-actions :u="$u" :s="$s" /></div>
    </div>
    <dl class="grid grid-cols-2 gap-4 px-4 py-4 text-sm sm:px-5 lg:grid-cols-5">
        <div class="col-span-2 lg:col-span-1"><dt class="mb-1 text-xs text-gray-500">Status</dt><dd><x-admin.subscription-status :s="$s" /></dd></div>
        <div><dt class="mb-1 text-xs text-gray-500">Started</dt><dd><x-admin.when :at="$s['start']" /></dd></div>
        <div><dt class="mb-1 text-xs text-gray-500">Ends</dt><dd><x-admin.when :at="$s['end']" empty="No end date" /></dd></div>
        <div><dt class="mb-1 text-xs text-gray-500">Total paid</dt><dd class="tabular-nums text-gray-900">₹{{ inr($s['paid'], 0) }}</dd></div>
        <div><dt class="mb-1 text-xs text-gray-500">Next reminder</dt><dd><x-admin.when :at="$s['next_reminder']" :empty="$u->email_verified_at ? 'None due' : 'Email not verified'" /></dd></div>
    </dl>
    @if ($s['can_add'])
        <details class="border-t border-gray-100" @if ($errors->hasAny(['months', 'paid_by', 'admin_note'])) open @endif>
            <summary class="flex min-h-[44px] cursor-pointer items-center px-4 text-sm font-semibold text-brand-700 hover:underline sm:px-5">Add months by hand</summary>
            <form method="POST" action="{{ route('admin.subscriptions.months', $u) }}" class="grid items-end gap-3 px-4 pb-5 sm:grid-cols-2 sm:px-5 lg:grid-cols-[1.4fr_1fr_1.4fr_auto]" x-data="{ busy: false }" @submit="if (! confirm(@js('Add these months for ' . $u->name . ' and email them? This cannot be undone.'))) { $event.preventDefault() } else { busy = true }">
                @csrf
                {{-- The end date this page shows. If it has moved, the months were added already. --}}
                <input type="hidden" name="ends_on" value="{{ $u->plan_ends_on?->toDateString() }}">
                @php $field = 'mt-1 min-h-[40px] w-full rounded-md border-gray-300 text-sm font-normal shadow-sm focus:border-brand-600 focus:ring-brand-600'; @endphp
                <label class="text-xs font-semibold text-gray-600">Months
                    <select name="months" class="{{ $field }}">
                        @foreach (config('billing.months') as $m)
                            <option value="{{ $m }}" @selected((int) old('months') === $m)>{{ $m }} {{ \Illuminate\Support\Str::plural('month', $m) }}, ₹{{ inr(\App\Services\PlanService::amount($m), 0) }}, to {{ \App\Services\PlanService::nextPeriod($u, $m)[1]->format('d M Y') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs font-semibold text-gray-600">Paid by
                    <select name="paid_by" required class="{{ $field }}">
                        <option value="">Choose</option>
                        @foreach (\App\Models\PlanPayment::PAID_BY as $k => $v)<option value="{{ $k }}" @selected(old('paid_by') === $k)>{{ $v }}</option>@endforeach
                    </select>
                </label>
                <label class="text-xs font-semibold text-gray-600">Note, only you see it
                    <input name="admin_note" maxlength="120" value="{{ old('admin_note') }}" placeholder="Bank reference or reason" class="{{ $field }}">
                </label>
                <button :disabled="busy" class="min-h-[40px] rounded-md bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-60">Add months</button>
                <p class="text-xs text-gray-600 sm:col-span-2 lg:col-span-4">Cash and bank transfer are recorded at the price shown with the months, and the customer gets the {{ \App\Services\PlanInvoice::ready() ? 'GST invoice' : 'receipt' }} by email.</p>
                @foreach (array_filter([$errors->first('months'), $errors->first('paid_by'), $errors->first('admin_note')]) as $e)<p class="text-sm text-danger-700 sm:col-span-2 lg:col-span-4">{{ $e }}</p>@endforeach
            </form>
        </details>
    @endif
    <div class="grid border-t border-gray-100 lg:grid-cols-2 lg:divide-x lg:divide-gray-100">
        <div class="px-4 py-4 sm:px-5">
            <h3 class="text-sm font-semibold text-gray-900">Payments and periods</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @forelse ($u->planPayments->sortByDesc('id') as $p)
                    <li class="py-2.5">
                        <p class="flex justify-between gap-3 font-medium text-gray-900"><span>{{ (float) $p->amount > 0 ? '₹' . inr($p->amount, 0) . ' for ' : $p->paidWith() . ', ' }}{{ $p->periodLabel() }}</span><span class="shrink-0 {{ ['approved' => 'text-money-700', 'rejected' => 'text-danger-700'][$p->status] ?? 'text-accent-800' }}">{{ $p->statusLabel() }}</span></p>
                        @if ($p->ends_on)<p class="text-gray-700">{{ \App\Support\SubscriptionList::startOf($p)->format('d M Y, h:i A') }} to {{ $p->ends_on->copy()->endOfDay()->format('d M Y, h:i A') }}</p>@endif
                        <p class="text-xs text-gray-500">{{ $p->upi_reference ? 'Reported' : 'Added' }} {{ $p->created_at->format('d M Y, h:i A') }}{{ (float) $p->amount > 0 ? ', ' . $p->paidWith() : '' }}{{ $p->invoice_number ? ', GST invoice ' . $p->invoice_number : '' }}</p>
                        @if ($p->admin_note)<p class="break-words text-xs text-gray-600">Your note: {{ $p->admin_note }}</p>@endif
                    </li>
                @empty
                    <li class="py-2.5 text-gray-500">No payment yet.</li>
                @endforelse
            </ul>
        </div>
        <div class="border-t border-gray-100 px-4 py-4 sm:px-5 lg:border-t-0">
            <h3 class="text-sm font-semibold text-gray-900">Reminders</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @forelse ($u->planReminders->take(20) as $r)
                    <li class="flex justify-between gap-3 py-2.5"><span class="text-gray-900">{{ $r->label() }}<span class="block text-xs text-gray-500">{{ $r->sent_by ? 'Sent by an admin' : 'Automatic' }}</span></span><span class="text-right"><x-admin.when :at="$r->created_at" />@unless ($r->sent)<span class="block text-xs font-semibold text-danger-700">Not sent, email failed</span>@endunless</span></li>
                @empty
                    <li class="py-2.5 text-gray-500">None sent yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</section>
