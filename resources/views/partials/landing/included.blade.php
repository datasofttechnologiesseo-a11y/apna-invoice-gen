{{--
    What an account includes, stated as facts about Apna Invoice only.
    id="pricing" keeps the old home page anchor working.
--}}
@php
    $included = [
        ['Invoices and quotations', 'Also credit notes, proforma invoices and delivery challans.'],
        ['GST returns', 'GSTR-1 JSON, GSTR-3B, IFF, CMP-08 and GSTR-9, with a filing record.'],
        ['GSTR-2B match', 'Each supplier bill checked against your 2B.'],
        ['E-invoice and e-way bill', 'Upload files for the government portals.'],
        ['Purchases and stock', 'Supplier bills with input tax credit, and stock in and out.'],
        ['Bank matching', 'Statement lines matched to receipts and payments.'],
        ['Team access', 'Logins for billing staff and your CA, each with its own role.'],
        ['Backups', 'Download all your data any time, or get it by email every week.'],
    ];
@endphp
<section id="pricing" aria-labelledby="lp-included-title" class="scroll-mt-20 bg-gradient-to-b from-brand-50 to-white">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:px-6 md:py-14 lg:py-16 lg:grid-cols-12 lg:gap-12 lg:px-8">
        {{-- The price --}}
        <div class="lg:col-span-4">
            <div class="relative overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-brand-800 to-brand-950 p-7 text-white shadow-2xl shadow-brand-950/25 sm:p-8">
                <div class="stage-lines pointer-events-none absolute inset-0" aria-hidden="true"></div>
                <p class="relative text-sm font-semibold text-brand-50">Monthly plan</p>
                <p class="relative mt-2">
                    <span class="font-display text-6xl font-extrabold tracking-tight tabular-nums">₹{{ config('billing.price') }}</span>
                    <span class="mt-1 block text-brand-50">per month, GST included</span>
                </p>
                <p class="relative mt-3 text-sm leading-relaxed text-brand-50">Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations come with your account, with every feature open. No card required.</p>
                <x-subscribe-link class="relative mt-6 flex min-h-[48px] items-center justify-center rounded-lg bg-accent-400 px-5 font-bold text-accent-950 shadow-sm transition hover:bg-accent-300 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Subscribe</x-subscribe-link>
                @guest
                    <a href="#signup" data-lp-signup class="relative mt-3 flex min-h-[48px] items-center justify-center rounded-lg bg-white px-5 font-semibold text-brand-800 shadow-sm transition hover:bg-brand-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Create account</a>
                @endguest
            </div>
            <div class="mt-4 flex gap-3 rounded-2xl bg-accent-50 p-4 ring-1 ring-accent-200">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-accent-500 text-accent-950" aria-hidden="true">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                </span>
                <p class="text-sm leading-relaxed text-gray-800"><strong class="font-semibold text-gray-900">Refer a friend.</strong> {{ \App\Services\ReferralRewards::offer() }}</p>
            </div>
        </div>

        {{-- What is in it --}}
        <div class="lg:col-span-8">
            <x-section-head id="lp-included-title" title="Included in your account" lead="Every feature here is in your account from the first day." />
            <ul class="mt-8 grid gap-x-10 sm:grid-cols-2">
                @foreach ($included as [$what, $detail])
                    <li class="flex gap-3.5 border-t border-brand-200 py-4">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-700 text-white" aria-hidden="true">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </span>
                        <div>
                            <p class="font-semibold text-gray-900">{{ $what }}</p>
                            <p class="mt-0.5 text-sm leading-relaxed text-gray-600">{{ $detail }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
