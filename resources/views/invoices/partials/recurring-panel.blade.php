{{-- Repeat this invoice as a draft on a schedule. Expects $invoice. --}}
@php
    $rec = \App\Models\RecurringInvoice::where('source_invoice_id', $invoice->id)->where('company_id', $invoice->company_id)->first();
@endphp
<details class="bg-white rounded-xl ring-1 ring-gray-200 print:hidden" @if ($rec) open @endif>
    <summary class="px-4 sm:px-5 py-3 cursor-pointer text-sm font-semibold text-gray-900">
        Repeat this invoice
        @if ($rec)<span class="ml-2 font-normal text-gray-600">{{ $rec->frequencyLabel() }}, {{ $rec->active ? 'next on ' . $rec->next_on->format('d M Y') : 'paused' }}</span>@endif
    </summary>
    <div class="px-4 sm:px-5 pb-4 text-sm">
        <p class="text-gray-600">A draft copy is made on each date, dated that day. You check it and issue it.</p>
        <form method="POST" action="{{ route('invoices.recurring.store', $invoice) }}" class="mt-3 space-y-3">
            @csrf
            <div>
                <label for="rec-frequency" class="block text-xs font-medium text-gray-700">How often</label>
                <select id="rec-frequency" name="frequency" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm">
                    @foreach (\App\Models\RecurringInvoice::FREQUENCIES as $k => $v)
                        <option value="{{ $k }}" @selected(($rec->frequency ?? 'monthly') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="rec-next" class="block text-xs font-medium text-gray-700">First draft on</label>
                <input id="rec-next" type="date" name="next_on" required min="{{ today()->toDateString() }}"
                       value="{{ old('next_on', $rec && $rec->next_on->gte(today()) ? $rec->next_on->toDateString() : $invoice->invoice_date->copy()->addMonthNoOverflow()->max(today())->toDateString()) }}"
                       class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm">
            </div>
            <div>
                <label for="rec-ends" class="block text-xs font-medium text-gray-700">Stop after (optional)</label>
                <input id="rec-ends" type="date" name="ends_on" value="{{ old('ends_on', $rec?->ends_on?->toDateString()) }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm">
            </div>
            <button type="submit" class="w-full inline-flex items-center justify-center min-h-[40px] px-4 rounded-md bg-brand-700 text-white text-sm font-semibold hover:bg-brand-800">{{ $rec ? 'Save schedule' : 'Repeat' }}</button>
        </form>
        <x-input-error :messages="$errors->get('next_on')" class="mt-1" />
        <x-input-error :messages="$errors->get('ends_on')" class="mt-1" />
        @if ($rec)
            <p class="mt-2 text-xs text-gray-600">{{ $rec->runs ? $rec->runs . ' ' . \Illuminate\Support\Str::plural('draft', $rec->runs) . ' made so far.' : 'No drafts made yet.' }} <a href="{{ route('recurring-invoices.index') }}" class="text-brand-700 hover:underline">All recurring invoices</a></p>
        @endif
    </div>
</details>
