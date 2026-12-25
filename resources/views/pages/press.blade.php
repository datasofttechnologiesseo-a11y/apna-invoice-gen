<x-layouts.marketing
    title="Press kit and brand assets"
    eyebrow="Media"
    lead="Logo, boilerplate, quick facts and press contact for journalists and reviewers covering Apna Invoice."
    description="Apna Invoice press kit: logos, company boilerplate and media contact for journalists covering Indian SaaS, GST tools, MSMEs, and startups."
    keywords="Apna Invoice press kit, Apna Invoice media, Indian SaaS press, GST software press coverage, MSME SaaS India journalist, Datasoft Technologies brand assets">

    <h2>Boilerplate</h2>
    <blockquote class="mt-4 rounded-xl bg-gray-50 ring-1 ring-gray-200 px-5 py-4 sm:px-6 sm:py-5 text-gray-700">
        <p>
            <strong>Apna Invoice</strong> is a GST-compliant billing product built in India for MSMEs, SMEs, startups,
            freelancers and CAs. Made by <strong>Datasoft Technologies</strong>, the product
            makes GST invoices with an automatic CGST/SGST/IGST split,
            HSN/SAC codes, FY-reset numbering, UPI QR on every invoice, WhatsApp share, and Section&nbsp;34 credit notes.
            Amounts print in lakhs and crores, place of supply follows the customer's state, and tax invoices follow CGST Rule 46.
        </p>
    </blockquote>

    <h2>Quick facts</h2>
    <dl class="mt-4 rounded-xl bg-white ring-1 ring-gray-200 shadow-sm divide-y divide-gray-100 text-[15px]">
        @foreach ([
            ['Product', 'Apna Invoice'],
            ['Company', 'Datasoft Technologies'],
            ['Jurisdiction', 'India'],
            ['Category', 'GST invoicing / SMB SaaS'],
            ['Price', 'First ' . config('billing.included_invoices') . ' invoices and ' . config('billing.included_quotations') . ' quotations included, then ₹' . config('billing.price') . ' per month, GST included'],
            ['Sign-up', 'No card required'],
        ] as [$term, $value])
            <div class="px-5 py-3.5 sm:grid sm:grid-cols-3 sm:gap-4">
                <dt class="text-gray-500">{{ $term }}</dt>
                <dd class="mt-0.5 sm:mt-0 sm:col-span-2 font-medium text-gray-900">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <h2>Logo &amp; assets</h2>
    <div class="mt-4 grid sm:grid-cols-2 gap-4">
        <figure class="rounded-xl ring-1 ring-gray-200 bg-white p-6 text-center">
            <div class="inline-block bg-white p-4 rounded-lg">
                <x-brand-logo class="h-14 w-auto mx-auto" />
            </div>
            <figcaption class="mt-3 text-sm text-gray-500">Primary wordmark (light backgrounds)</figcaption>
        </figure>
        <figure class="rounded-xl ring-1 ring-gray-200 bg-brand-950 p-6 text-center">
            <div class="inline-block bg-white p-4 rounded-lg">
                <x-brand-logo class="h-14 w-auto mx-auto" />
            </div>
            <figcaption class="mt-3 text-sm text-gray-300">On dark backgrounds (use white card)</figcaption>
        </figure>
    </div>

    <h2>Press contact</h2>
    <p>
        For interviews, review accounts, or comment on Indian SaaS/GST news, email
        <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>
        or call / WhatsApp <a href="tel:{{ config('seo.contact.phone_e164') }}">{{ config('seo.contact.phone_display') }}</a>.
        We typically reply within 24 hours.
    </p>
</x-layouts.marketing>
