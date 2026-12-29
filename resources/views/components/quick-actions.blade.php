{{-- The six things a shop does all day, one tap from the dashboard. Only what the role may do. --}}
@php
    $actions = array_values(array_filter([
        ['New invoice', 'invoices.create', [], 'bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-700/25', 'M9 12h6m-3-3v6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z'],
        ['Speak the bill', 'invoices.create', ['speak' => 1], 'bg-gradient-to-br from-danger-500 to-danger-700 text-white shadow-md shadow-danger-700/25', 'M19 11a7 7 0 01-14 0m7 7v3m-4 0h8M12 15a3 3 0 01-3-3V6a3 3 0 016 0v6a3 3 0 01-3 3z'],
        ['New quotation', 'quotations.create', [], 'bg-gradient-to-br from-accent-500 to-accent-700 text-white shadow-md shadow-accent-700/25', 'M8 10h8M8 14h5M21 12a9 9 0 01-13.5 7.8L3 21l1.2-4.5A9 9 0 1121 12z'],
        ['Receive payment', 'invoices.index', ['status' => 'outstanding'], 'bg-gradient-to-br from-money-500 to-money-700 text-white shadow-md shadow-money-700/25', 'M7 5h10M7 9h10M8 5c5 0 7 2 7 4s-2 4-7 4l6 7'],
        ['Add purchase', 'purchases.create', [], 'bg-gradient-to-br from-violet-500 to-violet-700 text-white shadow-md shadow-violet-700/25', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
        ['Add expense', 'finance.expenses.create', [], 'bg-gradient-to-br from-slate-500 to-slate-700 text-white shadow-md shadow-slate-700/25', 'M3 7a2 2 0 012-2h12v4M3 7v10a2 2 0 002 2h14a2 2 0 002-2v-6a2 2 0 00-2-2H5a2 2 0 01-2-2zm14 7h.01'],
    ], fn ($a) => \App\Support\Team::can($a[1])));
@endphp
@if ($actions)
    <nav aria-label="Quick actions" class="grid grid-cols-3 gap-2 rounded-2xl bg-white p-2 ring-1 ring-gray-200 lg:auto-cols-fr lg:grid-flow-col lg:grid-cols-none">
        @foreach ($actions as [$label, $route, $params, $tone, $icon])
            <a href="{{ route($route, $params) }}" class="group flex flex-col items-center gap-2 rounded-xl px-2 py-3 text-center transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 lg:flex-row lg:justify-center lg:text-left">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition group-hover:scale-105 motion-reduce:transform-none {{ $tone }}" aria-hidden="true"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg></span>
                <span class="text-xs font-semibold leading-tight text-gray-800 sm:text-sm">{{ $label }}</span>
            </a>
        @endforeach
    </nav>
@endif
