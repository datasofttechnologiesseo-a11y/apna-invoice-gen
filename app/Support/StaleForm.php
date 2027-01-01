<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A form for visitors whose key is out of date: the page was open for hours,
 * or brought back with the Back button. Nothing in it is acted on. The person
 * gets the same page with what they typed (never a password) and a fresh key.
 */
final class StaleForm
{
    /** Address => the field its message is shown under. */
    private const FORMS = [
        'register' => 'email', 'register/verify' => 'code', 'register/resend' => 'code', 'register/mobile' => 'phone',
        'login' => 'email', 'forgot-password' => 'email', 'reset-password' => 'email',
    ];

    /** Null for every other form: those keep the "Session expired" page. */
    public static function back(Request $request): ?RedirectResponse
    {
        if ($request->expectsJson() || ! $request->isMethod('POST')) {
            return null;
        }
        if ($request->is('logout')) {
            return $request->user() ? null : redirect()->route('login');
        }
        if (! $field = self::FORMS[$request->path()] ?? null) {
            return null;
        }
        // A second press of a form that already worked: they are signed in.
        if ($request->user()) {
            return redirect()->route('dashboard');
        }
        // The code sent twice: the first one made the account and changed the key.
        if ($request->is('register/verify') && JustSignedUp::claim($request)) {
            return redirect()->route('onboarding.index');
        }
        // The code screens have no address of their own to send to again.
        $form = match ($request->path()) {
            'register/verify', 'register/resend' => route('register.verify'),
            'register/mobile' => route('register.mobile'),
            default => url()->previous(route($request->is('login') ? 'login' : 'register')),
        };

        return redirect()->to($form)->withInput($request->except(['_token', 'code', 'cf-turnstile-response', 'password', 'password_confirmation']))
            ->withErrors([$field => 'This page was open for a long time, so nothing was sent. Check the details and press the button again.']);
    }
}
