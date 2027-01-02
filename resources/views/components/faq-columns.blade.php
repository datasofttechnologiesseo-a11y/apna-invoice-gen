@props(['items', 'lines' => false])
{{-- Questions in two even columns, so no empty space is left beside them.
     items: [[question, answer, id?], …]. Plain <details>: works without JavaScript.
     A question with an id can be linked to (the site search does) and opens. --}}
@php
    $items = array_values(collect($items)->all());
    $half = intdiv(count($items), 2);
    $columns = $half ? [array_slice($items, 0, $half), array_slice($items, $half)] : [$items];
@endphp
<div {{ $attributes->merge(['class' => 'grid items-start gap-3 lg:grid-cols-2 lg:gap-x-5']) }}>
    @foreach ($columns as $c => $column)
        <div class="grid gap-3">
            @foreach ($column as $item)
                @php [$q, $a, $id] = $item + [2 => null]; @endphp
                <details @if ($id) id="{{ $id }}" x-data x-init="const show = () => { if (location.hash === '#{{ $id }}') { $el.open = true; $el.scrollIntoView({ block: 'center' }); } }; show(); window.addEventListener('hashchange', show)" @endif class="group rounded-xl bg-white shadow-sm ring-1 ring-gray-200 transition open:ring-brand-300 hover:ring-brand-300" @if ($c === 0 && $loop->first) open @endif>
                    <summary class="flex min-h-[56px] cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-5 py-3.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 [&::-webkit-details-marker]:hidden">
                        <h3 class="font-semibold leading-snug text-gray-900">{{ $q }}</h3>
                        <svg class="h-5 w-5 shrink-0 text-brand-700 transition group-open:rotate-45" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
                    </summary>
                    <p @class(['px-5 pb-5 text-[15px] leading-relaxed text-gray-600', 'whitespace-pre-line' => $lines])>{{ $a }}</p>
                </details>
            @endforeach
        </div>
    @endforeach
</div>
