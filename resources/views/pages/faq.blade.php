@php
    // Grouped questions from config/faqs.php. The home page shows the
    // 'general' list, which is picked from these same groups.
    $groups = config('faqs.groups', []);
    $all = collect($groups)->flatMap(fn ($g) => $g['items'])->values()->all();

    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question',
            'name' => $f['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
        ], $all),
    ];

    $contact = config('seo.contact');
    $supportEmail = config('contacts.email');
    // [icon, tile colours] of each group.
    $look = [
        'getting-started' => ['M13 10V3L4 14h7v7l9-11h-7z', 'from-brand-600 to-brand-800'],
        'invoices-and-gst' => ['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6l6.4 6.4V19a2 2 0 01-2 2z', 'from-brand-600 to-brand-800'],
        'payments-and-sharing' => ['M6 4h12M6 8h12M6 12h3a4 4 0 000-8M6 12l8 8', 'from-brand-600 to-brand-800'],
        'purchases-stock-bank' => ['M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 'from-brand-600 to-brand-800'],
        'gst-returns' => ['M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12', 'from-brand-600 to-brand-800'],
        'account-data-support' => ['M12 11c1.7 0 3-1.3 3-3S13.700 5 12 5 9 6.300 9 8s1.300 3 3 3zm0 2c-3.300 0-6 1.800-6 4v2h12v-2c0-2.200-2.700-4-6-4z', 'from-brand-600 to-brand-800'],
    ];
@endphp

<x-layouts.marketing
    title="GST invoicing FAQ for India"
    eyebrow="Help"
    lead="Straight answers on price, GST invoices, returns, stock and your data. If your question is not here, call or WhatsApp us."
    description="Apna Invoice FAQ: price, GSTIN, IGST and CGST, e-way bills, GSTR-1 and GSTR-3B, using it on your phone and keeping a backup of your data."
    keywords="Apna Invoice FAQ, GST billing software questions, GST invoice software India, GSTR-1 JSON, e-way bill, composition bill of supply, GST billing help"
    type="website"
    :wide="true"
    :json-ld="[$faqSchema]">

    {{-- The title, and a search box large enough to be the first thing used.
         It tells the list below what to show through a "faq-search" event. --}}
    <x-slot:hero>
        <section class="relative overflow-hidden bg-brand-950 text-white">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(at_85%_0%,rgba(30,169,184,0.55)_0,transparent_50%),radial-gradient(at_5%_100%,rgba(30,169,184,0.16)_0,transparent_45%)]" aria-hidden="true"></div><div class="stage-lines pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <span class="pointer-events-none absolute -right-6 -top-24 select-none font-display text-[22rem] font-extrabold leading-none text-white/[0.06]" aria-hidden="true">?</span>
            <div class="relative mx-auto max-w-3xl px-4 pb-24 pt-10 text-center sm:px-6 md:pb-28 md:pt-14">
                <p lang="hi" class="text-sm font-semibold text-accent-300">आपके सवाल, सीधे जवाब</p>
                <h1 class="mt-2 font-display text-4xl font-extrabold leading-[1.12] tracking-tight md:text-5xl">GST invoicing FAQ for India</h1>
                <p class="mx-auto mt-4 max-w-2xl text-lg leading-relaxed text-brand-50">{{ count($all) }} answers on price, GST invoices, returns, stock and your data.</p>
                {{-- Hidden until Alpine runs, so a visitor without JavaScript
                     never sees a box that does nothing. --}}
                <form x-cloak x-data="{ q: '' }" x-effect="$dispatch('faq-search', q)" @submit.prevent="document.getElementById('faq-list').scrollIntoView()" @faq-clear.window="q = ''" role="search" class="mt-7">
                    <label for="faq-search" class="sr-only">Search the questions</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-4 top-1/2 h-6 w-6 -translate-y-1/2 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
                        <input id="faq-search" type="search" x-model="q" autocomplete="off" placeholder="Search, e.g. e-way bill"
                               class="block min-h-[60px] w-full rounded-2xl border-0 bg-white pl-14 pr-4 text-lg text-gray-900 shadow-2xl placeholder:text-gray-500 focus:ring-4 focus:ring-accent-400">
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-sm">
                        <span class="text-brand-50">Often searched:</span>
                        @foreach (['GSTR-1', 'WhatsApp', 'UPI', 'e-way bill', 'bank statement', 'stock'] as $word)
                            <button type="button" @click="q = @js($word); document.getElementById('faq-list').scrollIntoView()" class="inline-flex min-h-[40px] items-center rounded-full bg-white/10 px-3.5 font-semibold text-white ring-1 ring-white/25 transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300">{{ $word }}</button>
                        @endforeach
                    </div>
                </form>
            </div>
        </section>
    </x-slot:hero>

    {{-- One tile per group, lifted over the edge of the band. --}}
    <nav x-data aria-label="FAQ sections" class="relative z-10 -mt-24 md:-mt-28">
        <ul class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
            @foreach ($groups as $group)
                @php [$icon, $tint] = $look[$group['id']] ?? $look['getting-started']; @endphp
                <li>
                    <a href="#{{ $group['id'] }}" @click="$dispatch('faq-clear'); setTimeout(() => document.getElementById(@js($group['id'])).scrollIntoView(), 60)" class="flex h-full flex-col items-center rounded-2xl bg-white p-4 text-center shadow-xl shadow-brand-950/10 ring-1 ring-gray-900/10 transition hover:-translate-y-1 hover:ring-brand-400 motion-reduce:transform-none focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md {{ $tint }}" aria-hidden="true"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg></span>
                        <span class="mt-3 font-display text-[15px] font-bold leading-snug text-gray-900">{{ $group['title'] }}</span>
                        <span class="mt-1 text-sm text-gray-600">{{ count($group['items']) }} questions</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="mt-10 lg:grid lg:grid-cols-[minmax(0,1fr)_19rem] lg:gap-8">
        {{-- A question opened from the site search (#q-...) is opened for reading. --}}
        <div id="faq-list" class="min-w-0 scroll-mt-6"
            @faq-search.window="q = $event.detail"
            x-init="$nextTick(() => { const d = location.hash.startsWith('#q-') && document.getElementById(location.hash.slice(1)); if (d) { d.open = true; d.scrollIntoView(); } })"
            x-data="{
                q: '',
                words() { return this.q.toLowerCase().trim().split(/\s+/).filter(w => w !== '') },
                hit(el) { const w = this.words(); return w.length === 0 || w.every(t => el.dataset.text.includes(t)) },
                groupHit(el) { return Array.from(el.querySelectorAll('[data-faq]')).some(d => this.hit(d)) },
                count() { return Array.from(this.$refs.list.querySelectorAll('[data-faq]')).filter(d => this.hit(d)).length }
            }">
            <p x-cloak x-show="words().length" class="mb-5 rounded-xl bg-accent-50 px-4 py-3 font-semibold text-accent-950 ring-1 ring-accent-200" aria-live="polite">
                <span x-text="words().length === 0 ? '' : count() === 0 ? 'No question matches that. Try another word, or ask us below.' : count() + (count() === 1 ? ' question found' : ' questions found')"></span>
                <button type="button" @click="$dispatch('faq-clear')" class="ml-2 min-h-[32px] font-semibold text-brand-800 underline underline-offset-2">Show all</button>
            </p>
            <div x-ref="list" class="space-y-7">
                @foreach ($groups as $group)
                    @php [$icon, $tint] = $look[$group['id']] ?? $look['getting-started']; @endphp
                    <section class="overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-gray-200" aria-labelledby="{{ $group['id'] }}" x-bind:class="{ 'hidden': ! groupHit($el) }">
                        <div class="flex items-center gap-3.5 bg-gradient-to-r from-brand-50 to-white px-4 py-4 sm:px-6">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md {{ $tint }}" aria-hidden="true"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg></span>
                            <h2 id="{{ $group['id'] }}" class="scroll-mt-8 font-display text-xl font-extrabold leading-tight tracking-tight text-gray-900 md:text-2xl">{{ $group['title'] }}</h2>
                        </div>
                        <div class="divide-y divide-gray-100 border-t border-gray-200">
                            @foreach ($group['items'] as $f)
                                <details class="group scroll-mt-6 border-l-4 border-transparent transition open:border-accent-500 open:bg-brand-50/40" data-faq id="{{ \App\Support\SiteSearch::faqId($f['q']) }}"
                                         data-text="{{ mb_strtolower($f['q'] . ' ' . $f['a']) }}"
                                         x-bind:class="{ 'hidden': ! hit($el) }"
                                         x-effect="if (words().length) $el.open = hit($el)"
                                         @if ($loop->parent->first && $loop->first) open @endif>
                                    <summary class="flex min-h-[56px] cursor-pointer list-none items-center justify-between gap-4 px-4 py-3.5 text-[1.0625rem] font-semibold text-gray-900 hover:text-brand-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500 sm:px-5 [&::-webkit-details-marker]:hidden">
                                        <span>{{ $f['q'] }}</span>
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-800 transition group-open:rotate-45 group-open:bg-brand-700 group-open:text-white motion-reduce:transition-none" aria-hidden="true"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg></span>
                                    </summary>
                                    <p class="max-w-3xl px-4 pb-5 text-[1.0625rem] leading-relaxed text-gray-700 sm:px-5 sm:pr-16">{{ $f['a'] }}</p>
                                </details>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        </div>

        {{-- Help from a person, and the video. --}}
        <aside class="mt-8 lg:mt-0" aria-labelledby="still-stuck">
            <div class="space-y-5 lg:sticky lg:top-6">
                <div class="rounded-2xl bg-gradient-to-br from-brand-800 to-brand-950 p-6 text-white shadow-lg">
                    <h2 id="still-stuck" class="font-display text-xl font-bold">Still stuck?</h2>
                    <p class="mt-2 text-[15px] leading-relaxed text-brand-50">Message or call us, 9.30 am to 7 pm, Monday to Saturday.</p>
                    <a href="{{ $contact['whatsapp_url'] }}?text={{ urlencode('Hi Apna Invoice team, I have a question about') }}" target="_blank" rel="noopener" class="mt-5 flex min-h-[48px] items-center justify-center rounded-xl bg-[#0f7540] px-4 font-bold text-white ring-1 ring-white/20 transition hover:bg-[#0c6335] focus:outline-none focus-visible:ring-2 focus-visible:ring-white">WhatsApp</a>
                    <a href="tel:{{ $contact['phone_e164'] }}" class="mt-3 flex min-h-[48px] items-center justify-center rounded-xl bg-accent-500 px-4 font-bold tabular-nums text-accent-950 transition hover:bg-accent-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Call {{ $contact['phone_display'] }}</a>
                    <a href="mailto:{{ $supportEmail }}" class="mt-4 block break-words text-center text-sm font-semibold text-white underline decoration-white/40 underline-offset-4 hover:decoration-white">{!! str_replace('@', '@<wbr>', e($supportEmail)) !!}</a>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-card ring-1 ring-gray-200">
                    <p class="font-display font-bold text-gray-900">Learn by watching or reading</p>
                    <ul class="mt-3 space-y-1 text-[15px]">
                        @foreach ([[route('pages.how-to-use') . '#video', 'Tutorial video in Hindi'], [route('pages.how-to-use'), 'How to use Apna Invoice'], [route('pages.manuals.handbook'), 'PDF handbook'], [route('pages.gst-calculator'), 'GST calculator']] as [$href, $label])
                            <li><a href="{{ $href }}" class="flex min-h-[44px] items-center justify-between gap-3 rounded-lg px-2 font-semibold text-brand-800 hover:bg-brand-50">{{ $label }}<svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></a></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </aside>
    </div>

    <x-signup-band class="mt-10" />
</x-layouts.marketing>
