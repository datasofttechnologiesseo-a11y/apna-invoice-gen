<x-layouts.admin title="Subscriptions" subtitle="Every account, when it started, when it ends and the reminders sent">
    @php $narrow = array_filter(request()->only(['search', 'group', 'sort'])); @endphp
    <x-slot:action>
        <a href="{{ route('admin.subscriptions.export', $narrow) }}" class="inline-flex min-h-[40px] items-center rounded-md bg-brand-700 px-3 text-sm font-semibold text-white hover:bg-brand-800">Download Excel</a>
        <a href="{{ route('admin.subscriptions.export', ['format' => 'csv'] + $narrow) }}" class="inline-flex min-h-[40px] items-center rounded-md bg-white px-3 text-sm font-semibold text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50">CSV</a>
    </x-slot:action>

    @include('admin.partials.subscription-tabs')
    @include('admin.partials.subscription-figures')

    @if (! \App\Services\PlanService::canBePaid())
        <p class="mt-4 rounded-lg border border-accent-200 bg-accent-50 p-4 text-sm text-accent-900">The plan is switched off: set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in the server's .env file to take payments.</p>
    @endif

    <div class="mt-4">
        <x-admin.filters route="admin.subscriptions.index" placeholder="Name, email, mobile or business" :selects="[
            'group' => ['All accounts', \App\Support\SubscriptionList::GROUPS],
            'sort' => ['Sort by', \App\Support\SubscriptionList::SORTS],
        ]" />
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        {{-- Phones, tablets and small laptops: cards. --}}
        <ul class="grid gap-px bg-gray-100 md:grid-cols-2 xl:hidden">
            @forelse ($users as $u)
                @php $s = \App\Support\SubscriptionList::describe($u); @endphp
                <li class="bg-white p-4 text-sm">
                    <a href="{{ route('admin.users.show', $u) }}#subscription" class="font-semibold text-brand-700 hover:underline">{{ $u->name }}</a>
                    <p class="break-all text-xs text-gray-500">{{ $u->email }}</p>
                    <div class="mt-2"><x-admin.subscription-status :s="$s" /></div>
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3">
                        <div><dt class="text-xs text-gray-500">Started</dt><dd><x-admin.when :at="$s['start']" /></dd></div>
                        <div><dt class="text-xs text-gray-500">Ends</dt><dd><x-admin.when :at="$s['end']" empty="No end date" /></dd></div>
                        <div><dt class="text-xs text-gray-500">Total paid</dt><dd class="tabular-nums text-gray-900">₹{{ inr($s['paid'], 0) }}</dd></div>
                        <div class="col-span-2"><dt class="text-xs text-gray-500">Reminders</dt><dd><x-admin.subscription-reminders :u="$u" :s="$s" /></dd></div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-2"><x-admin.subscription-actions :u="$u" :s="$s" /></div>
                </li>
            @empty
                <li class="bg-white px-4 py-12 text-center text-gray-500 md:col-span-2">No accounts here.</li>
            @endforelse
        </ul>

        {{-- Wide screens: the table. --}}
        <div class="hidden overflow-x-auto xl:block">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Account</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Started</th>
                        <th class="px-4 py-3 font-semibold">Ends</th>
                        <th class="px-4 py-3 text-right font-semibold">Total paid</th>
                        <th class="px-4 py-3 font-semibold">Reminders</th>
                        <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 align-top">
                    @forelse ($users as $u)
                        @php $s = \App\Support\SubscriptionList::describe($u); @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="max-w-[15rem] px-4 py-3">
                                <a href="{{ route('admin.users.show', $u) }}#subscription" class="font-semibold text-brand-700 hover:underline">{{ $u->name }}</a>
                                <span class="block truncate text-xs text-gray-500" title="{{ $u->email }}">{{ $u->email }}</span>
                                @if ($u->phone)<span class="block text-xs text-gray-500 tabular-nums">{{ $u->phone }}</span>@endif
                            </td>
                            <td class="px-4 py-3"><x-admin.subscription-status :s="$s" /></td>
                            <td class="px-4 py-3"><x-admin.when :at="$s['start']" /></td>
                            <td class="px-4 py-3"><x-admin.when :at="$s['end']" empty="No end date" /></td>
                            <td class="px-4 py-3 text-right tabular-nums text-gray-900">₹{{ inr($s['paid'], 0) }}</td>
                            <td class="px-4 py-3"><x-admin.subscription-reminders :u="$u" :s="$s" /></td>
                            <td class="px-4 py-3"><div class="flex flex-wrap justify-end gap-2"><x-admin.subscription-actions :u="$u" :s="$s" /></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-12 text-center text-gray-500">No accounts here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>

    <p class="mt-4 text-sm text-gray-600">Reminders go by email at 10 AM, {{ collect(config('billing.email_days'))->map(fn ($d) => $d . ($d === 1 ? ' day' : ' days'))->join(', ', ' and ') }} before the end and once the day after.</p>
</x-layouts.admin>
