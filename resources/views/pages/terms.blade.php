@php $effective = '1 January 2027'; @endphp
<x-layouts.marketing
    title="Terms of service"
    eyebrow="Legal"
    lead="The terms that apply when you use Apna Invoice."
    description="Apna Invoice Terms of Service: account rules, acceptable use, GST responsibility, fees, liability and Indian jurisdiction, in plain English where possible."
    keywords="Apna Invoice terms of service, GST invoice software terms, SaaS terms India, Datasoft Technologies legal, invoice generator terms"
    type="article"
    :legal="true">

    <p class="text-sm text-gray-500">Effective: {{ $effective }}</p>

    <h2>1. Acceptance of terms</h2>
    <p>
        By creating an Apna Invoice account or using the service ("Service"), you agree to these Terms of Service
        ("Terms"). If you do not agree, do not use the Service. The Service is operated by Datasoft Technologies
        ("DST", "we", "us").
    </p>

    <h2>2. Accounts &amp; eligibility</h2>
    <p>
        You must be at least 18 years of age and authorised to bind the business you represent. You are responsible
        for safeguarding your credentials and for all activity under your account.
    </p>
    <p>
        Each login is for one person and works on one computer and one phone at a time. Signing in on another computer or
        phone signs out the earlier one. Add other people to your team so that each has a login of their own.
    </p>

    <h2>3. Acceptable use</h2>
    <ul>
        <li>Do not use the Service for unlawful, fraudulent, or infringing activity.</li>
        <li>Do not attempt to disrupt, reverse-engineer, or circumvent security controls.</li>
        <li>Do not upload malicious code or content that violates third-party rights.</li>
    </ul>

    <h2>4. Your content &amp; data</h2>
    <p>
        You retain all rights to the invoices, customer records, and other data you upload ("Your Content"). You
        grant DST a limited licence to host and process Your Content solely to operate the Service. See our
        <a href="{{ route('pages.privacy') }}">Privacy Policy</a> for details.
    </p>

    <h2>5. GST &amp; tax compliance</h2>
    <p>
        Apna Invoice helps you generate GST-compliant invoices, but <strong>you remain solely responsible</strong>
        for the accuracy of tax treatment, HSN/SAC codes, GSTINs, returns, and filings. DST is not a tax advisor
        and the Service is not a substitute for professional advice.
    </p>

    <h2>6. Fees</h2>
    <p>
        Each account registered from 1 January 2027 can issue its first {{ config('billing.included_invoices') }} invoices and make its first {{ config('billing.included_quotations') }} quotations without a fee, across
        all its businesses and with every feature open. Proforma invoices and delivery challans are not counted. For more invoices or quotations, the
        monthly or yearly plan is required. The monthly plan costs ₹{{ config('billing.price') }} per month including GST, paid in advance {{ config('billing.pay_by') }} to {{ config('billing.payee') }}. {{ config('billing.yearly_text') }} The plan does not renew by
        itself. If it ends, you keep access to your data; only new invoices and quotations are paused until you pay again.
    </p>
    <p>
        @if (\App\Services\Razorpay::ready())
            Payments are processed by Razorpay. The plan starts when the payment goes through. If a payment is reversed by your bank or card company, the months it paid for may be taken back.
        @else
            You may issue invoices and make quotations once you have entered the UPI reference number of your payment. If we cannot find the
            payment, both are paused until it is settled.
        @endif
    </p>
    <p>
        If your account was given a period without the plan when you registered, it keeps that period in full. The date it
        ends is shown under Subscription. From the next day the account needs the plan to issue new invoices and make new
        quotations, and the included invoices and quotations do not apply to it. We will
        give at least 30 days' notice before raising the price. Refunds follow our
        <a href="{{ route('pages.refund') }}">refund policy</a>.
    </p>

    <p>
        Refer a friend: once {{ config('billing.referral_friends') }} people have registered with your referral
        code and each has issued their first invoice, you get one month of the plan at no charge, and one more for every
        further {{ config('billing.referral_friends') }}. You choose when it starts, under Subscription. It cannot be
        exchanged for cash or moved to another account. Your own second account, or one with the same mobile number or GSTIN
        as yours, does not count, and we may withdraw a month earned with accounts that are not genuine. Accounts
        that earned lifetime access under the earlier referral offer keep it, and friends who had already registered under
        that offer still count towards it.
    </p>

    <h2>7. Termination</h2>
    <p>
        You may stop using the Service at any time. We may suspend or terminate accounts that violate these Terms.
        On termination, we will make your data available for export for at least 30 days, subject to Section 4.
    </p>

    <h2>8. Disclaimers</h2>
    <p>
        The Service is provided "as is". To the maximum extent permitted by law, DST disclaims all warranties,
        express or implied, including merchantability, fitness for a particular purpose, and non-infringement.
    </p>

    <h2>9. Limitation of liability</h2>
    <p>
        To the maximum extent permitted by Indian law, DST's aggregate liability for any claim arising out of the
        Service shall not exceed the fees you paid in the 12 months preceding the claim, or INR 1,000 if no fees
        were paid.
    </p>

    <h2>10. Governing law &amp; jurisdiction</h2>
    <p>
        These Terms are governed by and construed in accordance with the laws of India. Any dispute arising out of or
        in connection with these Terms, including the existence, validity, interpretation, performance, breach or
        termination, is subject to the <strong>exclusive jurisdiction of the courts of Delhi NCR, India</strong>.
        For matters falling under consumer-protection legislation, the User may also approach the consumer forum
        having jurisdiction over their place of residence.
    </p>

    <h2>11. Changes</h2>
    <p>
        We may update these Terms. Material changes will be announced via email or in-product notice at least
        30 days before they take effect.
    </p>

    <h2>Contact</h2>
    <p>Questions about these Terms? Email <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>.</p>
</x-layouts.marketing>
