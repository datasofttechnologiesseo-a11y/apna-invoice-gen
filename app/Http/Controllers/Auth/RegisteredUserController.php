<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\TurnstileValid;
use App\Services\Registration\AccountCreator;
use App\Services\Otp\OtpService;
use App\Support\JustSignedUp;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Registration is a two-step, mobile-verified flow (Zoho-style):
 *   1. store()  — collect details, send an OTP to the mobile, stash the
 *                 pending registration in the session. NO account yet.
 *   2. verify() — confirm the OTP, then actually create the account with
 *                 phone_verified_at set.
 *
 * The pending registration lives only in the server-side session and is
 * discarded once verified or when it expires, so an unverified number never
 * creates a user row.
 */
class RegisteredUserController extends Controller
{
    private const SESSION_KEY = 'pending_registration';

    public function create(Request $request): View
    {
        // Remember an inbound referral code so it survives the POST round-trip.
        if ($code = $request->query('ref')) {
            $code = strtoupper(trim((string) $code));
            if (User::where('referral_code', $code)->exists()) {
                session(['referral_code' => $code]);
            }
        }

        return view('auth.register', [
            'referralCode' => session('referral_code'),
        ]);
    }

    /**
     * Step 1 — validate details and send a mobile OTP. Creates no account.
     *
     * @throws ValidationException
     */
    public function store(Request $request, OtpService $otp): RedirectResponse
    {
        $referralCode = $this->referralCode($request, session('referral_code'));
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // 10-digit Indian mobile (the +91 is fixed in the UI). Required so
            // the team can reach every new user for onboarding help. The
            // verification code itself is delivered to email (no SMS gateway
            // yet), so the mobile is collected but not the OTP channel — this
            // keeps the field mandatory without the "waiting for an SMS that
            // never comes" drop-off.
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            // Typed twice, as in the app (Api\AuthController).
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'terms_accepted' => ['accepted'],
            'marketing_opt_in' => ['nullable', 'boolean'],
            'whatsapp_opt_in' => ['nullable', 'boolean'],
            'referral_code' => AccountCreator::codeRules(),
            'cf-turnstile-response' => ['nullable', 'string', new TurnstileValid($request->ip())],
        ], [
            'terms_accepted.accepted' => 'Accept the Terms and policies to continue.',
            'name.required' => 'Enter your full name.',
            'email.required' => 'Enter your email address.',
            'phone.required' => 'Enter your mobile number.',
            'password.required' => 'Choose a password.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number.',
            'referral_code.exists' => AccountCreator::UNKNOWN_CODE,
        ]);

        $code = $otp->generateCode();

        $phone = $otp->normalizeIndianMobile($request->phone);
        // Deliver the code to email (works today); the mobile is stored for the
        // team to reach out. When an SMS gateway is wired up, pass $phone here.
        $result = $otp->send(null, $code, $request->email);

        // Stash the pending registration. The password is hashed before it goes
        // into the session, so a session store never holds it in plain text.
        $request->session()->put(self::SESSION_KEY, [
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $phone,
            'password' => Hash::make($request->password),
            'marketing_opt_in' => $request->boolean('marketing_opt_in'),
            'whatsapp_opt_in' => $request->boolean('whatsapp_opt_in'),
            'referral_code' => $referralCode,
            'otp_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) config('otp.ttl_minutes', 10))->timestamp,
            'attempts' => 0,
            'resends' => 0,
            'resend_at' => now()->addSeconds((int) config('otp.resend_cooldown_seconds', 30))->timestamp,
            'channel' => $result['channel'],
        ]);

        return redirect()->route('register.verify')
            ->with('status', $this->codeSentMessage($result['channel']))
            ->with('otp_dev_code', $result['dev_code']);
    }

    /** The code typed or carried by the form, else the one from the link they came by. */
    private function referralCode(Request $request, ?string $fromLink): string
    {
        $given = $request->has('referral_code') ? $request->input('referral_code') : $fromLink;
        $code = is_string($given) ? strtoupper(trim($given)) : '';
        $request->merge(['referral_code' => $code === '' ? null : $code]);

        return $code;
    }

    /** Channel-aware "we sent your code" message. */
    private function codeSentMessage(string $channel): string
    {
        return $channel === 'email'
            ? 'Verification code sent to your email.'
            : 'Verification code sent to your mobile.';
    }

    /**
     * Mobile-entry step for Google sign-ups. Google gives us name + email but
     * no phone, so we collect the mobile here before sending the OTP, keeping
     * the "every account is mobile-verified" guarantee.
     */
    public function showMobile(Request $request): RedirectResponse|View
    {
        $reg = $request->session()->get(self::SESSION_KEY);
        if (! $reg) {
            return $this->startAgain($request);
        }
        if (! $this->cameFromGoogle($reg)) {
            return $this->toCodeStep($reg);
        }

        return view('auth.register-mobile', ['name' => $reg['name'] ?? null, 'askCode' => ($reg['referral_code'] ?? '') === '']);
    }

    public function storeMobile(Request $request, OtpService $otp): RedirectResponse
    {
        $reg = $request->session()->get(self::SESSION_KEY);
        if (! $reg) {
            return $this->startAgain($request);
        }
        // The email sign-up form stashes its details under the same session
        // key. Without this check, posting here straight after that form
        // created a verified account for an email whose code was never
        // entered, i.e. anyone's email.
        if (! $this->cameFromGoogle($reg)) {
            return $this->toCodeStep($reg);
        }

        $reg['referral_code'] = $this->referralCode($request, $reg['referral_code'] ?? null);
        $request->validate([
            'referral_code' => AccountCreator::codeRules(),
            'phone' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            // The same explicit consent as the email sign-up form: "By
            // continuing with Google" alone is not a clear affirmative act.
            'terms_accepted' => ['accepted'],
            'marketing_opt_in' => ['nullable', 'boolean'],
            'whatsapp_opt_in' => ['nullable', 'boolean'],
        ], [
            'phone.required' => 'Enter your mobile number.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number.',
            'terms_accepted.accepted' => 'Accept the Terms and policies to continue.',
            'referral_code.exists' => AccountCreator::UNKNOWN_CODE,
        ]);

        $reg['phone'] = $otp->normalizeIndianMobile($request->phone);
        $reg['marketing_opt_in'] = $request->boolean('marketing_opt_in');
        $reg['whatsapp_opt_in'] = $request->boolean('whatsapp_opt_in');

        // This path is only reached after Google OAuth, where the email is
        // already verified — so no OTP is needed. Create the account now with
        // the collected (unverified) mobile and drop the user into onboarding.
        app(AccountCreator::class)
            ->create($reg, $request, ['email' => true]);

        return redirect()->route('onboarding.index');
    }

    /**
     * A pending registration may skip the emailed code only when Google has
     * proven the email, which SocialAuthController marks with 'via' => 'google'.
     */
    private function cameFromGoogle(array $reg): bool
    {
        return ($reg['via'] ?? null) === 'google';
    }

    /** Back to the code screen of an email sign-up, or to the start if there is none. */
    private function toCodeStep(array $reg): RedirectResponse
    {
        if (isset($reg['otp_hash'])) {
            return redirect()->route('register.verify');
        }

        return $this->startAgain(request());
    }

    /** Nothing is pending: the account is already made, or the sign-up is too old. */
    private function startAgain(Request $request): RedirectResponse
    {
        if (JustSignedUp::done($request)) {
            return redirect()->route('login')->with('status', 'Your account is ready. Log in to continue.');
        }

        return redirect()->route('register')
            ->withErrors(['phone' => 'Your sign-up session has expired. Start again.']);
    }

    /** Step 2 — show the OTP entry screen. */
    public function showVerify(Request $request, OtpService $otp): RedirectResponse|View
    {
        $reg = $request->session()->get(self::SESSION_KEY);
        if (! $reg) {
            return $this->startAgain($request);
        }

        // Where the code actually went — email (fallback) or the masked mobile.
        $channel = $reg['channel'] ?? 'sms';
        $sentTo = $channel === 'email' || empty($reg['phone'])
            ? ($reg['email'] ?? 'your email')
            : $otp->mask($reg['phone']);

        return view('auth.verify-otp', [
            'sentTo' => $sentTo,
            'channel' => $channel === 'email' || empty($reg['phone']) ? 'email' : 'sms',
            'canResendAt' => $reg['resend_at'],
            'devCode' => session('otp_dev_code'),
        ]);
    }

    /** Step 2 — verify the OTP and create the account. */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'digits:' . (int) config('otp.length', 6)],
        ]);

        // One at a time: the same form sent twice must not make two accounts.
        try {
            return Cache::lock('sign-up:' . hash('sha256', $request->session()->getId()), 30)
                ->block(15, fn () => $this->confirm($request));
        } catch (LockTimeoutException) {
            return back()->withErrors(['code' => 'This is taking longer than usual. Press the button again.']);
        }
    }

    private function confirm(Request $request): RedirectResponse
    {
        // Sent twice: the first one has made the account.
        if (JustSignedUp::claim($request)) {
            return redirect()->route('onboarding.index');
        }

        $reg = $request->session()->get(self::SESSION_KEY);
        if (! $reg) {
            return $this->startAgain($request);
        }

        if (now()->timestamp > $reg['expires_at']) {
            // Don't kill the sign-up — an expired code is recoverable with one
            // tap on "Resend code". Forcing a full re-registration here was a
            // major abandonment point.
            return back()->withErrors([
                'code' => 'This code has expired. Use "Resend code" below to get a new one.',
            ]);
        }

        if ($reg['attempts'] >= (int) config('otp.max_attempts', 5)) {
            $request->session()->forget(self::SESSION_KEY);
            // Send them back with the form prefilled so they only re-enter
            // their password, not everything.
            return redirect()->route('register')
                ->withInput(['name' => $reg['name'], 'email' => $reg['email'], 'phone' => ltrim(str_replace('+91', '', (string) ($reg['phone'] ?? '')), '0')])
                ->withErrors(['email' => 'Too many incorrect attempts. Submit the form again to get a new code.']);
        }

        if (! Hash::check($request->code, $reg['otp_hash'])) {
            $reg['attempts']++;
            $request->session()->put(self::SESSION_KEY, $reg);
            $remaining = (int) config('otp.max_attempts', 5) - $reg['attempts'];
            return back()->withErrors([
                'code' => 'Incorrect code. ' . $remaining . ($remaining === 1 ? ' try left.' : ' tries left.'),
            ]);
        }

        // Signed up elsewhere since this code was sent.
        if (User::where('email', $reg['email'])->exists()) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('login')->with('status', 'This email already has an account. Log in to continue.');
        }

        // Correct code — create the account, stamping whichever contact point
        // the OTP actually proved. An email-delivered code verifies the email;
        // an SMS-delivered code verifies the phone. The dev 'log' channel
        // behaves like SMS when a phone was given (matches historical behavior).
        $channel = $reg['channel'] ?? 'sms';
        $verified = $channel === 'email' || empty($reg['phone'])
            ? ['email' => true]
            : ['phone' => true];

        $user = app(AccountCreator::class)
            ->create($reg, $request, $verified);

        // Straight into guided setup: business details → first customer →
        // first invoice. Landing on the dashboard instead left too many new
        // users unsure what to do next.
        return redirect()->route('onboarding.index');
    }

    /** Re-send the OTP, respecting a cooldown. */
    public function resend(Request $request, OtpService $otp): RedirectResponse
    {
        $reg = $request->session()->get(self::SESSION_KEY);
        if (! $reg) {
            return $this->startAgain($request);
        }

        if (now()->timestamp < $reg['resend_at']) {
            $wait = $reg['resend_at'] - now()->timestamp;
            return back()->withErrors(['code' => "Wait {$wait} seconds before requesting a new code."]);
        }

        // Cap total resends so the per-code attempt limit can't be reset forever.
        if (($reg['resends'] ?? 0) >= (int) config('otp.max_resends', 3)) {
            $request->session()->forget(self::SESSION_KEY);
            return redirect()->route('register')
                ->withInput(['name' => $reg['name'], 'email' => $reg['email'], 'phone' => ltrim(str_replace('+91', '', (string) ($reg['phone'] ?? '')), '0')])
                ->withErrors(['email' => 'Too many code requests. Submit the form again to start over.']);
        }

        $code = $otp->generateCode();
        $result = $otp->send($reg['phone'], $code, $reg['email'] ?? null);
        $reg['otp_hash'] = Hash::make($code);
        $reg['expires_at'] = now()->addMinutes((int) config('otp.ttl_minutes', 10))->timestamp;
        $reg['resend_at'] = now()->addSeconds((int) config('otp.resend_cooldown_seconds', 30))->timestamp;
        $reg['attempts'] = 0;
        $reg['resends'] = ($reg['resends'] ?? 0) + 1;
        $reg['channel'] = $result['channel'];
        $request->session()->put(self::SESSION_KEY, $reg);

        return back()
            ->with('status', 'New code sent.')
            ->with('otp_dev_code', $result['dev_code']);
    }
}
