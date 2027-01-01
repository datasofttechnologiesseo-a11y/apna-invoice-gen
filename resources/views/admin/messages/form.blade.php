@php
    $a = $message->audience ?? [];
    $field = 'w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-600 focus:ring-brand-600';
    $card = 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6';
    $start = [
        'channel' => old('channel', $message->channel), 'kind' => old('kind', $message->kind),
        'who' => old('who', $a['who'] ?? 'all'), 'group' => (string) old('group', $a['group'] ?? ''), 'state' => (string) old('state', $a['state'] ?? ''),
        'chosen' => $chosen, 'peopleUrl' => route('admin.messages.people'), 'countUrl' => route('admin.messages.count'),
        'body' => (string) old('body', $message->body),
    ];
@endphp
<x-layouts.admin :title="$message->exists ? 'Change message' : 'New message'" subtitle="Nothing is sent until you have seen it on the next page">
    <form method="POST" action="{{ $message->exists ? route('admin.messages.update', $message) : route('admin.messages.store') }}"
          x-data="messageForm(@js($start))" class="mx-auto grid max-w-5xl gap-5 lg:grid-cols-[minmax(0,1fr)_18rem] lg:items-start">
        @csrf
        @if ($message->exists) @method('PUT') @endif

        <div class="min-w-0 space-y-5">
            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800">
                    @foreach (array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            <fieldset class="{{ $card }}">
                <legend class="sr-only">How and what</legend>
                <p class="font-display font-bold text-gray-900">1. How and what</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach (['email' => ['Email', 'Goes out by itself, a few each minute.'], 'whatsapp' => ['WhatsApp', 'Opens each chat with the message typed in. You press send.']] as $value => [$label, $hint])
                        <label class="flex cursor-pointer gap-3 rounded-lg p-3 ring-1 ring-gray-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-600">
                            <input type="radio" name="channel" value="{{ $value }}" x-model="channel" @checked($start['channel'] === $value) class="mt-0.5 h-5 w-5 text-brand-700 focus:ring-brand-600">
                            <span class="text-sm"><span class="block font-semibold text-gray-900">{{ $label }}</span><span class="text-gray-600">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                    @foreach (['account' => ['About their account', 'A change in the service, a subscription, a problem. Goes to everyone you choose.'], 'offer' => ['Offer, news or tips', 'Only to users who agreed to get them. The rest are left out.']] as $value => [$label, $hint])
                        <label class="flex cursor-pointer gap-3 rounded-lg p-3 ring-1 ring-gray-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-600">
                            <input type="radio" name="kind" value="{{ $value }}" x-model="kind" @checked($start['kind'] === $value) class="mt-0.5 h-5 w-5 text-brand-700 focus:ring-brand-600">
                            <span class="text-sm"><span class="block font-semibold text-gray-900">{{ $label }}</span><span class="text-gray-600">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="{{ $card }}">
                <legend class="sr-only">Who gets it</legend>
                <p class="font-display font-bold text-gray-900">2. Who gets it</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach (['all' => 'Everyone', 'group' => 'A group', 'users' => 'Chosen users'] as $value => $label)
                        <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded-lg px-3 text-sm font-semibold text-gray-800 ring-1 ring-gray-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-600">
                            <input type="radio" name="who" value="{{ $value }}" x-model="who" @checked($start['who'] === $value) class="h-5 w-5 text-brand-700 focus:ring-brand-600">{{ $label }}
                        </label>
                    @endforeach
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2" x-show="who !== 'users'">
                    <div x-show="who === 'group'" x-cloak>
                        <label for="group" class="text-sm font-medium text-gray-700">Group</label>
                        <select id="group" name="group" x-model="group" class="{{ $field }} mt-1 min-h-[44px]">
                            <option value="">Choose a group</option>
                            @foreach (\App\Support\MessageAudience::GROUPS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="state" class="text-sm font-medium text-gray-700">State</label>
                        <select id="state" name="state" x-model="state" class="{{ $field }} mt-1 min-h-[44px]">
                            <option value="">All states</option>
                            @foreach ($states as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <p class="text-xs text-gray-600 sm:col-span-2">Account owners only. To write to a staff login, choose it by name.</p>
                </div>

                <div class="mt-4" x-show="who === 'users'" x-cloak>
                    <label for="find" class="text-sm font-medium text-gray-700">Find users</label>
                    <input id="find" type="search" x-model="search" @input.debounce.300ms="find()" @focus="people.length || find()" @keydown.enter.prevent="find()" autocomplete="off" placeholder="Name, email, mobile or business" class="{{ $field }} mt-1 min-h-[44px]">
                    <ul class="mt-2 max-h-72 divide-y divide-gray-100 overflow-y-auto rounded-lg ring-1 ring-gray-200" x-show="people.length">
                        <template x-for="p in people" :key="p.id">
                            <li>
                                <label class="flex min-h-[48px] cursor-pointer items-center gap-3 px-3 py-2 hover:bg-gray-50">
                                    <input type="checkbox" :checked="has(p.id)" @change="toggle(p)" class="h-5 w-5 shrink-0 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                                    <span class="min-w-0 text-sm"><span class="block break-words font-semibold text-gray-900" x-text="p.name + (p.business ? ', ' + p.business : '')"></span><span class="block break-all text-xs text-gray-600" x-text="[p.email, p.phone].filter(Boolean).join(' · ')"></span></span>
                                </label>
                            </li>
                        </template>
                    </ul>
                    <p class="mt-2 text-sm text-gray-600" x-show="searched && ! people.length">No user found.</p>
                    <div class="mt-3" x-show="chosen.length">
                        <p class="text-sm font-semibold text-gray-900"><span x-text="chosen.length"></span> chosen</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <template x-for="p in chosen" :key="p.id">
                                <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-brand-50 pl-3 text-sm text-brand-900 ring-1 ring-brand-200">
                                    <span class="truncate" x-text="p.name"></span>
                                    <button type="button" @click="toggle(p)" class="inline-flex h-10 w-9 items-center justify-center" :aria-label="'Remove ' + p.name">×</button>
                                    <input type="hidden" name="users[]" :value="p.id" :disabled="who !== 'users'">
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
            </fieldset>

            <fieldset class="{{ $card }}">
                <legend class="sr-only">The message</legend>
                <p class="font-display font-bold text-gray-900">3. The message</p>
                <div class="mt-3" x-show="channel === 'email'">
                    <label for="subject" class="text-sm font-medium text-gray-700">Subject</label>
                    <input id="subject" name="subject" :disabled="channel !== 'email'" value="{{ old('subject', $message->subject) }}" maxlength="120" class="{{ $field }} mt-1 min-h-[44px]">
                </div>
                <div class="mt-4">
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <label for="body" class="text-sm font-medium text-gray-700">Message</label>
                        <span class="flex gap-2">
                            @foreach (['{name}' => 'Add name', '{business}' => 'Add business'] as $code => $label)
                                <button type="button" @click="put(@js($code))" class="inline-flex min-h-[40px] items-center rounded-md bg-white px-3 text-xs font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">{{ $label }}</button>
                            @endforeach
                        </span>
                    </div>
                    <textarea id="body" name="body" x-ref="body" x-model="body" rows="9" class="{{ $field }} mt-1 leading-relaxed" placeholder="Hello {name},">{{ $start['body'] }}</textarea>
                    <p class="mt-1 text-xs text-gray-600"><span>{name} and {business} become each user's own.</span> <span class="tabular-nums" :class="body.length > limit && 'font-semibold text-danger-700'" x-text="body.length + ' of ' + limit + ' letters'"></span></p>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2" x-show="channel === 'email'">
                    <div>
                        <label for="button_label" class="text-sm font-medium text-gray-700">Button words, if you want a button</label>
                        <input id="button_label" name="button_label" :disabled="channel !== 'email'" value="{{ old('button_label', $message->button_label) }}" maxlength="40" placeholder="Open Apna Invoice" class="{{ $field }} mt-1 min-h-[44px]">
                    </div>
                    <div>
                        <label for="button_url" class="text-sm font-medium text-gray-700">What it opens</label>
                        <input id="button_url" name="button_url" :disabled="channel !== 'email'" type="url" value="{{ old('button_url', $message->button_url) }}" placeholder="https://apnainvoice.com/pricing" class="{{ $field }} mt-1 min-h-[44px]">
                    </div>
                </div>
            </fieldset>
        </div>

        <aside class="{{ $card }} lg:sticky lg:top-24" aria-live="polite">
            <p class="text-sm font-semibold text-gray-700">This reaches</p>
            <p class="mt-1 font-display text-4xl font-extrabold tabular-nums text-brand-800" x-text="counts ? counts.reached : '…'">…</p>
            <p class="text-sm text-gray-600" x-show="counts" x-text="counts && ('of ' + counts.chosen + ' chosen')"></p>
            <ul class="mt-3 space-y-1.5 text-sm text-gray-700">
                <li x-show="counts?.not_agreed" x-cloak><strong class="tabular-nums" x-text="counts?.not_agreed"></strong> have not agreed to offers</li>
                <li x-show="counts?.no_contact" x-cloak><strong class="tabular-nums" x-text="counts?.no_contact"></strong> have <span x-text="channel === 'email' ? 'an email that was never confirmed' : 'no mobile number'"></span></li>
            </ul>
            <button class="mt-5 min-h-[48px] w-full rounded-lg bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Save and look at it</button>
            <a href="{{ $message->exists ? route('admin.messages.show', $message) : route('admin.messages.index') }}" class="mt-2 flex min-h-[44px] items-center justify-center text-sm font-semibold text-gray-700 hover:underline">Cancel</a>
        </aside>
    </form>

    @push('scripts')
    <script>
        function messageForm(start) {
            return {
                ...start, search: '', people: [], searched: false, counts: null, turn: 0, seek: 0,
                get limit() { return this.channel === 'email' ? 5000 : 1000; },
                init() {
                    ['channel', 'kind', 'who', 'group', 'state', 'chosen'].forEach(k => this.$watch(k, () => this.count()));
                    this.count();
                },
                has(id) { return this.chosen.some(p => p.id === id); },
                toggle(p) { this.chosen = this.has(p.id) ? this.chosen.filter(c => c.id !== p.id) : [...this.chosen, p]; },
                put(code) {
                    const t = this.$refs.body, at = t.selectionStart ?? this.body.length;
                    this.body = this.body.slice(0, at) + code + this.body.slice(t.selectionEnd ?? at);
                    this.$nextTick(() => { t.focus(); t.setSelectionRange(at + code.length, at + code.length); });
                },
                async find() {
                    const turn = ++this.seek;
                    const r = await fetch(this.peopleUrl + '?search=' + encodeURIComponent(this.search), { headers: { Accept: 'application/json' } }).catch(() => null);
                    if (turn !== this.seek || ! r?.ok) return;
                    this.people = await r.json(); this.searched = true;
                },
                async count() {
                    const turn = ++this.turn, none = { chosen: 0, reached: 0, no_contact: 0, not_agreed: 0 };
                    if ((this.who === 'group' && ! this.group) || (this.who === 'users' && ! this.chosen.length)) { this.counts = none; return; }
                    this.counts = null; // never an old number while the new one is on its way
                    const r = await fetch(this.countUrl, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ channel: this.channel, kind: this.kind, who: this.who, group: this.group || null, state: this.state || null, users: this.who === 'users' ? this.chosen.map(p => p.id) : null }),
                    }).catch(() => null);
                    if (turn === this.turn) this.counts = r?.ok ? await r.json() : null;
                },
            };
        }
    </script>
    @endpush
</x-layouts.admin>
