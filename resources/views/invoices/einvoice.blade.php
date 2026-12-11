<x-app-layout title="E-invoice">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $card = 'bg-white rounded-xl ring-1 ring-gray-200';
        $input = 'mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600';
        $label = 'block text-sm font-medium text-gray-700';
        $writable = ! $invoice->isDraft() && ! $invoice->isCancelled() && ! $invoice->softEditLockProblem();
        $cust = $invoice->billedCustomer();
        $supply = \App\Services\EInvoiceJson::supplyCode($invoice);
        $supplyLabels = ['B2B' => 'B2B', 'SEZWP' => 'SEZ with IGST', 'SEZWOP' => 'SEZ without IGST', 'EXPWP' => 'Export with IGST', 'EXPWOP' => 'Export without IGST'];
    @endphp

    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Invoices', 'href' => route('invoices.index')],
            ['label' => $invoice->displayNumber(), 'href' => route('invoices.show', $invoice)],
            ['label' => 'E-invoice'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">E-invoice</h1>
        <p class="text-sm text-gray-500 mt-1">
            Invoice {{ $invoice->displayNumber() }} · {{ $cust?->name }} · ₹{{ inr($invoice->grand_total) }}@if ($supply) · {{ $supplyLabels[$supply] ?? $supply }}@endif
        </p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @if ($invoice->irn)
                <div class="{{ $card }} p-5 sm:p-6 flex flex-col sm:flex-row gap-5">
                    <div class="flex-1 min-w-0 text-sm">
                        <h2 class="font-semibold text-gray-900">IRN recorded</h2>
                        <dl class="mt-2 space-y-1.5">
                            <div><dt class="text-xs text-gray-500">IRN</dt><dd class="font-mono text-xs break-all text-gray-900">{{ $invoice->irn }}</dd></div>
                            <div class="flex flex-wrap gap-x-6 gap-y-1.5">
                                <div><dt class="text-xs text-gray-500">Ack no.</dt><dd class="font-mono text-gray-900">{{ $invoice->irn_ack_number ?: '-' }}</dd></div>
                                <div><dt class="text-xs text-gray-500">Ack date</dt><dd class="text-gray-900">{{ $invoice->irn_ack_date?->format('d M Y, h:i A') ?? '-' }}</dd></div>
                            </div>
                        </dl>
                        @if (! $invoice->irn_signed_qr)
                            <p class="mt-3 text-accent-800">Add the signed QR code below to print the e-invoice QR on the invoice (Rule 48(4)).</p>
                        @else
                            <p class="mt-3 text-gray-600">The QR code and IRN print on the invoice, its PDF and the customer's link.</p>
                        @endif
                        @if ($writable && \App\Support\Team::can('invoices.einvoice.destroy'))
                            <form method="POST" action="{{ route('invoices.einvoice.destroy', $invoice) }}" class="mt-3"
                                  onsubmit="return confirm('Remove the IRN from this invoice? Do this only if it was entered by mistake or cancelled on the e-invoice portal.')">
                                @csrf
                                <button type="submit" class="text-sm font-semibold text-danger-700 underline underline-offset-2">Remove IRN</button>
                            </form>
                        @endif
                    </div>
                    @if ($invoice->irn_signed_qr)
                        <img src="{{ \App\Support\EInvoiceQr::svgDataUri($invoice->irn_signed_qr, 160) }}" alt="E-invoice QR code" width="160" height="160" class="w-40 h-40 shrink-0 self-start">
                    @endif
                </div>
            @endif

            @if ($check['errors'] && ! $invoice->irn)
                <div class="p-4 rounded-xl bg-danger-50 border border-danger-200 text-sm text-danger-900">
                    <div class="font-semibold">Fix these before downloading the file</div>
                    <ul class="mt-2 list-disc pl-5 space-y-1">
                        @foreach ($check['errors'] as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                    <div class="mt-3 flex flex-wrap gap-3">
                        @if (\App\Support\Team::can('company.edit'))
                            <a href="{{ route('company.edit') }}" class="font-semibold underline underline-offset-2">Company settings</a>
                        @endif
                        @if ($invoice->customer_id)
                            <a href="{{ route('customers.edit', $invoice->customer_id) }}" class="font-semibold underline underline-offset-2">Edit customer</a>
                        @endif
                    </div>
                </div>
            @endif
            @if ($check['warnings'])
                <div class="p-4 rounded-xl bg-accent-50 border border-accent-200 text-sm text-accent-900">
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach ($check['warnings'] as $w)<li>{{ $w }}</li>@endforeach
                    </ul>
                </div>
            @endif

            @unless ($invoice->irn)
                <div class="{{ $card }} p-5 sm:p-6">
                    <h2 class="font-semibold text-gray-900">1. Download the e-invoice file</h2>
                    <p class="mt-0.5 text-sm text-gray-600">Schema 1.1 JSON, as the IRP's bulk generation tool writes it.</p>
                    @if (! $check['errors'])
                        <form method="POST" action="{{ route('invoices.einvoice.json', $invoice) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="{{ $btnPrimary }}">
                                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                Download JSON
                            </button>
                        </form>
                    @endif
                    <p class="mt-3 text-xs text-gray-500">Many invoices at once: <a href="{{ route('finance.einvoices', ['month' => $invoice->invoice_date?->format('Y-m')]) }}" class="font-semibold text-brand-700 underline underline-offset-2">E-invoices for the month</a>.</p>
                </div>

                <div class="{{ $card }} p-5 sm:p-6">
                    <h2 class="font-semibold text-gray-900">2. Generate the IRN on the e-invoice portal</h2>
                    <ol class="mt-2 list-decimal pl-5 space-y-1 text-sm text-gray-700">
                        <li>Sign in at <a href="https://einvoice1.gst.gov.in" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline underline-offset-2">einvoice1.gst.gov.in</a> with your e-invoice login.</li>
                        <li>Open <strong>e-Invoice</strong> &rsaquo; <strong>Bulk Upload</strong>, choose the file and upload it.</li>
                        <li>Download the result, or copy the IRN, Ack No, Ack Date and Signed QR Code shown.</li>
                    </ol>
                    <p class="mt-3 text-xs text-gray-500">You upload it on the government portal yourself. No login details are shared with Apna Invoice.</p>
                </div>
            @endunless

            @if ($writable)
                <div class="{{ $card }} p-5 sm:p-6 space-y-5">
                    <div>
                        <h2 class="font-semibold text-gray-900">{{ $invoice->irn ? 'Update IRN details' : '3. Record the IRN' }}</h2>
                        <p class="mt-0.5 text-sm text-gray-600">Upload the file the portal gave you, or enter the details.</p>
                    </div>

                    <form method="POST" action="{{ route('invoices.einvoice.store', $invoice) }}" enctype="multipart/form-data" class="flex flex-col sm:flex-row sm:items-end gap-3">
                        @csrf
                        <div class="flex-1">
                            <label for="result_file" class="{{ $label }}">Result file from the portal</label>
                            <input id="result_file" name="result_file" type="file" required accept=".json,.xlsx,.csv,.ods,.txt"
                                   class="mt-1 block w-full text-sm text-gray-700 file:mr-3 file:h-10 file:px-4 file:rounded-md file:border-0 file:bg-gray-100 file:text-sm file:font-semibold file:text-gray-800 hover:file:bg-gray-200">
                            <p class="mt-1 text-xs text-gray-500">JSON or Excel with the IRN. Matched to this invoice by its number.</p>
                            <x-input-error :messages="$errors->get('result_file')" class="mt-1" />
                        </div>
                        <button type="submit" class="{{ $btnSecondary }}">Upload</button>
                    </form>

                    <div class="relative text-center text-xs text-gray-400">
                        <span class="relative z-10 bg-white px-2">or enter the details</span>
                        <span class="absolute inset-x-0 top-1/2 border-t border-gray-200" aria-hidden="true"></span>
                    </div>

                    <form method="POST" action="{{ route('invoices.einvoice.store', $invoice) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="irn" class="{{ $label }}">IRN</label>
                            <input id="irn" name="irn" type="text" maxlength="64" spellcheck="false" autocomplete="off"
                                   value="{{ old('irn', $invoice->irn) }}" class="{{ $input }} font-mono text-xs" placeholder="64 characters">
                            <x-input-error :messages="$errors->get('irn')" class="mt-1" />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="irn_ack_number" class="{{ $label }}">Ack no.</label>
                                <input id="irn_ack_number" name="irn_ack_number" type="text" inputmode="numeric" maxlength="20"
                                       value="{{ old('irn_ack_number', $invoice->irn_ack_number) }}" class="{{ $input }} font-mono">
                                <x-input-error :messages="$errors->get('irn_ack_number')" class="mt-1" />
                            </div>
                            <div>
                                <label for="irn_ack_date" class="{{ $label }}">Ack date</label>
                                <input id="irn_ack_date" name="irn_ack_date" type="datetime-local"
                                       value="{{ old('irn_ack_date', $invoice->irn_ack_date?->format('Y-m-d\TH:i')) }}" class="{{ $input }}">
                                <x-input-error :messages="$errors->get('irn_ack_date')" class="mt-1" />
                            </div>
                        </div>
                        <div>
                            <label for="irn_signed_qr" class="{{ $label }}">Signed QR code</label>
                            <textarea id="irn_signed_qr" name="irn_signed_qr" rows="4" maxlength="4000" spellcheck="false"
                                      class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-xs font-mono focus:border-brand-600 focus:ring-brand-600"
                                      placeholder="The long text starting with eyJ">{{ old('irn_signed_qr', $invoice->irn_signed_qr) }}</textarea>
                            <p class="mt-1 text-xs text-gray-500">Printed as the QR code on the invoice. Pasting it alone also fills the IRN and its date.</p>
                            <x-input-error :messages="$errors->get('irn_signed_qr')" class="mt-1" />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="{{ $btnPrimary }}">Save IRN</button>
                            <a href="{{ route('invoices.show', $invoice) }}" class="{{ $btnSecondary }}">Back to invoice</a>
                        </div>
                    </form>
                </div>
            @else
                <div class="text-sm text-gray-600">
                    {{ $invoice->softEditLockProblem() ?? 'An IRN can be recorded only on an issued invoice.' }}
                    <a href="{{ route('invoices.show', $invoice) }}" class="font-semibold text-brand-700 underline underline-offset-2">Back to invoice</a>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
