<x-app-layout :title="$customer->exists ? 'Edit customer' : 'New customer'">
    <x-slot name="header">
        <x-breadcrumbs :items="[
            ['label' => 'Customers', 'href' => route('customers.index')],
            ['label' => $customer->exists ? $customer->name : 'New customer'],
        ]" />
        <h1 class="font-display font-extrabold text-xl sm:text-2xl text-gray-900 leading-tight">
            {{ $customer->exists ? 'Edit customer' : 'New customer' }}
        </h1>
    </x-slot>

    @php
        // GSTIN state code => state id, so typing a GSTIN fills the state.
        $stateByCode = $states->filter(fn ($st) => $st->gst_code)->mapWithKeys(fn ($st) => [str_pad((string) $st->gst_code, 2, '0', STR_PAD_LEFT) => $st->id]);
    @endphp
    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}"
                  x-data="{
                      country: @js(old('country', $customer->country ?? 'India')),
                      stateByCode: @js($stateByCode),
                      stateFromGstin: false,
                      gstinTyped(value) {
                          const code = (value || '').trim().slice(0, 2);
                          const id = /^[0-9]{2}$/.test(code) ? this.stateByCode[code] : null;
                          if (id && String(this.$refs.state.value) !== String(id)) {
                              this.$refs.state.value = id;
                              this.stateFromGstin = true;
                          }
                      },
                  }"
                  class="bg-white rounded-xl ring-1 ring-gray-200 overflow-hidden">
                @csrf
                @if ($customer->exists) @method('PATCH') @endif

                @if ($errors->any())
                    <div class="m-5 sm:m-6 mb-0 p-3 rounded-lg bg-danger-50 border border-danger-200 text-danger-800 text-sm" role="alert">
                        Check the {{ \Illuminate\Support\Str::plural('field', count($errors->keys())) }} marked below.
                    </div>
                @endif

                {{-- Section: Customer details --}}
                <section class="p-5 sm:p-8 border-b border-gray-100">
                    <h2 class="text-sm font-bold text-gray-900">Customer details</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Shown on your invoices.</p>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="md:col-span-2">
                            <x-input-label for="name" value="Customer name *" />
                            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $customer->name)" required autofocus autocomplete="off" placeholder="e.g. Acme Consulting LLP" aria-describedby="name-hint" />
                            <p id="name-hint" class="mt-1 text-xs text-gray-500">Legal name, as printed on invoices.</p>
                            <x-input-error :messages="$errors->get('name')" for="name" class="mt-2" />
                        </div>
                        <div class="md:col-span-2">
                            <x-input-label for="gstin" value="GSTIN (optional, for B2B)" />
                            <x-text-input id="gstin" name="gstin" type="text" class="mt-1 block w-full uppercase font-mono" :value="old('gstin', $customer->gstin)" maxlength="15" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="27AAACT2727Q1ZW" aria-describedby="gstin-hint" @input="gstinTyped($event.target.value)" />
                            <p id="gstin-hint" class="mt-1 text-xs text-gray-500">15 characters. The state is filled from the first two digits. Leave blank for unregistered (B2C) customers.</p>
                            <x-input-error :messages="$errors->get('gstin')" for="gstin" class="mt-2" />
                        </div>
                    </div>
                </section>

                {{-- Section: Contact --}}
                <section class="p-5 sm:p-8 border-b border-gray-100">
                    <h2 class="text-sm font-bold text-gray-900">Contact</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Used to send invoices and payment reminders.</p>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <x-input-label for="email" value="Email" />
                            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $customer->email)" autocomplete="off" placeholder="billing@customer.com" aria-describedby="email-hint" />
                            <p id="email-hint" class="mt-1 text-xs text-gray-500">Optional.</p>
                            <x-input-error :messages="$errors->get('email')" for="email" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="phone" value="Phone" />
                            <x-text-input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="off" class="mt-1 block w-full" :value="old('phone', $customer->phone)" placeholder="+91 98765 43210" aria-describedby="phone-hint" />
                            <p id="phone-hint" class="mt-1 text-xs text-gray-500">Needed to share invoices on WhatsApp.</p>
                            <x-input-error :messages="$errors->get('phone')" for="phone" class="mt-2" />
                        </div>
                        @php
                            $usualDays = (int) (auth()->user()?->ensureCompany()?->default_due_days ?? 15);
                            $creditDays = old('credit_days', $customer->credit_days);
                        @endphp
                        <div>
                            <x-input-label for="credit_days" value="Credit period" />
                            <select id="credit_days" name="credit_days" class="mt-1 block w-full h-10 border-gray-300 focus:border-brand-600 focus:ring-brand-600 rounded-md shadow-sm text-sm" aria-describedby="credit_days-hint">
                                <option value="" @selected($creditDays === null || $creditDays === '')>Usual terms ({{ \App\Models\Company::paymentTermLabel($usualDays) }})</option>
                                @foreach (array_unique(array_merge(\App\Models\Company::PAYMENT_TERM_CHOICES, ($creditDays === null || $creditDays === '') ? [] : [(int) $creditDays])) as $d)
                                    <option value="{{ $d }}" @selected($creditDays !== null && $creditDays !== '' && (int) $creditDays === (int) $d)>{{ \App\Models\Company::paymentTermLabel((int) $d) }}</option>
                                @endforeach
                            </select>
                            <p id="credit_days-hint" class="mt-1 text-xs text-gray-500">How long this customer gets to pay. Sets the due date on their invoices.</p>
                            <x-input-error :messages="$errors->get('credit_days')" for="credit_days" class="mt-2" />
                        </div>
                        @if (\App\Services\OpeningBalances::available())
                            <div>
                                <x-input-label for="opening_balance" value="Opening balance (₹)" />
                                <input id="opening_balance" name="opening_balance" type="number" step="0.01" min="0" inputmode="decimal"
                                       value="{{ old('opening_balance', (float) ($customer->opening_balance ?? 0) > 0 ? $customer->opening_balance : '') }}"
                                       aria-describedby="opening_balance-hint"
                                       class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm text-right tabular-nums focus:border-brand-600 focus:ring-brand-600">
                                <p id="opening_balance-hint" class="mt-1 text-xs text-gray-500">What this customer owed you on the day you started keeping books here. Leave blank if nothing.</p>
                                <x-input-error :messages="$errors->get('opening_balance')" for="opening_balance" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label for="opening_balance_on" value="As on" />
                                <input id="opening_balance_on" name="opening_balance_on" type="date"
                                       value="{{ old('opening_balance_on', $customer->opening_balance_on?->toDateString()) }}" max="{{ now('Asia/Kolkata')->toDateString() }}"
                                       class="mt-1 block w-full h-10 border-gray-300 rounded-md shadow-sm text-sm focus:border-brand-600 focus:ring-brand-600">
                                <p class="mt-1 text-xs text-gray-500">Blank means today.</p>
                                <x-input-error :messages="$errors->get('opening_balance_on')" for="opening_balance_on" class="mt-1" />
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Section: Billing address --}}
                <section class="p-5 sm:p-8">
                    <h2 class="text-sm font-bold text-gray-900">Billing address</h2>
                    <p class="text-xs text-gray-500 mt-0.5">The state sets the place of supply.</p>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="md:col-span-2">
                            <x-input-label for="address_line1" value="Address line 1" />
                            <x-text-input id="address_line1" name="address_line1" type="text" class="mt-1 block w-full" :value="old('address_line1', $customer->address_line1)" placeholder="Building, street" />
                            <x-input-error :messages="$errors->get('address_line1')" for="address_line1" class="mt-2" />
                        </div>
                        <div class="md:col-span-2">
                            <x-input-label for="address_line2" value="Address line 2" />
                            <x-text-input id="address_line2" name="address_line2" type="text" class="mt-1 block w-full" :value="old('address_line2', $customer->address_line2)" placeholder="Area, landmark (optional)" />
                            <x-input-error :messages="$errors->get('address_line2')" for="address_line2" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="city" value="City" />
                            <x-text-input id="city" name="city" type="text" class="mt-1 block w-full" :value="old('city', $customer->city)" placeholder="e.g. Mumbai" />
                            <x-input-error :messages="$errors->get('city')" for="city" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="state_id" value="State *" />
                            <select id="state_id" name="state_id" x-ref="state" @change="stateFromGstin = false" required aria-describedby="state_id-hint{{ $errors->has('state_id') ? ' state_id-error' : '' }}" @error('state_id') aria-invalid="true" @enderror class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-brand-600 focus:ring-brand-600">
                                <option value="">Select state</option>
                                @foreach ($states as $s)
                                    <option value="{{ $s->id }}" @selected(old('state_id', $customer->state_id) == $s->id)>{{ $s->name }} ({{ $s->gst_code }})</option>
                                @endforeach
                            </select>
                            <p id="state_id-hint" class="mt-1 text-xs text-gray-500">
                                <span x-show="stateFromGstin" x-cloak class="text-brand-700">Filled from the GSTIN. You can change it.</span>
                                <span x-show="! stateFromGstin">CGST + SGST (same state) or IGST (other state).</span>
                            </p>
                            <x-input-error :messages="$errors->get('state_id')" for="state_id" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="postal_code" value="PIN code" />
                            <x-text-input id="postal_code" name="postal_code" type="text" inputmode="numeric" maxlength="10" x-bind:inputmode="(country || '').trim().toLowerCase() === 'india' ? 'numeric' : 'text'" x-bind:maxlength="(country || '').trim().toLowerCase() === 'india' ? 6 : 10" autocomplete="off" class="mt-1 block w-full" :value="old('postal_code', $customer->postal_code)" placeholder="6 digits" />
                            <x-input-error :messages="$errors->get('postal_code')" for="postal_code" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="country" value="Country *" />
                            <x-text-input id="country" name="country" type="text" class="mt-1 block w-full" :value="old('country', $customer->country ?? 'India')" x-model="country" autocomplete="off" required />
                            <x-input-error :messages="$errors->get('country')" for="country" class="mt-2" />
                        </div>
                    </div>
                </section>

                {{-- Action bar --}}
                <div class="px-5 sm:px-8 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-2">
                    <a href="{{ route('customers.index') }}" class="inline-flex items-center h-10 px-4 rounded-md text-sm font-semibold text-gray-800 bg-white ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Cancel</a>
                    <x-primary-button>{{ $customer->exists ? 'Save changes' : 'Save customer' }}</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
