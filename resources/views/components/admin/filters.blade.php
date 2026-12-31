{{-- Drop-downs above an admin list. Choosing one applies it; the button is for when scripts are off. --}}
@props(['route', 'placeholder', 'selects' => []])
@php $field = 'min-h-[40px] w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600'; @endphp
<form method="GET" action="{{ route($route) }}" class="mb-4 grid grid-cols-2 gap-2 rounded-xl border border-gray-200 bg-white p-3 sm:flex sm:flex-wrap sm:items-center">
    <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" class="{{ $field }} col-span-2 sm:w-72">
    @foreach ($selects as $name => [$label, $choices])
        <select name="{{ $name }}" aria-label="{{ $label }}" onchange="this.form.submit()" class="{{ $field }} max-[359px]:col-span-2 sm:w-auto">
            <option value="">{{ $label }}</option>
            @foreach ($choices as $value => $text)
                <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    @endforeach
    <button class="min-h-[40px] rounded-md bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800">Search</button>
    @if (array_filter(request()->only(['search', ...array_keys($selects)])))
        <a href="{{ route($route) }}" class="inline-flex min-h-[40px] items-center justify-center px-2 text-sm font-semibold text-brand-700 hover:underline">Clear</a>
    @endif
</form>
