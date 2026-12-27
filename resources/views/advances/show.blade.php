<x-app-layout :title="'Advance ' . $advance->voucher_number">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $pos = $advance->placeOfSupply;
    @endphp
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Customers', 'href' => route('customers.index')],
            ['label' => 'Advances received', 'href' => route('advances.index')],
            ['label' => $advance->voucher_number],
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Advance {{ $advance->voucher_number }}</h1>
                <p class="text-sm text-gray-500 mt-1">{{ $advance->customer?->name }} · {{ $advance->received_on->format('d M Y') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('advances.pdf', $advance) }}" class="{{ $btnPrimary }}">Download voucher</a>
                <a href="{{ route('advances.pdf', [$advance, 'inline' => 1]) }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">Print</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            <section class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-6">
                <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Amount received</dt><dd class="text-lg font-semibold tabular-nums">₹{{ inr($advance->amount) }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Left to adjust or refund</dt><dd class="text-lg font-semibold tabular-nums">₹{{ inr($advance->remaining()) }}</dd></div>
                    <div><dt class="text-xs text-gray-500">For</dt><dd>{{ \App\Models\CustomerAdvance::KINDS[$advance->supply_kind] ?? $advance->supply_kind }}{{ $advance->description ? ': ' . $advance->description : '' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Received by</dt><dd>{{ $advance->methodLabel() }}{{ $advance->reference_number ? ' · ' . $advance->reference_number : '' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Place of supply</dt><dd>{{ $pos ? $pos->name . ' (' . $pos->gst_code . ')' : 'Not set' }}</dd></div>
                    @if ($advance->isServices())
                        <div>
                            <dt class="text-xs text-gray-500">GST in the amount ({{ 0 + (float) $advance->gst_rate }}%)</dt>
                            <dd class="tabular-nums">
                                Value ₹{{ inr($advance->taxable_value) }} ·
                                @if ($advance->is_interstate)
                                    IGST ₹{{ inr($advance->igst) }}
                                @else
                                    CGST ₹{{ inr($advance->cgst) }} · {{ $advance->stateTaxLabel() }} ₹{{ inr($advance->sgst) }}
                                @endif
                            </dd>
                        </div>
                    @else
                        <div><dt class="text-xs text-gray-500">GST</dt><dd>None on an advance for goods. Tax is charged on the invoice.</dd></div>
                    @endif
                </dl>
                @if ($advance->notes)
                    <p class="mt-4 text-sm text-gray-600">{{ $advance->notes }}</p>
                @endif
            </section>

            <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                    <h2 class="font-display text-base font-bold text-gray-900">Set against invoices</h2>
                </div>
                @if ($advance->adjustments->isEmpty())
                    <p class="p-4 sm:p-5 text-sm text-gray-600">Not used yet. Open an issued invoice of {{ $advance->customer?->name }} and choose "Adjust advance".</p>
                @else
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-500">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-semibold">Date</th>
                                <th class="px-4 py-2.5 text-left font-semibold">Invoice</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Amount</th>
                                <th class="px-4 py-2.5 text-right font-semibold">GST taken back</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($advance->adjustments as $j)
                                <tr>
                                    <td class="px-4 py-2.5">{{ $j->adjusted_on->format('d M Y') }}</td>
                                    <td class="px-4 py-2.5">
                                        @if ($j->invoice)
                                            <a href="{{ route('invoices.show', $j->invoice) }}" class="text-brand-700 hover:underline">{{ $j->invoice->invoice_number }}</a>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right tabular-nums">₹{{ inr($j->amount) }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums">₹{{ inr((float) $j->igst + (float) $j->cgst + (float) $j->sgst) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            @if ($refundsOn)
                @php $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm'; @endphp
                <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-gray-200">
                        <h2 class="font-display text-base font-bold text-gray-900">Refunds</h2>
                        <p class="text-xs text-gray-500 mt-0.5">When the work or order is called off and you pay the money back. Each refund gets a refund voucher (Rule 51).</p>
                    </div>
                    @if ($advance->refunds->isNotEmpty())
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-xs text-gray-500">
                                <tr>
                                    <th class="px-4 py-2.5 text-left font-semibold">Date</th>
                                    <th class="px-4 py-2.5 text-left font-semibold">Voucher</th>
                                    <th class="px-4 py-2.5 text-right font-semibold">Amount</th>
                                    <th class="px-4 py-2.5 text-right font-semibold">GST taken back</th>
                                    <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($advance->refunds as $r)
                                    <tr>
                                        <td class="px-4 py-2.5">{{ $r->refunded_on->format('d M Y') }}</td>
                                        <td class="px-4 py-2.5 font-mono">{{ $r->voucher_number }}</td>
                                        <td class="px-4 py-2.5 text-right tabular-nums">₹{{ inr($r->amount) }}</td>
                                        <td class="px-4 py-2.5 text-right tabular-nums">₹{{ inr($r->totalTax()) }}</td>
                                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                            <a href="{{ route('advances.refunds.pdf', [$advance, $r]) }}" class="text-brand-700 hover:underline">Voucher</a>
                                            @if (\App\Support\Team::can('advances.refunds.destroy'))
                                                <form method="POST" action="{{ route('advances.refunds.destroy', [$advance, $r]) }}" class="inline" onsubmit="return confirm('Remove this refund? The amount goes back on the advance.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ml-3 text-danger-700 hover:underline">Remove</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @if ($advance->remaining() > 0.004)
                        <form method="POST" action="{{ route('advances.refunds.store', $advance) }}" class="p-4 sm:p-5 grid sm:grid-cols-2 gap-4 {{ $advance->refunds->isNotEmpty() ? 'border-t border-gray-200' : '' }}">
                            @csrf
                            <div>
                                <label for="refund_amount" class="block text-sm font-medium text-gray-700">Amount refunded</label>
                                <input id="refund_amount" name="amount" type="number" inputmode="decimal" step="0.01" min="0.01" max="{{ $advance->remaining() }}"
                                       value="{{ old('amount', plain_amount($advance->remaining())) }}" required aria-describedby="amount-error" class="{{ $field }} text-right">
                                <x-input-error :messages="$errors->get('amount')" for="amount" class="mt-1" />
                            </div>
                            <div>
                                <label for="refunded_on" class="block text-sm font-medium text-gray-700">Date</label>
                                <input id="refunded_on" name="refunded_on" type="date" value="{{ old('refunded_on', \App\Models\Invoice::todayInIndia()) }}"
                                       min="{{ $advance->received_on->toDateString() }}" max="{{ \App\Models\Invoice::todayInIndia() }}" required aria-describedby="refunded_on-error" class="{{ $field }}">
                                <x-input-error :messages="$errors->get('refunded_on')" for="refunded_on" class="mt-1" />
                            </div>
                            <div>
                                <label for="refund_method" class="block text-sm font-medium text-gray-700">Paid by</label>
                                <select id="refund_method" name="method" class="{{ $field }}">
                                    @foreach ($methods as $code => $m)
                                        <option value="{{ $code }}" @selected(old('method', $advance->method) === $code)>{{ $m['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="refund_reference" class="block text-sm font-medium text-gray-700">Reference <span class="font-normal text-gray-500">(optional)</span></label>
                                <input id="refund_reference" name="reference_number" type="text" maxlength="80" value="{{ old('reference_number') }}" placeholder="UTR or cheque number" class="{{ $field }}">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="refund_reason" class="block text-sm font-medium text-gray-700">Reason <span class="font-normal text-gray-500">(optional)</span></label>
                                <input id="refund_reason" name="reason" type="text" maxlength="200" value="{{ old('reason') }}" placeholder="e.g. Order called off by the customer" class="{{ $field }}">
                                @if ($advance->isServices() && $advance->totalTax() > 0)
                                    <p class="mt-1 text-xs text-gray-600">The GST paid on the part you refund comes off GSTR-1 Table 11 for the month of the refund.</p>
                                @endif
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" class="{{ $btnPrimary }}">Record refund</button>
                            </div>
                        </form>
                    @endif
                </section>
            @endif

            @if (! $deleteProblem)
                <form method="POST" action="{{ route('advances.destroy', $advance) }}" onsubmit="return confirm('Delete this advance and its voucher?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-sm font-medium text-danger-700 hover:underline">Delete advance</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
