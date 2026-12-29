<x-app-layout title="Vendor ledger">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $period = array_filter(['from' => $from?->toDateString(), 'to' => $to?->toDateString()]);
        // Cr: you owe the vendor. Dr: the vendor owes you (an advance, or a
        // credit note after the invoice was paid).
        $crDr = fn ($v) => rupees(abs($v)) . ($v > 0.004 ? ' Cr' : ($v < -0.004 ? ' Dr' : ''));
    @endphp
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Vendors', 'href' => route('vendors.index')],
                    ['label' => $vendor->name],
                    ['label' => 'Ledger'],
                ]" />
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ $vendor->name }}</h1>
                <p class="text-sm text-gray-500 mt-1">
                    Vendor ledger
                    @if ($vendor->gstin)
                        · GSTIN <span class="font-mono">{{ $vendor->gstin }}</span>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('vendors.edit', $vendor) }}" class="{{ $btnSecondary }}">Edit vendor</a>
                <a href="{{ route('vendors.ledger.pdf', ['vendor' => $vendor] + $period + ['inline' => 1]) }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print<span class="sr-only"> ledger (opens in a new tab)</span>
                </a>
                <a href="{{ route('vendors.ledger.pdf', ['vendor' => $vendor] + $period) }}" class="{{ $btnPrimary }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download PDF
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />
            @if ($openingBalance)
                <x-opening-balance-panel :balance="$openingBalance" kind="vendor"
                    :store="route('vendors.opening-payments.store', $vendor)"
                    :destroy="fn ($p) => route('vendors.opening-payments.destroy', [$vendor, $p])" />
            @endif

            {{-- Period: everything before it is carried in as the opening balance. --}}
            <form method="GET" class="bg-white rounded-xl ring-1 ring-gray-200 p-3 sm:p-4 flex flex-wrap items-end gap-3 text-sm">
                <div>
                    <label for="ledger-from" class="block text-xs font-medium text-gray-600 mb-1">From</label>
                    <input type="date" id="ledger-from" name="from" value="{{ $from?->toDateString() }}" class="h-10 border-gray-300 rounded-md shadow-sm text-sm">
                </div>
                <div>
                    <label for="ledger-to" class="block text-xs font-medium text-gray-600 mb-1">To</label>
                    <input type="date" id="ledger-to" name="to" value="{{ $to?->toDateString() }}" class="h-10 border-gray-300 rounded-md shadow-sm text-sm">
                </div>
                @php
                    $fyS = now('Asia/Kolkata')->month >= 4 ? now('Asia/Kolkata')->year : now('Asia/Kolkata')->year - 1;
                    $quick = [
                        'This financial year' => ['from' => $fyS . '-04-01', 'to' => now('Asia/Kolkata')->toDateString()],
                        'Last financial year' => ['from' => ($fyS - 1) . '-04-01', 'to' => $fyS . '-03-31'],
                    ];
                @endphp
                <button type="submit" class="{{ $btnPrimary }}">Show</button>
                @foreach ($quick as $label => $q)
                    <a href="{{ route('vendors.ledger', ['vendor' => $vendor] + $q) }}" class="inline-flex items-center h-10 px-3 rounded-md text-sm font-medium text-brand-700 hover:bg-brand-50">{{ $label }}</a>
                @endforeach
                @if ($from)
                    <a href="{{ route('vendors.ledger', $vendor) }}" class="inline-flex items-center h-10 px-3 rounded-md text-sm font-medium text-gray-600 hover:bg-gray-50">All transactions</a>
                @endif
            </form>

            <div class="kpis grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">{{ $from ? 'Billed in period' : 'Total billed' }}</div>
                    <div class="mt-1 text-xl font-bold text-gray-900 font-mono tabular-nums">₹{{ rupees($totals['billed']) }}</div>
                    @if ($totals['debit_notes'] > 0)
                        <div class="text-xs text-gray-500">Debit notes ₹{{ rupees($totals['debit_notes']) }}</div>
                    @endif
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">Paid</div>
                    <div class="mt-1 text-xl font-bold text-money-700 font-mono tabular-nums">₹{{ rupees($totals['paid']) }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">Credit notes</div>
                    <div class="mt-1 text-xl font-bold text-brand-700 font-mono tabular-nums">₹{{ rupees($totals['credit_notes']) }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">{{ $from ? 'Closing balance' : 'Payable' }}</div>
                    @if ($from)
                        <div class="text-xs text-gray-500">Opening ₹{{ $crDr($totals['opening']) }}</div>
                    @endif
                    <div class="mt-1 text-xl font-bold {{ $totals['closing'] > 0 ? 'text-accent-800' : 'text-money-700' }} font-mono tabular-nums">₹{{ $crDr($totals['closing']) }}</div>
                </div>
            </div>

            <div class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm min-w-[700px]">
                        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Date</th>
                                <th class="px-4 py-3 text-left font-semibold">Reference</th>
                                <th class="px-4 py-3 text-left font-semibold">Particulars</th>
                                <th class="px-4 py-3 text-right font-semibold">Debit (₹)</th>
                                <th class="px-4 py-3 text-right font-semibold">Credit (₹)</th>
                                <th class="px-4 py-3 text-right font-semibold">Balance (₹)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @if ($from)
                                <tr class="bg-gray-50/60">
                                    <td class="px-4 py-2 whitespace-nowrap text-gray-700">{{ $from->format('d M Y') }}</td>
                                    <td class="px-4 py-2"></td>
                                    <td class="px-4 py-2 text-gray-700 italic">Opening balance</td>
                                    <td class="px-4 py-2"></td>
                                    <td class="px-4 py-2"></td>
                                    <td class="px-4 py-2 text-right font-mono tabular-nums font-semibold">{{ $crDr($totals['opening']) }}</td>
                                </tr>
                            @endif
                            @forelse ($entries as $e)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-2 whitespace-nowrap text-gray-700">{{ \Illuminate\Support\Carbon::parse($e['date'])->format('d M Y') }}</td>
                                    <td class="px-4 py-2 font-mono text-xs">
                                        @if (isset($e['bill']))
                                            <a href="{{ route('purchases.show', $e['bill']) }}" class="text-brand-700 hover:underline">{{ $e['ref'] }}</a>
                                        @else
                                            <span class="text-gray-700">{{ $e['ref'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-gray-700">{{ $e['particulars'] }}</td>
                                    <td class="px-4 py-2 text-right font-mono tabular-nums {{ $e['debit'] > 0 ? 'text-money-700' : 'text-gray-500' }}">{{ $e['debit'] > 0 ? rupees($e['debit']) : '–' }}</td>
                                    <td class="px-4 py-2 text-right font-mono tabular-nums {{ $e['credit'] > 0 ? '' : 'text-gray-500' }}">{{ $e['credit'] > 0 ? rupees($e['credit']) : '–' }}</td>
                                    <td class="px-4 py-2 text-right font-mono tabular-nums font-semibold {{ $e['balance'] > 0 ? 'text-accent-800' : ($e['balance'] < 0 ? 'text-money-700' : 'text-gray-500') }}">{{ $crDr($e['balance']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">{{ $from ? 'No purchase invoices, notes or payments in this period.' : 'No purchase invoices or payments for this vendor.' }}</td></tr>
                            @endforelse
                        </tbody>
                        @if ($entries->isNotEmpty())
                            <tfoot class="bg-gray-50">
                                <tr class="font-bold border-t-2 border-gray-300">
                                    <td colspan="3" class="px-4 py-3 text-right text-xs uppercase tracking-wider text-gray-700">Closing balance</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-money-700">₹{{ rupees($totals['debits']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums">₹{{ rupees($totals['credits']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums {{ $totals['closing'] > 0 ? 'text-accent-800' : 'text-money-700' }}">₹{{ $crDr($totals['closing']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            <div class="text-xs text-gray-500">
                <strong>Cr</strong> = you owe the vendor · <strong>Dr</strong> = the vendor owes you (advance or refund) · E&amp;OE
            </div>
        </div>
    </div>
</x-app-layout>
