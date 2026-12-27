<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReferralRewards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON API for the referral programme. Mirrors the web ReferralController:
 * returns the user's code, ready-to-share text/links and their referral stats.
 */
class ReferralController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $code = $user->ensureReferralCode();

        $referrals = $user->referralsMade()
            ->with('referee:id,name,created_at')
            ->latest('signed_up_at')
            ->get();

        $stats = [
            'total' => $referrals->count(),
            'pending' => $referrals->where('reward_status', 'pending')->count(),
            'rewarded' => $referrals->where('reward_status', 'rewarded')->count(),
        ];

        $shareUrl = url('/register?ref=' . $code);
        $shareText = "I use Apna Invoice for GST billing. Sign up with my code: {$code}\n\n{$shareUrl}";

        return response()->json([
            'code' => $code,
            'share_url' => $shareUrl,
            'share_text' => $shareText,
            'wa_share' => 'https://wa.me/?text=' . rawurlencode($shareText),
            'offer' => ReferralRewards::offer(),
            'friends_needed' => ReferralRewards::friends(),
            'friends_counted' => ReferralRewards::towardsNext($user),
            'months_left' => ReferralRewards::monthsLeft($user),
            // Lifetime access from the earlier offer.
            'lifetime_free' => $user->hasLifetimeFreeAccess(),
            'lifetime_free_since' => optional($user->lifetime_free_at)->toDateString(),
            'stats' => $stats,
            'referrals' => $referrals->map(fn ($r) => [
                'name' => $r->referee?->name,
                'signed_up_at' => optional($r->signed_up_at)->toDateString(),
                'reward_status' => $r->reward_status,
            ])->values(),
        ]);
    }
}
