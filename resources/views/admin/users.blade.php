<x-layouts.admin title="Users" subtitle="{{ $users->total() }} total · everyone on the platform">
    <x-slot:action>
        {{-- Download: the same people the list below shows. --}}
        @php $narrow = request()->only(['search', 'period', 'state', 'activity']); @endphp
        <div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false">
            <button type="button" @click="open = !open" :aria-expanded="open"
                    class="inline-flex items-center gap-1.5 min-h-[40px] px-3 rounded-md bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Download
            </button>
            <div x-show="open" x-cloak x-transition
                 class="absolute right-0 z-20 mt-1 w-56 rounded-lg bg-white shadow-lg ring-1 ring-black/10 py-1 text-sm">
                <div class="px-3 pt-1.5 pb-1 text-xs font-semibold text-gray-500">Verified users</div>
                <a href="{{ route('admin.users.export', array_filter(['format' => 'xlsx', ...$narrow])) }}" class="block px-3 py-2 text-gray-700 hover:bg-gray-50">Excel (.xlsx)</a>
                <a href="{{ route('admin.users.export', array_filter(['format' => 'csv', ...$narrow])) }}" class="block px-3 py-2 text-gray-700 hover:bg-gray-50">CSV</a>
                <div class="my-1 border-t border-gray-100"></div>
                <div class="px-3 pt-1.5 pb-1 text-xs font-semibold text-gray-500">All users</div>
                <a href="{{ route('admin.users.export', array_filter(['format' => 'xlsx', 'scope' => 'all', ...$narrow])) }}" class="block px-3 py-2 text-gray-700 hover:bg-gray-50">Excel (.xlsx)</a>
                <a href="{{ route('admin.users.export', array_filter(['format' => 'csv', 'scope' => 'all', ...$narrow])) }}" class="block px-3 py-2 text-gray-700 hover:bg-gray-50">CSV</a>
            </div>
        </div>
    </x-slot:action>

    <x-admin.filters route="admin.users" placeholder="Name, email, mobile, business or city" :selects="[
        'period' => ['Registered any time', \App\Support\AdminList::PERIODS],
        'state' => ['All states', $states],
        'activity' => ['With or without invoices', \App\Support\AdminList::ACTIVITY],
        'sort' => ['Sort by', \App\Support\AdminList::SORTS],
    ]" />

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
      {{-- Phones, tablets and small laptops: cards (two a row from 768px). --}}
      <ul class="xl:hidden grid md:grid-cols-2 gap-px bg-gray-100">
          @forelse ($users as $u)
              <li class="p-4 bg-white">
                  <div class="flex items-start gap-3">
                      <div class="w-9 h-9 rounded-full bg-gradient-to-br from-brand-700 to-brand-800 text-white font-bold flex items-center justify-center text-xs flex-shrink-0">{{ strtoupper(substr($u->name, 0, 1)) }}</div>
                      <div class="min-w-0 flex-1">
                          <div class="font-medium text-gray-900 flex items-center gap-1.5 flex-wrap">
                              <span class="break-words">{{ $u->name }}</span>
                              @if ($u->isSuperAdmin())<span class="text-xs px-1.5 py-0.5 rounded bg-brand-100 text-brand-800 font-semibold">Super admin</span>@endif
                              @if ($u->email_verified_at)<span class="text-xs px-1.5 py-0.5 rounded bg-money-100 text-money-700 font-semibold">✓ Verified</span>@endif
                          </div>
                          <div class="text-xs text-gray-500 break-all">{{ $u->email }}</div>
                          @if ($u->phone)
                              <div class="text-xs text-gray-500 font-mono">{{ $u->phone }}</div>
                          @endif
                      </div>
                  </div>
                  <dl class="mt-3 grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
                      <div>
                          <dt class="text-xs text-gray-500">Companies</dt>
                          <dd class="font-mono tabular-nums text-gray-700">{{ $u->companies_count }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Customers</dt>
                          <dd class="font-mono tabular-nums text-gray-700">{{ $u->customers_count }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Invoices</dt>
                          <dd class="font-mono tabular-nums text-gray-700">{{ $u->invoices_count }}</dd>
                      </div>
                      <div>
                          <dt class="text-xs text-gray-500">Revenue</dt>
                          <dd class="font-mono tabular-nums font-semibold text-gray-900 break-all">₹{{ rupees((float) $u->revenue) }}</dd>
                      </div>
                  </dl>
                  <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-sm">
                      <div><dt class="text-xs text-gray-500">Registered</dt><dd><x-admin.when :at="$u->created_at" /></dd></div>
                      <div class="min-w-0"><dt class="text-xs text-gray-500">Location</dt><dd class="text-gray-900 break-words">{{ $u->mainCompany()?->place() ?? 'Not filled yet' }}</dd></div>
                      <div><dt class="text-xs text-gray-500">First invoice</dt><dd><x-admin.when :at="$u->invoices_min_created_at" /></dd></div>
                      <div><dt class="text-xs text-gray-500">Latest invoice</dt><dd><x-admin.when :at="$u->invoices_max_created_at" /></dd></div>
                  </dl>
                  <div class="mt-3 flex flex-wrap items-center gap-2">
                      <a href="{{ route('admin.users.show', $u) }}" class="inline-flex items-center min-h-[40px] px-3 rounded-md ring-1 ring-gray-200 text-brand-700 text-sm font-medium hover:bg-gray-50">View</a>
                      @if (! $u->isSuperAdmin() && $u->id !== auth()->id())
                          <form method="POST" action="{{ route('admin.users.impersonate', $u) }}"
                                onsubmit="return confirm(@js('Log in as ' . $u->name . '? You can return to your own account anytime using the banner at the top.'))">
                              @csrf
                              <button class="inline-flex items-center min-h-[40px] px-3 bg-accent-100 hover:bg-accent-200 text-accent-800 text-sm font-semibold rounded-md transition" title="Log in as this user">Impersonate</button>
                          </form>
                      @endif
                  </div>
              </li>
          @empty
              <li class="px-4 py-12 text-center text-gray-500 bg-white md:col-span-2">No users match.</li>
          @endforelse
      </ul>

      {{-- Wide screens: the full table. --}}
      <div class="hidden xl:block overflow-x-auto">
        <table class="w-full text-sm min-w-[1080px]">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold">User</th>
                    <th class="px-4 py-3 text-left font-semibold">Registered</th>
                    <th class="px-4 py-3 text-left font-semibold">Location</th>
                    <th class="px-4 py-3 text-left font-semibold">First invoice</th>
                    <th class="px-4 py-3 text-left font-semibold">Latest invoice</th>
                    <th class="px-4 py-3 text-right font-semibold">Invoices</th>
                    <th class="px-4 py-3 text-right font-semibold">Revenue</th>
                    <th class="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($users as $u)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-brand-700 to-brand-800 text-white font-bold flex items-center justify-center text-xs flex-shrink-0">{{ strtoupper(substr($u->name, 0, 1)) }}</div>
                                <div class="min-w-0">
                                    <div class="font-medium text-gray-900 flex items-center gap-1.5 flex-wrap">
                                        {{ $u->name }}
                                        @if ($u->isSuperAdmin())<span class="text-xs px-1.5 py-0.5 rounded bg-brand-100 text-brand-800 font-semibold">Super admin</span>@endif
                                        @if ($u->email_verified_at)<span class="text-xs px-1.5 py-0.5 rounded bg-money-100 text-money-700 font-semibold">✓ Verified</span>@endif
                                    </div>
                                    <div class="text-xs text-gray-500 truncate">{{ $u->email }}</div>
                                    @if ($u->phone)
                                        <div class="text-xs text-gray-500 font-mono">{{ $u->phone }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3"><x-admin.when :at="$u->created_at" /></td>
                        <td class="px-4 py-3 text-gray-700">{{ $u->mainCompany()?->place() ?? 'Not filled yet' }}</td>
                        <td class="px-4 py-3"><x-admin.when :at="$u->invoices_min_created_at" /></td>
                        <td class="px-4 py-3"><x-admin.when :at="$u->invoices_max_created_at" /></td>
                        <td class="px-4 py-3 text-right font-mono tabular-nums text-gray-700">{{ $u->invoices_count }}</td>
                        <td class="px-4 py-3 text-right font-mono tabular-nums font-semibold text-gray-900">₹{{ rupees((float) $u->revenue) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.users.show', $u) }}" class="text-brand-700 hover:underline text-sm font-medium">View</a>
                                @if (! $u->isSuperAdmin() && $u->id !== auth()->id())
                                    <form method="POST" action="{{ route('admin.users.impersonate', $u) }}" class="inline"
                                          onsubmit="return confirm(@js('Log in as ' . $u->name . '? You can return to your own account anytime using the banner at the top.'))">
                                        @csrf
                                        <button class="px-2.5 py-1 bg-accent-100 hover:bg-accent-200 text-accent-800 text-xs font-semibold rounded transition" title="Log in as this user">Impersonate</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-12 text-center text-gray-500">No users match.</td></tr>
                @endforelse
            </tbody>
        </table>
      </div>
    </div>

    <div class="mt-4 max-sm:[&_a]:min-h-[40px] max-sm:[&_span]:min-h-[40px]">{{ $users->links() }}</div>
</x-layouts.admin>
