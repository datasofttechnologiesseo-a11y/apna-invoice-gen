@props([
    'title',
    'eyebrow' => null,
    'lead' => null,
    'description' => null,
    'keywords' => null,
    'type' => 'website',
    'noindex' => false,
    'jsonLd' => [],
    // Wide pages (Features) lay out their own sections and cards instead of
    // reading as one column of article text.
    'wide' => false,
    // Policy pages: the side column lists the other policies instead of
    // the sign-up card.
    'legal' => false,
    // The page above this one, [name, path], for a third breadcrumb level
    // (Home, Features, E-invoice).
    'parent' => null,
    // Short name for the last breadcrumb when the title is a full phrase.
    'crumb' => null,
    // <x-slot:hero> replaces the plain grey title band. It must hold the <h1>.
    'hero' => null,
    // The picture beside the title: [computer screen, phone screen], or false
    // for none. Left out, it is picked from the page's address below.
    'art' => null,
])
@php
    $appUrl = rtrim(config('app.url'), '/');
    // Same origin as <x-seo>'s canonical (APP_URL, never the request Host), so
    // the schema graph and the canonical tag always name the same URL - a
    // request on www. or a preview host must not mint a second identity.
    $canonical = $appUrl . (request()->path() === '/' ? '/' : '/' . request()->path());

    // Auto-generate a BreadcrumbList JSON-LD for every marketing page so Google
    // shows Home › {page} breadcrumbs in search results. Given an
    // @id so the WebPage node below can reference it (one linked entity graph).
    $breadcrumb = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        '@id' => $canonical . '#breadcrumb',
        'itemListElement' => [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Home',
                'item' => $appUrl . '/',
            ],
            [
                '@type' => 'ListItem',
                'position' => $parent ? 3 : 2,
                // The crumb is the page's short name ("Pricing", not the
                // whole page title): it
                // is printed as the breadcrumb trail in search results.
                'name' => $crumb ?: (str_contains($title, ': ') ? strstr($title, ': ', true) : $title),
                'item' => $canonical,
            ],
        ],
    ];

    if ($parent) {
        array_splice($breadcrumb['itemListElement'], 1, 0, [[
            '@type' => 'ListItem', 'position' => 2, 'name' => $parent[0], 'item' => $appUrl . $parent[1],
        ]]);
    }

    // Auto-generate a WebPage node for every marketing page. Without this, pages
    // that don't pass their own jsonLd (legal/utility pages) emit only a
    // breadcrumb and no page-level entity. Tying each page to the site's WebSite
    // entity via isPartOf, and to its breadcrumb, gives Google a clean graph and
    // makes each URL an addressable entity - better than an orphan document.
    $webPage = [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        '@id' => $canonical . '#webpage',
        'url' => $canonical,
        'name' => $title,
        'description' => $description ?: $lead ?: config('seo.description'),
        'inLanguage' => 'en-IN',
        // WebSite and Organization by the same @ids the home page declares,
        // so every inner page ties back to the Apna Invoice site and the
        // business behind it.
        'isPartOf' => [
            '@type' => 'WebSite',
            '@id' => $appUrl . '#website',
            'name' => config('seo.name'),
            'url' => $appUrl . '/',
        ],
        'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
        'publisher' => [
            '@type' => 'Organization',
            '@id' => $appUrl . '#organization',
            'name' => config('seo.organization.name'),
            'url' => config('seo.organization.url'),
        ],
    ];

    $allJsonLd = array_merge([$breadcrumb, $webPage], (array) $jsonLd);

    // "On this page", read from the page's own h2s. Each h2 gets an id here,
    // server-side, so the jump links work without JavaScript and are
    // crawlable. An h2 marked data-toc="skip" (a plan name inside a card) is
    // left alone.
    $body = (string) $slot;
    $toc = [];
    if (! $wide) {
        $usedIds = [];
        $body = preg_replace_callback('#<h2(\s[^>]*)?>(.*?)</h2>#s', function ($m) use (&$toc, &$usedIds) {
            $attrs = $m[1] ?? '';
            $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($text === '' || str_contains($attrs, 'data-toc="skip"')) {
                return $m[0];
            }
            if (preg_match('/\sid="([^"]+)"/', $attrs, $idMatch)) {
                $id = $idMatch[1];
                $out = $m[0];
            } else {
                $base = \Illuminate\Support\Str::slug($text) ?: 'section';
                $id = $base;
                for ($n = 2; isset($usedIds[$id]); $n++) {
                    $id = $base . '-' . $n;
                }
                $out = '<h2 id="' . e($id) . '"' . $attrs . '>' . $m[2] . '</h2>';
            }
            $usedIds[$id] = true;
            $toc[] = ['id' => $id, 'text' => $text];

            return $out;
        }, $body) ?? (string) $slot;
    }

    $art ??= [
        'about' => ['dashboard', 'm-dashboard'],
        'contact' => ['invoice-view', 'm-dashboard'],
        'press' => ['dashboard', 'm-invoice-view'],
        'pricing' => ['dashboard', 'm-invoice-form'],
        'partners' => ['gstr1', 'm-gst'],
        'billing-software' => ['invoices', 'm-invoice-form'],
        'gst-invoice-format' => ['invoice-view', 'm-invoice-view'],
        'gst-credit-note-format' => ['invoices', 'm-invoice-view'],
        'cash-memo-format' => ['purchases', 'm-invoice-form'],
        'gst-changes' => ['gstr1', 'm-gst'],
        'delivery-challan-format' => ['quotation', 'm-invoice-form'],
        'proforma-invoice-format' => ['quotation', 'm-invoice-view'],
        'bill-of-supply-format' => ['invoice-view', 'm-invoice-form'],
        'quotation-format' => ['quotation', 'm-invoice-form'],
    ][request()->path()] ?? null;

    $policies = [
        ['route' => 'pages.privacy', 'label' => 'Privacy policy'],
        ['route' => 'pages.terms', 'label' => 'Terms of service'],
        ['route' => 'pages.refund', 'label' => 'Refund policy'],
        ['route' => 'pages.cookies', 'label' => 'Cookie settings'],
        ['route' => 'pages.security', 'label' => 'Security'],
    ];

    // Reading typography for the page body. Direct-child selectors only, so
    // a widget dropped into the page (calculator, plan card, form) keeps its
    // own type and spacing instead of inheriting article styles. Text links
    // are any <a> without a class: buttons and cards always carry classes,
    // so they keep their own look.
    $prose = 'break-words text-gray-700 text-[1.0625rem] leading-[1.75] marker:text-brand-600
        [&>*:first-child]:!mt-0
        [&>p]:mt-4 [&>ul]:mt-4 [&>ol]:mt-4
        [&>h2]:mt-11 [&>h2]:scroll-mt-6 [&>h2]:font-display [&>h2]:text-2xl md:[&>h2]:text-[1.75rem] [&>h2]:font-bold [&>h2]:leading-tight [&>h2]:text-gray-900
        [&>h3]:mt-8 [&>h3]:font-display [&>h3]:text-lg [&>h3]:font-bold [&>h3]:leading-snug [&>h3]:text-gray-900
        [&>h2+p]:mt-3 [&>h2+ul]:mt-3 [&>h2+ol]:mt-3 [&>h3+p]:mt-1.5 [&>h3+ul]:mt-2
        [&>ul]:list-disc [&>ul]:pl-5 [&>ul>li]:mt-2 [&>ul>li]:pl-1
        [&>ol]:list-decimal [&>ol]:pl-5 [&>ol>li]:mt-2 [&>ol>li]:pl-1 [&>ol>li]:marker:font-semibold
        [&_thead]:bg-brand-800 [&_thead_th]:text-white [&_tbody_tr:nth-child(even)]:bg-brand-50/50
        [&_strong]:font-semibold [&_strong]:text-gray-900
        [&_a:not([class])]:font-medium [&_a:not([class])]:text-brand-700 [&_a:not([class])]:underline [&_a:not([class])]:decoration-brand-300 [&_a:not([class])]:underline-offset-2 hover:[&_a:not([class])]:text-brand-800 hover:[&_a:not([class])]:decoration-brand-700';
