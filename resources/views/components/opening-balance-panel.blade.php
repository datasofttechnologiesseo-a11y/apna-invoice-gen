@props(['balance', 'kind', 'store', 'destroy'])
@php
    $isCustomer = $kind === 'customer';
    $field = 'mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600';
    $methods = config('payment_methods.methods', []);
@endphp
<section class="bg-white rounded-xl ring-1 ring-gray-200 shadow-sm p-4 sm:p-5 print:hidden" aria-labelledby="opening-balance-title" x-data="{ open: {{ $errors->hasAny(['amount', 'paid_on', 'method', 'reference_number']) ? 'true' : 'false' }} }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 id="opening-balance-title" class="text-sm font-bold text-gray-900">Opening balance</h2>
            <p class="text-sm text-gray-600 mt-0.5">
                ₹{{ inr($balance['amount']) }} {{ $isCustomer ? 'owed by this customer' : 'owed to this vendor' }} when the books started here.
                @if ($balance['due'] > 0.004)
                    <span class="font-semibold text-accent-800">₹{{ inr($balance['due']) }} still {{ $isCustomer ? 'to receive' : 'to pay' }}.</span>
                @else
                    <span class="font-semibold text-money-700">Settled.</span>
                @endif
            </p>
        </div>
        @if ($balance['due'] > 0.004)
            <button type="button" @click="open = ! open" :aria-expanded="open" class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50">
                {{ $isCustomer ? 'Record payment received' : 'Record payment made' }}
            </button>
        @endif
    </div>

    @if ($balance['due'] > 0.004)
        <form method="POST" action="{{ $store }}" x-show="open" x-cloak class="mt-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @csrf
            <div>
                <x-input-label for="ob_amount" value="Amount (₹)" />
                <input id="ob_amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $balance['due'] }}" inputmode="decimal" value="{{ old('amount', $balance['due']) }}" required class="{{ $field }} text-right tabular-nums">
                <x-input-error :messages="$errors->get('amount')" for="amount" class="mt-1" />
            </div>
            <div>
                <x-input-label for="ob_paid_on" value="Date" />
                <input id="ob_paid_on" name="paid_on" type="date" value="{{ old('paid_on', now('Asia/Kolkata')->toDateString()) }}" max="{{ now('Asia/Kolkata')->toDateString() }}" required class="{{ $field }}">
                <x-input-error :messages="$errors->get('paid_on')" for="paid_on" class="mt-1" />
            </div>
            <div>
                <x-input-label for="ob_method" value="Paid by" />
                <select id="ob_method" name="method" class="{{ $field }}">
                    @foreach ($methods as $key => $m)
                        <option value="{{ $key }}" @selected(old('method', 'neft') === $key)>{{ $m['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="ob_reference" value="Reference" />
                <input id="ob_reference" name="reference_number" type="text" maxlength="80" value="{{ old('reference_number') }}" placeholder="UTR, cheque no." class="{{ $field }}">
            </div>
            <div class="sm:col-span-4 flex justify-end">
                <button type="submit" class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm">Save</button>
            </div>
        </form>
    @endif

    @if ($balance['payments']->isNotEmpty())
        <ul class="mt-4 divide-y divide-gray-100 text-sm">
            @foreach ($balance['payments'] as $p)
                <li class="flex items-center justify-between gap-3 py-2">
                    <span class="text-gray-700">{{ $p->paid_on->format('d M Y') }} · {{ $p->methodLabel() }}@if ($p->reference_number) · <span class="font-mono text-xs">{{ $p->reference_number }}</span>@endif</span>
                    <span class="flex items-center gap-3">
                        <span class="font-mono tabular-nums">₹{{ inr((float) $p->amount) }}</span>
                        <form method="POST" action="{{ $destroy($p) }}" onsubmit="return confirm('Remove this entry?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                        </form>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
