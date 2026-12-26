<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * www.apnainvoice.com answers with the same pages as apnainvoice.com, which
 * splits what Google knows about the site between two addresses. Public pages
 * asked for on www go to the address in APP_URL instead.
 *
 * Deliberately narrow, so no customer is affected:
 *  - only the home page, the marketing pages and the blog;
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
            && ($request->path() === '/' || $request->routeIs('pages.*', 'blog.*'))
            && $request->user() === null) {
            $to = rtrim((string) config('app.url'), '/') . $request->getRequestUri();

            return redirect()->away($to, 301)->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
