<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SignInLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Token-based auth for the mobile app (Laravel Sanctum personal access tokens).
 *
 * The web app stays session/Breeze based; this controller is a parallel,
 * stateless entry point. Captcha (Turnstile) is intentionally NOT enforced
 * here — the mobile client can't render the widget — so keep these routes
 * behind throttling instead.
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        // Strip spaces/dashes before validating so "98765 43210" and
        // "+91-98765-43210" pass like their compact forms do.
        if (filled($request->phone)) {
            $request->merge(['phone' => preg_replace('/[\s\-()]/', '', (string) $request->phone)]);
        }

        if (is_string($request->input('referral_code'))) {
            $request->merge(['referral_code' => strtoupper(trim($request->input('referral_code'))) ?: null]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // Mandatory 10-digit Indian mobile — same policy as web signup, so
            // the team can reach every new user regardless of channel. Accepts
            // "9876543210", "+919876543210" or "09876543210" style input.
            'phone' => ['required', 'string', 'regex:/^(\+?91|0)?[6-9]\d{9}$/'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:255'],
            // A friend's referral code, as on the website (?ref=CODE).
            'referral_code' => \App\Services\Registration\AccountCreator::codeRules(),
            // Consent taken on the app's own sign-up screen. Optional so app
            // versions already in use keep working; recorded when sent.
            'terms_accepted' => ['sometimes', 'accepted'],
            'marketing_opt_in' => ['nullable', 'boolean'],
        ], [
            'phone.required' => 'Enter your mobile number.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number.',
            'referral_code.exists' => \App\Services\Registration\AccountCreator::UNKNOWN_CODE,
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            // Normalised to +91XXXXXXXXXX, matching the web registration flow.
            'phone' => '+91' . substr(preg_replace('/\D/', '', $data['phone']), -10),
            'password' => $data['password'], // hashed via cast
        ]);

        if ($request->has('terms_accepted')) {
            \App\Models\UserConsent::record($user->id, 'terms', true, 'signup_app', $request);
            \App\Models\UserConsent::record($user->id, 'privacy', true, 'signup_app', $request);
            \App\Models\UserConsent::record($user->id, 'marketing', $request->boolean('marketing_opt_in'), 'signup_app', $request);
        }

        // App sign-ups can be referred too: same rule as the website.
        $code = strtoupper(trim((string) ($data['referral_code'] ?? '')));
        if ($code !== '') {
            \App\Services\Registration\AccountCreator::recordReferral(
                $user, User::where('referral_code', $code)->first(), $code
            );
        }

        // Make sure the user has a company context from day one, matching the
        // web onboarding flow's guarantee.
        $user->ensureCompany();

        // Same welcome email as a website sign-up. Never blocks sign-up: the
        // mailer logs and swallows its own failures.
        app(\App\Services\Onboarding\OnboardingMailer::class)->send($user, 'welcome');

        return $this->tokenResponse($user, $data['device_name'] ?? 'mobile', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        SignInLimit::check($request, $data['email']);

        // A closed account answers like one that does not exist, and an unknown
        // email takes as long as a known one: neither tells who has an account.
        $user = User::where('email', $data['email'])->whereNull('erased_at')->first();
        $right = $user?->password !== null
            ? Hash::check($data['password'], $user->password)
            : Hash::make($data['password']) === '';

        if (! $right) {
            SignInLimit::wrong($request, $data['email']);
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        SignInLimit::right($request, $data['email']);

        return $this->tokenResponse($user, $data['device_name'] ?? 'mobile');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified' => $user->hasVerifiedEmail(),
                'is_super_admin' => $user->isSuperAdmin(),
                'active_company_id' => $user->active_company_id,
            ],
            'active_company' => $this->companyFields($company),
            // The member's role in the active business ('owner' for their own),
            // and which areas it opens — so the app hides what the server would refuse.
            'role' => \App\Support\Team::membership()?->role ?? 'owner',
            'can' => collect(self::AREAS)->map(fn (string $route) => \App\Support\Team::can($route))->all(),
        ]);
    }

    /** App areas → the web route whose role rule decides them (CompanyMember::RULES). */
    private const AREAS = [
        'invoices_delete' => 'invoices.destroy',
        'invoices_cancel' => 'invoices.cancel',
        'quotations_delete' => 'quotations.destroy',
        'customers_delete' => 'customers.destroy',
        'products_delete' => 'products.destroy',
        'purchases' => 'purchases.index',
        'vendors' => 'vendors.index',
        'expenses' => 'finance.expenses',
        'cash_memos' => 'finance.cash-memos.index',
        'gst' => 'finance.gstr1',
        'einvoices' => 'finance.einvoices',
        'advances' => 'advances.index',
        'recurring' => 'recurring-invoices.index',
        'bank' => 'bank.index',
        'reports' => 'reports.index',
        'dashboard' => 'dashboard',
        'company_settings' => 'company.edit',
        'team' => 'team.index',
    ];

    public function logout(Request $request): JsonResponse
    {
        // Revoke only the token used for this request.
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /** What the app needs to know of the open business from the first screen on: the same after login, sign-up and /me. */
    private function companyFields(?\App\Models\Company $company): ?array
    {
        return $company ? [
            'id' => $company->id,
            'name' => $company->name,
            'gstin' => $company->gstin,
            'state_id' => $company->state_id,
            'is_onboarded' => $company->isOnboarded(),
            'composition_dealer' => (bool) $company->composition_dealer,
            'default_currency' => $company->default_currency,
        ] : null;
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        $new = $user->createToken($deviceName);
        \App\Support\OnePlace::phoneApp($user, $new->accessToken->getKey());
        $token = $new->plainTextToken;
        $company = $user->ensureCompany();

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified' => $user->hasVerifiedEmail(),
                'is_super_admin' => $user->isSuperAdmin(),
                'active_company_id' => $user->active_company_id,
            ],
            'active_company' => $this->companyFields($company),
        ], $status);
    }
}
