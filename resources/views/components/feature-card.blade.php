@props(['slug'])
{{-- A link to one feature page: icon, name, one line. --}}
@php
    $f = config('feature_pages.pages.' . $slug);
    $tint = ['billing' => 'bg-accent-100 text-accent-800', 'gst' => 'bg-brand-100 text-brand-800', 'accounts' => 'bg-money-100 text-money-800'][$f['group']];
@endphp
<a href="{{ route('pages.feature', $slug) }}" {{ $attributes->merge(['class' => 'group flex h-full items-start gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-200 transition hover:shadow-card hover:ring-brand-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500']) }}>
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $tint }}"><x-feature-icon :name="$f['icon']" /></span>
    <span>
        <span class="block font-display text-base font-bold text-gray-900 group-hover:text-brand-800">{{ $f['nav'] }}</span>
        <span class="mt-1 block text-sm leading-relaxed text-gray-600">{{ $f['hint'] }}</span>
    </span>
</a>
