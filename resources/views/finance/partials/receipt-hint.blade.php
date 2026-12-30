@php $incomeKinds = array_keys(array_filter(config('receipt_categories'), fn ($c) => $c['income'])); @endphp
<p x-show="kind && @js($incomeKinds).includes(kind)" x-cloak class="text-xs text-gray-600">Added to your profit. No GST is charged on it here. Rent, commission and services you charged for need an invoice.</p>
<p x-show="kind && !@js($incomeKinds).includes(kind)" x-cloak class="text-xs text-gray-600">Kept out of your profit, because it is not income.</p>
