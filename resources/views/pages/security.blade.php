<x-layouts.marketing
    title="Security and data protection"
    eyebrow="Trust"
    lead="How we protect your invoices, customer data and account."
    description="How we keep your invoice and customer data safe: encrypted in transit, hashed passwords, access controls, daily backups and responsible disclosure."
    keywords="Apna Invoice security, invoice software security India, SaaS encryption India, GST data security, DPDP Act security, responsible disclosure Datasoft"
    type="article"
    :legal="true">

    <h2>In transit</h2>
    <p>
        All traffic to Apna Invoice is encrypted over <strong>TLS 1.2+ with HSTS</strong>. HTTP is redirected to
        HTTPS. We use modern cipher suites and disable known-weak primitives.
    </p>

    <h2>At rest</h2>
    <p>
        Passwords are hashed with bcrypt and are never stored in readable form. Your data, backups and
        uploaded files (such as business logos) are kept on our hosting provider's secured servers.
    </p>

    <h2>Where data is stored</h2>
    <p>
        Primary and backup data for Apna Invoice is stored on secured servers run by our hosting provider. Your
        business records are not shared outside the subprocessors listed in our Privacy Policy.
    </p>

    <h2>Access controls</h2>
    <ul>
        <li>Production access is limited to a named set of engineers.</li>
        <li>Inside your account, each team member gets a role (admin, accountant or billing staff) that decides what they can see and change.</li>
        <li>Changes to invoices, payments and settings are kept in an audit log.</li>
        <li>Repeated wrong passwords or sign-up codes are slowed down and then blocked for a while.</li>
    </ul>

    <h2>Application security</h2>
    <ul>
        <li>CSRF protection on all state-changing requests.</li>
        <li>Content Security Policy and secure cookie flags.</li>
        <li>Parameterised queries and ORM-level protection against SQL injection.</li>
        <li>Libraries are kept up to date, and known critical vulnerabilities are patched as a priority.</li>
    </ul>

    <h2>Backups &amp; recovery</h2>
    <p>
        The database is backed up automatically every day. You can also keep your own copy at any time: download a
        ZIP of all your records from <strong>Settings &rsaquo; Backups</strong>, or have it emailed to you every week.
    </p>

    <h2>Payments</h2>
    <p>
        @if (\App\Services\Razorpay::ready())
            The monthly plan is paid in a window run by Razorpay, a payment company authorised by the Reserve Bank of India. Your card number, UPI PIN
            and bank login go to them and never reach us. We keep only the payment ID, how you paid, the amount and the date.
        @else
            The monthly plan is paid from your own UPI app, so we never see your UPI PIN, card or bank login. We keep only
            the UPI reference number, the amount and the date, to match your payment.
        @endif
    </p>

    <h2>Responsible disclosure</h2>
    <p>
        If you believe you've found a security issue, please report it to
        <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a>. We commit to:
    </p>
    <ul>
        <li>Acknowledging receipt within <strong>2 business days</strong>.</li>
        <li>Keeping you informed as we investigate.</li>
        <li>Not pursuing legal action for good-faith research that follows this policy.</li>
    </ul>
    <p>
        Please do not publicly disclose the issue until we've had a chance to remediate (typically 90 days).
    </p>

    <h2>Status &amp; incidents</h2>
    <p>
        In the event of a material security incident affecting your data, we will notify affected users
        without delay and report it to the Data Protection Board as the <strong>Digital Personal Data
        Protection Act, 2023</strong> and its rules require. Where applicable,
        we also follow CERT-In's <strong>6-hour reporting</strong> directive (Direction 20(3)(a)/2022) for
        in-scope cyber incidents.
    </p>
</x-layouts.marketing>
