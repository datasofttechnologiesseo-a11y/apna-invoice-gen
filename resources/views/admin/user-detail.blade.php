<x-layouts.admin title="{{ $user->name }}" subtitle="{{ $user->email }} · Registered {{ $user->created_at->format('d M Y, h:i A') }}">
    <x-slot:action>
        <a href="{{ route('admin.messages.create', ['user' => $user->id]) }}" class="inline-flex min-h-[40px] items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-800 hover:border-brand-400 hover:text-brand-800">Send message</a>
        @if (! $user->isSuperAdmin() && $user->id !== auth()->id())
            <form method="POST" action="{{ route('admin.users.impersonate', $user) }}"
                  onsubmit="return confirm(@js('Log in as ' . $user->name . '? You can return to your own account anytime.'))">
                @csrf
                <button class="inline-flex min-h-[40px] items-center rounded-lg bg-brand-700 px-4 text-sm font-semibold text-white hover:bg-brand-800" title="Open their account as they see it">Log in as this user</button>
            </form>
        @endif
    </x-slot:action>
    @php $tone = ['final' => 'brand', 'partially_paid' => 'accent', 'paid' => 'money', 'cancelled' => 'danger']; @endphp

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem] xl:items-start">
        <div class="min-w-0 space-y-5">
            <x-admin.figures :rows="[
                ['Companies', $totals['companies'], 'On this account', '#companies'],
                ['Customers', $totals['customers'], 'Saved by them', route('admin.customers', ['search' => $user->email])],
                ['Invoices', $totals['invoices'], 'Drafts included', '#invoices'],
                ['Billed', '₹' . rupees($totals['revenue']), 'Issued invoices', '#invoices'],
            ]" />

            @includeWhen($account, 'admin.partials.subscription', ['u' => $account])

            <x-admin.card id="companies" class="scroll-mt-20" :title="'Companies (' . $user->companies->count() . ')'">
            @if ($user->companies->isEmpty())
                <div class="px-5 py-10 text-center text-gray-500">No companies.</div>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($user->companies as $co)
                        <li class="px-4 sm:px-5 py-3 flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <div class="font-medium text-gray-900 flex flex-wrap items-center gap-2">
                                    <span class="break-words">{{ $co->name }}</span>
                                    @if ($co->id === $user->active_company_id)<span class="text-xs px-2 py-0.5 rounded-full bg-brand-100 text-brand-700 font-semibold">Active</span>@endif
                                </div>
                                <div class="text-xs text-gray-500 mt-0.5">
                                    @if ($co->gstin)<span class="font-mono">GSTIN {{ $co->gstin }}</span> · @endif
                                    Prefix <span class="font-mono">{{ $co->invoice_prefix }}</span> ·
                                    Counter at {{ $co->invoice_counter }}
                                </div>
                            </div>
                            <div class="text-xs text-gray-500 whitespace-nowrap text-right">
                                <div>{{ $co->customers_count }} customer{{ $co->customers_count === 1 ? '' : 's' }}</div>
                                <div>{{ $co->invoices_count }} invoice{{ $co->invoices_count === 1 ? '' : 's' }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            </x-admin.card>

            <x-admin.card id="invoices" class="scroll-mt-20" title="Recent invoices">
                <x-slot:more><a href="{{ route('admin.invoices', ['search' => $user->email]) }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a></x-slot:more>
            @if ($recentInvoices->isEmpty())
                <div class="px-5 py-10 text-center text-gray-500">No invoices yet.</div>
            @else
                {{-- Phones: one card per invoice --}}
                <ul class="sm:hidden divide-y divide-gray-100">
                    @foreach ($recentInvoices as $inv)
                        <li class="p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-gray-900 break-all">{{ $inv->displayNumber() }}</div>
                                    <div class="text-xs text-gray-500">Made <x-admin.when :at="$inv->created_at" inline /></div>
                                </div>
                                <x-admin.badge :tone="$tone[$inv->status] ?? 'gray'" dot>{{ $inv->statusLabel() }}</x-admin.badge>
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                <div class="min-w-0">
                                    <dt class="text-xs text-gray-500">Customer</dt>
                                    <dd class="text-gray-900 break-words">{{ $inv->customer?->name ?? '-' }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs text-gray-500">Total</dt>
                                    <dd class="tabular-nums text-gray-900 break-all">₹{{ rupees($inv->grand_total) }}</dd>
                                </div>
                                <div class="col-span-2 min-w-0">
                                    <dt class="text-xs text-gray-500">Company</dt>
                                    <dd class="text-gray-600 break-words">{{ $inv->company?->name ?? '-' }}</dd>
                                </div>
                            </dl>
                        </li>
                    @endforeach
                </ul>

                {{-- Tablets and up: the full table --}}
                <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500">
                        <tr>
                            <th class="px-5 py-2 text-left font-semibold">Number</th>
                            <th class="px-5 py-2 text-left font-semibold">Customer</th>
                            <th class="px-5 py-2 text-left font-semibold">Company</th>
                            <th class="px-5 py-2 text-left font-semibold">Status</th>
                            <th class="px-5 py-2 text-right font-semibold">Total</th>
                            <th class="px-5 py-2 text-left font-semibold">Made on</th>
                            <th class="px-5 py-2 text-left font-semibold">Issued on</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($recentInvoices as $inv)
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-5 py-2">{{ $inv->displayNumber() }}</td>
                                <td class="px-5 py-2">{{ $inv->customer?->name ?? '-' }}</td>
                                <td class="px-5 py-2 text-xs text-gray-600">{{ $inv->company?->name ?? '-' }}</td>
                                <td class="px-5 py-2"><x-admin.badge :tone="$tone[$inv->status] ?? 'gray'" dot>{{ $inv->statusLabel() }}</x-admin.badge></td>
                                <td class="px-5 py-2 text-right tabular-nums">₹{{ rupees($inv->grand_total) }}</td>
                                <td class="px-5 py-2"><x-admin.when :at="$inv->created_at" /></td>
                                <td class="px-5 py-2"><x-admin.when :at="$inv->finalized_at" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif
            </x-admin.card>

            <x-admin.card title="Emails to this user" :sub="'Last ' . config('admin.email_days') . ' days'">
                <x-slot:more><a href="{{ route('admin.emails.index', ['search' => $user->email]) }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a></x-slot:more>
                <ul class="divide-y divide-gray-100">
                    @forelse ($emails as $e)
                        <li><a href="{{ route('admin.emails.show', $e) }}" class="flex flex-wrap items-center justify-between gap-x-5 gap-y-1 px-4 py-3 text-sm transition hover:bg-brand-50/50 sm:px-5">
                            <span class="min-w-0"><span class="block break-words font-medium text-gray-900">{{ $e->subject }}</span><span class="block text-xs text-gray-500">{{ $e->kindLabel() }}</span></span>
                            <span class="flex items-center gap-4"><x-admin.email-status :email="$e" /><span class="text-gray-600"><x-admin.when :at="$e->created_at" inline /></span></span>
                        </a></li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-gray-500">No emails recorded yet.</li>
                    @endforelse
                </ul>
            </x-admin.card>
        </div>

        <div class="grid min-w-0 content-start gap-5 md:grid-cols-2 xl:grid-cols-1">
            <x-admin.card title="Contact">
                <div class="flex items-center gap-3 border-b border-gray-100 px-4 py-4 sm:px-5">
                    <x-admin.avatar :name="$user->name" size="h-12 w-12 text-base" />
                    <div class="min-w-0 text-sm">
                        <a href="mailto:{{ $user->email }}" class="block break-all font-semibold text-gray-900 hover:text-brand-700">{{ $user->email }}</a>
                        <span class="mt-1 flex flex-wrap gap-1.5">
                            @if ($user->isSuperAdmin())<x-admin.badge tone="brand">Super admin</x-admin.badge>@endif
                            @if ($user->email_verified_at)<x-admin.badge tone="money" dot>Email verified</x-admin.badge>@else<x-admin.badge tone="accent" dot>Email unverified</x-admin.badge>@endif
                        </span>
                    </div>
                </div>
                @php
                    $phones = $user->companies->filter(fn ($c) => filled($c->phone));
                    $waDigits = preg_replace('/\D/', '', (string) $user->phone);
                @endphp
            <ul class="divide-y divide-gray-100">
                {{-- The personal mobile captured at signup (users.phone): the
                     number the team actually calls/WhatsApps for onboarding.
                     Listed first; company phones (from settings) follow. --}}
                <li class="px-4 sm:px-5 py-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm">
                    <div class="flex items-center gap-2">
                        <span class="text-gray-500">Signup mobile</span>
                        @if ($user->phone && $user->phone_verified_at)
                            <span class="px-2 py-0.5 rounded-full bg-money-100 text-money-700 text-xs font-semibold">Verified</span>
                        @elseif ($user->phone)
                            <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs font-semibold">Unverified</span>
                        @endif
                    </div>
                    @if ($user->phone)
                        <div class="flex items-center gap-4">
                            <a href="tel:{{ $user->phone }}" class="inline-flex items-center min-h-[40px] text-gray-900 hover:text-brand-600">{{ $user->phone }}</a>
                            <a href="https://wa.me/{{ $waDigits }}" target="_blank" rel="noopener" class="inline-flex items-center min-h-[40px] text-money-600 hover:text-money-700 text-xs font-semibold">WhatsApp</a>
                        </div>
                    @else
                        <span class="text-gray-500">Not given (signed up before mobile was required)</span>
                    @endif
                </li>
                @foreach ($phones as $co)
                    <li class="px-4 sm:px-5 py-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm">
                        <div class="text-gray-500 min-w-0 break-words">{{ $co->name }} <span class="text-gray-500 text-xs">(company)</span></div>
                        <a href="tel:{{ $co->phone }}" class="inline-flex items-center min-h-[40px] text-gray-900 hover:text-brand-600">{{ $co->phone }}</a>
                    </li>
                @endforeach
            </ul>
            </x-admin.card>

            <x-admin.card title="Activity">
                <ol class="px-4 sm:px-5 py-4">
                    @foreach ($timeline as [$label, $at, $note])
                        <li class="relative flex gap-3 pb-5 last:pb-0">
                            @unless ($loop->last)<span class="absolute left-[5px] top-4 -bottom-1 w-px bg-gray-200" aria-hidden="true"></span>@endunless
                            <span class="relative mt-1.5 h-[11px] w-[11px] shrink-0 rounded-full {{ $at ? 'bg-money-600' : 'bg-white ring-2 ring-inset ring-gray-300' }}" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1 text-sm sm:flex sm:justify-between sm:gap-4">
                                <div class="min-w-0"><p class="font-semibold text-gray-900">{{ $label }}</p>@if ($note)<p class="text-xs text-gray-500 break-words">{{ $note }}</p>@endif</div>
                                <x-admin.when :at="$at" inline class="text-gray-700 tabular-nums" />
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-admin.card>

            <x-admin.card title="Location">
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($user->companies as $co)
                        <li class="px-4 sm:px-5 py-3">
                            <p class="text-xs text-gray-500">{{ $co->name }}</p>
                            <p class="mt-0.5 font-semibold text-gray-900">{{ $co->place() ?? 'Not filled yet' }}</p>
                            @if ($line = collect([$co->address_line1, $co->address_line2, $co->postal_code ? 'PIN ' . $co->postal_code : null])->filter()->implode(', '))
                                <p class="text-gray-600 break-words">{{ $line }}</p>
                            @endif
                        </li>
                    @endforeach
                    @if ($signup)
                        <li class="px-4 sm:px-5 py-3">
                            <p class="text-xs text-gray-500">Registered from</p>
                            <p class="mt-0.5 text-gray-900">{{ \App\Support\AdminList::device($signup->context, $signup->user_agent) }}</p>
                            @if ($signup->ip_address)<p class="text-gray-600">IP address <span class="break-all">{{ $signup->ip_address }}</span></p>@endif
                        </li>
                    @endif
                </ul>
                <p class="border-t border-gray-100 px-4 sm:px-5 py-3 text-xs text-gray-500">The place comes from the business address the user filled in.</p>
            </x-admin.card>

            @if (! $user->isSuperAdmin() && $user->id !== auth()->id())
                <details class="overflow-hidden rounded-2xl border border-gray-200 bg-white" @if ($errors->has('password')) open @endif>
                    <summary class="flex min-h-[56px] cursor-pointer items-center px-4 font-display text-base font-bold text-gray-900 hover:text-brand-800 sm:px-5">Reset password</summary>
                    <p class="px-4 text-sm text-gray-600 sm:px-5">Set a new password for this user. Share it privately and ask them to change it after they log in.</p>
                <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" class="p-4 sm:p-5 grid gap-3  items-start"
                      onsubmit="return confirm(@js('Reset password for ' . $user->name . '?'))">
                    @csrf
                    <div>
                        <label for="admin-user-password" class="block text-xs font-semibold text-gray-600 mb-1">New password</label>
                        <input id="admin-user-password" type="password" name="password" required minlength="8" autocomplete="new-password"
                               class="min-h-[40px] w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                        @error('password')<div class="text-xs text-danger-600 mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="admin-user-password-confirmation" class="block text-xs font-semibold text-gray-600 mb-1">Confirm password</label>
                        <input id="admin-user-password-confirmation" type="password" name="password_confirmation" required minlength="8"
                               class="min-h-[40px] w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                    </div>
                    <button type="submit" class="min-h-[40px] px-4 py-2 bg-danger-600 hover:bg-danger-700 text-white text-sm font-semibold rounded shadow-sm">Reset password</button>
                </form>
                </details>
            @endif
        </div>
    </div>
</x-layouts.admin>
