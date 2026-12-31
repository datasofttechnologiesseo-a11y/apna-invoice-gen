<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // A fresh key for a sign-up or login page that has been open for long
    // (resources/js/app.js), so sending it does not fail.
    Route::get('form-key', fn () => response()->json(['key' => csrf_token()])->header('Cache-Control', 'no-store'))->name('form-key');

    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    // Each limit below has its own name. Unnamed ones share one count per
    // visitor, so wrong codes used up the "Resend code" limit.
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1,auth-register');

    // Sign up / sign in with Google (OAuth).
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->where('provider', 'google')
        ->name('social.redirect');
    Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->where('provider', 'google')
        ->name('social.callback');

    // Mobile-entry step for Google sign-ups (collect number, then OTP).
    Route::get('register/mobile', [RegisteredUserController::class, 'showMobile'])
        ->name('register.mobile');
    Route::post('register/mobile', [RegisteredUserController::class, 'storeMobile'])
        ->middleware('throttle:5,1,auth-register-mobile')
        ->name('register.mobile.store');

    // Mobile OTP verification (step 2 of registration).
    Route::get('register/verify', [RegisteredUserController::class, 'showVerify'])
        ->name('register.verify');
    Route::post('register/verify', [RegisteredUserController::class, 'verify'])
        ->middleware('throttle:10,1,auth-register-verify')
        ->name('register.verify.store');
    Route::post('register/resend', [RegisteredUserController::class, 'resend'])
        ->middleware('throttle:5,1,auth-register-resend')
        ->name('register.resend');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:60,1,auth-login');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1,auth-password-email')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1,auth-password-store')
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1,auth-verify-email'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1,auth-verification-send')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:6,1,auth-confirm-password');

    Route::put('password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1,auth-password-update')
        ->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
