{{--
    Short answers to what a visitor from an ad asks before signing up. Used on
    /start; the home page has its own, longer FAQ. Plain <details>, so it
    works without JavaScript.
--}}
@php
    $faqs = [
        ['Do I need a card to sign up?', 'No. Registration costs nothing and asks for no card. Your first ' . config('billing.included_invoices') . ' invoices and ' . config('billing.included_quotations') . ' quotations are included, with every feature.'],
        ['What does it cost?', 'After the first ' . config('billing.included_invoices') . ' invoices and ' . config('billing.included_quotations') . ' quotations it is ₹' . config('billing.price') . ' a month including GST, paid ' . config('billing.pay_by') . '. All features, all your businesses and your whole team are covered.'],
        ['Do I need a GSTIN to use it?', 'No. Without a GSTIN your bills are titled Invoice. Add your GSTIN later and new bills become tax invoices. A composition dealer gets a bill of supply.'],
        ['Can I bill from my phone?', 'Yes. It works in the browser on any phone or computer, with the same account on both. On a phone you can add it to the home screen and open it like an app.'],
        ['Does it file my GST return?', 'It prepares the return from your books: the GSTR-1 JSON file for the portal, the GSTR-3B figures, CMP-08 for composition dealers and GSTR-9 for the year. You or your CA file it on the GST portal with your own login.'],
        ['Can my CA or staff use my account?', 'Yes. Add them under Team, each with their own login and a role: Billing staff, Accountant / CA or Admin. You can remove access at any time.'],
        ['Can I bring my data from Excel?', 'Yes. Customers, vendors and items can be imported from an Excel or CSV file. Your own data can be downloaded as Excel at any time.'],
    ];
@endphp
<section id="questions" aria-labelledby="lp-faq-title" class="scroll-mt-20 border-t border-gray-200 bg-gray-50">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 md:py-14 lg:px-8 lg:py-16">
        <x-section-head id="lp-faq-title" title="Before you sign up" />
        <x-faq-columns :items="$faqs" class="mt-8" />
    </div>
</section>
