{{-- What money out can be: payment of a purchase invoice, a new purchase
     invoice, a cash purchase, or an expense. One panel opens at a time. --}}
@php
    $expenseErrors = $errors->getBag('expense');
    $mine = (string) old('line_id') === (string) $line->id && $expenseErrors->isNotEmpty();
    $defaultCategory = $isCharge && $bankChargeCategory ? $bankChargeCategory : 'misc';
    $chip = 'inline-flex items-center justify-center min-h-[40px] lg:min-h-[36px] px-3 rounded-md text-sm font-semibold ring-1 ring-inset transition-colors';
    $chipOff = 'bg-white ring-gray-300 text-gray-800 hover:bg-gray-50';
    $chipOn = 'bg-brand-50 ring-brand-400 text-brand-800';
    $field = 'mt-1 block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm';
    $save = 'inline-flex items-center justify-center h-10 px-4 bg-brand-700 hover:bg-brand-800 disabled:opacity-50 text-white text-sm font-semibold rounded-md';
    $cancel = 'inline-flex items-center justify-center h-10 px-4 bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 text-sm font-semibold rounded-md';
@endphp
<div x-data="bankLine({ list: 'out', amount: {{ round((float) $line->debit, 2) }}, day: '{{ $line->txn_date->toDateString() }}', panel: '{{ $mine ? 'expense' : '' }}' })" class="{{ $first ? '' : 'mt-3 pt-3 border-t border-gray-100' }}">
    <div class="text-sm text-gray-600">{{ $first ? 'No payment or expense found for this amount. What was it for?' : 'Something else?' }}</div>
    <div class="mt-2 flex flex-wrap gap-2">
        <button type="button" @click="toggle('expense')" :aria-expanded="panel === 'expense'" aria-controls="add-expense-{{ $line->id }}" :class="panel === 'expense' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">Add as expense</button>
        <button type="button" @click="toggle('link')" :aria-expanded="panel === 'link'" aria-controls="link-{{ $line->id }}" :class="panel === 'link' ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">Link to a purchase invoice</button>
        <a href="{{ route('purchases.create', ['bank_line' => $line->id]) }}" class="{{ $chip }} {{ $chipOff }}">Add purchase invoice</a>
        <a href="{{ route('finance.cash-memos.create', ['bank_line' => $line->id]) }}" class="{{ $chip }} {{ $chipOff }}" title="For a purchase where the seller gave no bill">Create cash memo</a>
        <form method="POST" action="{{ route('bank.lines.ignore', $line) }}">@csrf
            <button class="{{ $chip }} bg-white ring-gray-200 text-gray-600 hover:bg-gray-50 hover:text-gray-900" title="For transfers between your own accounts and cash withdrawals. You can undo it.">Ignore line</button>
        </form>
    </div>
    @include('bank.partials.link', ['in' => false])
    <form id="add-expense-{{ $line->id }}" x-show="panel === 'expense'" x-cloak method="POST" action="{{ route('bank.lines.match', $line) }}"
          class="mt-2 p-3 rounded-lg bg-gray-50 ring-1 ring-gray-200 space-y-3">
        @csrf
        <input type="hidden" name="candidate" value="new-expense">
        <input type="hidden" name="line_id" value="{{ $line->id }}">
        <p class="text-xs text-gray-600">{{ $money($line->debit) }} on {{ $line->txn_date->format('d M Y') }}, paid from the bank.</p>
        <div>
            <label for="exp-cat-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Category *</label>
            <select id="exp-cat-{{ $line->id }}" name="category" required class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm"
                    @if ($mine && $expenseErrors->has('category')) aria-invalid="true" aria-describedby="exp-cat-{{ $line->id }}-error" @endif>
                @foreach ($categories as $key => $cat)
                    <option value="{{ $key }}" @selected(($mine ? old('category', $defaultCategory) : $defaultCategory) === $key)>{{ $cat['label'] }}</option>
                @endforeach
            </select>
            @if ($mine)<x-input-error :messages="$expenseErrors->get('category')" :for="'exp-cat-' . $line->id" class="mt-1" />@endif
        </div>
        <div>
            <label for="exp-desc-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Description *</label>
            <input id="exp-desc-{{ $line->id }}" name="description" required maxlength="255" value="{{ $mine ? old('description') : mb_substr((string) $line->description, 0, 255) }}"
                   @if ($mine && $expenseErrors->has('description')) aria-invalid="true" aria-describedby="exp-desc-{{ $line->id }}-error" @endif
                   class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm">
            @if ($mine)<x-input-error :messages="$expenseErrors->get('description')" :for="'exp-desc-' . $line->id" class="mt-1" />@endif
        </div>
        <div>
            <label for="exp-vendor-{{ $line->id }}" class="block text-xs font-medium text-gray-700">Paid to</label>
            <input id="exp-vendor-{{ $line->id }}" name="vendor_name" maxlength="120" value="{{ $mine ? old('vendor_name') : '' }}" placeholder="Optional"
                   class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm">
            @if ($mine)<x-input-error :messages="$expenseErrors->get('vendor_name')" :for="'exp-vendor-' . $line->id" class="mt-1" />@endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button class="inline-flex items-center justify-center h-10 px-4 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-md">Save and match</button>
            <button type="button" @click="panel = ''" class="inline-flex items-center justify-center h-10 px-4 bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 text-sm font-semibold rounded-md">Cancel</button>
        </div>
        <p class="text-xs text-gray-500">GST to claim on it?
            <a href="{{ route('finance.expenses.create', ['amount' => $line->debit, 'entry_date' => $line->txn_date->toDateString(), 'description' => $line->description, 'reference' => $line->reference, 'category' => $defaultCategory]) }}" class="font-semibold text-brand-700 hover:underline">Use the full expense form</a>,
            then match it here.</p>
    </form>
</div>
