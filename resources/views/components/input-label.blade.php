@props(['value', 'required' => false])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-gray-700']) }}>
    {{ $value ?? $slot }}@if ($required)<span class="ml-0.5 text-danger-600" aria-hidden="true">*</span>@endif
</label>
