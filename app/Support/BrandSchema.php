<?php

namespace App\Support;

/**
 * The one description of the Apna Invoice brand for search engines: the
 * Organization, the WebSite and the SoftwareApplication, each with a fixed
 * @id. <x-seo> adds the Organization and WebSite to every indexable page and
 * puts these exact nodes in place of any page's own copy, so Google never
 * reads two different versions of the same entity (one with a logo and
 * social profiles, another with only a name).
 *
 * Built from config/seo.php and config/contacts.php only; nothing here is
 * invented (no ratings, reviews or user counts).
 */
final class BrandSchema
{
    public static function origin(): string
    {
        return rtrim(config('app.url'), '/');
    }

    public static function id(string $node): string
    {
        return self::origin() . '#' . $node;
    }

    /** A reference to a node, for publisher/author/creator fields. */
    public static function ref(string $node): array
    {
        return ['@id' => self::id($node)];
    }

    public static function organization(): array
    {
        $o = self::origin();
        $c = config('seo.contact', []);

        $contactPoints = array_values(array_filter([
            [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'telephone' => $c['phone_e164'] ?? null,
                'email' => config('contacts.email'),
                'areaServed' => 'IN',
                'availableLanguage' => ['English', 'Hindi'],
            ],
            config('contacts.email') ? [
                '@type' => 'ContactPoint',
                'contactType' => 'sales',
                'telephone' => $c['phone_e164'] ?? null,
                'email' => config('contacts.email'),
                'areaServed' => 'IN',
                'availableLanguage' => ['English', 'Hindi'],
            ] : null,
        ]));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => self::id('organization'),
            'name' => config('seo.organization.name', 'Apna Invoice'),
            'alternateName' => 'ApnaInvoice',
            'legalName' => config('seo.organization.legal_name'),
            'url' => config('seo.organization.url'),
            'logo' => [
                '@type' => 'ImageObject',
                '@id' => self::id('logo'),
                'url' => $o . config('seo.organization.logo'),
                'width' => 512,
                'height' => 512,
                'caption' => config('seo.organization.name', 'Apna Invoice'),
            ],
            'image' => ['@id' => self::id('logo')],
            'description' => 'GST billing software for Indian businesses: GST invoices, purchases, stock, bank matching and GST returns.',
            // Profiles only: the site itself is already `url`.
            'sameAs' => array_values(array_filter((array) config('seo.social', []))),
            'parentOrganization' => array_filter([
                '@type' => 'Organization',
                'name' => config('seo.organization.parent.name'),
                'url' => config('seo.organization.parent.url'),
                'logo' => config('seo.organization.parent.logo') ? $o . config('seo.organization.parent.logo') : null,
            ]),
            'foundingLocation' => ['@type' => 'Country', 'name' => 'India'],
            'areaServed' => ['@type' => 'Country', 'name' => 'India'],
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'addressLocality' => config('seo.organization.locality'),
                'addressRegion' => config('seo.organization.region'),
                'addressCountry' => 'IN',
            ]),
            'telephone' => $c['phone_e164'] ?? null,
            'contactPoint' => $contactPoints,
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');
    }

    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => self::id('website'),
            // name + alternateName feed the site name Google prints above a result.
            'name' => config('seo.name', 'Apna Invoice'),
            'alternateName' => ['ApnaInvoice', 'apnainvoice.com'],
            'url' => self::origin() . '/',
            'inLanguage' => 'en-IN',
            'keywords' => implode(', ', ['free GST calculator', 'GST calculator', 'free GST software', 'free billing software', 'GST billing software', 'GST invoice']),
            'publisher' => self::ref('organization'),
            // /search is a real page: it lists what matches the words typed.
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => self::origin() . '/search?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    public static function software(): array
    {
        $o = self::origin();

        return [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            '@id' => self::id('software'),
            'name' => config('seo.name', 'Apna Invoice'),
            // Two real alternative names, not a list of search phrases.
            'alternateName' => ['ApnaInvoice', 'Apna Invoice GST billing software'],
            'url' => $o . '/',
            'image' => $o . '/brand/icon-512.webp',
            'screenshot' => [$o . '/brand/screens/invoice-view-2x.webp', $o . '/brand/screens/dashboard-2x.webp'],
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'Billing and invoicing',
            'operatingSystem' => 'Web',
            'browserRequirements' => 'Requires JavaScript',
            'inLanguage' => 'en-IN',
            'keywords' => implode(', ', config('seo.search_terms.software')),
            'description' => 'GST billing software for India. GST invoices with CGST, SGST and IGST, quotations, credit notes, purchases, stock, bank reconciliation, GSTR-1 JSON, GSTR-2B match and GSTR-3B.',
            'featureList' => [
                'GST tax invoices with CGST, SGST, UTGST and IGST from the place of supply',
                'HSN and SAC codes, five PDF styles, original, duplicate and triplicate copies',
                'Share on WhatsApp or email, with a UPI QR for payment',
                'Quotations, credit notes, receipts and payment reminders',
                'Purchase invoices, input tax credit, expenses and cash memos',
                'Stock tracking with low-stock alerts, and barcode billing',
                'Billing without internet, sent when the connection returns',
                'Bank statement matching',
                'GSTR-1 JSON and Excel, GSTR-2B match, GSTR-3B',
                'Profit and loss, day book, aging and registers in Excel, CSV and PDF',
                'Several businesses and team roles under one login',
            ],
            'offers' => [
                '@type' => 'Offer',
                'url' => $o . '/pricing',
                'price' => number_format((int) config('billing.price'), 2, '.', ''),
                'priceCurrency' => 'INR',
                'description' => 'Per month, GST included, after the first ' . config('billing.included_invoices') . ' invoices and ' . config('billing.included_quotations') . ' quotations.',
            ],
            'creator' => self::ref('organization'),
            'publisher' => self::ref('organization'),
        ];
    }

    /** The features, in order, each with its own page: the home page and /features. */
    public static function featureList(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            '@id' => self::id('features'),
            'name' => 'Apna Invoice features',
            'itemListElement' => collect(config('feature_pages.pages'))
                ->map(fn ($f, $slug) => ['name' => $f['nav'], 'url' => self::origin() . '/features/' . $slug])->values()
                ->map(fn ($f, $i) => ['@type' => 'ListItem', 'position' => $i + 1] + $f)->all(),
        ];
    }

    public static function calculatorId(): string
    {
        return self::origin() . '/gst-calculator#app';
    }

    /**
     * The GST calculator: a tool with its own name, address and picture, made
     * by Apna Invoice. The same node on the home page and /gst-calculator.
     */
    public static function calculator(): array
    {
        $url = self::origin() . '/gst-calculator';

        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            '@id' => self::calculatorId(),
            'name' => 'Free GST Calculator by Apna Invoice',
            'alternateName' => ['Free GST Calculator', 'GST Calculator', 'GST Calculator by Apna Invoice', 'Apna Invoice GST Calculator', 'GST Calculator India'],
            'url' => $url,
            'mainEntityOfPage' => $url,
            'image' => self::origin() . '/brand/og/gst-calculator.png',
            'applicationCategory' => 'FinanceApplication',
            'applicationSubCategory' => 'GST calculator',
            'operatingSystem' => 'Web',
            'browserRequirements' => 'Requires JavaScript',
            'inLanguage' => 'en-IN',
            'keywords' => implode(', ', config('seo.search_terms.calculator')),
            'audience' => ['@type' => 'BusinessAudience', 'audienceType' => 'Indian businesses of every size and trade, and their accountants'],
            'description' => 'Online GST calculator for India. Add or remove GST at 5%, 18% or 40%, or any custom rate, with the CGST, SGST and IGST split. No sign-up needed.',
            // Only what the calculator actually does.
            'featureList' => [
                'Add GST to an amount (GST exclusive)',
                'Remove GST from an inclusive amount (reverse GST)',
                '5%, 18% and 40% slabs, or any custom rate',
                'CGST and SGST split for same-state supply',
                'IGST for inter-state supply',
                'Share the result on WhatsApp',
                'Embed on your own website',
                'No sign-up needed',
            ],
            'isPartOf' => self::ref('website'),
            'creator' => self::ref('organization'),
            'publisher' => self::ref('organization'),
        ];
    }

    /**
     * A page's JSON-LD with the brand nodes put right: any top-level copy of
     * the Organization, WebSite or SoftwareApplication is replaced by the one
     * above, and an indexable page always carries the Organization and
     * WebSite.
     */
    public static function normalise(array $nodes, bool $indexable): array
    {
        $canonical = [
            self::id('organization') => fn () => self::organization(),
            self::id('website') => fn () => self::website(),
            self::id('software') => fn () => self::software(),
        ];
        $seen = [];
        $out = [];
        foreach ($nodes as $node) {
            $id = is_array($node) ? ($node['@id'] ?? null) : null;
            if ($id && isset($canonical[$id])) {
                if (! isset($seen[$id])) {
                    $out[] = $canonical[$id]();
                    $seen[$id] = true;
                }
                continue;
            }
            $out[] = $node;
        }
        if ($indexable) {
            foreach (['website', 'organization'] as $n) {
                if (! isset($seen[self::id($n)])) {
                    array_unshift($out, $canonical[self::id($n)]());
                }
            }
        }

        return $out;
    }
}
