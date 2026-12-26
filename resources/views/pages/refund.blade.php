@php $effective = '25 December 2026'; @endphp
<x-layouts.marketing
    title="Refund policy for the monthly plan"
    eyebrow="Legal"
    lead="How stopping the plan and getting money back works."
    description="Refund policy for Apna Invoice. How to stop the monthly plan, when a payment is returned, and how to ask for it."
    keywords="Apna Invoice refund policy, SaaS refund India, invoice software money-back, GST credit note, Datasoft Technologies billing"
    type="article"
    :legal="true">

    <p class="text-sm text-gray-500">Effective: {{ $effective }}</p>

    <h2>Before you pay</h2>
    <p>
        Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations come with your account and nothing is charged for them. Use them to see
        whether Apna Invoice suits your business.
    </p>

    <h2>The monthly plan</h2>
    <p>
        The plan is ₹{{ config('billing.price') }} a month including GST, paid in advance by UPI for the number of months you choose. It does not renew by itself and no
        money is taken automatically, so there is nothing to cancel: if you do not pay again, it ends on the date shown
        under Plan and billing.
    </p>
    <p>
        We do not return part of a month that has begun. You can issue invoices and make quotations until the period you paid for ends, and
        your data stays open after that.
    </p>

    <h2>If you paid for 12 months</h2>
    <p>
        You can change your mind within <strong>14 days of your first 12 month payment</strong>. Email
        <a href="mailto:{{ config('billing.email') }}">{{ config('billing.email') }}</a> and we return it in full.
    </p>

    <h2>Duplicate or erroneous charges</h2>
    <p>
        Accidental duplicate charges and demonstrable billing errors are refunded in full. Write to us within
        60 days of the payment.
    </p>

    <h2>GST</h2>
    <p>
        Your refund includes the GST you paid on it. A
        <strong>GST credit note will be issued under Section&nbsp;34(1) of the CGST Act, 2017</strong>,
        and reported in the relevant month's GSTR-1. The credit note will reference the original tax
        invoice number and quote the reason for the refund.
    </p>

    <h2>Processing time</h2>
    <p>
        Approved refunds are sent within 7 business days to the UPI ID or bank account you paid from. Your bank may take a
        few more days to show the credit.
    </p>

    <h2>How to request</h2>
    <p>
        Email <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a> from the email on your
        account, with the UPI reference number of the payment and a brief reason. We reply within one business day.
    </p>
</x-layouts.marketing>
