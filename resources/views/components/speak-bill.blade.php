{{--
    "Speak the bill": a button and its dialog.

    The user says one sentence ("Sold 3 computers to Dheeraj Raj Singh for
    230000 rupees with GST 18%"). The browser turns the speech into text, the
    server reads the text into customer, items, price and GST, and the new
    invoice form opens filled in. Nothing is saved until that form is saved.

    Listening is the browser's own speech recognition (Chrome, Edge, Safari).
    Where the browser cannot listen, the same box takes a typed sentence.

    Props:
      - kind:     invoice, quotation, purchase or cash_memo: which form opens
      - doc-word: what a quotation is called on its form (quotation, estimate, delivery challan)
      - open:     open the dialog as soon as the page loads (?speak=1)
      - label:    the button's text
--}}
@props(['open' => false, 'label' => null, 'kind' => 'invoice', 'docWord' => null])
@php
    $kind = in_array($kind, \App\Services\SpokenBill::KINDS, true) ? $kind : 'invoice';
    $doc = match ($kind) {
        'quotation' => $docWord ?: 'quotation',
        'purchase' => 'purchase',
        'cash_memo' => 'cash memo',
        default => 'bill',
    };
    $copy = match ($kind) {
        'purchase' => [
            'title' => 'Speak the purchase',
            'hint' => 'Say who you bought from, what, how many and the price.',
            'example' => 'Bought 50 PVC pipes from Pune Pipes at 320 each plus 18% GST',
            'party' => 'Supplier',
            'make' => 'Make the purchase invoice',
            'opening' => 'Opening the purchase invoice…',
        ],
        'cash_memo' => [
            'title' => 'Speak the cash memo',
            'hint' => 'Say who you paid, what you bought, how many and the price.',
            'example' => 'Bought 10 kg cement bags from Ganesh Hardware for 3500 rupees',
            'party' => 'Seller',
            'make' => 'Make the cash memo',
            'opening' => 'Opening the cash memo…',
        ],
        'quotation' => [
            'title' => 'Speak the ' . $doc,
            'hint' => 'Say who it is for, what, how many and the price.',
            'example' => ucfirst($doc) . ' for Patil Constructions, 20 LED panels at 1450 each with 18% GST',
            'party' => 'Customer',
            'make' => 'Make the ' . $doc,
            'opening' => 'Opening the ' . $doc . '…',
        ],
        default => [
            'title' => 'Speak the bill',
            'hint' => 'Say who bought, what, how many and the price.',
            'example' => 'Sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%',
            'party' => 'Customer',
            'make' => 'Make the bill',
            'opening' => 'Opening the bill…',
        ],
    };
    $label ??= $copy['title'];
@endphp

<div x-data="speakBill({ url: @js(route('invoices.spoken')), kind: @js($kind), opening: @js($copy['opening']), autoOpen: @js((bool) $open) })" @open-speak-bill.window="show()" class="inline-flex">
    <button type="button" @click="show()"
            {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 min-h-[40px] px-3 text-sm font-semibold text-brand-700 hover:text-brand-800 bg-brand-50 hover:bg-brand-100 ring-1 ring-inset ring-brand-200 rounded-md transition']) }}>
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z"/></svg>
        {{ $label }}
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak data-speak-bill
             @keydown.escape.window="open && close()"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4">
            <div x-show="open" x-transition.opacity @click="close()" class="fixed inset-0 bg-gray-900/60"></div>

            <div x-show="open" x-transition
                 role="dialog" aria-modal="true" aria-labelledby="speak-bill-title"
                 class="relative w-full sm:max-w-lg bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-gray-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-start justify-between gap-3">
                    <div>
                        <h3 id="speak-bill-title" class="font-display font-bold text-gray-900">{{ $copy['title'] }}</h3>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $copy['hint'] }}</p>
                    </div>
                    <button type="button" @click="close()" aria-label="Close" class="-mr-1.5 -mt-1 inline-flex items-center justify-center w-10 h-10 rounded-full text-gray-500 hover:bg-gray-100">
                        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="send()" class="px-5 py-4 space-y-4 max-h-[80vh] overflow-y-auto">
                    <div x-show="canListen" class="flex flex-col items-center gap-2">
                        <button type="button" @click="toggle()" :disabled="busy"
                                :aria-pressed="listening ? 'true' : 'false'"
                                :aria-label="listening ? 'Stop listening' : 'Start listening'"
                                class="relative inline-flex items-center justify-center w-20 h-20 rounded-full text-white shadow-md transition disabled:opacity-60"
                                :class="listening ? 'bg-danger-600 hover:bg-danger-700' : 'bg-brand-700 hover:bg-brand-800'">
                            <span x-show="listening" x-cloak class="absolute inset-0 rounded-full bg-danger-500 opacity-40 animate-ping" aria-hidden="true"></span>
                            <svg class="relative w-9 h-9" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z"/></svg>
                        </button>
                        <p class="text-sm font-medium text-gray-800 text-center" role="status" aria-live="polite" x-text="status()"></p>
                    </div>
                    <p x-show="! canListen" x-cloak class="p-3 text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg">
                        This browser cannot listen. Type the sentence below, or open this page in Chrome, Edge or Safari.
                    </p>

                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <label for="speak-bill-text" class="block text-sm font-medium text-gray-700" x-text="canListen ? 'What was heard' : 'The sentence'"></label>
                            <button type="button" x-show="text" x-cloak @click="clear()" class="text-xs font-semibold text-brand-700 hover:text-brand-800 underline underline-offset-2 min-h-[32px]">Clear</button>
                        </div>
                        <textarea id="speak-bill-text" x-ref="box" x-model="text" @input="typed()" rows="3" maxlength="{{ \App\Services\SpokenBill::MAX_LENGTH }}"
                                  placeholder="{{ $copy['example'] }}"
                                  class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-base sm:text-sm focus:border-brand-600 focus:ring-brand-600"
                                  :aria-invalid="error ? 'true' : 'false'" aria-describedby="speak-bill-hint"></textarea>
                        <p id="speak-bill-hint" class="mt-1 text-xs text-gray-500">English, or Hindi in English letters. You can correct the words here.</p>
                    </div>

                    {{-- What the sentence was understood as, before the bill opens. --}}
                    <div x-show="reading" x-cloak data-speak-bill-reading class="p-3 bg-brand-50 border border-brand-200 rounded-lg text-sm text-gray-800">
                        <div class="font-semibold text-gray-900">Understood</div>
                        <dl class="mt-1.5 space-y-1">
                            <div class="flex gap-2">
                                <dt class="w-20 shrink-0 text-gray-500">{{ $copy['party'] }}</dt>
                                <dd class="min-w-0 break-words">
                                    <span x-text="reading?.customer || 'Not heard'" :class="reading?.customer ? '' : 'text-accent-800 font-medium'"></span><span x-show="reading?.customer_is_new" class="text-gray-500">, new {{ strtolower($copy['party']) }}</span>
                                </dd>
                            </div>
                            <div class="flex gap-2">
                                <dt class="w-20 shrink-0 text-gray-500">Items</dt>
                                <dd class="min-w-0 break-words">
                                    <template x-for="line in (reading?.lines || [])" :key="line"><div x-text="line"></div></template>
                                </dd>
                            </div>
                            <div class="flex gap-2" x-show="reading?.gst">
                                <dt class="w-20 shrink-0 text-gray-500">GST</dt>
                                <dd x-text="reading?.gst"></dd>
                            </div>
                        </dl>
                        <p x-show="reading && ! reading.complete" class="mt-2 text-accent-900">
                            Not heard: <span x-text="(reading?.missing || []).join(' and ')"></span>.
                            <span x-show="canListen">Tap the microphone and say it, or make the {{ $doc }} and fill it in there.</span>
                            <span x-show="! canListen">Add it to the sentence, or make the {{ $doc }} and fill it in there.</span>
                        </p>
                    </div>

                    <p x-show="error" x-cloak x-text="error" role="alert" class="p-3 text-sm text-danger-800 bg-danger-50 border border-danger-200 rounded-lg"></p>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                        <button type="button" x-show="waiting" x-cloak @click="hold()" class="min-h-[40px] px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100 rounded-lg transition">Wait</button>
                        <button type="button" x-show="! waiting" @click="close()" class="min-h-[40px] px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100 rounded-lg transition">Cancel</button>
                        <button type="submit" :disabled="busy || listening || ! text.trim()"
                                class="inline-flex items-center gap-2 min-h-[40px] px-4 py-2 bg-brand-700 hover:bg-brand-800 disabled:opacity-60 text-white text-sm font-semibold rounded-lg shadow-sm transition">
                            <span x-text="busy ? 'Reading…' : @js($copy['make'])"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

