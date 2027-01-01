{{--
    Who it is for: one tab per kind of business, each with what that business
    gets. $activeAudience (set by /start from ?for=) opens the visitor's own
    tab first. Without JavaScript that first panel shows on its own.

    Each panel has a photograph of that kind of business
    (the HD public/brand/photos/<key>-2x.webp). They are
    illustrations made for the site, so never caption one as a customer.
    The photos of hidden tabs load only when the tab opens.
--}}
@php
    $activeAudience = $activeAudience ?? null;
    // key => [tab label, icon path, heading, points, what the photograph shows]
    $audiences = [
        'traders' => ['Manufacturers and traders', 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
            'Manufacturers and traders', [
                'Purchase invoices from suppliers bring stock in and give input tax credit.',
                'Each supplier bill checked against your GSTR-2B.',
                'Stock summary, purchase register and profit and loss in Excel or PDF.',
            ], 'A workshop owner with a laptop on the shop floor beside a lathe'],
        'wholesale' => ['Wholesale', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            'Wholesalers and distributors', [
                'IGST for sales to other states, CGST and SGST within your state.',
                'Transporter, vehicle and e-way bill number printed on the invoice.',
                'Pending payments, by 30, 60 and 90 days, with reminders by email.',
            ], 'A wholesaler with a tablet checking cartons on the racks of a godown'],
        'services' => ['Services', 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
            'Service businesses and freelancers', [
                'SAC codes on each line, and quotations that turn into invoices.',
                'TDS deducted by the client recorded against the payment.',
                'Invoices sent on WhatsApp or by email with the PDF attached.',
            ], 'A freelancer working on a laptop at a desk at home'],
        'shop' => ['Retail', 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
            'Retail and counter sales', [
                'Counter bills on 80 mm thermal paper, or A4 for business customers.',
                'Customer pays by scanning the UPI QR printed on the bill.',
                'Stock goes down with every bill, with a reorder alert on the dashboard.',
            ], 'A shopkeeper at the counter of an electrical shop with a phone in his hand'],
        'ca' => ['CAs', 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
            'CAs and accountants', [
                'Your own login to each client’s books, with the role they give you.',
                'GSTR-1 JSON for the portal and GSTR-3B figures from the books.',
                'Sales and purchase registers, HSN summary and aging in Excel.',
            ], 'A chartered accountant going through figures with a client at her desk'],
    ];
    // [icon colours, what it is in a few words]
    $look = [
        'traders' => ['from-brand-600 to-brand-800', 'Purchases, stock and GSTR-2B'],
        'wholesale' => ['from-brand-600 to-brand-800', 'IGST, e-way bills and dues'],
        'services' => ['from-brand-600 to-brand-800', 'SAC codes, quotations and TDS'],
        'shop' => ['from-brand-600 to-brand-800', 'Counter bills, UPI QR and stock'],
        'ca' => ['from-brand-600 to-brand-800', 'Client books, returns and Excel'],
    ];
    $first = array_key_exists((string) $activeAudience, $audiences) ? $activeAudience : 'traders';

    // Trades the same account serves, each with the part it uses most.
    $trades = [
        ['Construction and contractors', 'Bills by stage, with TDS recorded'],
        ['Transport and logistics', 'Freight bills and e-way bill files'],
        ['IT and digital agencies', 'SAC codes and monthly recurring bills'],
        ['Exporters', 'LUT or IGST, port code and shipping bill'],
        ['Restaurants and caterers', 'Quick bills on 80 mm paper'],
        ['Clinics and pharmacies', 'Exempt and taxable items on one bill'],
        ['Coaching and training', 'Fee bills and reminders for dues'],
        ['Repair and maintenance', 'Parts and labour on the same bill'],
        ['Event and travel firms', 'Quotations, advances and final bills'],
        ['Real estate and rentals', 'Rent invoices raised every month'],
        ['Farm inputs and dairy', 'HSN codes and GST rate on each item'],
        ['Consultants and professionals', 'Invoices with a UPI QR to pay'],
    ];
