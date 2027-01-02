<?php

return [

    // Admin, Emails keeps its list for so many days. The privacy page says the same.
    'email_days' => 90,

    /*
    |--------------------------------------------------------------------------
    | Super-admin email allowlist
    |--------------------------------------------------------------------------
    |
    | Admin access is gated on BOTH the `is_super_admin` database flag AND
    | membership of this allowlist. This is defence in depth: if the flag is
    | ever flipped on some other account (by accident, a bad seeder, or an
    | attacker who reaches the DB), that account STILL cannot open /admin
    | unless its email is listed here.
    |
    | Set SUPER_ADMIN_EMAILS in the environment as a comma-separated list to
    | change who qualifies - no code deploy needed. Defaults to the single
    | authorised operator. An empty allowlist falls back to the flag alone
    | (used by the test suite; do NOT leave it empty in production).
    |
    */

    'super_admin_emails' => array_values(array_filter(array_map(
        fn ($email) => strtolower(trim($email)),
        explode(',', (string) env('SUPER_ADMIN_EMAILS', 'brijesh@datasofttechnologies.com'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Second step: a code by email
    |--------------------------------------------------------------------------
    |
    | A password alone does not open /admin. A 6-digit code goes to the
    | admin's own email, and the panel then stays open for 'hours' at most,
    | or until nobody has used it for 'idle_minutes'.
    |
    | If email ever stops working on the server, set ADMIN_EMAIL_CODE=false in
    | .env (and run config:clear) to get in, then switch it back on.
    |
    */

    'email_code' => (bool) env('ADMIN_EMAIL_CODE', true),
    'hours' => 12,
    'idle_minutes' => 60,

];
