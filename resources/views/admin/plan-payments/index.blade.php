<x-layouts.admin title="Subscriptions" subtitle="Match each UPI reference with the bank account, then confirm it">
    @if ($errors->any())<x-flash type="error" :message="$errors->first()" :auto="false" />@endif

    <dl class="kpis mt-4 grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach ([['Payments to check', $counts['pending'] ?? 0], ['Active subscriptions', $active], ['Ending or just ended', $renewalCount], ['Confirmed this month', '₹' . inr($collected, 0)]] as [$k, $v])
            <div class="bg-white rounded-xl border border-gray-200 p-4">
                <dt class="text-sm text-gray-600">{{ $k }}</dt>
                <dd class="mt-1 font-display text-2xl font-extrabold text-gray-900 tabular-nums">{{ $v }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="my-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="Payment status">
            @foreach (['pending' => 'To check', 'approved' => 'Confirmed', 'rejected' => 'Not found', 'renewals' => 'Renewals'] as $key => $label)
                <a href="{{ route('admin.plan-payments.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif
                   class="inline-flex items-center min-h-[40px] px-4 rounded-lg text-sm font-semibold {{ $status === $key ? 'bg-gray-900 text-white' : 'bg-white ring-1 ring-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $label }} ({{ $key === 'renewals' ? $renewalCount : ($counts[$key] ?? 0) }})</a>
            @endforeach
        </nav>
        @if (\App\Services\PlanInvoice::ready())
            <form method="GET" action="{{ route('admin.plan-payments.export') }}" class="flex flex-wrap items-center gap-2">
                <label for="gst-month" class="text-sm font-medium text-gray-700">GST invoices for</label>
                <input id="gst-month" type="month" name="month" value="{{ now()->format('Y-m') }}" required class="h-10 rounded-lg border-gray-300 text-sm">
                <button class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-white ring-1 ring-gray-300 hover:bg-gray-50 text-gray-800 text-sm font-semibold">Download CSV</button>
            </form>
        @endif
    </div>

    @if (config('billing.upi_id') === '')
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">The plan is switched off: set BILLING_UPI_ID in the server's .env file to take payments.</p>
    @endif

    @if (config('billing.upi_id') !== '' && ! \App\Services\PlanInvoice::ready())
        <p class="mb-4 p-4 rounded-lg bg-accent-50 border border-accent-200 text-sm text-accent-900">Customers get a plain receipt until BILLING_GSTIN and BILLING_ADDRESS are set in the server's .env file. Once set, payments confirmed before get their GST invoice by email the next morning.</p>
    @endif

    @if ($renewals)
        <ul class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100 text-sm">
            @forelse ($renewals as $u)
                <li class="p-4 sm:px-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
                    <div class="min-w-0">
                        <a href="{{ route('admin.users.show', $u) }}" class="font-semibold text-brand-700 hover:underline">{{ $u->name }}</a>
                        <p class="text-gray-600 break-words">{{ $u->email }}{{ $u->phone ? ', ' . $u->phone : '' }}</p>
                    </div>
                    @php $over = $u->plan_ends_on->lt(now()->startOfDay()); @endphp
                    <p class="font-semibold {{ $over ? 'text-danger-700' : 'text-accent-800' }}">{{ $over ? 'Ended' : 'Ends' }} {{ $u->plan_ends_on->format('d M Y') }}</p>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-gray-500">No subscription ends in the next 7 days or ended in the last 30.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $renewals->links() }}</div>
    @else
    <ul class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
        @forelse ($payments as $p)
            <li class="p-4 sm:px-5 lg:flex lg:items-center lg:justify-between lg:gap-6">
                <div class="min-w-0 text-sm">
                    <p class="font-semibold text-gray-900 text-base tabular-nums">₹{{ inr($p->amount, 0) }} <span class="font-normal text-gray-600 text-sm">for {{ $p->periodLabel() }}</span></p>
                    <p class="mt-0.5 tabular-nums text-gray-900">@if ($p->upi_reference) UPI reference <strong class="select-all">{{ $p->upi_reference }}</strong> @else Month earned by referring friends @endif</p>
                    <p class="mt-0.5 text-gray-600 break-words">
                        @if ($p->user)
                            <a href="{{ route('admin.users.show', $p->user) }}" class="font-medium text-brand-700 hover:underline">{{ $p->user->name }}</a>, {{ $p->user->email }}{{ $p->user->phone ? ', ' . $p->user->phone : '' }}
                        @else
                            Account closed
                        @endif
                    </p>
                    <p class="mt-0.5 text-gray-500">
                        Sent {{ $p->created_at->format('d M Y, g:i A') }}@if ($p->ends_on). Plan {{ $p->starts_on->format('d M Y') }} to {{ $p->ends_on->format('d M Y') }}@endif
                        @if ($p->note). Note: {{ $p->note }}@endif
                        @if ($p->invoice_number)<br>GST invoice {{ $p->invoice_number }}, {{ $p->invoice_date->format('d M Y') }}@endif
                    </p>
                </div>
                @if ($p->status !== 'approved' && $p->user)
                    <div class="mt-3 lg:mt-0 flex flex-wrap items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('admin.plan-payments.approve', $p) }}">
                            @csrf
                            <button class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-money-700 hover:bg-money-800 text-white text-sm font-semibold">Money received</button>
                        </form>
                        @if ($p->status === 'pending')
                            <form method="POST" action="{{ route('admin.plan-payments.reject', $p) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <input name="note" maxlength="200" aria-label="Note for the customer" placeholder="Note for the customer" class="h-10 w-52 rounded-lg border-gray-300 text-sm">
                                <button class="inline-flex items-center min-h-[40px] px-4 rounded-lg bg-white ring-1 ring-gray-300 hover:bg-gray-50 text-gray-800 text-sm font-semibold">Not found</button>
                            </form>
                        @endif
                    </div>
                @endif
            </li>
        @empty
            <li class="px-4 py-10 text-center text-gray-500">{{ $status === 'pending' ? 'No payments to check.' : 'Nothing here yet.' }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.admin>
