<?php

namespace App\Http\Middleware;

use App\Support\OnePlace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs a browser out once the same login is used on another computer or phone. */
class OnePlaceAtATime
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? Auth::guard('web')->user() : null;
        if (! $user || ! ($slot = OnePlace::lost($request, $user))) {
            return $next($request);
        }

        // Not logout(): that also ends "Remember me" on the place in use now.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // A public page simply opens signed out.
        $private = collect($request->route()?->gatherMiddleware() ?? [])->contains(fn ($m) => $m === 'auth' || str_starts_with((string) $m, 'auth:'));
        if (! $private) {
            return $next($request);
        }
        // Told on the sign-in page, whichever request finds out first.
        $request->session()->put('place_lost', $slot);
        if ($request->expectsJson()) {
            return response()->json(['message' => OnePlace::message($slot)], 401);
        }
        // Back to the page they were on once they sign in again.
        if ($request->isMethod('GET') && ! $request->hasHeader('X-Offline-Ready')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('login');
    }
}
