<x-app-layout title="Other income">
    <x-slot name="header">
        <x-breadcrumbs :items="[['label' => 'Profit & loss', 'href' => route('finance.index')], ['label' => 'Other income']]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">Other income</h1>
        <p class="text-sm text-gray-500 mt-1">Money received that is not from a sale: interest, owner's money, loans and refunds.</p>
    </x-slot>
    @php
        $field = 'mt-1 block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm';
        $label = 'block text-sm font-medium text-gray-700';
        $today = \App\Models\Invoice::todayInIndia();
        $v = fn ($key, $default = '') => old($key, $editing ? ($key === 'received_on' ? $editing->received_on->toDateString() : $editing->{$key}) : $default);
        $methods = ['bank' => ['label' => 'Bank transfer']] + config('payment_methods.methods');
    @endphp
    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            @if ($errors->any())<x-flash type="error" :message="$errors->all()[0]" :auto="false" />@endif
            @include('finance.partials.tabs')

            <div class="grid lg:grid-cols-[22rem_minmax(0,1fr)] gap-6">
                <form method="POST" action="{{ $editing ? route('finance.other-income.update', $editing) : route('finance.other-income.store') }}"
                      x-data="{ kind: @js((string) $v('category')) }" class="bg-white rounded-xl ring-1 ring-gray-200 shadow-sm p-4 sm:p-5 space-y-4">
                    <h2 class="font-semibold text-gray-900">{{ $editing ? 'Change entry' : 'Add money received' }}</h2>
                    <div>
                        <label for="category" class="{{ $label }}">What is it?</label>
                        <select id="category" name="category" required x-model="kind" class="{{ $field }}">@include('finance.partials.receipt-options')</select>
                    </div>
                    @include('finance.partials.receipt-hint')
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="amount" class="{{ $label }}">Amount (₹)</label>
                            <input type="number" id="amount" name="amount" step="0.01" min="0.01" inputmode="decimal" required value="{{ $v('amount') }}" class="{{ $field }}">
                        </div>
                        <div>
                            <label for="received_on" class="{{ $label }}">Date</label>
                            <input type="date" id="received_on" name="received_on" max="{{ $today }}" required value="{{ $v('received_on', $today) }}" class="{{ $field }}">
                        </div>
                    </div>
                    <div>
                        <label for="description" class="{{ $label }}">Description</label>
                        <input id="description" name="description" required maxlength="255" value="{{ $v('description') }}" placeholder="Savings account interest" class="{{ $field }}">
                    </div>
                    <div>
                        <label for="party_name" class="{{ $label }}">Received from (optional)</label>
                        <input id="party_name" name="party_name" maxlength="120" value="{{ $v('party_name') }}" class="{{ $field }}">
                    </div>
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label for="method" class="{{ $label }}">Received by</label>
                            <select id="method" name="method" required class="{{ $field }}">
                                @foreach ($methods as $key => $m)<option value="{{ $key }}" @selected($v('method', 'bank') === $key)>{{ $m['label'] ?? ucfirst($key) }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label for="reference_number" class="{{ $label }}">Reference</label>
                            <input id="reference_number" name="reference_number" maxlength="80" value="{{ $v('reference_number') }}" placeholder="Optional" class="{{ $field }}">
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-brand-700 hover:bg-brand-800 text-white shadow-sm">{{ $editing ? 'Save changes' : 'Add entry' }}</button>
                        @if ($editing)<a href="{{ route('finance.other-income.index') }}" class="inline-flex items-center justify-center h-10 px-4 rounded-md text-sm font-semibold bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50">Cancel</a>@endif
                    </div>
                    @csrf
                    @if ($editing) @method('PATCH') @endif
                </form>

                <section class="bg-white rounded-xl ring-1 ring-gray-200 shadow-sm overflow-hidden min-w-0 flex flex-col">
                    <div class="px-4 sm:px-5 py-3 border-b border-gray-100 flex flex-wrap gap-x-6 gap-y-1 text-sm text-gray-700">
                        <span>Income <strong class="tabular-nums text-gray-900">₹{{ inr($incomeTotal) }}</strong></span>
                        <span>Not income <strong class="tabular-nums text-gray-900">₹{{ inr($allTotal - $incomeTotal) }}</strong></span>
                    </div>
                    @if ($rows->isEmpty())
                        <p class="my-auto px-5 py-10 text-center text-sm text-gray-500">No entries yet. Add one here, or pick Other income on a money-in line in <a href="{{ route('bank.index') }}" class="font-semibold text-brand-700 hover:underline">Bank reconciliation</a>.</p>
                    @else
                        <ul class="divide-y divide-gray-100">
                            @foreach ($rows as $r)
                                <li class="px-4 sm:px-5 py-3 flex items-start justify-between gap-4">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-gray-900 break-words">{{ $r->categoryLabel() }}</div>
                                        <div class="text-sm text-gray-600 break-words">{{ collect([$r->party_name, $r->description])->filter()->implode(' · ') }}</div>
                                        <div class="text-xs text-gray-500 break-words">{{ collect([$r->received_on->format('d M Y'), $methods[$r->method]['label'] ?? ucfirst($r->method), $r->reference_number])->filter()->implode(' · ') }}</div>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <div class="font-mono font-semibold tabular-nums whitespace-nowrap {{ $r->isIncome() ? 'text-money-700' : 'text-gray-900' }}">₹{{ inr($r->amount) }}</div>
                                        <div class="flex justify-end gap-3 text-sm">
                                            <a href="{{ route('finance.other-income.index', ['edit' => $r->id]) }}" class="inline-flex items-center min-h-[40px] text-brand-700 hover:underline">Edit</a>
                                            <x-confirm-form :action="route('finance.other-income.destroy', $r)" method="DELETE" title="Delete this entry?" message="It is removed from your books. A bank line matched to it goes back to review." confirmLabel="Delete entry" confirmClass="bg-danger-600 hover:bg-danger-700" tone="danger">
                                                <button type="button" class="inline-flex items-center min-h-[40px] text-danger-600 hover:underline">Delete</button>
                                            </x-confirm-form>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($rows->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $rows->links() }}</div>@endif
                    @endif
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
