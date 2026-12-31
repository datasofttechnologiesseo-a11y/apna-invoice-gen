{{-- The two halves of Subscriptions: the accounts, and the payments they reported. --}}
<nav class="mb-4 flex gap-6 border-b border-gray-200 text-sm font-semibold" aria-label="Subscriptions">
    @foreach ([['admin.subscriptions.index', 'admin.subscriptions*', 'All subscriptions', 0], ['admin.plan-payments.index', 'admin.plan-payments*', 'Payments', $figures['to_check']]] as [$to, $on, $label, $n])
        <a href="{{ route($to) }}" @if (request()->routeIs($on)) aria-current="page" @endif
           class="-mb-px inline-flex min-h-[44px] items-center gap-2 border-b-2 {{ request()->routeIs($on) ? 'border-brand-700 text-brand-800' : 'border-transparent text-gray-600 hover:text-gray-900' }}">{{ $label }}@if ($n)<span class="rounded-full bg-accent-100 px-2 py-0.5 text-xs text-accent-900 tabular-nums">{{ $n }} to check</span>@endif</a>
    @endforeach
</nav>
