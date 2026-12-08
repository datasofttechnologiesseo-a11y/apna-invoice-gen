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
                    <div><dt class="text-xs text-gray-500">Left to adjust</dt><dd class="text-lg font-semibold tabular-nums">₹{{ inr($advance->remaining()) }}</dd></div>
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

            @if (! $deleteProblem)
                <form method="POST" action="{{ route('advances.destroy', $advance) }}" onsubmit="return confirm('Delete this advance and its voucher?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm font-medium text-danger-700 hover:underline">Delete advance</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
