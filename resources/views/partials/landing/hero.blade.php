{{--
    Landing hero, shared by the home page and the ads page (/start): the
    headline, the sign-up form itself, and real screens below (a laptop and
    a phone, HD copies picked by the browser on sharp displays).

    Takes: $h1, $sub (message-matched on /start), $formPrefix (id prefix for
    the form fields, unique per page copy).

    Layout: on desktop the headline and points sit left and the form card
    right. On phones the order is headline, form, points, so the first field
    is on the first screen. The card is #signup: every other "Create
    account" link on the page scrolls here and focuses the name field (script
    at the end), and the phone sticky bar appears once the card has scrolled
    away.

    The chips floating over the screens describe what the sample business
    (Sharma Electricals) did with that bill. They are not figures about
    Apna Invoice users.
--}}
@php
    $h1 = $h1 ?? 'GST billing software for Indian businesses';
    $sub = $sub ?? 'Make a GST bill, send it on WhatsApp and get paid by UPI. At month end, your GSTR-1 file is ready for the portal.';
    $formPrefix = $formPrefix ?? 'hero-';
    // [icon, tile colour, title, text]
    $points = [
        ['tax', 'from-brand-600 to-brand-800', 'GST worked out for you', 'CGST and SGST, or IGST, picked from the customer\'s state.'],
        ['doc', 'from-brand-600 to-brand-800', 'Bills with your logo', 'HSN/SAC on every line and five PDF styles to choose from.'],
        ['chat', 'from-brand-600 to-brand-800', 'Send it, get paid by UPI', 'Share on WhatsApp or email, with a UPI QR on the bill.'],
        ['upload', 'from-brand-600 to-brand-800', 'GST returns made easier', 'GSTR-1 file, GSTR-2B match and GSTR-3B figures.'],
    ];
    // What a new user is told before signing up. [icon path or 'flag', title, text]
    $promises = [
        ['M9 12l2 2 4-4m1.6-8H7.4A2.4 2.4 0 005 6.4V21l3-1.5L10 21l2-1.5L14 21l2-1.5 3 1.5V6.4A2.4 2.4 0 0016.6 4z', config('billing.included_invoices') . ' invoices', 'to start with'],
        ['M3 10h18M7 15h3M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z', 'No card', 'needed to sign up'],
        ['M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4', 'Your data', 'yours to download'],
        ['flag', 'Made in India', 'for Indian GST rules'],
    ];
    // The end of the headline in brand colour, where it is the usual one.
    $h1End = str_ends_with($h1, 'Indian businesses') ? 'Indian businesses' : '';
    $icons = [
        'tax' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z',
        'doc' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'chat' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
        'upload' => 'M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12',
    ];
