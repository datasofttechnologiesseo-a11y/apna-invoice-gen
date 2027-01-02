@php
    $effective = '1 January 2027';
    // "3, 6 or 12": every length that can be refunded.
    $long = collect(config('billing.months'))->filter(fn ($m) => $m >= config('billing.refund_from_months'))->join(', ', ' or ');
@endphp
<x-layouts.marketing
    title="Subscription refund policy"
    eyebrow="Legal"
    lead="Which subscriptions can be refunded, and how to ask."
    description="Refund policy for Apna Invoice. Which subscriptions can be refunded, until when, and how to ask for it."
    keywords="Apna Invoice refund policy, SaaS refund India, subscription refund, GST credit note, Datasoft Technologies billing"
    type="article"
    :legal="true">

    <p class="text-sm text-gray-500">Effective: {{ $effective }}</p>

    <h2>Before you pay</h2>
    <p>
        Your first {{ config('billing.included_invoices') }} invoices and {{ config('billing.included_quotations') }} quotations come with your account, with every feature open, and nothing is charged for them. Use them to see
        whether Apna Invoice suits your business.
    </p>

    <h2>How the subscription works</h2>
    <p>
        The subscription is ₹{{ config('billing.price') }} a month including GST, paid in advance {{ config('billing.pay_by') }} for the number of months you choose. It does not renew by itself and no
        money is taken automatically, so there is nothing to cancel: if you do not pay again, it ends on the date shown
        under Subscription.
    </p>
    <h2>1 month subscription</h2>
    <p>
        A subscription bought for 1 month is not refundable. You can issue invoices and make quotations until the month ends, and
        your data stays open after that.
    </p>

    <h2>{{ $long }} month subscriptions</h2>
    <p>
        If you paid for {{ $long }} months at once, you can ask for your money back
        <strong>within {{ config('billing.refund_days') }} days of paying</strong>. Email
        <a href="mailto:{{ config('billing.email') }}">{{ config('billing.email') }}</a> in that time and we return the full amount, and the subscription ends.
        After {{ config('billing.refund_days') }} days there is no refund, and the subscription runs to the end of the period you paid for.
    </p>

    <h2>If you were charged by mistake</h2>
    <p>
        If the same payment was made twice, or we charged a wrong amount, the extra money is returned in full, whatever the
        length of the subscription. Write to us within 60 days of the payment.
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
        Approved refunds are sent within 7 business days to the UPI ID, card or bank account you paid from. Your bank may take a
        few more days to show the credit.
    </p>

    <h2>How to request</h2>
    <p>
        Email <a href="mailto:{{ config('contacts.email') }}">{{ config('contacts.email') }}</a> from the email on your
        account, with the payment ID or UPI reference number of the payment and a brief reason. We reply within one business day.
    </p>
</x-layouts.marketing>
