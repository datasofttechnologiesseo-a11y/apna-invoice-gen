@props(['id' => 'site-search', 'q' => ''])
{{--
    The website search box with its results under it: used in the header's
    search panel and on /search. Without JavaScript the form still opens
    /search, which lists every page.
--}}
<form method="GET" action="{{ route('pages.search') }}" role="search"
      x-data="siteSearch(@js(route('pages.search.index', [], false)), @js($q))" x-init="q && load()" @site-search-open.window="load()" @submit.prevent="go()">
    <label for="{{ $id }}" class="sr-only">Search features, guides and questions</label>
    <div class="relative">
        <svg class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
        <input id="{{ $id }}" name="q" type="search" autocomplete="off" enterkeyhint="search" x-model="q" value="{{ $q }}" data-first-focus
               @focus="load()" @input="active = -1; load()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-results" :aria-expanded="(results.length > 0).toString()"
               :aria-activedescendant="active >= 0 ? '{{ $id }}-' + active : null"
               placeholder="Try e-way bill or price"
               class="block h-14 w-full rounded-xl border-gray-300 pl-12 pr-4 text-base text-gray-900 shadow-sm placeholder:text-gray-500 focus:border-brand-600 focus:ring-brand-600 sm:text-lg">
    </div>

    <p class="sr-only" role="status" x-text="asked && entries.length ? results.length + ' results' : ''"></p>
    <p x-show="loading" x-cloak class="px-1 pt-4 text-sm text-gray-600">Loading…</p>
    <p x-show="failed" x-cloak class="px-1 pt-4 text-sm text-gray-700">The search could not load. Check your internet and <button type="button" @click="load()" class="font-semibold text-brand-700 underline">try again</button>.</p>
    <p x-show="!asked && results.length" x-cloak class="px-1 pt-4 text-sm font-semibold text-gray-600">Often searched</p>

    <ul id="{{ $id }}-results" role="listbox" aria-label="Search results" x-show="results.length" x-cloak class="mt-2 space-y-0.5">
        <template x-for="(r, i) in results" :key="r.url + r.label">
            <li role="presentation">
                <a :href="r.url" :id="'{{ $id }}-' + i" role="option" :aria-selected="(active === i).toString()"
                   :class="active === i ? 'bg-brand-50' : ''"
                   class="flex min-h-[52px] items-center gap-4 rounded-lg px-3 py-2 hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold leading-snug text-gray-900" x-text="r.label"></span>
                        <span class="line-clamp-2 text-sm leading-snug text-gray-600" x-show="r.hint" x-text="r.hint"></span>
                    </span>
                    <span class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700" x-text="r.group"></span>
                </a>
            </li>
        </template>
    </ul>

    <div x-show="asked && entries.length && !results.length" x-cloak class="px-1 pt-5 text-gray-700">
        <p class="font-semibold text-gray-900">Nothing found for “<span x-text="q.trim()"></span>”</p>
        <p class="mt-1 text-sm">Try a shorter word, such as stock, GSTR-1 or price. Or <a href="{{ config('seo.contact.whatsapp_url') }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 underline">ask us on WhatsApp</a>.</p>
    </div>
</form>