@endphp
<section class="relative overflow-hidden bg-gradient-to-b from-brand-50 via-white to-white">
    {{-- Soft colour and a faint grid, behind everything. --}}
    <div class="pointer-events-none absolute inset-0 bg-hero-mesh" aria-hidden="true"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-[520px] bg-grid-soft bg-grid-soft [mask-image:linear-gradient(to_bottom,black,transparent)]" aria-hidden="true"></div>

    <div class="relative mx-auto grid max-w-6xl gap-x-8 gap-y-7 px-4 pb-8 pt-7 sm:px-6 md:pt-9 min-[900px]:grid-cols-12 min-[900px]:grid-rows-[auto_1fr] lg:gap-x-12 lg:px-8 lg:pb-10">
        {{-- Headline --}}
        <div class="min-[900px]:col-span-7 min-[900px]:row-start-1 lg:pt-2">
            <p class="inline-flex items-center gap-2 rounded-full bg-white/80 px-3 py-1.5 text-sm font-semibold text-brand-800 shadow-sm ring-1 ring-brand-200 backdrop-blur">
                {{-- The tricolour, as three bars. --}}
                <span class="flex h-3.5 w-5 shrink-0 flex-col overflow-hidden rounded-[2px] ring-1 ring-gray-300" aria-hidden="true">
                    <span class="flex-1 bg-[#FF9933]"></span><span class="flex-1 bg-white"></span><span class="flex-1 bg-[#138808]"></span>
                </span>
                <span lang="hi">आपका अपना GST बिलिंग साथी</span>
            </p>
            <h1 class="mt-4 font-display text-[2.1rem] font-extrabold leading-[1.1] tracking-tight text-gray-900 sm:text-[2.75rem] lg:text-[3.6rem]">{{ $h1End ? substr($h1, 0, -strlen($h1End)) : $h1 }}@if ($h1End)<span class="relative inline-block text-brand-700">{{ $h1End }}<svg class="absolute -bottom-2.5 left-0 h-2.5 w-full text-accent-500 sm:-bottom-3 sm:h-3" viewBox="0 0 320 12" fill="none" preserveAspectRatio="none" aria-hidden="true"><path d="M3 9C70 2 210 1 317 6" stroke="currentColor" stroke-width="5" stroke-linecap="round"/></svg></span>@endif</h1>
            <p class="mt-7 max-w-xl text-[1.05rem] leading-relaxed text-gray-700 sm:text-xl sm:leading-relaxed">{{ $sub }}</p>
        </div>

        {{-- Sign-up card (or the way back in, when signed in) --}}
        <div id="signup" data-has-errors="{{ $errors->any() ? '1' : '' }}" class="scroll-mt-24 min-[900px]:col-span-5 min-[900px]:col-start-8 min-[900px]:row-span-2 min-[900px]:row-start-1">
            <div id="lp-hero-cta" class="relative flex h-full flex-col rounded-2xl bg-white p-5 shadow-2xl shadow-brand-900/10 ring-1 ring-gray-900/10 sm:p-7">
                @auth
                    {{-- As tall as the points beside it: the shortcuts share the height. --}}
                    @php
                        $shortcuts = array_filter([
                            ['New invoice', 'Type it or speak it', 'invoices.create', $icons['doc']],
                            ['New quotation', 'Turn it into an invoice later', 'quotations.create', $icons['chat']],
                            ['Invoices', 'Send, print and record payments', 'invoices.index', $icons['tax']],
                            ['Customers', 'Balances and ledgers', 'customers.index', 'M17 20h5v-2a3 3 0 00-5.36-1.86M17 20H7m10 0v-2c0-.66-.13-1.28-.36-1.86M7 20H2v-2a3 3 0 015.36-1.86M7 20v-2c0-.66.13-1.28.36-1.86m0 0a5 5 0 019.28 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                            ['GST returns', 'GSTR-1 file and GSTR-3B figures', 'finance.returns', $icons['upload']],
                            ['Reports', 'Registers, aging and profit', 'reports.index', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                        ], fn ($s) => \App\Support\Team::can($s[2]));
                    @endphp
                    <h2 class="font-display text-xl font-bold text-gray-900">You are signed in</h2>
                    <p class="mt-1 text-sm text-gray-600">Your invoices, returns and reports are on the dashboard.</p>
                    <a href="{{ route('dashboard') }}" class="mt-5 flex min-h-[52px] w-full items-center justify-center rounded-lg bg-brand-700 px-5 text-base font-semibold text-white shadow-sm transition hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Go to dashboard</a>
                    <ul class="mt-5 grid flex-1 auto-rows-fr divide-y divide-gray-100 border-t border-gray-100" aria-label="Shortcuts">
                        @foreach ($shortcuts as [$label, $hint, $route, $path])
                            <li class="flex">
                                <a href="{{ route($route) }}" class="group flex min-h-[60px] w-full items-center gap-3.5 rounded-lg px-1 py-2 transition hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100 transition-colors group-hover:bg-brand-700 group-hover:text-white" aria-hidden="true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}"/></svg></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold leading-snug text-gray-900">{{ $label }}</span>
                                        <span class="block text-sm text-gray-600">{{ $hint }}</span>
                                    </span>
                                    <svg class="h-4 w-4 shrink-0 text-gray-400 group-hover:text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    {{-- No card, said where the decision is made. --}}
                    <div class="absolute -top-3.5 right-5 inline-flex items-center gap-1.5 rounded-full bg-accent-500 px-3 py-1 text-sm font-bold text-accent-950 shadow-md">
                        <span class="font-semibold">No card required</span>
                    </div>
                    <h2 class="font-display text-xl font-bold text-gray-900">Create your account</h2>
                    <p class="mt-1 text-sm font-medium text-gray-600">Takes about a minute</p>
                    <x-signup-form :compact="true" :id-prefix="$formPrefix" submit-label="Create account" class="mt-5" />
                @endauth
            </div>
        </div>

        {{-- Points and trust line --}}
        <div class="min-[900px]:col-span-7 min-[900px]:row-start-2 min-[900px]:flex min-[900px]:flex-col">
            <ul class="grid flex-1 gap-3 sm:auto-rows-fr sm:grid-cols-2 sm:gap-4">
                @foreach ($points as [$icon, $tint, $title, $point])
                    <li class="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-md shadow-brand-900/5 ring-1 ring-gray-900/10 transition hover:-translate-y-0.5 hover:shadow-lg hover:ring-brand-300 motion-reduce:transform-none">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md lg:h-14 lg:w-14 {{ $tint }}" aria-hidden="true">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$icon] }}"/></svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display text-[1.0625rem] font-bold leading-snug text-gray-900">{{ $title }}</span>
                            <span class="mt-1 block text-[15px] leading-normal text-gray-600">{{ $point }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <ul class="mt-4 grid grid-cols-2 gap-x-3 gap-y-4 rounded-2xl bg-gradient-to-r from-brand-800 to-brand-950 p-4 text-white shadow-lg shadow-brand-900/20 sm:px-5" aria-label="What you get">
                @foreach ($promises as [$icon, $title, $text])
                    <li class="flex items-center gap-2.5">
                        @if ($icon === 'flag')
                            <span class="flex h-4 w-6 shrink-0 flex-col overflow-hidden rounded-[2px]" aria-hidden="true">
                                <span class="flex-1 bg-[#FF9933]"></span><span class="flex-1 bg-white"></span><span class="flex-1 bg-[#138808]"></span>
                            </span>
                        @else
                            <svg class="h-6 w-6 shrink-0 text-accent-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                        @endif
                        <span class="min-w-0 leading-tight">
                            <span class="block text-[15px] font-bold">{{ $title }}</span>
                            <span class="mt-0.5 block text-[13px] text-brand-50">{{ $text }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('pages.how-to-use') }}#video" class="group mt-4 flex items-center gap-4 rounded-2xl bg-white p-3 shadow-md shadow-brand-900/5 ring-1 ring-gray-900/10 transition hover:shadow-lg hover:ring-brand-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600">
                <span class="relative flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-brand-950" aria-hidden="true">
                    <img src="{{ asset('brand/screens/dashboard-2x.webp') . '?v=' . @filemtime(public_path('brand/screens/dashboard-2x.webp')) }}" alt="" width="1280" height="800" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover object-left-top opacity-40">
                    <span class="relative flex h-10 w-10 items-center justify-center rounded-full bg-[#FF0000] text-white shadow-lg ring-4 ring-white/25 transition group-hover:scale-110 motion-reduce:transform-none"><svg class="ml-0.5 h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15a1 1 0 001.52.85l12-7.5a1 1 0 000-1.7l-12-7.5A1 1 0 007 4.5z"/></svg></span>
                </span>
                <span class="min-w-0">
                    <span lang="hi" class="block text-sm font-semibold text-brand-700">पूरा ट्यूटोरियल हिंदी में</span>
                    <span class="mt-0.5 block font-display text-[1.0625rem] font-bold leading-snug text-gray-900 group-hover:text-brand-700">See how it works before you sign up</span>
                    <span class="mt-0.5 block text-sm text-gray-600">{{ config('tutorial.minutes') }}-minute video</span>
                </span>
            </a>
        </div>
    </div>

    {{-- Real screens, below the form so the form stays on the first screen. --}}
    <div class="relative mx-auto max-w-6xl px-4 pb-10 sm:px-6 md:pb-14 lg:px-8">
        {{-- The same business on a laptop and on a phone, on every screen size. --}}
        <x-stage class="px-3 pb-5 pt-6 sm:px-8 sm:pb-8 sm:pt-9 lg:px-16">
        <div class="relative pb-4 pr-[7%] sm:pb-6 sm:pr-[14%] lg:pr-[11%]">
            <x-screen src="dashboard.webp" frame="laptop" :eager="true" sizes="(min-width: 1024px) 800px, 90vw"
                      alt="The dashboard on a laptop with the money to collect, sales this month, what needs attention and GST returns due" />
            <x-screen src="m-invoice-form.webp" :mobile="true" sizes="(min-width: 640px) 220px, 27vw"
                      alt="New invoice on a phone with three items, the total and Save and issue at the bottom"
                      class="absolute bottom-0 right-0 !w-[27%] sm:!w-[28%] !max-w-[220px]" />

            {{-- What happened to this sample bill. Decorative: the alt text above carries it. --}}
            <div class="pointer-events-none absolute -left-3 top-[18%] hidden md:block motion-safe:animate-float" aria-hidden="true">
                <div class="flex items-center gap-2.5 rounded-xl bg-white px-3.5 py-2.5 shadow-xl ring-1 ring-gray-900/10">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-[#25D366] text-white">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.48-1.75-1.65-2.05-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.3 1.27.49 1.7.63.72.23 1.37.2 1.88.12.58-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.5h-.01a9.45 9.45 0 01-4.82-1.32l-.35-.2-3.58.93.96-3.49-.23-.36A9.43 9.43 0 012.6 12C2.6 6.8 6.84 2.56 12.06 2.56c2.52 0 4.9.98 6.68 2.77a9.4 9.4 0 012.76 6.68c0 5.22-4.24 9.46-9.45 9.46"/></svg>
                    </span>
                    <span class="text-left">
                        <span class="block text-xs text-gray-500">Shared on WhatsApp</span>
                        <span class="block text-sm font-semibold text-gray-900">SE/26-27/0001</span>
                    </span>
                </div>
            </div>
            <div class="pointer-events-none absolute -right-2 top-[6%] hidden md:block motion-safe:animate-float [animation-delay:1.5s]" aria-hidden="true">
                <div class="flex items-center gap-2.5 rounded-xl bg-white px-3.5 py-2.5 shadow-xl ring-1 ring-gray-900/10">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-money-100 font-display text-sm font-extrabold text-money-800">₹</span>
                    <span class="text-left">
                        <span class="block text-xs text-gray-500">Payment received</span>
                        <span class="block text-sm font-semibold tabular-nums text-gray-900">₹43,872 · Paid</span>
                    </span>
                </div>
            </div>
            <div class="pointer-events-none absolute bottom-[14%] left-[8%] hidden lg:block motion-safe:animate-float [animation-delay:3s]" aria-hidden="true">
                <div class="flex items-center gap-2.5 rounded-xl bg-white px-3.5 py-2.5 shadow-xl ring-1 ring-gray-900/10">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-100 text-brand-800">
                        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="text-left">
                        <span class="block text-xs text-gray-500">GSTR-1 for November</span>
                        <span class="block text-sm font-semibold text-gray-900">JSON ready for the portal</span>
                    </span>
                </div>
            </div>
        </div>
        </x-stage>
        <p class="mt-3 text-xs text-gray-500">Screens from a sample business, Sharma Electricals in Pune.</p>
    </div>
</section>

@guest
<script>
    // Every [data-lp-signup] link ("Sign up for free", the sticky bar, the closing
    // section) brings the sign-up card into view and puts the cursor in the
    // name field. Without JavaScript the href="#signup" jump still works.
    (function () {
        var card = document.getElementById('signup');
        if (!card) {
            return;
        }
        var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        function focusForm(smooth) {
            card.scrollIntoView({ behavior: smooth && !still ? 'smooth' : 'auto', block: 'start' });
            var field = card.querySelector('input[name="name"]');
            if (field) {
                field.focus({ preventScroll: true });
            }
        }
        document.addEventListener('click', function (e) {
            var link = e.target.closest && e.target.closest('[data-lp-signup]');
            if (!link) {
                return;
            }
            e.preventDefault();
            focusForm(true);
        });
        // Back from a failed sign-up: show the form with its messages.
        if (card.dataset.hasErrors) {
            var bad = card.querySelector('[aria-invalid="true"]');
            card.scrollIntoView({ block: 'start' });
            if (bad) { bad.focus({ preventScroll: true }); }
        }
    })();
</script>
@endguest
