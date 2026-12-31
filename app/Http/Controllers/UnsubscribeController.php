<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The unsubscribe link in an offer email. Works without logging in; the
 * address is signed. Opening it only asks, because mail scanners open links.
 */
class UnsubscribeController extends Controller
{
    public function show(Request $request, User $user): Response
    {
        return $this->page($user, ! $user->agreedTo('email'));
    }

    public function store(Request $request, User $user): Response
    {
        if ($user->agreedTo('email')) {
            UserConsent::record($user->id, User::consentType('email'), false, 'email_link', $request);
        }

        return $this->page($user, true);
    }

    private function page(User $user, bool $done): Response
    {
        return response()->view('pages.unsubscribe', [
            'done' => $done,
            // Part of the address only: the link may have been forwarded.
            'email' => preg_replace('/(?<=^.{2})[^@]+(?=@)/u', '…', $user->email),
        ])->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }
}
