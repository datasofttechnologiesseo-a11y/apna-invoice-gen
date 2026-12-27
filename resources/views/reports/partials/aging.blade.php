{{--
    One layout for both aging reports (receivables and payables): the same
    buckets, labels, zero display and ₹ on every amount, so a CA reading one
    can read the other.

    $parties:    list of ['name', 'gstin', 'count', 'oldest', 'b0_30', 'b31_60', 'b61_90', 'b90', 'total', 'url' => ?string,
                 optional 'refund_due' (negative: owed back after a credit note) and 'net' (the ledger closing)]
    $partyLabel: 'Customer' or 'Vendor'
    $docLabel:   'invoice' or 'purchase invoice'
--}}
@php
    $buckets = ['b0_30' => '0–30 days', 'b31_60' => '31–60 days', 'b61_90' => '61–90 days', 'b90' => 'Over 90 days'];
    $parties = collect($parties);
    $summary = ['total' => round((float) $parties->sum('total'), 2), 'docs' => (int) $parties->sum('count')];
    foreach (array_keys($buckets) as $b) {
        $summary[$b] = round((float) $parties->sum($b), 2);
    }
    // Money owed back after a credit note larger than what was left to pay:
    // to a customer, or by a vendor. Shown, with the net, whenever there is any, as the export has it.
    $summary['refund_due'] = round((float) $parties->sum(fn ($p) => (float) ($p['refund_due'] ?? 0)), 2);
    $summary['net'] = round($summary['total'] + $summary['refund_due'], 2);
    $hasRefund = abs($summary['refund_due']) >= 0.005;
    $money = fn ($v) => (float) $v != 0.0 ? ((float) $v < 0 ? '-₹' . rupees(abs($v)) : '₹' . rupees($v)) : '–';
    $pct = fn ($v) => $summary['total'] > 0 ? round((float) $v / $summary['total'] * 100) : 0;
    $th = 'px-2.5 xl:px-4 py-3 text-xs font-semibold text-gray-600 uppercase';
@endphp

@if ($parties->isEmpty())
    <div class="bg-white rounded-xl ring-1 ring-gray-200 px-6 py-12 text-center">
        <h2 class="font-display text-lg font-bold text-gray-900">Nothing outstanding</h2>
        <p class="mt-1 text-sm text-gray-500">{{ $emptyText ?? 'Every ' . $docLabel . ' is fully paid.' }}</p>
    </div>
