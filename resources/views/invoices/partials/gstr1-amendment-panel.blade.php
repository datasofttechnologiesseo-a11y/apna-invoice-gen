@php
    $svc = app(\App\Services\Gstr1Amendments::class);
    $ready = \App\Services\Gstr1Amendments::available();
    $filing = $ready ? $invoice->filedGstr1() : null;
    $existing = $ready ? \App\Models\Gstr1Amendment::where('invoice_id', $invoice->id)->orderBy('id')->get() : collect();
    $choices = [];
    $blocked = null;
    if ($ready && ! $invoice->isExport()) {
        foreach (collect([$invoice])->concat($invoice->creditNotes) as $doc) {
            $isNote = $doc instanceof \App\Models\CreditNote;
            if (! $svc->filedIn($doc)) {
                continue;
            }
            $problem = $svc->problem($doc);
            if ($problem === null) {
                $choices[$isNote ? 'cn:' . $doc->id : 'invoice'] = ($isNote ? 'Credit note ' . $doc->credit_note_number : 'Invoice ' . $invoice->invoice_number);
            } elseif (! $isNote) {
                $blocked = $problem;
            }
        }
    }
    $customer = $invoice->billedCustomer();
    $states = $choices ? \App\Models\State::orderBy('name')->get(['id', 'name', 'gst_code']) : collect();
    $hasErrors = $errors->hasAny(['amendment', 'gstin', 'nil', 'reason', 'pos_state_id', 'document']);
@endphp

@if ($ready && ($filing || $existing->isNotEmpty()))
    <div class="{{ $card }} overflow-hidden" id="gstr1-amendment" x-data="{ open: {{ $hasErrors ? 'true' : 'false' }}, nil: {{ old('nil') ? 'true' : 'false' }} }">
        <div class="px-4 py-3 border-b border-gray-100">
            <h2 class="font-semibold text-gray-900">GSTR-1 amendment</h2>
            @if ($filing)
                <p class="mt-0.5 text-xs text-gray-600">Reported in the GSTR-1 filed on {{ $filing->filed_on->format('d M Y') }}. A wrong GSTIN or place of supply is corrected in this month's GSTR-1. A wrong amount needs a credit note.</p>
            @endif
        </div>

        @if ($existing->isNotEmpty())
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($existing as $a)
                    <li class="px-4 py-3">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="font-medium text-gray-900">{{ $a->documentNumber() }} · {{ $a->isNil() ? 'Amended to nil' : 'Details corrected' }}</span>
                            <span class="text-xs text-gray-500">{{ $a->amended_on->format('M Y') }}</span>
                        </div>
                        <div class="text-xs text-gray-600 mt-0.5">
                            {{ $a->tableLabel() }}
                            @if ($a->revised_gstin) · GSTIN {{ $a->original['gstin'] ?: 'none' }} → {{ $a->revised_gstin }}@endif
                            @if ($a->revised_pos_state_id) · Place of supply {{ $a->original['pos'] }} → {{ $a->revised['pos'] }}@endif
                        </div>
                        @if ($a->reason)<div class="text-xs text-gray-500 mt-0.5">{{ $a->reason }}</div>@endif
                        @unless ($svc->deleteProblem($a))
                            <form method="POST" action="{{ route('invoices.amendments.destroy', [$invoice, $a]) }}" class="mt-1" onsubmit="return confirm('Remove this amendment?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($blocked && ! $choices)
            <p class="px-4 py-3 text-xs text-gray-600">{{ $blocked }}</p>
        @endif

        @if ($choices)
            <div class="px-4 py-3">
                <button type="button" @click="open = ! open" :aria-expanded="open" class="w-full {{ $btnSecondary }}">Record an amendment</button>
                <x-input-error :messages="$errors->get('amendment')" class="mt-2" />
                <form method="POST" action="{{ route('invoices.amendments.store', $invoice) }}" x-show="open" x-cloak class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <x-input-label for="am_document" value="Document" />
                        <select id="am_document" name="document" class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm">
                            @foreach ($choices as $key => $label)
                                <option value="{{ $key }}" @selected(old('document') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($invoice->isCancelled())
                        <label class="flex items-start gap-2 text-sm text-gray-800">
                            <input type="checkbox" name="nil" value="1" x-model="nil" class="mt-0.5 rounded border-gray-300 text-brand-700">
                            <span>Amend to nil value. The invoice was cancelled after the return was filed.</span>
                        </label>
                        <x-input-error :messages="$errors->get('nil')" class="mt-1" />
                    @endif
                    <div x-show="! nil" class="space-y-3">
                        <div>
                            <x-input-label for="am_gstin" value="Correct GSTIN of the buyer" />
                            <x-text-input id="am_gstin" name="gstin" type="text" maxlength="15" class="mt-1 block w-full font-mono uppercase" :value="old('gstin', $customer?->gstin)" />
                            <x-input-error :messages="$errors->get('gstin')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="am_pos" value="Correct place of supply" />
                            <select id="am_pos" name="pos_state_id" class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm">
                                @foreach ($states as $st)
                                    <option value="{{ $st->id }}" @selected((int) old('pos_state_id', $invoice->place_of_supply_state_id ?? $customer?->state_id) === $st->id)>{{ $st->gst_code }} {{ $st->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <x-input-label for="am_reason" value="What was wrong" />
                        <x-text-input id="am_reason" name="reason" type="text" maxlength="200" class="mt-1 block w-full" :value="old('reason')" required placeholder="GSTIN typed wrong" />
                        <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                    </div>
                    <button type="submit" class="w-full {{ $btnSecondary }}">Save amendment</button>
                </form>
            </div>
        @endif
    </div>
@endif
