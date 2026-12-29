@props(['plan', 'dark' => false])

{{-- How many of the included invoices and quotations are used. --}}
@foreach ([['Invoices', $plan['issued'], $plan['included']], ['Quotations', $plan['quotes'], $plan['quotes_included']]] as [$label, $used, $all])
    @php $shown = min($used, $all); $full = $shown >= $all; @endphp
    <div @class(['mt-2.5' => ! $loop->first])>
        <div class="flex items-center justify-between gap-3 text-xs font-medium {{ $dark ? 'text-gray-200' : 'text-gray-700' }}">
            <span>{{ $label }}</span>
            <span class="tabular-nums">{{ $shown }} of {{ $all }} used</span>
        </div>
        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full {{ $dark ? 'bg-white/15' : 'bg-gray-200' }}" aria-hidden="true">
            <div class="h-full rounded-full {{ $full ? 'bg-accent-400' : ($dark ? 'bg-brand-300' : 'bg-brand-600') }}" style="width: {{ $all ? round($shown / $all * 100) : 0 }}%"></div>
        </div>
    </div>
@endforeach