@else
    {{-- Summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="col-span-2 lg:col-span-1 rounded-xl bg-white ring-1 ring-gray-200 p-4">
            <div class="text-sm font-medium text-gray-600">Total outstanding</div>
            <div class="mt-1 font-display text-xl sm:text-2xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($summary['total']) }}</div>
            <div class="mt-1 text-xs text-gray-500">
                {{ $summary['docs'] }} {{ \Illuminate\Support\Str::plural($docLabel, $summary['docs']) }} · {{ $parties->count() }} {{ \Illuminate\Support\Str::plural(strtolower($partyLabel), $parties->count()) }}
            </div>
        </div>
        @foreach ($buckets as $key => $label)
            <div class="rounded-xl bg-white ring-1 ring-gray-200 p-4">
                <div class="text-sm font-medium text-gray-600">{{ $label }}</div>
                <div class="mt-1 font-display text-lg sm:text-xl font-extrabold tabular-nums {{ $key === 'b90' && $summary[$key] > 0 ? 'text-danger-700' : 'text-gray-900' }}">{{ $money($summary[$key]) }}</div>
                <div class="mt-1 text-xs text-gray-500">{{ $pct($summary[$key]) }}% of total</div>
            </div>
        @endforeach
    </div>
    @if ($hasRefund)
        <div class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 bg-white rounded-xl ring-1 ring-gray-200 text-sm text-gray-700">
            <span>{{ $partyLabel === 'Vendor' ? 'Refund due from vendors' : 'Refund due to customers' }} <strong class="tabular-nums">{{ $money($summary['refund_due']) }}</strong></span>
            <span>Net (ledger) <strong class="tabular-nums">₹{{ rupees($summary['net']) }}</strong></span>
            <span class="text-xs text-gray-500">{{ $partyLabel === 'Vendor' ? 'A supplier credit note larger than what you still had to pay means the vendor owes you.' : 'A credit note larger than what was left to pay leaves money owed back to the customer.' }}</span>
        </div>
    @endif

    {{-- Desktop table --}}
    <div class="hidden md:block bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden printable">
        <div class="relative overflow-x-auto">{{-- relative: keeps the sr-only header label inside the scroller --}}
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="{{ $th }} text-left">{{ $partyLabel }}</th>
                        <th class="{{ $th }} text-right max-xl:hidden print:!table-cell">{{ ucfirst(\Illuminate\Support\Str::plural($docLabel)) }}</th>
                        <th class="{{ $th }} text-right max-xl:hidden print:!table-cell">Oldest</th>
                        @foreach ($buckets as $label)
                            <th class="{{ $th }} text-right whitespace-nowrap">{{ $label }}</th>
                        @endforeach
                        <th class="{{ $th }} text-right">Total</th>
                        @if ($hasRefund)
                            <th class="{{ $th }} text-right whitespace-nowrap max-xl:hidden print:!table-cell">Refund due</th>
                            <th class="{{ $th }} text-right whitespace-nowrap">Net (ledger)</th>
                        @endif
                        @if ($parties->contains(fn ($p) => ! empty($p['url'])))
                            <th class="{{ $th }} print:hidden"><span class="sr-only">Ledger</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($parties as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-2.5 xl:px-4 py-3">
                                <div class="font-medium text-gray-900">{{ $p['name'] }}</div>
                                @if (! empty($p['gstin']))
                                    <div class="text-xs text-gray-500 font-mono">{{ $p['gstin'] }}</div>
                                @endif
                            </td>
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums text-gray-700 max-xl:hidden print:!table-cell">{{ $p['count'] }}</td>
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap max-xl:hidden print:!table-cell {{ $p['oldest'] > 90 ? 'text-danger-700 font-semibold' : 'text-gray-600' }}">{{ $p['oldest'] }} {{ \Illuminate\Support\Str::plural('day', $p['oldest']) }}</td>
                            @foreach (array_keys($buckets) as $key)
                                <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap {{ (float) $p[$key] == 0.0 ? 'text-gray-500' : ($key === 'b90' ? 'text-danger-700 font-semibold' : 'text-gray-900') }}">{{ $money($p[$key]) }}</td>
                            @endforeach
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap font-semibold text-gray-900">₹{{ rupees($p['total']) }}</td>
                            @if ($hasRefund)
                                <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap max-xl:hidden print:!table-cell {{ (float) ($p['refund_due'] ?? 0) == 0.0 ? 'text-gray-500' : 'text-gray-900' }}">{{ $money($p['refund_due'] ?? 0) }}</td>
                                <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap text-gray-900">{{ $money($p['net'] ?? $p['total']) }}</td>
                            @endif
                            @if ($parties->contains(fn ($p) => ! empty($p['url'])))
                                <td class="px-2.5 xl:px-4 py-3 text-right whitespace-nowrap print:hidden">
                                    @if (! empty($p['remind']))
                                        <a href="{{ $p['remind'] }}" target="_blank" rel="noopener" class="text-money-700 hover:underline text-sm font-semibold mr-3"
                                           aria-label="Remind {{ $p['name'] }} on WhatsApp" title="Send a payment reminder on WhatsApp">Remind</a>
                                    @endif
                                    @if (! empty($p['url']))
                                        <a href="{{ $p['url'] }}" class="text-brand-700 hover:underline text-sm font-semibold">Ledger</a>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t border-gray-300">
                    <tr class="font-semibold text-gray-900">
                        {{-- Two columns are left out below a wide screen, so the label spans one cell there. --}}
                        <td class="px-2.5 xl:px-4 py-3 max-xl:hidden print:!table-cell" colspan="3">Total</td>
                        <td class="px-2.5 xl:px-4 py-3 xl:hidden print:!hidden">Total</td>
                        @foreach (array_keys($buckets) as $key)
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $money($summary[$key]) }}</td>
                        @endforeach
                        <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap">₹{{ rupees($summary['total']) }}</td>
                        @if ($hasRefund)
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap max-xl:hidden print:!table-cell">{{ $money($summary['refund_due']) }}</td>
                            <td class="px-2.5 xl:px-4 py-3 text-right tabular-nums whitespace-nowrap">₹{{ rupees($summary['net']) }}</td>
                        @endif
                        @if ($parties->contains(fn ($p) => ! empty($p['url'])))
                            <td class="print:hidden"></td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Phones: one card per party --}}
    <ul class="md:hidden space-y-2 print:hidden">
        @foreach ($parties as $p)
            <li class="bg-white rounded-xl ring-1 ring-gray-200 p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold text-gray-900 break-words">{{ $p['name'] }}</div>
                        @if (! empty($p['gstin']))
                            <div class="text-xs text-gray-500 font-mono">{{ $p['gstin'] }}</div>
                        @endif
                    </div>
                    <div class="text-right shrink-0">
                        <div class="font-semibold text-gray-900 tabular-nums">₹{{ rupees($p['total']) }}</div>
                        @if ((float) ($p['refund_due'] ?? 0) != 0.0)
                            <div class="text-xs text-gray-700 tabular-nums">Refund due {{ $money($p['refund_due']) }}</div>
                        @endif
                    </div>
                </div>
                @if ($p['count'] > 0)
                    <div class="mt-1 text-xs text-gray-500">{{ $p['count'] }} {{ \Illuminate\Support\Str::plural($docLabel, $p['count']) }} · oldest {{ $p['oldest'] }} {{ \Illuminate\Support\Str::plural('day', $p['oldest']) }}</div>
                @endif
                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-xs max-[359px]:grid-cols-1">
                    @foreach ($buckets as $key => $label)
                        <div class="flex items-baseline justify-between gap-2">
                            <dt class="text-gray-500">{{ $label }}</dt>
                            <dd class="tabular-nums {{ (float) $p[$key] == 0.0 ? 'text-gray-500' : ($key === 'b90' ? 'text-danger-700 font-semibold' : 'text-gray-900 font-medium') }}">{{ $money($p[$key]) }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if (! empty($p['url']) || ! empty($p['remind']))
                    <div class="mt-2 flex flex-wrap items-center gap-x-4">
                        @if (! empty($p['url']))
                            <a href="{{ $p['url'] }}" class="inline-flex items-center min-h-[40px] text-sm text-brand-700 font-semibold">View ledger</a>
                        @endif
                        @if (! empty($p['remind']))
                            <a href="{{ $p['remind'] }}" target="_blank" rel="noopener" class="inline-flex items-center min-h-[40px] text-sm text-money-700 font-semibold"
                               aria-label="Remind {{ $p['name'] }} on WhatsApp">Remind on WhatsApp</a>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
