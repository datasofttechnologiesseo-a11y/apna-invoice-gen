@props(['slug'])
{{-- A link to one feature page: icon, name, one line. --}}
@php
    $f = config('feature_pages.pages.' . $slug);
@endphp
<a href="{{ route('pages.feature', $slug) }}" {{ $attributes->merge(['class' => 'group flex h-full items-center gap-3 rounded-2xl bg-white p-3 sm:items-start sm:gap-4 sm:p-5 shadow-sm ring-1 ring-gray-200 transition hover:shadow-card hover:ring-brand-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500']) }}>
    <span class="flex h-10 w-10 sm:h-11 sm:w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100 transition-colors group-hover:bg-brand-700 group-hover:text-white"><x-feature-icon :name="$f['icon']" /></span>
    <span class="min-w-0 break-words">
        <span class="block font-display text-sm font-bold sm:text-base text-gray-900 group-hover:text-brand-800">{{ $f['nav'] }}</span>
        <span class="mt-1 hidden text-sm leading-relaxed sm:block text-gray-600">{{ $f['hint'] }}</span>
    </span>
</a>
