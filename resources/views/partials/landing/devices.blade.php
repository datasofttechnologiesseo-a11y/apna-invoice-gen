{{--
    Computer and phone, side by side: the web software on a laptop and the
    app on a phone, both real screens of the sample business.

    The phone app is the site installed from the browser (public/manifest.json
    and partials/install-app). There is no Play Store or App Store listing, so
    nothing here says "download".
--}}
@php
    $check = 'M5 13l4 4L19 7';
    // [eyebrow, title, points]
    $computer = ['Web software', 'On your computer', [
        'Open apnainvoice.com in any browser, or install it and open it from your desktop.',
        'Wide screens for GSTR-1, GSTR-3B, the bank match and your registers.',
        'Print on A4 or on an 80 mm thermal printer.',
    ]];
    $phone = ['Mobile app', 'On your phone', [
        'Install it from your browser on Android or iPhone. It opens from the home screen.',
        'Make an invoice, send it on WhatsApp and record the payment.',
        'Updates reach you on their own, with nothing to install.',
    ]];
    // [figure, title, text]
    $facts = [
        ['1', 'One login', 'Use it on one computer and one phone.'],
        ['₹', 'The same books', 'A bill issued on the phone is on the computer when you open it.'],
        ['CA', 'Your team too', 'Staff and your CA sign in with their own logins and roles.'],
    ];
@endphp
<section id="lp-devices" aria-labelledby="lp-devices-title" class="scroll-mt-20 border-y border-gray-200 bg-gray-50">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:py-16 lg:px-8">
        <x-section-head id="lp-devices-title" title="One account, on your computer and your phone" lead="Bill at the counter on your phone. Do purchases, GST returns and reports on the office computer. Both show the same books." :center="true" />

        <div class="mt-10 grid gap-6 lg:grid-cols-5">
            {{-- Computer --}}
            <article class="lg:col-span-3 flex flex-col overflow-hidden rounded-[1.75rem] bg-white shadow-xl shadow-brand-950/10 ring-1 ring-gray-200">
                <div class="flex flex-1 items-center bg-gradient-to-br from-brand-700 via-brand-900 to-brand-950 px-3 py-9 sm:px-8 sm:py-12">
                    <x-screen src="invoices.webp" frame="laptop" sizes="(min-width: 1024px) 600px, 85vw"
                              alt="The list of invoices on a laptop with what is paid, not yet due and overdue" />
                </div>
                <div class="p-6 sm:p-7">
                    <h3 class="font-display text-xl font-bold text-gray-900">{{ $computer[1] }}</h3>
                    <ul class="mt-4 space-y-2.5 text-[15px] leading-relaxed text-gray-800">
                        @foreach ($computer[2] as $point)
                            <li class="flex gap-3">
                                <svg class="mt-1 h-5 w-5 shrink-0 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $check }}"/></svg>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </article>

            {{-- Phone: three screens of one bill, from entry to payment. --}}
            <article class="lg:col-span-2 flex flex-col overflow-hidden rounded-[1.75rem] bg-white shadow-xl shadow-brand-950/10 ring-1 ring-gray-200">
                <div class="flex flex-1 items-end justify-center bg-gradient-to-br from-accent-50 via-accent-100 to-accent-200 px-5 pt-10 sm:px-6">
                    <x-screen src="m-invoice-form.webp" :mobile="true" sizes="(min-width: 640px) 150px, 26vw"
                              alt="New invoice on a phone with three items and the total"
                              class="!mx-0 -mr-[3%] !w-[29%] origin-bottom -rotate-[5deg] translate-y-[14%]" />
                    <x-screen src="m-dashboard.webp" :mobile="true" sizes="(min-width: 640px) 190px, 34vw"
                              alt="The dashboard on a phone with sales this month, receivables and what needs attention"
                              class="relative z-10 !mx-0 !w-[36%] translate-y-[10%]" />
                    <x-screen src="m-invoice-view.webp" :mobile="true" sizes="(min-width: 640px) 150px, 26vw"
                              alt="An issued invoice on a phone with WhatsApp and PDF buttons"
                              class="!mx-0 -ml-[3%] !w-[29%] origin-bottom rotate-[5deg] translate-y-[14%]" />
                </div>
                <div class="relative z-10 bg-white p-6 sm:p-7">
                    <h3 class="font-display text-xl font-bold text-gray-900">{{ $phone[1] }}</h3>
                    <ul class="mt-4 space-y-2.5 text-[15px] leading-relaxed text-gray-800">
                        @foreach ($phone[2] as $point)
                            <li class="flex gap-3">
                                <svg class="mt-1 h-5 w-5 shrink-0 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $check }}"/></svg>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </article>
        </div>

        <ul class="mt-10 grid gap-6 border-t border-gray-300 pt-8 sm:grid-cols-3">
            @foreach ($facts as [$figure, $title, $text])
                <li class="flex items-start gap-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 font-display text-sm font-extrabold text-white" aria-hidden="true">{{ $figure }}</span>
                    <span>
                        <span class="block text-lg font-semibold text-gray-900">{{ $title }}</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-gray-600">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ul>

        <div class="mt-10 flex flex-wrap justify-center gap-3">
            @guest
                <a href="#signup" data-lp-signup class="inline-flex min-h-[48px] items-center justify-center rounded-lg bg-brand-700 px-6 font-semibold text-white shadow-sm transition hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Create account</a>
            @endguest
            <x-install-link class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-lg bg-white px-6 font-semibold text-brand-800 shadow-sm ring-1 ring-brand-300 transition hover:bg-brand-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300" />
        </div>
    </div>
</section>
