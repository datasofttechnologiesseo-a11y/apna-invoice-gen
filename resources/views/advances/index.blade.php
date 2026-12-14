<x-app-layout title="Advances received">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
    @endphp
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Customers', 'href' => route('customers.index')],
            ['label' => 'Advances received'],
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Advances received</h1>
                <p class="text-sm text-gray-500 mt-1">Money taken before the invoice, with a receipt voucher for each.</p>
            </div>
            <a href="{{ route('advances.create', request()->only('customer')) }}" class="{{ $btnPrimary }}">Record advance</a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @if ($openTotal > 0)
                <div class="p-4 rounded-xl bg-brand-50 border border-brand-200 text-sm text-brand-900">
                    ₹{{ inr($openTotal) }} of advances is not yet set against an invoice. Open an issued invoice of the customer to adjust it.
                </div>
            @endif

            <section class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                @if ($advances->isEmpty())
                    <div class="p-8 text-center text-sm text-gray-600">
                        No advances yet. Record one when a customer pays before you invoice.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="stack-sm list-table min-w-full text-sm">
                            <thead class="bg-gray-50 text-xs text-gray-500">
                                <tr>
                                    <th class="px-3 xl:px-4 py-2.5 text-left font-semibold">Voucher</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-left font-semibold">Date</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-left font-semibold">Customer</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-left font-semibold">For</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-right font-semibold">Amount</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-right font-semibold">GST in it</th>
                                    <th class="px-3 xl:px-4 py-2.5 text-right font-semibold">Left to adjust</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($advances as $a)
                                    <tr class="hover:bg-gray-50">
                                        <td class="stack-head px-3 xl:px-4 py-2.5"><a href="{{ route('advances.show', $a) }}" class="font-mono text-brand-700 hover:underline">{{ $a->voucher_number }}</a></td>
                                        <td data-label="Date" class="px-3 xl:px-4 py-2.5 whitespace-nowrap">{{ $a->received_on->format('d M Y') }}</td>
                                        <td data-label="Customer" class="px-3 xl:px-4 py-2.5">{{ $a->customer?->name }}</td>
                                        <td data-label="For" class="px-3 xl:px-4 py-2.5">{{ \App\Models\CustomerAdvance::KINDS[$a->supply_kind] ?? $a->supply_kind }}</td>
                                        <td data-label="Amount" class="px-3 xl:px-4 py-2.5 text-right tabular-nums">₹{{ inr($a->amount) }}</td>
                                        <td data-label="GST in it" class="px-3 xl:px-4 py-2.5 text-right tabular-nums">{{ $a->totalTax() > 0 ? '₹' . inr($a->totalTax()) : 'None' }}</td>
                                        <td data-label="Left to adjust" class="px-3 xl:px-4 py-2.5 text-right tabular-nums font-medium">₹{{ inr($a->remaining()) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 border-t border-gray-100">{{ $advances->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
