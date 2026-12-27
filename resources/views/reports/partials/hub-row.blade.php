{{-- One row of the reports hub: name, what it answers, a star to pin it,
     and one Download menu. Used twice per report (its group and, once
     pinned, Favourites), so ids carry a suffix. --}}
@php
    $d = $row['downloads'];
    $hasMenu = $d || $row['items'];
@endphp
@php [$tone, $picture] = $looks[$row['id']] ?? $plainLook; @endphp
<li class="flex items-center gap-3 max-sm:flex-wrap rounded-xl bg-white p-3 sm:p-4 ring-1 ring-gray-200 transition hover:ring-brand-300" x-show="matches('{{ $row['id'] }}')">
    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $tone }}" aria-hidden="true"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $picture }}"/></svg></span>
    <div class="min-w-0 flex-1">
        <a href="{{ $row['href'] }}" class="font-semibold text-gray-900 hover:text-brand-700 hover:underline underline-offset-2">{{ $row['name'] }}</a>
        <div class="text-xs text-gray-600 mt-0.5">{{ $row['purpose'] }}</div>
        @if ($row['note'])
            <div class="hidden sm:block text-xs text-gray-500 mt-0.5">{{ $row['note'] }}</div>
        @endif
    </div>
    @if ($hasMenu)
        <div class="shrink-0 flex flex-col items-end max-sm:order-last max-sm:w-full max-sm:items-start max-sm:pl-[52px]">
            <x-export-toolbar label="Download" menu-side="-left-[52px] sm:left-auto sm:right-0"
                :xlsx="$d['xlsx'] ?? null" :csv="$d['csv'] ?? null" :pdf="$d['pdf'] ?? null" :print="$d['print'] ?? null"
                :items="$row['items']" />
        </div>
    @endif
    <button type="button" @click="toggleFav('{{ $row['id'] }}')"
            class="shrink-0 inline-flex items-center justify-center -mx-1 w-10 h-10 rounded-md text-lg leading-none hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
            :class="isFav('{{ $row['id'] }}') ? 'text-accent-500' : 'text-gray-300 hover:text-gray-500'"
            :aria-pressed="isFav('{{ $row['id'] }}') ? 'true' : 'false'" aria-pressed="false"
            aria-label="Pin {{ $row['name'] }} to favourites">
        <span aria-hidden="true" x-text="isFav('{{ $row['id'] }}') ? '★' : '☆'">☆</span>
    </button>
</li>
