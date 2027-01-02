<?php

/*
|--------------------------------------------------------------------------
| The subscription, monthly or yearly
|--------------------------------------------------------------------------
| Registered up to 31 December 2026: as many invoices and quotations as they
| like until 31 March 2027, and a subscription from 1 April 2027.
| Registered from 1 January 2027: 20 invoices and 20 quotations are included,
| with every feature, and a subscription is needed after those.
| Nothing else is ever locked: drafts, old invoices, PDFs, returns, reports
| and downloads stay open.
|
| Paid on the page through Razorpay, which starts the subscription by itself,
| or, without Razorpay keys, by UPI to BILLING_UPI_ID and checked by hand.
| Until one of the two is set there is no way to pay, so nobody is asked to
| and no limit applies (see App\Services\PlanService).
*/

$razorpayKey = trim((string) env('RAZORPAY_KEY_ID', ''));
$razorpaySecret = trim((string) env('RAZORPAY_KEY_SECRET', ''));

$price = (int) env('BILLING_PRICE', 199);
$yearlyPrice = (int) env('BILLING_YEARLY_PRICE', 1999);

return [
    'razorpay_key' => $razorpayKey,
    'razorpay_secret' => $razorpaySecret,
    'razorpay_webhook_secret' => trim((string) env('RAZORPAY_WEBHOOK_SECRET', '')),
    'razorpay_url' => env('RAZORPAY_URL', 'https://api.razorpay.com/v1'),
    // How the public pages and emails say it is paid.
    'pay_by' => $razorpayKey !== '' && $razorpaySecret !== '' ? 'by UPI, card or net banking' : 'by UPI',

    // GST included. The price pages say so.
    'price' => $price,
    'included_invoices' => (int) env('BILLING_INCLUDED_INVOICES', 20),
    // Counted on their own. Proforma invoices and delivery challans are not counted.
    'included_quotations' => (int) env('BILLING_INCLUDED_QUOTATIONS', 20),
    'yearly_price' => $yearlyPrice,
    // Monthly and yearly.
    'months' => [1, 12],
    // The same price in words, for pages, emails and the handbook.
    'yearly_text' => 'The yearly plan is ₹' . number_format($yearlyPrice) . ' and saves ₹' . number_format($price * 12 - $yearlyPrice) . '.',

    // The refund policy: 1 month is not refunded; a year is, in full,
    // when asked for within so many days of paying.
    // 3, as 3 and 6 months were sold until January 2027.
    'refund_from_months' => 3,
    'refund_days' => 7,

    // Refer a friend: every so many friends who have issued a first invoice
    // give one month of the plan.
    'referral_friends' => 10,

    'payee' => env('BILLING_PAYEE', 'Datasoft Technologies'),
    'upi_id' => trim((string) env('BILLING_UPI_ID', '')),

    // On the GST invoice for a subscription payment. They belong in .env, not
    // here. Without a GSTIN a plain payment receipt is given instead.
    'gstin' => strtoupper(trim((string) env('BILLING_GSTIN', ''))),
    'address' => trim((string) env('BILLING_ADDRESS', '')),
    'gst_rate' => 18, // included in the price
    'sac' => (string) env('BILLING_SAC', '997331'), // right to use computer software

    'email' => (require __DIR__ . '/contacts.php')['email'],

    // Accounts registered before this day (midnight, Indian time) need no plan
    // up to and including 'early_until', the end of the financial year:
    // section 6 of the terms.
    'early_before' => '2027-01-01',
    'early_until' => '2027-03-31',
    // They are reminded on screen this many days before it ends.
    'notice_days' => 30,
    // The renewal reminder shows, and is emailed, this many days before the end.
    'remind_days' => 5,
    // Emails go out this many days before the end, and once the day after it.
    'email_days' => [5, 1],
];
