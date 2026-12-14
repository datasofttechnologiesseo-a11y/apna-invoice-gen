{{--
    Shown on a new invoice, quotation, purchase invoice or cash memo form
    when it was filled from a spoken sentence. Says what was heard and what
    to check, and offers the other reading of the price (each or all, GST on
    top or included) without speaking again.
--}}
@php
    $kind = $spoken['kind'] ?? 'invoice';
    // The party picked by a "Use …" link travels as the form's own query: vendor_id on a purchase.
    $partyParam = $kind === 'purchase' ? 'vendor_id' : 'customer_id';
    $keep = array_filter([
        'spoken' => $spoken['token'],
        'amount' => in_array(request('amount'), ['each', 'total'], true) ? request('amount') : null,
        'gst' => in_array(request('gst'), ['included', 'extra'], true) ? request('gst') : null,
        $partyParam => ($spoken['picked_customer'] ?? null) && $spoken['picked_customer'] !== $spoken['customer']['id'] ? $spoken['picked_customer'] : null,
    ]);
    $again = fn (array $with) => route(\App\Http\Controllers\SpokenBillController::FORMS[$kind], array_filter(array_merge($keep, $with)));
    // A cash memo's seller is written by hand: there is no list to add a new name to.
    $newName = $kind !== 'cash_memo' && $spoken['customer']['is_new'] && ! ($spoken['picked_customer'] ?? null) ? $spoken['customer']['name'] : null;
    $docName = ['invoice' => 'Bill', 'quotation' => \Illuminate\Support\Str::ucfirst($docWord ?? 'quotation'), 'purchase' => 'Purchase invoice', 'cash_memo' => 'Cash memo'][$kind];
    $priced = collect($spoken['lines'])->first(fn ($l) => $l['amount_said'] !== null && $l['quantity'] != 1);
    $qty = $priced ? rtrim(rtrim(number_format((float) $priced['quantity'], 3, '.', ''), '0'), '.') : null;
    $switchLink = 'font-semibold text-brand-700 hover:text-brand-800 underline underline-offset-2';
@endphp
<div class="p-4 bg-brand-50 border border-brand-200 text-gray-800 rounded-xl text-sm space-y-3" data-spoken-notice
     x-data="{ added: false }" @customer-added.window="added = true">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
        <div class="min-w-0">
            <div class="font-semibold text-gray-900">{{ $docName }} filled from what you said. Check it, then save.</div>
            <div class="mt-0.5 text-gray-700 break-words">Heard: “{{ $spoken['heard'] }}”</div>
        </div>
        <button type="button" @click="$dispatch('open-speak-bill')"
                class="self-start shrink-0 inline-flex items-center gap-1.5 min-h-[40px] px-3 text-sm font-semibold text-brand-700 hover:text-brand-800 bg-white hover:bg-brand-100 ring-1 ring-inset ring-brand-200 rounded-md transition">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z"/></svg>
            Speak again
        </button>
    </div>

    @if ($newName)
        <div x-show="! added" class="p-3 bg-white border border-brand-200 rounded-lg">
            <div class="font-medium text-gray-900">{{ $newName }} is not in your {{ $kind === 'purchase' ? 'vendors' : 'customers' }} yet.</div>
            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                @if ($kind === 'purchase')
                    {{-- The new vendor box under Vendor is open with the name filled in. --}}
                    <span class="text-gray-700">The name is filled in under Vendor. Press <strong>Save vendor</strong> there.</span>
                @else
                <button type="button"
                        @click="$dispatch('open-quick-customer', { name: @js($newName), state_id: @js($spoken['customer']['state_id']) })"
                        class="inline-flex items-center min-h-[40px] px-4 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-md shadow-sm transition">
                    Add {{ \Illuminate\Support\Str::limit($newName, 30) }}
                </button>
                @endif
                @foreach ($spoken['customer']['suggestions'] as $s)
                    <a href="{{ $again([$partyParam => $s['id']]) }}" class="{{ $switchLink }} inline-flex items-center min-h-[40px]">Use {{ $s['name'] }}</a>
                @endforeach
            </div>
        </div>
    @endif

    @if (($spoken['amount']['can_switch'] && $priced) || $spoken['amount']['can_switch_gst'])
        <ul class="space-y-1.5">
            @if ($spoken['amount']['can_switch'] && $priced)
                <li>
                    @if ($priced['amount_is'] === 'each')
                        ₹{{ inr($priced['amount_said']) }} is taken as the price of each.
                        <a href="{{ $again(['amount' => 'total']) }}" class="{{ $switchLink }}">It is the price of all {{ $qty }}</a>
                    @else
                        ₹{{ inr($priced['amount_said']) }} is taken as the price of all {{ $qty }}.
                        <a href="{{ $again(['amount' => 'each']) }}" class="{{ $switchLink }}">It is the price of each</a>
                    @endif
                </li>
            @endif
            @if ($spoken['amount']['can_switch_gst'])
                <li>
                    @if ($spoken['gst']['included'])
                        The price is taken as including GST.
                        <a href="{{ $again(['gst' => 'extra']) }}" class="{{ $switchLink }}">Add GST on top</a>
                    @else
                        GST is added on top of the price.
                        <a href="{{ $again(['gst' => 'included']) }}" class="{{ $switchLink }}">The price already includes GST</a>
                    @endif
                </li>
            @endif
        </ul>
    @endif

    @if ($spoken['notes'])
        <ul class="list-disc pl-5 space-y-0.5 text-gray-700">
            @foreach ($spoken['notes'] as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
    @endif
</div>
