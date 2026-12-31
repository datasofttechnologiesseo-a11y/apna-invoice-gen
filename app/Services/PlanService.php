<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PlanPayment;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Who may issue invoices and make quotations. The account is the business
 * owner's: team members act as the owner, and the documents of all the owner's
 * businesses count together.
 *
 * Accounts registered up to 31 December 2026 make as many as they like until
 * 31 March 2027 and need a subscription from 1 April. Accounts registered later
 * have a few invoices and quotations included and need a subscription after
 * those. Only new documents are ever held back.
 */
class PlanService
{
    private ?bool $ready = null;

    /** Nobody is asked to pay before there is a UPI ID to pay to. */
    public function enabled(): bool
    {
        return config('billing.upi_id') !== '' && ($this->ready ??= Schema::hasTable('plan_payments'));
    }

    /** Issued invoices, cancelled ones included. A debit note corrects an invoice and is not counted. */
    public function issuedCount(User $user): int
    {
        return $user->invoices()->whereNotNull('finalized_at')
            ->when(Invoice::documentTypesReady(), fn ($q) => $q->where('document_type', 'invoice'))
            ->count();
    }

    /** Quotations kept in the account. Proforma invoices and delivery challans are not counted. */
    public function quotationCount(User $user): int
    {
        return Quotation::where('user_id', $user->id)
            ->when(Quotation::docTypesReady(), fn ($q) => $q->where(fn ($w) => $w->where('doc_type', 'quotation')->orWhereNull('doc_type')))
            ->count();
    }

    /** The last day an early account needs no plan. Null for accounts registered later. */
    public static function earlyUntil(User $user): ?Carbon
    {
        return $user->created_at === null || $user->created_at->lt(self::day('early_before')) ? self::day('early_until') : null;
    }

    /** The same day, for the public pages: only while registering still earns it. */
    public static function earlyOfferUntil(): ?Carbon
    {
        return now()->lt(self::day('early_before')) ? self::day('early_until') : null;
    }

    /** "Register by 31 December 2026 and pay nothing until 31 March 2027. ...", or null once it is over. */
    public static function earlyOffer(): ?string
    {
        $until = self::earlyOfferUntil();

        return $until ? 'Register by ' . self::day('early_before')->subDay()->format('j F Y') . ' and pay nothing until ' . $until->format('j F Y') . '. Make as many invoices and quotations as you need until then.' : null;
    }

    private static function day(string $key): Carbon
    {
        return Carbon::parse(config("billing.{$key}"), 'Asia/Kolkata');
    }

    /**
     * 'included' and 'needed' are about invoices; quotations are counted on
     * their own (can_quote). In every other state both are open.
     *
     * state: off | lifetime | paid | checking | notice | included | needed
     *
     * @return array{state: string, early: bool, can_issue: bool, issued: int, included: int, left: int, ends_on: ?Carbon, ending_soon: bool, notice_until: ?Carbon, can_quote: bool, quotes: int, quotes_included: int, quotes_left: int}
     */
    public function status(User $user): array
    {
        $today = now()->startOfDay();
        $included = (int) config('billing.included_invoices');
        $issued = $this->enabled() ? $this->issuedCount($user) : 0;
        $endsOn = $user->plan_ends_on;
        $notice = self::earlyUntil($user);
        $quotesIncluded = (int) config('billing.included_quotations');
        $quotes = $this->enabled() ? $this->quotationCount($user) : 0;

        $state = match (true) {
            ! $this->enabled() => 'off',
            $user->hasLifetimeFreeAccess() => 'lifetime',
            $endsOn !== null && $endsOn->gte($today) => 'paid',
            $this->paymentBeingChecked($user) => 'checking',
            $notice !== null && now()->lt($notice->copy()->addDay()) => 'notice',
            // The included invoices are for accounts registered from 2027 on.
            $notice === null && $issued < $included => 'included',
            default => 'needed',
        };

        // An early account has had its open months: nothing is left over from them.
        $early = $notice !== null;
        $over = $early && $state === 'needed';

        return [
            'state' => $state,
            'early' => $early,
            'can_issue' => $state !== 'needed',
            'issued' => $issued,
            'included' => $included,
            'left' => $over ? 0 : max(0, $included - $issued),
            'ends_on' => $endsOn,
            'ending_soon' => $state === 'paid' && $today->diffInDays($endsOn) <= (int) config('billing.remind_days'),
            'notice_until' => $notice,
            'can_quote' => ! in_array($state, ['included', 'needed'], true) || (! $over && $quotes < $quotesIncluded),
            'quotes' => $quotes,
            'quotes_included' => $quotesIncluded,
            'quotes_left' => $over ? 0 : max(0, $quotesIncluded - $quotes),
        ];
    }

