{{-- Per-line extras under the GST rate, inside the invoice form's x-for
     (item, idx). The values are posted by hidden inputs beside the discount
     ones, so these controls carry no name.
     - At 0%: nil rated, exempt or non-GST (GSTR-1 Table 8, GSTR-3B 3.1(c)/(e)).
     - Compensation cess %, for the slabs that still carry it.
     - A soft warning on the 12% and 28% slabs GST 2.0 retired for most goods. --}}
@if (\App\Support\TaxCategory::columnsReady())
    @php $mobile = $mobile ?? false; @endphp
    <div x-show="atZeroRate(item)" x-cloak class="{{ $mobile ? 'mt-2 flex items-center gap-2 text-sm' : 'mt-1' }}">
        @if ($mobile)
            <span class="text-gray-700">Tax type</span>
        @endif
        <select x-model="item.tax_category" @change="recompute()" :aria-label="`Tax type for line item ${idx + 1}`"
                class="{{ $mobile ? 'flex-1 h-10' : 'w-20 h-8 text-xs px-1' }} border-gray-300 rounded-md focus:border-brand-600 focus:ring-brand-600 {{ $mobile ? 'text-sm' : '' }}">
            <option value="nil">Nil rated</option>
            <option value="exempt">Exempt</option>
            <option value="non_gst">Non-GST</option>
        </select>
    </div>
    <div x-show="showCess(item)" x-cloak class="{{ $mobile ? 'mt-2 flex items-center gap-2 text-sm' : 'mt-1' }}">
        @if ($mobile)
            <span class="text-gray-700">Cess %</span>
        @endif
        <input type="number" step="any" min="0" max="400" inputmode="decimal" placeholder="Cess %"
               x-model.number="item.cess_rate" @input="recompute()" :aria-label="`Cess percent for line item ${idx + 1}`"
               class="{{ $mobile ? 'w-24 h-10 text-sm' : 'w-20 h-8 text-xs px-1' }} border-gray-300 rounded-md text-right focus:border-brand-600 focus:ring-brand-600">
    </div>
    <p x-show="retiredSlab(item)" x-cloak class="{{ $mobile ? 'mt-1.5' : 'mt-1 w-28' }} text-xs font-semibold text-accent-800">
        Since 22 Sep 2025 most goods moved from 12% to 5% and from 28% to 18% or 40%. Bricks and roofing tiles can still be 12%. Check the rate for this HSN.
    </p>
@endif
