@php
    $appName = config('seo.name', 'Apna Invoice');

    // Who uses it, in their own terms. Only what the software does today.
    $businesses = [
        ['Wholesalers and distributors', 'IGST is charged automatically when goods go to another state. Add the transporter and e-way bill number, and track who still owes you.'],
        ['Service businesses and freelancers', 'Bill with SAC codes, record TDS your client deducts, send the invoice on WhatsApp and get paid by UPI.'],
        ['Manufacturers and traders', 'Enter supplier bills, claim input tax credit, keep stock in and out, and see profit and loss for the month.'],
        ['Retail and counter sales', 'Bill walk-in customers at the counter, print on 80 mm paper, take UPI or cash, and see which items are running low.'],
        ['CAs and accountants', 'Get your client\'s GSTR-1 JSON, 2B match, GSTR-3B and GSTR-9 figures, registers in Excel, and your own login with the Accountant role.'],
    ];

    // Feature areas, each shown with a real screen from a sample business.
    $sections = [
        [
            'more' => ['e-invoice', 'e-way-bill', 'quotations', 'voice-billing'],
            'id' => 'billing', 'title' => 'GST invoices', 'screen' => 'invoice-form.webp', 'url' => 'apnainvoice.com/invoices/create',
            'alt' => 'Invoice form with four items, HSN codes, GST rates and the IGST total',
            'intro' => 'Pick the customer, add items, and the tax works itself out from the place of supply.',
            'features' => [
                ['CGST and SGST, or IGST', 'Same state or another state, decided from the place of supply. UTGST where it applies.'],
                ['Ship-to address and place of supply', 'Bill one address and ship to another. Change the place of supply on the invoice when the law puts it somewhere else.'],
                ['HSN and SAC on every line', 'A "Find code" link opens the official GST portal search when you are not sure of a code.'],
                ['Save and issue', 'The invoice gets the next number in your series for the financial year. Drafts stay editable.'],
                ['Your own numbering', 'Continue the series you already use, within the 16-character limit of Rule 46.'],
                ['Five PDF styles', 'With your logo and signature, in colour or ink-saving, with original, duplicate and triplicate copies.'],
                ['Discount before tax', 'One discount on the whole bill, in rupees or percent, applied before GST.'],
                ['Export, SEZ and reverse charge', 'Zero-rated supplies under LUT or with IGST, and reverse-charge invoices with the declaration.'],
                ['Quotations, proforma and challans', 'Quotations, proforma invoices and delivery challans, each with its own number series. Convert any of them to a draft invoice without retyping.'],
                ['Credit and debit notes', 'Credit notes within the Section 34 time limit, and debit notes when you billed too little. Both go to GSTR-1 Table 9B, or are netted in Table 7 for small B2C sales.'],
                ['Recurring invoices', 'Rent, retainers and AMC: a draft copy is made every week, month, quarter or year for you to check and issue.'],
                ['E-invoice and e-way bill', 'Download the e-invoice or e-way bill file, upload it on the government portal, and bring the IRN, signed QR or e-way bill number back. The QR prints on the invoice.'],
                ['Exempt, nil rated and cess', 'Mark an item exempt, nil rated or outside GST, or add compensation cess, as a percent or per unit. Each lands in its own GSTR-1 and GSTR-3B row.'],
            ],
        ],
        [
            'more' => ['whatsapp-invoice'],
            'id' => 'payments', 'title' => 'Share and get paid', 'screen' => 'invoices.webp', 'url' => 'apnainvoice.com/invoices',
            'alt' => 'The invoice list with what is paid, not yet due and overdue',
            'phone' => ['m-invoice-view.webp', 'An issued invoice on a phone, with share and payment buttons'],
            'intro' => 'Send the bill the way your customer prefers, and keep track of what has come in.',
            'features' => [
                ['WhatsApp, email or a link', 'WhatsApp opens with the message ready. Email goes with the PDF. A link stays valid for 30 days.'],
                ['UPI QR on the invoice', 'Add your UPI ID once. Customers scan and pay the balance from any UPI app.'],
                ['Due dates that follow your terms', 'Bills are due 15 days after the invoice date unless you set other terms, for the business or for one customer.'],
                ['Paid on the spot?', 'Right after you issue a bill, one tap records the payment and makes the receipt.'],
                ['Part payments and TDS', 'Record what came in, by cash, UPI, NEFT or cheque, and TDS the customer deducted. Receipts are numbered.'],
                ['Reminders', 'Email reminders go after the due date. A WhatsApp reminder is one tap from the invoice.'],
                ['Many at once', 'Tick invoices in the list to download their PDFs together or email reminders to each customer.'],
                ['Advances and refunds', 'Take an advance before the invoice and set it off later (GSTR-1 Table 11). Pay back a customer after a credit note with a refund voucher.'],
                ['Counter bills', 'Walk-in customers and 80 mm thermal printing.'],
            ],
        ],
        [
            'more' => ['gstr-2b-reconciliation'],
            'id' => 'purchases', 'title' => 'Purchases and expenses', 'screen' => 'purchases.webp', 'url' => 'apnainvoice.com/purchases',
            'alt' => 'List of purchase invoices with amounts due to each supplier',
            'intro' => 'Enter supplier bills once. Input tax credit and profit and loss follow from them.',
            'features' => [
                ['Purchase invoices', 'Items and GST as on the supplier\'s bill. The supplier\'s state is read from the GSTIN.'],
                ['Input tax credit', 'Eligible credit goes to GSTR-3B. Blocked credit under Section 17(5) stays out.'],
                ['Supplier credit and debit notes', 'Enter them against the bill. What you owe, your credit and the P&L adjust, and GSTR-2B matching checks them. Goods sent back come out of stock.'],
                ['Opening balances', 'What each customer owed you and what you owed each supplier on the day you started, in their ledgers and aging.'],
                ['Imports and ISD', 'Import of goods with the bill of entry, import of services under reverse charge, and ISD invoices, each in its own row of GSTR-3B Table 4.'],
                ['180-day rule', 'Credit on a bill unpaid for 180 days is reversed, and claimed again once you pay (Rule 37).'],
                ['Payments made and vendor ledger', 'What you have paid each supplier and what is still due, with payables aging and a running ledger for each vendor.'],
                ['Expenses and cash memos', 'Rent, electricity, transport and other costs, and cash purchases where the seller gave no bill.'],
            ],
        ],
        [
            'more' => ['inventory'],
            'id' => 'stock', 'title' => 'Items and stock', 'screen' => 'stock.webp', 'url' => 'apnainvoice.com/reports/stock-summary',
            'alt' => 'Stock summary with opening, in, out and closing quantity for each item',
            'intro' => 'Turn on stock for the items you keep, and leave it off for services.',
            'features' => [
                ['Stock in and out', 'Issued invoices take stock out, purchases bring it in, cancellations and returns put it back.'],
                ['Barcode billing', 'Save the barcode as the item code. Scan it on a new invoice to add the item, and scan again to add one more.'],
                ['Low stock', 'Set a reorder level. Items at or below it show on the dashboard.'],
                ['Adjustments', 'Record damage, breakage or a physical count, with the history of every movement.'],
                ['Stock summary', 'Opening, in, out and closing for any period, in Excel or PDF.'],
            ],
        ],
        [
            'more' => ['bank-reconciliation'],
            'id' => 'banking', 'title' => 'Bank reconciliation', 'screen' => 'bank.webp', 'url' => 'apnainvoice.com/bank',
            'alt' => 'Bank statement lines matched to receipts and payments, with one line left to review',
            'intro' => 'Upload the statement you download from net banking. Most lines match on their own.',
            'features' => [
                ['Any bank', 'PDF, Excel or CSV as downloaded from HDFC, SBI, ICICI, Axis and other banks.'],
                ['Matched for you', 'Each line is matched to a receipt, supplier payment or expense of the same amount. Cash entries are never matched to the bank.'],
                ['Fill the gaps', 'Add a missing receipt or expense from the bank line, or mark bank charges as done.'],
            ],
        ],
        [
            'more' => ['gstr-1', 'gstr-2b-reconciliation', 'gstr-3b'],
            'id' => 'gst', 'title' => 'GST returns', 'screen' => 'gstr1.webp', 'url' => 'apnainvoice.com/finance/gstr1',
            'alt' => 'GSTR-1 summary for November with B2B, B2C and HSN tables',
            'intro' => 'Prepared from your own invoices and bills. You or your CA file them on the GST portal with your own login.',
            'features' => [
                ['Filing centre', 'Each period\'s returns in order, with due dates, the checks a CA runs before filing, and a record of the date and ARN once filed.'],
                ['GSTR-1', 'B2B, B2C, exports, notes, amendments, HSN and documents issued, with a JSON file to upload on the portal and an Excel file for the offline tool.'],
                ['GSTR-2B match', 'Upload the 2B file. Each supplier bill shows as matched, mismatched, missing or not yet in 2B.'],
                ['GSTR-3B', 'Tables 3.1, 4, 5 and 6.1, to the paisa, with credit set off in the Rule 88A order and Rule 37 reversals in the right month.'],
                ['Rules 42 and 43 reversal', 'If you also make exempt sales, the credit to reverse on common purchases and capital goods is worked out for you to add to Table 4(B)(1).'],
                ['Amendments', 'Correct a GSTIN or place of supply on a filed invoice or credit note, or nil a cancelled one, in Tables 9A, 9C and 10.'],
                ['Late bills handled', 'An invoice issued after its month was filed goes in the next open GSTR-1 with its own date, so nothing is reported twice.'],
                ['Quarterly (QRMP)', 'IFF file for the first two months, PMT-06 cash for each month, and a quarterly GSTR-1 that leaves out what IFF already sent.'],
                ['Composition scheme', 'CMP-08 every quarter at your Rule 7 rate, and GSTR-4 for the year.'],
                ['Annual return', 'GSTR-9 Tables 4 to 9 and 17, from the same figures as the year\'s GSTR-1 and GSTR-3B.'],
            ],
        ],
        [
            'more' => ['accounting-export'],
            'id' => 'reports', 'title' => 'Reports for your CA', 'screen' => 'reports.webp', 'url' => 'apnainvoice.com/reports',
            'alt' => 'Profit and loss report with revenue, expenses and net profit',
            'intro' => 'The month-end reports an accountant asks for, in the format they want.',
            'features' => [
                ['Day book', 'Every bill, receipt, payment and expense of the day in one list, with total money in and out.'],
                ['Profit and loss', 'Accrual, cash and GST views, net of credit notes and blocked credit.'],
                ['Aging', 'Pending payments from customers and to vendors, by 0 to 30, 31 to 60, 61 to 90 and over 90 days.'],
                ['Registers and ledgers', 'Sales, purchases, receipts, credit notes and a running ledger for each customer.'],
                ['Excel, CSV, PDF, print', 'Every report and list, for any month, quarter or year.'],
                ['Accounting XML', 'Sales, credit and debit notes and receipts of any period, with their ledgers, for your CA to import.'],
            ],
        ],
        [
            'more' => [],
            'id' => 'business', 'title' => 'Your business and team', 'screen' => 'dashboard.webp', 'url' => 'apnainvoice.com/dashboard',
            'alt' => 'Dashboard with sales, receivables, payables, overdue invoices and GST due dates',
            'intro' => 'One login for every GSTIN you run, and the right access for each person who helps.',
            'features' => [
                ['Several businesses', 'Each GSTIN with its own logo, numbering and books.'],
                ['Team roles', 'Admin, Accountant or CA, and Billing staff. Staff can bill but cannot cancel invoices or see accounts.'],
                ['Activity log and books lock', 'Every change is recorded. Lock a closed year so nothing in it can be changed.'],
                ['Import and backup', 'Bring customers, items and vendors in from Excel. Download all your data any time, or get it by email every week.'],
                ['On your phone', 'Works in the phone\'s browser and installs on the home screen like an app.'],
                ['Works without internet', 'Make bills, quotations, customers, items, expenses and purchases with no connection. They are sent when it returns, and each invoice gets its number then.'],
            ],
        ],
    ];

    $compliance = [
        'Every detail Rule 46 needs on a tax invoice',
        'Original, duplicate and triplicate copies (Rule 48)',
        'Credit notes within the Section 34 time limit',
        'GST 2.0 rates of 5%, 18% and 40%, and the older slabs',
        'UTGST in Union Territories, IGST across states',
        'Invoice numbers within 16 characters',
        'Input tax credit set off in the Rule 88A order',
        'Credit kept within the Section 16(4) time limit',
        'Receipt vouchers for advances (Rule 50)',
        'Amounts in lakh and crore, with the amount in words',
    ];

    $notYet = ['Filing returns or getting an IRN without visiting the government portal', 'Hindi screens', 'Purchases in the accounting export', 'Issuing recurring invoices automatically (each one is a draft you check)'];

    $origin = rtrim(config('app.url'), '/');
    $appSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        '@id' => $origin . '#software',
        'name' => $appName,
        'url' => $origin . '/',
        'image' => $origin . '/brand/icon-512.webp',
        'screenshot' => $origin . '/brand/screens/invoice-view-2x.webp',
        'applicationCategory' => 'BusinessApplication',
        'applicationSubCategory' => 'BillingAndInvoicing',
        'operatingSystem' => 'Any (web-based)',
        'browserRequirements' => 'Requires JavaScript',
        'inLanguage' => 'en-IN',
        'featureList' => collect($sections)->flatMap(fn ($s) => array_column($s['features'], 0))->values()->all(),
        'publisher' => [
            '@type' => 'Organization',
            '@id' => $origin . '#organization',
            'name' => config('seo.organization.name'),
            'url' => config('seo.organization.url'),
        ],
    ];
