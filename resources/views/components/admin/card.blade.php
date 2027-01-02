{{-- A box with a heading. "more" holds the link or button on the right. --}}
@props(['title', 'sub' => null, 'more' => null])
<section {{ $attributes->merge(['class' => 'min-w-0 overflow-hidden rounded-2xl border border-gray-200 bg-white']) }}>
    <div class="flex min-h-[56px] flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-gray-100 px-4 py-2.5 sm:px-5">
        <div class="min-w-0">
            <h2 class="font-display text-base font-bold text-gray-900">{{ $title }}</h2>
            @if ($sub)<p class="text-xs text-gray-500">{{ $sub }}</p>@endif
        </div>
        @if ($more)<div class="flex flex-wrap items-center gap-2">{{ $more }}</div>@endif
    </div>
    {{ $slot }}
</section>
