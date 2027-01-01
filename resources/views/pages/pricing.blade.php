@php
    $appName = config('seo.name', 'Apna Invoice');
    $price = (int) config('billing.price');
    $included = (int) config('billing.included_invoices');
    $quotes = (int) config('billing.included_quotations');
    $payee = config('billing.payee');
    $payBy = config('billing.pay_by');
    $online = \App\Services\Razorpay::ready();

    // Everything here is in the product today and in every account.
    $groups = [
        'Billing' => [
            'GST invoices with CGST, SGST, UTGST and IGST worked out',
            'Quotations, proforma invoices and delivery challans',
            'Credit and debit notes under Section 34',
            'Recurring invoices, made as drafts for you to check',
            'Your logo and signature on five PDF styles',
            '80 mm thermal bills for the counter',
        ],
        'Getting paid' => [
            'WhatsApp, email and link sharing',
            'UPI QR on the bill, paid straight to your bank',
            'Receipts, part payments, advances and TDS',
            'Payment reminders by email and WhatsApp',
            'Bank statement matching',
        ],
        'GST returns' => [
            'GSTR-1 JSON for the portal, GSTR-3B and GSTR-9',
            'GSTR-2B matched with your purchase bills',
            'IFF and PMT-06, CMP-08 and GSTR-4',
            'E-invoice and e-way bill upload files',
        ],
        'Books and team' => [
            'Purchases, expenses, cash memos and day book',
            'Stock and barcode billing',
            'Profit and loss, aging and ' . count(config('reports.registry', [])) . ' reports in Excel',
            'Several businesses under one login',
            'Logins for your staff and your CA',
            'Billing that keeps working without internet',
            'Backups to download, or by email every week',
        ],
    ];

    $steps = [
        ['Create your account', 'Registration costs nothing and no card is required. Your business name and state are enough.'],
        ["Make {$included} invoices and {$quotes} quotations", 'With every feature open. Draft invoices are not counted.'],
        ["Continue at ₹{$price} a month", $online ? "Pay {$payee} {$payBy}, in your account." : "Pay {$payee} from any UPI app by scanning a QR code in your account."],
    ];

    // The usual alternative for a small business: a register, Excel or a
    // Word template. No other product is named.
    $compare = [
        ['GST split', 'Worked out by hand for each bill', 'From the customer\'s state, on every line'],
        ['Invoice numbers', 'Easy to skip or repeat one', 'Next number in the series, never repeated'],
        ['Sharing', 'Print, scan or type a message', 'WhatsApp, email or a link, with a UPI QR'],
        ['Pending payments', 'Checked against the bank by hand', 'Balance on every invoice, aging report, reminders'],
        ['GSTR-1', 'Typed into the portal invoice by invoice', 'JSON file to upload, Excel for the offline tool'],
        ['Input tax credit', 'Totalled from supplier bills', 'From purchase invoices, matched with GSTR-2B'],
        ['Your CA', 'Gets a folder of files every month', 'Logs in with the Accountant role'],
    ];

    $faqs = [
        ['Do I need a card to sign up?', "No. Registration costs nothing and asks for no card or bank details. You can issue {$included} invoices and make {$quotes} quotations before you pay anything."],
        ["What happens after {$included} invoices or {$quotes} quotations?", "The two are counted separately. For the next one you need the monthly plan, ₹{$price}. Until you pay you can still save draft invoices, download old invoices, record payments and use your reports and GST returns."],
        ['Are proforma invoices and delivery challans counted?', 'No. Only issued invoices and quotations are counted. A quotation you delete is not counted.'],
        ['How do I pay?', $online ? "Open Subscription in your account, choose how many months, and pay {$payBy}. The payment goes to {$payee} through Razorpay." : "By UPI. Open Subscription in your account, scan the QR code and pay {$payee}. Then enter the 12 digit UPI reference number so that we can match your payment."],
        ['How soon can I issue invoices after paying?', $online ? 'At once. The subscription starts when the payment goes through, and the ' . (\App\Services\PlanInvoice::ready() ? 'GST invoice' : 'receipt') . ' comes by email.' : 'As soon as you enter the UPI reference number. We check the payment with our bank and email you when it is confirmed.'],
        ['Will money be taken every month on its own?', 'No. There is no auto-debit. You pay when you want the plan to continue, for 1, 3, 6 or 12 months at a time, and we remind you before it ends.'],
        ['Is GST extra?', "No. ₹{$price} includes GST. It is the full amount you pay for a month."],
        ['Is the price per business or per user?', "Neither. One plan covers all the businesses in your account and everyone in your team. The included invoices and quotations are also counted for the whole account."],
        ['Can one login be used on two computers or two phones?', 'Not at the same time. One email works on one computer and one phone. Signing in on another one signs out the earlier one. Add your staff and CA under Team, at no extra charge, so each has their own login.'],
        ['Is there a limit with the plan?', 'No. Make as many invoices and quotations as you need while the plan is active.'],
        ['What if I stop paying?', 'Your data stays yours. You can sign in, see and download every invoice, report and backup. Only new invoices and quotations wait until you renew.'],
        ['I already use ' . $appName . '. What changes for me?', "Nothing you were promised changes. Open Subscription in your account to see the date you are covered until. After that date the plan is needed to make new invoices and quotations. If you already earned lifetime access by referring a friend, you keep it and never pay."],
        ['Can I get a refund?', '1 month is not refundable. If you pay for 3, 6 or 12 months, you can ask for a full refund within ' . config('billing.refund_days') . ' days of paying. Money paid twice by mistake is always returned.'],
    ];

    $origin = rtrim(config('app.url'), '/');
    $productSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        '@id' => $origin . '/pricing#plan',
        'name' => $appName . ' monthly plan',
        'description' => 'GST billing software for Indian businesses. Any number of invoices and quotations while the plan is active.',
        'image' => $origin . '/brand/icon-512.webp',
        'brand' => ['@type' => 'Brand', 'name' => $appName],
        'offers' => [
            '@type' => 'Offer',
            'url' => $origin . '/pricing',
            'price' => number_format($price, 2, '.', ''),
            'priceCurrency' => 'INR',
            'availability' => 'https://schema.org/InStock',
            'priceSpecification' => [
                '@type' => 'UnitPriceSpecification',
                'price' => number_format($price, 2, '.', ''),
                'priceCurrency' => 'INR',
                'valueAddedTaxIncluded' => true,
                'referenceQuantity' => ['@type' => 'QuantitativeValue', 'value' => 1, 'unitCode' => 'MON'],
            ],
            'seller' => ['@type' => 'Organization', '@id' => $origin . '#organization', 'name' => config('seo.organization.name')],
        ],
    ];
    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
        ], $faqs),
    ];
    $tick = 'M5 13l4 4L19 7';
    $h2 = 'text-balance font-display text-[1.7rem] md:text-[2.2rem] font-extrabold leading-tight tracking-tight text-gray-900';
    $cta = 'flex items-center justify-center min-h-[48px] px-5 rounded-lg font-semibold transition focus:outline-none focus-visible:ring-4';
