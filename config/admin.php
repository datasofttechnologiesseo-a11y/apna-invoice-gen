<?php

$owner = 'brijesh@datasofttechnologies.com';
$admins = array_values(array_filter(array_map(
    fn ($email) => strtolower(trim($email)),
    explode(',', (string) env('SUPER_ADMIN_EMAILS', $owner))
)));
// Left empty by mistake: the owner only, never everyone marked as an admin.
if ($admins === [] && env('APP_ENV') !== 'testing') {
    $admins = [$owner];
}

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
    | authorised operator, also when it is set but empty. Only the test suite
    | runs without a list, on the flag alone.
    |
    */

    'super_admin_emails' => $admins,

    /*
    |--------------------------------------------------------------------------
    | A code by email as well, off unless switched on
    |--------------------------------------------------------------------------
    |
    | A signed-in admin opens /admin straight away (the owner's choice, January
    | 2027). With ADMIN_EMAIL_CODE=true in .env (and config:clear), a 6-digit
    | code goes to the admin's own email first, and the panel then stays open
    | for 'hours' at most, or until nobody has used it for 'idle_minutes'.
    |
    */

    'email_code' => (bool) env('ADMIN_EMAIL_CODE', false),
    'hours' => 12,
    'idle_minutes' => 60,

];
