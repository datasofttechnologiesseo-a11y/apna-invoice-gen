{{-- A date with its time, Indian style. Times are IST, the app's time zone. --}}
@props(['at' => null, 'empty' => 'Not yet', 'inline' => false])
@if ($at)
    <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->diffForHumans() }}" {{ $attributes->merge(['class' => 'whitespace-nowrap']) }}>@if ($inline){{ $at->format('d M Y, h:i A') }}@else<span class="text-gray-900">{{ $at->format('d M Y') }}</span><span class="block text-xs text-gray-500 tabular-nums">{{ $at->format('h:i A') }}</span>@endif</time>
@else
    <span {{ $attributes->merge(['class' => 'text-gray-500']) }}>{{ $empty }}</span>
@endif
