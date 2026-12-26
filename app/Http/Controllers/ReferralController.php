<?php

namespace App\Http\Controllers;

use App\Services\ReferralRewards;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReferralController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $code = $user->ensureReferralCode();

        $referrals = $user->referralsMade()
            ->with('referee:id,name,email,created_at')
            ->latest('signed_up_at')
            ->get();

        $stats = [
            'total'     => $referrals->count(),
            'pending'   => $referrals->where('reward_status', 'pending')->count(),
            'counted'   => ReferralRewards::towardsNext($user),
            'rewarded'  => $referrals->where('reward_status', 'rewarded')->count(),
        ];

        // Who earned it, for the lifetime access banner (the earlier offer).
        $rewardedBy = $referrals->where('reward_status', 'rewarded')->where('offer', 'lifetime')->sortBy('rewarded_at')->first();

        $shareUrl = url('/register?ref=' . $code);
        $shareText = "I use Apna Invoice for GST billing. Sign up with my code: {$code}\n\n{$shareUrl}";

        return view('referrals.index', [
            'code' => $code,
            'monthsLeft' => ReferralRewards::monthsLeft($user),
            'lifetimeFreeAt' => $user->lifetime_free_at,
            'rewardedBy' => $rewardedBy?->referee?->name,
            'referrals' => $referrals,
            'stats' => $stats,
            'shareUrl' => $shareUrl,
            'shareText' => $shareText,
            'waShare' => 'https://wa.me/?text=' . rawurlencode($shareText),
            // rawurlencode, not urlencode: a mailto: URI is not a form body,
            // so RFC 6068 reads "+" as a literal plus. urlencode() turns every
            // space into one, and the invite opens as "Try+Apna+Invoice".
            'mailShare' => 'mailto:?subject=' . rawurlencode('Try Apna Invoice')
                . '&body=' . rawurlencode($shareText),
        ]);
    }
}
