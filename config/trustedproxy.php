<?php

/*
 * Which machines may tell the app the visitor's address and whether the visit
 * was over HTTPS (the X-Forwarded-* headers). Read by Laravel's TrustProxies.
 *
 * Only this machine by default, which is right for nginx on the same server.
 * Trusting everyone let a visitor send a made-up X-Forwarded-For with each
 * request and never reach the login limit.
 *
 * Behind Cloudflare or a load balancer, list its addresses or ranges in
 * TRUSTED_PROXIES, separated by commas. "*" trusts whoever connects, so use it
 * only when nothing but the proxy can reach the server.
 */
return [
    'proxies' => env('TRUSTED_PROXIES') ?: '127.0.0.1,::1',
];
