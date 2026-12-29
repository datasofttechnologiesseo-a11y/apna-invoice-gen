{{--
    A desk calculator with GST keys and the paper slip it prints.
    Behaviour: resources/js/gst-calculator.js. The figures written here are
    the opening sum, so the tool reads properly before the script runs.
    The slip says it is a working, not a tax invoice, because it looks like
    one.  `keypad="false"` leaves the number keys out on phones, where the
    phone's own number pad opens.
--}}
@props(['keypad' => true])
@php
    $key = 'flex min-h-[44px] items-center justify-center rounded-lg text-base font-semibold shadow-[0_2px_0_rgba(15,47,52,.28)] transition active:translate-y-px active:shadow-none focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 focus-visible:ring-brand-700';
    $digit = $key.' bg-white text-gray-900 hover:bg-gray-50 text-lg tabular-nums';
    $opt = $key.' px-0.5 !text-sm leading-tight tracking-tight';
    $on = 'bg-accent-400 text-accent-950';
    $off = 'bg-brand-800 text-white hover:bg-brand-700';
    $edge = 'conic-gradient(from -45deg at bottom,#0000,#000 1deg 89deg,#0000 90deg) 50%/12px 100% repeat-x';
@endphp
<div {{ $attributes->merge(['class' => 'grid grid-cols-[minmax(0,1fr)] items-center gap-6']) }} x-data="gstCalculator(@js(url('/gst-calculator')))">
    {{-- The calculator --}}
    <div class="rounded-2xl bg-gradient-to-b from-gray-100 to-gray-300 p-3 shadow-xl shadow-black/30 ring-1 ring-white/60 sm:p-4">
        {{-- The name plate and solar strip every shop calculator has. --}}
        <div class="mb-2.5 flex items-center justify-between gap-3 px-1" aria-hidden="true">
            <span class="whitespace-nowrap font-display text-base font-extrabold uppercase leading-none tracking-wide text-brand-900 max-[339px]:text-xs max-[339px]:tracking-normal min-[400px]:text-lg sm:text-xl">Free <span class="mx-0.5 rounded bg-brand-800 px-1.5 py-0.5 text-white">GST</span> Calculator</span>
            <span class="grid h-6 w-24 min-w-10 grid-cols-4 gap-px overflow-hidden rounded bg-gray-500 ring-1 ring-gray-500">
                @for ($i = 0; $i < 4; $i++)<span class="bg-gradient-to-br from-[#4a2c2a] to-[#241413]"></span>@endfor
            </span>
        </div>
        <div class="rounded-xl bg-[#dbe7d6] px-3.5 pb-1.5 pt-2 text-[#14261f] shadow-[inset_0_2px_6px_rgba(20,38,31,.35)]">
            <div class="flex flex-wrap justify-between gap-x-2 text-xs font-semibold" aria-hidden="true">
                <span x-text="(mode === 'exclusive' ? 'Add GST ' : 'Remove GST ') + rate + '%'">Add GST 18%</span>
                <span class="tabular-nums">Total ₹<span x-text="money(out.total)">11,800.00</span></span>
            </div>
            <div class="flex items-center">
                <span class="text-2xl font-semibold" aria-hidden="true">₹</span>
                <label for="gst-amount" class="sr-only">Amount in rupees</label>
                <input id="gst-amount" type="text" inputmode="decimal" autocomplete="off" value="10,000" :value="shown" :style="shown.length > 11 ? 'font-size:1.25rem !important' : ''"
                       @focus="editing = true; $nextTick(() => $el.select())" @blur="editing = false; fresh = true"
                       @input="type($el.value); $el.value = raw"
                       class="w-full min-w-0 border-0 bg-transparent p-1 text-right !text-3xl font-bold tabular-nums tracking-wide focus:ring-0 sm:!text-4xl">
            </div>
        </div>

        <div class="mt-3 grid gap-3 sm:grid-cols-[5fr_6fr]">
            <div @class(['grid grid-cols-4 gap-2', 'max-sm:hidden' => ! $keypad]) role="group" aria-label="Number keys">
                @foreach (['7', '8', '9', 'back', '4', '5', '6', 'C', '1', '2', '3', '00', '0', '.'] as $k)
                    <button type="button" @click="press('{{ $k }}')"
                            @class([$digit, 'col-span-2' => in_array($k, ['0', '.'], true), '!bg-gray-700 !text-white' => in_array($k, ['back', 'C'], true)])
                            @if ($k === 'back') aria-label="Delete last digit" @elseif ($k === 'C') aria-label="Clear amount" @elseif ($k === '.') aria-label="Decimal point" @endif>
                        @if ($k === 'back')
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5h10a2 2 0 012 2v10a2 2 0 01-2 2H9l-6-7 6-7zm3 5l4 4m0-4l-4 4"/></svg>
                        @else{{ $k }}@endif
                    </button>
                @endforeach
            </div>
            <div class="grid content-between gap-2">
                <div class="grid grid-cols-2 gap-2" role="group" aria-label="Add or remove GST">
                    @foreach (['exclusive' => ['+', 'Add GST'], 'inclusive' => ['−', 'Remove GST']] as $v => [$sign, $text])
                        <button type="button" @click="mode = '{{ $v }}'" :aria-pressed="(mode === '{{ $v }}').toString()"
                                class="{{ $opt }}" :class="mode === '{{ $v }}' ? '{{ $on }}' : '{{ $off }}'"><span class="mr-1 text-lg leading-none" aria-hidden="true">{{ $sign }}</span>{{ $text }}</button>
                    @endforeach
                </div>
                <div class="grid grid-cols-4 gap-2" role="group" aria-label="GST rate">
                    @foreach ([5, 18, 40, 0] as $r)
                        <button type="button" @click="setRate({{ $r }})" :aria-pressed="(rate === {{ $r }}).toString()"
                                class="{{ $opt }} tabular-nums" :class="rate === {{ $r }} ? '{{ $on }}' : '{{ $off }}'">{{ $r }}%</button>
                    @endforeach
                </div>
                <div class="grid grid-cols-2 gap-2" role="group" aria-label="Buyer's state">
                    @foreach (['intra' => 'Same state', 'inter' => 'Other state'] as $v => $text)
                        <button type="button" @click="supply = '{{ $v }}'" :aria-pressed="(supply === '{{ $v }}').toString()"
                                class="{{ $opt }}" :class="supply === '{{ $v }}' ? '{{ $on }}' : '{{ $off }}'">{{ $text }}</button>
                    @endforeach
                </div>
                <div class="flex min-h-[44px] items-center justify-between gap-2 pl-1">
                    <label for="gst-rate" class="text-sm font-semibold text-gray-800">Enter GST rate</label>
                    <span class="flex items-center rounded-lg bg-white pr-2.5 ring-1 ring-gray-500">
                        <input id="gst-rate" type="number" min="0" max="100" step="any" inputmode="decimal" value="18" :value="rate" @input="setRate($el.value)"
                               class="h-11 w-16 border-0 bg-transparent px-2 text-right text-base font-semibold tabular-nums text-gray-900 focus:ring-0 sm:h-10">
                        <span class="text-sm font-semibold text-gray-700" aria-hidden="true">%</span>
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- The slip --}}
    <div class="mx-auto w-full max-w-sm">
        <div style="filter:drop-shadow(0 10px 14px rgba(0,0,0,.3))">
            <div class="bg-[#fffefa] px-5 pb-6 pt-4 text-gray-900" style="-webkit-mask:{{ $edge }};mask:{{ $edge }}">
                <div class="flex items-center justify-between gap-3 border-b border-dashed border-gray-400 pb-2.5">
                    <img src="{{ asset('brand/apna-invoice-wordmark.webp') }}" alt="Apna Invoice" width="576" height="167" class="h-7 w-auto">
                    <p class="text-right text-xs leading-snug text-gray-600">GST calculation<br>{{ now('Asia/Kolkata')->format('d M Y') }}</p>
                </div>
                <dl class="space-y-1 py-2.5 text-sm tabular-nums" aria-live="polite">
                    <div class="flex justify-between"><dt>Taxable value</dt><dd x-text="money(out.base)">10,000.00</dd></div>
                    <div class="flex justify-between" x-show="supply === 'intra'"><dt>CGST <span x-text="half">9</span>%</dt><dd x-text="money(out.cgst)">900.00</dd></div>
                    <div class="flex justify-between" x-show="supply === 'intra'"><dt>SGST <span x-text="half">9</span>%</dt><dd x-text="money(out.sgst)">900.00</dd></div>
                    <div class="flex justify-between" x-show="supply === 'inter'" x-cloak><dt>IGST <span x-text="rate">18</span>%</dt><dd x-text="money(out.gst)">1,800.00</dd></div>
                    <div class="flex justify-between text-gray-600"><dt>Total GST</dt><dd x-text="money(out.gst)">1,800.00</dd></div>
                    <div class="!mt-2.5 flex flex-wrap items-baseline justify-between gap-x-3 border-y-[3px] border-double border-gray-800 py-1.5">
                        <dt class="font-semibold">Total</dt>
                        <dd class="font-display text-2xl font-extrabold">₹<span x-text="money(out.total)">11,800.00</span></dd>
                    </div>
                </dl>
                <p class="min-h-[2.5rem] text-xs leading-relaxed text-gray-700" x-text="inWords">Rupees Eleven Thousand Eight Hundred Only</p>
            </div>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2 text-sm font-semibold">
            <a :href="whatsapp" href="{{ route('pages.gst-calculator') }}" target="_blank" rel="noopener"
               class="inline-flex min-h-[44px] items-center justify-center rounded-lg bg-money-700 px-3 text-white transition hover:bg-money-800"><span class="sr-only">Send on </span>WhatsApp</a>
            <button type="button" @click="copy()" class="min-h-[44px] rounded-lg px-3 text-white ring-1 ring-inset ring-white/50 transition hover:bg-white/10"
                    x-text="copied ? 'Copied' : 'Copy the slip'">Copy the slip</button>
        </div>
    </div>
</div>
