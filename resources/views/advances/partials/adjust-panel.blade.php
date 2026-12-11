{{--
    Invoice page: set an advance already received from this customer against
    the invoice. Shown only when the invoice is issued with a balance and the
    customer has advances left. Needs $invoice, $card, $btnSecondary.
--}}
@php
    $openAdvances = $invoice->customer ? app(\App\Services\CustomerAdvances::class)->openFor($invoice->customer) : collect();
@endphp
@if ($openAdvances->isNotEmpty())
    @php
        $first = $openAdvances->first();
        $suggest = min($first->remaining(), (float) $invoice->balance);
    @endphp
    <form id="adjust-advance" method="POST" action="{{ route('invoices.advances.adjust', $invoice) }}" class="{{ $card }} p-4 space-y-3 scroll-mt-24"
          x-data="{ left: @js($openAdvances->mapWithKeys(fn ($a) => [$a->id => $a->remaining()])), pick: @js((string) $first->id), amount: @js(plain_amount($suggest)), balance: @js((float) $invoice->balance) }">
        @csrf
        <div class="flex items-baseline justify-between gap-2">
            <h2 class="font-semibold text-gray-900">Adjust advance</h2>
            <div class="text-sm text-gray-600">Unused <span class="font-mono font-semibold text-gray-900 tabular-nums">₹{{ inr($openAdvances->sum(fn ($a) => $a->remaining())) }}</span></div>
        </div>
        <div>
            <label for="adv-pick" class="block text-sm font-medium text-gray-700">Advance</label>
            <select id="adv-pick" name="customer_advance_id" x-model="pick" @change="amount = Math.min(left[pick], balance).toFixed(2)" class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm">
                @foreach ($openAdvances as $a)
                    <option value="{{ $a->id }}">{{ $a->voucher_number }} of {{ $a->received_on->format('d M Y') }}: ₹{{ inr($a->remaining()) }} left</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="adv-amount" class="block text-sm font-medium text-gray-700">Amount to adjust (₹)</label>
            <input id="adv-amount" type="number" name="amount" step="any" min="0.01" x-model="amount" required class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-right font-mono">
            <p class="mt-1 text-xs text-gray-500">Booked as a receipt on this invoice, dated the invoice date (or today, if that month's GSTR-1 is already filed). Any GST paid on the advance is taken back in that month's GSTR-1 (Table 11B).</p>
        </div>
        <button type="submit" class="w-full {{ $btnSecondary }}">Adjust advance</button>
    </form>
@endif
