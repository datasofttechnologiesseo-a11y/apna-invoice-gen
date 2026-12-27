@php
    // One definition of "the list is filtered", used by the clear link and the
    // empty state below. Date bounds count: a month-filtered list that shows
    // "create your first invoice" and no way back is the worst of both.
    $hasFilters = filled(request('search')) || filled(request('status'))
        || filled(request('from')) || filled(request('to'));
    $hasDates = filled(request('from')) || filled(request('to'));

    // Ready-made periods for the date filter, so a month or a financial
    // year is one choice instead of two dates.
    $fy = now()->month >= 4 ? now()->year : now()->year - 1;
    $periods = [
        'This month' => [now()->startOfMonth(), now()->endOfMonth()],
        'Last month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
        'This financial year' => [now()->setDate($fy, 4, 1), now()->setDate($fy + 1, 3, 31)],
        'Last financial year' => [now()->setDate($fy - 1, 4, 1), now()->setDate($fy, 3, 31)],
    ];
    $periods = array_map(fn ($p) => $p[0]->toDateString() . '|' . $p[1]->toDateString(), $periods);
    $currentPeriod = $hasDates ? (string) request('from') . '|' . (string) request('to') : '';
@endphp

<x-app-layout title="Invoices">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">{{ __('Invoices') }}</h1>
            {{-- Phone: the main button sits beside the title, the rest below. --}}
            <a href="{{ route('invoices.create') }}" class="sm:hidden inline-flex items-center gap-1 h-10 px-4 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-md shadow-sm transition">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New invoice
            </a>
            <div class="flex flex-wrap items-center gap-2 max-sm:w-full">
                <x-export-toolbar report="sales-register" />
                @if (\App\Support\Team::can('invoices.gstr1'))
                <a href="{{ route('invoices.gstr1', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()]) }}"
                   class="hidden sm:inline-flex items-center gap-1.5 px-3 py-2 bg-white ring-1 ring-gray-300 hover:ring-brand-400 text-gray-700 hover:text-brand-700 text-sm font-medium rounded-md transition"
                   title="Download this month's invoices as a GSTR-1 CSV">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6h13M3 7h13v6m0 0H3"/></svg>
                    GSTR-1 (this month)
                </a>
                @endif
                @if (\App\Models\RecurringInvoice::available())
                <a href="{{ route('recurring-invoices.index') }}" class="inline-flex items-center min-h-[40px] px-3 max-sm:px-1.5 text-sm font-semibold text-gray-700 hover:text-gray-900 hover:underline">Recurring</a>
                @endif
                <a href="{{ route('invoices.create', ['speak' => 1]) }}" class="inline-flex items-center gap-1.5 min-h-[40px] px-3 max-sm:px-2 whitespace-nowrap py-2 bg-white ring-1 ring-gray-300 hover:ring-brand-400 text-gray-700 hover:text-brand-700 text-sm font-medium rounded-md transition">
                    <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z"/></svg>
                    Speak the bill
                </a>
                <a href="{{ route('invoices.create') }}" class="hidden sm:inline-flex items-center gap-1 px-4 py-2 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-md shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    New invoice
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 sm:space-y-6">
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
                            <span class="tabular-nums text-xs font-medium {{ $on ? 'text-white' : 'text-gray-500' }}">{{ $chipCounts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
                {{-- On a phone the list comes first: the search box stays, and the
                     dates sit behind the filter button until asked for. --}}
                <form method="GET" class="p-4 border-b border-gray-100 flex flex-wrap gap-3 items-center" x-data="{ dates: @js($hasDates) }">
                    <x-search-suggest
                        scope="invoices"
                        width="flex-1 min-w-0 md:flex-none md:w-80 lg:w-96"
                        placeholder="Search by invoice #, customer, mobile, GSTIN or amount"
                        label="Search by invoice number, customer, mobile, GSTIN or amount"
                        all-label="See all invoices matching" />
                    <button type="button" @click="dates = !dates" :aria-expanded="dates.toString()" aria-controls="invoice-dates"
                            class="md:hidden relative shrink-0 inline-flex items-center justify-center gap-1.5 h-10 px-3 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">
                        <svg class="w-4 h-4 text-gray-500" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Dates
                        @if ($hasDates)<span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-brand-600 ring-2 ring-white" aria-hidden="true"></span>@endif
                    </button>
                    {{-- The chips choose the status; old links with ?status=final still work. --}}
                    @if (filled(request('status')))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                    {{-- Labelled on every screen: on a phone two bare date boxes
                         gave no hint which one was the start. --}}
                    <div id="invoice-dates" :class="{ 'max-md:hidden': !dates }"
                         @class(['w-full md:w-auto flex flex-wrap gap-3 items-center', 'max-md:hidden' => ! $hasDates])>
                        {{-- A period fills both dates and applies them. Without
                             JavaScript the two date boxes still work on their own. --}}
                        <select aria-label="Period" class="w-full md:w-auto h-10 border-gray-300 rounded-md shadow-sm text-sm"
                                @change="const v = $event.target.value; if (v === 'custom') { $refs.from.focus(); return; }
                                    const [a, b] = v.split('|'); $refs.from.value = a || ''; $refs.to.value = b || ''; $el.form.requestSubmit();">
                            <option value="" @selected($currentPeriod === '')>All dates</option>
                            @foreach ($periods as $periodLabel => $range)
                                <option value="{{ $range }}" @selected($currentPeriod === $range)>{{ $periodLabel }}</option>
                            @endforeach
                            <option value="custom" @selected($currentPeriod !== '' && ! in_array($currentPeriod, $periods, true))>Custom dates</option>
                        </select>
                        <div class="grid grid-cols-2 gap-3 w-full md:w-auto md:flex md:items-center">
                            <label class="flex flex-col md:flex-row md:items-center gap-1 md:gap-1.5 text-xs md:text-sm text-gray-600">
                                <span>From</span>
                                <input type="date" name="from" x-ref="from" value="{{ request('from') }}" class="w-full md:w-auto h-10 border-gray-300 rounded-md shadow-sm text-sm" aria-label="Invoices dated from">
                            </label>
                            <label class="flex flex-col md:flex-row md:items-center gap-1 md:gap-1.5 text-xs md:text-sm text-gray-600">
                                <span>To</span>
                                <input type="date" name="to" x-ref="to" value="{{ request('to') }}" class="w-full md:w-auto h-10 border-gray-300 rounded-md shadow-sm text-sm" aria-label="Invoices dated up to">
                            </label>
                        </div>
                        <button class="inline-flex items-center justify-center w-full md:w-auto h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">Apply</button>
                    </div>
                    @if ($hasFilters)
                        <a href="{{ route('invoices.index') }}" class="inline-flex items-center min-h-[40px] text-sm text-gray-600 hover:text-gray-900 hover:underline">Clear</a>
                    @endif
                </form>
                @if (! $invoices->isEmpty())
                    <p class="px-4 py-2.5 border-b border-gray-100 bg-gray-50 text-xs sm:text-sm text-gray-600">
                        {{ number_format((int) $listTotals->n) }} {{ (int) $listTotals->n === 1 ? 'invoice' : 'invoices' }}
                        <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                        Total <span class="font-mono font-semibold text-gray-900">₹{{ rupees((float) $listTotals->total) }}</span>
                        @if (request('status') !== 'draft')
                            <span class="text-gray-400 mx-1" aria-hidden="true">·</span>
                            To receive <span class="font-mono font-semibold {{ (float) $listTotals->balance > 0 ? 'text-accent-800' : 'text-gray-900' }}">₹{{ rupees((float) $listTotals->balance) }}</span>
                        @endif
                    </p>
                    @php
                        $billed = (float) $listTotals->total;
                        $late = min($billed, (float) $listTotals->overdue);
                        $notDue = max(0, min($billed, (float) $listTotals->balance) - $late);
                        $settled = max(0, $billed - $late - $notDue);
                    @endphp
                    @if ($billed > 0 && ! in_array(request('status'), ['draft', 'cancelled'], true))
                        {{-- The same money as the line above, as a picture. --}}
                        <div class="px-4 py-3 border-b border-gray-100">
                            <div class="flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                                @foreach ([[$settled, 'bg-money-600'], [$notDue, 'bg-accent-400'], [$late, 'bg-danger-600']] as [$part, $colour])
                                    @if ($part > 0)<span class="{{ $colour }}" style="width: {{ max(1, round($part / $billed * 100, 2)) }}%"></span>@endif
                                @endforeach
                            </div>
                            <dl class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-600">
                                @foreach ([['Paid or credited', $settled, 'bg-money-600'], ['Not due yet', $notDue, 'bg-accent-400'], ['Overdue', $late, 'bg-danger-600']] as [$label, $part, $colour])
                                    <div class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full {{ $colour }}" aria-hidden="true"></span><dt>{{ $label }}</dt><dd class="font-semibold tabular-nums text-gray-900">₹{{ rupees($part) }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    @endif
                @endif
                @endif

                @if (! $invoices->isEmpty())
                    {{-- On a phone this row appears once an invoice is ticked. --}}
                    <form id="invoice-bulk" method="POST" action="{{ route('invoices.bulk-pdf') }}"
                          :class="{ 'max-md:hidden': selected.length === 0 }"
                          class="max-md:hidden px-4 py-2 border-b border-gray-100 flex flex-wrap items-center gap-2 text-sm">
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
                    {{-- The actions used less often, and the ones that cannot be undone,
                         live in each row's "more" menu. Shared by the phone cards and
                         the desktop table. --}}


                    {{-- Phone: one card per invoice. The card opens the invoice; the
                         money action sits under it. --}}
                    <ul class="md:hidden divide-y divide-gray-100">
                        @foreach ($invoices as $inv)
                            @php $due = (float) $inv->balance > 0 && in_array($inv->status, ['final', 'partially_paid'], true); @endphp
                            <li class="px-4 py-3" :class="selected.includes('{{ $inv->id }}') && 'bg-brand-50/50'">
                                <div class="flex items-start gap-3">
                                    <label class="shrink-0 -m-2.5 p-2.5 cursor-pointer">
                                        <input type="checkbox" name="ids[]" value="{{ $inv->id }}" form="invoice-bulk" x-model="selected"
                                               class="block mt-1 w-5 h-5 rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                               aria-label="Select {{ $inv->isDraft() ? 'draft ' . $inv->id : 'invoice ' . $inv->invoice_number }}">
                                    </label>
                                    <a href="{{ route('invoices.show', $inv) }}" class="min-w-0 flex-1 block rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600">
                                        <div class="flex items-start justify-between gap-3">
                                            <span class="min-w-0 text-[15px] font-semibold text-gray-900 truncate">{{ $inv->customer?->name ?? '-' }}</span>
                                            <span class="shrink-0 font-mono text-[15px] font-semibold text-gray-900">₹{{ rupees($inv->grand_total) }}</span>
                                        </div>
                                        <div class="mt-0.5 flex items-center justify-between gap-3 text-xs text-gray-500">
                                            <span class="min-w-0 truncate">
                                                @if ($inv->isDraft())<span class="italic">Draft #{{ $inv->id }}</span>@else<span class="font-mono text-gray-700">{{ $inv->invoice_number }}</span>@endif
                                                <span class="mx-1" aria-hidden="true">·</span>{{ $inv->invoice_date?->format('d M Y') }}
                                            </span>
                                            <x-status-badge class="shrink-0" :status="$inv->displayStatus()" :label="$inv->displayStatusLabel()" />
                                        </div>
                                        @if ($due)
                                            <div class="mt-1 text-xs">
                                                <span class="text-gray-500">Balance</span>
                                                <span class="font-mono font-semibold text-accent-800">₹{{ rupees($inv->balance) }}</span>
                                                @if ($dueLabel = $inv->dueLabel())
                                                    <span class="mx-1 text-gray-400" aria-hidden="true">·</span><span class="{{ $inv->isOverdue() ? 'font-semibold text-danger-700' : 'text-gray-500' }}">{{ $dueLabel }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </a>
                                </div>
                                <div class="mt-1 pl-8 flex items-center gap-1 text-sm">
                                    @if ($due)
                                        <a href="{{ route('invoices.show', ['invoice' => $inv, 'pay_amount' => plain_amount($inv->balance)]) }}#record-payment" class="inline-flex items-center min-h-[40px] pr-3 text-money-700 font-semibold">Record payment</a>
                                    @endif
                                    <a href="{{ route('invoices.pdf', $inv) }}" class="inline-flex items-center min-h-[40px] pr-3 text-gray-700">PDF</a>
                                    <span class="ml-auto">@include('invoices.partials.row-menu', ['inv' => $inv])</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Desktop: one line per invoice. A click anywhere on the row
                         opens it (app.js follows data-href); the heading row stays
                         in view while a long list scrolls. --}}
                    <div class="hidden md:block overflow-x-auto">
                    <table class="list-table min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50 text-left sticky top-0 z-[1] shadow-sm">
                            <tr>
                                <th class="pl-4 pr-1 py-3 w-8">
                                    <input type="checkbox" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                           :checked="allOn" @change="toggleAll($event.target.checked)" aria-label="Select all invoices on this page">
                                </th>
                                <th class="px-2 xl:px-3 py-3">Number</th>
                                <th class="px-2 xl:px-3 py-3 hidden xl:table-cell">Date</th>
                                <th class="px-2 xl:px-3 py-3">Customer</th>
                                <th class="px-2 xl:px-3 py-3 text-right">Total</th>
                                <th class="px-2 xl:px-3 py-3 text-right">Balance</th>
                                <th class="px-2 xl:px-3 py-3">Status</th>
                                <th class="px-2 xl:px-3 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($invoices as $inv)
                                @php $due = (float) $inv->balance > 0 && in_array($inv->status, ['final', 'partially_paid'], true); @endphp
                                <tr data-href="{{ route('invoices.show', $inv) }}" :class="selected.includes('{{ $inv->id }}') && '!bg-brand-50/60'">
                                    <td class="pl-4 pr-1 py-2.5">
                                        <input type="checkbox" name="ids[]" value="{{ $inv->id }}" form="invoice-bulk" x-model="selected"
                                               class="rounded border-gray-300 text-brand-700 focus:ring-brand-600"
                                               aria-label="Select {{ $inv->isDraft() ? 'draft ' . $inv->id : 'invoice ' . $inv->invoice_number }}">
                                    </td>
                                    <td class="px-2 xl:px-3 py-2.5 font-mono text-sm">
                                        <a href="{{ route('invoices.show', $inv) }}" class="rounded hover:text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600">
                                            @if ($inv->isDraft())
                                                <span class="text-gray-500 italic">Draft #{{ $inv->id }}</span>
                                            @else
                                                <span class="font-semibold text-gray-900">{{ $inv->invoice_number }}</span>
                                            @endif
                                        </a>
                                        {{-- Narrow screens have no Date column: the date sits here. --}}
                                        <div class="xl:hidden font-sans text-xs text-gray-500">{{ $inv->invoice_date?->format('d M Y') }}</div>
                                    </td>
                                    <td class="nowrap px-2 xl:px-3 py-2.5 text-sm text-gray-600 hidden xl:table-cell">{{ $inv->invoice_date?->format('d M Y') }}</td>
                                    <td class="px-2 xl:px-3 py-2.5">
                                        <div class="flex items-center gap-1.5">
                                            <span class="truncate max-w-[10rem] xl:max-w-[13rem] 2xl:max-w-[20rem]" title="{{ $inv->customer?->name }}">{{ $inv->customer?->name }}</span>
                                            {{-- How GSTR-1 reports it: the supply type first (an export or
                                                 SEZ supply is never B2C), then registered or not. --}}
                                            @if ($inv->isExport())
                                                <span class="shrink-0 hidden xl:inline-block text-xs px-1.5 py-0.5 rounded bg-brand-50 text-brand-800 font-medium" title="Export. Reported in GSTR-1 Table 6A.">Export</span>
                                            @elseif ($inv->isSez())
                                                <span class="shrink-0 hidden xl:inline-block text-xs px-1.5 py-0.5 rounded bg-brand-50 text-brand-800 font-medium" title="Supply to an SEZ. Reported in GSTR-1 Table 6B.">SEZ</span>
                                            @elseif ($inv->customer?->gstin)
                                                <span class="shrink-0 hidden xl:inline-block text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 font-medium" title="Registered customer. Reported as B2B in GSTR-1.">B2B</span>
                                            @else
                                                <span class="shrink-0 hidden xl:inline-block text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 font-medium" title="Unregistered customer. Reported as B2C in GSTR-1.">B2C</span>
                                            @endif
                                        </div>
                                        @if ($inv->customer?->phone)
                                            <div class="text-xs text-gray-500 font-mono">{{ $inv->customer->phone }}</div>
                                        @endif
                                    </td>
                                    <td class="px-2 xl:px-3 py-2.5 text-right font-mono tabular-nums">₹{{ rupees($inv->grand_total) }}</td>
                                    <td class="px-2 xl:px-3 py-2.5 text-right font-mono tabular-nums">
                                        @if ($inv->status === 'cancelled')<span class="text-gray-500" title="A cancelled invoice is not owed">–</span>@else<span class="{{ $due ? 'font-semibold text-gray-900' : 'text-gray-500' }}">₹{{ rupees($inv->balance) }}</span>@endif
                                        @if ($dueLabel = $inv->dueLabel())
                                            <div class="font-sans text-xs whitespace-nowrap {{ $inv->isOverdue() ? 'font-semibold text-danger-700' : 'text-gray-500' }}">{{ $dueLabel }}</div>
                                        @endif
                                    </td>
                                    <td class="px-2 xl:px-3 py-2.5">
                                        <x-status-badge :status="$inv->displayStatus()" :label="$inv->displayStatusLabel()" />
                                    </td>
                                    <td class="pl-3 pr-2 py-1.5 text-right text-sm whitespace-nowrap">
                                        @if ($due)
                                            <a href="{{ route('invoices.show', ['invoice' => $inv, 'pay_amount' => plain_amount($inv->balance)]) }}#record-payment"
                                               class="inline-flex items-center h-8 px-2.5 mr-1 rounded-md font-semibold text-money-800 bg-money-50 ring-1 ring-inset ring-money-200 hover:bg-money-100"><span class="xl:hidden" aria-hidden="true">Pay</span><span class="max-xl:sr-only">Record payment</span></a>
                                        @endif
                                        <a href="{{ route('invoices.pdf', $inv) }}" title="Download PDF" aria-label="Download PDF of {{ $inv->isDraft() ? 'draft ' . $inv->id : $inv->invoice_number }}"
                                           class="hidden min-[1366px]:inline-flex items-center justify-center align-middle w-9 h-9 rounded-md text-gray-500 hover:text-gray-800 hover:bg-gray-100">
                                            <svg class="w-[18px] h-[18px]" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                                        </a>
                                        @include('invoices.partials.row-menu', ['inv' => $inv])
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
