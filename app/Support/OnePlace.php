<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One login works on one computer and one phone at a time.
 *
 * Signing in gives the browser a key, kept in its session and in a cookie, and
 * writes the same key on the user. The newest sign-in holds the place: a
 * browser whose key no longer matches is signed out on its next page
 * (App\Http\Middleware\OnePlaceAtATime). The phone app and a phone's browser
 * share the one phone place; the app is signed out by removing its token.
 */
final class OnePlace
{
    public const COOKIE = 'signed_in_here';

    private const COLUMN = ['computer' => 'computer_key', 'phone' => 'phone_key'];

    public static function message(string $slot): string
    {
        return "Your account was opened on another {$slot}, so you were signed out here. One login works on one computer and one phone at a time.";
    }

    /** Any web sign-in: the form, Google or a new account. */
    public static function signedIn(Login $event): void
    {
        $request = request();
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $request->hasSession() || self::isSupport($request)) {
            return;
        }
        // "Remember me" opening an old browser again is not a new sign-in: the
        // middleware checks the key it still holds.
        if (Auth::guard('web')->viaRemember()) {
            return;
        }
        self::take($request, $event->user, self::slot($request));
    }

    /** Logging out leaves the place empty. */
    public static function signedOut(Logout $event): void
    {
        $request = request();
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $request->hasSession() || self::isSupport($request)) {
            return;
        }
        [$slot, $key] = $request->session()->get(self::sessionKey($event->user)) ?? [null, null];
        if ($slot && $key && $event->user->{self::COLUMN[$slot]} === $key) {
            self::write($event->user, $slot, null);
        }
    }

    /** A sign-in in the phone app: other phones, app or browser, are signed out. */
    public static function phoneApp(User $user, int|string $tokenId): void
    {
        if (self::ready($user)) {
            $user->tokens()->whereKeyNot($tokenId)->delete();
            self::write($user, 'phone', 'app:' . $tokenId);
        }
    }

    /** The place this browser has lost ("computer" or "phone"), or null when it may go on. */
    public static function lost(Request $request, User $user): ?string
    {
        if (self::isSupport($request) || ! self::ready($user)) {
            return null;
        }
        $mine = $request->session()->get(self::sessionKey($user));
        if (! is_array($mine)) {
            $parts = explode('|', (string) $request->cookie(self::COOKIE));
            $mine = count($parts) === 3 && $parts[0] === (string) $user->getKey() && isset(self::COLUMN[$parts[1]])
                ? [$parts[1], $parts[2]] : [self::slot($request), null];
        }
        [$slot, $key] = $mine;
        $holder = $user->{self::COLUMN[$slot]};

        // Signed in from before this rule: the first one seen takes the place.
        if ($holder === null) {
            self::take($request, $user, $slot);

            return null;
        }
        if ($key === null || ! hash_equals((string) $holder, (string) $key)) {
            return $slot;
        }
        $request->session()->put(self::sessionKey($user), [$slot, $key]);

        return null;
    }

    /** Is this the browser that holds one of the account's places now? */
    public static function holds(Request $request, User $user): bool
    {
        $parts = explode('|', (string) $request->cookie(self::COOKIE));
        if (count($parts) !== 3 || $parts[0] !== (string) $user->getKey() || ! isset(self::COLUMN[$parts[1]])) {
            return false;
        }
        $holder = $user->{self::COLUMN[$parts[1]]};

        return $holder !== null && hash_equals((string) $holder, $parts[2]);
    }

    private static function take(Request $request, User $user, string $slot): void
    {
        if (! self::ready($user)) {
            return;
        }
        $key = Str::random(32);
        self::write($user, $slot, $key);
        if ($slot === 'phone') {
            $user->tokens()->delete();
        }
        $request->session()->forget('place_lost');
        $request->session()->put(self::sessionKey($user), [$slot, $key]);
        Cookie::queue(Cookie::make(self::COOKIE, $user->getKey() . '|' . $slot . '|' . $key, 60 * 24 * 400, httpOnly: true));
    }

    private static function write(User $user, string $slot, ?string $key): void
    {
        // Straight to the row: signing in is not an edit of the account.
        DB::table('users')->where('id', $user->getKey())->update([self::COLUMN[$slot] => $key]);
        $user->setAttribute(self::COLUMN[$slot], $key)->syncOriginalAttribute(self::COLUMN[$slot]);
    }

    /**
     * False while a deploy has the new code but not yet the new columns, and
     * for an account created in this very request: its next page takes the place.
     */
    private static function ready(User $user): bool
    {
        return array_key_exists('computer_key', $user->getAttributes());
    }

    private static function sessionKey(User $user): string
    {
        return 'place.' . $user->getKey();
    }

    /** An administrator looking at an account for support holds no place in it. */
    private static function isSupport(Request $request): bool
    {
        return $request->session()->has('impersonator_id');
    }

    private static function slot(Request $request): string
    {
        return preg_match('/Android|iPhone|iPad|iPod|Mobile/i', (string) $request->userAgent()) ? 'phone' : 'computer';
    }
}
