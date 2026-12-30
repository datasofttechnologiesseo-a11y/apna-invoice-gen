{{-- What money in can be: a payment on an invoice, a new sale, an advance, or
     other income. One panel opens at a time under the row of buttons. --}}
@php
    $incomeErrors = $errors->getBag('income');
    $mine = (string) old('line_id') === (string) $line->id && $incomeErrors->isNotEmpty();
    $chip = 'inline-flex items-center justify-center min-h-[40px] lg:min-h-[36px] px-3 rounded-md text-sm font-semibold ring-1 ring-inset transition-colors';
    $chipOff = 'bg-white ring-gray-300 text-gray-800 hover:bg-gray-50';
    $chipOn = 'bg-brand-50 ring-brand-400 text-brand-800';
    $field = 'mt-1 block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm';
    $save = 'inline-flex items-center justify-center h-10 px-4 bg-brand-700 hover:bg-brand-800 disabled:opacity-50 text-white text-sm font-semibold rounded-md';
    $cancel = 'inline-flex items-center justify-center h-10 px-4 bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 text-sm font-semibold rounded-md';
@endphp
<div x-data="bankLine({ list: 'in', amount: {{ round((float) $line->credit, 2) }}, day: '{{ $line->txn_date->toDateString() }}', panel: '{{ $mine ? 'income' : '' }}' })" class="{{ $first ? '' : 'mt-3 pt-3 border-t border-gray-100' }}">
    <div class="text-sm text-gray-600">{{ $first ? 'No receipt or invoice found for this amount. What is this money?' : 'Something else?' }}</div>
    @if ($draft)
        <div class="mt-2 p-2 text-sm text-accent-900 bg-accent-50 border border-accent-200 rounded-md">
            A draft invoice is waiting for this money.
            <a href="{{ route('invoices.show', $draft) }}" class="font-semibold text-brand-700 hover:underline">Open the draft and issue it</a>
        </div>
    @endif
    <div class="mt-2 flex flex-wrap gap-2">
        <button type="button" @click="toggle('link')" :aria-expanded="panel === 'link'" aria-controls="link-{{ $line->id }}" :class="panel === 'link' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">Link to an invoice</button>
        @unless ($draft)
            <a href="{{ route('invoices.create', ['bank_line' => $line->id]) }}" class="{{ $chip }} {{ $chipOff }}">Create invoice</a>
        @endunless
        @if (\App\Services\CustomerAdvances::available())
            <a href="{{ route('advances.create', ['bank_line' => $line->id]) }}" class="{{ $chip }} {{ $chipOff }}" title="Money from a customer before the invoice, or one payment for several invoices">Customer advance</a>
        @endif
        @if ($receiptCategories)
            <button type="button" @click="toggle('income')" :aria-expanded="panel === 'income'" aria-controls="income-{{ $line->id }}" :class="panel === 'income' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">Other income</button>
        @endif
        <form method="POST" action="{{ route('bank.lines.ignore', $line) }}">@csrf
            <button class="{{ $chip }} bg-white ring-gray-200 text-gray-600 hover:bg-gray-50 hover:text-gray-900" title="For money you do not want in these books. You can undo it.">Ignore line</button>
        </form>
    </div>

    @include('bank.partials.link', ['in' => true])

    @if ($receiptCategories)
        <form id="income-{{ $line->id }}" x-show="panel === 'income'" x-cloak method="POST" action="{{ route('bank.lines.match', $line) }}"
              x-data="{ kind: @js($mine ? (string) old('category') : '') }" class="mt-2 p-3 rounded-lg bg-gray-50 ring-1 ring-gray-200 space-y-3">
            <p class="text-xs text-gray-600">₹{{ inr((float) $line->credit) }} on {{ $line->txn_date->format('d M Y') }}, received in the bank.</p>
            <div>
                <label for="inc-cat-{{ $line->id }}" class="block text-xs font-medium text-gray-700">What is it? *</label>
                <select id="inc-cat-{{ $line->id }}" name="category" required x-model="kind" class="{{ $field }}">
                    @include('finance.partials.receipt-options')
                </select>
                @if ($mine)<x-input-error :messages="$incomeErrors->get('category')" class="mt-1" />@endif
            </div>
            @include('finance.partials.receipt-hint')
            <div>
                <label for="inc-desc-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Description *</label>
                <input id="inc-desc-{{ $line->id }}" name="description" required maxlength="255" value="{{ $mine ? old('description') : mb_substr((string) $line->description, 0, 255) }}" class="{{ $field }}">
                @if ($mine)<x-input-error :messages="$incomeErrors->get('description')" class="mt-1" />@endif
            </div>
            <div>
                <label for="inc-party-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Received from</label>
                <input id="inc-party-{{ $line->id }}" name="party_name" maxlength="120" value="{{ $mine ? old('party_name') : '' }}" placeholder="Optional" class="{{ $field }}">
                @if ($mine)<x-input-error :messages="$incomeErrors->get('party_name')" class="mt-1" />@endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button class="{{ $save }}">Save and match</button>
                <button type="button" @click="panel = ''" class="{{ $cancel }}">Cancel</button>
            </div>
            <input type="hidden" name="candidate" value="new-income">
            <input type="hidden" name="line_id" value="{{ $line->id }}">
            @csrf
        </form>
    @endif
</div>
