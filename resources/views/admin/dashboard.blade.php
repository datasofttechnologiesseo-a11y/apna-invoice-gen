<x-layouts.admin title="Overview" subtitle="Live numbers for the whole platform">

    <div class="space-y-6">

        @include('admin.partials.backup-status')

        {{-- Headline KPIs, each one links to its list --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3 sm:gap-4">
            @php
                $tiles = [
                    ['label' => 'Total users',    'value' => number_format($stats['users']['total']),     'sub' => '+' . $stats['users']['new_week'] . ' this week',     'href' => route('admin.users'),     'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z', 'color' => 'brand'],
                    ['label' => 'Companies',      'value' => number_format($stats['companies']['total']), 'sub' => $stats['companies']['onboarded'] . ' onboarded',         'href' => route('admin.companies'), 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4', 'color' => 'brand'],
                    ['label' => 'Customers',      'value' => number_format($stats['customers']['total']), 'sub' => '+' . $stats['customers']['new_week'] . ' this week', 'href' => route('admin.customers'), 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', 'color' => 'money'],
                    ['label' => 'Total invoices', 'value' => number_format($stats['invoices']['total']),  'sub' => '+' . $stats['invoices']['new_week'] . ' this week',  'href' => route('admin.invoices'),  'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'color' => 'accent'],
                    ['label' => 'Blog posts',     'value' => number_format(\App\Models\Post::count()),     'sub' => \App\Models\Post::where('status', 'published')->count() . ' published',  'href' => route('admin.blog.index'),  'icon' => 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', 'color' => 'danger'],
                ];
                $colors = [
                    'brand'  => ['bg' => 'bg-brand-50',  'text' => 'text-brand-700',  'border' => 'border-brand-200',  'hover' => 'hover:border-brand-400'],
                    'money' => ['bg' => 'bg-money-50', 'text' => 'text-money-700', 'border' => 'border-money-200', 'hover' => 'hover:border-money-400'],
                    'accent'   => ['bg' => 'bg-accent-50',   'text' => 'text-accent-700',   'border' => 'border-accent-200',   'hover' => 'hover:border-accent-400'],
                    'danger'    => ['bg' => 'bg-danger-50',    'text' => 'text-danger-700',    'border' => 'border-danger-200',    'hover' => 'hover:border-danger-400'],
                ];
            @endphp
            @foreach ($tiles as $t)
                @php $c = $colors[$t['color']] ?? $colors['brand']; @endphp
                <a href="{{ $t['href'] }}" class="group relative p-4 sm:p-5 bg-white rounded-xl border {{ $c['border'] }} {{ $c['hover'] }} hover:shadow-md transition-all block {{ $loop->last && $loop->count % 2 ? 'col-span-2 lg:col-span-1' : '' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-600">{{ $t['label'] }}</div>
                            <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums break-all">{{ $t['value'] }}</div>
                            <div class="mt-1 text-xs text-gray-500">{{ $t['sub'] }}</div>
                        </div>
                        <div class="shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-lg {{ $c['bg'] }} flex items-center justify-center">
                            <svg class="w-5 h-5 {{ $c['text'] }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $t['icon'] }}"/></svg>
                        </div>
                    </div>
                    <div class="hidden sm:block mt-3 text-xs font-medium {{ $c['text'] }} opacity-0 group-hover:opacity-100 transition">View all →</div>
                </a>
            @endforeach
        </div>

        <section>
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-display font-bold text-gray-900">Subscriptions</h2>
                <a href="{{ route('admin.subscriptions.index') }}" class="inline-flex items-center min-h-[40px] text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all →</a>
            </div>
            @include('admin.partials.subscription-figures')
        </section>

        {{-- Blog: content overview + one-click authoring. Sits high up so writing
             a post is never more than one click away from the admin home. --}}
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <h2 class="font-display font-bold text-gray-900">Blog</h2>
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
                    <a href="{{ route('admin.blog.index') }}" class="inline-flex items-center min-h-[40px] text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">Manage all →</a>
                    <a href="{{ route('admin.blog.create') }}" class="inline-flex items-center gap-1.5 min-h-[40px] px-3.5 py-2 bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold rounded-lg shadow-sm transition whitespace-nowrap">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Write new post
                    </a>
                </div>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse ($recentPosts as $p)
                    @php
                        if ($p->isScheduled()) { $badge = ['Scheduled', 'bg-accent-100 text-accent-700']; }
                        elseif ($p->isPublished()) { $badge = ['Published', 'bg-money-100 text-money-700']; }
                        else { $badge = ['Draft', 'bg-gray-100 text-gray-600']; }
                    @endphp
                    <li class="px-4 sm:px-5 py-3 flex items-center gap-3 hover:bg-gray-50">
                        <div class="flex-1 min-w-0">
                            <a href="{{ route('admin.blog.edit', $p) }}" class="font-medium text-gray-900 hover:text-brand-700 truncate block">{{ $p->title ?: 'Untitled draft' }}</a>
                            <div class="text-xs text-gray-500 truncate">
                                {{ $p->reading_minutes ?: 1 }} min read · updated {{ $p->updated_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="hidden sm:inline text-xs text-gray-500 tabular-nums whitespace-nowrap">{{ number_format($p->view_count) }} views</span>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded {{ $badge[1] }} whitespace-nowrap">{{ $badge[0] }}</span>
                        <a href="{{ route('admin.blog.edit', $p) }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">Edit</a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-gray-500">
                        No posts yet. <a href="{{ route('admin.blog.create') }}" class="text-brand-600 font-semibold hover:underline">Write your first post →</a>
                    </li>
                @endforelse
            </ul>
        </div>

        {{-- Revenue + Status mix --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 p-5 sm:p-6 bg-gradient-to-br from-money-600 via-money-700 to-teal-800 rounded-xl shadow-lg text-white relative overflow-hidden">
                <div class="absolute top-0 right-0 w-48 h-48 bg-money-400 rounded-full blur-3xl opacity-20 -translate-y-12 translate-x-12"></div>
                <div class="relative">
                    <div class="text-sm font-semibold text-money-100">Revenue processed, all time</div>
                    <div class="mt-2 font-display text-3xl sm:text-4xl lg:text-5xl font-extrabold tabular-nums break-all">₹{{ rupees($stats['revenue']['grand_total_all_time']) }}</div>
                    <div class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 text-sm">
                        <div class="border-l-2 border-money-400/50 pl-3">
                            <div class="text-money-100 text-xs font-semibold">Collected</div>
                            <div class="font-bold tabular-nums text-lg mt-0.5">₹{{ rupees($stats['revenue']['collected_all_time']) }}</div>
                        </div>
                        <div class="border-l-2 border-accent-300/70 pl-3">
                            <div class="text-accent-100 text-xs font-semibold">Outstanding</div>
                            <div class="font-bold tabular-nums text-lg mt-0.5">₹{{ rupees($stats['revenue']['outstanding']) }}</div>
                        </div>
                        <div class="border-l-2 border-money-400/50 pl-3">
                            <div class="text-money-100 text-xs font-semibold">This month</div>
                            <div class="font-bold tabular-nums text-lg mt-0.5">₹{{ rupees($stats['revenue']['this_month_billed']) }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p-5 sm:p-6 bg-white rounded-xl border border-gray-200">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold text-gray-700">Invoice status mix</h2>
                    <a href="{{ route('admin.invoices') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all →</a>
                </div>
                @php
                    $statuses = [
                        'Drafts'    => ['count' => $stats['invoices']['drafts'],                                'color' => 'bg-gray-400'],
                        'Issued'    => ['count' => $stats['invoices']['finalized'] - $stats['invoices']['paid'], 'color' => 'bg-brand-500'],
                        'Paid'      => ['count' => $stats['invoices']['paid'],                                   'color' => 'bg-money-500'],
                        'Cancelled' => ['count' => $stats['invoices']['cancelled'],                              'color' => 'bg-danger-500'],
                    ];
                    $totalSt = max(1, array_sum(array_column($statuses, 'count')));
                @endphp
                <div class="mt-4 space-y-3">
                    @foreach ($statuses as $label => $s)
                        @php $pct = $totalSt > 0 ? round(($s['count'] / $totalSt) * 100) : 0; @endphp
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-gray-700 font-medium">{{ $label }}</span>
                                <span class="font-mono text-gray-900 font-semibold">{{ $s['count'] }} · {{ $pct }}%</span>
                            </div>
                            <div class="mt-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full {{ $s['color'] }} rounded-full" style="width: {{ $pct }}%;"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Trend --}}
        <div class="p-5 sm:p-6 bg-white rounded-xl border border-gray-200">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-700">Invoices created</h2>
                    <div class="text-sm text-gray-700 mt-0.5">Last 30 days</div>
                </div>
                <div class="flex items-baseline gap-2">
                    <div class="text-2xl font-bold tabular-nums text-gray-900">{{ array_sum(array_column($trend, 'count')) }}</div>
                    <div class="text-xs text-gray-500">total</div>
                </div>
            </div>
            @php $max = max(1, max(array_column($trend, 'count'))); @endphp
            <div class="mt-4 flex items-stretch gap-1 h-32">
                @foreach ($trend as $d)
                    @php $h = $d['count'] > 0 ? max(6, round(($d['count'] / $max) * 100)) : 2; @endphp
                    <div class="flex-1 flex items-end" title="{{ $d['label'] }}: {{ $d['count'] }}">
                        <div class="w-full rounded-t {{ $d['count'] > 0 ? 'bg-gradient-to-t from-brand-600 to-brand-400 hover:from-brand-700 hover:to-brand-500' : 'bg-gray-100' }} transition-colors" style="height: {{ $h }}%;"></div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-xs text-gray-500 font-medium">
                <span>{{ $trend[0]['label'] }}</span>
                <span>{{ $trend[count($trend) - 1]['label'] }}</span>
            </div>
        </div>

        {{-- Recent signups + Recent invoices --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
                    <h2 class="font-display font-bold text-gray-900">Recent signups</h2>
                    <a href="{{ route('admin.users') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all users →</a>
                </div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentUsers as $u)
                        <li class="px-4 sm:px-5 py-3 flex items-center gap-3 hover:bg-gray-50">
                            <div class="w-9 h-9 rounded-full bg-gradient-to-br from-brand-700 to-brand-800 text-white font-bold flex items-center justify-center text-xs flex-shrink-0">{{ strtoupper(substr($u->name, 0, 1)) }}</div>
                            <div class="flex-1 min-w-0">
                                <div class="font-medium text-gray-900 flex flex-wrap items-center gap-x-1.5 gap-y-1 min-w-0">
                                    <a href="{{ route('admin.users.show', $u) }}" class="hover:underline max-w-full truncate py-2 -my-2">{{ $u->name }}</a>
                                    @if ($u->isSuperAdmin())<span class="text-xs px-1.5 py-0.5 rounded bg-danger-100 text-danger-700 font-semibold">Super admin</span>@endif
                                </div>
                                <div class="text-xs text-gray-500 truncate">{{ $u->email }}</div>
                                <div class="text-xs text-gray-700 truncate">{{ $u->mainCompany()?->place() ?? 'Location not filled yet' }}</div>
                            </div>
                            <x-admin.when :at="$u->created_at" class="text-right text-sm" />
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-gray-500">No users yet.</li>
                    @endforelse
                </ul>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
                    <h2 class="font-display font-bold text-gray-900">Recent invoices</h2>
                    <a href="{{ route('admin.invoices') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all invoices →</a>
                </div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($recentInvoices as $inv)
                        <li class="px-4 sm:px-5 py-3 flex items-center gap-3 hover:bg-gray-50">
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('admin.users.show', $inv->user_id) }}" class="block truncate py-2 -my-2 font-medium text-gray-900 hover:underline">{{ $inv->company?->name ?? $inv->user?->name }}</a>
                                <div class="text-xs text-gray-500 truncate"><span class="font-mono">{{ $inv->displayNumber() }}</span> · {{ $inv->statusLabel() }} · ₹{{ rupees($inv->grand_total) }}</div>
                                <div class="text-xs text-gray-700 truncate">{{ $inv->company?->place() ?? 'Location not filled yet' }}</div>
                            </div>
                            <x-admin.when :at="$inv->created_at" class="text-right text-sm" />
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-gray-500">No invoices yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
                <h2 class="font-display font-bold text-gray-900">Top users by invoices</h2>
                <a href="{{ route('admin.users') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-xs font-semibold text-brand-700 hover:underline whitespace-nowrap">View all users →</a>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th class="px-4 sm:px-5 py-2 text-left font-semibold">User</th>
                        <th class="px-3 sm:px-5 py-2 text-right font-semibold">Invoices</th>
                        <th class="px-4 sm:px-5 py-2 text-right font-semibold">Revenue</th>
                    </tr>
                </thead>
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
        </div>

        {{-- GST rate usage --}}
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="px-4 sm:px-5 py-4 border-b border-gray-200">
                <h2 class="font-display font-bold text-gray-900">GST rate usage across all line items</h2>
                <p class="text-xs text-gray-500 mt-0.5">The rates businesses bill at</p>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th class="px-5 py-2 text-left font-semibold">GST rate</th>
                        <th class="px-5 py-2 text-right font-semibold">Line items</th>
                        <th class="px-5 py-2 font-semibold">Share</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @php $totalLines = max(1, $gstRateUsage->sum('line_count')); @endphp
                    @forelse ($gstRateUsage as $row)
                        @php $pct = round(($row->line_count / $totalLines) * 100, 1); @endphp
                        <tr>
                            <td class="px-5 py-2 font-mono">{{ (0 + (float) $row->gst_rate) }}%</td>
                            <td class="px-5 py-2 text-right font-mono tabular-nums">{{ number_format($row->line_count) }}</td>
                            <td class="px-5 py-2">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-gradient-to-r from-brand-500 to-brand-500 rounded-full" style="width: {{ $pct }}%"></div></div>
                                    <span class="text-xs text-gray-600 w-12 text-right tabular-nums font-semibold">{{ $pct }}%</span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-5 py-10 text-center text-gray-500">No invoice items yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>
</x-layouts.admin>