@endphp
<section aria-labelledby="lp-who-title" class="bg-white" x-data="{ tab: @js($first) }">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:py-16 lg:px-8">
        <x-section-head id="lp-who-title" title="For every kind of Indian business" lead="One person or a team, goods or services, one state or many. The same account fits how you bill." :center="true" />

        {{-- One large card per kind of business, all in view on every screen. --}}
        <div class="mt-10 grid grid-cols-1 min-[340px]:grid-cols-2 gap-3 sm:grid-cols-6 lg:grid-cols-5 lg:gap-4" role="tablist" aria-label="Kind of business" x-cloak>
            @foreach ($audiences as $key => [$label, $icon])
                @php [$tint, $sub] = $look[$key]; @endphp
                <button type="button" role="tab" id="lp-tab-{{ $key }}" aria-controls="lp-panel-{{ $key }}"
                        :aria-selected="(tab === @js($key)).toString()" :tabindex="tab === @js($key) ? 0 : -1"
                        @click="tab = @js($key)"
                        @keydown.arrow-right.prevent="$el.nextElementSibling?.click(); $el.nextElementSibling?.focus()"
                        @keydown.arrow-left.prevent="$el.previousElementSibling?.click(); $el.previousElementSibling?.focus()"
                        :class="tab === @js($key) ? 'bg-gradient-to-br from-brand-800 to-brand-950 text-white shadow-xl shadow-brand-950/25 ring-brand-800 lg:-translate-y-1' : 'bg-white text-gray-900 shadow-md shadow-gray-900/5 ring-gray-200 hover:-translate-y-1 hover:shadow-lg hover:ring-brand-300'"
                        @class([
                            'group relative flex min-w-0 items-center gap-3 rounded-2xl p-3.5 text-left ring-1 transition duration-200 motion-reduce:transform-none focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 sm:p-4 lg:col-span-1 lg:flex-col lg:items-start lg:gap-4 lg:p-5',
                            'min-[340px]:col-span-2 sm:col-span-6' => $loop->first,
                            'sm:col-span-3' => ! $loop->first,
                        ])>
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-lg shadow-gray-900/15 lg:h-14 lg:w-14 {{ $tint }}" :class="tab === @js($key) &amp;&amp; '!from-accent-300 !to-accent-500 !text-brand-950'" aria-hidden="true">
                        <svg class="h-6 w-6 lg:h-7 lg:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    </span>
                    <span class="min-w-0">
                        <span class="block font-display text-base font-extrabold leading-snug lg:text-lg">{{ $label }}</span>
                        <span class="mt-0.5 hidden text-sm leading-snug sm:block" :class="tab === @js($key) ? 'text-brand-50' : 'text-gray-600'">{{ $sub }}</span>
                    </span>
                    <span x-show="tab === @js($key)" class="absolute -bottom-2 left-1/2 hidden h-4 w-4 -translate-x-1/2 rotate-45 rounded-sm bg-brand-950 lg:block" aria-hidden="true"></span>
                </button>
            @endforeach
        </div>

        @foreach ($audiences as $key => [$label, $icon, $heading, $points, $photoAlt])
            @php
                $file = "brand/photos/{$key}-2x.webp";
                $photo = is_file(public_path($file)) ? asset($file) . '?v=' . filemtime(public_path($file)) : null;
            @endphp
            <div id="lp-panel-{{ $key }}" role="tabpanel" aria-labelledby="lp-tab-{{ $key }}"
                 x-show="tab === @js($key)" @if ($key !== $first) x-cloak @endif
                 class="mt-6 grid overflow-hidden rounded-[1.75rem] bg-white shadow-xl shadow-brand-950/10 ring-1 ring-gray-200 lg:grid-cols-12">
                @if ($photo)
                    <div class="relative lg:col-span-6">
                        <img src="{{ $photo }}"
                             alt="{{ $photoAlt }}" width="1440" height="956" loading="lazy" decoding="async"
                             class="block h-60 w-full object-cover sm:h-80 lg:absolute lg:inset-0 lg:h-full">
                    </div>
                @endif
                <div @class(['p-6 sm:p-8 lg:p-10', 'lg:col-span-6' => $photo, 'lg:col-span-12' => ! $photo])>
                    <div class="flex items-center gap-4">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-lg shadow-gray-900/15 {{ $look[$key][0] }}" aria-hidden="true">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                        </span>
                        <h3 class="font-display text-xl font-extrabold tracking-tight text-gray-900 sm:text-2xl">{{ $heading }}</h3>
                    </div>
                    <ul class="mt-6 divide-y divide-gray-200 border-y border-gray-200">
                        @foreach ($points as $point)
                            <li class="flex gap-3 py-4 text-base leading-relaxed text-gray-800">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @guest
                        <a href="#signup" data-lp-signup class="mt-4 inline-flex min-h-[44px] items-center gap-1.5 rounded font-semibold text-brand-700 hover:text-brand-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                            Sign up for free
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M5 12h13"/></svg>
                        </a>
                    @endguest
                </div>
            </div>
        @endforeach

        <div x-data="{ all: false }">
        <h3 class="mt-14 font-display text-xl font-extrabold tracking-tight text-gray-900 sm:text-2xl">What each trade uses</h3>
        <button type="button" x-show="!all" @click="all = true" class="mt-4 flex min-h-[48px] w-full items-center justify-center rounded-lg bg-white px-4 font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:hidden">See all {{ count($trades) }} trades</button>
        <ul :class="all && '!grid'" class="mt-5 grid max-sm:hidden gap-x-5 min-[360px]:grid-cols-2 sm:gap-x-8 lg:grid-cols-3">
            @foreach ($trades as [$trade, $uses])
                <li class="border-t border-gray-200 py-3 sm:py-4">
                    <p class="font-semibold text-gray-900">{{ $trade }}</p>
                    <p class="mt-0.5 text-sm text-gray-600">{{ $uses }}</p>
                </li>
            @endforeach
        </ul>
        </div>
    </div>
</section>
