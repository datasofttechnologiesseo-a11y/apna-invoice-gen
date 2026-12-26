<x-app-layout :title="$product->exists ? 'Edit item' : 'New item'">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Items', 'href' => route('products.index')],
            ['label' => $product->exists ? $product->name : 'New item'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">
            {{ $product->exists ? 'Edit item' : 'New item' }}
        </h1>
    </x-slot>

    @php
        // HSN is mandated by Rule 46(g) only when the supplier (this company) is
        // GST-registered. For un-registered dealers the catalogue field is optional.
        $hsnRequired = ! empty($company?->gstin ?? null);
    @endphp

    <div class="py-6 sm:py-10">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}"
                  x-data="{ kind: @js(old('kind', $product->kind ?: 'goods')), track: @js((bool) old('track_stock', $product->track_stock)) }"
                  class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
                @csrf
                @if ($product->exists) @method('PATCH') @endif

                @if ($errors->any())
                    <div class="m-4 sm:m-6 mb-0 sm:mb-0 p-3 rounded-lg bg-danger-50 border border-danger-200 text-danger-800 text-sm" role="alert">
                        Check the fields marked in red.
                    </div>
                @endif

                {{-- Section: Item details --}}
                <section class="p-4 sm:p-8 border-b border-gray-100">
                    <h2 class="text-sm font-bold text-gray-900">Item details</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Suggested on invoices as you type.</p>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="md:col-span-2">
                            <x-input-label for="name" value="Item name *" />
                            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $product->name)" required autofocus placeholder="e.g. OPC 53 Grade Cement" />
                            <x-input-error :messages="$errors->get('name')" for="name" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="kind" value="Kind *" />
                            <select id="kind" name="kind" required x-model="kind" @error('kind') aria-invalid="true" aria-describedby="kind-error" @enderror class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                @foreach (config('uqc_units.kinds') as $value => $label)
                                    <option value="{{ $value }}" @selected(old('kind', $product->kind) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-500 mt-1">Goods use HSN. Services use SAC (6 digits starting with 99).</p>
                            <x-input-error :messages="$errors->get('kind')" for="kind" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="sku" value="Item code or barcode (optional)" />
                            <x-text-input id="sku" name="sku" type="text" class="mt-1 block w-full font-mono" :value="old('sku', $product->sku)" maxlength="60" placeholder="e.g. CEMENT-50KG" />
                            <x-input-error :messages="$errors->get('sku')" for="sku" class="mt-1" />
                        </div>
                        <div class="md:col-span-2">
                            <x-input-label for="description" value="Description (optional, shown on invoice)" />
                            <textarea id="description" name="description" rows="3" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600" maxlength="1000" @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ old('description', $product->description) }}</textarea>
                            <x-input-error :messages="$errors->get('description')" for="description" class="mt-1" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="inline-flex items-center gap-2">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active ?? true)) class="rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                                <span class="text-sm text-gray-700">Active (offered on new invoices)</span>
                            </label>
                        </div>
                    </div>
                </section>

                {{-- Section: Tax & pricing --}}
                <section class="p-4 sm:p-8">
                    <h2 class="text-sm font-bold text-gray-900">Tax &amp; pricing</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Defaults for the invoice line. Can be changed on each invoice.</p>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <x-input-label for="hsn_sac" :value="'HSN / SAC code' . ($hsnRequired ? ' *' : ' (optional)')" />
                                @include('partials.hsn-search-link', ['label' => 'Search on GST portal'])
                            </div>
                            <x-text-input id="hsn_sac" name="hsn_sac" type="text" class="mt-1 block w-full font-mono" :value="old('hsn_sac', $product->hsn_sac)" :required="$hsnRequired" pattern="[0-9]{4,8}" inputmode="numeric" placeholder="e.g. 25232910" />
                            <p class="text-xs text-gray-500 mt-1">
                                @if ($hsnRequired)
                                    4 digits (turnover &lt; ₹5 Cr) · 6 digits (&gt; ₹5 Cr) · 8 digits for exports.
                                @else
                                    Optional, as your business is not GST-registered.
                                @endif
                            </p>
                            <x-input-error :messages="$errors->get('hsn_sac')" for="hsn_sac" class="mt-1" />
                        </div>
                        {{-- Searchable UQC picker: type to filter the 30+ codes by
                             code or name (e.g. "kg", "litre"). A hidden input submits
                             the chosen code; only a valid code can be committed, so the
                             server-side Rule::in still holds. --}}
                        <div x-data='uqcPicker(@json(config("uqc_units.codes")), @json(old("unit", $product->unit ?: "NOS")))'>
                            <x-input-label for="unit_search" value="Unit (UQC) *" />
                            <input type="hidden" name="unit" :value="selected">
                            <div class="relative mt-1" @click.outside="open = false">
                                <input id="unit_search" type="text" x-model="search" autocomplete="off"
                                       @focus="open = true" @click="open = true"
                                       @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                                       @keydown.enter.prevent="pick(filtered[highlight])" @keydown.escape="open = false; syncLabel()"
                                       @blur="setTimeout(() => { open = false; syncLabel() }, 150)"
                                       placeholder="Type a unit, e.g. kg, litre, box"
                                       class="block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                <div x-show="open" x-cloak class="absolute z-30 mt-1 w-full max-h-60 overflow-y-auto bg-white border border-gray-200 rounded-md shadow-lg">
                                    <template x-for="(u, i) in filtered" :key="u.code">
                                        <button type="button" @click="pick(u)" @mouseenter="highlight = i"
                                                class="block w-full text-left px-3 py-2 text-sm"
                                                :class="i === highlight ? 'bg-brand-50 text-brand-700' : 'text-gray-700 hover:bg-gray-50'"
                                                x-text="u.label"></button>
                                    </template>
                                    <div x-show="filtered.length === 0" class="px-3 py-2 text-sm text-gray-500">No matching unit</div>
                                </div>
                            </div>
                            <x-input-error :messages="$errors->get('unit')" for="unit" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="rate" value="Sale price (₹, pre-tax) *" />
                            <x-text-input inputmode="decimal" id="rate" name="rate" type="number" step="any" min="0" class="mt-1 block w-full" :value="plain_amount(old('rate', $product->rate ?? 0))" required />
                            <x-input-error :messages="$errors->get('rate')" for="rate" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="gst_rate" value="Default GST% *" />
                            <select id="gst_rate" name="gst_rate" required @error('gst_rate') aria-invalid="true" aria-describedby="gst_rate-error" @enderror class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                @foreach (config('gst.rates') as $r)
                                    <option value="{{ $r['value'] }}" @selected((float) old('gst_rate', $product->gst_rate ?? 18) === (float) $r['value']) title="{{ $r['note'] }}">{{ $r['label'] }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('gst_rate')" for="gst_rate" class="mt-1" />
                        </div>
                        @if (\App\Support\TaxCategory::columnsReady())
                            {{-- Nil rated, exempt and non-GST are reported apart in GSTR-1 Table 8 and GSTR-3B 3.1(c) and (e). --}}
                            <div>
                                <x-input-label for="tax_category" value="Tax type" />
                                <select id="tax_category" name="tax_category" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                    @foreach (\App\Support\TaxCategory::labels() as $value => $label)
                                        <option value="{{ $value }}" @selected(old('tax_category', $product->tax_category ?? 'taxable') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-xs text-gray-500">Nil rated, exempt and non-GST items are billed at 0%.</p>
                                <x-input-error :messages="$errors->get('tax_category')" for="tax_category" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label for="cess_rate" value="Compensation cess %" />
                                <x-text-input inputmode="decimal" id="cess_rate" name="cess_rate" type="number" step="any" min="0" max="400" class="mt-1 block w-full" :value="old('cess_rate', (float) ($product->cess_rate ?? 0) ?: '')" placeholder="0" />
                                <p class="mt-1 text-xs text-gray-500">Only for supplies made before 1 February 2026, when the cess ended.</p>
                                <x-input-error :messages="$errors->get('cess_rate')" for="cess_rate" class="mt-1" />
                            </div>
                            @if (\App\Support\TaxCategory::perUnitCessReady())
                                <div>
                                    <x-input-label for="cess_per_unit" value="Cess per unit (₹)" />
                                    <x-text-input inputmode="decimal" id="cess_per_unit" name="cess_per_unit" type="number" step="any" min="0" class="mt-1 block w-full" :value="old('cess_per_unit', (float) ($product->cess_per_unit ?? 0) ?: '')" placeholder="0" />
                                    <p class="mt-1 text-xs text-gray-500">A fixed cess for each unit sold, such as ₹400 a tonne on coal. Added to the cess % if both are set.</p>
                                    <x-input-error :messages="$errors->get('cess_per_unit')" for="cess_per_unit" class="mt-1" />
                                </div>
                            @endif
                        @endif
                    </div>
                </section>

                {{-- Section: Stock (goods only; off by default) --}}
                <section id="stock" x-show="kind === 'goods'" class="p-4 sm:p-8 border-t border-gray-100 scroll-mt-20">
                    <div class="flex items-start justify-between gap-4 flex-wrap">
                        <div>
                            <h2 class="text-sm font-bold text-gray-900">Stock</h2>
                            <p class="text-xs text-gray-500 mt-0.5">Optional. Issued invoices reduce stock; purchase invoices add to it.</p>
                        </div>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="track_stock" value="0">
                            <input type="checkbox" name="track_stock" value="1" x-model="track" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                            <span class="text-sm font-semibold text-gray-800">Track stock for this item</span>
                        </label>
                    </div>
                    <div x-show="track" x-cloak class="mt-5 grid grid-cols-1 md:grid-cols-3 gap-5">
                        <div>
                            <x-input-label for="opening_stock" value="Opening stock" />
                            <x-text-input inputmode="decimal" id="opening_stock" name="opening_stock" type="number" step="any" min="0" class="mt-1 block w-full"
                                          :value="old('opening_stock', $product->exists ? (0 + (float) $product->opening_stock) : 0)" />
                            @if ($product->exists && $product->track_stock && $product->stockMovements()->exists())
                                {{-- Changing the opening figure after bills have moved stock shifts every balance since. --}}
                                <p class="text-xs text-gray-500 mt-1">What you started with. To fix today's figure, <a href="{{ route('products.stock', ['product' => $product, 'mode' => 'count']) }}#adjust" class="font-semibold text-brand-700 hover:underline">enter a stock count</a> instead.</p>
                            @else
                                <p class="text-xs text-gray-500 mt-1">Quantity on hand today, before any new bill.</p>
                            @endif
                            <x-input-error :messages="$errors->get('opening_stock')" for="opening_stock" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="low_stock_level" value="Low stock alert at" />
                            <x-text-input inputmode="decimal" id="low_stock_level" name="low_stock_level" type="number" step="any" min="0" class="mt-1 block w-full"
                                          :value="old('low_stock_level', $product->low_stock_level !== null ? 0 + (float) $product->low_stock_level : '')" placeholder="e.g. 5" />
                            <p class="text-xs text-gray-500 mt-1">Leave blank for no warning.</p>
                            <x-input-error :messages="$errors->get('low_stock_level')" for="low_stock_level" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="purchase_rate" value="Purchase price (₹, pre-tax)" />
                            <x-text-input inputmode="decimal" id="purchase_rate" name="purchase_rate" type="number" step="any" min="0" class="mt-1 block w-full"
                                          :value="plain_amount(old('purchase_rate', $product->purchase_rate))" placeholder="Optional" />
                            <p class="text-xs text-gray-500 mt-1">Used to value stock. If blank, the sale price is used.</p>
                            <x-input-error :messages="$errors->get('purchase_rate')" for="purchase_rate" class="mt-1" />
                        </div>
                        @if ($product->exists && $product->track_stock)
                            <div class="md:col-span-3 text-sm">
                                In stock now: <strong class="tabular-nums">{{ 0 + $product->stockOnHand() }} {{ $product->unit }}</strong>
                                · <a href="{{ route('products.stock', $product) }}" class="text-brand-700 hover:underline font-semibold">Stock history and adjustments</a>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Action bar --}}
                <div class="px-4 sm:px-8 py-4 bg-gray-50 border-t border-gray-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
                    <a href="{{ route('products.index') }}" class="inline-flex items-center justify-center h-10 px-4 bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 text-sm font-semibold rounded-md">Cancel</a>
                    <x-primary-button class="h-10">{{ $product->exists ? 'Save changes' : 'Save item' }}</x-primary-button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        function uqcPicker(codes, initial) {
            const labelFor = (code) => (codes.find(u => u.code === code) || {}).label || '';
            return {
                codes,
                open: false,
                highlight: 0,
                selected: initial || 'NOS',
                search: labelFor(initial || 'NOS'),
                get filtered() {
                    const q = this.search.trim().toLowerCase();
                    // While a valid selection's label is shown verbatim, list everything.
                    if (!q || q === labelFor(this.selected).toLowerCase()) return this.codes;
                    return this.codes.filter(u =>
                        u.code.toLowerCase().includes(q) || u.label.toLowerCase().includes(q));
                },
                move(dir) {
                    this.open = true;
                    const len = this.filtered.length;
                    if (len) this.highlight = (this.highlight + dir + len) % len;
                },
                pick(u) {
                    if (!u) return;
                    this.selected = u.code;
                    this.search = u.label;
                    this.open = false;
                    this.highlight = 0;
                },
                // On blur/escape, snap the text back to the committed code's label so
                // a half-typed, invalid value can never be submitted.
                syncLabel() {
                    this.search = labelFor(this.selected);
                },
            };
        }
    </script>
    @endpush
</x-app-layout>
