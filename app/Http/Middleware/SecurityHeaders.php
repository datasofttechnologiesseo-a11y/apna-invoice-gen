<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Response security headers.
 *
 * Two things constrain what is achievable here and both are deliberate:
 *
 *  1. /gst-calculator/embed exists to be iframed by third-party sites, so it
 *     must NOT inherit the framing restriction the rest of the app gets.
 *  2. The app uses Alpine (which evaluates expressions, so it needs
 *     'unsafe-eval'), 18 inline <script> blocks and ~400 inline style
 *     attributes. A nonce-based CSP would need all of that refactored first.
 *
 * So the CSP here restricts ORIGINS - an injected <script src> pointing at an
 * attacker's domain is blocked - but it cannot stop inline execution. That is
 * a real reduction in blast radius, not full XSS protection, and it should not
 * be described as more than that.
 */
class SecurityHeaders
{
    /** Routes that third parties are meant to embed. */
    private const EMBEDDABLE = ['gst-calculator/embed'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // On everything, downloads included: a browser must not guess that a
        // file is something other than what it is sent as. And no visitor
        // needs to know which PHP version answers.
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        // The rest only on real documents. Leaving JSON, PDFs and file downloads
        // alone keeps Content-Disposition and streaming behaviour intact.
        $type = (string) $response->headers->get('Content-Type');
        if ($type !== '' && ! str_contains($type, 'text/html')) {
            return $response;
        }

        $embeddable = in_array(trim($request->path(), '/'), self::EMBEDDABLE, true);

        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // The microphone is for "Speak the bill" only: this site's own pages,
        // for a signed-in user. Everywhere else, and for every embedded
        // frame, it stays off.
        $microphone = $request->user() ? 'microphone=(self)' : 'microphone=()';
        $response->headers->set(
            'Permissions-Policy',
            "camera=(), {$microphone}, geolocation=(), payment=(), usb=(), interest-cohort=()"
        );

        if (! $embeddable) {
            // X-Frame-Options for older browsers; frame-ancestors below is the
            // one modern browsers actually honour.
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            // A page that opened this one cannot reach into its window; windows
            // opened from here (WhatsApp, Google sign-in) go on working.
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        }

        // HSTS only in production and only over a real TLS connection. Sending
        // it over plain HTTP is ignored anyway, and sending it from a local or
        // staging HTTPS server would pin the developer's browser to that host.
        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        $csp = [
            "default-src 'self'",
            // 'unsafe-eval' is Alpine; 'unsafe-inline' is the inline blocks.
            // Google Ads scripts per Google's CSP guide for the Google tag.
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.googletagmanager.com https://www.googleadservices.com https://www.google.com https://googleads.g.doubleclick.net https://challenges.cloudflare.com",
            // Fonts are served from the site itself (resources/css/fonts.css).
            "style-src 'self' 'unsafe-inline'",
            "font-src 'self' data:",
            // Customers upload their own logo and signature, and invoices embed
            // them as data URIs for the PDF renderer.
            "img-src 'self' data: blob: https:",
            // Google's documented GA4 set: hits go to region-specific hosts
            // on both analytics domains, and gtag.js calls back to GTM.
            // Plus Google Ads: conversion and remarketing calls (and the
            // td.doubleclick.net frame gtag adds for Ads).
            // Visitors in India are also sent to the google.co.in host.
            "connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com https://www.google.com https://google.com https://www.google.co.in https://www.googleadservices.com https://googleads.g.doubleclick.net https://*.doubleclick.net https://pagead2.googlesyndication.com",
            // youtube-nocookie: the tutorial on "How to use", after a tap on play.
            "frame-src https://www.youtube-nocookie.com https://challenges.cloudflare.com https://td.doubleclick.net https://bid.g.doubleclick.net https://www.googletagmanager.com",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            $embeddable ? 'frame-ancestors *' : "frame-ancestors 'self'",
        ];

        // The Razorpay window, on the page where the subscription is paid and nowhere else.
        if ($request->routeIs('plan.index') && \App\Services\Razorpay::ready()) {
            $extra = ['script-src' => 'https://checkout.razorpay.com https://cdn.razorpay.com', 'connect-src' => 'https://api.razorpay.com https://*.razorpay.com',
                'frame-src' => 'https://api.razorpay.com https://checkout.razorpay.com', 'form-action' => 'https://api.razorpay.com'];
            $csp = array_map(fn ($rule) => $rule . (($add = $extra[strtok($rule, ' ')] ?? null) ? ' ' . $add : ''), $csp);
            $response->headers->set('Permissions-Policy', str_replace('payment=()', 'payment=(self "https://api.razorpay.com" "https://checkout.razorpay.com")', (string) $response->headers->get('Permissions-Policy')));
        }

        $response->headers->set('Content-Security-Policy', implode('; ', $csp));

        return $response;
    }
}