    /**
     * Documents saved at the same moment, in any of the owner's businesses,
     * must not both take the last included place, so they go one by one while
     * an account is still counting. The queue is a named lock taken before the
     * transaction, not a lock on the user's row: every save that writes a
     * user_id needs that row, and the two would block each other.
     * If the lock cannot be had, the document is saved all the same.
     *
     * @template T
     *
     * @param  callable(): T  $save  its own transaction, counting again inside
     * @return T
     */
    public function oneAtATime(User $user, callable $save): mixed
    {
        if (! in_array($this->status($user)['state'], ['included', 'needed'], true)) {
            return $save();
        }

        $lock = null;
        try {
            $lock = Cache::lock("plan-count:{$user->id}", 30);
            $lock->block(10);
        } catch (\Throwable $e) {
            report($e);
            $lock = null;
        }

        try {
            return $save();
        } finally {
            $lock?->release();
        }
    }

    /**
     * The same answer for the notices drawn around a page (menu, strip, popup),
     * counted once per page. Never use it to decide whether to issue.
     */
    public function forPage(User $user): array
    {
        $kept = request()->attributes;
        if (! $kept->has('plan.status')) {
            $kept->set('plan.status', $this->status($user));
        }

        return $kept->get('plan.status');
    }

    public function canIssue(User $user): bool
    {
        return $this->status($user)['can_issue'];
    }

    /** Another quotation may be made. Other kinds of document on that form are always open. */
    public function canQuote(User $user, string $docType = 'quotation'): bool
    {
        return $docType !== 'quotation' || $this->status($user)['can_quote'];
    }

    public function quotationNeededMessage(User $user): string
    {
        $included = (int) config('billing.included_quotations');
        if (! $user->plan_ends_on && $early = self::earlyUntil($user)) {
            return self::earlyOverMessage($early) . ' Subscribe to make a new quotation.';
        }

        return $user->plan_ends_on
            ? 'Your subscription ended on ' . $user->plan_ends_on->format('d M Y') . '. Renew it to make a new quotation.'
            : "You have made the {$included} quotations that come with your account. A subscription is needed to make more.";
    }

    public function neededMessage(User $user): string
    {
        $included = (int) config('billing.included_invoices');
        if (! $user->plan_ends_on && $early = self::earlyUntil($user)) {
            return self::earlyOverMessage($early) . ' Subscribe to issue this invoice. The draft is saved.';
        }

        return $user->plan_ends_on
            ? 'Your subscription ended on ' . $user->plan_ends_on->format('d M Y') . '. Renew it to issue this invoice. The draft is saved.'
            : "You have issued the {$included} invoices that come with your account. A subscription is needed to issue more. The draft is saved.";
    }

    /** "Your early access ended on 31 Mar 2027." */
    public static function earlyOverMessage(Carbon $until): string
    {
        return 'Your early access ended on ' . $until->format('d M Y') . '.';
    }

    /**
     * A reported payment opens issuing straight away, so nobody waits for us
     * to check it. Not when the last payment we checked could not be found:
     * the next one then waits for the check, until one is confirmed again.
     */
    private function paymentBeingChecked(User $user): bool
    {
        $payments = PlanPayment::where('user_id', $user->id)->get(['id', 'status', 'reviewed_at']);

        return $payments->contains('status', 'pending')
            && $payments->where('status', '!=', 'pending')->sortBy(fn ($p) => [$p->reviewed_at, $p->id])->last()?->status !== 'rejected';
    }

    public function report(User $user, int $months, string $reference): PlanPayment
    {
        if (PlanPayment::where('upi_reference', $reference)->exists()) {
            throw ValidationException::withMessages(['upi_reference' => 'This UPI reference number was already sent to us.']);
        }

        $payment = new PlanPayment(['months' => $months, 'amount' => $months * (int) config('billing.price'), 'upi_reference' => $reference]);
        $payment->user_id = $user->id;
        $payment->status = 'pending';
        $payment->billing = ['buyer' => PlanInvoice::buyer($user)];
        try {
            $payment->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['upi_reference' => 'This UPI reference number was already sent to us.']);
        }

