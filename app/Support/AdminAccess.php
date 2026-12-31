<?php

namespace App\Support;

use App\Mail\AdminCodeMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The second step in front of /admin: a code sent to the admin's own email.
 *
 * What is open, and the code itself (only its hash), sit in this browser's
 * session. Wrong tries and emails sent are counted per person, so starting a
 * new session does not give more tries.
 */
final class AdminAccess
{
    private const OPEN = 'admin_access';

    private const CODE = 'admin_code';

    public const TRIES = 5;

    private const TRY_WINDOW = 900;

    private const EMAILS_AN_HOUR = 6;

    public const RESEND_AFTER = 60;

    public static function isOpen(Request $request): bool
    {
        if (! config('admin.email_code')) {
            return true;
        }
        $open = $request->session()->get(self::OPEN);

        return is_array($open)
            && $open['user'] === $request->user()?->getKey()
            && $open['since'] > now()->subHours((int) config('admin.hours'))->timestamp
            && $open['seen'] > now()->subMinutes((int) config('admin.idle_minutes'))->timestamp;
    }

    /** Still in use: the idle time starts again. */
    public static function seen(Request $request): void
    {
        if ($request->session()->has(self::OPEN)) {
            $request->session()->put(self::OPEN . '.seen', now()->timestamp);
        }
    }

    public static function lock(Request $request): void
    {
        $request->session()->forget([self::OPEN, self::CODE]);
    }

    public static function codeWaiting(Request $request): bool
    {
        $code = $request->session()->get(self::CODE);

        return is_array($code) && $code['user'] === $request->user()->getKey() && $code['until'] > now()->timestamp;
    }

    /** Seconds until another code may be asked for. */
    public static function resendIn(Request $request): int
    {
        return max(0, (int) $request->session()->get(self::CODE . '.sent', 0) + self::RESEND_AFTER - now()->timestamp);
    }

    /**
     * Emails a new code. Null when it went out, else why it did not.
     */
    public static function send(Request $request): ?string
    {
        $user = $request->user();
        if (self::tooManyTries($user)) {
            return self::waitMessage($user);
        }
        $key = 'admin-code-mail:' . $user->getKey();
        if (RateLimiter::tooManyAttempts($key, self::EMAILS_AN_HOUR)) {
            return 'Too many codes were asked for. Try again in ' . max(1, (int) ceil(RateLimiter::availableIn($key) / 60)) . ' minutes.';
        }
        RateLimiter::hit($key, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            Mail::to($user->email)->send(new AdminCodeMail($code, (string) $request->ip()));
        } catch (\Throwable $e) {
            Log::error('Admin code email failed', ['error' => $e->getMessage()]);

            return 'The code could not be emailed. Try again in a minute.';
        }
        $request->session()->put(self::CODE, [
            'user' => $user->getKey(), 'hash' => self::hash($code), 'sent' => now()->timestamp,
            'until' => now()->addMinutes((int) config('otp.ttl_minutes', 10))->timestamp,
        ]);
        // On the developer's own computer only, where no email goes out.
        if (config('otp.expose_in_dev') && ! app()->isProduction() && ThisComputer::serves(config('app.url'))) {
            $request->session()->flash('admin_dev_code', $code);
        }

        return null;
    }

    /** Opens the panel. Null when the code was right, else what to tell them. */
    public static function confirm(Request $request, string $code): ?string
    {
        $user = $request->user();
        if (self::tooManyTries($user)) {
            return self::waitMessage($user);
        }
        if (! self::codeWaiting($request)) {
            return 'That code has expired. Ask for a new one.';
        }
        if (! hash_equals($request->session()->get(self::CODE . '.hash'), self::hash($code))) {
            RateLimiter::hit(self::tryKey($user), self::TRY_WINDOW);
            if (self::tooManyTries($user)) {
                $request->session()->forget(self::CODE);

                return self::waitMessage($user);
            }

            return 'That code is not right. Check the latest email from us.';
        }
        RateLimiter::clear(self::tryKey($user));
        $request->session()->forget(self::CODE);
        $request->session()->regenerate();
        $request->session()->put(self::OPEN, ['user' => $user->getKey(), 'since' => now()->timestamp, 'seen' => now()->timestamp]);

        return null;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private static function tryKey(User $user): string
    {
        return 'admin-code-try:' . $user->getKey();
    }

    private static function tooManyTries(User $user): bool
    {
        return RateLimiter::tooManyAttempts(self::tryKey($user), self::TRIES);
    }

    private static function waitMessage(User $user): string
    {
        return 'Too many wrong codes. Try again in ' . max(1, (int) ceil(RateLimiter::availableIn(self::tryKey($user)) / 60)) . ' minutes.';
    }
}