@endphp
<!DOCTYPE html>
{{-- en-IN like the home page and the blog, matching og:locale and hreflang.
     The app locale is plain "en" (it drives translations), which left every
     marketing page declaring a different language from its own metadata. --}}
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo
        :title="$title"
        :description="$description ?: $lead"
        :keywords="$keywords"
        :type="$type"
        :noindex="$noindex"
        :json-ld="$allJsonLd" />
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('partials.google-analytics')
</head>
<body class="font-sans antialiased bg-white text-gray-900">
<a href="#main-content" class="skip-link">Skip to main content</a>

<x-site-header />

<main id="main-content" tabindex="-1" class="focus:outline-none">
{{-- Page title, left-aligned on the same edge as the header logo and the body
     text. Brand teal like the home page's closing section; the policy pages
     stay light and quiet. --}}
@if ($hero)
    {{ $hero }}
@else
<section class="relative overflow-hidden {{ $legal ? 'bg-gray-50 border-b border-gray-200' : 'bg-brand-950' }}">
    @unless ($legal)
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(at_85%_10%,rgba(30,169,184,0.45)_0,transparent_50%),radial-gradient(at_10%_100%,rgba(30,169,184,0.16)_0,transparent_45%)]" aria-hidden="true"></div><div class="stage-lines pointer-events-none absolute inset-0" aria-hidden="true"></div>
    @endunless
    <div @class(['relative max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-9 md:py-11', 'lg:grid lg:grid-cols-12 lg:items-center lg:gap-10' => $art])>
        <div @class(['max-w-3xl', 'lg:col-span-7' => $art])>
            <h1 class="font-display text-4xl md:text-5xl font-extrabold {{ $legal ? 'text-gray-900' : 'text-white' }} leading-[1.12] tracking-tight">{{ $title }}</h1>
            @if ($lead)
                <p class="mt-4 text-lg md:text-xl {{ $legal ? 'text-gray-600' : 'text-brand-50' }} leading-relaxed max-w-2xl">{{ $lead }}</p>
            @endif
            @unless ($legal)
                <ul class="mt-6 flex flex-wrap gap-2 text-sm font-semibold text-white" aria-label="About {{ config('seo.name') }}">
                    @foreach (['No card to sign up', 'Made in India', 'Help by phone and WhatsApp'] as $chip)
                        <li class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/20">
                            <svg class="h-4 w-4 text-accent-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $chip }}
                        </li>
                    @endforeach
                </ul>
            @endunless
        </div>
        @if ($art)
            <x-page-art :screen="$art[0]" :phone="$art[1] ?? null" class="mt-8 lg:col-span-5 lg:mt-0" />
        @endif
    </div>
