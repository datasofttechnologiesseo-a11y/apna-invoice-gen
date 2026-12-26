<?php

namespace App\Services;

use App\Mail\PlanMail;
use App\Models\Company;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The referral offer: when ten friends have signed up with your code and each
 * has issued their first invoice, you get one month of the plan
 * (config/billing.php). You choose when to start it (PlanService::useReferralMonth).
 *
 * A sign-up alone does not count (anyone can make an account); a friend who
 * issues a real invoice does, once. A second account of the same person, by
 * mobile number or GSTIN, does not.
 *
 * Friends who signed up while the older offer was running (offer 'lifetime')
 * still earn what was promised then: no subscription fee, for life.
 */
class ReferralRewards
{
    /** Months earned and not started yet. */
    public static function monthsLeft(User $user): int
    {
        return max(0, intdiv((int) $user->referred_friends, self::friends()) - (int) $user->referral_months_used);
    }

    /** Friends counted towards the next month, 0 to 9. */
    public static function towardsNext(User $user): int
    {
        return (int) $user->referred_friends % self::friends();
    }

    public static function friends(): int
    {
        return (int) config('billing.referral_friends');
    }

    /** The offer in words, the same everywhere it is shown. */
    public static function offer(): string
    {
        return 'Refer ' . self::friends() . ' friends and get 1 month of the plan at no charge. '
            . 'You get it once all ' . self::friends() . ' have signed up with your code and issued their first invoice.';
    }

    public function invoiceIssuedBy(int $refereeUserId): void
    {
        $counted = DB::transaction(function () use ($refereeUserId) {
            $referral = Referral::where('referee_user_id', $refereeUserId)
                ->where('reward_status', 'pending')
                ->lockForUpdate()
                ->first();
            if (! $referral || (int) $referral->referrer_user_id === $refereeUserId) {
                return null;
            }

            $lifetime = $referral->offer === 'lifetime';
            if (! $lifetime && $this->samePerson((int) $referral->referrer_user_id, $refereeUserId)) {
                $referral->update(['reward_status' => 'disqualified', 'notes' => 'Same mobile number or GSTIN as the referrer']);

                return null;
            }

            $referral->update(['reward_status' => 'rewarded', 'rewarded_at' => now()]);
            User::whereKey($referral->referrer_user_id)->increment('referred_friends');
            if ($lifetime) {
                User::whereKey($referral->referrer_user_id)->whereNull('lifetime_free_at')->update(['lifetime_free_at' => now()]);
            }
            Log::info('Referral rewarded', [
                'referral_id' => $referral->id, 'referrer_user_id' => $referral->referrer_user_id, 'offer' => $referral->offer,
            ]);

            return $referral;
        });

        $referrer = $counted?->referrer;
        if ($referrer && ! $referrer->erased_at && ! $referrer->hasLifetimeFreeAccess()) {
            rescue(fn () => Mail::to($referrer->email)->send(PlanMail::friendCounted($referrer, $counted->referee)));
        }
    }

    private function samePerson(int $referrerId, int $friendId): bool
    {
        $phone = fn (int $id) => substr(preg_replace('/\D/', '', (string) User::whereKey($id)->value('phone')), -10);
        if ($phone($friendId) !== '' && $phone($friendId) === $phone($referrerId)) {
            return true;
        }
        $gstins = fn (int $id) => Company::where('user_id', $id)->whereNotNull('gstin')->pluck('gstin')
            ->map(fn ($g) => strtoupper(trim((string) $g)))->filter();

        return $gstins($friendId)->intersect($gstins($referrerId))->isNotEmpty();
    }
}
