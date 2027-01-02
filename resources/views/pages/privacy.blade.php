@php $effective = '1 January 2027'; @endphp
<x-layouts.marketing
    title="Privacy policy under the DPDP Act, 2023"
    eyebrow="Legal"
    lead="What data we collect, why we collect it, and the controls you have over it, under the Digital Personal Data Protection Act, 2023."
    description="Our DPDP Act 2023 privacy policy: what we collect, your rights as a Data Principal, how long we keep data, security, and our grievance contact."
    keywords="Apna Invoice privacy policy, DPDP Act 2023 compliance, Data Principal rights India, invoice software privacy India, SaaS privacy India, grievance officer DPDP"
    type="article"
    :legal="true">

    <p class="text-sm text-gray-500">Effective: {{ $effective }}</p>

    <h2>1. Who we are</h2>
    <p>
        Apna Invoice is operated by Datasoft Technologies ("DST", "we", "us"), the data fiduciary under
        the Digital Personal Data Protection Act, 2023 ("DPDP Act").
    </p>

    <h2>2. Data we collect</h2>
    <ul>
        <li><strong>Account data:</strong> name, email, password hash, phone number.</li>
        <li><strong>Business data:</strong> business name, GSTIN, PAN, address, logo.</li>
        <li><strong>Invoice &amp; customer data:</strong> records you create in the Service.</li>
        <li><strong>Usage data:</strong> IP, device, browser, session events, product analytics.</li>
        <li><strong>Support data:</strong> messages and attachments you send us.</li>
        <li><strong>Sign-in data:</strong> if you choose "Sign in with Google", we receive your name, email address and Google profile ID from Google to create or access your account. We also ask for your mobile number at sign-up so our team can help you set up; the one-time sign-up code is sent to your email.</li>
    </ul>

    <h2>3. How we use data</h2>
    <ul>
        <li>To operate, secure, and improve the Service.</li>
        <li>To communicate about your account, updates, and security notices.</li>
        <li>To send product news and offers by email or WhatsApp, only if you agreed to it. Every such email has an unsubscribe link, and on WhatsApp you can reply STOP.</li>
        <li>To meet legal and tax obligations.</li>
        <li>For product analytics (aggregated, never sold).</li>
    </ul>

    <h2>4. Where data is stored</h2>
    <p>
        Your account and invoice data is stored on secured servers run by our hosting provider.
    </p>

    <p>
        So that you can work without internet, the pages you use and entries not sent yet are also kept in the browser or app on
        your own device. The pages are removed when you log out. Do not stay signed in on a device other people use.
    </p>

    <p>
        "Speak the bill" uses the microphone only while you are speaking, after you allow it. Your browser or phone turns
        the words into text with its own speech service, such as Google's or Apple's. We receive the text, not the
        recording, and use it to fill in your bill.
    </p>

    <h2>5. Sharing</h2>
    <p>
        We do not sell your data. We share it only with: (a) subprocessors (hosting, email delivery, analytics{{ \App\Services\Razorpay::ready() ? ', and Razorpay for subscription payments' : '' }})
        bound by contract; (b) authorities when legally required; (c) successors in the event of a merger or
        acquisition, subject to this policy.
    </p>
    @if (\App\Services\Razorpay::ready())
        <p>
            When you pay for the subscription, Razorpay receives your name, email, mobile number and the amount, and takes your card,
            UPI or bank details itself. It sends us the payment ID and the way you paid, never the card or bank details.
        </p>
    @endif

    <h2>6. Your rights</h2>
    <p>Under the DPDP Act and applicable law, you may:</p>
    <ul>
        <li>Access, correct, or update your personal data.</li>
        <li>Export your invoice and customer data at any time.</li>
        <li>Request deletion of your account and personal data.</li>
        <li>Withdraw consent for non-essential processing.</li>
    </ul>
    <p>
        To exercise these rights, use the in-app <strong>Data and privacy</strong> page (Settings, Data and privacy) or email <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>.
        We respond within 30 days.
    </p>

    <h2>7. Retention</h2>
    <p>
        We retain your data while your account is active and for up to 7 years after closure to meet tax and
        record-keeping obligations under Indian law. Anonymised analytics may be retained indefinitely.
        A record of the emails we send you is kept for {{ config('admin.email_days') }} days.
    </p>

    <h2>8. Security</h2>
    <p>
        We use TLS in transit, hashed passwords, role-based access controls and an activity log. See our <a href="{{ route('pages.security') }}">Security page</a> for detail.
    </p>

    <h2>9. Cookies</h2>
    <p>
        We use essential cookies to keep you signed in. Analytics and advertising cookies are used only if you agree. Change your choice on
        the <a href="{{ route('pages.cookies') }}">Cookie Settings page</a>.
    </p>

    <h2>10. Children</h2>
    <p>
        The Service is not directed to anyone under 18. We do not knowingly collect data from children.
    </p>

    <h2>11. Changes</h2>
    <p>
        We will announce material changes at least 30 days before they take effect.
    </p>

    <h2>Grievance officer</h2>
    <p>
        As required under Indian law, you may contact our grievance officer at
        <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>.
    </p>
</x-layouts.marketing>
