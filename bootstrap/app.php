<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'super-admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'admin-code' => \App\Http\Middleware\ConfirmAdmin::class,
            'team' => \App\Http\Middleware\ActAsTeamMember::class,
            'once' => \App\Http\Middleware\ReplayRepeatedRequest::class,
        ]);

        // Reverse-proxy headers (X-Forwarded-Proto / -For / -Host) are believed
        // only from the proxies in config/trustedproxy.php (TRUSTED_PROXIES in
        // .env; this machine by default). Believing them from everyone let a
        // visitor change X-Forwarded-For and never reach the login limit.

        // Check a public link's signature before looking up the invoice or
        // quotation it names: otherwise an unsigned request for a number that
        // does not exist got a 404 and one that does a 403, which let anyone
        // probe which ids exist.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \Illuminate\Routing\Middleware\ValidateSignature::class,
        );

        // A filter sent as a list (?search[]=x) is dropped before anything
        // reads it, instead of reaching string-typed code and answering 500.
        // First in both groups, so even the signature check sees clean input.
        $middleware->web(prepend: [\App\Http\Middleware\DropListQueryParameters::class]);
        $middleware->api(prepend: [\App\Http\Middleware\DropListQueryParameters::class]);

        // Security response headers on every HTML document.
        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeaders::class,
            // www to the main address, for visitors on public pages only.
            \App\Http\Middleware\CanonicalHost::class,
            // Remembers the ad click / UTM tags a visitor arrived with, for sign-up attribution.
            \App\Http\Middleware\CaptureAttribution::class,
            // No-op unless APP_ENV=local and LOCAL_AUTO_LOGIN=true.
            \App\Http\Middleware\LocalAutoLogin::class,
            // One computer and one phone per login. Before the line below, which
            // swaps a team member for the owner.
            \App\Http\Middleware\OnePlaceAtATime::class,
            // Team members work in the owner's business under their role.
            \App\Http\Middleware\ActAsTeamMember::class,
            // Copies for reading and entries sent later, without internet.
            \App\Http\Middleware\OfflineWork::class,
        ]);
        // ...and it has to sign in before the auth check runs, which Laravel
        // otherwise hoists ahead of anything not on its priority list.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\LocalAutoLogin::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The password of a locked bank statement never goes into the session.
        $exceptions->dontFlash(['statement_password']);
        // A sign-up or login page left open too long comes back filled in, to
        // be sent again, instead of a dead end that says "Session expired".
        $exceptions->render(fn (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request)
            => $e->getStatusCode() === 419 ? \App\Support\StaleForm::back($request) : null);
    })->create();
