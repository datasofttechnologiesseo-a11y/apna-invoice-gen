<x-app-layout title="E-invoices">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $supplyLabels = ['B2B' => 'B2B', 'SEZWP' => 'SEZ with IGST', 'SEZWOP' => 'SEZ without IGST', 'EXPWP' => 'Export with IGST', 'EXPWOP' => 'Export without IGST'];
    @endphp

    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'GST returns', 'href' => route('finance.returns')],
            ['label' => 'GST filing centre', 'href' => route('finance.returns', $period->query())],
            ['label' => 'E-invoices'],
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">E-invoices</h1>
                <p class="text-sm text-gray-500 mt-1">{{ $period->label() }} · {{ $company->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
            @if ($rows->isNotEmpty())
                {{-- The list below with IRN and acknowledgement, for this period. --}}
                <x-export-toolbar :xlsx="\App\Support\Team::can('reports.export') ? route('reports.export', ['report' => 'e-invoices', 'format' => 'xlsx'] + $period->query()) : null"
                                  :csv="\App\Support\Team::can('reports.export') ? route('reports.export', ['report' => 'e-invoices', 'format' => 'csv'] + $period->query()) : null" />
            @endif
            @if ($pending > 0)
                <a href="{{ route('finance.einvoices.json', $period->query()) }}" class="{{ $btnPrimary }}"
                   title="Upload on einvoice1.gst.gov.in: e-Invoice > Bulk Upload">
                    <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    JSON for {{ $pending }} {{ \Illuminate\Support\Str::plural('invoice', $pending) }}
                </a>
            @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            @if ($errors->any())
                <x-flash type="error" :message="$errors->all()[0]" :auto="false" />
            @endif

            @include('finance.partials.return-period', ['period' => $period])

            @unless ($company->einvoice_enabled)
                <div class="p-4 rounded-xl bg-accent-50 border border-accent-200 text-sm text-accent-900">
                    E-invoicing is off for {{ $company->name }}. It applies once aggregate turnover in any year since 2017-18 crosses ₹5 crore.
                    @if (\App\Support\Team::can('company.edit'))
                        Turn it on in <a href="{{ route('company.edit') }}#einvoicing" class="font-semibold underline underline-offset-2">company settings</a> to see the e-invoice steps on each invoice.
                    @endif
                </div>
            @endunless

            <div class="p-4 rounded-xl bg-brand-50 border border-brand-200 text-sm text-brand-900 leading-relaxed">
                B2B, SEZ and export invoices issued in the period. Download the JSON, upload it on
                <a href="https://einvoice1.gst.gov.in" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2">einvoice1.gst.gov.in</a>
                under e-Invoice &rsaquo; Bulk Upload, then upload the result file here to record every IRN at once.
                Credit notes to these customers need an IRN too. This file has invoices and debit notes only, so make the IRN for a credit note on the portal.
            </div>

            <div class="grid grid-cols-3 gap-3">
                @foreach ([['IRN recorded', $done], ['Ready', $pending], ['Need details', $blocked]] as [$l, $v])
                    <div class="p-3 sm:p-4 rounded-xl bg-white ring-1 ring-gray-200 text-center">
                        <div class="text-xs font-medium text-gray-600">{{ $l }}</div>
                        <div class="mt-1 font-display text-xl font-extrabold text-gray-900 tabular-nums">{{ $v }}</div>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('finance.einvoices.import', $period->query()) }}" enctype="multipart/form-data"
                  class="bg-white rounded-xl ring-1 ring-gray-200 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-end gap-3">
                @csrf
                <div class="flex-1">
                    <label for="result_file" class="block text-sm font-medium text-gray-700">Result file from the portal</label>
                    <input id="result_file" name="result_file" type="file" required accept=".json,.xlsx,.csv,.ods,.txt"
                           class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:h-10 file:px-4 file:rounded-md file:border-0 file:bg-gray-100 file:text-sm file:font-semibold file:text-gray-800 hover:file:bg-gray-200">
                    <p class="mt-1 text-xs text-gray-500">JSON or Excel with IRNs. Each IRN goes to the invoice with the same number.</p>
                </div>
                <button type="submit" class="{{ $btnSecondary }}">Record IRNs</button>
            </form>

            <div class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                @if ($rows->isEmpty())
                    <div class="px-5 py-8 text-sm text-gray-500 text-center">No B2B, SEZ or export invoices in this period.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="px-4 py-2.5 text-left font-semibold">Invoice</th>
                                    <th class="px-4 py-2.5 text-left font-semibold">Date</th>
                                    <th class="px-4 py-2.5 text-left font-semibold">Customer</th>
                                    <th class="px-4 py-2.5 text-left font-semibold">Type</th>
                                    <th class="px-4 py-2.5 text-right font-semibold">Value</th>
                                    <th class="px-4 py-2.5 text-left font-semibold">IRN</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($rows as $row)
                                    @php $inv = $row['invoice']; $code = \App\Services\EInvoiceJson::supplyCode($inv); @endphp
                                    <tr>
                                        <td class="px-4 py-2.5 whitespace-nowrap">
                                            <a href="{{ route('invoices.einvoice', $inv) }}" class="font-semibold text-brand-700 hover:underline">{{ $inv->invoice_number }}</a>
                                        </td>
                                        <td class="px-4 py-2.5 whitespace-nowrap text-gray-700">{{ $inv->invoice_date?->format('d M Y') }}</td>
                                        <td class="px-4 py-2.5 text-gray-900">{{ $inv->billedCustomer()?->name }}</td>
                                        <td class="px-4 py-2.5 whitespace-nowrap text-gray-700">{{ $supplyLabels[$code] ?? $code }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">₹{{ inr($inv->grand_total) }}</td>
                                        <td class="px-4 py-2.5">
                                            @if ($inv->irn)
                                                <span class="inline-flex items-center gap-1 text-money-700 font-semibold">Recorded</span>
                                                <span class="block font-mono text-xs text-gray-500" title="{{ $inv->irn }}">{{ \Illuminate\Support\Str::limit($inv->irn, 16, '…') }}</span>
                                            @elseif ($row['errors'])
                                                <a href="{{ route('invoices.einvoice', $inv) }}" class="text-danger-700 font-semibold hover:underline" title="{{ implode(' ', $row['errors']) }}">Needs details</a>
                                                <span class="block text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($row['errors'][0], 70) }}</span>
                                            @else
                                                <span class="text-gray-700">Ready</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
