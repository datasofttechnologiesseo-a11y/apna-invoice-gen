<x-layouts.marketing
    title="Press kit and brand assets"
    eyebrow="Media"
    lead="About Apna Invoice, key facts, logo and press contact."
    description="Apna Invoice press kit: about the GST billing software, key facts, logo and contact for journalists and reviewers. Made by Datasoft Technologies, India."
    keywords="Apna Invoice, Apna Invoice press kit, GST billing software India, Datasoft Technologies, Apna Invoice logo">

    <h2>About Apna Invoice</h2>
    <div class="mt-4 space-y-4 rounded-xl bg-gray-50 ring-1 ring-gray-200 px-5 py-4 sm:px-6 sm:py-5 text-gray-700">
        <p>
            <strong>Apna Invoice</strong> is GST billing software for Indian businesses, made by
            <strong>Datasoft Technologies</strong>. Traders, manufacturers, shops, service firms and their accountants use it
            to make GST invoices, quotations and credit notes, collect payments, keep stock and prepare GST returns.
        </p>
        <p>
            A bill can be typed or spoken, in English or Hindi. Billing goes on when the internet is down. Payments can be
            recorded straight from the bank statement. At the end of the month it gives the GSTR-1 file for the portal, the
            GSTR-2B match and the GSTR-3B figures, with a list of what to correct before filing.
        </p>
    </div>

    <h2>Key facts</h2>
    <dl class="mt-4 rounded-xl bg-white ring-1 ring-gray-200 shadow-sm divide-y divide-gray-100 text-[15px]">
        @foreach ([
            ['Product', 'Apna Invoice'],
            ['Company', 'Datasoft Technologies'],
            ['Country', 'India'],
            ['Type', 'GST billing, stock and accounts software'],
            ['Works on', 'Computer and phone, in the browser'],
            ['Website', 'apnainvoice.com'],
            ['Price', 'First ' . config('billing.included_invoices') . ' invoices and ' . config('billing.included_quotations') . ' quotations included, then ₹' . config('billing.price') . ' per month, GST included. ' . config('billing.yearly_text')],
            ['Sign-up', 'No card required'],
        ] as [$term, $value])
            <div class="px-5 py-3.5 sm:grid sm:grid-cols-3 sm:gap-4">
                <dt class="text-gray-500">{{ $term }}</dt>
                <dd class="mt-0.5 sm:mt-0 sm:col-span-2 font-medium text-gray-900">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <h2>Logo</h2>
    <div class="mt-4 grid sm:grid-cols-2 gap-4">
        <figure class="rounded-xl ring-1 ring-gray-200 bg-white p-6 text-center">
            <div class="inline-block bg-white p-4 rounded-lg">
                <x-brand-logo class="h-14 w-auto mx-auto" />
            </div>
            <figcaption class="mt-3 text-sm text-gray-500">On a light background</figcaption>
        </figure>
        <figure class="rounded-xl ring-1 ring-gray-200 bg-brand-950 p-6 text-center">
            <div class="inline-block bg-white p-4 rounded-lg">
                <x-brand-logo class="h-14 w-auto mx-auto" />
            </div>
            <figcaption class="mt-3 text-sm text-gray-300">On a dark background, keep the white card</figcaption>
        </figure>
    </div>

    <h2>Press contact</h2>
    <p>
        For interviews or a review account, email
        <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>
        or call / WhatsApp <a href="tel:{{ config('seo.contact.phone_e164') }}">{{ config('seo.contact.phone_display') }}</a>.
        We reply within one business day.
    </p>
</x-layouts.marketing>
