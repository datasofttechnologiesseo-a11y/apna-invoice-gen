{{--
    One feature, in full: what it does, how it works, what it checks, the GST
    rule behind it, and questions. All words come from config/feature_pages.php;
    this file is only the design, so every feature page looks like one family.

    Order on the page: dark hero with the real screen, three facts, the steps
    (coloured by where each one happens), details, rule table, honest limits,
    FAQ, related features, sign-up.
--}}
@php
    $wa = config('seo.contact.whatsapp_url');
    [$screen, $screenAlt] = $page['screen'];
    $phone = $page['phone'] ?? null;
    $tones = [
        'app' => ['Apna Invoice', 'bg-brand-50 text-brand-800 ring-brand-200', 'bg-brand-700 text-white'],
        'portal' => ['Government portal', 'bg-accent-50 text-accent-800 ring-accent-200', 'bg-accent-500 text-accent-950'],
        'tally' => ['Tally', 'bg-sky-50 text-sky-800 ring-sky-200', 'bg-sky-700 text-white'],
    ];
    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question', 'name' => $f[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
        ], $page['faqs']),
    ];
    $h2 = 'font-display text-2xl md:text-3xl font-extrabold leading-tight tracking-tight text-gray-900';
@endphp

<x-layouts.marketing
    :title="$page['title']"
    :description="$page['description']"
    :keywords="$page['keywords']"
    :wide="true"
    :parent="['Features', '/features']"
    :crumb="$page['nav']"
    :json-ld="[\App\Support\BrandSchema::software(), $faqSchema]">

    <x-slot:hero>
        <section class="relative overflow-hidden bg-brand-950 text-white">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(at_85%_10%,rgba(30,169,184,0.45)_0,transparent_50%),radial-gradient(at_10%_100%,rgba(245,158,11,0.20)_0,transparent_45%)]" aria-hidden="true"></div>
            <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 pb-24 pt-8 sm:px-6 md:pt-12 lg:grid-cols-12 lg:gap-12 lg:px-8 lg:pb-28">
                <div class="lg:col-span-5">
                    <nav aria-label="Breadcrumb" class="text-sm text-brand-200">
                        <a href="{{ url('/') }}" class="hover:text-white hover:underline underline-offset-4">Home</a>
                        <span class="mx-1.5 text-brand-400" aria-hidden="true">/</span>
                        <a href="{{ route('pages.features') }}" class="hover:text-white hover:underline underline-offset-4">Features</a>
                        <span class="mx-1.5 text-brand-400" aria-hidden="true">/</span>
                        <span aria-current="page">{{ $page['nav'] }}</span>
                    </nav>
                    <h1 class="mt-6 font-display text-[2.1rem] font-extrabold leading-[1.12] tracking-tight sm:text-[2.6rem]">{{ $page['title'] }}</h1>
                    <div class="mt-4 h-1.5 w-20 rounded-full bg-gradient-to-r from-accent-400 via-brand-400 to-money-400" aria-hidden="true"></div>
                    <p class="mt-5 text-lg leading-relaxed text-brand-50">{{ $page['lead'] }}</p>
                    <div class="mt-7 flex flex-wrap items-center gap-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 shadow-lg transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Go to dashboard</a>
                        @else
                            <a href="{{ route('register') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 shadow-lg transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Create account</a>
                        @endauth
                        <a href="#how-it-works" class="inline-flex min-h-[50px] items-center rounded-lg px-5 font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">See how it works</a>
                    </div>
                    @guest<p class="mt-3 text-sm text-brand-200">No card required. Sign-up takes about a minute.</p>@endguest
                </div>
                <div class="lg:col-span-7">
                    <div @class(['relative', 'pb-8 pr-[9%]' => $phone])>
                        <x-screen :src="$screen" :alt="$screenAlt" :eager="true" sizes="(min-width: 1024px) 640px, 92vw" class="text-gray-900" />
                        @if ($phone)
                            <x-screen :src="$phone[0]" :alt="$phone[1]" :mobile="true" :eager="true" sizes="(min-width: 640px) 170px, 26vw"
                                      class="absolute bottom-0 right-0 !w-[26%] !max-w-[170px]" />
                        @endif
                    </div>
                </div>
            </div>
        </section>
    </x-slot:hero>

    {{-- Three facts, lifted over the edge of the hero. --}}
    <ul class="relative z-10 -mt-24 grid gap-px overflow-hidden rounded-2xl bg-gray-200 shadow-xl ring-1 ring-gray-900/10 sm:grid-cols-3 md:-mt-28">
        @foreach ($page['facts'] as [$big, $small])
            <li class="bg-white p-5 sm:p-6">
                <p class="font-display text-xl font-extrabold tracking-tight text-brand-800 md:text-2xl">{{ $big }}</p>
                <p class="mt-1 text-[15px] leading-snug text-gray-600">{{ $small }}</p>
            </li>
        @endforeach
    </ul>
    <p class="mt-4 text-sm text-gray-500">Screens from a sample business, Sharma Electricals in Pune.</p>

    {{-- The steps, each marked with where it happens. --}}
    <section id="how-it-works" aria-labelledby="steps-title" class="scroll-mt-20 pt-14 md:pt-20">
        <p class="text-sm font-semibold text-brand-700">How it works</p>
        <h2 id="steps-title" class="mt-2 {{ $h2 }}">{{ $page['steps_title'] }}</h2>
        <ol class="mt-8 grid gap-5 md:grid-cols-3">
            @foreach ($page['steps'] as $i => [$name, $text, $where])
                @php [$label, $chip, $dot] = $tones[$where]; @endphp
                <li class="relative rounded-2xl bg-white p-6 shadow-card ring-1 ring-gray-200">
                    <div class="flex items-center justify-between gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full font-display text-lg font-extrabold {{ $dot }}" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $chip }}">{{ $label }}</span>
                    </div>
                    <h3 class="mt-4 font-display text-lg font-bold leading-snug text-gray-900">{{ $name }}</h3>
                    <p class="mt-2 text-[15px] leading-relaxed text-gray-600">{{ $text }}</p>
                    @unless ($loop->last)
                        <span class="absolute -right-[22px] top-1/2 z-10 hidden h-6 w-6 -translate-y-1/2 items-center justify-center rounded-full bg-white text-brand-600 ring-1 ring-gray-200 md:flex" aria-hidden="true">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </span>
                    @endunless
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Things to say (voice billing only). --}}
    @if (! empty($page['examples']))
        <section aria-labelledby="examples-title" class="pt-14 md:pt-20">
            <h2 id="examples-title" class="{{ $h2 }}">Try saying</h2>
            <ul class="mt-6 grid gap-4 md:grid-cols-2">
                @foreach ($page['examples'] as [$kind, $sentence])
                    <li class="flex gap-4 rounded-2xl bg-brand-50 p-5 ring-1 ring-brand-100">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-700 text-white"><x-feature-icon name="mic" class="h-5 w-5" /></span>
                        <div>
                            <p class="text-sm font-semibold text-brand-800">{{ $kind }}</p>
                            <p class="mt-0.5 leading-relaxed text-gray-900">&ldquo;{{ $sentence }}&rdquo;</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Details --}}
    <section aria-labelledby="details-title" class="pt-14 md:pt-20">
        <h2 id="details-title" class="{{ $h2 }}">{{ $page['sections_title'] }}</h2>
        <div class="mt-8 grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($page['sections'] as [$name, $text])
                <div>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-money-50 text-money-700 ring-1 ring-money-200" aria-hidden="true">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <h3 class="mt-3 font-display text-lg font-bold leading-snug text-gray-900">{{ $name }}</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-gray-600">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </section>

    @if (! empty($page['table']))
        <section aria-labelledby="rules-title" class="pt-14 md:pt-20">
            <h2 id="rules-title" class="{{ $h2 }}">{{ $page['table']['title'] }}</h2>
            <div class="mt-6 overflow-x-auto rounded-2xl ring-1 ring-gray-200" tabindex="0" role="region" aria-labelledby="rules-title">
                <table class="w-full text-left text-[15px]">
                    <thead class="bg-brand-900 text-white">
                        <tr>@foreach ($page['table']['head'] as $th)<th scope="col" class="px-4 py-3 font-semibold sm:px-6">{{ $th }}</th>@endforeach</tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @foreach ($page['table']['rows'] as $row)
                            <tr class="align-top">
                                @foreach ($row as $c => $cell)
                                    @if ($c === 0)<th scope="row" class="px-4 py-3.5 font-semibold text-gray-900 sm:px-6">{{ $cell }}</th>
                                    @else<td class="px-4 py-3.5 leading-relaxed text-gray-700 sm:px-6">{{ $cell }}</td>@endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-sm text-gray-500">Checked in {{ \Illuminate\Support\Carbon::parse(config('feature_pages.updated'))->format('F Y') }}. Rules change, so confirm on the <a href="https://www.gst.gov.in" target="_blank" rel="noopener" class="font-medium text-brand-700 underline underline-offset-2">GST portal</a> or with your CA.</p>
        </section>
    @endif

    @if (! empty($page['note']))
        <aside class="mt-10 rounded-2xl border-l-4 border-accent-500 bg-accent-50 p-5 sm:p-6" aria-label="Good to know">
            <p class="font-semibold text-gray-900">Good to know</p>
            <p class="mt-1 leading-relaxed text-gray-700">{{ $page['note'] }}</p>
        </aside>
    @endif

    {{-- Questions --}}
    <section aria-labelledby="faq-title" class="grid gap-8 pt-14 md:pt-20 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <h2 id="faq-title" class="{{ $h2 }}">Common questions</h2>
            <p class="mt-3 leading-relaxed text-gray-600">Something else on your mind? Ask our team in Hindi or English.</p>
            @if ($wa)
                <a href="{{ $wa }}?text={{ rawurlencode('Hello, I have a question about ' . $page['nav'] . ' in Apna Invoice.') }}" target="_blank" rel="noopener"
                   class="mt-4 inline-flex min-h-[44px] items-center rounded-lg bg-[#0f7540] px-4 font-semibold text-white transition hover:bg-[#0c5f34]">Ask on WhatsApp</a>
            @endif
        </div>
        <div class="divide-y divide-gray-200 border-y border-gray-200 lg:col-span-8">
            @foreach ($page['faqs'] as [$q, $a])
                <details class="group py-1" @if ($loop->first) open @endif>
                    <summary class="flex min-h-[52px] cursor-pointer list-none items-center justify-between gap-4 rounded font-semibold text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 [&::-webkit-details-marker]:hidden">
                        <h3 class="text-[1.05rem] leading-snug">{{ $q }}</h3>
                        <svg class="h-5 w-5 shrink-0 text-brand-700 transition group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </summary>
                    <p class="pb-4 pr-8 leading-relaxed text-gray-700">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </section>

    {{-- Related --}}
    <nav aria-labelledby="related-title" class="pt-14 md:pt-20">
        <h2 id="related-title" class="{{ $h2 }}">Works well with</h2>
        <ul class="mt-6 grid gap-4 md:grid-cols-3">
            @foreach ($page['related'] as $slug)
                <li><x-feature-card :slug="$slug" /></li>
            @endforeach
        </ul>
    </nav>

    <x-signup-band class="mt-14 md:mt-20" />
</x-layouts.marketing>
