@props(['action', 'placeholder', 'noun', 'value' => '', 'shortPlaceholder' => 'Search', 'tight' => false])
{{--
    The top search: one box for everything. Typing shows the pages and actions
    that match ("gstr", "bank", "add customer", "kaise bill banaye") and the
    invoices, customers, quotations, items, vendors and purchase invoices that
    match. Spelling need not be exact (resources/js/search.js). Enter on a highlighted result goes there; Enter with nothing
    highlighted searches the list you are on, as before. "/" focuses it.
--}}
<form method="GET" action="{{ $action }}" @class(['flex-1 max-w-md', 'max-sm:flex-none max-sm:w-10 max-sm:focus-within:absolute max-sm:focus-within:inset-x-3 max-sm:focus-within:z-10 max-sm:focus-within:w-auto max-sm:focus-within:max-w-none' => $tight]) role="search" data-tour="search"
      x-data="commandSearch(@js(\App\Support\AppDestinations::forCurrentUser()), @js(route('search.suggest')))"
      @click.outside="open = false" @keydown.escape.window="open = false">
    <label for="global-search" class="sr-only">Search {{ $noun }}, pages and actions</label>
    <div class="relative">
        <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/></svg>
        <input id="global-search" name="search" type="search" x-ref="globalSearch" autocomplete="off" value="{{ $value }}"
               x-model="q" @input="search()" @focus="open = true" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               @keydown.enter="go($event)"
               placeholder="{{ $placeholder }}" aria-label="Search {{ $noun }}, pages and actions"
               x-init="const mq = window.matchMedia('(max-width: 639px)'); const set = () => $el.placeholder = mq.matches ? @js($shortPlaceholder) : @js($placeholder); set(); mq.addEventListener && mq.addEventListener('change', set);"
               role="combobox" aria-autocomplete="list" aria-controls="global-search-results" :aria-expanded="(open && flat.length > 0).toString()"
               :aria-activedescendant="active >= 0 ? 'gs-opt-' + active : null"
               class="{{ $tight ? 'max-sm:[form:not(:focus-within)_&]:pr-0 max-sm:[form:not(:focus-within)_&]:text-transparent max-sm:[form:not(:focus-within)_&]:placeholder-transparent ' : '' }}w-full h-10 sm:h-9 pl-8 pr-3 sm:pr-10 text-base sm:text-sm rounded-md border-gray-300 bg-gray-50 focus:bg-white focus:border-brand-500 focus:ring-brand-500/30">
        <kbd class="hidden sm:block absolute right-2 top-1/2 -translate-y-1/2 text-xs font-mono text-gray-500 border border-gray-300 rounded px-1">/</kbd>

        {{-- On a phone the results use the full width of the screen. --}}
        <div x-show="open && (flat.length > 0 || q.trim() !== '')" x-cloak x-transition.opacity.duration.100ms
             class="fixed inset-x-2 top-[3.25rem] sm:absolute sm:inset-x-auto sm:left-0 sm:top-full sm:mt-1.5 sm:w-[30rem] max-h-[70vh] overflow-y-auto rounded-lg bg-white shadow-xl ring-1 ring-gray-200 py-1.5 z-50">
            <div id="global-search-results" role="listbox" aria-label="Search results">
                <template x-for="section in sections" :key="section.label">
                    <div class="py-1" role="group" :aria-label="section.label">
                        <div class="px-3 pt-1 pb-1 text-xs font-semibold text-gray-600" x-text="section.label"></div>
                        <template x-for="item in section.items" :key="item.key">
                            <a :href="item.url" :id="'gs-opt-' + item.index" role="option" :aria-selected="(active === item.index).toString()"
                               @mouseenter="active = item.index" @click="open = false"
                               :class="active === item.index ? 'bg-brand-50' : ''"
                               class="flex min-h-[44px] items-center gap-3 px-3 py-2 text-sm text-gray-800 hover:bg-brand-50">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-brand-50 text-brand-700" aria-hidden="true">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" :d="icons[item.kind] || icons.page"/></svg>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium truncate" x-text="item.title"></span>
                                    <span x-show="item.subtitle" class="block text-xs text-gray-600 truncate" x-text="item.subtitle"></span>
                                </span>
                                <span x-show="item.meta" class="shrink-0 text-xs font-mono text-gray-700" x-text="item.meta"></span>
                            </a>
                        </template>
                    </div>
                </template>
            </div>
            <p class="px-3 py-3 text-sm text-gray-600" x-show="q.trim() !== '' && loading && !flat.length">Searching…</p>
            <div class="px-3 py-3 text-sm text-gray-700" x-show="q.trim() !== '' && !loading && !flat.length">
                <p class="font-semibold text-gray-900">Nothing found for “<span x-text="q.trim()"></span>”</p>
                <p class="mt-0.5">Try part of a name, a bill number, an amount, or a word like stock or GSTR-1. <a href="{{ route('help') }}" class="font-semibold text-brand-700 underline">Open help</a></p>
            </div>
            <button type="submit" class="mt-1 flex min-h-[40px] w-full items-center border-t border-gray-100 px-3 pt-1.5 text-left text-xs text-gray-600 hover:text-brand-700" x-show="q.trim() !== '' && flat.length">
                <span>Search the {{ $noun }} list for “<span x-text="q.trim()"></span>”</span>
            </button>
        </div>
    </div>
