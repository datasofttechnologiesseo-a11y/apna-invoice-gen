@props(['id' => null, 'title', 'lead' => null, 'center' => false, 'dark' => false])
{{-- The heading of a section on the public site: one size and spacing everywhere. --}}
<div {{ $attributes->merge(['class' => $center ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl']) }}>
    <h2 @if ($id) id="{{ $id }}" @endif @class(['text-balance font-display text-[1.8rem] font-extrabold leading-[1.18] tracking-tight sm:text-[2.35rem] lg:text-[2.75rem]', 'text-white' => $dark, 'text-gray-900' => ! $dark])>{{ $title }}</h2>
    @if ($lead)
        <p @class(['mt-4 text-base leading-relaxed sm:text-lg', 'mx-auto max-w-2xl' => $center, 'text-brand-50' => $dark, 'text-gray-600' => ! $dark])>{{ $lead }}</p>
    @endif
</div>
