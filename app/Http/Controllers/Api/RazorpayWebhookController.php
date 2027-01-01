<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlanOrder;
use App\Services\OnlinePayments;
use App\Services\Razorpay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $taken = $request->json('payload.payment.entity');
        if (in_array($request->json('event'), ['order.paid', 'payment.captured'], true) && is_array($taken) && is_string($taken['order_id'] ?? null)
            && $order = PlanOrder::where('gateway_order_id', $taken['order_id'])->first()) {
            $online->settle($order, $taken);
        }

        return response()->json(['ok' => true]);
    }
}
