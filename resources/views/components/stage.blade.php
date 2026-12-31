@props([
    'tone' => 'teal',   // teal, amber, green or blue
    'chips' => [],      // [[icon path, line 1, line 2], …] facts from the sample business
])
{{--
    A deep backdrop for product screens. The screens are mostly white, so on a
    white page they need a strong colour behind them. The tones are shades of
    one family, so a page with several still reads as one set.
    The chips repeat what the screens show, so screen readers skip them.
--}}
@php
    [$bg, $glow, $iconTint] = [
        'teal' => ['from-brand-700 via-brand-900 to-brand-950', 'bg-brand-300/25', 'bg-brand-100 text-brand-800'],
        'amber' => ['from-brand-800 via-brand-950 to-[#0b1f2a]', 'bg-accent-400/30', 'bg-brand-100 text-brand-800'],
        'green' => ['from-[#0f5f57] via-[#0b4442] to-brand-950', 'bg-money-300/25', 'bg-brand-100 text-brand-800'],
        'blue' => ['from-[#12506a] via-[#0d3548] to-[#0a2230]', 'bg-sky-300/25', 'bg-brand-100 text-brand-800'],
    ][$tone];
@endphp
<div {{ $attributes->merge(['class' => 'relative isolate overflow-hidden rounded-[1.75rem] bg-gradient-to-br shadow-2xl shadow-brand-950/20 ring-1 ring-brand-950/10 ' . $bg]) }}>
    <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <span class="stage-lines absolute inset-0"></span>
        <span class="absolute left-[28%] top-[24%] aspect-square w-[46%] rounded-full blur-3xl {{ $glow }}"></span>
    </div>
    @if ($chips)
        <div class="mb-5 flex flex-wrap gap-2 sm:gap-3" aria-hidden="true">
            @foreach ($chips as [$icon, $small, $big])
                <span class="flex items-center gap-2.5 rounded-xl bg-white px-3 py-2 shadow-lg">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ $iconTint }}">
                        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    </span>
                    <span class="leading-tight">
                        <span class="block text-xs text-gray-600">{{ $small }}</span>
                        <span class="mt-0.5 block text-sm font-bold tabular-nums text-gray-900">{{ $big }}</span>
                    </span>
                </span>
            @endforeach
        </div>
    @endif
    {{ $slot }}
</div>
