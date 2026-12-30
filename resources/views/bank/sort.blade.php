<x-app-layout title="Expenses and income from the bank">
    <x-slot name="header">
        <x-breadcrumbs :items="[['label' => 'Bank reconciliation', 'href' => route('bank.index', array_filter(['account' => $account]))], ['label' => 'Expenses and income']]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Expenses and income from the bank</h1>
        <p class="text-sm text-gray-500 mt-1">Check the type of each line, then record them all together.</p>
    </x-slot>

    @php
        $money = fn ($v) => '₹' . inr((float) $v);
        $cols = 'lg:grid-cols-[1.5rem_6.5rem_minmax(0,1fr)_7.5rem_17.5rem]';
        $amounts = $rows->mapWithKeys(fn ($r) => [$r['line']->id => ['a' => $r['line']->amount(), 'in' => $r['line']->isCredit()]]);
        $ticked = $rows->where('tick', true)->map(fn ($r) => (string) $r['line']->id)->values();
        $chosen = $rows->mapWithKeys(fn ($r) => [$r['line']->id => (string) $r['as']]);
    @endphp

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-input-error :messages="$errors->get('pick')" />

            <div class="flex flex-wrap items-end justify-between gap-3">
                <p class="text-sm text-gray-600 max-w-2xl">
                    Ticked lines were recognised from the bank's wording or from what you chose before. Your choices are remembered for next time.
                    @if ($elsewhere) {{ $elsewhere }} {{ $elsewhere === 1 ? 'line matches' : 'lines match' }} an entry or an open bill. <a href="{{ route('bank.index', array_filter(['account' => $account])) }}" class="font-semibold text-brand-700 hover:underline">Review on Bank reconciliation</a>. @endif
                    @if ($locked) {{ $locked }} {{ $locked === 1 ? 'line is' : 'lines are' }} in locked books and not shown. @endif
                </p>
                @if ($accounts->count() > 1)
                    <form method="GET" action="{{ route('bank.sort') }}">
                        <label for="sort-account" class="sr-only">Bank account</label>
                        <select id="sort-account" name="account" onchange="this.form.submit()" class="h-10 border-gray-300 rounded-md shadow-sm text-sm">
                            <option value="">All accounts</option>
                            @foreach ($accounts as $a)<option value="{{ $a }}" @selected($a === $account)>{{ $a }}</option>@endforeach
                        </select>
                    </form>
                @endif
            </div>

            @if ($rows->isEmpty())
                <section class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 px-5 py-10 text-center text-sm text-gray-600">
                    No lines to sort here.
                    <a href="{{ route('bank.index') }}" class="font-semibold text-brand-700 hover:underline">Go to Bank reconciliation</a>
                </section>
            @else
                <form method="POST" action="{{ route('bank.sort.store') }}" x-data="bankSort({{ Js::from(['amounts' => $amounts, 'picked' => $ticked, 'as' => $chosen]) }})" @submit="saving = true">
                    @csrf
                    <input type="hidden" name="account" value="{{ $account }}">
                    <section class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
                        <div class="hidden lg:grid {{ $cols }} gap-x-4 px-4 py-2.5 bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-600" aria-hidden="true">
                            <div></div><div>Date</div><div>Bank narration</div><div class="text-right">Amount</div><div>Type</div>
                        </div>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($rows as $r)
                                @php
                                    $line = $r['line'];
                                    $in = $line->isCredit();
                                    $amount = ($in ? '+' : '−') . $money($line->amount());
                                @endphp
                                <li class="px-4 py-3 grid grid-cols-[1.5rem_minmax(0,1fr)_auto] {{ $cols }} gap-x-3 lg:gap-x-4 gap-y-1 items-start" :class="picked.includes('{{ $line->id }}') ? 'bg-brand-50/40' : ''">
                                    <input type="checkbox" id="pick-{{ $line->id }}" name="pick[]" value="{{ $line->id }}" x-model="picked" aria-label="Record {{ $line->description ?: 'this line' }}, {{ $amount }}"
                                           class="mt-0.5 h-5 w-5 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                                    <label for="pick-{{ $line->id }}" class="text-sm text-gray-700 whitespace-nowrap">{{ $line->txn_date->format('d M Y') }}</label>
                                    <div class="order-1 lg:order-none col-start-2 col-span-2 lg:col-auto lg:col-span-1 min-w-0">
                                        <div class="text-sm text-gray-900 break-words">{{ $line->description ?: 'No narration' }}</div>
                                        @if ($r['note'])<div class="mt-0.5 text-xs text-gray-600">{{ $r['note'] }}</div>@endif
                                    </div>
                                    <div class="text-right font-mono font-semibold text-sm tabular-nums whitespace-nowrap {{ $in ? 'text-money-700' : 'text-gray-900' }}"><span class="sr-only">{{ $in ? 'Money in' : 'Money out' }} </span>{{ $amount }}</div>
                                    <div class="order-2 lg:order-none col-start-2 col-span-2 lg:col-auto lg:col-span-1 min-w-0">
                                        <label for="as-{{ $line->id }}" class="sr-only">Type of this line</label>
                                        <select id="as-{{ $line->id }}" name="as[{{ $line->id }}]" x-model="as['{{ $line->id }}']" @change="choose('{{ $line->id }}')" :required="picked.includes('{{ $line->id }}')"
                                                class="block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm">
                                            <option value="">Choose</option>
                                            @if ($in)
                                                <optgroup label="Income, added to profit">
                                                    @foreach ($receiptCategories as $key => $c)@if ($c['income'])<option value="{{ $key }}" @selected($r['as'] === $key)>{{ $c['label'] }}</option>@endif @endforeach
                                                </optgroup>
                                                <optgroup label="Not income">
                                                    @foreach ($receiptCategories as $key => $c)@unless ($c['income'])<option value="{{ $key }}" @selected($r['as'] === $key)>{{ $c['label'] }}</option>@endunless @endforeach
                                                </optgroup>
                                            @else
                                                <optgroup label="Expense">
                                                    @foreach ($expenseCategories as $key => $c)<option value="{{ $key }}" @selected($r['as'] === $key)>{{ $c['label'] }}</option>@endforeach
                                                </optgroup>
                                            @endif
                                            <optgroup label="Other">
                                                <option value="ignore" @selected($r['as'] === 'ignore')>{{ $in ? 'Leave out of the books' : 'Not an expense, leave out' }}</option>
                                            </optgroup>
                                        </select>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                    @if ($more > 0)<p class="mt-3 text-sm text-gray-600">{{ $more }} more {{ $more === 1 ? 'line' : 'lines' }} after these.</p>@endif

                    <div class="mt-4 bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="text-sm text-gray-700" aria-live="polite">
                            <span class="font-semibold text-gray-900" x-text="picked.length + (picked.length === 1 ? ' line ticked' : ' lines ticked')"></span>
                            <span class="block text-xs text-gray-600" x-text="'Expenses ₹' + total(false) + ' · Money in ₹' + total(true)"></span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="picked = picked.length ? [] : Object.keys(as).filter(i => as[i])" x-text="picked.length ? 'Untick all' : 'Tick all with a type'" class="inline-flex items-center justify-center h-10 px-4 bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50 text-sm font-semibold rounded-md"></button>
                            <button :disabled="!picked.length || saving" class="inline-flex items-center justify-center h-10 px-5 bg-brand-700 hover:bg-brand-800 disabled:opacity-50 text-white text-sm font-semibold rounded-md">Record ticked lines</button>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-gray-500">To undo one, delete the entry in Expenses or Other income. Its bank line then comes back here. GST to claim on an expense can be added by editing it.</p>
                </form>
            @endif
        </div>
    </div>

    <script>
        window.bankSort = (start) => ({
            ...start,
            saving: false,
            choose(id) {
                const on = this.picked.includes(id);
                if (this.as[id] && !on) this.picked.push(id);
                if (!this.as[id] && on) this.picked = this.picked.filter(i => i !== id);
            },
            // Lines left out of the books are not in the totals.
            total(moneyIn) {
                const sum = this.picked.filter(i => this.amounts[i].in === moneyIn && this.as[i] !== 'ignore').reduce((s, i) => s + this.amounts[i].a, 0);
                return sum.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },
        });
    </script>
</x-app-layout>
