<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\UserConsent;
use App\Services\AccountErasureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller implements HasMiddleware
{
    /** Both ask for the password, so neither may be used to try many of them. */
    public static function middleware(): array
    {
        return [
            new Middleware('throttle:10,1,web-profile-update', only: ['update']),
            new Middleware('throttle:6,1,web-profile-delete', only: ['destroy']),
        ];
    }

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Audit-trail viewer for the current user's company. Shows who did what, when.
     */
    public function activity(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        $logs = \App\Models\AuditLog::where('company_id', $company->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate(50);

        return view('profile.activity', compact('logs', 'company'));
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('email_password');
        $before = $request->user()->email;
        // Store the mobile in the same +91-normalised form registration uses.
        if (filled($data['phone'] ?? null)) {
            $data['phone'] = '+91' . $data['phone'];
        }

        $request->user()->fill($data);

        // A new email is unproven until its owner opens the link we mail to
        // it. Anything bound to an address (a team invitation, Google
        // sign-in) relies on email_verified_at, so it must not carry over.
        $emailChanged = $request->user()->isDirty('email');
        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }
        if ($request->user()->isDirty('phone')) {
            $request->user()->phone_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            $this->sendVerificationLink($request->user());
            \App\Mail\AccountSafetyMail::emailChanged($request->user(), $before);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /** Mail the confirmation link for a new email. A mail failure never undoes the save. */
    private function sendVerificationLink(\App\Models\User $user): void
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Data & Privacy Center — the data principal's self-service hub for the
     * DPDP rights: view consent history, withdraw marketing consent, export
     * (right to access) and erase (right to erasure).
     */
    public function privacy(Request $request): View
    {
        $user = $request->user();

        return view('profile.privacy', [
            'user' => $user,
            'marketingConsent' => $user->marketingConsentGiven(),
            'whatsappConsent' => $user->agreedTo('whatsapp'),
            'consents' => $user->consents()->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    /**
     * Grant or withdraw marketing consent. Each change is appended to the
     * immutable consent log (never an in-place edit) so withdrawal history is
     * complete and provable under DPDP §6.
     */
    public function updateMarketingConsent(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'marketing_opt_in' => ['required', 'boolean'],
            'channel' => ['nullable', 'in:email,whatsapp'],
        ]);
        $channel = $data['channel'] ?? 'email';

        UserConsent::record(
            $request->user()->id,
            \App\Models\User::consentType($channel),
            (bool) $data['marketing_opt_in'],
            'privacy_center',
            $request,
        );

        if ($channel === 'whatsapp') {
            return back()->with('status', $data['marketing_opt_in'] ? 'You will get news and offers on WhatsApp.' : 'No more news and offers on WhatsApp.');
        }

        return back()->with('status', $data['marketing_opt_in']
            ? 'Subscribed to product and offer emails.'
            : 'Unsubscribed from marketing emails.');
    }

    /**
     * Delete (erase) the user's account.
     *
     * Erasure is delegated to AccountErasureService, which either fully deletes
     * the account or — when GST records must legally be retained — depersonalises
     * it. Either way the login is destroyed, so we log out and invalidate the
     * session here.
     */
    public function destroy(Request $request, AccountErasureService $eraser): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $result = $eraser->erase($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = $result['mode'] === 'deleted'
            ? 'Account and all personal data permanently deleted.'
            : 'Account closed and personal data erased. GST invoice records are kept only as long as tax law requires, then deleted automatically.';

        return Redirect::to('/')->with('status', $message);
    }
}
