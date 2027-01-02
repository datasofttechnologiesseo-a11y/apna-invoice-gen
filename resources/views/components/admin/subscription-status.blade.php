@props(['s'])
<x-admin.badge :tone="$s['tone']" dot>{{ $s['label'] }}</x-admin.badge>
@if ($s['pending'])<a href="{{ route('admin.plan-payments.index') }}" class="inline-flex min-h-[28px] items-center whitespace-nowrap rounded-full bg-accent-400 px-2.5 text-xs font-semibold text-accent-950 hover:bg-accent-300">Payment to check</a>@endif
@if ($s['note'])<span class="mt-1 block text-xs text-gray-600">{{ $s['note'] }}</span>@endif
