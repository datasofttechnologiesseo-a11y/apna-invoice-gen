<?php

namespace App\Services\Registration;

use App\Models\Referral;
use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates a user account from a pending-registration payload (the session
 * blob built during sign-up). Shared by the OTP verification step and the
 * instant Google sign-up path so both produce identical accounts: consents
 * recorded, referral linked, welcome email queued, user logged in.
 */
class AccountCreator
{
    public const UNKNOWN_CODE = 'We do not know this referral code. Check it with your friend, or leave it empty.';

    /** A wrong code is said at once: ignored, the friend who gave it would never be counted. */
    public static function codeRules(): array
    {
        return ['nullable', 'string', 'max:32', \Illuminate\Validation\Rule::exists('users', 'referral_code')];
    }

    /**
     * @param array $reg  The pending_registration session payload.
     * @param array $verified  Which contact points were verified at sign-up,
     *                         e.g. ['email' => true, 'phone' => false].
     */
    public function create(array $reg, Request $request, array $verified = []): User
    {
        $referrer = ($reg['referral_code'] ?? '') !== ''
            ? User::where('referral_code', $reg['referral_code'])->first()
            : null;

        $user = DB::transaction(function () use ($reg, $referrer, $request, $verified) {
            $user = User::create([
                'name' => $reg['name'],
                'email' => $reg['email'],
                'phone' => $reg['phone'] ?? null,
                // OAuth (Google) accounts have no password.
                // The web sign-up stashes it already hashed; hash anything else.
                'password' => isset($reg['password']) && $reg['password'] !== null
                    ? (Hash::isHashed($reg['password']) ? $reg['password'] : Hash::make($reg['password']))
                    : null,
            ]);

            $forced = [];
            if (! empty($verified['phone']) && ! empty($reg['phone'])) {
                $forced['phone_verified_at'] = now();
            }
            // Google-verified email, or the OTP was delivered to the email.
            if (! empty($reg['email_verified']) || ! empty($verified['email'])) {
                $forced['email_verified_at'] = now();
            }
            if (! empty($reg['google_id'])) {
                $forced['google_id'] = $reg['google_id'];
                $forced['avatar'] = $reg['avatar'] ?? null;
            }
            // The ad click / UTM tags the visitor arrived with (CaptureAttribution).
            if (is_array($attribution = $request->session()->get('attribution'))) {
                $forced['signup_attribution'] = $attribution;
            }
            if ($forced !== []) {
                $user->forceFill($forced)->save();
            }

            UserConsent::record($user->id, 'terms', true, 'signup', $request);
            UserConsent::record($user->id, 'privacy', true, 'signup', $request);
            UserConsent::record($user->id, 'marketing', (bool) ($reg['marketing_opt_in'] ?? false), 'signup', $request);
            UserConsent::record($user->id, 'marketing_whatsapp', (bool) ($reg['whatsapp_opt_in'] ?? false), 'signup', $request);

            if ($referrer) {
                self::recordReferral($user, $referrer, $reg['referral_code']);
            }

            return $user;
        });

        $request->session()->forget('pending_registration');
        session()->forget('referral_code');

        event(new Registered($user));
        \App\Support\JustSignedUp::remember($request, $user);
        Auth::login($user);

        // The first page after sign-up reports the sign-up to GA4 and Google
        // Ads (partials/google-analytics pulls this). Put, not flashed: the
        // first redirect after sign-up may not render a page.
        $request->session()->put('analytics_signup', ! empty($reg['google_id']) ? 'google' : 'email');
        $request->session()->forget('attribution');

        // Kick off the activation sequence with a welcome email. Failures here
        // must never block sign-up, so OnboardingMailer swallows its own errors.
        app(\App\Services\Onboarding\OnboardingMailer::class)->send($user, 'welcome');

        return $user;
    }

    /**
     * Link a new account to the person who referred it (web, Google and app
     * sign-ups). Nobody can refer themselves; the reward is decided later,
     * when the friend issues their first invoice (ReferralRewards).
     */
    public static function recordReferral(User $user, ?User $referrer, ?string $code): void
    {
        if (! $referrer || $referrer->id === $user->id || $user->referred_by_user_id) {
            return;
        }
        $user->forceFill(['referred_by_user_id' => $referrer->id])->save();
        Referral::create([
            'referrer_user_id' => $referrer->id,
            'referee_user_id' => $user->id,
            'referral_code' => $code,
            'reward_status' => 'pending',
            'signed_up_at' => now(),
        ]);
    }
}