@endphp

<x-layouts.marketing
    title="GST billing software pricing"
    crumb="Pricing"
    eyebrow="Pricing"
    lead="Your first {{ $included }} invoices and {{ $quotes }} quotations come with your account. After that it is ₹{{ $price }} a month, with every feature."
    description="Apna Invoice pricing: {{ $included }} GST invoices and {{ $quotes }} quotations included, then ₹{{ $price }} per month with GST, {{ $payBy }}. No card required. All features and team logins."
    keywords="free billing software, free GST software, GST billing software price, billing software India pricing, GST invoice software monthly plan, billing software 199 per month, GST billing software for small business"
    type="website"
    :wide="true"
    :json-ld="[$productSchema, $faqSchema]">

    <div class="space-y-11 md:space-y-14">
        {{-- The plan --}}
        <section aria-labelledby="plan-title" class="overflow-hidden rounded-3xl bg-white shadow-xl shadow-brand-900/10 ring-1 ring-brand-200 lg:grid lg:grid-cols-5">
            <div class="p-7 sm:p-10 lg:col-span-3">
                <h2 id="plan-title" class="font-display text-xl font-bold text-gray-900">Monthly plan</h2>
                <p class="mt-4 flex flex-wrap items-baseline gap-x-3">
                    <span class="font-display text-6xl font-extrabold tracking-tight text-brand-700 tabular-nums sm:text-7xl">₹{{ $price }}</span>
                    <span class="text-lg text-gray-600">per month, GST included</span>
                </p>
                <p class="mt-4 max-w-lg text-[17px] leading-relaxed text-gray-700">One price for the whole account. All your businesses, your staff and your CA are covered, and every feature is open.</p>
                <ul class="mt-6 grid gap-x-8 gap-y-3 text-[15px] text-gray-800 sm:grid-cols-2">
                    @foreach (['As many invoices and quotations as you need', 'All GST returns and reports', 'Any number of customers and items', 'Pay ' . $payBy . ', no auto-debit', 'Pay for 1, 3, 6 or 12 months', 'Help by phone and WhatsApp'] as $point)
                        <li class="flex items-start gap-2.5"><svg class="mt-0.5 h-5 w-5 shrink-0 text-brand-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tick }}"/></svg>{{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="flex flex-col justify-center bg-gradient-to-br from-brand-800 to-brand-950 p-7 text-white sm:p-10 lg:col-span-2">
                <p class="font-display text-3xl font-extrabold leading-tight tracking-tight">First {{ $included }} invoices and {{ $quotes }} quotations included</p>
                <p class="mt-3 leading-relaxed text-brand-50">Register, bill your own customers, and see if it suits your business before you pay.</p>
                <x-subscribe-link class="{{ $cta }} mt-7 bg-accent-500 text-accent-950 hover:bg-accent-400 focus-visible:ring-accent-200">Subscribe for ₹{{ $price }} a month</x-subscribe-link>
                @auth
                    <a href="{{ route('plan.index') }}" class="{{ $cta }} mt-3 text-white ring-1 ring-white/30 hover:bg-white/10 focus-visible:ring-white">See your subscription</a>
                @else
                    <a href="{{ route('register') }}" class="{{ $cta }} mt-3 text-white ring-1 ring-white/30 hover:bg-white/10 focus-visible:ring-white">Create account and try it first</a>
                @endauth
                <p class="mt-3 text-center text-sm text-brand-50">Nothing to pay to register. No card required.</p>
            </div>
        </section>

        <section aria-labelledby="steps-title">
            <h2 id="steps-title" class="{{ $h2 }}">How it works</h2>
            <ol class="mt-7 grid gap-6 md:grid-cols-3 md:gap-8">
                @foreach ($steps as $i => [$what, $detail])
                    <li class="rounded-2xl bg-white p-6 shadow-card ring-1 ring-gray-200">
                        <p class="flex items-center gap-3 text-sm font-semibold text-gray-600"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br font-display text-lg font-extrabold text-white shadow-md from-brand-600 to-brand-800" aria-hidden="true">{{ $i + 1 }}</span>Step {{ $i + 1 }}</p>
                        <p class="mt-4 text-lg font-semibold text-gray-900">{{ $what }}</p>
                        <p class="mt-1.5 leading-relaxed text-gray-700">{{ $detail }}</p>
                    </li>
                @endforeach
            </ol>
            <x-subscribe-link class="mt-7 inline-flex min-h-[48px] items-center rounded-lg bg-brand-700 px-6 font-semibold text-white transition hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Subscribe now</x-subscribe-link>
        </section>

        <section aria-labelledby="included-title">
            <h2 id="included-title" class="{{ $h2 }}">What you get</h2>
            <p class="mt-3 leading-relaxed text-gray-700">The same features before and after you pay. See each one with screens on the <a href="{{ route('pages.features') }}" class="font-medium text-brand-700 underline decoration-brand-300 underline-offset-2 hover:text-brand-800">features page</a>.</p>
            {{-- Two stacks, a long list with a short one, so both end level. --}}
            <div class="mt-7 grid gap-5 sm:grid-cols-2">
                @foreach ([0, 1] as $side)
                    <div class="flex flex-col gap-5">
                        @foreach (collect($groups)->filter(fn ($v, $k) => array_search($k, array_keys($groups), true) % 2 === $side) as $group => $items)
                            <div class="flex-auto rounded-2xl bg-white p-6 shadow-card ring-1 ring-gray-200 sm:p-7">
                                <h3 class="border-b border-gray-200 pb-2.5 font-display text-lg font-bold text-gray-900">{{ $group }}</h3>
                                <ul class="mt-4 space-y-3 text-[15px] text-gray-700">
                                    @foreach ($items as $item)
                                        <li class="flex items-start gap-2.5 leading-snug"><svg class="h-5 w-5 shrink-0 text-brand-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $tick }}"/></svg><span>{{ $item }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="refer-title" class="rounded-2xl bg-gradient-to-r from-accent-100 to-accent-50 p-7 ring-1 ring-accent-200 sm:p-8">
            <h2 id="refer-title" class="font-display text-xl font-bold text-gray-900">Refer {{ config('billing.referral_friends') }} friends and get 1 month at no charge</h2>
            <p class="mt-2 leading-relaxed text-gray-800">Share your referral code from your account. {{ \App\Services\ReferralRewards::offer() }} You choose when the month starts, and the next {{ config('billing.referral_friends') }} friends give you another.</p>
        </section>

        <section aria-labelledby="compare-title">
            <h2 id="compare-title" class="{{ $h2 }}">Compared with Excel or a bill book</h2>
            <div class="mt-7 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                <table class="w-full min-w-[560px] text-[15px]">
                    <thead class="bg-brand-800 text-left text-white">
                        <tr>
                            <th scope="col" class="px-5 py-3.5 font-semibold"><span class="sr-only">Task</span></th>
                            <th scope="col" class="px-5 py-3.5 font-semibold">Excel or a bill book</th>
                            <th scope="col" class="px-5 py-3.5 bg-brand-950 font-semibold">{{ $appName }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @foreach ($compare as [$task, $manual, $app])
                            <tr>
                                <th scope="row" class="whitespace-nowrap px-5 py-3.5 text-left font-semibold text-gray-900">{{ $task }}</th>
                                <td class="px-5 py-3.5 text-gray-600">{{ $manual }}</td>
                                <td class="bg-brand-50 px-5 py-3.5 font-medium text-gray-900">{{ $app }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="faq-title">
            <h2 id="faq-title" class="{{ $h2 }}">Questions about the price</h2>
            <p class="mt-3 leading-relaxed text-gray-700">
                Anything else? Call or WhatsApp
                <a href="tel:{{ config('seo.contact.phone_e164') }}" class="font-semibold text-gray-900 whitespace-nowrap hover:text-brand-700 tabular-nums">{{ config('seo.contact.phone_display') }}</a>,
                or read the <a href="{{ route('pages.refund') }}" class="font-medium text-brand-700 underline decoration-brand-300 underline-offset-2 hover:text-brand-800">refund policy</a>
                and the <a href="{{ route('pages.terms') }}" class="font-medium text-brand-700 underline decoration-brand-300 underline-offset-2 hover:text-brand-800">terms</a>.
            </p>
            <x-faq-columns :items="$faqs" class="mt-7" />
        </section>

        <x-signup-band />
    </div>
</x-layouts.marketing>
