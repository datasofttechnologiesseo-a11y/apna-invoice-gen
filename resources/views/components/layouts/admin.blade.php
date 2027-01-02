@props([
    'title' => 'Admin',
    'subtitle' => null,
    'action' => null,
])
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo :title="'Admin · ' . $title" :noindex="true" />
    {{-- No analytics here: these pages show customers' names and numbers. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell admin-shell font-sans antialiased bg-gray-50 text-gray-900">
<a href="#main-content" class="skip-link">Skip to main content</a>

@php
    $impersonatorId = session('impersonator_id');
    $navGroups = [
        '' => [
            ['label' => 'Overview',  'href' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard'),       'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
        ],
        'Customers' => [
            ['label' => 'Users',     'href' => route('admin.users'),     'active' => request()->routeIs('admin.users*'),          'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'],
            ['label' => 'Companies', 'href' => route('admin.companies'), 'active' => request()->routeIs('admin.companies'),        'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
            ['label' => 'Customers', 'href' => route('admin.customers'), 'active' => request()->routeIs('admin.customers'),        'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['label' => 'Invoices',  'href' => route('admin.invoices'),  'active' => request()->routeIs('admin.invoices'),         'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['label' => 'Emails', 'href' => route('admin.emails.index'), 'active' => request()->routeIs('admin.emails*'), 'count' => \App\Models\EmailLog::failedLately(), 'what' => 'not sent in the last day', 'icon' => 'M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207'],
            ['label' => 'Messages',  'href' => route('admin.messages.index'), 'active' => request()->routeIs('admin.messages*'),    'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
        ],
        'Money' => [
            ['label' => 'Subscriptions', 'href' => route('admin.subscriptions.index'), 'active' => request()->routeIs('admin.subscriptions*', 'admin.plan-payments*'), 'count' => \App\Models\PlanPayment::where('status', 'pending')->count(), 'what' => 'payments to check', 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
        ],
        'Website' => [
            ['label' => 'Blog', 'href' => route('admin.blog.index'), 'active' => request()->routeIs('admin.blog*'), 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
        ],
        'Security' => [
            ['label' => 'Activity log', 'href' => route('admin.activity'), 'active' => request()->routeIs('admin.activity'), 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Data breaches',  'href' => route('admin.breaches.index'), 'active' => request()->routeIs('admin.breaches*'),  'icon' => 'M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.48 0L3.16 16.25A2 2 0 005 19z'],
        ],
    ];
    // Where this page sits, for the line at the top: "Customers / Users".
    $here = null;
    foreach ($navGroups as $heading => $items) {
        foreach ($items as $item) {
            if ($item['active']) {
                $here = ['group' => $heading, 'label' => $item['label'], 'href' => $item['href']];
            }
        }
    }
    // The quick search: pages by name, and the lists that can be searched.
    $jump = [
        'pages' => collect($navGroups)->flatten(1)->map(fn ($i) => ['label' => $i['label'], 'href' => $i['href']])
            ->push(['label' => 'Subscription payments', 'href' => route('admin.plan-payments.index')], ['label' => 'Write a message', 'href' => route('admin.messages.create')], ['label' => 'Write a blog post', 'href' => route('admin.blog.create')], ['label' => 'Log a data breach', 'href' => route('admin.breaches.create')], ['label' => 'Back to the app', 'href' => route('dashboard')])->values(),
        'lists' => [['label' => 'Users', 'href' => route('admin.users')], ['label' => 'Companies', 'href' => route('admin.companies')], ['label' => 'Customers', 'href' => route('admin.customers')], ['label' => 'Invoices', 'href' => route('admin.invoices')], ['label' => 'Emails', 'href' => route('admin.emails.index')], ['label' => 'Subscriptions', 'href' => route('admin.subscriptions.index')]],
    ];
@endphp

{{-- Impersonation banner --}}
@if ($impersonatorId)
    <div class="bg-accent-500 text-accent-950 px-4 py-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 text-sm font-semibold">
        <div class="flex items-center gap-2 min-w-0">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.48 0L3.16 16.25A2 2 0 005 19z"/></svg>
            <span class="min-w-0 break-words">You are impersonating <strong>{{ auth()->user()->name }}</strong></span>
        </div>
        <form method="POST" action="{{ route('admin.impersonation.stop') }}">
            @csrf
            <button class="inline-flex items-center min-h-[40px] sm:min-h-0 px-3 py-1 bg-accent-950 text-accent-100 rounded text-xs font-semibold hover:bg-accent-900">Stop impersonating</button>
        </form>
    </div>
@endif

<div class="flex min-h-screen" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">

    {{-- Mobile backdrop --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         x-transition.opacity
         class="fixed inset-0 bg-gray-900/50 z-30 lg:hidden"></div>

    {{-- Sidebar --}}
    <aside
        class="app-sidebar w-64 bg-[#0b2a36] text-gray-200 flex flex-col flex-shrink-0 fixed inset-y-0 left-0 z-40 transform transition-transform duration-200 lg:sticky lg:bottom-auto lg:h-screen lg:transform-none"
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'">
        {{-- The real logo on a white card, as in the app's own sidebar, with
             the panel named under it so nobody mistakes it for their books. --}}
        <div class="px-3 pt-3 pb-3 border-b border-white/10">
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.dashboard') }}" class="flex-1 min-w-0 flex items-center justify-center rounded-md bg-white h-11 px-2 shadow-sm" aria-label="Apna Invoice admin panel">
                    <x-brand-logo class="h-10 w-auto max-w-full" />
                </a>
                <button type="button" @click="sidebarOpen = false" class="lg:hidden p-2.5 -mr-1 text-gray-400 hover:text-white" aria-label="Close menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="mt-2.5 flex items-center gap-1.5 px-1 text-xs font-semibold text-accent-400">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Admin panel
            </div>
        </div>

        <nav class="sidebar-scroll flex-1 overflow-y-auto overscroll-contain px-3 pb-3" aria-label="Admin sections">
            @foreach ($navGroups as $heading => $navItems)
                @if ($heading)<p class="px-3 pb-1.5 pt-5 text-xs font-medium text-brand-200/80">{{ $heading }}</p>@else<div class="pt-3"></div>@endif
                <div class="space-y-0.5">
                    @foreach ($navItems as $item)
                        <a href="{{ $item['href'] }}" @click="sidebarOpen = false" @if ($item['active']) aria-current="page" @endif @class([
                            'group relative flex min-h-[40px] items-center gap-3 rounded-lg px-3 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-white',
                            'nav-active text-white' => $item['active'],
                            'text-gray-200 hover:bg-white/10 hover:text-white' => ! $item['active'],
                        ])>
                            <svg class="h-5 w-5 flex-shrink-0 {{ $item['active'] ? 'text-accent-300' : 'text-brand-200/80 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/></svg>
                            <span>{{ $item['label'] }}</span>
                            @if (! empty($item['count']))
                                <span class="ml-auto min-w-[1.5rem] rounded-full bg-accent-400 px-1.5 py-0.5 text-center text-xs font-bold text-accent-950 tabular-nums" title="{{ $item['count'] }} {{ $item['what'] }}">{{ $item['count'] }}<span class="sr-only"> {{ $item['what'] }}</span></span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach

            {{-- User data for the admin, one click from any admin page. --}}
            <div class="mt-4 rounded-xl bg-white/5 p-3 ring-1 ring-white/10">
                <p class="text-xs font-semibold text-brand-200">Download user data</p>
                @foreach (['Verified users' => [], 'All users' => ['scope' => 'all']] as $who => $scope)
                    <div class="mt-2 flex items-center justify-between gap-2 text-sm">
                        <span class="text-gray-200">{{ $who }}</span>
                        <span class="flex gap-1">
                            @foreach (['xlsx' => 'Excel', 'csv' => 'CSV'] as $format => $type)
                                <a href="{{ route('admin.users.export', ['format' => $format] + $scope) }}" aria-label="{{ $who }}, {{ $type }}" class="inline-flex min-h-[40px] items-center rounded-md bg-white/10 px-2 text-xs font-semibold text-white transition hover:bg-white/20 lg:min-h-[28px]">{{ $type }}</a>
                            @endforeach
                        </span>
                    </div>
                @endforeach
            </div>
        </nav>

        <div class="shrink-0 space-y-0.5 border-t border-white/10 p-3">
            <div class="flex items-center gap-3 px-3 pb-2 pt-1">
                <x-admin.avatar :name="auth()->user()->name" />
                <div class="min-w-0 text-sm"><p class="truncate font-semibold text-white">{{ auth()->user()->name }}</p><p class="truncate text-xs text-brand-200/80" title="{{ auth()->user()->email }}">{{ auth()->user()->email }}</p></div>
            </div>
            @php $foot = 'group flex min-h-[40px] w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-200 transition hover:bg-white/10 hover:text-white'; @endphp
            <a href="{{ route('dashboard') }}" class="{{ $foot }}">
                <svg class="h-5 w-5 flex-shrink-0 text-brand-200 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Back to app
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="{{ $foot }}">
                    <svg class="h-5 w-5 flex-shrink-0 text-brand-200 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    Log out
                </button>
            </form>
        </div>
    </aside>

    {{-- Main area --}}
    <div class="flex-1 flex flex-col min-w-0">

        {{-- Top bar: where you are, quick search, lock. --}}
        <header class="sticky top-0 z-20 border-b border-gray-200 bg-white/90 px-4 backdrop-blur sm:px-6 lg:px-8">
            <div class="flex h-14 items-center gap-2 sm:gap-3">
                <button type="button" @click="sidebarOpen = true" class="-ml-2 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100 hover:text-gray-900 lg:hidden" aria-label="Open menu" :aria-expanded="sidebarOpen.toString()">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <nav aria-label="Where you are" class="min-w-0 flex-1">
                    <ol class="flex items-center gap-2 text-sm text-gray-500">
                        @if ($here && $here['group'])<li class="hidden shrink-0 sm:block">{{ $here['group'] }}</li><li class="hidden text-gray-300 sm:block" aria-hidden="true">/</li>@endif
                        <li class="truncate">@if ($here)<a href="{{ $here['href'] }}" class="inline-flex min-h-[40px] items-center font-semibold text-gray-800 hover:text-brand-700">{{ $here['label'] }}</a>@else<span class="font-semibold text-gray-800">Admin</span>@endif</li>
                    </ol>
                </nav>
                <button type="button" @click="$dispatch('quick-search')" class="inline-flex h-10 shrink-0 items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm text-gray-600 transition hover:border-brand-400 hover:bg-white hover:text-gray-900 md:w-72">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                    <span class="max-md:sr-only">Search or go to a page</span>
                    <kbd class="ml-auto hidden rounded border border-gray-200 bg-white px-1.5 font-sans text-xs text-gray-500 lg:inline">Ctrl K</kbd>
                </button>
                @if (config('admin.email_code'))
                    <form method="POST" action="{{ route('admin.lock') }}">
                        @csrf
                        <button class="inline-flex h-10 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 text-sm font-semibold text-gray-700 transition hover:border-brand-400 hover:text-brand-800" title="Close the panel. The next visit asks for a new code.">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            <span class="max-sm:sr-only">Lock</span>
                        </button>
                    </form>
                @endif
            </div>
        </header>

        @if (session('status') || session('error'))
            <div class="px-4 pt-4 sm:px-6 lg:px-8"><x-flash /></div>
        @endif

        {{-- Page content --}}
        <main id="main-content" tabindex="-1" class="flex-1 p-4 sm:p-6 lg:p-8">
            <div class="mx-auto w-full max-w-[1440px]">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    <div class="min-w-0">
                        <h1 class="break-words font-display text-2xl font-extrabold tracking-tight text-gray-900 sm:text-[1.75rem]">{{ $title }}</h1>
                        @if ($subtitle)<p class="mt-0.5 break-words text-sm text-gray-600">{{ $subtitle }}</p>@endif
                    </div>
                    @if (isset($action))<div class="flex max-w-full flex-wrap items-center gap-2">{{ $action }}</div>@endif
                </div>
                {{ $slot }}
            </div>
        </main>
    </div>
</div>

{{-- Quick search, opened with the button or Ctrl K. --}}
<dialog x-data="quickSearch(@js($jump))" @quick-search.window="open()" @keydown.window.ctrl.k.prevent="open()" @keydown.window.meta.k.prevent="open()" @click="if ($event.target === $el) $el.close()" aria-label="Search the admin panel"
        class="m-0 mx-auto mt-[10vh] w-[min(36rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-gray-200 bg-white p-0 shadow-2xl backdrop:bg-gray-900/40">
    <div class="flex items-center gap-3 border-b border-gray-100 px-4">
        <svg class="h-5 w-5 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
        <input x-ref="q" x-model="q" @input="at = 0" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()" type="text" autocomplete="off" aria-label="Search" placeholder="Name, email, invoice number or page" class="min-h-[56px] w-full border-0 bg-transparent p-0 text-base text-gray-900 placeholder:text-gray-500 focus:ring-0">
        <button type="button" @click="$root.close()" class="inline-flex min-h-[40px] shrink-0 items-center rounded-md px-2 text-xs font-semibold text-gray-600 hover:bg-gray-100">Close</button>
    </div>
    <ul class="max-h-[50vh] overflow-y-auto p-2" x-ref="list">
        <template x-for="(row, i) in rows" :key="row.href">
            <li><a :href="row.href" @mousemove="at = i" :class="at === i ? 'bg-brand-50 text-brand-900' : 'text-gray-800'" class="flex min-h-[44px] items-center justify-between gap-3 rounded-lg px-3 text-sm font-medium"><span class="min-w-0 truncate" x-text="row.label"></span><span class="shrink-0 text-xs font-normal text-gray-500" x-text="row.find ? 'Search' : 'Open'"></span></a></li>
        </template>
    </ul>
</dialog>
<script>
    document.addEventListener('alpine:init', () => Alpine.data('quickSearch', (jump) => ({
        q: '', at: 0,
        get rows() {
            const q = this.q.trim();
            const pages = jump.pages.filter((p) => p.label.toLowerCase().includes(q.toLowerCase()));
            return q ? [...pages, ...jump.lists.map((l) => ({ label: 'Find "' + q + '" in ' + l.label, href: l.href + '?search=' + encodeURIComponent(q), find: true }))] : pages;
        },
        open() { if (this.$root.open) return; this.q = ''; this.at = 0; this.$root.showModal(); this.$refs.q.focus(); },
        move(by) { this.at = (this.at + by + this.rows.length) % this.rows.length; this.$nextTick(() => this.$refs.list.querySelectorAll('a')[this.at]?.scrollIntoView({ block: 'nearest' })); },
        go() { const row = this.rows[this.at]; if (row) location.href = row.href; },
    })));
</script>
@stack('scripts')
</body>
</html>
