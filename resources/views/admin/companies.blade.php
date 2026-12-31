<x-layouts.admin title="Companies" subtitle="{{ $companies->total() }} total · every business on the platform">
    <x-admin.filters route="admin.companies" placeholder="Business name, GSTIN or city" :selects="[
        'period' => ['Added any time', \App\Support\AdminList::PERIODS],
        'state' => ['All states', $states],
    ]" />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
      {{-- Phones, tablets and small laptops: cards (two a row from 768px). --}}
      <ul class="xl:hidden grid md:grid-cols-2 gap-px bg-gray-100">
          @forelse ($companies as $co)
              <li class="p-4 bg-white">
                  <div class="flex items-start justify-between gap-3">
                      <div class="min-w-0">
                          <div class="font-medium text-gray-900 break-words">{{ $co->name }}</div>
                          @if ($co->gstin)
                              <div class="text-xs text-gray-500 font-mono">{{ $co->gstin }}</div>
                          @endif
                      </div>
                      @if ($co->onboarded_at)
                          <span class="shrink-0 text-xs px-2 py-0.5 rounded bg-money-100 text-money-700 font-semibold whitespace-nowrap">✓ Onboarded</span>
                      @else
                          <span class="shrink-0 text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-600 font-semibold">Pending</span>
                      @endif
                  </div>
                  <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                      <div class="col-span-2 min-w-0">
                          <dt class="text-xs text-gray-500">Owner</dt>
                          <dd>
                              <a href="{{ route('admin.users.show', $co->user) }}" class="text-brand-700 hover:underline">{{ $co->user?->name }}</a>
                              <div class="text-xs text-gray-500 break-all">{{ $co->user?->email }}</div>
                          </dd>
                      </div>
                      <div class="col-span-2">
                          <dt class="text-xs text-gray-500">Location</dt>
                          <dd class="text-gray-700">{{ $co->place() ?? 'Not filled yet' }}{{ $co->postal_code ? ' ' . $co->postal_code : '' }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Customers</dt>
                          <dd class="font-mono tabular-nums text-gray-700">{{ $co->customers_count }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Invoices</dt>
                          <dd class="font-mono tabular-nums text-gray-700">{{ $co->invoices_count }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Created</dt>
                          <dd><x-admin.when :at="$co->created_at" /></dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Latest invoice</dt>
                          <dd><x-admin.when :at="$co->invoices_max_created_at" /></dd>
                      </div>
                  </dl>
              </li>
          @empty
              <li class="px-4 py-12 text-center text-gray-500 bg-white md:col-span-2">No companies match.</li>
          @endforelse
      </ul>

      {{-- Wide screens: the full table. --}}
      <div class="hidden xl:block overflow-x-auto">
        <table class="w-full text-sm min-w-[960px]">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th class="px-5 py-3 text-left font-semibold">Company</th>
                    <th class="px-5 py-3 text-left font-semibold">Owner</th>
                    <th class="px-5 py-3 text-left font-semibold">Location</th>
                    <th class="px-5 py-3 text-right font-semibold">Customers</th>
                    <th class="px-5 py-3 text-right font-semibold">Invoices</th>
                    <th class="px-5 py-3 text-left font-semibold">Onboarded</th>
                    <th class="px-5 py-3 text-left font-semibold">Created</th>
                    <th class="px-5 py-3 text-left font-semibold">Latest invoice</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($companies as $co)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <div class="font-medium text-gray-900">{{ $co->name }}</div>
                            @if ($co->gstin)
                                <div class="text-xs text-gray-500 font-mono">{{ $co->gstin }}</div>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.users.show', $co->user) }}" class="text-brand-700 hover:underline text-sm">{{ $co->user?->name }}</a>
                            <div class="text-xs text-gray-500 truncate">{{ $co->user?->email }}</div>
                        </td>
                        <td class="px-5 py-3 text-sm text-gray-700">
                            {{ $co->place() ?? 'Not filled yet' }}{{ $co->postal_code ? ' ' . $co->postal_code : '' }}
                        </td>
                        <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $co->customers_count }}</td>
                        <td class="px-5 py-3 text-right font-mono tabular-nums">{{ $co->invoices_count }}</td>
                        <td class="px-5 py-3">
                            @if ($co->onboarded_at)
                                <span class="text-xs px-2 py-0.5 rounded bg-money-100 text-money-700 font-semibold whitespace-nowrap">✓ Onboarded</span>
                            @else
                                <span class="text-xs px-2 py-0.5 rounded bg-gray-100 text-gray-600 font-semibold">Pending</span>
                            @endif
                        </td>
                        <td class="px-5 py-3"><x-admin.when :at="$co->created_at" /></td>
                        <td class="px-5 py-3"><x-admin.when :at="$co->invoices_max_created_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-12 text-center text-gray-500">No companies match.</td></tr>
                @endforelse
            </tbody>
        </table>
      </div>
    </div>

    <div class="mt-4 max-sm:[&_a]:min-h-[40px] max-sm:[&_span]:min-h-[40px]">{{ $companies->links() }}</div>
</x-layouts.admin>
