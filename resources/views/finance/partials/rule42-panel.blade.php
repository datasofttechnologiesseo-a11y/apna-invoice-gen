{{-- Rule 42: common credit reversed in proportion to exempt turnover, for
     GSTR-3B 4(B)(1). Worked out from the books every period; it comes off
     the credit only once accepted. Expects $rule42 (Gstr3bBuilder output),
     $period (ReturnPeriod) and $company. --}}
@php
    $r42 = $rule42 ?? null;
    $acceptedHeads = $r42['accepted'] ?? null;
@endphp
@if ($r42 && ($r42['applies'] || $acceptedHeads))
    @php
        $t = $r42['turnover'];
        $c = $r42['credit'];
        $pct = rtrim(rtrim(number_format($r42['ratio'] * 100, 2), '0'), '.');
        // Rule 42(2): the true-up for the last financial year goes in a
        // return up to September, so it is offered from April to September.
        $trueUpMonths = $period->start->month >= 4 && $period->start->month <= 9;
        $fyStart = $period->start->year - 1;
        $annual = $trueUpMonths && request()->boolean('rule42_annual')
            ? app(\App\Services\Rule42Reversal::class)->annual($company, $fyStart)
            : null;
    @endphp
    <div class="px-4 sm:px-5 py-4 border-t border-accent-200 bg-accent-50 text-sm text-accent-900" aria-labelledby="g3b-r42">
        <h3 id="g3b-r42" class="font-semibold">Rule 42: credit to reverse for exempt sales</h3>
        <p class="mt-1">
            You made exempt, nil rated or non-GST sales this period, so part of the credit on purchases used for both kinds of sale is reversed in 4(B)(1).
        </p>
        <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1.5">
            <div class="flex justify-between gap-3"><dt>Exempt turnover (E)</dt><dd class="font-mono tabular-nums">₹{{ inr($t['exempt']) }}</dd></div>
            <div class="flex justify-between gap-3"><dt>Total turnover (F)</dt><dd class="font-mono tabular-nums">₹{{ inr($t['total']) }}</dd></div>
            <div class="flex justify-between gap-3"><dt>Common credit (C2)</dt><dd class="font-mono tabular-nums">₹{{ inr($c['common']['total']) }}</dd></div>
            <div class="flex justify-between gap-3"><dt>E ÷ F</dt><dd class="font-mono tabular-nums">{{ $pct }}%</dd></div>
            @if ($c['exempt_only']['total'] > 0)
                <div class="flex justify-between gap-3"><dt>Credit used only for exempt sales (T2)</dt><dd class="font-mono tabular-nums">₹{{ inr($c['exempt_only']['total']) }}</dd></div>
            @endif
            @if ($c['taxable_only']['total'] > 0)
                <div class="flex justify-between gap-3"><dt>Credit used only for taxable sales (kept)</dt><dd class="font-mono tabular-nums">₹{{ inr($c['taxable_only']['total']) }}</dd></div>
            @endif
        </dl>
        <p class="mt-2 text-xs">
            Working: ₹{{ inr($t['exempt']) }} ÷ ₹{{ inr($t['total']) }} × ₹{{ inr($c['common']['total']) }} = ₹{{ inr($r42['d1']['total']) }}{{ $c['exempt_only']['total'] > 0 ? ', plus ₹' . inr($c['exempt_only']['total']) . ' used only for exempt sales' : '' }}.
            Exempt turnover counts nil rated, exempt and non-GST sales and sales where the buyer pays tax under reverse charge (Section 17(3)).
            @if ($r42['ratio_from'])
                No sales this period, so the ratio of {{ \Illuminate\Support\Carbon::parse($r42['ratio_from'])->format('M Y') }} is used.
            @endif
        </p>
        <div class="mt-3 rounded-lg bg-white ring-1 ring-accent-200 px-4 py-3">
            <div class="font-semibold">To reverse: ₹{{ inr($r42['reversal']['total']) }}
                <span class="font-normal text-gray-700">(IGST ₹{{ inr($r42['reversal']['igst']) }} · CGST ₹{{ inr($r42['reversal']['cgst']) }} · SGST ₹{{ inr($r42['reversal']['sgst']) }})</span>
            </div>
            @if ($acceptedHeads)
                <p class="mt-1 text-gray-800">
                    Accepted: ₹{{ inr(array_sum($acceptedHeads)) }} is in 4(B)(1) above and comes off the credit.
                    @if ($r42['changed_since'])
                        <strong>The books have changed since.</strong> Accept again to use the new figure.
                    @endif
                </p>
            @endif
            <div class="mt-2 flex flex-wrap gap-2 print:hidden">
                @if (! $acceptedHeads || $r42['changed_since'])
                    <form method="POST" action="{{ route('finance.gstr3b.rule42.accept', $period->query()) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center min-h-[40px] px-4 rounded-md bg-brand-700 text-white text-sm font-semibold hover:bg-brand-800">
                            {{ $acceptedHeads ? 'Accept the new figure' : 'Add to 4(B)(1)' }}
                        </button>
                    </form>
                @endif
                @if ($acceptedHeads)
                    <form method="POST" action="{{ route('finance.gstr3b.rule42.remove', $period->query()) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center min-h-[40px] px-4 rounded-md bg-white ring-1 ring-gray-300 text-gray-800 text-sm font-semibold hover:bg-gray-50">Remove from 4(B)(1)</button>
                    </form>
                @endif
            </div>
        </div>
        <p class="mt-2 text-xs">
            All credit is treated as common unless a purchase line is marked as used only for taxable or only for exempt sales.
            GST on expenses and cash memos is common. Credit on capital goods (Rule 43) is not worked out here; check it with your CA.
        </p>
        @if ($trueUpMonths)
            <div class="mt-3 text-xs">
                @if ($annual)
                    <strong>Year end true-up for FY {{ $annual['fy'] }}-{{ substr((string) ($annual['fy'] + 1), -2) }} (Rule 42(2)):</strong>
                    the year's reversal is ₹{{ inr($annual['reversal']['total']) }} (E ÷ F {{ rtrim(rtrim(number_format($annual['ratio'] * 100, 2), '0'), '.') }}%),
                    and ₹{{ inr($annual['accepted_total']['total']) }} was accepted month by month.
                    @if ($annual['difference']['total'] > 0.005)
                        Reverse ₹{{ inr($annual['difference']['total']) }} more, with interest under Section 50,
                    @elseif ($annual['difference']['total'] < -0.005)
                        Take back ₹{{ inr(-$annual['difference']['total']) }} as credit
                    @else
                        Nothing more to adjust,
                    @endif
                    in a return no later than September {{ $annual['due_by']->year }}.
                @else
                    <a href="{{ route('finance.gstr3b', $period->query() + ['rule42_annual' => 1]) }}" class="font-semibold underline underline-offset-2">Work out the year end true-up for FY {{ $fyStart }}-{{ substr((string) ($fyStart + 1), -2) }}</a>
                    (Rule 42(2), due by the September return).
                @endif
            </div>
        @endif
    </div>
@endif
