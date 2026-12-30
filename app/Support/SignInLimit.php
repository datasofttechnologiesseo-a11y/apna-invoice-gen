<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Wrong passwords, counted the same way for the website and the phone app:
 * 5 a minute for one account from one address, and 30 in 15 minutes for one
 * account from everywhere together, so that trying passwords from many
 * addresses does not get past the first limit.
 *
 * The second limit must not let a stranger keep the owner out: a browser that
 * already holds the account's place is let through it, and setting a new
 * password clears it.
 */
final class SignInLimit
{
    private const PER_ADDRESS = 5;

    private const PER_ACCOUNT = 30;

    private const ACCOUNT_SECONDS = 900;

    /** @throws ValidationException */
    public static function check(Request $request, string $email): void
    {
        $keys = [self::addressKey($request, $email) => self::PER_ADDRESS];
        if (! self::known($request, $email)) {
            $keys[self::accountKey($email)] = self::PER_ACCOUNT;
        }
        foreach ($keys as $key => $most) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                $seconds = RateLimiter::availableIn($key);
                throw ValidationException::withMessages([
                    'email' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
                ]);
            }
        }
    }

    public static function wrong(Request $request, string $email): void
    {
        RateLimiter::hit(self::addressKey($request, $email));
        RateLimiter::hit(self::accountKey($email), self::ACCOUNT_SECONDS);
    }

    public static function right(Request $request, string $email): void
    {
        RateLimiter::clear(self::addressKey($request, $email));
        RateLimiter::clear(self::accountKey($email));
    }

    public static function newPassword(string $email): void
    {
        RateLimiter::clear(self::accountKey($email));
    }

    private static function known(Request $request, string $email): bool
    {
        if (! $request->hasSession() || ! $request->hasCookie(OnePlace::COOKIE)) {
            return false;
        }
        $user = User::where('email', $email)->first();

        return $user !== null && OnePlace::holds($request, $user);
    }

    private static function addressKey(Request $request, string $email): string
    {
        return Str::transliterate(Str::lower($email) . '|' . $request->ip());
    }

    private static function accountKey(string $email): string
    {
        return 'sign-in:' . sha1(Str::lower(trim($email)));
    }
}
