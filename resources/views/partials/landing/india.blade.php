{{--
    Made for how India bills: four things an Indian business owner checks
    first, each a plain fact about the product.
--}}
@php
    $facts = [
        ['₹1,18,000', 'Lakhs and crores', 'Amounts written the Indian way, and in words on the bill.'],
        ['26-27', 'April to March', 'Numbers run by financial year, like SE/26-27/0001.'],
        ['CGST + SGST', 'Or IGST, worked out', 'The tax split follows the customer’s state.'],
        ['80 mm', 'Counter or A4', 'Thermal counter bills and A4 invoices from the same entry.'],
    ];
@endphp
<section aria-labelledby="lp-india-title" class="relative isolate overflow-hidden bg-brand-950 text-white">
    <div class="stage-lines absolute inset-0 -z-10" aria-hidden="true"></div>
    <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 md:py-20 lg:px-8">
        <x-section-head id="lp-india-title" title="Made for how India bills" :dark="true" />
        <ul class="mt-10 grid grid-cols-2 gap-x-5 gap-y-8 lg:grid-cols-4 lg:gap-x-0">
            @foreach ($facts as [$big, $title, $text])
                <li class="border-t border-white/20 pt-5 lg:border-l lg:border-t-0 lg:px-7 lg:py-1 lg:first:border-l-0 lg:first:pl-0 lg:last:pr-0">
                    <p class="whitespace-nowrap font-display text-[1.2rem] font-extrabold min-[360px]:text-[1.35rem] tracking-tight text-accent-300 sm:text-3xl">{{ $big }}</p>
                    <p class="mt-2 font-semibold sm:mt-3 sm:text-lg">{{ $title }}</p>
                    <p class="mt-1 text-sm leading-relaxed text-brand-50">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
