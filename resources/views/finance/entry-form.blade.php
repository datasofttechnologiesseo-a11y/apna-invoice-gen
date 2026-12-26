<x-app-layout title="Expense entry">
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">
                {{ $expense->exists ? 'Edit expense' : 'Add expense' }}
            </h1>
            <a href="{{ route('finance.expenses') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-sm text-gray-600 hover:text-gray-900">← All expenses</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('finance.partials.tabs')

            @if (session('error'))
                <div class="p-3 bg-danger-50 border border-danger-200 text-danger-800 rounded text-sm flex items-start gap-2" role="alert">
                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-danger-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m0-6V8m0 13a9 9 0 110-18 9 9 0 010 18z"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @isset($duplicateOf)
                <div class="p-3 bg-brand-50 border border-brand-200 text-brand-900 rounded-lg text-sm" role="status">
                    Copy of the expense dated {{ $duplicateOf->entry_date?->format('d M Y') }}. Check the date and amount, then save.
                </div>
            @endisset

            @unless ($expense->exists || isset($duplicateOf))
                {{-- ─── Chooser: which kind of expense are you recording? ─── --}}
                <div>
                    <div class="mb-3">
                        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wider">How was this paid?</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Choose by the bill you have. Both post to your P&amp;L the same way.</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                        {{-- Card 1: Standard Expense (selected/default) --}}
                        <div class="relative bg-white border-2 border-brand-600 rounded-xl p-5 shadow-sm">
                            <div class="flex items-start gap-3">
                                <div class="flex-shrink-0 w-11 h-11 rounded-lg bg-brand-50 text-brand-700 flex items-center justify-center">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h2m3 0h5m-1-9h2a2 2 0 012 2v10a2 2 0 01-2 2H6a2 2 0 01-2-2V8a2 2 0 012-2h2"/>
                                        <rect x="8" y="4" width="8" height="4" rx="1" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <h3 class="font-bold text-gray-900">Standard expense</h3>
                                    <p class="text-xs text-gray-500 mt-0.5">Bank · UPI · Card · Cheque</p>
                                </div>
                            </div>
                            <p class="text-sm text-gray-700 mt-3">
                                For a <strong>proper bill or tax invoice</strong> from the vendor, paid by bank transfer, UPI, card or cheque.
                            </p>
                            <ul class="mt-3 space-y-1 text-xs text-gray-600">
                                <li class="flex items-start gap-1.5"><span class="text-money-700 font-bold">✓</span><span>ITC claimable if the vendor is GST-registered</span></li>
                                <li class="flex items-start gap-1.5"><span class="text-money-700 font-bold">✓</span><span>Amount, date and category only</span></li>
                                <li class="flex items-start gap-1.5"><span class="text-money-700 font-bold">✓</span><span>For office rent, salaries, SaaS and utilities</span></li>
                            </ul>
                            <div class="mt-4 text-xs text-brand-700 font-semibold inline-flex items-center gap-1">
                                ↓ Fill in the form below
                            </div>
                        </div>

                        {{-- Card 2: Cash Memo --}}
                        <a href="{{ route('finance.cash-memos.create') }}" class="group relative bg-white border-2 border-gray-200 hover:border-accent-500 hover:shadow-md transition-all rounded-xl p-5 shadow-sm block">
                            <div class="flex items-start gap-3">
                                <div class="flex-shrink-0 w-11 h-11 rounded-lg bg-accent-50 text-accent-700 flex items-center justify-center">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <h3 class="font-bold text-gray-900 group-hover:text-accent-700">Cash memo <span class="text-xs font-semibold text-accent-700 bg-accent-50 px-2 py-0.5 rounded uppercase tracking-wider align-middle ml-1">Generates voucher</span></h3>
                                    <p class="text-xs text-gray-500 mt-0.5">Cash purchase without a proper bill</p>
                                </div>
                            </div>
                            <p class="text-sm text-gray-700 mt-3">
                                For <strong>cash paid to a small or unregistered vendor</strong> who does not issue a tax invoice, such as petty cash, repairs, stationery or food.
                            </p>
                            <ul class="mt-3 space-y-1 text-xs text-gray-600">
                                <li class="flex items-start gap-1.5"><span class="text-accent-700 font-bold">✓</span><span>Printable A4 cash memo as your purchase voucher</span></li>
                                <li class="flex items-start gap-1.5"><span class="text-accent-700 font-bold">✓</span><span>Creates the matching expense entry</span></li>
                                <li class="flex items-start gap-1.5"><span class="text-accent-700 font-bold">✓</span><span>FY-wise memo number, e.g. CM/26-27/0001</span></li>
                            </ul>
                            <div class="mt-4 text-xs text-accent-700 font-semibold inline-flex items-center gap-1 group-hover:underline">
                                Create cash memo →
                            </div>
                        </a>

                    </div>
                </div>
            @endunless

            <div class="p-6 sm:p-8 bg-white shadow sm:rounded-lg">
                <form method="POST" action="{{ $expense->exists ? route('finance.expenses.update', $expense) : route('finance.expenses.store') }}" class="space-y-6">
                    @csrf
                    @if ($expense->exists) @method('PATCH') @endif
                    {{-- The same form sent twice is saved once. See App\Support\SavedOnce. --}}
                    @unless ($expense->exists)
                        <input type="hidden" name="form_key" value="{{ old('form_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    @endunless

                    @if ($errors->any())
                        <div class="p-4 rounded-lg bg-danger-50 border border-danger-200 text-danger-800 text-sm">
                            <div class="font-semibold mb-1">Correct the following before saving:</div>
                            <ul class="list-disc pl-5 space-y-0.5">
                                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <x-input-label for="entry_date" value="Date *" />
                            <x-text-input id="entry_date" name="entry_date" type="date" class="mt-1 block w-full"
                                          :value="old('entry_date', $expense->entry_date?->toDateString() ?? now()->toDateString())" required />
                            <x-input-error :messages="$errors->get('entry_date')" for="entry_date" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="category" value="Category *" />
                            <select id="category" name="category" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600" required>
                                <option value="">Select category</option>
                                @foreach (config('expense_categories') as $key => $cfg)
                                    <option value="{{ $key }}" @selected(old('category', $expense->category) === $key) title="{{ $cfg['desc'] }}">{{ $cfg['label'] }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('category')" for="category" class="mt-2" />
                        </div>

                        <div class="md:col-span-2">
                            <x-input-label for="description" value="Description *" />
                            <x-text-input id="description" name="description" type="text" class="mt-1 block w-full"
                                          :value="old('description', $expense->description)"
                                          placeholder="E.g. July office rent, AWS subscription May, Flight BOM→DEL" required maxlength="255" />
                            <x-input-error :messages="$errors->get('description')" for="description" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="vendor_name" value="Vendor / paid to" />
                            <x-text-input id="vendor_name" name="vendor_name" type="text" class="mt-1 block w-full"
                                          :value="old('vendor_name', $expense->vendor_name)" maxlength="120"
                                          placeholder="E.g. Urban Properties LLP" />
                            <x-input-error :messages="$errors->get('vendor_name')" for="vendor_name" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="payment_method" value="Payment method" />
                            <select id="payment_method" name="payment_method" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                @foreach (['bank' => 'Bank transfer / NEFT', 'upi' => 'UPI', 'card' => 'Card', 'cash' => 'Cash', 'cheque' => 'Cheque', 'other' => 'Other'] as $v => $label)
                                    <option value="{{ $v }}" @selected(old('payment_method', $expense->payment_method ?? 'bank') === $v)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <x-input-label for="amount" value="Amount (excl. GST) *" />
                            <div class="mt-1 relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">₹</span>
                                <x-text-input inputmode="decimal" id="amount" name="amount" type="number" step="any" min="0" class="block w-full pl-8"
                                              :value="plain_amount(old('amount', $expense->amount))" required />
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Taxable value, before GST.</p>
                            <x-input-error :messages="$errors->get('amount')" for="amount" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="gst_amount" value="GST paid (Input Tax Credit)" />
                            <div class="mt-1 relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">₹</span>
                                <x-text-input inputmode="decimal" id="gst_amount" name="gst_amount" type="number" step="any" min="0" class="block w-full pl-8"
                                              :value="plain_amount(old('gst_amount', $expense->gst_amount))" placeholder="0" />
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Enter only with a valid tax invoice from the vendor. Claimable in GSTR-3B.</p>
                            <x-input-error :messages="$errors->get('gst_amount')" for="gst_amount" class="mt-2" />

                            {{-- Interstate flag - appears only if GST has been entered. Default unchecked
                                 (intra-state) since that's the most common case for a sub-₹5cr business
                                 buying from local vendors. Tick when the supplier billed IGST instead
                                 of CGST+SGST (e.g. SaaS billed from a different state). --}}
                            <label class="mt-3 flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="is_interstate" value="1"
                                       @checked(old('is_interstate', $expense->is_interstate ?? false))
                                       class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                                <span>
                                    <span class="font-medium">Inter-state purchase (IGST)</span>
                                    <span class="block text-xs text-gray-500">Tick if the vendor is in another state and charged IGST. Leave unticked for local purchases (CGST + SGST).</span>
                                </span>
                            </label>

                            {{-- ITC eligibility (CGST Act §17(5)). Default TICKED - most
                                 business purchases are claimable. Untick for blocked
                                 credits so the GSTR-3B helper excludes them. --}}
                            @php $isComposition = (bool) auth()->user()->ensureCompany()->composition_dealer; @endphp
                            <label class="mt-3 flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="itc_eligible" value="1"
                                       @checked(old('itc_eligible', $expense->itc_eligible ?? ! $isComposition)) @disabled($isComposition)
                                       class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                                <span>
                                    <span class="font-medium">Eligible for input tax credit</span>
                                    <span class="block text-xs text-gray-500">Untick for blocked credit under Section 17(5) (motor vehicles, staff food and catering, personal use) or items for exempt supplies. This GST is then left out of GSTR-3B.</span>
                                </span>
                            </label>
                        </div>

                        <div>
                            <x-input-label for="reference_number" value="Reference number" />
                            <x-text-input id="reference_number" name="reference_number" type="text" class="mt-1 block w-full font-mono"
                                          :value="old('reference_number', $expense->reference_number)" maxlength="50"
                                          placeholder="Cheque no. / UPI ref / Txn ID" />
                        </div>
                        <div></div>

                        <div class="md:col-span-2">
                            <x-input-label for="notes" value="Notes" />
                            <textarea id="notes" name="notes" rows="3" maxlength="1000"
                                      class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">{{ old('notes', $expense->notes) }}</textarea>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                        <a href="{{ route('finance.expenses') }}" class="inline-flex items-center min-h-[40px] sm:min-h-0 text-sm text-gray-600 hover:underline">Cancel</a>
                        <div class="flex items-center gap-3">
                            @if ($expense->exists)
                                <x-confirm-form
                                    :action="route('finance.expenses.destroy', $expense)"
                                    method="DELETE"
                                    title="Delete this expense?"
                                    message="This cannot be undone."
                                    confirmLabel="Delete expense"
                                    confirmClass="bg-danger-600 hover:bg-danger-700"
                                    tone="danger">
                                    <button type="button" class="px-3 py-2 text-danger-600 hover:bg-danger-50 rounded text-sm font-semibold">Delete</button>
                                </x-confirm-form>
                            @endif
                            <x-primary-button>{{ $expense->exists ? 'Save changes' : 'Add expense' }}</x-primary-button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
