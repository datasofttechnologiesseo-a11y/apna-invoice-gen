{{--
    What it does, four areas, each beside real screens from the sample
    business: the computer screen with the same area on a phone over its
    corner (billing shows two phone screens). Sides alternate on desktop.
    Images load lazily: none of them is in the first screen.

    'screen' is [file, is it a phone, address bar, alt]; 'phone' is the
    second screen, always a phone: [file, alt].

    "Start now" links scroll to the sign-up form in the hero (#signup).
--}}
@php
    $usps = [
        [
            'more' => ['whatsapp-invoice', 'voice-billing', 'quotations'],
            'id' => 'lp-billing', 'eyebrow' => 'Billing',
            'title' => 'Bill on your phone and send it on WhatsApp',
            'lead' => 'A hardware shop in Pune can bill a contractor at the counter and send the invoice to his WhatsApp before the goods are loaded.',
            'points' => [
                'No internet at the counter? Keep billing. Entries are sent when the connection returns.',
                'Save and issue gives the bill the next number in your series, like SE/26-27/0001.',
                'WhatsApp opens with the message and the invoice link ready. Email goes with the PDF attached.',
                'Add your UPI ID once. The QR on the bill lets the customer scan and pay the balance.',
            ],
            'screen' => ['m-invoice-view.webp', true, null, 'An issued invoice on a phone with WhatsApp, email and UPI payment options'],
            'phone' => ['m-invoice-form.webp', 'New invoice on a phone with three items, the total and Save and issue at the bottom'],
        ],
        [
            'more' => ['gstr-1', 'gstr-2b-reconciliation', 'gstr-3b', 'e-invoice'],
            'id' => 'lp-gst', 'eyebrow' => 'GST returns',
            'title' => 'GST returns prepared from your own books',
            'lead' => 'Every invoice and purchase invoice you enter feeds the return. Nothing is typed in twice.',
            'points' => [
                'GSTR-1 tables from your books, a JSON file for the GST portal and Excel for the offline tool.',
                'Upload the GSTR-2B file and see each supplier bill as matched, mismatched or missing.',
                'GSTR-3B tables 3.1, 4, 5 and 6.1, with credit set off in the Rule 88A order.',
                'IFF and PMT-06 for quarterly filers, CMP-08 for composition dealers, GSTR-9 for the year.',
            ],
            'note' => 'You or your CA file the return on the GST portal with your own login, then mark it filed here with the ARN.',
            'screen' => ['gstr1.webp', false, 'apnainvoice.com/finance/gstr1', 'GSTR-1 summary for November with B2B, B2C and HSN tables'],
            'phone' => ['m-gst.webp', 'GST filing centre on a phone with the GSTR-1 due date, value of supplies and tax'],
        ],
        [
            'more' => ['bank-reconciliation', 'accounting-export'],
            'id' => 'lp-money', 'eyebrow' => 'Money in and out',
            'title' => 'Know who has paid and who still owes you',
            'lead' => 'Upload the statement you download from net banking. Most lines match on their own.',
            'points' => [
                'Excel or CSV statements from HDFC, SBI, ICICI, Axis and other banks.',
                'Each bank line is matched to a receipt, supplier payment or expense of the same amount.',
                'Part payments, TDS deducted by the customer and aging of what is due, by 30, 60 and 90 days.',
            ],
            'screen' => ['bank.webp', false, 'apnainvoice.com/bank', 'Bank statement lines matched to receipts and payments, with one line left to review'],
            'phone' => ['m-parties.webp', 'Customers on a phone with the amount each one owes and the days overdue'],
        ],
        [
            'more' => ['inventory', 'e-way-bill'],
            'id' => 'lp-stock', 'eyebrow' => 'Stock and reports',
            'title' => 'Stock that moves with every bill',
            'lead' => 'Turn on stock for the items you keep and leave it off for services.',
            'points' => [
                'Issued invoices take stock out, purchases bring it in, returns put it back.',
                'Items at or below their reorder level show on the dashboard.',
                'Profit and loss, sales and purchase registers and the stock summary in Excel, PDF or print.',
            ],
            'screen' => ['stock.webp', false, 'apnainvoice.com/reports/stock-summary', 'Stock summary with opening, in, out and closing quantity for each item'],
            'phone' => ['m-stock.webp', 'Stock summary on a phone with opening, in, out and closing quantity of an item'],
        ],
    ];
@endphp
<div id="features">
    @foreach ($usps as $i => $u)
        @php [$src, $mobile, $addr, $alt] = $u['screen']; [$phoneSrc, $phoneAlt] = $u['phone']; $flip = $i % 2 === 1; @endphp
        <section id="{{ $u['id'] }}" aria-labelledby="{{ $u['id'] }}-title"
                 @class(['scroll-mt-20', 'border-y border-gray-200 bg-gray-50' => $flip, 'bg-white' => ! $flip])>
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-14 sm:px-6 md:py-20 lg:grid-cols-12 lg:gap-14 lg:px-8">
                <div @class(['min-w-0 lg:col-span-5', 'lg:order-2' => $flip])>
                    <p class="text-sm font-semibold text-brand-700">{{ $u['eyebrow'] }}</p>
                    <h2 id="{{ $u['id'] }}-title" class="mt-2 font-display text-2xl font-extrabold leading-tight tracking-tight text-gray-900 md:text-3xl">{{ $u['title'] }}</h2>
                    <p class="mt-3 leading-relaxed text-gray-600">{{ $u['lead'] }}</p>
                    <ul class="mt-6 space-y-3 text-[15px] leading-relaxed text-gray-800">
                        @foreach ($u['points'] as $point)
                            <li class="flex gap-3">
                                <svg class="mt-1 h-5 w-5 shrink-0 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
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
                    @guest
                        <a href="#signup" data-lp-signup class="mt-6 inline-flex min-h-[44px] items-center gap-1.5 rounded font-semibold text-brand-700 hover:text-brand-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                            Start now
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M5 12h13"/></svg>
                        </a>
                    @endguest
                </div>
                <div @class(['min-w-0 lg:col-span-7', 'lg:order-1' => $flip])>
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
                </div>
            </div>
        </section>
    @endforeach
</div>
