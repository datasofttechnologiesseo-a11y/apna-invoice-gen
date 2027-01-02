@php
    // config/faqs.php; the site search reads the same list.
    $faqs = config('faqs.general');

    $schema = \App\Support\BrandSchema::class;
    $home = $schema::origin() . '/';
    $title = 'GST billing software for Indian businesses';
    $description = 'GST billing software for India. GST invoices with UPI QR, WhatsApp share, e-invoice and e-way bill files, and GSTR-1 JSON for the GST portal.';

    // The brand nodes come from BrandSchema, the one description of each.
    // HowTo is on /how-to-use, the page that owns it.
    $jsonLd = [
        $schema::organization(),
        $schema::website(),
        $schema::software(),
        $schema::calculator(),
        [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            '@id' => $home . '#webpage',
            'url' => $home,
            'name' => $title,
            'description' => $description,
            'inLanguage' => 'en-IN',
            'isPartOf' => $schema::ref('website'),
            'about' => $schema::ref('software'),
            'mainEntity' => $schema::ref('software'),
            'hasPart' => ['@id' => $schema::calculatorId()],
            'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $schema::origin() . config('seo.og_image')],
            'publisher' => $schema::ref('organization'),
        ],
        $schema::featureList(),
        [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            '@id' => $home . '#faq',
            'mainEntity' => array_map(fn ($f) => [
                '@type' => 'Question',
                'name' => $f['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
            ], $faqs),
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-seo
        :title="$title"
        :description="$description"
        keywords="free GST calculator, GST calculator, free GST software, free billing software, free GST billing software, GST billing software, GST invoice software India, billing software for small business, online GST invoice, GST bill maker, GSTR-1 JSON, e-invoice software, e-way bill software, UPI QR invoice, WhatsApp invoice, Apna Invoice"
        type="website"
        :json-ld="$jsonLd" />
    {{-- PWA manifest + theme-color come from <x-seo>; a second theme-color
         tag here was a duplicate. --}}
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Apna Invoice">

    {{-- The logo is the one image in the first view (the sign-up form
         fills the hero; the screens sit below it). --}}
    <link rel="preload" href="{{ asset('brand/apna-invoice-wordmark.webp') }}?v=5" as="image" type="image/webp">
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('partials.google-analytics')
</head>
<body class="font-sans antialiased bg-white text-gray-900 overflow-x-hidden">
@php
    // Button, link and heading styles for the calculator and FAQ below. The
    // landing sections come from partials/landing, shared with /start.
    $btnPrimary = 'inline-flex items-center justify-center gap-2 rounded-lg bg-brand-700 px-5 py-3 font-semibold text-white shadow-sm transition hover:bg-brand-800';
    $btnSecondary = 'inline-flex items-center justify-center gap-2 rounded-lg bg-white px-5 py-3 font-semibold text-gray-800 ring-1 ring-gray-300 transition hover:bg-gray-50 hover:ring-gray-400';
    $textLink = 'inline-flex items-center gap-1.5 font-semibold text-brand-700 hover:text-brand-800';
        $arrow = '<svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M5 12h13"/></svg>';

    // Latest articles, listed below the FAQ. Hidden on a fresh install.
    $featuredPosts = \App\Models\Post::published()
        ->orderByDesc('published_at')
        ->limit(3)
        ->get();
@endphp

<a href="#main" class="skip-link">Skip to content</a>

{{-- The shared public header (components/site-header): the same links as
     every other public page, and a menu below lg so phones can reach them.
     Kept sticky here, as the home page header always was. --}}
<div class="sticky top-0 z-50">
    <x-site-header />
</div>

<main id="main">

@include('partials.landing.gst-calculator')

{{-- Hero with the sign-up form, who it is for, what it does, what is included,
     and the three steps: the same sections as the ads page (/start), from
     partials/landing. Ad and campaign tags on the URL are kept server-side
     (CaptureAttribution), so the form needs nothing extra for them. --}}
@include('partials.landing.hero', ['formPrefix' => 'home-'])
@include('partials.landing.audience')
@include('partials.landing.devices')
@include('partials.landing.usp')
@include('partials.landing.features-grid')
@include('partials.landing.included')
@include('partials.landing.steps')

{{-- Questions, from config/faqs.php, with the latest articles below them. --}}
<section id="faq" class="scroll-mt-20 border-t border-gray-200 bg-gray-50">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:px-8 lg:py-16">
        <x-section-head title="Frequently asked questions" lead="What business owners and CAs ask before they start." />
        <x-faq-columns :items="collect($faqs)->map(fn ($f) => [$f['q'], $f['a'], \App\Support\SiteSearch::faqId($f['q'])])" :lines="true" class="mt-8" />

        @if ($featuredPosts->isNotEmpty())
            <div class="mt-12 flex items-center justify-between gap-4 border-t border-gray-200 pt-8">
                <h3 class="font-display text-xl font-bold text-gray-900">From the blog</h3>
                <a href="{{ route('blog.index') }}" class="{{ $textLink }} text-sm py-3 -my-3">All articles{!! $arrow !!}</a>
            </div>
            <ul class="fill-3 mt-5 gap-4">
                @foreach ($featuredPosts as $fp)
                    <li>
                        <a href="{{ route('blog.show', $fp->slug) }}" class="group flex h-full flex-col justify-between gap-3 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-300">
                            <span class="font-semibold leading-snug text-gray-900 group-hover:text-brand-700">{{ $fp->title }}</span>
                            <span class="text-sm text-gray-500">
                                <time datetime="{{ $fp->published_at?->toIso8601String() }}">{{ $fp->published_at?->format('d M Y') }}</time>
                                @if ($fp->reading_minutes) · {{ $fp->reading_minutes }} min read @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>

@include('partials.landing.final-cta')

</main>

<x-site-footer variant="full" />

<x-whatsapp-float />
@include('partials.cookie-banner')
@include('partials.install-app')
{{-- After the two bars above: it reads their state to stay clear of them. --}}
@include('partials.landing.sticky-cta')

{{-- Scripts pushed by components, e.g. the captcha in the sign-up form. --}}
@stack('scripts')

</body>
</html>
