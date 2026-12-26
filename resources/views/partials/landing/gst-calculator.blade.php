{{--
    The GST calculator, first thing on the home page. A tool with a name of
    its own (GST Calculator by Apna Invoice): search engines read it from
    BrandSchema::calculator(), the same node /gst-calculator carries. Works
    without an account. Kept short, so the headline and the sign-up form
    still show on the first screen of a laptop.
--}}
@php
    $calcSeg = 'min-h-[44px] rounded-md px-1 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300';
    $calcOn = 'bg-white text-brand-900 shadow-sm';
    $calcOff = 'text-white hover:bg-white/10';
@endphp
<section id="gst-calculator-tool" aria-labelledby="gst-calculator" class="scroll-mt-20 bg-brand-900 text-white"
         x-data="{
            amount: 10000, rate: 18, scope: 'intra', mode: 'exclusive',
            get base() {
                const a = Math.max(0, parseFloat(this.amount) || 0);
                return this.mode === 'inclusive' && this.rate > 0 ? a / (1 + this.rate / 100) : a;
            },
            get tax() { return this.base * (this.rate / 100); },
            get total() { return this.base + this.tax; },
            get halfRate() { return this.rate / 2; },
            fmt(n) { const v = Math.round((parseFloat(n) || 0) * 100) / 100; return v.toLocaleString('en-IN', Number.isInteger(v) ? { maximumFractionDigits: 0 } : { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            get whatsappLink() {
                const lines = [
                    '*GST Calculation*',
                    `Taxable value: ₹${this.fmt(this.base)}`,
                    ...(this.scope === 'intra'
                        ? [`CGST ${this.halfRate}%: ₹${this.fmt(this.tax / 2)}`, `SGST ${this.halfRate}%: ₹${this.fmt(this.tax / 2)}`]
                        : [`IGST ${this.rate}%: ₹${this.fmt(this.tax)}`]),
                    `*Total: ₹${this.fmt(this.total)}*`, '',
                ];
                {{-- The full calculator opens with these same figures. --}}
                const p = new URLSearchParams({
                    amount: this.amount, rate: this.rate, mode: this.mode, supply: this.scope,
                    utm_source: 'whatsapp', utm_medium: 'share', utm_campaign: 'gst_calculator',
                });
                lines.push(`{{ url('/gst-calculator') }}?${p.toString()}`);
                return 'https://wa.me/?text=' + encodeURIComponent(lines.join('\n'));
            },
         }">
    <div class="mx-auto grid max-w-6xl gap-x-8 gap-y-4 px-4 py-5 sm:px-6 lg:grid-cols-12 lg:items-center lg:px-8">
        <div class="flex items-center gap-3 lg:col-span-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent-400 text-accent-950" aria-hidden="true">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2zm1.5 4h7M8.5 12h.01M12 12h.01M15.5 12h.01M8.5 16.5h.01M12 16.5h.01M15.5 16.5h.01"/></svg>
            </span>
            <div>
                <h2 id="gst-calculator" class="font-display text-xl font-extrabold leading-tight">GST Calculator</h2>
                <p class="text-sm text-brand-100">by Apna Invoice. No login needed.</p>
            </div>
        </div>

        <div class="grid grid-cols-[2fr_3fr] gap-2.5 sm:grid-cols-2 lg:col-span-5">
            <div class="relative">
                <label for="gst-amount" class="sr-only">Amount in rupees</label>
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 font-semibold text-gray-500" aria-hidden="true">₹</span>
                <input id="gst-amount" type="number" min="0" step="any" inputmode="decimal" x-model.number="amount" value="10000" placeholder="Amount"
                       class="block h-[52px] w-full rounded-lg border-0 pl-8 pr-2 text-lg font-semibold tabular-nums text-gray-900 focus:ring-4 focus:ring-accent-300">
            </div>
            <div class="grid grid-cols-4 gap-1 rounded-lg bg-black/25 p-1" role="group" aria-label="GST rate">
                @foreach ([5, 18, 40, 0] as $r)
                    <button type="button" @click="rate = {{ $r }}" :aria-pressed="(rate === {{ $r }}).toString()"
                            :class="rate === {{ $r }} ? '{{ $calcOn }}' : '{{ $calcOff }}'" class="{{ $calcSeg }} tabular-nums">{{ $r }}%</button>
                @endforeach
            </div>
            @foreach ([
                ['Amount is', 'mode', [['exclusive', 'Add GST'], ['inclusive', 'Remove GST']]],
                ['Buyer is in', 'scope', [['intra', 'Same state'], ['inter', 'Other state']]],
            ] as [$label, $key, $choices])
                <div class="col-span-2 grid grid-cols-2 gap-1 rounded-lg bg-black/25 p-1 sm:col-span-1" role="group" aria-label="{{ $label }}">
                    @foreach ($choices as [$v, $text])
                        <button type="button" @click="{{ $key }} = '{{ $v }}'" :aria-pressed="({{ $key }} === '{{ $v }}').toString()"
                                :class="{{ $key }} === '{{ $v }}' ? '{{ $calcOn }}' : '{{ $calcOff }}'" class="{{ $calcSeg }}">{{ $text }}</button>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="lg:col-span-4">
            <dl class="grid grid-cols-[1fr_auto] items-end gap-x-4">
                <div class="space-y-0.5 text-sm text-brand-100">
                    <div class="flex gap-2"><dt>Before GST</dt><dd class="tabular-nums text-white">₹<span x-text="fmt(base)">10,000</span></dd></div>
                    <div class="flex gap-2" x-show="scope === 'intra'"><dt>CGST <span x-text="halfRate">9</span>%</dt><dd class="tabular-nums text-white">₹<span x-text="fmt(tax / 2)">900</span></dd></div>
                    <div class="flex gap-2" x-show="scope === 'intra'"><dt>SGST <span x-text="halfRate">9</span>%</dt><dd class="tabular-nums text-white">₹<span x-text="fmt(tax / 2)">900</span></dd></div>
                    <div class="flex gap-2" x-show="scope === 'inter'" x-cloak><dt>IGST <span x-text="rate">18</span>%</dt><dd class="tabular-nums text-white">₹<span x-text="fmt(tax)">1,800</span></dd></div>
                </div>
                <div class="text-right">
                    <dt class="text-sm text-brand-100">Total with GST</dt>
                    <dd class="font-display text-2xl font-extrabold tabular-nums sm:text-3xl" aria-live="polite">₹<span x-text="fmt(total)">11,800</span></dd>
                </div>
            </dl>
            <div class="mt-1 flex flex-wrap items-center gap-x-6 text-sm font-semibold">
                <a :href="whatsappLink" href="{{ route('pages.gst-calculator') }}" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center text-accent-300 underline-offset-4 hover:underline">Share on WhatsApp</a>
                <a href="{{ route('pages.gst-calculator') }}" class="inline-flex min-h-[44px] items-center text-white underline-offset-4 hover:underline">Full GST calculator</a>
            </div>
        </div>
    </div>
</section>
