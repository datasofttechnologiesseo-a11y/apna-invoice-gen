@props(['label' => 'More actions', 'width' => 'w-52'])
{{--
    The "more" menu at the end of a list row: the actions used less often,
    and the ones that cannot be undone, sit here instead of in a line of
    links across the row. Menu items go in the slot with class
    "row-menu-item" (add "row-menu-item-danger" for delete and cancel).

    The menu is placed on the page body so the table's scroll box cannot
    clip it, and opens upward when the row is near the bottom of the screen.
--}}
<div x-data="{ more: false, pos: '' }" class="inline-block align-middle" @keydown.escape.window="more = false">
    <button type="button" x-ref="moreBtn"
            @click.stop="const r = $refs.moreBtn.getBoundingClientRect();
                const right = Math.max(8, window.innerWidth - r.right);
                pos = (window.innerHeight - r.bottom < 240)
                    ? `bottom: ${window.innerHeight - r.top + 4}px; right: ${right}px`
                    : `top: ${r.bottom + 4}px; right: ${right}px`;
                more = !more"
            :aria-expanded="more.toString()" aria-haspopup="menu"
            aria-label="{{ $label }}" title="More actions"
            {{ $attributes->merge(['class' => 'inline-flex items-center justify-center w-10 h-10 md:w-9 md:h-9 rounded-md text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition']) }}>
        <svg class="w-5 h-5" aria-hidden="true" fill="currentColor" viewBox="0 0 20 20"><path d="M10 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4z"/></svg>
    </button>
    <template x-teleport="body">
        <div x-show="more" x-cloak role="menu" aria-label="{{ $label }}"
             @click.outside="more = false" @scroll.window="more = false" @resize.window="more = false"
             :style="pos"
             class="fixed z-40 {{ $width }} bg-white rounded-md shadow-lg ring-1 ring-gray-200 py-1 text-left">
            {{ $slot }}
        </div>
    </template>
</div>
