@props([
    'tone' => 'teal',   // teal, amber, green or blue
    'chips' => [],      // [[icon path, line 1, line 2], …] facts from the sample business
])
{{--
    A coloured backdrop for product screens. The screens are mostly white, so
    on a white page they need a strong colour behind them to stand out.
    The chips repeat what the screens show, so screen readers skip them.
--}}
@php
    [$bg, $glow, $iconTint] = [
        'teal' => ['from-brand-600 via-brand-800 to-brand-950', 'bg-accent-400/30', 'bg-brand-100 text-brand-800'],
        'amber' => ['from-accent-400 via-accent-500 to-accent-700', 'bg-white/30', 'bg-accent-100 text-accent-800'],
        'green' => ['from-money-600 via-money-800 to-brand-950', 'bg-accent-300/30', 'bg-money-100 text-money-800'],
        'blue' => ['from-sky-500 via-sky-700 to-indigo-900', 'bg-brand-300/40', 'bg-sky-100 text-sky-800'],
    ][$tone];
@endphp
<div {{ $attributes->merge(['class' => 'relative isolate overflow-hidden rounded-3xl bg-gradient-to-br shadow-xl shadow-brand-900/15 ' . $bg]) }}>
    <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <span class="absolute -right-[12%] -top-[22%] aspect-square w-[58%] rounded-full bg-white/10"></span>
        <span class="absolute -bottom-[30%] -left-[14%] aspect-square w-[52%] rounded-full bg-white/10"></span>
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
