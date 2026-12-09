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
        'Nothing to install. Open apnainvoice.com in Chrome, Edge or Safari.',
        'Wide screens for GSTR-1, GSTR-3B, the bank match and your registers.',
        'Print on A4 or on an 80 mm thermal printer.',
    ]];
    $phone = ['Mobile app', 'On your phone', [
        'Install it from your browser on Android or iPhone. It opens from the home screen.',
        'Make an invoice, send it on WhatsApp and record the payment.',
        'It is not a Play Store download, so there are no updates to install.',
    ]];
    // [figure, title, text]
    $facts = [
        ['1', 'One login', 'The same account on every device you use.'],
        ['₹', 'The same books', 'A bill issued on the phone is on the computer when you open it.'],
        ['CA', 'Your team too', 'Staff and your CA sign in with their own logins and roles.'],
    ];
@endphp
<section id="lp-devices" aria-labelledby="lp-devices-title" class="scroll-mt-20 border-y border-gray-200 bg-gray-50">
    <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 md:py-20 lg:px-8">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-brand-700">Computer and phone</p>
            <h2 id="lp-devices-title" class="mt-2 font-display text-2xl font-extrabold tracking-tight text-gray-900 md:text-3xl">One account, on your computer and your phone</h2>
            <p class="mt-3 leading-relaxed text-gray-600">Bill at the counter on your phone. Do purchases, GST returns and reports on the office computer. Both show the same books.</p>
        </div>

        <div class="mt-9 grid gap-6 lg:grid-cols-2">
            {{-- Computer --}}
            <article class="flex flex-col overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-gray-200">
                <div class="flex flex-1 items-center bg-gradient-to-br from-brand-100 via-brand-50 to-white px-3 pb-8 pt-9 sm:px-5">
                    <x-screen src="dashboard.webp" frame="laptop" sizes="(min-width: 1024px) 460px, 85vw"
                              alt="The dashboard on a laptop with sales, receipts, what is owed and GST returns due" />
                </div>
                <div class="p-6 sm:p-8">
                    <p class="text-sm font-semibold text-brand-700">{{ $computer[0] }}</p>
                    <h3 class="mt-1 font-display text-xl font-bold text-gray-900">{{ $computer[1] }}</h3>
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
            <article class="flex flex-col overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-gray-200">
                <div class="flex flex-1 items-end justify-center bg-gradient-to-br from-accent-100 via-accent-50 to-white px-5 pt-9 sm:px-9">
                    <x-screen src="m-invoice-form.webp" :mobile="true" sizes="(min-width: 640px) 150px, 26vw"
                              alt="New invoice on a phone with the customer chosen"
                              class="!mx-0 -mr-[3%] !w-[29%] origin-bottom -rotate-[5deg] translate-y-[14%]" />
                    <x-screen src="m-dashboard.webp" :mobile="true" sizes="(min-width: 640px) 190px, 34vw"
                              alt="The dashboard on a phone with sales this month, receivables and what needs attention"
                              class="relative z-10 !mx-0 !w-[36%] translate-y-[10%]" />
                    <x-screen src="m-invoice-view.webp" :mobile="true" sizes="(min-width: 640px) 150px, 26vw"
                              alt="An issued invoice on a phone with WhatsApp and PDF buttons"
                              class="!mx-0 -ml-[3%] !w-[29%] origin-bottom rotate-[5deg] translate-y-[14%]" />
                </div>
                <div class="relative z-10 bg-white p-6 sm:p-8">
                    <p class="text-sm font-semibold text-accent-800">{{ $phone[0] }}</p>
                    <h3 class="mt-1 font-display text-xl font-bold text-gray-900">{{ $phone[1] }}</h3>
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

        <ul class="mt-6 grid gap-4 sm:grid-cols-3">
            @foreach ($facts as [$figure, $title, $text])
                <li class="flex items-start gap-3.5 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 font-display text-sm font-extrabold text-white" aria-hidden="true">{{ $figure }}</span>
                    <span>
                        <span class="block font-semibold text-gray-900">{{ $title }}</span>
                        <span class="mt-0.5 block text-sm leading-relaxed text-gray-600">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ul>

        @guest
            <div class="mt-8">
                <a href="#signup" data-lp-signup class="inline-flex min-h-[48px] items-center justify-center rounded-lg bg-brand-700 px-6 font-semibold text-white shadow-sm transition hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Create free account</a>
            </div>
        @endguest
    </div>
</section>
