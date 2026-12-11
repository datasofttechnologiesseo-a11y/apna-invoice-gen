<x-app-layout title="E-way bill">
    @php
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm transition';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 transition';
        $card = 'bg-white rounded-xl ring-1 ring-gray-200';
        $input = 'mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600';
        $label = 'block text-sm font-medium text-gray-700';
        $mode = old('transport_mode', $invoice->transport_mode ?: 'Road');
        $writable = ! $invoice->isDraft() && ! $invoice->isCancelled() && ! $invoice->softEditLockProblem();
        $cust = $invoice->billedCustomer();
        // Company, customer and item problems show at once; transport ones only
        // after a download was tried, next to the transport form.
        $setupErrors = array_values(array_diff($check['errors'], $check['transport'] ?? []));
        $transportErrors = session('error') ? ($check['transport'] ?? []) : [];
    @endphp

    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Invoices', 'href' => route('invoices.index')],
            ['label' => $invoice->displayNumber(), 'href' => route('invoices.show', $invoice)],
            ['label' => 'E-way bill'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">E-way bill</h1>
        <p class="text-sm text-gray-500 mt-1">
            Invoice {{ $invoice->displayNumber() }} · {{ $cust?->name }} · ₹{{ inr($invoice->grand_total) }}
        </p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @if ($invoice->eway_bill_number)
                <div class="p-4 rounded-xl bg-money-50 border border-money-200 text-sm text-money-900">
                    <div class="font-semibold">E-way bill <span class="font-mono">{{ $invoice->eway_bill_number }}</span></div>
                    <div class="mt-0.5">
                        @if ($invoice->eway_bill_date)Generated {{ $invoice->eway_bill_date->format('d M Y, h:i A') }}.@endif
                        @if ($invoice->eway_bill_valid_until) Valid until {{ $invoice->eway_bill_valid_until->format('d M Y, h:i A') }}.@endif
                        Printed on the invoice.
                    </div>
                </div>
            @endif

            @if ($setupErrors)
                <div class="p-4 rounded-xl bg-danger-50 border border-danger-200 text-sm text-danger-900">
                    <div class="font-semibold">Fix these before downloading the file</div>
                    <ul class="mt-2 list-disc pl-5 space-y-1">
                        @foreach ($setupErrors as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                    <div class="mt-3 flex flex-wrap gap-2">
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

            {{-- Step 1: Part B, saved on the invoice, then the file. --}}
            <form method="POST" action="{{ route('invoices.eway-bill.json', $invoice) }}" class="{{ $card }} p-5 sm:p-6 space-y-5"
                  x-data="{ mode: @js($mode) }">
                @csrf
                <div>
                    <h2 class="font-semibold text-gray-900">1. Transport details</h2>
                    <p class="mt-0.5 text-sm text-gray-600">Saved on the invoice and printed in the transport box.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="transport_mode" class="{{ $label }}">Mode</label>
                        <select id="transport_mode" name="transport_mode" x-model="mode" class="{{ $input }}" @disabled(! $writable)>
                            @foreach (array_keys(\App\Services\EwayBillJson::MODES) as $m)
                                <option value="{{ $m }}" @selected($mode === $m)>{{ $m }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('transport_mode')" class="mt-1" />
                    </div>
                    <div>
                        <label for="transport_distance_km" class="{{ $label }}">Approximate distance (km)</label>
                        <input id="transport_distance_km" name="transport_distance_km" type="number" min="0" max="{{ \App\Services\EwayBillJson::MAX_DISTANCE_KM }}" inputmode="numeric"
                               value="{{ old('transport_distance_km', $invoice->transport_distance_km) }}" class="{{ $input }}" placeholder="0" @disabled(! $writable)>
                        <p class="mt-1 text-xs text-gray-500">Leave 0 and the portal works it out from the two PIN codes.</p>
                        <x-input-error :messages="$errors->get('transport_distance_km')" class="mt-1" />
                    </div>
                    <div x-show="mode === 'Road'">
                        <label for="vehicle_number" class="{{ $label }}">Vehicle number</label>
                        <input id="vehicle_number" name="vehicle_number" type="text" maxlength="30" autocapitalize="characters" spellcheck="false"
                               value="{{ old('vehicle_number', $invoice->vehicle_number) }}" class="{{ $input }} uppercase font-mono" placeholder="MH12AB1234" @disabled(! $writable)>
                        <x-input-error :messages="$errors->get('vehicle_number')" class="mt-1" />
                    </div>
                    <div>
                        <label for="transporter_name" class="{{ $label }}">Transporter name (optional)</label>
                        <input id="transporter_name" name="transporter_name" type="text" maxlength="120"
                               value="{{ old('transporter_name', $invoice->transporter_name) }}" class="{{ $input }}" @disabled(! $writable)>
                    </div>
                    <div>
                        <label for="transporter_id" class="{{ $label }}">Transporter ID (GSTIN or TRANSIN)</label>
                        <input id="transporter_id" name="transporter_id" type="text" maxlength="40" autocapitalize="characters" spellcheck="false"
                               value="{{ old('transporter_id', $invoice->transporter_id) }}" class="{{ $input }} uppercase font-mono" @disabled(! $writable)>
                        <p class="mt-1 text-xs text-gray-500" x-show="mode === 'Road'">Without a vehicle number, the transporter adds the vehicle on the portal.</p>
                        <x-input-error :messages="$errors->get('transporter_id')" class="mt-1" />
                    </div>
                    <div x-show="mode !== 'Road'" x-cloak>
                        <label for="transport_doc_number" class="{{ $label }}">Transport document number</label>
                        <input id="transport_doc_number" name="transport_doc_number" type="text" maxlength="15"
                               value="{{ old('transport_doc_number', $invoice->transport_doc_number) }}" class="{{ $input }} font-mono" @disabled(! $writable)>
                        <p class="mt-1 text-xs text-gray-500">Railway receipt, airway bill or bill of lading.</p>
                        <x-input-error :messages="$errors->get('transport_doc_number')" class="mt-1" />
                    </div>
                    <div x-show="mode !== 'Road'" x-cloak>
                        <label for="transport_doc_date" class="{{ $label }}">Transport document date</label>
                        <input id="transport_doc_date" name="transport_doc_date" type="date"
                               value="{{ old('transport_doc_date', $invoice->transport_doc_date?->toDateString()) }}" class="{{ $input }}" @disabled(! $writable)>
                        <x-input-error :messages="$errors->get('transport_doc_date')" class="mt-1" />
                    </div>
                </div>

                @if ($transportErrors)
                    <ul class="p-3 rounded-lg bg-danger-50 border border-danger-200 text-sm text-danger-900 list-disc pl-8 space-y-1">
                        @foreach ($transportErrors as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                @endif

                <div class="rounded-lg bg-gray-50 p-4 text-sm text-gray-700 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <div class="text-xs uppercase font-semibold text-gray-500">From</div>
                        <div class="mt-1">{{ $invoice->company->name }}</div>
                        <div class="text-gray-600">{{ $invoice->company->city }}{{ $invoice->company->postal_code ? ' ' . $invoice->company->postal_code : '' }}{{ $invoice->company->state?->name ? ', ' . $invoice->company->state->name : '' }}</div>
                    </div>
                    <div>
                        <div class="text-xs uppercase font-semibold text-gray-500">To{{ $invoice->hasSeparateShipTo() ? ' (ship to)' : '' }}</div>
                        @if ($invoice->hasSeparateShipTo())
                            <div class="mt-1">{{ $invoice->ship_to_name ?: $cust?->name }}</div>
                            <div class="text-gray-600">{{ $invoice->ship_to_city }}{{ $invoice->ship_to_postal_code ? ' ' . $invoice->ship_to_postal_code : '' }}{{ $invoice->shipToState?->name ? ', ' . $invoice->shipToState->name : '' }}</div>
                        @else
                            <div class="mt-1">{{ $cust?->name }}</div>
                            <div class="text-gray-600">{{ $cust?->city }}{{ $cust?->postal_code ? ' ' . $cust->postal_code : '' }}{{ $cust?->state?->name ? ', ' . $cust->state->name : '' }}</div>
                        @endif
                    </div>
                </div>

                @if ($writable)
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="{{ $btnPrimary }}">
                            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Save and download JSON
                        </button>
                        <span class="text-xs text-gray-500">File for the portal's bulk generation.</span>
                    </div>
                @endif
            </form>

            {{-- Step 2: on the portal. --}}
            <div class="{{ $card }} p-5 sm:p-6">
                <h2 class="font-semibold text-gray-900">2. Generate on the e-way bill portal</h2>
                <ol class="mt-2 list-decimal pl-5 space-y-1 text-sm text-gray-700">
                    <li>Sign in at <a href="https://ewaybillgst.gov.in" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline underline-offset-2">ewaybillgst.gov.in</a> with your e-way bill login.</li>
                    <li>Open <strong>E-Waybill</strong> &rsaquo; <strong>Generate Bulk</strong>.</li>
                    <li>Choose the downloaded file and click <strong>Upload &amp; Generate</strong>.</li>
                    <li>Note the 12-digit e-way bill number the portal shows, and record it below.</li>
                </ol>
                <p class="mt-3 text-xs text-gray-500">You upload it on the government portal yourself. No login details are shared with Apna Invoice.</p>
            </div>

            {{-- Step 3: the number back on the invoice. --}}
            @if ($writable)
                <form method="POST" action="{{ route('invoices.eway-bill.store', $invoice) }}" class="{{ $card }} p-5 sm:p-6 space-y-4">
                    @csrf
                    <div>
                        <h2 class="font-semibold text-gray-900">3. Record the e-way bill number</h2>
                        <p class="mt-0.5 text-sm text-gray-600">Printed on the invoice for the transporter.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="eway_bill_number" class="{{ $label }}">E-way bill number</label>
                            <input id="eway_bill_number" name="eway_bill_number" type="text" inputmode="numeric" maxlength="16" required
                                   value="{{ old('eway_bill_number', $invoice->eway_bill_number) }}" class="{{ $input }} font-mono" placeholder="12 digits">
                            <x-input-error :messages="$errors->get('eway_bill_number')" class="mt-1" />
                        </div>
                        <div>
                            <label for="eway_bill_date" class="{{ $label }}">Generated on</label>
                            <input id="eway_bill_date" name="eway_bill_date" type="datetime-local"
                                   value="{{ old('eway_bill_date', $invoice->eway_bill_date?->format('Y-m-d\TH:i')) }}" class="{{ $input }}">
                            <x-input-error :messages="$errors->get('eway_bill_date')" class="mt-1" />
                        </div>
                        <div>
                            <label for="eway_bill_valid_until" class="{{ $label }}">Valid until</label>
                            <input id="eway_bill_valid_until" name="eway_bill_valid_until" type="datetime-local"
                                   value="{{ old('eway_bill_valid_until', $invoice->eway_bill_valid_until?->format('Y-m-d\TH:i')) }}" class="{{ $input }}">
                            <x-input-error :messages="$errors->get('eway_bill_valid_until')" class="mt-1" />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="{{ $btnPrimary }}">Save e-way bill number</button>
                        <a href="{{ route('invoices.show', $invoice) }}" class="{{ $btnSecondary }}">Back to invoice</a>
                    </div>
                </form>
            @else
                <div class="text-sm text-gray-600">
                    {{ $invoice->softEditLockProblem() ?? 'E-way bill details can be added only to an issued invoice.' }}
                    <a href="{{ route('invoices.show', $invoice) }}" class="font-semibold text-brand-700 underline underline-offset-2">Back to invoice</a>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
