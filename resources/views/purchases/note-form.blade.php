<x-app-layout :title="($kind === 'credit' ? 'Supplier credit note' : 'Supplier debit note') . ' on ' . $bill->bill_number">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $field = 'mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600';
        $isCredit = $kind === 'credit';
        $leftTax = round($left['total_cgst'] + $left['total_sgst'] + $left['total_igst'], 2);
        $reasons = \App\Models\SupplierNote::REASONS[$kind];
    @endphp
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Purchase invoices', 'href' => route('purchases.index')],
            ['label' => $bill->bill_number, 'href' => route('purchases.show', $bill)],
            ['label' => $isCredit ? 'Credit note' : 'Debit note'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ $isCredit ? 'Supplier credit note' : 'Supplier debit note' }}</h1>
        <p class="text-sm text-gray-500 mt-1">On purchase invoice <span class="font-mono">{{ $bill->bill_number }}</span> from {{ $bill->vendor->name }}, dated {{ $bill->bill_date->format('d M Y') }}</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            <div class="inline-flex rounded-md ring-1 ring-gray-300 overflow-hidden text-sm font-semibold" role="group" aria-label="Kind of note">
                <a href="{{ route('purchases.notes.create', [$bill, 'kind' => 'credit']) }}" class="px-4 min-h-[40px] inline-flex items-center {{ $isCredit ? 'bg-brand-700 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}" @if ($isCredit) aria-current="page" @endif>Credit note</a>
                <a href="{{ route('purchases.notes.create', [$bill, 'kind' => 'debit']) }}" class="px-4 min-h-[40px] inline-flex items-center {{ ! $isCredit ? 'bg-brand-700 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}" @unless ($isCredit) aria-current="page" @endunless>Debit note</a>
            </div>

            <form method="POST" action="{{ route('purchases.notes.store', $bill) }}" x-data="{ reason: @js(old('reason', array_key_first($reasons))) }" class="bg-white rounded-xl ring-1 ring-gray-200 shadow-sm p-4 sm:p-6 space-y-4">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <p class="text-sm text-gray-600">
                    @if ($isCredit)
                        The supplier has reduced the invoice. You owe them less, and the input tax credit on it comes down in this month's GSTR-3B.
                    @else
                        The supplier has charged more on the invoice. You owe them more, and the extra GST is input tax credit.
                    @endif
                    Enter the figures as printed on the supplier's note.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="note_number" :value="($isCredit ? 'Credit' : 'Debit') . ' note no. *'" />
                        <x-text-input id="note_number" name="note_number" type="text" class="mt-1 block w-full font-mono" :value="old('note_number')" maxlength="40" required placeholder="As printed on the note" />
                        <x-input-error :messages="$errors->get('note_number')" for="note_number" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="note_date" value="Note date *" />
                        <x-text-input id="note_date" name="note_date" type="date" class="mt-1 block w-full" :value="old('note_date', now('Asia/Kolkata')->toDateString())" min="{{ $bill->bill_date->toDateString() }}" required />
                        <x-input-error :messages="$errors->get('note_date')" for="note_date" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="reason" value="Reason *" />
                        <select id="reason" name="reason" class="{{ $field }}" required x-model="reason">
                            @foreach ($reasons as $key => $label)
                                <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('reason')" for="reason" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="taxable_value" value="Taxable value (₹) *" />
                        <input id="taxable_value" name="taxable_value" type="number" step="0.01" min="0" inputmode="decimal" value="{{ old('taxable_value') }}" required
                               @error('taxable_value') aria-invalid="true" aria-describedby="taxable_value-error" @enderror
                               class="{{ $field }} text-right tabular-nums">
                        <x-input-error :messages="$errors->get('taxable_value')" for="taxable_value" class="mt-1" />
                        @if ($isCredit)
                            <p class="mt-1 text-xs text-gray-500">Left on the invoice: ₹{{ inr($left['taxable_value']) }}</p>
                        @endif
                    </div>
                    <div>
                        <x-input-label for="tax" :value="'GST (₹), ' . ($bill->is_interstate ? 'IGST' : 'CGST + ' . $bill->stateTaxLabel())" />
                        <input id="tax" name="tax" type="number" step="0.01" min="0" inputmode="decimal" value="{{ old('tax') }}"
                               @error('tax') aria-invalid="true" aria-describedby="tax-error" @enderror
                               class="{{ $field }} text-right tabular-nums" placeholder="At {{ rtrim(rtrim(number_format($rate, 2), '0'), '.') }}%">
                        <x-input-error :messages="$errors->get('tax')" for="tax" class="mt-1" />
                        <p class="mt-1 text-xs text-gray-500">Leave blank to work it out at the invoice's rate.@if ($isCredit) Left: ₹{{ inr($leftTax) }}.@endif</p>
                    </div>
                    @if ($returnable)
                        <fieldset class="sm:col-span-2" x-show="reason === 'purchase_return'" x-cloak>
                            <legend class="text-sm font-medium text-gray-700">Quantity sent back</legend>
                            <p class="text-xs text-gray-500">Leave blank for items that did not go back. Stock comes down on the note date.</p>
                            <x-input-error :messages="$errors->get('returned')" for="returned" class="mt-1" />
                            <div class="mt-2 divide-y divide-gray-100 rounded-md ring-1 ring-gray-200">
                                @foreach ($returnable as $itemId => $r)
                                    <div class="flex items-center justify-between gap-3 px-3 py-2">
                                        <label for="returned_{{ $itemId }}" class="text-sm text-gray-800">
                                            {{ $r['item']->description }}
                                            <span class="block text-xs text-gray-500">Bought {{ 0 + (float) $r['item']->quantity }} {{ $r['item']->unit }} · up to {{ 0 + $r['left'] }} can go back</span>
                                        </label>
                                        <input id="returned_{{ $itemId }}" name="returned[{{ $itemId }}]" type="number" step="any" min="0" max="{{ $r['left'] }}" inputmode="decimal"
                                               value="{{ old('returned.' . $itemId) }}" class="w-24 border-gray-300 rounded-md text-sm text-right tabular-nums" @disabled($r['left'] <= 0)>
                                    </div>
                                    <x-input-error :messages="$errors->get('returned.' . $itemId)" class="px-3 pb-2" />
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <div class="sm:col-span-2">
                        <x-input-label for="notes" value="Notes" />
                        <textarea id="notes" name="notes" rows="2" maxlength="1000" class="{{ $field }}">{{ old('notes') }}</textarea>
                        <x-input-error :messages="$errors->get('notes')" for="notes" class="mt-1" />
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 pt-2">
                    <a href="{{ route('purchases.show', $bill) }}" class="{{ $btnSecondary }}">Cancel</a>
                    <button type="submit" class="{{ $btnPrimary }}">Record {{ $isCredit ? 'credit' : 'debit' }} note</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
