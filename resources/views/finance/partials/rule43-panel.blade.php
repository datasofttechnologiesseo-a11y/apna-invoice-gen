{{-- Rule 43: the exempt share of this period's slice of credit on capital
     goods used for both kinds of sale, for GSTR-3B 4(B)(1). Expects $rule43
     (Gstr3bBuilder output) and $period. --}}
@php
    $r43 = $rule43 ?? null;
    $accepted43 = $r43['accepted'] ?? null;
@endphp
@if ($r43 && ($r43['applies'] || $accepted43))
    @php $pct43 = rtrim(rtrim(number_format($r43['ratio'] * 100, 2), '0'), '.'); @endphp
    <div class="px-4 sm:px-5 py-4 border-t border-accent-200 bg-accent-50 text-sm text-accent-900" aria-labelledby="g3b-r43">
        <h3 id="g3b-r43" class="font-semibold">Rule 43: capital goods used for exempt sales too</h3>
        <p class="mt-1">
            Credit on capital goods used for both kinds of sale is spread over five years from the invoice date.
            This period's share is ₹{{ inr($r43['tr']['total']) }}, and {{ $pct43 }}% of it (exempt turnover ÷ total turnover) is reversed.
        </p>
        <ul class="mt-2 text-xs space-y-0.5">
            @foreach (array_slice($r43['goods'], 0, 5) as $g)
                <li>{{ $g['description'] }} · bill {{ $g['bill'] }} of {{ \Illuminate\Support\Carbon::parse($g['bought'])->format('d M Y') }} · credit ₹{{ inr($g['igst'] + $g['cgst'] + $g['sgst']) }}</li>
            @endforeach
            @if (count($r43['goods']) > 5)<li>and {{ count($r43['goods']) - 5 }} more</li>@endif
        </ul>
        <div class="mt-3 rounded-lg bg-white ring-1 ring-accent-200 px-4 py-3">
            <div class="font-semibold">To reverse: ₹{{ inr($r43['reversal']['total']) }}
                <span class="font-normal text-gray-700">(IGST ₹{{ inr($r43['reversal']['igst']) }} · CGST ₹{{ inr($r43['reversal']['cgst']) }} · SGST ₹{{ inr($r43['reversal']['sgst']) }})</span>
            </div>
            @if ($accepted43)
                <p class="mt-1 text-gray-800">
                    Accepted: ₹{{ inr(array_sum($accepted43)) }} is in 4(B)(1) above.
                    @if ($r43['changed_since'])<strong>The books have changed since.</strong> Accept again to use the new figure.@endif
                </p>
            @endif
            <div class="mt-2 flex flex-wrap gap-2 print:hidden">
                @if (! $accepted43 || $r43['changed_since'])
                    <form method="POST" action="{{ route('finance.gstr3b.rule43.accept', $period->query()) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center min-h-[40px] px-4 rounded-md bg-brand-700 text-white text-sm font-semibold hover:bg-brand-800">{{ $accepted43 ? 'Accept the new figure' : 'Add to 4(B)(1)' }}</button>
                    </form>
                @endif
                @if ($accepted43)
                    <form method="POST" action="{{ route('finance.gstr3b.rule43.remove', $period->query()) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center min-h-[40px] px-4 rounded-md bg-white ring-1 ring-gray-300 text-gray-800 text-sm font-semibold hover:bg-gray-50">Remove from 4(B)(1)</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif
