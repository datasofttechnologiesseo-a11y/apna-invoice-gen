<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Services\OnlinePayments;
use App\Services\Razorpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Razorpay tells us a payment was taken, also when the customer closed the page.
 * The Razorpay account is shared with our other websites, so most messages can
 * be about an order that is not ours: those are answered and left alone.
 */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, OnlinePayments $online): JsonResponse
    {
        if (! Razorpay::signedWebhook($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['message' => 'Wrong signature.'], 400);
        }
        $event = $request->json('event');
        $payment = $request->json('payload.payment.entity');
        if (in_array($event, ['order.paid', 'payment.captured'], true) && is_array($payment) && is_string($payment['order_id'] ?? null)) {
            if ($order = PlanOrder::where('gateway_order_id', $payment['order_id'])->first()) {
                $this->paid($online, $order, $payment, (int) $request->json('created_at'));
            }
        } elseif (in_array($event, ['refund.processed', 'payment.dispute.created', 'payment.dispute.lost'], true)) {
            $id = $payment['id'] ?? $request->json('payload.refund.entity.payment_id') ?? $request->json('payload.dispute.entity.payment_id');
            $this->goingBack(is_string($id) ? $id : '', $event);
        } elseif ($event === 'refund.failed') {
            $id = $request->json('payload.refund.entity.payment_id') ?? $payment['id'] ?? null;
            $this->didNotGoBack(is_string($id) ? $id : '');
        }

        return response()->json(['ok' => true]);
    }

    /** The message can be hours old when it is sent again, so Razorpay is asked how things stand now. */
    private function paid(OnlinePayments $online, PlanOrder $order, array $payment, int $sentAt): void
    {
        try {
            $online->check($order);
        } catch (\Throwable $e) {
            // No answer. A fresh, signed message is enough; an old one comes again later.
            if (now()->getTimestamp() - $sentAt > 900) {
                throw $e;
            }
            $online->settle($order, $payment);
        }
    }

    /** Razorpay accepted a refund and the customer's bank did not take it: the money is back with us, and we have said it was sent. */
    private function didNotGoBack(string $paymentId): void
    {
        $ours = $paymentId === '' ? null : PlanPayment::with('user')->where('gateway_payment_id', $paymentId)->first();
        if (! $ours || ! Cache::add("plan-told:{$ours->id}:refund.failed", 1, now()->addDays(7))) {
            return;
        }
        AuditLog::record('plan.refund_failed', "Refund of online payment {$paymentId}, ₹{$ours->amount}, did not reach the customer");
        if ($admins = config('admin.super_admin_emails', [])) {
            defer(fn () => rescue(fn () => Mail::to($admins)->send(PlanMail::refundFailed($ours))))->always();
        }
    }

    /** Money returned outside our admin page, or taken back by the customer's bank: the subscription does not know. */
    private function goingBack(string $paymentId, string $event): void
    {
        $ours = $paymentId === '' ? null : PlanPayment::with('user')->where('gateway_payment_id', $paymentId)->where('status', 'approved')->first();
        if (! $ours || Cache::has("plan-refunding:{$ours->id}") || ! Cache::add("plan-told:{$ours->id}:{$event}", 1, now()->addDays(7))) {
            return;
        }
        if ($admins = config('admin.super_admin_emails', [])) {
            defer(fn () => rescue(fn () => Mail::to($admins)->send(PlanMail::takenBack($ours, $event !== 'refund.processed'))))->always();
        }
    }
}
