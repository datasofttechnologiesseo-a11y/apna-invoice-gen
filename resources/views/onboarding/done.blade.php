<x-onboarding-layout step="done">
    <div class="bg-white rounded-2xl shadow-brand ring-1 ring-gray-100 overflow-hidden text-center">
        <div class="p-8 md:p-10 bg-gradient-to-br from-brand-900 to-brand-800 text-white">
            <div class="mx-auto w-14 h-14 rounded-full bg-money-700 flex items-center justify-center">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
            <h1 class="mt-5 font-display text-2xl md:text-3xl font-extrabold">{{ $hasCustomer ? 'Setup complete' : 'Business details saved' }}</h1>
            <p class="mt-2 text-brand-100 max-w-xl mx-auto">
                {{ $hasCustomer ? 'Your business is ready to issue GST invoices.' : 'Add your customer on the invoice form, then issue the invoice.' }}
            </p>
        </div>

        <div class="p-6 md:p-10">
            <ul class="text-left divide-y divide-gray-100 border-y border-gray-100">
                @foreach ([
                    ['Business', $company->name, route('company.edit'), 'Edit'],
                    ['Customers', $hasCustomer ? '1 customer added' : 'None added yet', route('customers.index'), 'Manage'],
                    ['Address, logo, bank and UPI', 'Printed on every invoice. Add them any time.', route('company.edit'), 'Add'],
                ] as [$label, $value, $href, $link])
                    <li class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-600">{{ $label }}</p>
                            <p class="font-semibold text-gray-900 break-words">{{ $value }}</p>
                        </div>
                        <a href="{{ $href }}" aria-label="{{ $link }}: {{ $label }}" class="shrink-0 inline-flex items-center min-h-[44px] text-sm font-semibold text-brand-700 hover:underline">{{ $link }}</a>
                    </li>
                @endforeach
            </ul>

            {{-- One main step. The customer added in setup comes pre-selected; without
                 one, the invoice form adds a customer without leaving the page. --}}
            <div class="mt-8 flex flex-col items-center gap-3">
                <a href="{{ route('invoices.create', array_filter(['customer_id' => $customer?->id])) }}"
                   class="inline-flex items-center px-8 py-4 bg-brand-700 hover:bg-brand-800 text-white font-bold rounded-xl shadow-brand transition text-lg">
                    Create your first invoice
                    <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5-5 5M5 12h13"/></svg>
                </a>
                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-sm">
                    @unless ($hasCustomer)
                        <a href="{{ route('customers.create') }}" class="text-brand-700 hover:underline font-medium">Add a customer first</a>
                        <span class="text-gray-300" aria-hidden="true">·</span>
                    @endunless
                    <a href="{{ route('dashboard') }}" class="text-gray-600 hover:text-gray-900 hover:underline font-medium">Go to dashboard</a>
                </div>
            </div>

            <div class="mt-8 pt-6 border-t text-sm text-gray-500">
                Need help? Read the <a href="{{ route('help') }}" class="text-brand-700 hover:underline font-medium">help guide</a>,
                call or WhatsApp <a href="{{ config('seo.contact.whatsapp_url') }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline font-medium font-mono">{{ config('seo.contact.phone_display') }}</a>,
                or <a href="{{ route('pages.contact') }}" class="text-brand-700 hover:underline font-medium">send us a message</a>.
            </div>
        </div>
    </div>
</x-onboarding-layout>