@endphp

<x-layouts.marketing
    title="Features: GST billing, stock and returns"
    eyebrow="Features"
    lead="GST invoices, purchases, stock, bank matching and GST returns for Indian businesses, in one account. No card required to sign up."
    description="GST invoices, purchases, stock, bank matching, GSTR-1, GSTR-2B match, GSTR-3B and GSTR-9, e-invoice and e-way bill files."
    keywords="free GST software, free billing software, GST billing software features, GST invoice software India, GSTR-1 JSON, GSTR-2B reconciliation, GSTR-3B, GSTR-9, CMP-08, IFF, e-invoice JSON, e-way bill JSON, bank reconciliation, inventory, billing software for small business"
    :wide="true"
    :json-ld="[$appSchema, \App\Support\BrandSchema::featureList()]">

    <x-slot:hero>
        <section class="relative overflow-hidden bg-brand-950 text-white">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(at_85%_10%,rgba(30,169,184,0.45)_0,transparent_50%),radial-gradient(at_10%_100%,rgba(30,169,184,0.16)_0,transparent_45%)]" aria-hidden="true"></div><div class="stage-lines pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 py-10 sm:px-6 md:py-12 lg:grid-cols-12 lg:gap-12 lg:px-8">
                <div class="lg:col-span-5">
                    <h1 class="font-display text-4xl font-extrabold leading-[1.1] tracking-tight md:text-5xl">Features: GST billing, stock and returns</h1>
                    <p class="mt-5 text-lg leading-relaxed text-brand-50">Invoices, purchases, stock, bank matching and GST returns for Indian businesses, in one account.</p>
                    <div class="mt-7">
                        @auth
                            <a href="{{ route('dashboard') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 shadow-lg transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Go to dashboard</a>
                        @else
                            <a href="{{ route('register') }}" class="inline-flex min-h-[50px] items-center rounded-lg bg-accent-500 px-6 font-semibold text-accent-950 shadow-lg transition hover:bg-accent-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-accent-200">Create account</a>
                            <p class="mt-3 text-sm text-brand-50">No card required to sign up.</p>
                        @endauth
                    </div>
                </div>
                <div class="relative pb-8 pr-[9%] lg:col-span-7">
                    <x-screen src="invoice-view.webp" :eager="true" sizes="(min-width: 1024px) 640px, 92vw" class="text-gray-900"
                              alt="An issued GST tax invoice with CGST and SGST, receipt and share options" />
                    <x-screen src="m-invoice-form.webp" :mobile="true" :eager="true" sizes="(min-width: 640px) 170px, 26vw"
                              alt="New invoice on a phone with three items, the total and Save and issue at the bottom"
                              class="absolute bottom-0 right-0 !w-[26%] !max-w-[170px]" />
                </div>
            </div>
        </section>
    </x-slot:hero>

    {{-- Every feature page, grouped the way the menu is. --}}
    <section aria-labelledby="directory-title">
        <h2 id="directory-title" class="text-balance font-display text-[1.7rem] md:text-[2.2rem] font-extrabold leading-tight tracking-tight text-gray-900">Find what you need</h2>
        @foreach (config('feature_pages.groups') as $group => $groupTitle)
            <h3 class="mt-8 font-semibold text-gray-600">{{ $groupTitle }}</h3>
            <ul class="fill-3 mt-3 gap-2.5 max-sm:min-[360px]:grid-cols-2 max-sm:min-[360px]:[&>:last-child:nth-child(odd)]:col-span-2 sm:gap-4">
                @foreach (array_keys(array_filter(config('feature_pages.pages'), fn ($f) => $f['group'] === $group)) as $slug)
                    <li><x-feature-card :slug="$slug" /></li>
                @endforeach
            </ul>
        @endforeach
        <p class="mt-6 text-sm text-gray-500">Screens on this page are from a sample business, Sharma Electricals in Pune.</p>
    </section>

    {{-- Who it is for --}}
    <section aria-labelledby="who-title" class="mt-10 md:mt-12">
        <h2 id="who-title" class="text-balance font-display text-[1.7rem] md:text-[2.2rem] font-extrabold leading-tight tracking-tight text-gray-900">Made for your kind of business</h2>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 sm:max-lg:[&>:last-child:nth-child(odd)]:col-span-2 lg:grid-cols-5">
            @foreach ($businesses as [$who, $what])
                <div class="rounded-2xl bg-white shadow-card ring-1 ring-gray-200 p-5">
                    <h3 class="font-semibold text-gray-900 leading-snug">{{ $who }}</h3>
                    <p class="mt-2 text-sm text-gray-600 leading-relaxed">{{ $what }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Jump to an area. Pinned while the sections scroll past. --}}
    <nav aria-label="Feature areas" class="sticky top-0 z-20 mt-10 -mx-4 px-4 sm:-mx-6 sm:px-6 lg:mx-0 lg:px-0 py-3 bg-white/95 backdrop-blur-sm border-b border-gray-200">
        <ul class="flex gap-1.5 overflow-x-auto pb-0.5 [scrollbar-width:none] max-lg:[mask-image:linear-gradient(to_right,#000_88%,transparent)] lg:flex-wrap lg:gap-1">
            @foreach ($sections as $s)
                <li class="shrink-0">
                    <a href="#{{ $s['id'] }}" class="inline-flex items-center min-h-[40px] px-3.5 lg:px-3 rounded-lg text-sm font-semibold text-gray-700 hover:text-brand-800 hover:bg-brand-50 transition-colors">{{ $s['title'] }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    {{-- Each area: the title and its first three points beside the real screen,
         alternating sides, then the rest across the full width. --}}
    @foreach ($sections as $i => $s)
        <section id="{{ $s['id'] }}" class="scroll-mt-20 pt-10 md:pt-14" aria-labelledby="{{ $s['id'] }}-title">
            <div class="grid items-center gap-6 lg:grid-cols-12 lg:gap-10">
                <div class="min-w-0 lg:col-span-6 {{ $i % 2 === 1 ? 'lg:order-2' : '' }}">
                    <h2 id="{{ $s['id'] }}-title" class="text-balance font-display text-[1.7rem] md:text-[2.2rem] font-extrabold leading-tight tracking-tight text-gray-900">{{ $s['title'] }}</h2>
                    <p class="mt-3 text-gray-600 text-lg leading-relaxed">{{ $s['intro'] }}</p>
                    <dl class="mt-5 space-y-4">
                        @foreach (array_slice($s['features'], 0, 3) as [$name, $body])
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-md bg-brand-600 text-white" aria-hidden="true"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                                <div class="min-w-0">
                                    <dt class="font-semibold leading-snug text-gray-900">{{ $name }}</dt>
                                    <dd class="mt-0.5 leading-relaxed text-gray-600">{{ $body }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>
                    @if ($s['more'])
                        <ul class="mt-5 flex flex-wrap gap-2" aria-label="More about {{ $s['title'] }}">
                            @foreach ($s['more'] as $slug)
                                <li><a href="{{ route('pages.feature', $slug) }}" class="inline-flex min-h-[40px] items-center rounded-full bg-brand-50 px-3.5 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 transition hover:bg-brand-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">{{ config("feature_pages.pages.$slug.nav") }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="min-w-0 lg:col-span-6">
                    <x-stage :tone="['teal', 'amber', 'green', 'blue'][$i % 4]" class="p-4 sm:p-7">
                        @if (! empty($s['phone']))
                            <div class="relative pb-[8%] pr-[8%]">
                                <x-screen :src="$s['screen']" :alt="$s['alt']" :url="$s['url']" />
                                <x-screen :src="$s['phone'][0]" :alt="$s['phone'][1]" :mobile="true" sizes="(min-width: 640px) 150px, 25vw" class="absolute bottom-0 right-0 !w-[24%] !max-w-[150px]" />
                            </div>
                        @else
                            <x-screen :src="$s['screen']" :alt="$s['alt']" :url="$s['url'] ?? null" />
                        @endif
                    </x-stage>
                </div>
            </div>
            @php $rest = count($s['features']) - 3; @endphp
            {{-- Phones: the rest opens on a tap, so the page is not a mile long. --}}
            <div x-data="{ all: false }">
            @if ($rest > 0)
                <button type="button" x-show="!all" @click="all = true" class="mt-5 flex min-h-[48px] w-full items-center justify-center rounded-lg bg-white px-4 font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:hidden">{{ $rest }} more in {{ $s['title'] }}</button>
            @endif
            <dl class="fill-3 mt-6 gap-3 max-sm:hidden md:mt-8 md:gap-4" :class="all && '!grid'">
                @foreach (array_slice($s['features'], 3) as [$name, $body])
                    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 transition hover:shadow-md hover:ring-brand-300 sm:p-5">
                        <dt class="flex items-start gap-2.5 font-semibold leading-snug text-gray-900">
                            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-md bg-brand-50 text-brand-700" aria-hidden="true"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                            {{ $name }}
                        </dt>
                        <dd class="mt-1.5 text-sm text-gray-600 leading-relaxed">{{ $body }}</dd>
                    </div>
                @endforeach
            </dl>
            </div>
        </section>
    @endforeach

    {{-- GST compliance: the page's one dark section. --}}
    <section aria-labelledby="compliance-title" class="mt-10 md:mt-14 rounded-xl bg-brand-900 text-white p-6 sm:p-8 md:p-10">
        <h2 id="compliance-title" class="font-display text-2xl md:text-[1.75rem] font-bold leading-tight text-white">Follows the GST rules</h2>
        <ul class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-x-10 gap-y-3.5">
            @foreach ($compliance as $point)
                <li class="flex items-start gap-3 text-brand-50 leading-relaxed">
                    <svg class="mt-0.5 w-5 h-5 shrink-0 text-accent-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ $point }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Honest limits: better found here than after signing up. --}}
    <section aria-labelledby="not-yet-title" class="mt-8 rounded-xl bg-white ring-1 ring-gray-200 p-6 sm:p-8">
        <h2 id="not-yet-title" class="font-display text-xl font-bold text-gray-900">Not in {{ $appName }} yet</h2>
        <p class="mt-2 text-gray-600 leading-relaxed">
            {{ implode(' · ', $notYet) }}.
            Returns, e-invoices and e-way bills are prepared here as upload files. You upload them on the government portals with your own login, and the ARN, IRN or e-way bill number comes back into {{ $appName }}.
        </p>
    </section>

    {{-- Where to read more. --}}
    <nav aria-label="Read more" class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            [route('pages.pricing'), 'Pricing', 'What your account includes.'],
            [route('pages.faq'), 'FAQ', 'GSTIN, IGST, price, e-way bills, phone use.'],
            [route('pages.gst-invoice-format'), 'GST invoice format', 'What Rule 46 asks a tax invoice to show.'],
            [route('pages.gst-calculator'), 'GST calculator', 'Add or remove GST, without sign-up.'],
        ] as [$href, $label, $hint])
            <a href="{{ $href }}" class="block rounded-xl bg-white ring-1 ring-gray-200 hover:ring-brand-300 p-4 transition">
                <span class="font-semibold text-brand-800">{{ $label }}</span>
                <span class="mt-1 block text-sm text-gray-600">{{ $hint }}</span>
            </a>
        @endforeach
    </nav>

    <x-signup-band class="mt-12" />
</x-layouts.marketing>
