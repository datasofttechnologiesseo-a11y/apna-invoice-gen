<x-layouts.admin title="Invoices" subtitle="{{ $invoices->total() }} total · every invoice on the platform">
    @php $statuses = collect(['draft', 'final', 'partially_paid', 'paid', 'cancelled'])->mapWithKeys(fn ($s) => [$s => (new \App\Models\Invoice(['status' => $s]))->statusLabel()]); @endphp
    <x-admin.filters route="admin.invoices" placeholder="Invoice number, business or user" :selects="[
        'period' => ['Any time', \App\Support\AdminList::PERIODS],
        'state' => ['All states', $states],
        'status' => ['All statuses', $statuses],
    ]" />

    @php $tone = ['final' => 'brand', 'partially_paid' => 'accent', 'paid' => 'money', 'cancelled' => 'danger']; @endphp

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
      {{-- Phones, tablets and small laptops: cards (two a row from 768px). --}}
      <ul class="xl:hidden grid md:grid-cols-2 gap-px bg-gray-100">
          @forelse ($invoices as $inv)
              <li class="p-4 bg-white">
                  <div class="flex items-start justify-between gap-3">
                      <div class="min-w-0">
                          <div class="text-sm font-semibold text-gray-900 break-all">{{ $inv->displayNumber() }}</div>
                          <div class="text-xs text-gray-500">Invoice date {{ $inv->invoice_date?->format('d M Y') }}</div>
                      </div>
                      <x-admin.badge :tone="$tone[$inv->status] ?? 'gray'" dot>{{ $inv->statusLabel() }}</x-admin.badge>
                  </div>
                  <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">Grand total</dt>
                          <dd class="tabular-nums font-semibold text-gray-900 break-all">₹{{ rupees($inv->grand_total) }}</dd>
                      </div>
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">Balance</dt>
                          <dd class="tabular-nums break-all {{ (float) $inv->balance > 0 ? 'text-accent-700 font-semibold' : 'text-gray-500' }}">₹{{ rupees($inv->balance) }}</dd>
                      </div>
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">Customer</dt>
                          <dd class="text-gray-700 break-words">{{ $inv->customer?->name ?? '-' }}</dd>
                      </div>
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">Company</dt>
                          <dd class="text-gray-700 break-words">{{ $inv->company?->name ?? '-' }}</dd>
                      </div>
                      <div><dt class="text-xs text-gray-500">Made on</dt><dd><x-admin.when :at="$inv->created_at" /></dd></div>
                      <div><dt class="text-xs text-gray-500">Issued on</dt><dd><x-admin.when :at="$inv->finalized_at" /></dd></div>
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">Location</dt>
                          <dd class="text-gray-700 break-words">{{ $inv->company?->place() ?? 'Not filled yet' }}</dd>
                      </div>
                      <div class="min-w-0">
                          <dt class="text-xs text-gray-500">User</dt>
                          <dd class="break-words"><a href="{{ route('admin.users.show', $inv->user) }}" class="text-brand-700 hover:underline">{{ $inv->user?->name }}</a></dd>
                      </div>
                  </dl>
              </li>
          @empty
              <li class="px-4 py-12 text-center text-gray-500 bg-white md:col-span-2">No invoices match.</li>
          @endforelse
      </ul>

      {{-- Wide screens: the full table. --}}
      <div class="hidden xl:block overflow-x-auto">
        <table class="w-full text-sm min-w-[1120px]">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">Number</th>
                    <th class="px-4 py-3 text-left font-semibold">User</th>
                    <th class="px-4 py-3 text-left font-semibold">Business and location</th>
                    <th class="px-4 py-3 text-left font-semibold">Customer</th>
                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                    <th class="px-4 py-3 text-right font-semibold">Grand total</th>
                    <th class="px-4 py-3 text-right font-semibold">Balance</th>
                    <th class="px-4 py-3 text-left font-semibold">Made on</th>
                    <th class="px-4 py-3 text-left font-semibold">Issued on</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($invoices as $inv)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><div class="text-xs text-gray-900">{{ $inv->displayNumber() }}</div><div class="text-xs text-gray-500 whitespace-nowrap">Dated {{ $inv->invoice_date?->format('d M Y') }}</div></td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.users.show', $inv->user) }}" class="text-brand-700 hover:underline text-sm">{{ $inv->user?->name }}</a>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $inv->company?->name ?? '-' }}<div class="text-xs text-gray-500">{{ $inv->company?->place() ?? 'Location not filled yet' }}</div></td>
                        <td class="px-4 py-3 text-gray-700">{{ $inv->customer?->name ?? '-' }}</td>
                        <td class="px-4 py-3"><x-admin.badge :tone="$tone[$inv->status] ?? 'gray'" dot>{{ $inv->statusLabel() }}</x-admin.badge></td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold">₹{{ rupees($inv->grand_total) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums {{ (float) $inv->balance > 0 ? 'text-accent-700 font-semibold' : 'text-gray-500' }}">₹{{ rupees($inv->balance) }}</td>
                        <td class="px-4 py-3"><x-admin.when :at="$inv->created_at" /></td>
                        <td class="px-4 py-3"><x-admin.when :at="$inv->finalized_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-5 py-12 text-center text-gray-500">No invoices match.</td></tr>
                @endforelse
            </tbody>
        </table>
      </div>
    </div>

    <div class="mt-4 max-sm:[&_a]:min-h-[40px] max-sm:[&_span]:min-h-[40px]">{{ $invoices->links() }}</div>
</x-layouts.admin>
