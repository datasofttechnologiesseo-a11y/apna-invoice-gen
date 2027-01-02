<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PlanOrder;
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

    /** On the page through Razorpay, or by UPI checked by hand. */
    public static function canBePaid(): bool
    {
        return Razorpay::ready() || config('billing.upi_id') !== '';
    }

    /** Nobody is asked to pay before there is a way to. */
    public function enabled(): bool
    {
        return self::canBePaid() && ($this->ready ??= Schema::hasTable('plan_payments'));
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

    /** Whether to show Subscribe to this person, or to a visitor (null). */
    public static function offerTo(?User $user): bool
    {
        $plans = app(self::class);
        if (! $plans->enabled() || ! $user) {
            return $plans->enabled();
        }
        // Working in someone else's business: it is the owner's subscription that
        // counts, and only some roles may pay for it. The public pages do not run
        // ActAsTeamMember, so it is looked up here.
        $company = $user->active_company_id ? \App\Models\Company::find($user->active_company_id) : null;
        if ($company && (int) $company->user_id !== (int) $user->id) {
            $member = \App\Models\CompanyMember::where('company_id', $company->id)->where('user_id', $user->id)->whereNotNull('accepted_at')->first();
            if (! $member || ! ($owner = User::find($company->user_id)) || ! \App\Models\CompanyMember::allows($member->role, 'plan.index')) {
                return false;
            }
            $plan = $plans->status($owner);
        } elseif (! \App\Support\Team::can('plan.index')) {
            return false;
        } else {
            $plan = $plans->forPage($user);
        }

        return in_array($plan['state'], ['notice', 'included', 'needed'], true) || $plan['ending_soon'];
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
        // Paid on the page, signed by Razorpay, and the subscription starts any minute.
        if (self::orderBeingConfirmed($user)) {
            return true;
        }
        $payments = PlanPayment::where('user_id', $user->id)->get(['id', 'status', 'reviewed_at']);

        return $payments->contains('status', 'pending')
            && $payments->where('status', '!=', 'pending')->sortBy(fn ($p) => [$p->reviewed_at, $p->id])->last()?->status !== 'rejected';
    }

    public static function orderBeingConfirmed(User $user): ?PlanOrder
    {
        // Three days at most: by then we have been emailed about it.
        return Razorpay::ready() && OnlinePayments::tableReady()
            ? PlanOrder::where('user_id', $user->id)->where('status', 'open')->where('signed_at', '>', now()->subDays(3))->latest('id')->first() : null;
    }

    /**
     * Paid on the page: the plan runs on by itself. The same payment reported
     * again changes nothing.
     *
     * @return array{?PlanPayment, bool} the payment, and whether it was added now. No payment: the account is gone.
     */
    public function startPaid(PlanOrder $order, string $paymentId, string $method): array
    {
        return DB::transaction(function () use ($order, $paymentId, $method) {
            $user = $order->user_id ? User::whereKey($order->user_id)->lockForUpdate()->first() : null;
            $row = PlanOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($row->status !== 'open') {
                return [$row->planPayment, false];
            }
            $payment = null;
            if ($user && ! $user->erased_at) {
                [$start, $end] = self::nextPeriod($user, $row->months);
                $payment = (new PlanPayment)->forceFill(['user_id' => $user->id, 'months' => $row->months, 'amount' => $row->amount, 'upi_reference' => null,
                    'gateway_payment_id' => $paymentId, 'gateway_method' => $method !== '' ? substr($method, 0, 20) : null,
                    'billing' => $row->billing, 'status' => 'approved', 'starts_on' => $start, 'ends_on' => $end, 'reviewed_at' => now()]);
                $payment->forceFill(PlanInvoice::issue($payment, $user))->save();
                $user->forceFill(['plan_ends_on' => $end])->save();
            }
            $row->update(['status' => $payment ? 'paid' : 'no_account', 'gateway_payment_id' => $paymentId, 'plan_payment_id' => $payment?->id, 'billing' => null]);
            $order->setRawAttributes($row->getAttributes(), true);

            return [$payment?->setRelation('user', $user), true];
        }, 3);
    }

    /** What so many months cost, GST included: a year has its own price. */
    public static function amount(int $months): int
    {
        return $months === 12 ? (int) config('billing.yearly_price') : self::fullPrice($months);
    }

    /** The same months at the monthly price. */
    public static function fullPrice(int $months): int
    {
        return $months * (int) config('billing.price');
    }

    /** @return list<array{months: int, name: string, label: string, amount: int, full: int, save: int}> the plans on offer */
    public static function periods(): array
    {
        return array_map(fn (int $m) => ['months' => $m, 'name' => $m === 12 ? 'Yearly' : 'Monthly', 'label' => $m === 12 ? '1 year' : '1 month',
            'amount' => self::amount($m), 'full' => self::fullPrice($m), 'save' => max(0, self::fullPrice($m) - self::amount($m))], config('billing.months'));
    }

    public function report(User $user, int $months, string $reference): PlanPayment
    {
        if (PlanPayment::where('upi_reference', $reference)->exists()) {
            throw ValidationException::withMessages(['upi_reference' => 'This UPI reference number was already sent to us.']);
        }

        $payment = new PlanPayment(['months' => $months, 'amount' => self::amount($months), 'upi_reference' => $reference]);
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
     * $months is what the money received covers, when it is not what was chosen.
     */
    public function approve(PlanPayment $payment, User $admin, ?int $months = null): bool
    {
        return DB::transaction(function () use ($payment, $admin, $months) {
            $user = User::whereKey($payment->user_id)->lockForUpdate()->first();
            $row = PlanPayment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $user || ! $row || in_array($row->status, ['approved', 'refunded'], true)) {
                return false;
            }
            if ($months && $months !== $row->months) {
                $row->forceFill(['months' => $months, 'amount' => self::amount($months)]);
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
                'amount' => $paidBy === 'none' ? 0 : self::amount($months), 'paid_by' => $paidBy, 'admin_note' => $note,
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

    /**
     * The whole amount was returned to the customer: the months are taken back
     * and an issued GST invoice gets a credit note. The invoice itself stays.
     * $sent: the money has gone back through Razorpay, so it is recorded even if
     * a later period was added in that moment.
     */
    public function refund(PlanPayment $payment, User $admin, string $reason, ?string $reference, bool $sent = false): bool
    {
        return DB::transaction(function () use ($payment, $admin, $reason, $reference, $sent) {
            $user = $payment->user_id ? User::whereKey($payment->user_id)->lockForUpdate()->first() : null;
            $row = PlanPayment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $row || ! ($sent ? $row->status === 'approved' : $row->setRelation('user', $user)->canRefund())) {
                return false;
            }
            // Earned months waiting after it were placed by its end date: back
            // to the customer, to start again when they like.
            $earned = $user && $row->canRefund() ? $row->earnedMonthsAfter() : collect();
            foreach ($earned as $month) {
                $month->forceFill(['status' => 'refunded', 'refunded_on' => now()->toDateString(), 'refund_reason' => 'Given back to use later', 'reviewed_by' => $admin->id])->save();
            }
            $user?->forceFill(['referral_months_used' => max(0, (int) $user->referral_months_used - $earned->count())]);
            $row->forceFill(['status' => 'refunded', 'refunded_on' => now()->toDateString(), 'refund_reason' => $reason, 'refund_reference' => $reference,
                'credit_note_number' => PlanInvoice::creditNoteNumber($row), 'reviewed_by' => $admin->id])->save();
            $user?->forceFill(['plan_ends_on' => PlanPayment::where('user_id', $user->id)->where('status', 'approved')->max('ends_on')])->save();
            $payment->setRawAttributes($row->getAttributes(), true);

            return true;
        }, 3);
    }

    public function reject(PlanPayment $payment, User $admin, ?string $note): bool
    {
        $done = PlanPayment::whereKey($payment->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'billing' => null, 'note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]) === 1;
        $payment->refresh();

        return $done;
    }
}
