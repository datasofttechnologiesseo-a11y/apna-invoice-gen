<x-app-layout title="Record advance">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $field = 'mt-1 block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm';
        $label = 'block text-sm font-medium text-gray-700';
        $hint = 'mt-1 text-xs text-gray-500';
        $today = \App\Models\Invoice::todayInIndia();
    @endphp
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Customers', 'href' => route('customers.index')],
            ['label' => 'Advances received', 'href' => route('advances.index')],
            ['label' => 'Record advance'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Record advance</h1>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            @if ($errors->any())
                <x-flash type="error" :message="$errors->all()[0]" :auto="false" />
            @endif

            <form method="POST" action="{{ route('advances.store') }}"
                  x-data="{
                      kind: @js(old('supply_kind', 'services')),
                      customer: @js((string) old('customer_id', $customerId)),
                      pos: @js((string) old('place_of_supply_state_id', '')),
                  }"
                  class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-6 space-y-5">
                @csrf
                @if ($bankLine)
                    @php $bankText = $bankLine->description . ' ' . $bankLine->reference; @endphp
                    <input type="hidden" name="bank_line" value="{{ $bankLine->id }}">
                    <div class="rounded-lg bg-brand-50 ring-1 ring-brand-200 px-4 py-3 text-sm text-brand-900 break-words">
                        <strong>₹{{ inr((float) $bankLine->credit) }}</strong> received in the bank on {{ $bankLine->txn_date->format('d M Y') }}: {{ $bankLine->description }}.
                        The bank line is matched when you save. You can then set the advance against one or more invoices.
                    </div>
                @endif

                <div>
                    <label for="customer_id" class="{{ $label }}">Customer</label>
                    <select id="customer_id" name="customer_id" x-model="customer" required class="{{ $field }}">
                        <option value="">Choose a customer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}{{ $c->gstin ? ' · ' . $c->gstin : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label for="received_on" class="{{ $label }}">Date received</label>
                        <input type="date" id="received_on" name="received_on" value="{{ $bankLine ? $bankLine->txn_date->toDateString() : old('received_on', $today) }}" max="{{ $today }}" required @readonly($bankLine) class="{{ $field }}">
                    </div>
                    <div>
                        <label for="amount" class="{{ $label }}">Amount received (₹)</label>
                        <input type="number" id="amount" name="amount" value="{{ $bankLine ? round((float) $bankLine->credit, 2) : old('amount') }}" step="0.01" min="1" required @readonly($bankLine) class="{{ $field }}">
                        <p class="{{ $hint }}">The full amount, GST included.</p>
                    </div>
                    <div>
                        <label for="method" class="{{ $label }}">Received by</label>
                        <select id="method" name="method" required class="{{ $field }}">
                            @foreach ($methods as $key => $m)
                                <option value="{{ $key }}" @selected(old('method', $bankLine ? \App\Services\BankSettlement::method($bankText) : 'upi') === $key)>{{ $m['label'] ?? ucfirst($key) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="reference_number" class="{{ $label }}">Reference (optional)</label>
                        <input type="text" id="reference_number" name="reference_number" value="{{ old('reference_number', $bankLine ? (mb_substr(trim((string) $bankLine->reference), 0, 80) ?: \App\Services\BankSettlement::referenceIn((string) $bankLine->description)) : '') }}" maxlength="80" class="{{ $field }}" placeholder="UTR, cheque no.">
                    </div>
                </div>

                <fieldset>
                    <legend class="{{ $label }}">The advance is for</legend>
                    <div class="mt-2 flex flex-wrap gap-4 text-sm">
                        <label class="inline-flex items-center gap-2"><input type="radio" name="supply_kind" value="services" x-model="kind" class="text-brand-700 focus:ring-brand-600"> Services</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" name="supply_kind" value="goods" x-model="kind" class="text-brand-700 focus:ring-brand-600"> Goods</label>
                    </div>
                    <p class="{{ $hint }}" x-show="kind === 'services'">GST is due on a services advance in the month it is received (Section 13). It goes in GSTR-1 Table 11A.</p>
                    <p class="{{ $hint }}" x-show="kind === 'goods'" x-cloak>No GST is due on an advance for goods (Notification 66/2017-CT). Tax is charged on the invoice.</p>
                </fieldset>

                <div class="grid sm:grid-cols-2 gap-4" x-show="kind === 'services'">
                    <div>
                        <label for="gst_rate" class="{{ $label }}">GST rate</label>
                        <select id="gst_rate" name="gst_rate" class="{{ $field }}" x-bind:disabled="kind !== 'services'">
                            @foreach ($rates as $r)
                                <option value="{{ $r }}" @selected((string) old('gst_rate', 18) === (string) $r)>{{ 0 + $r }}%</option>
                            @endforeach
                        </select>
                        <p class="{{ $hint }}">If the rate is not known yet, use 18% (Rule 50).</p>
                    </div>
                    <div>
                        <label for="place_of_supply_state_id" class="{{ $label }}">Place of supply</label>
                        <select id="place_of_supply_state_id" name="place_of_supply_state_id" x-model="pos" class="{{ $field }}">
                            <option value="">Customer's state</option>
                            @foreach ($states as $s)
                                @continue($s->gst_code === '96' || $s->gst_code === '97')
                                <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->gst_code }})</option>
                            @endforeach
                        </select>
                        <p class="{{ $hint }}">Same state as yours means CGST and SGST, another state means IGST.</p>
                    </div>
                </div>

                <div>
                    <label for="description" class="{{ $label }}">What it is for (optional)</label>
                    <input type="text" id="description" name="description" value="{{ old('description') }}" maxlength="150" class="{{ $field }}" placeholder="Annual maintenance contract 2027">
                </div>

                <div>
                    <label for="notes" class="{{ $label }}">Notes (optional)</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="500" class="mt-1 block w-full border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm">{{ old('notes') }}</textarea>
                </div>

                <div class="flex flex-wrap gap-2 pt-2">
                    <button type="submit" class="{{ $btnPrimary }}">Save and make voucher</button>
                    <a href="{{ $bankLine ? route('bank.index') : route('advances.index') }}" class="{{ $btnSecondary }}">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
