{{-- A button to the government's GST portal, opened in a new tab.
     Params: $href (an App\Support\GstPortal address), $label. --}}
<a href="{{ $href }}" target="_blank" rel="noopener"
   class="inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-inset ring-gray-300 text-gray-800 hover:bg-gray-50 transition print:hidden">
    {{ $label }}
    <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
    <span class="sr-only">(opens the government site in a new tab)</span>
</a>
