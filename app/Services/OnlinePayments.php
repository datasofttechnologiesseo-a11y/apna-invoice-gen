<?php

namespace App\Services;

use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * A subscription paid on the page. The page, Razorpay's own message to us and
 * the check every few minutes can all report the same payment, in any order;
 * whichever is first starts the subscription and the others change nothing.
 *
 * A payment that cannot start one by itself is never dropped: it is listed for
 * us under Admin, Subscriptions, Payments, and we are emailed once.
 */
class OnlinePayments
{
    private const PROBLEM = 'razorpay.problem';

    public function __construct(private Razorpay $razorpay, private PlanService $plans) {}

    /**
     * An order to pay, or the payment itself when an earlier one turns out to
     * be paid, so nobody pays twice after a lost answer.
     */
    public function start(User $user, int $months): PlanOrder|PlanPayment
    {
        return Cache::lock("plan-order:{$user->id}", 60)->block(20, fn () => $this->watched(function () use ($user, $months) {
            $open = PlanOrder::where('user_id', $user->id)->where('status', 'open')->where('opened_at', '>', now()->subDay())->latest('id')->limit(3)->get();
            foreach ($open as $order) {
                if ($payment = $this->check($order)) {
                    return $payment;
                }
                if ($order->signed_at) {
                    return $order; // paid, and being confirmed
                }
            }

            $amount = $months * (int) config('billing.price');
            // Read from this user as they are now: for a team member, the owner with the member's business open.
            $now = ['billing' => ['buyer' => PlanInvoice::buyer($user)], 'opened_at' => now()];
            $same = $open->first(fn ($o) => $o->status === 'open' && $o->months === $months && (float) $o->amount === (float) $amount);
            if ($same) {
                return tap($same)->update($now);
            }

            return PlanOrder::create($now + ['user_id' => $user->id, 'months' => $months, 'amount' => $amount,
                'gateway_order_id' => $this->razorpay->createOrder($amount * 100, 'apna-invoice-' . $user->id . '-' . now()->getTimestampMs())]);
        }));
    }

    /** Ask Razorpay how an order stands, and start the subscription if it is paid. */
    public function check(PlanOrder $order): ?PlanPayment
    {
        if ($order->status !== 'open') {
            return $order->planPayment;
        }

        return $this->watched(function () use ($order) {
            $payments = collect($this->razorpay->paymentsOf($order->gateway_order_id));
            $order->update(['checked_at' => now()]);

            if (! $payments->contains('status', 'captured') && $held = $payments->firstWhere('status', 'authorized')) {
                try {
                    $payments = collect([$this->razorpay->capture($held['id'], (int) $held['amount'])]);
                } catch (\Throwable) {
                    // Razorpay takes the money by itself as well, and may have been quicker.
                    $payments = collect($this->razorpay->paymentsOf($order->gateway_order_id));
                }
            }
            if ($taken = $payments->firstWhere('status', 'captured')) {
                return $this->settle($order, $taken);
            }
            // Signed, but after two hours Razorpay knows of no money: it did not go through.
            if ($order->signed_at?->lt(now()->subHours(2)) && ! $payments->contains('status', 'authorized')) {
                $order->update(['gateway_payment_id' => null, 'signed_at' => null]);
            }

            return null;
        });
    }

    /** @param array<string, mixed> $taken a payment, as Razorpay describes it */
    public function settle(PlanOrder $order, array $taken): ?PlanPayment
    {
        if (($taken['status'] ?? '') !== 'captured' || ($taken['order_id'] ?? '') !== $order->gateway_order_id || ! is_string($taken['id'] ?? null)) {
            return null;
        }
        // More than the order is Razorpay's fee, where the customer pays it. Less, another currency
        // or money already going back does not buy these months: a person has to look.
        $whole = (int) ($taken['amount'] ?? 0) >= $order->paise() && ($taken['currency'] ?? '') === 'INR' && (int) ($taken['amount_refunded'] ?? 0) === 0;
        if (! $whole) {
            if (PlanOrder::whereKey($order->id)->where('status', 'open')->update(['status' => 'mismatch', 'gateway_payment_id' => $taken['id']]) === 1) {
                $this->askUs($order->refresh(), 'it does not match the amount asked for');
            }

            return $order->planPayment;
        }

        [$payment, $new] = $this->plans->startPaid($order, $taken['id'], (string) ($taken['method'] ?? ''));
        if ($new && $payment) {
            AuditLog::record('plan.payment_online', "Subscription payment of ₹{$payment->amount} received, {$payment->gateway_payment_id}, user #{$payment->user_id}");
            // After the answer has gone out: the email carries a PDF, and Razorpay waits five seconds at most.
            defer(fn () => rescue(fn () => Mail::to($payment->user->email)->send(PlanMail::confirmed($payment))))->always();
        } elseif ($new) {
            $this->askUs($order, 'the account was closed meanwhile');
        }

        return $payment;
    }

    /** Payments a person has to look at: for a closed account, of a wrong amount, or paid and not confirmed for an hour. */
    public static function needingUs(): Builder
    {
        return PlanOrder::query()->where(fn ($q) => $q->whereIn('status', ['mismatch', 'no_account'])
            ->orWhere(fn ($w) => $w->where('status', 'open')->where('signed_at', '<', now()->subHour())));
    }

    /** One email per payment; it stays on the list until someone marks it done. */
    public function askUs(PlanOrder $order, string $why): void
    {
        if (PlanOrder::whereKey($order->id)->whereNull('alerted_at')->update(['alerted_at' => now()]) !== 1) {
            return;
        }
        AuditLog::record('plan.payment_needs_us', "Online payment {$order->gateway_payment_id} of ₹{$order->amount} started no subscription: {$why}");
        if ($admins = config('admin.super_admin_emails', [])) {
            defer(fn () => rescue(fn () => Mail::to($admins)->send(PlanMail::needsUs($order, $why))))->always();
        }
    }

    /** What Razorpay last refused us, for the admin to see. Gone with the next good answer. */
    public static function problem(): ?string
    {
        return Razorpay::ready() ? Cache::get(self::PROBLEM) : null;
    }

    public static function tableReady(): bool
    {
        return once(fn () => Schema::hasTable('plan_orders') && Schema::hasColumn('plan_orders', 'signed_at'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $ask
     * @return T
     */
    private function watched(callable $ask): mixed
    {
        try {
            $answer = $ask();
            Cache::forget(self::PROBLEM);

            return $answer;
        } catch (\Throwable $e) {
            Cache::put(self::PROBLEM, mb_substr($e->getMessage(), 0, 200), now()->addDay());
            throw $e;
        }
    }
}
