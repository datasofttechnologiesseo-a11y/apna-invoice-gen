@php
    $appName = config('seo.name', 'Apna Invoice');
    // APP_URL, like the canonical: never the host the request arrived on.
    $origin = rtrim(config('app.url'), '/');
    $url = $origin . '/gst-calculator';

    // The calculator itself (BrandSchema::calculator, the same node as on the
    // home page) and FAQPage for the questions below. No HowTo: its steps
    // were not on the page, and structured data describes visible content.
    $appSchema = \App\Support\BrandSchema::calculator();

    $faqs = [
        ['q' => 'How is GST calculated on an amount?',
         'a' => 'To add GST, multiply the base amount by the GST rate and add it back. For example, 18% GST on ₹1,000 is ₹180, so the total is ₹1,180. To remove GST from an inclusive amount, divide by 1 plus the rate. ₹1,180 inclusive of 18% gives a base of ₹1,000 and GST of ₹180.'],
        ['q' => 'What is the difference between CGST, SGST and IGST?',
         'a' => 'When the seller and buyer are in the same state, GST splits equally into CGST (central) and SGST (state). When they are in different states, the whole tax is charged as IGST (integrated). This calculator does that split for you.'],
        ['q' => 'What are the GST rates in India?',
         'a' => 'Since 22 September 2025 (GST 2.0) the main slabs are 5% and 18%, with 40% for luxury and sin goods. A few items use 0%, 0.25% or 3%. Tobacco products and pan masala moved from 28% to 40% on 1 February 2026, and bidis to 18%. Most services fall under 18%. Always confirm the rate for your specific HSN or SAC code.'],
        ['q' => 'How do I calculate GST inclusive and exclusive amounts?',
         'a' => 'Exclusive means GST is added on top of the amount you enter. Inclusive means the amount you enter already contains GST, and the tool works backwards to find the base value and the tax inside it. Press "Add GST" for exclusive or "Remove GST" for inclusive.'],
        ['q' => 'How do I do a reverse GST calculation?',
         'a' => 'A reverse GST calculation removes GST from a price that already includes it. Divide the inclusive amount by 1 plus the rate. For example, ₹1,180 inclusive of 18% GST gives a base of ₹1,000 (1,180 divided by 1.18) and GST of ₹180. Press "Remove GST" on this calculator to do it automatically.'],
        ['q' => 'Do I need to sign up to use this GST calculator?',
         'a' => 'No. It works in your browser with no sign-up. When you are ready to turn a calculation into a proper GST invoice, you can create one with ' . $appName . '.'],
    ];

    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question',
            'name' => $f['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
        ], $faqs),
    ];
@endphp

