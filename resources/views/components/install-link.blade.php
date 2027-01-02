{{-- "Install app": see partials/install-script. Hidden inside the installed app. --}}
@props(['icon' => 'h-5 w-5'])
@include('partials.install-script')
<a {{ $attributes->merge(["href" => route("pages.install")]) }} data-install>
    @if ($icon)<svg class="{{ $icon }} shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M5 19h14"/></svg>@endif
    {{ $slot->isEmpty() ? 'Install app' : $slot }}
</a>
