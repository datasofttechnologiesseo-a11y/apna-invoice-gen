<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        // A new remember token too, or a browser that ticked "Remember me"
        // would sign itself back in.
        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        // Sign the mobile app out everywhere: its tokens never expire, so a
        // device signed in with the old password would otherwise keep access.
        $request->user()->tokens()->delete();
        // And every other browser; this one stays signed in.
        $request->user()->endOtherBrowserSessions($request->session()->getId());
        \App\Mail\AccountSafetyMail::passwordChanged($request->user());

        return back()->with('status', 'password-updated');
    }
}
