<?php

/**
 * The one email address customers see: sign-up help, support, sales, billing,
 * refunds, privacy and the grievance officer. Every page, email and policy
 * reads it from here. Fixed on purpose, not read from .env, so an old entry
 * on a server cannot bring back a mailbox nobody opens.
 */
return [
    'email' => 'sales@datasofttechnologies.com',
];
