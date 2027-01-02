<x-layouts.admin title="Overview" :subtitle="now()->format('l, j F Y')">
    @php
        $week = fn (array $days, int $ago = 0) => array_sum(array_column(array_slice($days, -7 * ($ago + 1), 7), 'count'));
        $todo = array_filter([
            $figures['to_check'] ? [$figures['to_check'] . ' ' . \Illuminate\Support\Str::plural('payment', $figures['to_check']) . ' to check', 'Match with the bank, then confirm.', route('admin.plan-payments.index'), 'Check payments'] : null,
            $figures['ending'] ? [$figures['ending'] . ' ' . \Illuminate\Support\Str::plural('subscription', $figures['ending']) . ' ending within 7 days', 'A reminder goes out by itself. You can also send one.', route('admin.subscriptions.index', ['group' => 'ending']), 'See who'] : null,
            ($failed = \App\Models\EmailLog::failedLately()) ? [$failed . ' ' . \Illuminate\Support\Str::plural('email', $failed) . ' not sent in the last day', 'The reason is on each email.', route('admin.emails.index', ['status' => 'failed']), 'See why'] : null,
        ]);
    @endphp

    <div class="space-y-5">
        @include('admin.partials.backup-status')

        @if ($todo)
            <section aria-labelledby="todo" class="overflow-hidden rounded-2xl border border-accent-300 bg-white">
                <h2 id="todo" class="bg-accent-50 px-4 py-2.5 text-sm font-semibold text-accent-950 sm:px-5">Needs you</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($todo as [$what, $note, $href, $do])
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm sm:px-5">
                            <p class="min-w-0"><span class="font-semibold text-gray-900">{{ $what }}</span><span class="block text-gray-600">{{ $note }}</span></p>
                            <a href="{{ $href }}" class="inline-flex min-h-[40px] items-center rounded-lg border border-gray-300 bg-white px-3.5 font-semibold text-gray-800 hover:border-brand-400 hover:text-brand-800">{{ $do }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- The four counts, each with its last 14 days. --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ([['Users', 'users', 'admin.users'], ['Companies', 'companies', 'admin.companies'], ['Invoices', 'invoices', 'admin.invoices'], ['Customers', 'customers', 'admin.customers']] as [$name, $key, $to])
                @php $last = array_slice($daily[$key], -14); $high = max(1, ...array_column($last, 'count')); @endphp
                <a href="{{ route($to) }}" class="group min-w-0 rounded-2xl border border-gray-200 bg-white p-4 transition hover:border-brand-400 sm:p-5">
                    <span class="flex items-end justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block text-sm font-medium text-gray-600">{{ $name }}</span>
                            <span class="mt-1 block font-display text-2xl font-extrabold tabular-nums text-gray-900 sm:text-3xl">{{ number_format($stats[$key]['total']) }}</span>
                        </span>
                        <span class="hidden h-10 w-24 shrink-0 items-end gap-[2px] sm:flex" aria-hidden="true">
                            @foreach ($last as $d)<span class="flex-1 rounded-t-sm {{ $d['count'] ? 'bg-brand-600' : 'bg-gray-200' }}" style="height: {{ $d['count'] ? max(12, round(100 * $d['count'] / $high)) : 5 }}%"></span>@endforeach
                        </span>
                    </span>
                    <span class="mt-2 block text-xs text-gray-600"><strong class="font-semibold text-gray-900">{{ $week($daily[$key]) }} new</strong> in 7 days, {{ $week($daily[$key], 1) }} the week before</span>
                </a>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            {{-- One thing at a time: invoices or sign-ups, a bar for each day. --}}
            <section class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5 lg:col-span-2" x-data="{ show: 'invoices', at: null }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Last 30 days</h2>
                        @foreach (['invoices' => 'invoices made', 'users' => 'people registered'] as $key => $what)
                            <p class="text-sm text-gray-600" x-show="show === '{{ $key }}'" @if (! $loop->first) x-cloak @endif>{{ array_sum(array_column($daily[$key], 'count')) }} {{ $what }}</p>
                        @endforeach
                    </div>
                    <div class="inline-flex rounded-lg bg-gray-100 p-1" role="group" aria-label="What to show">
                        @foreach (['invoices' => 'Invoices', 'users' => 'Sign-ups'] as $key => $label)
                            <button type="button" @click="show = '{{ $key }}'; at = null" :aria-pressed="show === '{{ $key }}'" :class="show === '{{ $key }}' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900'" class="min-h-[40px] rounded-md px-3.5 text-sm font-semibold sm:min-h-[34px]">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                @foreach (['invoices' => ['invoice', 'invoices'], 'users' => ['sign-up', 'sign-ups']] as $key => [$one, $many])
                    @php
                        $high = max(array_column($daily[$key], 'count'));
                        $step = collect([1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000])->first(fn ($n) => $n * 4 >= $high, 20000);
                        $top = $step * max(1, (int) ceil($high / $step));
                    @endphp
                    <div x-show="show === '{{ $key }}'" @if (! $loop->first) x-cloak @endif class="mt-8">
                        <div class="relative ml-9 h-44" @mouseleave="at = null">
                            @for ($v = 0; $v <= $top; $v += $step)
                                <span class="absolute inset-x-0 border-t {{ $v ? 'border-gray-100' : 'border-gray-300' }}" style="bottom: {{ 100 * $v / $top }}%"><span class="absolute -left-9 w-7 -translate-y-1/2 text-right text-xs tabular-nums text-gray-500">{{ number_format($v) }}</span></span>
                            @endfor
                            <div class="absolute inset-0 flex" aria-hidden="true">
                                @foreach ($daily[$key] as $i => $d)
                                    <div class="relative flex h-full flex-1 items-end justify-center px-px" @mouseenter="at = {{ $i }}" @click="at = {{ $i }}" :class="at === {{ $i }} && 'bg-brand-50'">
                                        @if ($d['count'])<span class="w-full max-w-[20px] rounded-t bg-brand-600" style="height: {{ 100 * $d['count'] / $top }}%"></span>@endif
                                        <span x-show="at === {{ $i }}" x-cloak class="pointer-events-none absolute bottom-full z-10 mb-1 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white {{ $i < 4 ? 'left-0' : ($i > 25 ? 'right-0' : 'left-1/2 -translate-x-1/2') }}"><strong>{{ $d['count'] }}</strong> {{ $d['count'] === 1 ? $one : $many }}, {{ $d['label'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="ml-9 mt-2 flex justify-between text-xs text-gray-500" aria-hidden="true">@foreach ([0, 7, 15, 22, 29] as $i)<span class="{{ in_array($i, [7, 22], true) ? 'max-sm:hidden' : '' }}">{{ $daily[$key][$i]['label'] }}</span>@endforeach</div>
                        <div class="sr-only"><table><caption>{{ ucfirst($many) }} each day</caption>@foreach ($daily[$key] as $d)<tr><th scope="row">{{ $d['label'] }}</th><td>{{ $d['count'] }}</td></tr>@endforeach</table></div>
                    </div>
                @endforeach
            </section>

            {{-- What the businesses billed through the site. --}}
            @php $r = $stats['revenue']; $billed = max(1, $r['collected_all_time'] + $r['outstanding']); @endphp
            <section class="relative min-w-0 overflow-hidden rounded-2xl bg-[#0d4650] p-5 text-white">
                <div class="stage-lines absolute inset-0" aria-hidden="true"></div>
                <div class="relative flex h-full flex-col">
                    <h2 class="text-sm font-medium text-brand-100">Billed by all businesses</h2>
                    <p class="mt-1 break-all font-display text-3xl font-extrabold tabular-nums">₹{{ rupees($r['grand_total_all_time']) }}</p>
                    <p class="mt-1 text-sm text-brand-100">₹{{ rupees($r['this_month_billed']) }} this month</p>
                    <div class="mt-auto pt-6">
                        <div class="flex h-2.5 gap-[2px] overflow-hidden rounded-full" aria-hidden="true">
                            <span class="bg-brand-300" style="width: {{ 100 * $r['collected_all_time'] / $billed }}%"></span><span class="flex-1 bg-accent-400"></span>
                        </div>
                        <dl class="mt-4 space-y-2 text-sm">
                            @foreach ([['Collected', $r['collected_all_time'], 'bg-brand-300'], ['Still to come', $r['outstanding'], 'bg-accent-400']] as [$k, $v, $dot])
                                <div class="flex items-center justify-between gap-3"><dt class="flex items-center gap-2 text-brand-50"><span class="h-2.5 w-2.5 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $k }}</dt><dd class="font-semibold tabular-nums">₹{{ rupees($v) }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                </div>
            </section>
        </div>

        <section>
            <div class="mb-2 flex items-center justify-between gap-3">
                <h2 class="font-display text-base font-bold text-gray-900">Subscriptions</h2>
                <a href="{{ route('admin.subscriptions.index') }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a>
            </div>
            @include('admin.partials.subscription-figures')
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-admin.card title="New users">
                <x-slot:more><a href="{{ route('admin.users') }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a></x-slot:more>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentUsers as $u)
                        <li><a href="{{ route('admin.users.show', $u) }}" class="flex items-center gap-3 px-4 py-3 transition hover:bg-brand-50/50 sm:px-5">
                            <x-admin.avatar :name="$u->name" />
                            <span class="min-w-0 flex-1 text-sm">
                                <span class="flex flex-wrap items-center gap-x-2"><span class="max-w-full truncate font-semibold text-gray-900">{{ $u->name }}</span>@if ($u->isSuperAdmin())<x-admin.badge tone="brand">Super admin</x-admin.badge>@endif</span>
                                <span class="block truncate text-xs text-gray-500">{{ $u->email }}</span>
                                <span class="block truncate text-xs text-gray-600">{{ $u->mainCompany()?->place() ?? 'Location not filled yet' }}</span>
                            </span>
                            <x-admin.when :at="$u->created_at" class="text-right text-sm" />
                        </a></li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-gray-500">No users yet.</li>
                    @endforelse
                </ul>
            </x-admin.card>

            <x-admin.card title="New invoices">
                <x-slot:more><a href="{{ route('admin.invoices') }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a></x-slot:more>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentInvoices as $inv)
                        <li><a href="{{ route('admin.users.show', $inv->user_id) }}" class="flex items-center gap-3 px-4 py-3 transition hover:bg-brand-50/50 sm:px-5">
                            <span class="min-w-0 flex-1 text-sm">
                                <span class="block truncate font-semibold text-gray-900">{{ $inv->company?->name ?? $inv->user?->name }}</span>
                                <span class="block truncate text-xs text-gray-500">{{ $inv->displayNumber() }}, {{ $inv->statusLabel() }}</span>
                                <span class="block truncate text-xs text-gray-600">{{ $inv->company?->place() ?? 'Location not filled yet' }}</span>
                            </span>
                            <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums text-gray-900">₹{{ rupees($inv->grand_total) }}</span><span class="block text-xs text-gray-500"><x-admin.when :at="$inv->created_at" inline /></span></span>
                        </a></li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-gray-500">No invoices yet.</li>
                    @endforelse
                </ul>
            </x-admin.card>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-admin.card title="Busiest users" sub="By number of invoices">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="px-4 py-2 text-left font-semibold sm:px-5">User</th><th class="px-3 py-2 text-right font-semibold">Invoices</th><th class="px-4 py-2 text-right font-semibold sm:px-5">Billed</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($topUsers as $u)
                        <tr class="hover:bg-gray-50">
                            {{-- max-w-0 + w-full lets the name and email shorten with "…" instead of breaking mid-word on a phone. --}}
                            <td class="px-4 sm:px-5 py-3 max-w-0 w-full">
                                <a href="{{ route('admin.users.show', $u) }}" class="block truncate py-2 -my-2 text-brand-700 hover:underline font-medium" title="{{ $u->name }}">{{ $u->name }}</a>
                                <div class="text-xs text-gray-500 truncate" title="{{ $u->email }}">{{ $u->email }}</div>
                            </td>
                            <td class="px-3 sm:px-5 py-3 text-right font-mono tabular-nums">{{ $u->invoices_count }}</td>
                            <td class="px-4 sm:px-5 py-3 text-right font-mono tabular-nums whitespace-nowrap">₹{{ rupees((float) $u->revenue) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-5 py-10 text-center text-gray-500">No invoices yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </x-admin.card>

            <div class="grid content-start gap-4">
                <x-admin.card title="Invoices by status">
                    <x-slot:more><a href="{{ route('admin.invoices') }}" class="inline-flex min-h-[40px] items-center text-sm font-semibold text-brand-700 hover:underline">View all</a></x-slot:more>
                    @php
                        $statuses = [['Drafts', $stats['invoices']['drafts'], 'bg-gray-400'], ['Issued', $stats['invoices']['finalized'] - $stats['invoices']['paid'], 'bg-brand-600'], ['Paid', $stats['invoices']['paid'], 'bg-money-600'], ['Cancelled', $stats['invoices']['cancelled'], 'bg-danger-600']];
                        $all = max(1, array_sum(array_column($statuses, 1)));
                    @endphp
                    <div class="px-4 py-4 sm:px-5">
                        <div class="flex h-3 gap-[2px] overflow-hidden rounded-full bg-gray-100" aria-hidden="true">@foreach ($statuses as [$k, $n, $color])@if ($n)<span class="{{ $color }}" style="width: {{ 100 * $n / $all }}%"></span>@endif @endforeach</div>
                        <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                            @foreach ($statuses as [$k, $n, $color])<div class="flex items-center justify-between gap-2"><dt class="flex items-center gap-2 text-gray-700"><span class="h-2.5 w-2.5 rounded-full {{ $color }}" aria-hidden="true"></span>{{ $k }}</dt><dd class="tabular-nums text-gray-900"><strong>{{ number_format($n) }}</strong> <span class="text-xs text-gray-500">{{ round(100 * $n / $all) }}%</span></dd></div>@endforeach
                        </dl>
                    </div>
                </x-admin.card>

                <x-admin.card title="GST rates used" sub="Across all bill lines">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-500"><tr><th class="px-4 py-2 text-left font-semibold sm:px-5">GST rate</th><th class="px-3 py-2 text-right font-semibold">Lines</th><th class="px-4 py-2 text-left font-semibold sm:px-5">Share</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                    @php $totalLines = max(1, $gstRateUsage->sum('line_count')); @endphp
                    @forelse ($gstRateUsage as $row)
                        @php $pct = round(($row->line_count / $totalLines) * 100, 1); @endphp
                        <tr>
                            <td class="px-5 py-2 font-mono">{{ (0 + (float) $row->gst_rate) }}%</td>
                            <td class="px-5 py-2 text-right font-mono tabular-nums">{{ number_format($row->line_count) }}</td>
                            <td class="px-5 py-2">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-brand-600 rounded-full" style="width: {{ $pct }}%"></div></div>
                                    <span class="text-xs text-gray-600 w-12 text-right tabular-nums font-semibold">{{ $pct }}%</span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-5 py-10 text-center text-gray-500">No invoice items yet.</td></tr>
                    @endforelse
                        </tbody>
                    </table>
                </x-admin.card>
            </div>
        </div>

        {{-- Blog --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <h2 class="font-display text-base font-bold text-gray-900">Blog</h2>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                        <span class="inline-flex items-center gap-1.5 text-gray-600"><span class="w-2 h-2 rounded-full bg-money-500"></span><span class="font-semibold tabular-nums">{{ $stats['blog']['published'] }}</span> published</span>
                        <span class="inline-flex items-center gap-1.5 text-gray-600"><span class="w-2 h-2 rounded-full bg-gray-400"></span><span class="font-semibold tabular-nums">{{ $stats['blog']['drafts'] }}</span> drafts</span>
                        @if ($stats['blog']['scheduled'])
                            <span class="inline-flex items-center gap-1.5 text-gray-600"><span class="w-2 h-2 rounded-full bg-accent-500"></span><span class="font-semibold tabular-nums">{{ $stats['blog']['scheduled'] }}</span> scheduled</span>
                        @endif
                        <span class="text-gray-400" aria-hidden="true">·</span>
                        <span class="text-gray-600"><span class="font-semibold tabular-nums">{{ number_format($stats['blog']['views']) }}</span> total views</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <a href="{{ route('admin.blog.index') }}" class="inline-flex items-center min-h-[40px] text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all</a>
                    <a href="{{ route('admin.blog.create') }}" class="inline-flex items-center gap-1.5 min-h-[40px] px-3.5 py-2 bg-brand-700 hover:bg-brand-800 text-white text-sm font-semibold rounded-lg whitespace-nowrap">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Write new post
                    </a>
                </div>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse ($recentPosts as $p)
                    @php
                        if ($p->isScheduled()) { $badge = ['Scheduled', 'accent']; }
                        elseif ($p->isPublished()) { $badge = ['Published', 'money']; }
                        else { $badge = ['Draft', 'gray']; }
                    @endphp
                    <li class="px-4 sm:px-5 py-3 flex items-center gap-3 hover:bg-gray-50">
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('admin.blog.edit', $p) }}" class="font-medium text-gray-900 hover:text-brand-700 truncate block">{{ $p->title ?: 'Untitled draft' }}</a>
                            <div class="text-xs text-gray-500 truncate">
                                {{ $p->reading_minutes ?: 1 }} min read · updated {{ $p->updated_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="hidden sm:inline text-xs text-gray-500 tabular-nums whitespace-nowrap">{{ number_format($p->view_count) }} views</span>
                        <x-admin.badge :tone="$badge[1]" dot>{{ $badge[0] }}</x-admin.badge>
                        <a href="{{ route('admin.blog.edit', $p) }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">Edit</a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-gray-500">
                        No posts yet. <a href="{{ route('admin.blog.create') }}" class="text-brand-600 font-semibold hover:underline">Write your first post</a>
                    </li>
                @endforelse
            </ul>
        </div>

    </div>
</x-layouts.admin>
