@php
    // One definition of "the list is filtered", used by the clear link and the
    // empty state below. Date bounds count: a month-filtered list that shows
    // "create your first invoice" and no way back is the worst of both.
    $hasFilters = filled(request('search')) || filled(request('status'))
        || filled(request('from')) || filled(request('to'));
@endphp

<x-app-layout title="Invoices">
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ __('Invoices') }}</h1>
            <div class="flex flex-wrap items-center gap-2">
                <x-export-toolbar report="sales-register" />
                @if (\App\Support\Team::can('invoices.gstr1'))
                <a href="{{ route('invoices.gstr1', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()]) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 bg-white ring-1 ring-gray-300 hover:ring-brand-400 text-gray-700 hover:text-brand-700 text-sm font-medium rounded-md transition"
                   title="Download this month's invoices as a GSTR-1 CSV">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6h13M3 7h13v6m0 0H3"/></svg>
                    GSTR-1 (this month)
                </a>
                @endif
                @if (\App\Models\RecurringInvoice::available())
                <a href="{{ route('recurring-invoices.index') }}" class="inline-flex items-center min-h-[40px] px-3 text-sm font-semibold text-gray-700 hover:text-gray-900 hover:underline">Recurring</a>
                @endif
                <a href="{{ route('invoices.create') }}" class="inline-flex items-center gap-1 px-4 py-2 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-md shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    New invoice
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @include('partials.sales-tabs', ['active' => 'invoices', 'stats' => $salesStats ?? []])

            {{-- Ticked rows go to one form (checkboxes use form="invoice-bulk"),
                 so the per-row delete and cancel forms stay as they are. --}}
            <div class="bg-white rounded-2xl shadow-card ring-1 ring-gray-100 overflow-hidden"
                 x-data="{ selected: [], pageIds: @js($invoices->pluck('id')->map(fn ($id) => (string) $id)->values()),
                           get allOn() { return this.pageIds.length > 0 && this.pageIds.every(id => this.selected.includes(id)); },
                           toggleAll(on) { this.selected = on ? [...this.pageIds] : []; } }">
                {{-- Nothing to filter until there is something in the list. Showing an
                     empty search bar to a new user is noise in front of the one thing
                     they actually came here to do. --}}
                @if (! $invoices->isEmpty() || $hasFilters)
                {{-- Status chips: counted within the same search and dates. --}}
                @php
                    $chips = ['' => 'All', 'draft' => 'Drafts', 'outstanding' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
                    $activeChip = (string) request('status', '');
                @endphp
                <nav aria-label="Invoice status" class="px-4 pt-4 -mb-1 flex gap-2 overflow-x-auto [scrollbar-width:none]">
                    @foreach ($chips as $key => $chipLabel)
                        @php $on = $activeChip === $key; @endphp
                        <a href="{{ route('invoices.index', array_filter(['status' => $key ?: null, 'search' => request('search'), 'from' => request('from'), 'to' => request('to')])) }}"
                           @if ($on) aria-current="page" @endif
                           class="shrink-0 inline-flex items-center gap-1.5 h-9 px-3.5 rounded-full text-sm font-semibold ring-1 transition {{ $on ? 'bg-brand-700 text-white ring-brand-700' : ($key === 'overdue' && ($chipCounts['overdue'] ?? 0) > 0 ? 'bg-white text-danger-700 ring-danger-200 hover:bg-danger-50' : 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50') }}">
                            {{ $chipLabel }}
                            <span class="tabular-nums text-xs font-medium {{ $on ? 'text-brand-100' : 'text-gray-500' }}">{{ $chipCounts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
                <form method="GET" class="p-4 border-b border-gray-100 flex flex-wrap gap-3 items-center">
                    <x-search-suggest
                        scope="invoices"
                        placeholder="Search by invoice #, customer, mobile, GSTIN or amount"
                        label="Search by invoice number, customer, mobile, GSTIN or amount"
                        all-label="See all invoices matching" />
                    {{-- The chips choose the status; old links with ?status=final still work. --}}
                    @if (filled(request('status')))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                    {{-- Labelled on every screen: on a phone two bare date boxes
                         gave no hint which one was the start. --}}
                    <div class="grid grid-cols-2 gap-3 w-full sm:w-auto sm:flex sm:items-center">
                        <label class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-1.5 text-xs sm:text-sm text-gray-600">
                            <span>From</span>
                            <input type="date" name="from" value="{{ request('from') }}" class="w-full sm:w-auto h-10 border-gray-300 rounded-md shadow-sm text-sm" aria-label="Invoices dated from">
                        </label>
                        <label class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-1.5 text-xs sm:text-sm text-gray-600">
                            <span>To</span>
                            <input type="date" name="to" value="{{ request('to') }}" class="w-full sm:w-auto h-10 border-gray-300 rounded-md shadow-sm text-sm" aria-label="Invoices dated up to">
                        </label>
                    </div>
                    <button class="inline-flex items-center justify-center w-full sm:w-auto h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">Apply</button>
                    @if ($hasFilters)
                        <a href="{{ route('invoices.index') }}" class="inline-flex items-center min-h-[40px] text-sm text-gray-600 hover:text-gray-900 hover:underline">Clear</a>
                    @endif
                </form>
                @if (! $invoices->isEmpty())
                    <p class="px-4 py-2.5 border-b border-gray-100 bg-gray-50 text-sm text-gray-600">
                        {{ number_format((int) $listTotals->n) }} {{ (int) $listTotals->n === 1 ? 'invoice' : 'invoices' }}
                        <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                        Total <span class="font-mono font-semibold text-gray-900">₹{{ rupees((float) $listTotals->total) }}</span>
                        @if (request('status') !== 'draft')
                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                            To receive <span class="font-mono font-semibold {{ (float) $listTotals->balance > 0 ? 'text-accent-800' : 'text-gray-900' }}">₹{{ rupees((float) $listTotals->balance) }}</span>
                        @endif
                    </p>
                @endif
                @endif

                @if (! $invoices->isEmpty())
                    <form id="invoice-bulk" method="POST" action="{{ route('invoices.bulk-pdf') }}"
                          class="px-4 py-2.5 border-b border-gray-100 flex flex-wrap items-center gap-2 text-sm">
                        @csrf
                        <label class="inline-flex items-center gap-2 min-h-[40px] text-gray-700 md:hidden">
                            <input type="checkbox" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                   :checked="allOn" @change="toggleAll($event.target.checked)" aria-label="Select all invoices on this page">
                            Select all
                        </label>
                        <span class="text-gray-600" x-show="selected.length === 0">Tick invoices to download their PDFs or email reminders.</span>
                        <span class="font-semibold text-gray-900" x-show="selected.length > 0" x-cloak>
                            <span x-text="selected.length"></span> selected
                        </span>
                        <div class="flex flex-wrap items-center gap-2 sm:ml-auto" x-show="selected.length > 0" x-cloak>
                            <button type="submit" formaction="{{ route('invoices.bulk-pdf') }}"
                                    class="inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50"
                                    title="One ZIP file with a PDF of each issued invoice">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                                Download PDFs
                            </button>
                            <button type="submit" formaction="{{ route('invoices.bulk-remind') }}"
                                    class="inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50"
                                    title="Email a payment reminder to each customer who still owes money">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                Email reminders
                            </button>
                            <button type="button" @click="selected = []" class="inline-flex items-center min-h-[40px] px-2 text-gray-600 hover:text-gray-900 hover:underline">Clear</button>
                        </div>
                    </form>
                @endif

                @if ($invoices->isEmpty())
                    <x-empty-state
                        icon="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                        :title="$hasFilters ? 'No invoices match that filter' : 'No invoices yet'"
                        :description="$hasFilters ? 'Change the search or clear the filters.' : 'Add the customer and items, then save. Share the PDF on WhatsApp or email from the next screen.'"
                        :actionHref="$hasFilters ? route('invoices.index') : route('invoices.create')"
                        :actionLabel="$hasFilters ? 'Clear filters' : 'New invoice'"
                        :secondaryHref="$hasFilters ? null : route('invoices.create', ['sample' => 1])"
                        :secondaryLabel="$hasFilters ? null : 'Try a sample invoice'"
                    />
                @else
                    {{-- Mobile card view - one card per invoice, no horizontal scroll --}}
                    <ul class="md:hidden divide-y divide-gray-100">
                        @foreach ($invoices as $inv)
                            <li class="p-4 flex flex-col gap-2">
                                <div class="flex items-start justify-between gap-3">
                                    <input type="checkbox" name="ids[]" value="{{ $inv->id }}" form="invoice-bulk" x-model="selected"
                                           class="mt-1 shrink-0 w-5 h-5 rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                           aria-label="Select {{ $inv->isDraft() ? 'draft ' . $inv->id : 'invoice ' . $inv->invoice_number }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-mono text-sm">
                                            @if ($inv->isDraft())
                                                <span class="text-gray-500 italic">Draft #{{ $inv->id }}</span>
                                            @else
                                                <span class="font-semibold text-gray-900">{{ $inv->invoice_number }}</span>
                                            @endif
                                        </div>
                                        <div class="mt-0.5 text-sm text-gray-900 truncate">{{ $inv->customer?->name ?? '-' }}</div>
                                        <div class="text-xs text-gray-500">
                                            {{ $inv->invoice_date?->format('d M Y') }}
                                            @if ($due = $inv->dueLabel())
                                                <span class="mx-1" aria-hidden="true">·</span><span class="{{ $inv->isOverdue() ? 'font-semibold text-danger-700' : '' }}">{{ $due }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <x-status-badge class="shrink-0" :status="$inv->displayStatus()" :label="$inv->displayStatusLabel()" />
                                </div>
                                <div class="flex items-baseline justify-between text-sm">
                                    <span class="text-gray-500">Total <span class="font-mono font-semibold text-gray-900 ml-1">₹{{ rupees($inv->grand_total) }}</span></span>
                                    @if ((float) $inv->balance > 0 && $inv->status !== 'cancelled')
                                        <span class="text-gray-500">Balance <span class="font-mono font-semibold text-accent-700 ml-1">₹{{ rupees($inv->balance) }}</span></span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-3 pt-1 text-sm">
                                    <a href="{{ route('invoices.show', $inv) }}" class="inline-flex items-center min-h-[40px] text-brand-700 font-semibold">View</a>
                                    <a href="{{ route('invoices.pdf', $inv) }}" class="inline-flex items-center min-h-[40px] text-gray-700">PDF</a>
                                    @if (in_array($inv->status, ['final', 'partially_paid'], true) && (float) $inv->balance > 0)
                                        <a href="{{ route('invoices.show', ['invoice' => $inv, 'pay_amount' => plain_amount($inv->balance)]) }}#record-payment" class="inline-flex items-center min-h-[40px] text-money-700 font-semibold">Record payment</a>
                                    @endif
                                    @if ($inv->isEditable())
                                        <x-confirm-form
                                            :action="route('invoices.destroy', $inv)"
                                            method="DELETE"
                                            title="Delete draft #{{ $inv->id }}?"
                                            message="The draft and its line items will be deleted. This cannot be undone."
                                            confirm-label="Delete draft"
                                            confirm-class="bg-danger-600 hover:bg-danger-700"
                                            tone="danger">
                                            <button type="button" class="inline-flex items-center min-h-[40px] text-danger-600">Delete</button>
                                        </x-confirm-form>
                                    @elseif ($inv->canBeCancelled() && \App\Support\Team::can('invoices.cancel'))
                                        <button type="button" onclick="openCancelDialog(this)" data-cancel-trigger
                                                data-id="{{ $inv->id }}" data-number="{{ $inv->invoice_number }}"
                                                data-action="{{ route('invoices.cancel', $inv) }}" data-warning="{{ $inv->gstr1CancelWarning() }}"
                                                class="inline-flex items-center min-h-[40px] text-danger-600">Cancel</button>
                                    @elseif ($inv->canIssueCreditNote() && ! $inv->isCreditNoteWindowClosed() && \App\Support\Team::can('credit-notes.create'))
                                        <a href="{{ route('credit-notes.create', $inv) }}" class="inline-flex items-center min-h-[40px] text-gray-700"
                                           title="Paid or credited invoices are corrected with a credit note (Section 34)">Credit note</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Desktop: full table with sticky header so headings stay visible
                         while scrolling long invoice lists (common billing-app pattern). --}}
                    <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase sticky top-0 z-[1] shadow-sm">
                            <tr>
                                <th class="pl-4 pr-1 py-3 w-8">
                                    <input type="checkbox" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                           :checked="allOn" @change="toggleAll($event.target.checked)" aria-label="Select all invoices on this page">
                                </th>
                                <th class="px-4 py-3">Number</th>
                                <th class="px-4 py-3">Date</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-right">Balance</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($invoices as $inv)
                                <tr :class="selected.includes('{{ $inv->id }}') && 'bg-brand-50/50'">
                                    <td class="pl-4 pr-1 py-3">
                                        <input type="checkbox" name="ids[]" value="{{ $inv->id }}" form="invoice-bulk" x-model="selected"
                                               class="rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                               aria-label="Select {{ $inv->isDraft() ? 'draft ' . $inv->id : 'invoice ' . $inv->invoice_number }}">
                                    </td>
                                    <td class="px-4 py-3 font-mono text-sm">
                                        @if ($inv->isDraft())
                                            <span class="text-gray-500 italic">Draft #{{ $inv->id }}</span>
                                        @else
                                            <span class="font-semibold text-gray-900">{{ $inv->invoice_number }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">{{ $inv->invoice_date?->format('d M Y') }}</td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span>{{ $inv->customer?->name }}</span>
                                            {{-- How GSTR-1 reports it: the supply type first (an export or
                                                 SEZ supply is never B2C), then registered or not. --}}
                                            @if ($inv->isExport())
                                                <span class="inline-block text-xs px-1.5 py-0.5 rounded bg-brand-50 text-brand-800 font-medium" title="Export. Reported in GSTR-1 Table 6A.">Export</span>
                                            @elseif ($inv->isSez())
                                                <span class="inline-block text-xs px-1.5 py-0.5 rounded bg-brand-50 text-brand-800 font-medium" title="Supply to an SEZ. Reported in GSTR-1 Table 6B.">SEZ</span>
                                            @elseif ($inv->customer?->gstin)
                                                <span class="inline-block text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 font-medium" title="Registered customer. Reported as B2B in GSTR-1.">B2B</span>
                                            @else
                                                <span class="inline-block text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 font-medium" title="Unregistered customer. Reported as B2C in GSTR-1.">B2C</span>
                                            @endif
                                        </div>
                                        @if ($inv->customer?->phone)
                                            <div class="text-xs text-gray-500 font-mono">{{ $inv->customer->phone }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums">₹{{ rupees($inv->grand_total) }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums">
                                        @if ($inv->status === 'cancelled')<span class="text-gray-500" title="A cancelled invoice is not owed">–</span>@else₹{{ rupees($inv->balance) }}@endif
                                        @if ($due = $inv->dueLabel())
                                            <div class="font-sans text-xs {{ $inv->isOverdue() ? 'font-semibold text-danger-700' : 'text-gray-500' }}">{{ $due }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-status-badge :status="$inv->displayStatus()" :label="$inv->displayStatusLabel()" />
                                    </td>
                                    <td class="px-4 py-3 text-right text-sm whitespace-nowrap">
                                        <a href="{{ route('invoices.show', $inv) }}" class="text-brand-700 hover:underline">View</a>
                                        <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                                        <a href="{{ route('invoices.pdf', $inv) }}" class="text-gray-600 hover:underline">PDF</a>
                                        @if (in_array($inv->status, ['final', 'partially_paid'], true) && (float) $inv->balance > 0)
                                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                                            <a href="{{ route('invoices.show', ['invoice' => $inv, 'pay_amount' => plain_amount($inv->balance)]) }}#record-payment" class="text-money-700 font-semibold hover:underline">Record payment</a>
                                        @endif
                                        @if ($inv->isEditable())
                                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                                            <x-confirm-form
                                                :action="route('invoices.destroy', $inv)"
                                                method="DELETE"
                                                title="Delete draft #{{ $inv->id }}?"
                                                message="The draft and its line items will be deleted. This cannot be undone."
                                                confirm-label="Delete draft"
                                                confirm-class="bg-danger-600 hover:bg-danger-700"
                                                tone="danger">
                                                <button type="button" class="text-danger-600 hover:underline">Delete</button>
                                            </x-confirm-form>
                                        @elseif ($inv->canBeCancelled() && \App\Support\Team::can('invoices.cancel'))
                                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                                            <button type="button" onclick="openCancelDialog(this)" data-cancel-trigger
                                                    data-id="{{ $inv->id }}" data-number="{{ $inv->invoice_number }}"
                                                    data-action="{{ route('invoices.cancel', $inv) }}" data-warning="{{ $inv->gstr1CancelWarning() }}"
                                                    class="text-danger-600 hover:underline">Cancel</button>
                                        @elseif ($inv->canIssueCreditNote() && ! $inv->isCreditNoteWindowClosed() && \App\Support\Team::can('credit-notes.create'))
                                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                                            <a href="{{ route('credit-notes.create', $inv) }}" class="text-gray-600 hover:underline"
                                               title="Paid or credited invoices are corrected with a credit note (Section 34)">Credit note</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                    <div class="p-4">{{ $invoices->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <x-quick-action-fab />
    @include('invoices.partials.cancel-dialog', ['invoice' => null, 'returnTo' => 'list'])
</x-app-layout>
