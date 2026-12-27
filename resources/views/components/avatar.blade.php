{{-- Initials in a soft colour. The same name always gets the same colour, here and in the phone app (blocks.tsx). --}}
@props(['name' => '', 'size' => 'h-9 w-9 text-xs'])
@php
    $tones = [['#d4f4f7', '#114e55'], ['#fef3c7', '#92400e'], ['#dcfce7', '#166534'], ['#e0e7ff', '#3730a3'], ['#fce7f3', '#9d174d'], ['#e8edf2', '#334155']];
    $n = 7;
    foreach (mb_str_split(mb_strtolower(trim((string) $name))) as $ch) {
        $n = ($n * 31 + mb_ord($ch)) % 997;
    }
    [$bg, $fg] = $tones[$n % 6];
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-lg font-bold ' . $size]) }} style="background-color: {{ $bg }}; color: {{ $fg }}" aria-hidden="true">{{ $initials }}</span>
