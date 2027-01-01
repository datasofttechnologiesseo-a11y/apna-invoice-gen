<?php

namespace App\Services;

use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * A subscription paid on the page. The page, Razorpay's own message to us and
 * the check every few minutes can all report the same payment, in any order;
 * whichever is first starts the subscription and the others change nothing.
 */
class OnlinePayments
{
    public function __construct(private Razorpay $razorpay, private PlanService $plans) {}

    /**
     * An order to pay, or the payment itself when an earlier one turns out to
     * be paid, so nobody pays twice after a lost answer.
     */
    public function start(User $user, int $months): PlanOrder|PlanPayment
    {
        return Cache::lock("plan-order:{$user->id}", 60)->block(20, function () use ($user, $months) {
            $open = PlanOrder::where('user_id', $user->id)->where('status', 'open')->where('created_at', '>', now()->subDay())->latest('id')->limit(3)->get();
            foreach ($open as $order) {
                if ($payment = $this->check($order)) {
                    return $payment;
                }
                if ($order->gateway_payment_id) {
                    return $order; // paid, and being confirmed
                }
            }

            $amount = $months * (int) config('billing.price');
            $same = $open->first(fn ($o) => $o->months === $months && (float) $o->amount === (float) $amount);

            return $same ?? PlanOrder::create(['user_id' => $user->id, 'months' => $months, 'amount' => $amount,
                'gateway_order_id' => $this->razorpay->createOrder($amount * 100, 'apna-invoice-' . $user->id . '-' . now()->getTimestampMs())]);
        });
    }

    /** Ask Razorpay how an order stands, and start the subscription if it is paid. */
    public function check(PlanOrder $order): ?PlanPayment
    {
        if ($order->status !== 'open') {
            return $order->planPayment;
        }
        $payments = collect($this->razorpay->paymentsOf($order->gateway_order_id));
        $order->update(['checked_at' => now()]);

        if ($held = $payments->firstWhere('status', 'authorized')) {
            if (! $payments->contains('status', 'captured')) {
                try {
                    $payments = collect([$this->razorpay->capture($held['id'], $order->paise())]);
                } catch (\Throwable) {
                    // Razorpay takes the money by itself as well, and may have been quicker.
                    $payments = collect($this->razorpay->paymentsOf($order->gateway_order_id));
                }
            }
        }
        if ($taken = $payments->firstWhere('status', 'captured')) {
            return $this->settle($order, $taken);
        }
        if ($order->gateway_payment_id && $order->created_at->lt(now()->subHours(2))) {
            $order->update(['gateway_payment_id' => null]); // it did not go through after all
        }

        return null;
    }

    /** @param array<string, mixed> $taken a captured payment, as Razorpay describes it */
    public function settle(PlanOrder $order, array $taken): ?PlanPayment
    {
        if (($taken['status'] ?? '') !== 'captured' || ($taken['order_id'] ?? '') !== $order->gateway_order_id
            || (int) ($taken['amount'] ?? 0) !== $order->paise() || ($taken['currency'] ?? '') !== 'INR') {
            report(new \RuntimeException("Razorpay payment for order {$order->gateway_order_id} does not match it."));

            return null;
        }

        [$payment, $new] = $this->plans->startPaid($order, (string) $taken['id'], (string) ($taken['method'] ?? ''));
        if (! $new) {
            return $payment;
        }
        // After the answer has gone out: the emails carry a PDF, and Razorpay waits five seconds at most.
        if ($payment) {
            AuditLog::record('plan.payment_online', "Subscription payment of ₹{$payment->amount} received, {$payment->gateway_payment_id}, user #{$payment->user_id}");
            defer(fn () => rescue(fn () => Mail::to($payment->user->email)->send(PlanMail::confirmed($payment))))->always();
        } elseif ($admins = config('admin.super_admin_emails', [])) {
            defer(fn () => rescue(fn () => Mail::to($admins)->send(PlanMail::withoutAccount($order, (string) $taken['id']))))->always();
        }

        return $payment;
    }
}
