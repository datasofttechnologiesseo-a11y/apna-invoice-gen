@php
    $current = request()->routeIs('finance.cash-memos.*') ? 'memos'
        : (request()->routeIs('finance.expenses*') ? 'expenses'
        : (request()->routeIs('finance.other-income.*') ? 'other'
        : (request()->routeIs('finance.aging*') ? 'aging'
        : (request()->routeIs('finance.gstr3b*') ? 'gstr3b'
        : (request()->routeIs('finance.gstr1*') ? 'gstr1'
        : (request()->routeIs('finance.gstr2b*') ? 'gstr2b'
        : (request()->routeIs('finance.returns.annual') ? 'annual'
        : (request()->routeIs('finance.returns') ? 'returns' : 'pnl'))))))));
    $returnQs = request()->only(['month', 'frequency']);
    $periodQs = request()->only(['period', 'from', 'to']);
@endphp
@php $gstPage = in_array($current, ['returns', 'gstr1', 'gstr2b', 'gstr3b', 'annual'], true); @endphp
{{-- One row on every screen: on a phone it scrolls sideways and the
     open section is brought into view. --}}
<nav x-data x-init="$el.querySelector('.bg-brand-700')?.scrollIntoView({ inline: 'center', block: 'nearest' })"
     class="bg-white border border-gray-200 rounded-xl p-1 flex max-w-full overflow-x-auto [scrollbar-width:none] sm:inline-flex sm:flex-wrap gap-1 print:hidden" aria-label="{{ $gstPage ? 'GST returns' : 'Finance sections' }}">
    @unless ($gstPage)
    <a href="{{ route('finance.index', $periodQs) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'pnl' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 16l4-4 3 3 5-7"/></svg>
        Profit &amp; loss
    </a>
    <a href="{{ route('finance.expenses', $periodQs) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'expenses' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14-4H5m14 8H5m14 4H5"/></svg>
        Expenses
    </a>
    @if (\App\Models\OtherReceipt::available())
    <a href="{{ route('finance.other-income.index') }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'other' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
        Other income
    </a>
    @endif
    <a href="{{ route('finance.cash-memos.index') }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'memos' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Cash memos
    </a>

    <a href="{{ route('finance.aging') }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'aging' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="Party outstanding by days overdue">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        Receivables aging
    </a>
    @endunless
    @if ($gstPage)
    <a href="{{ route('finance.returns', $returnQs) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'returns' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="Every return of the period, what to check and how to file it">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
        Filing centre
    </a>
    @unless (auth()->user()?->ensureCompany()?->composition_dealer)
    <a href="{{ route('finance.gstr1', $returnQs) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'gstr1' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="Outward supplies, table-wise, with offline-tool Excel">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6h13M3 7h13v6m0 0H3"/></svg>
        GSTR-1
    </a>
    <a href="{{ route('finance.gstr2b', request()->only('month')) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'gstr2b' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="Supplier invoices on the portal matched with your purchase invoices">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
        GSTR-2B match
    </a>
    <a href="{{ route('finance.gstr3b', $returnQs) }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'gstr3b' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="GSTR-3B summary computed from your books">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6h13M3 7h13v6m0 0H3"/></svg>
        GSTR-3B
    </a>
    @endunless
    <a href="{{ route('finance.returns.annual') }}"
       class="shrink-0 whitespace-nowrap inline-flex items-center gap-1.5 h-10 sm:h-9 px-3 rounded-lg text-sm font-semibold transition-colors {{ $current === 'annual' ? 'bg-brand-700 text-white' : 'text-gray-700 hover:bg-gray-100' }}"
       title="{{ auth()->user()?->ensureCompany()?->composition_dealer ? 'GSTR-4' : 'GSTR-9' }} for a financial year">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        Annual return
    </a>
    @endif
</nav>