<x-layouts.marketing
    title="GST calculator for India"
    eyebrow="GST tool"
    lead="Add or remove GST at 5%, 18% or 40% in one tap. See the CGST and SGST split for same-state sales, or IGST for inter-state, with no sign up."
    description="Online GST calculator for India. Add or remove GST at 5, 18 or 40% with automatic CGST, SGST and IGST split, inclusive or exclusive, no sign-up."
    keywords="GST calculator, GST calculator India, online GST calculator, CGST SGST IGST calculator, GST inclusive calculator, GST exclusive calculator, reverse GST calculator, GST calculator 5% 18% 40%, GST percentage calculator, add GST, remove GST"
    :json-ld="[$appSchema, $faqSchema]">

    {{-- ===== The calculator widget ===== --}}
    <div class="rounded-2xl bg-gradient-to-br from-brand-700 to-brand-950 p-3 sm:p-6">
        <x-gst-calculator class="lg:grid-cols-[minmax(0,1fr)_280px]" />
    </div>
    <p class="mt-3 text-center text-sm">
        <a href="{{ route('register') }}">Turn this into a GST invoice</a>. No card required. First {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations included.
    </p>

    {{-- ===== Supporting content (real, useful, indexable) ===== --}}
    <h2>How to calculate GST</h2>
    <p>
        GST is a percentage added to the value of goods or services. To <strong>add GST</strong>, take the base amount,
        multiply it by the rate, and add it back. For example, 18% GST on ₹1,000 is ₹180, so the customer pays ₹1,180.
        To <strong>remove GST</strong> from a price that already includes it, divide the total by one plus the rate.
        A ₹1,180 price that includes 18% GST has a base value of ₹1,000 and ₹180 of tax inside it.
    </p>
    <div class="mt-5 grid sm:grid-cols-2 gap-4">
        <div class="rounded-xl bg-gray-50 ring-1 ring-gray-200 p-5">
            <p class="text-sm font-semibold text-gray-900">Add GST</p>
            <p class="mt-2.5 font-mono text-[14px] leading-7 text-gray-800">GST = Base × Rate ÷ 100<br>Total = Base + GST</p>
            <p class="mt-2.5 text-sm text-gray-600">₹1,000 at 18%: GST ₹180, total ₹1,180</p>
        </div>
        <div class="rounded-xl bg-gray-50 ring-1 ring-gray-200 p-5">
            <p class="text-sm font-semibold text-gray-900">Remove GST</p>
            <p class="mt-2.5 font-mono text-[14px] leading-7 text-gray-800">Base = Total ÷ (1 + Rate ÷ 100)<br>GST = Total − Base</p>
            <p class="mt-2.5 text-sm text-gray-600">₹1,180 including 18%: base ₹1,000, GST ₹180</p>
        </div>
    </div>
    <p>
        The calculator above works in both directions and splits the tax as GST requires in India.
    </p>

    <h2>CGST, SGST and IGST, in plain words</h2>
    <p>
        GST is one tax collected in parts. When you sell to a customer in your <strong>own state</strong>, the tax is
        shared between the centre and the state, so it shows as <strong>CGST</strong> and <strong>SGST</strong>, each half
        of the rate. When you sell to a customer in a <strong>different state</strong>, the whole tax is charged
        as <strong>IGST</strong>, which the centre collects and later settles with that state. The total you collect is the same either way. Only the labels and the split change,
        based on the place of supply.
    </p>

    <h2>Reverse GST calculation: remove GST from an inclusive amount</h2>
    <p>
        A <strong>reverse GST calculation</strong> works backwards from a price that already includes tax to find the
        base value and the GST inside it. Divide the inclusive amount by <strong>1 plus the rate</strong>. For example,
        ₹1,180 inclusive of 18% GST gives a base of ₹1,000 (₹1,180 ÷ 1.18) and GST of ₹180. Press
        <strong>Remove GST</strong> on the calculator above and it does this for you. This is useful when your MRP or quoted price
        already includes GST and you need to show the tax separately on a
        <a href="{{ route('pages.gst-invoice-format') }}">GST invoice</a> or a
        <a href="{{ route('pages.cash-memo-format') }}">cash memo</a>.
    </p>

    <h2>GST rates in India</h2>
    <p>GST 2.0, in force from 22 September 2025, cut the slabs to the ones below. Always confirm the exact rate for your HSN or SAC code, since a few items sit outside these.</p>
    <div class="mt-5 overflow-x-auto rounded-xl ring-1 ring-gray-200">
        <table class="w-full text-left text-[15px]">
            <thead class="bg-gray-50 text-sm text-gray-600">
                <tr>
                    <th scope="col" class="px-4 py-3 font-semibold w-1/3">GST rate</th>
                    <th scope="col" class="px-4 py-3 font-semibold">Applies to</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 align-top text-gray-700">
                <tr><th scope="row" class="px-4 py-3 font-semibold text-gray-900 tabular-nums">5%</th><td class="px-4 py-3">Essential goods, many food items and some transport services.</td></tr>
                <tr><th scope="row" class="px-4 py-3 font-semibold text-gray-900 tabular-nums">18%</th><td class="px-4 py-3">The standard rate, where most goods and services fall.</td></tr>
                <tr><th scope="row" class="px-4 py-3 font-semibold text-gray-900 tabular-nums">40%</th><td class="px-4 py-3">Luxury and sin goods, and from 1 February 2026 tobacco products and pan masala.</td></tr>
                <tr><th scope="row" class="px-4 py-3 font-semibold text-gray-900 tabular-nums">0%, 0.25% and 3%</th><td class="px-4 py-3">Exempt items, rough diamonds, and gold and silver.</td></tr>
            </tbody>
        </table>
    </div>
    <p>The old 12% and 28% slabs still apply to supplies made before 22 September 2025. Bricks other than sand lime bricks stay at 12% with input tax credit or 6% without it. Tobacco products and pan masala stayed at 28% plus cess until 31 January 2026.</p>

    <h2>From calculation to invoice</h2>
    <p>
        When you make a GST bill with {{ $appName }},
        the CGST, SGST and IGST split happens automatically from your customer's state, the HSN or SAC code sits on each
        line, and you get a PDF ready to share on WhatsApp. See the
        <a href="{{ route('pages.gst-invoice-format') }}">GST invoice format guide</a>, explore
        <a href="{{ route('pages.billing-software') }}">billing software</a> for your shop, or read how a
        <a href="{{ route('pages.credit-note-format') }}">GST credit note</a> reverses a bill.
        <a href="{{ route('register') }}">Create your first GST invoice</a>, or
        <a href="{{ url('/') }}">see everything {{ $appName }} does</a>.
    </p>

    <h2>Frequently asked questions</h2>
    <div class="mt-4 divide-y divide-gray-200 border-y border-gray-200">
        @foreach ($faqs as $f)
            <div class="py-5">
                <h3 class="font-display text-lg font-bold leading-snug text-gray-900">{{ $f['q'] }}</h3>
                <p class="mt-1.5 text-gray-700">{{ $f['a'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Embeddable widget: give bloggers/CAs a copy-paste iframe. Each embed is
         a live referral + backlink surface pointing back at the tool. --}}
    <h2>Embed this GST calculator on your site</h2>
    <p>For CA practices, tax blogs and MSME portals. Add this calculator to any page by copying the snippet below. No sign-up needed.</p>
    @php
        $siteUrl = rtrim(config('app.url'), '/');
        // Built here, not inside the Alpine attribute: a line break inside a
        // JavaScript string there stopped the whole widget from working.
        $embedCode = '<iframe src="' . $siteUrl . '/gst-calculator/embed" width="100%" height="520" style="border:1px solid #e5e7eb;border-radius:12px;max-width:480px" title="GST calculator by Apna Invoice" loading="lazy"></iframe>' . "\n"
            . '<p style="font-size:12px;margin:6px 0 0"><a href="' . $siteUrl . '/gst-calculator">GST calculator by Apna Invoice</a></p>';
    @endphp
    <div class="mt-4" x-data="{ copied: false, code: @js($embedCode) }">
        <pre class="text-[13px] leading-relaxed bg-gray-900 text-gray-100 rounded-xl p-4 overflow-x-auto"><code x-text="code"></code></pre>
        <button type="button"
                @click="navigator.clipboard.writeText(code); copied = true; setTimeout(() => copied = false, 2000)"
                class="mt-3 inline-flex items-center gap-2 min-h-[44px] px-4 rounded-lg bg-white ring-1 ring-gray-300 hover:ring-gray-400 text-gray-800 text-sm font-semibold transition">
            <span x-text="copied ? 'Copied' : 'Copy embed code'">Copy embed code</span>
        </button>
    </div>
</x-layouts.marketing>
