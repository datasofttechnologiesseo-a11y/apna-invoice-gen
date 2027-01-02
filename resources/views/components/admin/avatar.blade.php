@props(['name', 'size' => 'h-9 w-9 text-xs'])
@php
    $words = preg_split('/\s+/u', trim((string) $name)) ?: [''];
    $letters = mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-bold text-brand-900 ' . $size]) }} aria-hidden="true">{{ $letters }}</span>
