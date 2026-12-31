<?php

/*
|--------------------------------------------------------------------------
| The monthly plan
|--------------------------------------------------------------------------
| Registered up to 31 December 2026: as many invoices and quotations as they
| like until 31 March 2027, and a subscription from 1 April 2027.
| Registered from 1 January 2027: a few invoices and quotations are included,
| and a subscription is needed after those.
| Nothing else is ever locked: drafts, old invoices, PDFs, returns, reports
| and downloads stay open.
|
| Paid by UPI. Until BILLING_UPI_ID is set there is no way to pay, so nobody
| is asked to and no limit applies (see App\Services\PlanService).
*/

return [
    // GST included. The price pages say so.
    'price' => (int) env('BILLING_PRICE', 199),
    'included_invoices' => (int) env('BILLING_INCLUDED_INVOICES', 5),
    // Counted on their own. Proforma invoices and delivery challans are not counted.
    'included_quotations' => (int) env('BILLING_INCLUDED_QUOTATIONS', 5),
    // Months that can be paid for at once, all at the monthly price.
    'months' => [1, 3, 6, 12],

    // The refund policy: 1 month is not refunded; longer periods are, in full,
    // when asked for within so many days of paying.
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
