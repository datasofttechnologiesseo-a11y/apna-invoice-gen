<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * www.apnainvoice.com answers with the same pages as apnainvoice.com. A page
 * asked for on www goes to the address in APP_URL instead.
 *
 * Every page, sign-up and login above all: every form is sent to the address
 * in APP_URL (AppServiceProvider), and a visitor's session belongs to the
 * address the page was opened on. A form opened on www was always refused with
 * "Session expired", so nobody could register or log in there.
 *
 *  - never someone signed in on www (their session belongs to that host);
 *  - never a signed link: a shared invoice is signed together with its host.
 * The redirect is not kept by the browser, so a person who signs in on www
 * later is not sent away by an old copy of it.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $app = parse_url((string) config('app.url'));
        $host = $app['host'] ?? null;

        if ($host
            && ($request->isMethod('GET') || $request->isMethod('HEAD'))
            && $request->getHost() === 'www.' . $host
            && ! $request->has('signature')
            && $request->user() === null) {
            $to = rtrim((string) config('app.url'), '/') . $request->getRequestUri();

            return redirect()->away($to, 301)->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
