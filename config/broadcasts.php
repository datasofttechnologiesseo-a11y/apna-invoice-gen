<?php

// Messages the admin sends to users (Admin, Messages). Emails go out a few at
// a time so that codes and invoices are not held up, and the mail provider
// does not take us for spam. Keep per_day below the provider's own limit.
return [
    'per_minute' => max(1, (int) env('MESSAGES_PER_MINUTE', 20)),
    'per_day' => max(1, (int) env('MESSAGES_PER_DAY', 500)),
];
