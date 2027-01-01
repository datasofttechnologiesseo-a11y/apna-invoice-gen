{{--
    Everything in an account at a glance: one tile per area, each a plain
    statement of what is in the product today.
--}}
@php
    // [icon path, title, text, feature page]. The ads page (/start)
    // shows the same tiles without links: nothing there leads away.
    $linked = ! request()->routeIs('pages.start');
    $tiles = [
        ['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            'GST invoices', 'Tax invoice, bill of supply or plain invoice, picked from your GST registration.'],
        ['M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4',
            'Quotations', 'Send a quote, then turn the accepted one into an invoice.', 'quotations'],
        ['M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z',
            'Credit notes', 'Returns and price corrections under Section 34, with stock put back.'],
        ['M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
            'UPI QR on the bill', 'Your UPI ID as a QR for the balance due. The customer scans and pays.', 'whatsapp-invoice'],
        ['M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            'Stock', 'Moves with every bill and purchase, with counts and reorder alerts.', 'inventory'],
        ['M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            'Purchases and expenses', 'Supplier bills, payments made and expenses, with input tax credit.', 'gstr-2b-reconciliation'],
        ['M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12',
            'GST returns', 'GSTR-1 JSON, 2B matching, 3B tables, IFF, CMP-08 and GSTR-9, with checks before you file.', 'gstr-1'],
        ['M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z',
            'Bank matching', 'Statement lines from your bank matched to receipts and payments.', 'bank-reconciliation'],
        ['M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
            'Payment reminders', 'Polite reminders by email for invoices past their due date.', 'whatsapp-invoice'],
        ['M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            'Reports', 'Profit and loss, registers, aging and HSN summary in Excel or PDF.'],
        ['M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
            'Team and CA access', 'Logins for staff and your CA, each with its own role.', 'accounting-export'],
        ['M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12',
            'Import and backup', 'Bring customers, vendors and items from Excel. Download everything any time.'],
    ];
@endphp
<section id="everything" aria-labelledby="lp-all-title" class="scroll-mt-20 border-y border-gray-200 bg-gray-50">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:py-16 lg:px-8">
        <x-section-head id="lp-all-title" title="Billing, GST, stock and money, in one app" lead="Works in the browser on a phone or a computer. Add it to your home screen and it opens like an app." :center="true" />
        {{-- One panel ruled like a register, rather than twelve loose cards. --}}
        <ul class="mt-10 grid gap-px overflow-hidden rounded-[1.75rem] bg-gray-200 shadow-xl shadow-brand-950/10 ring-1 ring-gray-200 max-sm:grid-cols-2 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($tiles as $tile)
                @php [$icon, $title, $text] = $tile; $page = $linked ? ($tile[3] ?? null) : null; @endphp
                <li class="group relative flex items-center gap-3 bg-white p-3.5 transition-colors sm:block sm:p-7 {{ $page ? 'hover:bg-brand-50' : '' }}">
                    <span class="flex h-10 w-10 shrink-0 items-center sm:h-12 sm:w-12 justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100 transition-colors {{ $page ? 'group-hover:bg-brand-700 group-hover:text-white' : '' }}" aria-hidden="true">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    </span>
                    <div class="min-w-0">
                    <h3 class="font-display text-sm font-bold leading-snug sm:mt-5 sm:text-lg text-gray-900">
                        @if ($page)
                            <a href="{{ route('pages.feature', $page) }}" class="after:absolute after:inset-0 group-hover:text-brand-800 focus:outline-none focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand-500">{{ $title }}</a>
                        @else
                            {{ $title }}
                        @endif
                    </h3>
                    <p class="hidden text-sm leading-relaxed text-gray-600 sm:mt-1.5 sm:block">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($linked)
            {{-- The features people search for by name. On phones the menu and the footer list them. --}}
            <div class="relative isolate mt-8 overflow-hidden max-sm:hidden rounded-[1.75rem] bg-gradient-to-br from-brand-800 to-brand-950 p-6 text-white shadow-xl shadow-brand-950/20 sm:p-10">
                <span class="stage-lines absolute inset-0 -z-10" aria-hidden="true"></span>
                <h3 class="font-display text-2xl font-extrabold tracking-tight">Look closer at what you need</h3>
                <ul class="mt-5 grid gap-x-8 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (config('feature_pages.pages') as $slug => $f)
                        <li>
                            <a href="{{ route('pages.feature', $slug) }}" class="group flex min-h-[48px] items-center gap-3 rounded-lg font-semibold text-brand-50 transition hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-accent-300 group-hover:bg-white/20"><x-feature-icon :name="$f['icon']" class="h-5 w-5" /></span>
                                <span class="group-hover:underline underline-offset-4">{{ $f['nav'] }}</span>
                            </a>
                        </li>
                    @endforeach
                    <li>
                        <a href="{{ route('pages.features') }}" class="group flex min-h-[48px] items-center gap-3 rounded-lg font-semibold text-accent-300 transition hover:text-accent-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-accent-500 text-accent-950" aria-hidden="true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M5 12h13"/></svg></span>
                            <span class="group-hover:underline underline-offset-4">All features</span>
                        </a>
                    </li>
                </ul>
            </div>
        @endif
    </div>
</section>
