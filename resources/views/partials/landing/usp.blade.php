{{--
    What it does, four areas, each beside real screens from the sample
    business: the computer screen with the same area on a phone over its
    corner (billing shows two phone screens). Sides alternate on desktop.
    Images load lazily: none of them is in the first screen.

    'screen' is [file, is it a phone, address bar, alt]; 'phone' is the
    second screen, always a phone: [file, alt].
--}}
@php
    $usps = [
        [
            'more' => ['whatsapp-invoice', 'voice-billing', 'quotations'],
            'id' => 'lp-billing', 'eyebrow' => 'Billing',
            'title' => 'Bill on your phone and send it on WhatsApp',
            'lead' => 'Make the bill in front of the customer and send it before they leave.',
            'points' => [
                'WhatsApp opens with the message and the invoice link ready.',
                'The customer scans the UPI QR on the bill and pays.',
                'Keep billing without internet. Entries are sent when it returns.',
            ],
            'screen' => ['m-invoice-view.webp', true, null, 'An issued invoice on a phone with WhatsApp, email and UPI payment options'],
            'tone' => 'teal', 'chips' => [['M5 13l4 4L19 7', 'Invoice SE/26-27/0001', 'Paid in full']],
            'phone' => ['m-invoice-form.webp', 'New invoice on a phone with three items, the total and Save and issue at the bottom'],
        ],
        [
            'more' => ['gstr-1', 'gstr-2b-reconciliation', 'gstr-3b', 'e-invoice'],
            'id' => 'lp-gst', 'eyebrow' => 'GST returns',
            'title' => 'GST returns prepared from your own books',
            'lead' => 'Your invoices and purchases fill the return. Nothing is typed twice.',
            'points' => [
                'GSTR-1 as a JSON file for the GST portal.',
                'Supplier bills checked against your GSTR-2B.',
                'GSTR-3B, CMP-08 and GSTR-9 figures from your books.',
            ],
            'note' => 'You or your CA file the return on the GST portal with your own login.',
            'screen' => ['gstr1.webp', false, 'apnainvoice.com/finance/gstr1', 'GSTR-1 summary for November with B2B, B2C and HSN tables'],
            'tone' => 'amber', 'chips' => [['M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6l6.4 6.4V19a2 2 0 01-2 2z', 'GSTR-1 for November', '5 invoices, 1 credit note']],
            'phone' => ['m-gst.webp', 'GST filing centre on a phone with the GSTR-1 due date, value of supplies and tax'],
        ],
        [
            'more' => ['bank-reconciliation', 'accounting-export'],
            'id' => 'lp-money', 'eyebrow' => 'Money in and out',
            'title' => 'See what is paid and what is pending',
            'lead' => 'Upload your bank statement and match it with your bills.',
            'points' => [
                'PDF, Excel or CSV statements from HDFC, SBI, ICICI, Axis and other banks.',
                'Part payments and TDS deducted by the customer.',
                'Dues by 30, 60 and 90 days.',
            ],
            'screen' => ['bank.webp', false, 'apnainvoice.com/bank', 'Bank statement lines matched to receipts and payments, with one line left to review'],
            'tone' => 'green', 'chips' => [['M3 10l9-6 9 6M5 10v8m4.7-8v8m4.6-8v8M19 10v8M3 21h18', 'Bank statement', '7 of 8 lines matched']],
            'phone' => ['m-parties.webp', 'Customers on a phone with the amount each one owes and the days overdue'],
        ],
        [
            'more' => ['inventory', 'e-way-bill'],
            'id' => 'lp-stock', 'eyebrow' => 'Stock and reports',
            'title' => 'Stock that moves with every bill',
            'lead' => 'Invoices take stock out, purchases bring it in.',
            'points' => [
                'Low stock shows on the dashboard.',
                'Stock summary, profit and loss and registers in Excel or PDF.',
            ],
            'screen' => ['stock.webp', false, 'apnainvoice.com/reports/stock-summary', 'Stock summary with opening, in, out and closing quantity for each item'],
            'tone' => 'blue', 'chips' => [['M12 9v4m0 4h.01M10.3 3.9L2.6 17.2A2 2 0 004.3 20h15.4a2 2 0 001.7-2.8L13.7 3.9a2 2 0 00-3.4 0z', 'Low stock', 'Modular switch 6 A, 80 left']],
            'phone' => ['m-stock.webp', 'Stock summary on a phone with opening, in, out and closing quantity of an item'],
        ],
    ];
