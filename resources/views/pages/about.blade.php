@php
    $effectiveDate = 'October 11, 2026';

    $aboutSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'AboutPage',
        'name' => 'About Apna Invoice',
        'inLanguage' => 'en-IN',
        'about' => [
            '@type' => 'Organization',
            // Same entity as the home page's Organization node.
            '@id' => rtrim(config('app.url'), '/') . '#organization',
            'name' => config('seo.organization.name'),
            'legalName' => config('seo.organization.legal_name'),
            'url' => config('seo.organization.url'),
            'foundingLocation' => ['@type' => 'Country', 'name' => 'India'],
            'areaServed' => 'IN',
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => config('seo.organization.locality', 'Delhi NCR'),
                'addressRegion' => config('seo.organization.region', 'Delhi'),
                'addressCountry' => 'IN',
            ],
            'telephone' => config('seo.contact.phone_e164'),
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'telephone' => config('seo.contact.phone_e164'),
                'email' => config('contacts.email'),
                'areaServed' => 'IN',
                'availableLanguage' => ['English', 'Hindi'],
            ],
        ],
    ];
@endphp
<x-layouts.marketing
    title="About us: made in India for MSMEs"
    eyebrow="Company"
    lead="Apna Invoice is GST billing software made by Datasoft Technologies, an Indian software company in Delhi NCR."
    description="Apna Invoice is GST billing software made in India for MSMEs, SMEs, startups, freelancers and CAs. Simple GST billing, built by Datasoft Technologies."
    keywords="about Apna Invoice, made in India invoice software, Indian SaaS company, GST invoicing India, MSME SaaS India, Datasoft Technologies, Delhi NCR SaaS"
    :json-ld="[$aboutSchema]">

    <h2>Who we are</h2>
    <p>
        <strong>Datasoft Technologies (DST)</strong> is a software company based in Delhi NCR. Our product,
        <strong>Apna Invoice</strong>, is used for GST invoices, payments, purchases and return files by small and growing businesses.
    </p>

    <dl class="mt-8 rounded-xl bg-white ring-1 ring-gray-200 shadow-sm divide-y divide-gray-100 text-[15px]">
        @foreach ([
            ['Company', 'Datasoft Technologies'],
            ['Based in', config('seo.organization.locality', 'Delhi NCR') . ', India'],
            ['Product', 'Apna Invoice, GST billing for Indian businesses'],
            ['Support', 'Phone, WhatsApp and email, in English and Hindi'],
        ] as [$term, $value])
            <div class="px-5 py-3.5 sm:grid sm:grid-cols-3 sm:gap-4">
                <dt class="text-gray-500">{{ $term }}</dt>
                <dd class="mt-0.5 sm:mt-0 sm:col-span-2 font-medium text-gray-900">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <h2>Get in touch</h2>
    <p>
        For questions, call or WhatsApp us on
        <a href="tel:{{ config('seo.contact.phone_e164') }}">{{ config('seo.contact.phone_display') }}</a>,
        email <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>,
        or visit <a href="https://www.datasofttechnologies.com/" target="_blank" rel="noopener">datasofttechnologies.com</a>.
    </p>
    <p>
        Writing about us? Our <a href="{{ route('pages.press') }}">press kit</a> has the logo and a
        short description you can quote.
    </p>

    <p class="!mt-10 text-sm text-gray-500">Last updated: {{ $effectiveDate }}</p>
</x-layouts.marketing>