</section>
@endif

<div class="{{ $wide ? '' : 'bg-gradient-to-b from-brand-50/70 to-gray-50' }}">
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 {{ $wide ? 'py-10 md:py-12' : 'py-6 md:py-10' }}">
    @if ($wide)
        {!! $body !!}
    @else
        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_17rem] lg:gap-8">
            <div class="min-w-0 rounded-2xl bg-white p-5 shadow-card ring-1 ring-gray-200 sm:p-8 {{ $prose }}">
                {!! $body !!}
            </div>

            <aside class="hidden lg:block" aria-label="{{ $legal ? 'Policies and contents' : 'Contents and sign-up' }}">
                <div class="sticky top-6 max-h-[calc(100vh-3rem)] overflow-y-auto space-y-5 rounded-2xl pb-2">
                    @if (count($toc) >= 3)
                        <nav aria-label="On this page" class="rounded-2xl bg-white p-5 shadow-card ring-1 ring-gray-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">On this page</p>
                            <ol class="mt-3 border-l border-gray-200 text-sm">
                                @foreach ($toc as $item)
                                    <li>
                                        <a href="#{{ $item['id'] }}" class="block -ml-px border-l-2 border-transparent pl-3 py-1.5 leading-snug text-gray-600 hover:text-gray-900 hover:border-gray-400 transition-colors">{{ $item['text'] }}</a>
                                    </li>
                                @endforeach
                            </ol>
                        </nav>
                    @endif

                    @if ($legal)
                        <nav aria-label="Policies" class="rounded-2xl bg-white p-5 shadow-card ring-1 ring-gray-200">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Policies</p>
                            <ul class="mt-3 text-sm space-y-0.5">
                                @foreach ($policies as $policy)
                                    @php $current = request()->routeIs($policy['route']); @endphp
                                    <li>
                                        <a href="{{ route($policy['route']) }}" @if ($current) aria-current="page" @endif
                                           class="block rounded-md px-2.5 py-1.5 -mx-2.5 {{ $current ? 'bg-brand-50 text-brand-800 font-semibold' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-50' }}">{{ $policy['label'] }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </nav>
                    @else
                        <div class="rounded-2xl bg-gradient-to-br from-brand-800 to-brand-950 p-5 text-white shadow-lg">
                            <p class="font-display text-lg font-bold leading-snug">GST billing for Indian businesses</p>
                            <p class="mt-1.5 text-sm text-brand-50 leading-relaxed">Invoices, purchases, stock and GST returns for your business. No card required to sign up.</p>
                            @auth
                                <a href="{{ route('dashboard') }}" class="mt-4 flex items-center justify-center min-h-[44px] rounded-lg bg-accent-500 hover:bg-accent-400 text-accent-950 font-bold transition-colors">Go to dashboard</a>
                            @else
                                <a href="{{ route('register') }}" class="mt-4 flex items-center justify-center min-h-[44px] rounded-lg bg-accent-500 hover:bg-accent-400 text-accent-950 font-bold transition-colors">Create account</a>
                            @endauth
                            <x-subscribe-link class="mt-2.5 flex min-h-[44px] items-center justify-center rounded-lg font-semibold text-white ring-1 ring-white/30 transition-colors hover:bg-white/10" />
                            <div class="mt-4 pt-4 border-t border-white/15 text-sm text-brand-50">
                                Questions? Call or WhatsApp
                                <a href="tel:{{ config('seo.contact.phone_e164') }}" class="block mt-0.5 text-base font-bold text-white hover:text-accent-300 tabular-nums">{{ config('seo.contact.phone_display') }}</a>
                            </div>
                        </div>
                    @endif
                </div>
            </aside>
        </div>

        @if ($legal)
            {{-- The side column is hidden on phones; the policy links still
                 need a way between them there. --}}
            <nav aria-label="Policies" class="lg:hidden mt-12 pt-6 border-t border-gray-200">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Policies</p>
                <ul class="mt-2 flex flex-wrap gap-x-5 text-sm">
                    @foreach ($policies as $policy)
                        <li><a href="{{ route($policy['route']) }}" @if (request()->routeIs($policy['route'])) aria-current="page" @endif class="inline-flex items-center min-h-[40px] {{ request()->routeIs($policy['route']) ? 'text-gray-900 font-semibold' : 'text-brand-700 hover:text-brand-800' }}">{{ $policy['label'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @elseif (! str_contains($body, 'signup-band-title'))
            <x-signup-band class="mt-8" />
        @endif
    @endif
</div>
</div>
</main>

<x-site-footer />

@include('partials.cookie-banner')
@unless (request()->routeIs('pages.install')) @include('partials.install-app') @endunless
@stack('scripts')

</body>
</html>
