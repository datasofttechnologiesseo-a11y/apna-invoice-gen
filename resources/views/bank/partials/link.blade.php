{{-- Any open invoice, found by number, name or amount: the customer's for
     money in, the supplier's for money out. --}}
@php
    $payQuery = http_build_query(['pay_amount' => $line->credit, 'pay_date' => $line->txn_date->toDateString(),
        'pay_method' => \App\Services\BankSettlement::method($line->description . ' ' . $line->reference), 'pay_ref' => $line->reference]);
@endphp
<form id="link-{{ $line->id }}" x-show="panel === 'link'" x-cloak method="POST" action="{{ route('bank.lines.match', $line) }}" class="mt-2 p-3 rounded-lg bg-gray-50 ring-1 ring-gray-200">
    @csrf
    <template x-if="panel === 'link' && fits.length">
        <div class="space-y-3">
            <div>
                <label for="find-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Find the invoice</label>
                <input type="search" id="find-{{ $line->id }}" x-model="find" @keydown.enter.prevent autocomplete="off" placeholder="{{ $in ? 'Customer' : 'Supplier' }}, invoice number or amount" class="{{ $field }}">
            </div>
            <div class="max-h-60 overflow-y-auto -mx-1 px-1 py-px space-y-1.5">
                <template x-for="i in shown" :key="i.key">
                    <label class="flex items-start gap-2 rounded-md px-2 py-2 bg-white ring-1 ring-gray-200 hover:ring-brand-300 cursor-pointer">
                        <input type="radio" name="candidate" :value="i.key" x-model="picked" required class="mt-1 border-gray-300 text-brand-700 focus:ring-brand-600">
                        <span class="min-w-0 text-sm">
                            <span class="block text-gray-900 break-words" x-text="i.number + ' · ' + i.party"></span>
                            <span class="block text-xs text-gray-500" x-text="i.date + ' · balance ₹' + money(i.balance) + (Math.abs(i.balance - amount) < 0.005 ? ' · full balance' : ' · ₹' + money(i.balance - amount) + ' stays due')"></span>
                        </span>
                    </label>
                </template>
                <p x-show="!shown.length" class="text-sm text-gray-600">No open invoice matches this search.</p>
                <p x-show="hits.length > shown.length" class="text-xs text-gray-500" x-text="(hits.length - shown.length) + ' more. Type a name or number to narrow it down.'"></p>
            </div>
            @if (! empty($alreadyEntered))
                <p class="p-2 text-xs text-accent-900 bg-accent-50 border border-accent-200 rounded-md">{{ $alreadyEntered }}</p>
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <button :disabled="!picked" class="{{ $save }}">{{ $in ? 'Record receipt and match' : 'Record payment and match' }}</button>
                <button type="button" @click="panel = ''" class="{{ $cancel }}">Cancel</button>
            </div>
        @if ($in)
            <a x-show="picked" :href="'{{ url('/invoices') }}/' + String(picked).split('#')[1] + '?{{ $payQuery }}#record-payment'" class="inline-flex items-center min-h-[32px] text-xs font-semibold text-brand-700 hover:underline">TDS was deducted? Enter it on the invoice</a>
        @endif
        </div>
    </template>
    <div x-show="!fits.length" class="text-sm text-gray-700">
        No open invoice dated on or before {{ $line->txn_date->format('d M Y') }} has ₹{{ inr($line->amount()) }} or more due.
        {{ $in ? 'For a new sale, create the invoice.' : 'For a new purchase, add the purchase invoice.' }}
    </div>
    @if ($in && \App\Services\CustomerAdvances::available())
        <p class="mt-2 text-xs text-gray-600">One payment for several invoices? <a href="{{ route('advances.create', ['bank_line' => $line->id]) }}" class="font-semibold text-brand-700 hover:underline">Record it as a customer advance</a>, then set it against each invoice.</p>
    @endif
</form>
