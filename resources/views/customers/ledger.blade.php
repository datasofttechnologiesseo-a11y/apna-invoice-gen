<x-app-layout title="Customer ledger">
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 print:hidden">
            <div>
                <x-breadcrumbs :items="[
                    ['label' => 'Customers', 'href' => route('customers.index')],
                    ['label' => $customer->name],
                    ['label' => 'Ledger'],
                ]" />
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ $customer->name }}</h1>
                <p class="text-sm text-gray-500 mt-1">
                    Customer ledger
                    @if ($customer->gstin)
                        · GSTIN <span class="font-mono">{{ $customer->gstin }}</span>
                    @endif
                </p>
            </div>
            @php
                $period = array_filter(['from' => $from?->toDateString(), 'to' => $to?->toDateString()]);
                $waPhone = \App\Models\Invoice::whatsAppNumber($customer->phone);
                $closing = (float) $totals['outstanding'];
                $waText = 'Dear ' . $customer->name . ', statement of account from ' . $company->name
                    . ($from ? ' for ' . $from->format('d M Y') . ' to ' . $to->format('d M Y') : '') . ': '
                    . ($closing > 0.004 ? 'balance due Rs. ' . inr($closing) : ($closing < -0.004 ? 'Rs. ' . inr(abs($closing)) . ' is with us in your favour' : 'nothing is due'))
                    . ' as on ' . ($to ?? now('Asia/Kolkata'))->format('d M Y') . '. Please ask us for the PDF statement if you need it.';
            @endphp
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('customers.edit', $customer) }}" class="inline-flex items-center h-10 px-4 rounded-md text-sm font-semibold text-gray-800 bg-white ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Edit customer</a>
                @if ($waPhone)
                    <a href="https://wa.me/{{ $waPhone }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center h-10 px-4 rounded-md text-sm font-semibold text-gray-800 bg-white ring-1 ring-inset ring-gray-300 hover:bg-gray-50">WhatsApp<span class="sr-only"> balance to {{ $customer->name }} (opens WhatsApp)</span></a>
                @endif
                <a href="{{ route('customers.ledger.pdf', ['customer' => $customer] + $period + ['inline' => 1]) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 h-10 px-4 rounded-md text-sm font-semibold text-gray-800 bg-white ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print<span class="sr-only"> statement (opens in a new tab)</span>
                </a>
                <a href="{{ route('customers.ledger.pdf', ['customer' => $customer] + $period) }}"
                   class="inline-flex items-center gap-2 h-10 px-4 bg-brand-700 hover:bg-brand-800 text-white font-semibold rounded-md text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download PDF
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 print:py-0">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 print:max-w-none">
            <x-flash />
            @if ($openingBalance)
                <x-opening-balance-panel :balance="$openingBalance" kind="customer"
                    :store="route('customers.opening-payments.store', $customer)"
                    :destroy="fn ($p) => route('customers.opening-payments.destroy', [$customer, $p])" />
            @endif

            {{-- Print header (only when printing) --}}
            <div class="hidden print:block mb-3">
                <div class="text-center border-b-2 border-gray-900 pb-2 mb-3">
                    <div class="text-xl font-bold">{{ $company->name }}</div>
                    @if ($company->gstin)<div class="text-xs">GSTIN: {{ $company->gstin }}</div>@endif
                    <div class="text-base font-semibold mt-1">CUSTOMER LEDGER</div>
                    <div class="text-sm text-gray-700">{{ $customer->name }}@if ($customer->gstin) · GSTIN: {{ $customer->gstin }}@endif</div>
                    <div class="text-xs text-gray-500">Generated: {{ now()->format('d M Y, h:i A') }}</div>
                </div>
            </div>

            {{-- Period: everything before it is carried in as the opening balance. --}}
            <form method="GET" class="bg-white rounded-xl ring-1 ring-gray-200 p-3 sm:p-4 flex flex-wrap items-end gap-3 text-sm print:hidden">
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
                <button type="submit" class="inline-flex items-center h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white">Show</button>
                @foreach ($quick as $label => $q)
                    <a href="{{ route('customers.ledger', ['customer' => $customer] + $q) }}" class="inline-flex items-center h-10 px-3 rounded-md text-sm font-medium text-brand-700 hover:bg-brand-50">{{ $label }}</a>
                @endforeach
                @if ($from)
                    <a href="{{ route('customers.ledger', $customer) }}" class="inline-flex items-center h-10 px-3 rounded-md text-sm font-medium text-gray-600 hover:bg-gray-50">All transactions</a>
                @endif
            </form>

            {{-- Summary cards --}}
            <div class="kpis grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">{{ $from ? 'Invoiced in period' : 'Total invoiced' }}</div>
                    <div class="mt-1 text-xl font-bold text-gray-900 font-mono tabular-nums">₹{{ rupees($totals['invoiced']) }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">Received</div>
                    <div class="mt-1 text-xl font-bold text-money-700 font-mono tabular-nums">₹{{ rupees($totals['received']) }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">Credit notes</div>
                    <div class="mt-1 text-xl font-bold text-brand-700 font-mono tabular-nums">₹{{ rupees($totals['credited']) }}</div>
                </div>
                <div class="bg-white border border-gray-200 rounded-xl p-4">
                    <div class="text-sm font-medium text-gray-600">{{ $from ? 'Closing balance' : 'Outstanding' }}</div>
                    @if ($from)
                        <div class="text-xs text-gray-500">Opening ₹{{ rupees(abs($totals['opening'])) }} {{ $totals['opening'] > 0 ? 'Dr' : ($totals['opening'] < 0 ? 'Cr' : '') }}</div>
                    @endif
                    <div class="mt-1 text-xl font-bold {{ $totals['outstanding'] > 0 ? 'text-accent-800' : 'text-money-700' }} font-mono tabular-nums">₹{{ rupees(abs($totals['outstanding'])) }}{{ $totals['outstanding'] < 0 ? ' Cr' : '' }}</div>
                </div>
            </div>

            {{-- Advances received before the invoice (receipt vouchers). --}}
            @if (\App\Services\CustomerAdvances::available())
                @php $openAdv = $openAdvances ?? collect(); @endphp
                <div class="bg-white border border-gray-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-sm print:hidden">
                    <div class="text-gray-700">
                        @if ($openAdv->isNotEmpty())
                            ₹{{ inr($openAdv->sum(fn ($a) => $a->remaining())) }} of advances is not yet set against an invoice:
                            @foreach ($openAdv as $a)
                                <a href="{{ route('advances.show', $a) }}" class="font-mono text-brand-700 underline underline-offset-2 hover:no-underline">{{ $a->voucher_number }}</a>@if (! $loop->last), @endif
                            @endforeach
                        @else
                            Paid before the invoice? Record it as an advance to give a receipt voucher.
                        @endif
                    </div>
                    <a href="{{ route('advances.create', ['customer' => $customer->id]) }}" class="inline-flex items-center justify-center h-9 px-3 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 shrink-0">Record advance</a>
                </div>
            @endif

            {{-- Customer card --}}
            <div class="bg-white border border-gray-200 rounded-xl p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                    <div class="text-xs font-semibold text-gray-500 mb-1">Bill to</div>
                    <div class="font-semibold text-gray-900">{{ $customer->name }}</div>
                    @if ($customer->address_line1)
                        <div class="text-gray-600">{{ $customer->address_line1 }}</div>
                    @endif
                    @if ($customer->address_line2)
                        <div class="text-gray-600">{{ $customer->address_line2 }}</div>
                    @endif
                    @php
                        // A customer abroad is filed under the "Foreign Country" GST
                        // state; print their country instead of that label.
                        $abroad = in_array((string) $customer->state?->gst_code, ['96', '97'], true);
                        $place = collect([$customer->city, $abroad ? ($customer->country ?: null) : $customer->state?->name])->filter()->implode(', ');
                        $place = trim($place . ($customer->postal_code ? ' ' . $customer->postal_code : ''));
                    @endphp
                    @if ($place !== '')
                        <div class="text-gray-600">{{ $place }}</div>
                    @endif
                    @if ($customer->gstin)<div class="text-gray-700 mt-1">GSTIN: <span class="font-mono">{{ $customer->gstin }}</span></div>@endif
                    @if ($customer->phone)<div class="text-gray-600 text-xs">{{ $customer->phone }}</div>@endif
                    @if ($customer->email)<div class="text-gray-600 text-xs">{{ $customer->email }}</div>@endif
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 mb-1">Issued by</div>
                    <div class="font-semibold text-gray-900">{{ $company->name }}</div>
                    @if ($company->gstin)<div class="text-gray-700">GSTIN: <span class="font-mono">{{ $company->gstin }}</span></div>@endif
                    <div class="text-gray-600 text-xs mt-2">
                        @if ($from)
                            Statement for {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}
                        @else
                            Statement as of {{ now('Asia/Kolkata')->format('d M Y') }}
                        @endif
                    </div>
                </div>
            </div>

            {{-- Ledger table --}}
            <div class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden print:shadow-none">
                <div class="overflow-x-auto">
                    <table class="stack-sm w-full text-sm min-w-[700px]">
                        <thead class="bg-gray-50 text-xs text-gray-600 uppercase print:bg-white">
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
                                    <td data-label="Date" class="px-4 py-2 whitespace-nowrap text-gray-700">{{ $from->format('d M Y') }}</td>
                                    <td data-label="Reference" class="px-4 py-2"></td>
                                    <td class="stack-head px-4 py-2 text-gray-700 italic">Opening balance</td>
                                    <td data-label="Debit" class="px-4 py-2"></td>
                                    <td data-label="Credit" class="px-4 py-2"></td>
                                    <td data-label="Balance" class="px-4 py-2 text-right font-mono tabular-nums font-semibold">{{ rupees(abs($totals['opening'])) }} {{ $totals['opening'] < 0 ? 'Cr' : ($totals['opening'] > 0 ? 'Dr' : '') }}</td>
                                </tr>
                            @endif
                            @forelse ($entries as $e)
                                <tr class="hover:bg-gray-50">
                                    <td data-label="Date" class="px-4 py-2 whitespace-nowrap text-gray-700">{{ \Illuminate\Support\Carbon::parse($e['date'])->format('d M Y') }}</td>
                                    <td data-label="Reference" class="px-4 py-2 font-mono text-xs">
                                        @if ($e['type'] === 'invoice' && isset($e['invoice']))
                                            <a href="{{ route('invoices.show', $e['invoice']) }}" class="text-brand-700 hover:underline">{{ $e['ref'] }}</a>
                                        @else
                                            <span class="text-gray-700">{{ $e['ref'] }}</span>
                                        @endif
                                    </td>
                                    <td class="stack-head px-4 py-2 text-gray-700">
                                        {{ $e['particulars'] }}
                                        
                                    </td>
                                    <td data-label="Debit" class="px-4 py-2 text-right font-mono tabular-nums {{ $e['debit'] > 0 ? '' : 'text-gray-500' }}">
                                        {{ $e['debit'] > 0 ? rupees($e['debit']) : '–' }}
                                    </td>
                                    <td data-label="Credit" class="px-4 py-2 text-right font-mono tabular-nums {{ $e['credit'] > 0 ? 'text-money-700' : 'text-gray-500' }}">
                                        {{ $e['credit'] > 0 ? rupees($e['credit']) : '–' }}
                                    </td>
                                    <td data-label="Balance" class="px-4 py-2 text-right font-mono tabular-nums font-semibold {{ $e['balance'] > 0 ? 'text-accent-800' : ($e['balance'] < 0 ? 'text-money-700' : 'text-gray-500') }}">
                                        {{ rupees(abs($e['balance'])) }} {{ $e['balance'] < 0 ? 'Cr' : ($e['balance'] > 0 ? 'Dr' : '') }}
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="stack-head px-4 py-12 text-center text-gray-500">{{ $from ? 'No invoices or payments in this period.' : 'No invoices or payments for this customer.' }}</td></tr>
                            @endforelse
                        </tbody>
                        @if ($entries->isNotEmpty())
                            <tfoot class="bg-gray-50 print:bg-white">
                                <tr class="font-bold border-t-2 border-gray-300">
                                    <td colspan="3" class="stack-head px-4 py-3 text-right text-xs uppercase tracking-wider text-gray-700">Closing balance</td>
                                    <td data-label="Debit" class="px-4 py-3 text-right font-mono tabular-nums">₹{{ rupees($totals['invoiced']) }}</td>
                                    <td data-label="Credit" class="px-4 py-3 text-right font-mono tabular-nums text-money-700">₹{{ rupees($totals['received'] + $totals['credited']) }}</td>
                                    <td data-label="Balance" class="px-4 py-3 text-right font-mono tabular-nums {{ $totals['outstanding'] > 0 ? 'text-accent-800' : 'text-money-700' }}">
                                        ₹{{ rupees(abs($totals['outstanding'])) }} {{ $totals['outstanding'] > 0 ? 'Dr' : ($totals['outstanding'] < 0 ? 'Cr' : '') }}
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            <div class="text-xs text-gray-500">
                <strong>Dr</strong> = customer owes us · <strong>Cr</strong> = we owe customer (advance) · E&amp;OE
            </div>
        </div>
    </div>

    <style>
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { background: white !important; font-size: 10px; }
            table { font-size: 9px !important; }
            th, td { padding: 4px 6px !important; }
        }
    </style>
</x-app-layout>