        return $payment;
    }

    /**
     * The money is in the account: the plan runs on from its current end, or from
     * today. Months an early account pays for ahead start when its open period is over.
     */
    public function approve(PlanPayment $payment, User $admin): bool
    {
        return DB::transaction(function () use ($payment, $admin) {
            $user = User::whereKey($payment->user_id)->lockForUpdate()->first();
            $row = PlanPayment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $user || ! $row || $row->status === 'approved') {
                return false;
            }

            [$start, $end] = self::nextPeriod($user, $row->months);

            $row->forceFill(['status' => 'approved', 'starts_on' => $start, 'ends_on' => $end, 'note' => null,
                'reviewed_by' => $admin->id, 'reviewed_at' => now()] + PlanInvoice::issue($row, $user))->save();
            $user->forceFill(['plan_ends_on' => $end])->save();
            $payment->setRawAttributes($row->getAttributes(), true);

            return true;
        }, 3);
    }

    /**
     * Start a month earned by referring friends: it runs on from the plan, as a
     * paid month does. False when there is none to start.
     */
    public function useReferralMonth(User $user): bool
    {
        return $this->enabled() && DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if (! $user || $user->hasLifetimeFreeAccess() || ReferralRewards::monthsLeft($user) < 1) {
                return false;
            }
            [$start, $end] = self::nextPeriod($user, 1);
            (new PlanPayment)->forceFill(['user_id' => $user->id, 'months' => 1, 'amount' => 0, 'upi_reference' => null,
                'status' => 'approved', 'starts_on' => $start, 'ends_on' => $end, 'reviewed_at' => now()])->save();
            $user->forceFill(['plan_ends_on' => $end, 'referral_months_used' => $user->referral_months_used + 1])->save();

            return true;
        });
    }

    /**
     * Months added by an admin, for cash or a bank transfer, or at no charge.
     * $endsOn is the end date the admin saw: if it has moved since, the same
     * form was sent twice or someone else was quicker, and nothing is added.
     */
    public function addByHand(User $user, int $months, string $paidBy, ?string $note, ?string $endsOn, User $admin): ?PlanPayment
    {
        return DB::transaction(function () use ($user, $months, $paidBy, $note, $endsOn, $admin) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if (! $user || $user->erased_at || $user->hasLifetimeFreeAccess() || $user->plan_ends_on?->toDateString() !== $endsOn
                || PlanPayment::where('user_id', $user->id)->where('status', 'pending')->exists()) {
                return null;
            }
            [$start, $end] = self::nextPeriod($user, $months);
            $payment = (new PlanPayment)->forceFill(['user_id' => $user->id, 'months' => $months, 'upi_reference' => null,
                'amount' => $paidBy === 'none' ? 0 : $months * (int) config('billing.price'), 'paid_by' => $paidBy, 'admin_note' => $note,
                'status' => 'approved', 'starts_on' => $start, 'ends_on' => $end, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            $payment->forceFill(PlanInvoice::issue($payment, $user))->save();
            $user->forceFill(['plan_ends_on' => $end])->save();

            return $payment;
        }, 3);
    }

    /** @return array{Carbon, Carbon} the first and last day of the months added next */
    public static function nextPeriod(User $user, int $months): array
    {
        $today = now()->startOfDay();
        $start = $user->plan_ends_on && $user->plan_ends_on->gte($today) ? $user->plan_ends_on->copy()->addDay() : $today;
        $early = self::earlyUntil($user);
        if ($early && $start->toDateString() <= $early->toDateString()) {
            $start = $early->copy()->addDay();
        }
        // 31 January to 28 February is the full month; 10 January runs to 9 February.
        $end = $start->copy()->addMonthsNoOverflow($months);
        if ($end->day === $start->day) {
            $end->subDay();
        }

        return [$start, $end];
    }

    public function reject(PlanPayment $payment, User $admin, ?string $note): bool
    {
        $done = PlanPayment::whereKey($payment->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'billing' => null, 'note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]) === 1;
        $payment->refresh();

        return $done;
    }
}
