{{-- One row of figures. Each opens the list behind it. Rows are [name, value, note, link, alert]. --}}
@props(['rows'])
<ul {{ $attributes->merge(['class' => 'admin-figures overflow-hidden rounded-2xl border border-gray-200 bg-gray-200']) }} style="--n: {{ count($rows) }}">
    @foreach ($rows as [$name, $value, $note, $href])
        <li class="bg-white"><a href="{{ $href }}" class="block h-full px-4 py-4 transition hover:bg-brand-50/60 sm:px-5">
            <span class="block text-sm font-medium text-gray-600">{{ $name }}</span>
            <span class="mt-1 block font-display text-2xl font-extrabold tabular-nums {{ ($rows[$loop->index][4] ?? false) ? 'text-danger-700' : 'text-gray-900' }}">{{ $value }}</span>
            <span class="mt-0.5 block text-xs text-gray-500">{{ $note }}</span>
        </a></li>
    @endforeach
</ul>
