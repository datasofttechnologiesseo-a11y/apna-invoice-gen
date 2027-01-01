<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * The code of a sign-up sent twice. The first one makes the account and gives
 * the visitor a new session, but on a slow connection the browser may drop that
 * answer and send the form again from the old one. For a few minutes the old
 * session is known, so the repeat goes on instead of "Start again".
 */
final class JustSignedUp
{
    private const MINUTES = 10;

    /** Called before the new account is logged in, while the session is still the old one. */
    public static function remember(Request $request, User $user): void
    {
        $code = $request->input('code');
        Cache::put(self::key($request), [
            'user' => $user->id,
            'code' => is_string($code) ? self::hash($code) : null,
        ], now()->addMinutes(self::MINUTES));
    }

    /** Logs the repeat in. It needs the same code: the session alone is not enough. One wrong code ends it. */
    public static function claim(Request $request): ?User
    {
        $made = Cache::get(self::key($request));
        $code = $request->input('code');
        if (! $made || ! $made['code'] || ! is_string($code)) {
            return null;
        }
        if (! hash_equals($made['code'], self::hash($code))) {
            Cache::forget(self::key($request));

            return null;
        }
        if (! $user = User::find($made['user'])) {
            return null;
        }
        $request->session()->forget('pending_registration');
        Auth::login($user);
        // The page that would have reported the sign-up was never shown.
        $request->session()->put('analytics_signup', 'email');

        return $user;
    }

    /** This browser has made its account, though it never heard so. */
    public static function done(Request $request): bool
    {
        return Cache::has(self::key($request));
    }

    private static function key(Request $request): string
    {
        return 'signed-up:' . hash('sha256', $request->session()->getId());
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
