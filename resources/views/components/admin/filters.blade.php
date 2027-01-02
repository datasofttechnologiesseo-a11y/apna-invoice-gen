{{-- Drop-downs above an admin list. Choosing one applies it; the button is for when scripts are off. --}}
@props(['route', 'placeholder', 'selects' => []])
@php $field = 'min-h-[40px] w-full border-gray-300 rounded-lg text-sm focus:border-brand-600 focus:ring-brand-600'; @endphp
<form method="GET" action="{{ route($route) }}" class="admin-filters mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center" role="search">
    <div class="relative col-span-2 sm:min-w-[16rem] sm:max-w-md sm:flex-1">
        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
        <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" class="{{ $field }} pl-9">
    </div>
    @foreach ($selects as $name => [$label, $choices])
        <select name="{{ $name }}" aria-label="{{ $label }}" onchange="this.form.submit()" class="{{ $field }} max-[359px]:col-span-2 sm:w-auto">
            <option value="">{{ $label }}</option>
            @foreach ($choices as $value => $text)
                <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    @endforeach
    <button class="min-h-[40px] rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Search</button>
    @if (array_filter(request()->only(['search', ...array_keys($selects)])))
        <a href="{{ route($route) }}" class="inline-flex min-h-[40px] items-center justify-center px-2 text-sm font-semibold text-brand-700 hover:underline">Clear</a>
    @endif
</form>