@once
    @push('scripts')
        <script>
            function speakBill(config) {
                const max = {{ \App\Services\SpokenBill::MAX_LENGTH }};
                const heardWrong = {
                    'not-allowed': 'The microphone is blocked for this site. Allow it in the browser, or type the sentence.',
                    'service-not-allowed': 'The microphone is blocked for this site. Allow it in the browser, or type the sentence.',
                    'audio-capture': 'No microphone was found. Type the sentence instead.',
                    'network': 'This browser could not reach its listening service. Type the sentence, or use Chrome.',
                    'no-speech': 'Nothing was heard. Tap the microphone and speak again.',
                    'language-not-supported': 'This browser cannot listen in Indian English. Type the sentence instead.',
                };
                const tidy = (said) => said.replace(/\s+/g, ' ').trim();

                return {
                    open: false,
                    text: '',
                    listening: false,
                    busy: false,
                    waiting: false,     // the sentence was understood in full: the bill opens in a moment
                    error: '',
                    canListen: false,
                    reading: null,      // what the server understood: { customer, lines, gst, missing, complete, url, text }
                    fresh: true,        // the next thing said replaces the box; otherwise it is added to it
                    _rec: null,
                    _timer: null,
                    _quiet: null,

                    init() {
                        this.canListen = !! (window.SpeechRecognition || window.webkitSpeechRecognition);
                        if (config.autoOpen) this.$nextTick(() => this.show());
                    },
                    show() {
                        this.open = true;
                        this.error = '';
                        // A phone keyboard would cover the microphone, so the box takes focus only where typing is the way in.
                        if (! this.canListen) this.$nextTick(() => this.$refs.box?.focus());
                    },
                    close() {
                        this.hold();
                        this.stop();
                        this.open = false;
                    },
                    status() {
                        if (this.busy) return 'Reading what you said…';
                        if (this.listening) return 'Listening. Tap when you are done.';
                        if (this.waiting) return config.opening || 'Opening the bill…';
                        if (this.reading && ! this.reading.complete) return 'Tap and say what is missing';
                        return 'Tap and speak';
                    },
                    toggle() {
                        this.listening ? this.stop() : this.listen();
                    },
                    // Stops the bill opening on its own.
                    hold() {
                        clearTimeout(this._timer);
                        this.waiting = false;
                    },
                    typed() {
                        this.hold();
                        this.reading = null;
                        this.error = '';
                        this.fresh = ! this.text.trim();
                    },
                    clear() {
                        this.hold();
                        this.text = '';
                        this.reading = null;
                        this.error = '';
                        this.fresh = true;
                    },
                    stop() {
                        clearTimeout(this._quiet);
                        try { this._rec?.stop(); } catch (e) {}
                    },
                    listen() {
                        const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
                        if (! Recognition || this.busy) return;
                        this.hold();
                        this.error = '';
                        // After a sentence that was understood, what is said next is added to it ("to Dheeraj Raj Singh").
                        const base = ! this.fresh && this.text.trim() ? this.text.trim() + ' ' : '';
                        const rec = new Recognition();
                        rec.lang = 'en-IN';
                        rec.interimResults = true;
                        // Keeps listening through a pause. Android Chrome repeats words in this mode, so there it takes one sentence at a time.
                        rec.continuous = ! /Android/i.test(navigator.userAgent);
                        rec.maxAlternatives = 3;
                        let heard = false;
                        let guesses = [];
                        rec.onresult = (e) => {
                            const said = [[], [], []];
                            for (let i = 0; i < e.results.length; i++) {
                                for (let k = 0; k < 3; k++) said[k].push((e.results[i][k] || e.results[i][0]).transcript);
                            }
                            const first = tidy(said[0].join(' '));
                            if (first) {
                                heard = true;
                                this.reading = null;
                                this.text = (base + first).slice(0, max);
                                guesses = said.slice(1).map((g) => (base + tidy(g.join(' '))).slice(0, max)).filter((g) => g !== this.text);
                            }
                            // Two and a half quiet seconds end the sentence.
                            clearTimeout(this._quiet);
                            this._quiet = setTimeout(() => this.stop(), 2500);
                        };
                        rec.onerror = (e) => {
                            if (e.error === 'aborted') return;
                            if (e.error === 'no-speech' && heard) return;
                            this.error = heardWrong[e.error] || 'Listening stopped. Tap the microphone and try again, or type the sentence.';
                        };
                        rec.onend = () => {
                            clearTimeout(this._quiet);
                            this.listening = false;
                            this._rec = null;
                            if (! this.open) return;
                            if (heard && ! this.error) this.check(guesses);
                            else if (! heard && ! this.error) this.error = heardWrong['no-speech'];
                        };
                        try {
                            rec.start();
                            this._rec = rec;
                            this.listening = true;
                            this._quiet = setTimeout(() => this.stop(), 9000);
                        } catch (e) {
                            this.error = 'Listening could not start. Type the sentence instead.';
                        }
                    },
                    // Ask the server what the sentence means. Returns the reading, or null with the reason in `error`.
                    async read(alternatives = []) {
                        const text = this.text.trim();
                        if (! text || this.busy) return null;
                        this.busy = true;
                        this.error = '';
                        let reading = null;
                        try {
                            const res = await fetch(config.url, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                },
                                body: JSON.stringify({ text, alternatives, kind: config.kind || 'invoice' }),
                            });
                            const data = await res.json().catch(() => ({}));
                            if (res.ok && data.url) {
                                this.text = data.heard;
                                reading = { ...data.summary, url: data.url, text: data.heard };
                            } else {
                                this.error = res.status === 422 ? (data.message || 'That did not sound like a bill. Say what was sold, how many and the price.')
                                    : res.status === 419 ? 'This page has been open too long. Reload it and try again.'
                                    : res.status === 429 ? 'Too many tries. Wait a minute and try again.'
                                    : 'The bill could not be made. Try again.';
                            }
                        } catch (e) {
                            this.error = 'No connection. Check the internet and try again.';
                        }
                        this.busy = false;
                        this.reading = reading;
                        // A sentence that made no sense is replaced by the next one; one that did is added to.
                        this.fresh = ! reading;
                        return reading;
                    },
                    // After speaking: show what was understood. The bill opens on its own only when nothing is missing.
                    async check(guesses) {
                        const reading = await this.read(guesses);
                        if (reading && reading.complete && this.open) {
                            this.waiting = true;
                            this._timer = setTimeout(() => this.go(), 2000);
                        }
                    },
                    // The "Make the bill" button.
                    async send() {
                        this.hold();
                        if (this.listening) return;
                        if (! this.reading || this.reading.text !== this.text.trim()) await this.read();
                        this.go();
                    },
                    go() {
                        this.waiting = false;
                        if (this.reading?.url) {
                            this.busy = true;
                            window.location.assign(this.reading.url);
                        }
                    },
                };
            }
        </script>
    @endpush
@endonce