@endphp
<div id="features">
    @foreach ($usps as $i => $u)
        @php [$src, $mobile, $addr, $alt] = $u['screen']; [$phoneSrc, $phoneAlt] = $u['phone']; $flip = $i % 2 === 1; @endphp
        <section id="{{ $u['id'] }}" aria-labelledby="{{ $u['id'] }}-title"
                 @class(['scroll-mt-20', 'border-y border-gray-200 bg-gray-50' => $flip, 'bg-white' => ! $flip])>
            <div class="mx-auto grid max-w-6xl items-center gap-9 px-4 py-12 sm:px-6 md:py-14 lg:grid-cols-12 lg:gap-14 lg:py-16 lg:px-8">
                <div @class(['min-w-0 lg:col-span-5 2xl:col-span-6', 'lg:order-2' => $flip])>
                    <h2 id="{{ $u['id'] }}-title" class="text-balance font-display text-[1.8rem] font-extrabold leading-[1.18] tracking-tight text-gray-900 sm:text-[2.35rem]">{{ $u['title'] }}</h2>
                    <p class="mt-4 text-base leading-relaxed text-gray-600 sm:text-lg">{{ $u['lead'] }}</p>
                    <ul class="mt-6 space-y-3.5 text-[15px] leading-relaxed text-gray-800">
                        @foreach ($u['points'] as $point)
                            <li class="flex gap-3">
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-700 text-white" aria-hidden="true"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if (! empty($u['note']))
                        <p class="mt-4 border-l-2 border-accent-500 pl-3 text-sm text-gray-700">{{ $u['note'] }}</p>
                    @endif
                    {{-- Not on the ads page, where nothing leads away. --}}
                    @unless (request()->routeIs('pages.start'))
                        <ul class="mt-5 flex flex-wrap gap-2" aria-label="More about {{ $u['eyebrow'] }}">
                            @foreach ($u['more'] as $slug)
                                <li><a href="{{ route('pages.feature', $slug) }}" class="inline-flex min-h-[40px] items-center rounded-full bg-brand-50 px-3.5 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 transition hover:bg-brand-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">{{ config("feature_pages.pages.$slug.nav") }}</a></li>
                            @endforeach
                        </ul>
                    @endunless
                </div>
                <div @class(['min-w-0 lg:col-span-7 2xl:col-span-6', 'lg:order-1' => $flip])>
                    <x-stage :tone="$u['tone']" :chips="$u['chips']" class="p-4 sm:p-8">
                    @if ($mobile)
                        {{-- Two phone screens: making the bill, then the issued bill. --}}
                        <div class="mx-auto flex max-w-[520px] items-start justify-center gap-[5%]">
                            <x-screen :src="$phoneSrc" :mobile="true" :alt="$phoneAlt" sizes="(min-width: 640px) 240px, 42vw" class="!mx-0 mt-[9%] !w-[44%] !max-w-[240px]" />
                            <x-screen :src="$src" :mobile="true" :alt="$alt" sizes="(min-width: 640px) 240px, 42vw" class="!mx-0 !w-[44%] !max-w-[240px]" />
                        </div>
                    @else
                        {{-- The computer screen, with the same area on a phone over its corner. --}}
                        <div class="relative pb-[9%] pr-[8%]">
                            <x-screen :src="$src" :url="$addr" :alt="$alt" sizes="(min-width: 1024px) 620px, 92vw" />
                            <x-screen :src="$phoneSrc" :mobile="true" :alt="$phoneAlt" sizes="(min-width: 640px) 170px, 25vw"
                                      class="absolute bottom-0 right-0 !w-[25%] !max-w-[170px]" />
                        </div>
                    @endif
                    </x-stage>
                </div>
            </div>
        </section>
    @endforeach
</div>
