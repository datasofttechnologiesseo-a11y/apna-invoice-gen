{{-- Monthly or yearly, and who the GST invoice is for. Needs `months` from the x-data around it. --}}
<fieldset>
    <legend class="font-semibold text-gray-900">{{ $online ? '' : '1. ' }}Choose your plan</legend>
    <div class="mt-3 grid grid-cols-2 gap-3">
        @foreach ($options as $o)
            <label class="relative cursor-pointer">
                <input type="radio" name="months" value="{{ $o['months'] }}" x-model.number="months" class="peer sr-only" @checked($o['months'] === $chosen)>
                <span class="block rounded-lg ring-1 ring-gray-300 px-3 py-3 text-center peer-checked:ring-2 peer-checked:ring-brand-700 peer-checked:bg-brand-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-600">
                    <span class="block text-sm text-gray-600">{{ $o['name'] }}</span>
                    <span class="block mt-0.5 font-display text-2xl font-extrabold text-gray-900 tabular-nums">₹{{ inr($o['amount'], 0) }}</span>
                    <span class="block mt-0.5 text-sm text-gray-600">for {{ $o['label'] }}@if ($o['save']), <strong class="font-semibold text-money-800">save ₹{{ inr($o['save'], 0) }}</strong>@endif</span>
                </span>
            </label>
        @endforeach
    </div>
    <x-input-error :messages="$errors->get('months')" class="mt-2" />
    <p class="mt-2 text-sm text-gray-600">GST included. Both cover all your businesses and your team.</p>
    <p class="mt-1 text-sm text-gray-600"><span x-show="months < {{ config('billing.refund_from_months') }}">The monthly plan is not refundable.</span><span x-show="months >= {{ config('billing.refund_from_months') }}" x-cloak>You can ask for a full refund within {{ config('billing.refund_days') }} days of paying.</span> <a href="{{ route('pages.refund') }}" target="_blank" rel="noopener" class="font-semibold text-brand-700 hover:underline">Refund policy</a></p>
</fieldset>

@if ($billTo)
    <div class="rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-700 ring-1 ring-gray-200">
        Your GST invoice will be made out to <strong class="text-gray-900">{{ $billTo['name'] }}</strong>{{ $billTo['gstin'] ? ', GSTIN ' . $billTo['gstin'] : '' }}{{ $billTo['state'] ? ', ' . $billTo['state'] : '' }}.
        @unless ($billTo['gstin']) Add your GSTIN first if you want to claim the GST. @endunless
        @if (\App\Support\Team::can('company.edit'))<a href="{{ route('company.edit') }}" class="font-semibold text-brand-700 hover:underline">Change it in Company settings</a>@endif
    </div>
@endif
