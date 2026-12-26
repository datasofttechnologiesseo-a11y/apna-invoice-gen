{{--
    Working without internet: a line saying the page is a kept copy, a line
    with what is waiting to be sent, and the list of it. Filled by
    resources/js/offline.js; nothing here shows while all is sent.
--}}
<div x-data class="print:hidden">
    <template x-if="$store.offline.copyAt">
        <div role="status" class="bg-gray-900 px-4 py-2 text-sm text-white flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="font-semibold">No internet.</span>
            <span x-text="'This page is as it was ' + $store.offline.when($store.offline.copyAt) + '. You can keep billing.'"></span>
        </div>
    </template>
    <template x-if="$store.offline.entries.length">
        <div role="status" class="border-b border-accent-200 bg-accent-50 px-4 py-2 text-sm text-accent-900 flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="font-semibold" x-text="$store.offline.summary()"></span>
            <button type="button" @click="$store.offline.open = true" class="min-h-[32px] font-semibold underline underline-offset-2">See them</button>
        </div>
    </template>

    <template x-if="$store.offline.drafts.length">
        <div role="status" class="border-b border-accent-200 bg-accent-50 px-4 py-2 text-sm text-accent-900">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="font-semibold" x-text="$store.offline.drafts.length + ($store.offline.drafts.length === 1 ? ' invoice was' : ' invoices were') + ' saved as a draft and not issued.'"></span>
                <a href="{{ route('invoices.index', ['status' => 'draft'], false) }}" class="min-h-[32px] inline-flex items-center font-semibold underline underline-offset-2">See drafts</a>
                <button type="button" @click="$store.offline.keepDrafts([])" class="min-h-[32px] font-semibold underline underline-offset-2">Hide this</button>
            </div>
            <p x-text="[...new Set($store.offline.drafts.map((d) => d.why))].slice(0, 2).join(' ')"></p>
        </div>
    </template>
    <template x-if="$store.offline.elsewhere">
        <div role="status" class="bg-gray-100 px-4 py-2 text-sm text-gray-800" x-text="$store.offline.elsewhere + ($store.offline.elsewhere === 1 ? ' entry' : ' entries') + ' on this device wait under another business or sign-in. Open that one to send them.'"></div>
    </template>

    <template x-teleport="body">
        <div x-show="$store.offline.open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" @keydown.escape.window="$store.offline.open = false">
            <div class="fixed inset-0 bg-gray-900/60" @click="$store.offline.open = false"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="offline-title" class="relative flex max-h-[85vh] w-full max-w-lg flex-col rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h2 id="offline-title" class="font-display text-lg font-bold text-gray-900" x-text="$store.offline.saved ? 'Saved on this device' : 'Waiting to be sent'"></h2>
                    <p class="mt-0.5 text-sm text-gray-600">Sent by itself when the internet is back and Apna Invoice is open. An invoice gets its number then.</p>
                </div>
                <ul class="flex-1 divide-y divide-gray-100 overflow-y-auto px-5">
                    <template x-for="e in $store.offline.entries" :key="e.id">
                        <li class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-gray-900" x-text="e.label + (e.party ? ' · ' + e.party : '')"></p>
                                    <p class="text-xs text-gray-600" x-text="$store.offline.when(e.at) + (e.issue ? ' · to be issued' : '')"></p>
                                </div>
                                <span class="text-sm font-semibold tabular-nums text-gray-900" x-text="e.amount || ''"></span>
                            </div>
                            <p x-show="e.error" class="mt-1 text-sm text-danger-700" x-text="e.error"></p>
                            <div class="mt-2 flex flex-wrap gap-2 text-sm">
                                <button type="button" x-show="e.slip" @click="$store.offline.print(e)" class="h-9 rounded-md bg-white px-3 font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">Print estimate</button>
                                <button type="button" x-show="e.error && e.page" @click="$store.offline.fix(e)" class="h-9 rounded-md bg-brand-700 px-3 font-semibold text-white hover:bg-brand-800">Open and correct</button>
                                <button type="button" x-show="e.error" @click="$store.offline.retry(e)" class="h-9 rounded-md bg-white px-3 font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">Send again</button>
                                <button type="button" @click="$store.offline.remove(e)" class="h-9 rounded-md px-3 font-semibold text-danger-700 hover:bg-danger-50">Delete</button>
                            </div>
                        </li>
                    </template>
                    <li x-show="! $store.offline.entries.length" class="py-6 text-center text-sm text-gray-600">Everything has been sent.</li>
                </ul>
                <div class="flex justify-end gap-2 border-t border-gray-100 px-5 py-3">
                    <a x-show="$store.offline.saved" :href="$store.offline.saved || '#'" class="inline-flex h-10 items-center rounded-md bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Make another</a>
                    <button type="button" data-first-focus @click="$store.offline.close()" class="h-10 rounded-md bg-white px-4 text-sm font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">Close</button>
                </div>
            </div>
        </div>
    </template>
</div>
