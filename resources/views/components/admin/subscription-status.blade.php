@props(['s'])
@php $tones = ['money' => 'bg-money-100 text-money-800', 'accent' => 'bg-accent-100 text-accent-900', 'danger' => 'bg-danger-100 text-danger-800', 'brand' => 'bg-brand-100 text-brand-800', 'gray' => 'bg-gray-100 text-gray-700']; @endphp
<span class="inline-block whitespace-nowrap rounded px-2 py-0.5 text-xs font-semibold {{ $tones[$s['tone']] }}">{{ $s['label'] }}</span>
@if ($s['pending'])<a href="{{ route('admin.plan-payments.index') }}" class="inline-block whitespace-nowrap rounded bg-accent-500 px-2 py-0.5 text-xs font-semibold text-accent-950 hover:bg-accent-400">Payment to check</a>@endif
@if ($s['note'])<span class="mt-1 block text-xs text-gray-600">{{ $s['note'] }}</span>@endif