</form>

@once
    <script>
        // Global search: pages and actions matched here, records from /search/suggest.
        function commandSearch(destinations, suggestUrl) {
            return {
                q: '', open: false, active: -1, remote: [], timer: null, loading: false,
                icons: {
                    page: 'M9 12h6m-6 4h6M7 3h7l5 5v11a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z',
                    new: 'M12 5v14m-7-7h14',
                    help: 'M9.2 9a3 3 0 115 2.2c-1 .8-2.2 1.3-2.2 2.8m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
                    settings: 'M4 7h10m4 0h2M4 17h2m4 0h10M16 5v4M8 15v4',
                    customer: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0',
                    item: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
                    vendor: 'M3 9l1.5-5h15L21 9M4 9v11h16V9M3 9h18M9 20v-6h6v6',
                },
                get sections() {
                    const q = this.q.trim().toLowerCase();
                    const out = [];
                    let index = 0;
                    const add = (label, items) => {
                        if (!items.length) return;
                        out.push({label, items: items.map(it => ({...it, index: index++, key: label + it.url}))});
                    };
                    if (q === '') {
                        add('Often used', destinations.filter(d => d.quick).map(d => ({title: d.label, subtitle: d.group, url: d.url, kind: d.kind})));
                        return out;
                    }
                    const matches = window.smartSearch(destinations, q, 7).map(d => ({title: d.label, subtitle: d.group, url: d.url, kind: d.kind}));
                    // A question reads best with its answer first; a name or a number with the records first.
                    const records = this.remote.flatMap(g => g.items).length > 0 && (/\d/.test(q) || !matches.length);
                    if (!records) add('Pages and actions', matches);
                    this.remote.forEach(g => add(g.label, g.items.map(it => ({title: it.title, subtitle: it.subtitle, meta: it.meta, url: it.url, kind: it.type}))));
                    if (records) add('Pages and actions', matches);
                    return out;
                },
                get flat() { return this.sections.flatMap(s => s.items); },
                search() {
                    this.open = true;
                    this.active = -1;
                    clearTimeout(this.timer);
                    const q = this.q.trim();
                    if (q.length < 2) { this.remote = []; this.loading = false; return; }
                    this.loading = true;
                    this.timer = setTimeout(() => {
                        fetch(suggestUrl + '?scope=all&q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
                            .then(r => r.ok ? r.json() : {groups: []})
                            .then(data => { if (this.q.trim() === q) this.remote = data.groups || []; })
                            .catch(() => { if (this.q.trim() === q) this.remote = []; })
                            .finally(() => { if (this.q.trim() === q) this.loading = false; });
                    }, 180);
                },
                move(step) {
                    if (!this.open) { this.open = true; }
                    const n = this.flat.length;
                    if (!n) return;
                    this.active = (this.active + step + n) % n;
                    document.getElementById('gs-opt-' + this.active)?.scrollIntoView({block: 'nearest'});
                },
                go(event) {
                    const item = this.flat[this.active];
                    if (this.open && item) {
                        event.preventDefault();
                        window.location = item.url;
                    }
                },
            };
        }
    </script>
@endonce
