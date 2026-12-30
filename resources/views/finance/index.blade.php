<x-app-layout title="Profit & loss">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Reports', 'href' => route('reports.index')],
            ['label' => 'Profit & loss'],
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Profit &amp; loss</h1>
                <p class="text-sm text-gray-500 mt-1 truncate">{{ $company->name }} · {{ $periodLabel }}</p>
            </div>
            @php $pnlQuery = array_filter(['period' => $periodKey, 'from' => request('from'), 'to' => request('to')]); @endphp
            <div class="self-start sm:self-auto flex flex-wrap items-center gap-2 print:hidden">
            <x-export-toolbar
                :pdf="route('finance.pnl.export.pdf', $pnlQuery)"
                :csv="route('finance.pnl.export.csv', $pnlQuery)"
                :print="route('finance.pnl.export.pdf', $pnlQuery + ['inline' => 1])" />
            <a href="{{ route('finance.export.tally', $pnlQuery) }}" class="inline-flex items-center min-h-[40px] px-3 rounded-md bg-white ring-1 ring-gray-300 text-sm font-semibold text-gray-800 hover:bg-gray-50 print:hidden"
               title="Sales, debit and credit notes and receipts of this period as an XML file your CA can import into desktop accounting software.">Accounting XML</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            @include('finance.partials.tabs')

            {{-- Period + view controls --}}
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 bg-white rounded-xl border border-gray-200 p-4">
                <form method="GET" class="flex items-center gap-2 flex-wrap">
                    <label for="pnl-period" class="text-sm font-medium text-gray-700">Period</label>
                    <select id="pnl-period" name="period" onchange="this.form.submit()" class="h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                        @foreach ([
                            'today' => 'Today',
                            'yesterday' => 'Yesterday',
                            'this_month' => 'This month',
                            'this_quarter' => 'This quarter',
                            'this_half' => 'This half-year',
                            'this_fy' => 'This financial year',
                            'last_fy' => 'Last financial year',
                            'ytd' => 'Financial year to date',
                        ] as $key => $label)
                            <option value="{{ $key }}" @selected($periodKey === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="view" value="{{ $view }}">
                </form>

                {{-- View toggle (accrual / cash / GST) --}}
                <div class="inline-flex rounded-lg bg-gray-100 p-1 text-sm">
                    @php $viewOptions = ['accrual' => 'P&L (accrual)', 'cash' => 'Cash flow', 'gst' => 'GST summary']; @endphp
                    @foreach ($viewOptions as $key => $label)
                        <a href="{{ route('finance.index', ['period' => $periodKey, 'view' => $key]) }}"
                           @if ($view === $key) aria-current="page" @endif
                           class="inline-flex items-center h-9 px-3 sm:px-4 rounded-md font-semibold transition {{ $view === $key ? 'bg-white shadow text-brand-700' : 'text-gray-600 hover:text-gray-900' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- KPI tiles - vary by view --}}
            @if ($view === 'accrual')
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-brand-600">
                        <div class="text-sm font-medium text-gray-600">Revenue (taxable)</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($revenue['taxable']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Excl. GST, from issued invoices</div>
                        @if ((float) $revenue['other_income'] > 0)<div class="mt-1 text-xs text-gray-700">Plus other income <a href="{{ route('finance.other-income.index') }}" class="font-semibold text-brand-700 hover:underline tabular-nums">₹{{ rupees($revenue['other_income']) }}</a></div>@endif
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-danger-500">
                        <div class="text-sm font-medium text-gray-600">Expenses (taxable)</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($expense['taxable']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Excl. GST you can claim back. Blocked GST is included.</div>
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] {{ $netProfit >= 0 ? 'border-l-money-600' : 'border-l-danger-600' }}">
                        <div class="text-sm font-medium text-gray-600">Net profit</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold {{ $netProfit >= 0 ? 'text-money-700' : 'text-danger-700' }} tabular-nums">{{ $netProfit < 0 ? '-' : '' }}₹{{ rupees(abs($netProfit)) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Margin: <strong class="{{ $netProfit >= 0 ? 'text-money-700' : 'text-danger-700' }}">{{ number_format($margin, 1) }}%</strong></div>
                    </div>
                </div>
                {{-- Purchases are expensed when booked; the stock still on the
                     shelf is not a cost yet. Shown whenever it moves the profit. --}}
                @if (abs((float) $stock['change']) >= 0.01 || (float) $stock['closing'] > 0)
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm text-gray-700">
                        <span class="font-semibold text-gray-900">Stock at cost</span>
                        <span>Opening <strong class="tabular-nums">₹{{ rupees($stock['opening']) }}</strong></span>
                        @if ((float) $stock['added'] > 0)
                            <span>Added by stock count <strong class="tabular-nums">₹{{ rupees($stock['added']) }}</strong></span>
                        @endif
                        <span>Closing <strong class="tabular-nums">₹{{ rupees($stock['closing']) }}</strong></span>
                        <span>{{ $stock['change'] >= 0 ? 'Added to profit' : 'Taken from profit' }} <strong class="tabular-nums">₹{{ rupees(abs($stock['change'])) }}</strong></span>
                        <a href="{{ route('reports.show', ['report' => 'stock-summary', 'to' => $periodEnd->toDateString()]) }}" class="ml-auto inline-flex items-center min-h-[40px] sm:min-h-0 font-semibold text-brand-700 hover:underline">Stock summary</a>
                    </div>
                    <p class="-mt-2 text-xs text-gray-500">Net profit is revenue{{ (float) $revenue['other_income'] > 0 ? ' and other income' : '' }} less expenses, plus closing stock, less opening stock and stock added by a count. Stock is valued at weighted average purchase cost.</p>
                @endif
                {{-- Working-capital cue on the main P&L view too - profit on paper
                     means little if it's stuck in unpaid invoices. --}}
                @if ((float) $revenue['outstanding'] > 0)
                    <a href="{{ route('finance.aging') }}" class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 p-4 bg-accent-50 border border-accent-200 text-accent-900 text-sm rounded-xl hover:bg-accent-100 transition">
                        <span><strong>Outstanding receivables:</strong> ₹{{ rupees($revenue['outstanding']) }} due from customers.</span>
                        <span class="font-semibold whitespace-nowrap">See pending payments</span>
                    </a>
                @endif
            @elseif ($view === 'cash')
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-money-600">
                        <div class="text-sm font-medium text-gray-600">Cash received</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($revenue['cash_in'] + $revenue['other_cash_in']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Receipts and advances, incl. GST{{ (float) $revenue['tds_deducted'] > 0 ? ', after ₹' . rupees($revenue['tds_deducted']) . ' TDS deducted by customers' : '' }}{{ (float) $revenue['other_cash_in'] > 0 ? ', with ₹' . rupees($revenue['other_cash_in']) . ' of other income, capital, loans and refunds' : '' }}</div>
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-danger-500">
                        <div class="text-sm font-medium text-gray-600">Cash spent</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($expense['cash_out']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Amount + GST paid on expenses</div>
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] {{ $cashInHand >= 0 ? 'border-l-money-600' : 'border-l-danger-600' }}">
                        <div class="text-sm font-medium text-gray-600">Net cash flow</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold {{ $cashInHand >= 0 ? 'text-money-700' : 'text-danger-700' }} tabular-nums">{{ $cashInHand < 0 ? '-' : '' }}₹{{ rupees(abs($cashInHand)) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Cash received less cash spent in the period. Not your bank balance.</div>
                    </div>
                </div>
                <a href="{{ route('finance.aging') }}" class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 p-4 bg-accent-50 border border-accent-200 text-accent-900 text-sm rounded-xl hover:bg-accent-100 transition">
                    <span><strong>Outstanding receivables:</strong> ₹{{ rupees($revenue['outstanding']) }} due from customers.</span>
                    <span class="font-semibold whitespace-nowrap">See pending payments</span>
                </a>
            @else {{-- gst --}}
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-brand-500">
                        <div class="text-sm font-medium text-gray-600">GST collected</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($revenue['gst_collected'] + $revenue['gst_on_advances']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">On issued invoices{{ abs((float) $revenue['gst_on_advances']) >= 0.01 ? ' and advances received' : '' }}, net of credit notes</div>
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] border-l-brand-500">
                        <div class="text-sm font-medium text-gray-600">Input tax credit (ITC)</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold text-gray-900 tabular-nums">₹{{ rupees($expense['gst_itc']) }}</div>
                        <div class="mt-1 text-xs text-gray-500">{{ $company->composition_dealer ? 'A composition dealer cannot claim input credit' : 'From expense GST · claimable' }}</div>
                    </div>
                    <div class="p-5 bg-white rounded-xl border border-gray-200 border-l-[4px] {{ $gstPayable >= 0 ? 'border-l-danger-600' : 'border-l-money-600' }}">
                        <div class="text-sm font-medium text-gray-600">Net GST payable</div>
                        <div class="mt-2 font-display text-2xl sm:text-3xl font-extrabold {{ $gstPayable >= 0 ? 'text-gray-900' : 'text-money-700' }} tabular-nums">{{ $gstPayable < 0 ? '-' : '' }}₹{{ rupees(abs($gstPayable)) }}</div>
                        <div class="mt-1 text-xs text-gray-500">Payable through {{ $company->composition_dealer ? 'CMP-08' : 'GSTR-3B' }}</div>
                    </div>
                </div>
                <div class="p-4 bg-brand-50 border border-brand-200 text-brand-900 text-sm rounded-xl">
                    @if ($company->composition_dealer)
                        Net GST payable is the composition tax on your turnover plus tax on purchases under reverse charge.
                    @else
                        Net GST payable is GST collected, plus reverse charge tax, less ITC on valid vendor tax invoices. Credit you reversed in GSTR-3B{{ $expense['itc_reversed'] > 0 ? ' (₹' . rupees($expense['itc_reversed']) . ' for exempt supplies)' : '' }} is added back.
                    @endif
                </div>
            @endif

            {{-- 12-month trend --}}
            <div class="p-5 bg-white rounded-xl border border-gray-200">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-semibold text-gray-900">Revenue and expenses</div>
                        <div class="text-xs text-gray-500 mt-0.5">Last 12 months · taxable values</div>
                    </div>
                    <div class="flex items-center gap-4 text-xs">
                        <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 bg-brand-600 rounded"></span> Revenue</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 bg-danger-500 rounded"></span> Expenses</span>
                    </div>
                </div>
                @php
                    $maxVal = max(collect($trend)->max('revenue'), collect($trend)->max('expenses'), 1);
                @endphp
                <div class="mt-5 flex items-stretch gap-1 h-40">
                    @foreach ($trend as $m)
                        @php
                            $rh = $m['revenue'] > 0 ? max(4, round(($m['revenue'] / $maxVal) * 100)) : 1;
                            $eh = $m['expenses'] > 0 ? max(4, round(($m['expenses'] / $maxVal) * 100)) : 1;
                        @endphp
                        {{-- min-w-0: without it each month column's min-content
                             (the label) forces the 12-bar chart wider than small
                             phone viewports; with it flex-1 shrinks and the
                             truncate on the label does its job. --}}
                        <div class="flex-1 min-w-0 flex flex-col items-stretch" title="{{ $m['label'] }}: Revenue ₹{{ rupees($m['revenue']) }} · Expenses ₹{{ rupees($m['expenses']) }}">
                            <div class="flex-1 flex items-end gap-0.5">
                                <div class="flex-1 bg-brand-600 rounded-t" style="height: {{ $rh }}%"></div>
                                <div class="flex-1 bg-danger-400 rounded-t" style="height: {{ $eh }}%"></div>
                            </div>
                            <div class="text-xs text-center text-gray-500 mt-1 truncate">{{ $m['label'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Category breakdown + top expenses --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                {{-- By category --}}
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
                        <div>
                            <h2 class="font-display font-bold text-gray-900">Expenses by category</h2>
                            <p class="text-xs text-gray-500">Includes GST you cannot claim back. Adds up to ₹{{ rupees($byCategory->sum('total')) }}.</p>
                        </div>
                        <span class="text-xs text-gray-500">{{ $byCategory->count() }} categor{{ $byCategory->count() === 1 ? 'y' : 'ies' }}</span>
                    </div>
                    @if ($byCategory->isEmpty())
                        <div class="p-10 text-center text-gray-500 text-sm">No expenses in this period. <a href="{{ route('finance.expenses.create') }}" class="text-brand-700 font-semibold hover:underline">New expense</a></div>
                    @else
                        <ul class="divide-y divide-gray-100">
                            @foreach ($byCategory as $cat)
                                <li class="px-5 py-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <span class="w-3 h-3 rounded-sm flex-shrink-0" style="background: {{ $cat['color'] }}"></span>
                                            <span class="font-medium text-gray-900 truncate">{{ $cat['label'] }}</span>
                                            <span class="text-xs text-gray-500 flex-shrink-0">· {{ $cat['count'] }}</span>
                                        </div>
                                        <div class="text-right flex-shrink-0">
                                            <div class="font-mono font-semibold text-gray-900 tabular-nums">₹{{ rupees($cat['total']) }}</div>
                                            <div class="text-xs text-gray-500">{{ number_format($cat['share'], 1) }}%</div>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 h-1.5 bg-gray-100 rounded overflow-hidden">
                                        <div class="h-full rounded" style="width: {{ $cat['share'] }}%; background: {{ $cat['color'] }}"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                {{-- Top expenses --}}
                <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
                        <h2 class="font-display font-bold text-gray-900">Top expenses this period</h2>
                        <a href="{{ route('finance.expenses') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-sm font-semibold text-brand-700 hover:underline">View all</a>
                    </div>
                    @if ($topExpenses->isEmpty())
                        <div class="p-10 text-center text-gray-500 text-sm">No expenses in this period.</div>
                    @else
                        <ul class="divide-y divide-gray-100">
                            @foreach ($topExpenses as $e)
                                <li class="px-5 py-3 flex items-center justify-between gap-3 hover:bg-gray-50">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-block text-xs px-1.5 py-0.5 rounded font-medium whitespace-nowrap" style="background: {{ $e->categoryColor() }}20; color: {{ $e->categoryColor() }};">{{ $e->categoryLabel() }}</span>
                                            <span class="font-medium text-gray-900 truncate">{{ $e->description }}</span>
                                        </div>
                                        <div class="text-xs text-gray-500 mt-0.5 truncate">
                                            {{ $e->entry_date->format('d M Y') }}
                                            @if ($e->vendor_name) · {{ $e->vendor_name }} @endif
                                        </div>
                                    </div>
                                    <div class="text-right flex-shrink-0">
                                        <div class="font-mono font-semibold text-gray-900 tabular-nums">₹{{ rupees($e->amount) }}</div>
                                        @if ((float) $e->gst_amount > 0)
                                            <div class="text-xs text-gray-500">+ ₹{{ rupees((float) $e->gst_amount) }} GST</div>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
