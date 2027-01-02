@props([
    'title' => null,
    'description' => null,
    'keywords' => null,
    'noindex' => false,
])
<!DOCTYPE html>
<html lang="en-IN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <x-seo
            :title="$title ?? 'Log in'"
            :description="$description ?? 'Sign in to Apna Invoice, GST billing software for Indian SMEs, startups, freelancers, and CAs.'"
            :keywords="$keywords ?? 'Apna Invoice login, GST billing software India, invoice software signup, online invoice tool India'"
            :noindex="$noindex" />


        {{-- A form is sent once, also before the scripts below have loaded: the
             code screen sends itself, and people press the button as well. --}}
        <script>
            (function () {
                var sent = null, at = 0;
                window.addEventListener('submit', function (e) {
                    var form = e.target;
                    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
                    if (sent === form && Date.now() - at < 20000) { e.preventDefault(); e.stopImmediatePropagation(); return; }
                    sent = form; at = Date.now();
                    setTimeout(function () { if (e.defaultPrevented) sent = null; }, 0);
                }, true);
                window.addEventListener('pageshow', function () { sent = null; });
            })();
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @include('partials.google-analytics')
    </head>
    <body class="font-sans text-gray-900 antialiased bg-gray-50 lg:bg-white">
        <a href="#main-content" class="skip-link">Skip to main content</a>
        <div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">

            {{-- Brand panel (lg+). A shop owner at the counter, full width, with
                 the real dashboard on a phone beside them, fading into the deep
                 teal that carries the words. The photo takes whatever height the
                 words leave, so the panel fits the screen without scrolling.
                 Pictures are asked for only at lg+: a phone never downloads them.
                 Not a heading: the page's h1 is the form title. --}}
            @php $blank = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='; @endphp
            <div class="hidden lg:block bg-brand-950">
            <aside class="auth-stage relative flex h-screen flex-col overflow-y-auto overflow-x-hidden bg-brand-950 text-white lg:sticky lg:top-0">
                <div class="relative min-h-[15rem] flex-1 overflow-hidden" aria-hidden="true">
                    <picture>
                        <source media="(min-width: 1024px)" srcset="{{ asset('brand/photos/shop-2x.webp') }}" type="image/webp">
                        <img src="{{ $blank }}" alt="" width="1440" height="956" fetchpriority="high" decoding="async" class="auth-photo absolute inset-0 h-full w-full object-cover object-[38%_30%] xl:object-[62%_30%]">
                    </picture>
                    {{-- Brand tint at the top for the logo, and the fade into the panel below. --}}
                    <div class="absolute inset-0 bg-[linear-gradient(to_bottom,rgba(8,47,53,0.55)_0,rgba(8,47,53,0)_32%)]"></div>
                    <div class="absolute inset-x-0 bottom-0 h-2/5 bg-gradient-to-t from-brand-950 via-brand-950/60 to-transparent"></div>

                    {{-- The software itself, on a phone. --}}
                    <div class="auth-rise absolute right-8 top-24 hidden w-[12.5rem] rounded-[2rem] bg-gray-950 p-[7px] shadow-2xl shadow-black/60 ring-1 ring-white/25 xl:block 2xl:right-12 2xl:top-28 2xl:w-[15rem]">
                        <picture>
                            <source media="(min-width: 1280px)" srcset="{{ asset('brand/screens/m-dashboard-2x.webp') }}" type="image/webp">
                            <img src="{{ $blank }}" alt="" width="1170" height="2532" decoding="async" class="block h-auto w-full rounded-[1.6rem]">
                        </picture>
                    </div>

                    <div class="auth-rise auth-rise-2 absolute bottom-6 left-10 flex items-center gap-3.5 rounded-2xl bg-white py-3 pl-3 pr-5 text-gray-900 shadow-2xl shadow-black/50 xl:left-14">
                        <img src="{{ asset('brand/icon-192.webp') }}" alt="" width="192" height="192" class="h-12 w-12 rounded-xl ring-1 ring-gray-200">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Received by UPI</p>
                            <p class="font-display text-2xl font-extrabold leading-tight tracking-tight tabular-nums">₹1,18,000</p>
                        </div>
                        <span class="ml-1 inline-flex items-center gap-1 self-start rounded-full bg-money-50 px-2.5 py-1 text-xs font-semibold text-money-700 ring-1 ring-inset ring-money-200">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>Paid
                        </span>
                    </div>
                </div>

                <a href="{{ url('/') }}" aria-label="Apna Invoice home" class="absolute left-10 top-8 inline-flex rounded-xl bg-white px-4 py-2.5 shadow-xl shadow-black/30 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-300 xl:left-14 xl:top-10">
                    <x-brand-logo class="block h-12 w-auto 2xl:h-14" />
                </a>

                <div class="relative shrink-0 px-10 pb-8 pt-5 xl:px-14 xl:pb-10">
                    <p class="font-display text-[2rem] font-extrabold leading-[1.15] tracking-tight xl:text-[2.4rem] 2xl:text-5xl 2xl:leading-[1.12]">
                        GST billing and accounts for <span class="whitespace-nowrap text-accent-300">Indian businesses</span>
                    </p>
                    <p class="mt-3 max-w-xl text-base leading-relaxed text-brand-50 2xl:text-lg">
                        Create GST invoices, share them on WhatsApp and track every payment. No card required to sign up.
                    </p>
                    <ul class="auth-points mt-6 grid grid-cols-2 gap-x-6 gap-y-3 border-t border-white/15 pt-5 text-[15px] font-medium leading-snug text-white">
                        @foreach ([
                            'CGST, SGST and IGST with HSN/SAC',
                            'GSTR-1 and GSTR-3B from your own books',
                            'UPI QR on every invoice PDF',
                            'E-invoice and e-way bill files',
                        ] as $point)
                            <li class="flex items-start gap-2.5">
                                <span class="mt-px inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent-400 text-accent-950" aria-hidden="true"><svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-6 text-sm text-brand-100">
                        Made in India by <a href="https://www.datasofttechnologies.com/" target="_blank" rel="noopener" class="font-semibold text-white underline decoration-white/30 underline-offset-2 hover:decoration-white transition">Datasoft Technologies</a>
                    </p>
                </div>
            </aside>
            </div>

            {{-- Form panel --}}
            <main id="main-content" tabindex="-1" class="flex flex-col min-h-screen focus:outline-none">
                <div class="max-lg:bg-brand-950 max-lg:bg-[radial-gradient(at_100%_0%,rgba(30,169,184,0.50)_0,transparent_55%),radial-gradient(at_0%_100%,rgba(30,169,184,0.16)_0,transparent_45%)] max-lg:pb-14 px-5 sm:px-10 pt-5">
                <div class="flex items-center justify-between gap-4">
                    <a href="{{ url('/') }}" class="lg:hidden inline-flex rounded-lg bg-white px-2.5 py-1.5" aria-label="Apna Invoice home">
                        <x-brand-logo class="h-9 w-auto block" />
                    </a>
                    <a href="{{ url('/') }}" class="ml-auto inline-flex items-center gap-1.5 min-h-[44px] text-sm font-medium text-white lg:text-gray-600 hover:underline lg:hover:no-underline lg:hover:text-brand-700 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Back to home
                    </a>
                </div>
                <p class="lg:hidden mt-5 mx-auto max-w-[26rem] font-display text-xl font-bold leading-snug text-white">GST billing and accounts for Indian businesses</p>
                </div>
                <div class="w-full max-w-[26rem] mx-auto lg:my-auto max-lg:flex-1 px-5 pb-10 sm:px-0 lg:py-10 max-lg:-mt-8">
                    <div class="max-lg:rounded-2xl max-lg:bg-white max-lg:p-5 max-lg:shadow-xl max-lg:ring-1 max-lg:ring-gray-200">
                    {{ $slot }}
                    </div>
                </div>
                <p class="lg:hidden px-5 pb-24 text-center text-xs text-gray-500">
                    Made in India by <a href="https://www.datasofttechnologies.com/" target="_blank" rel="noopener" class="font-semibold text-gray-600 hover:text-brand-700 transition-colors">Datasoft Technologies</a>
                </p>
            </main>
        </div>
        {{-- Sign up and log in carry their own help line, so no bubble floats over the form. --}}
        @unless (request()->routeIs('register', 'login'))<x-whatsapp-float />@endunless
        @include('partials.cookie-banner')
        @stack('scripts')
    </body>
</html>
