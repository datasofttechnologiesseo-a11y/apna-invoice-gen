<?php

namespace App\Http\Controllers;

use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Services\OnlinePayments;
use App\Services\Razorpay;
use App\Support\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Paying for the subscription on the page, in the Razorpay window. */
class PlanCheckoutController extends Controller
{
    public function start(Request $request, OnlinePayments $online): JsonResponse
    {
        abort_unless(Razorpay::ready(), 404);
        $data = $request->validate(['months' => ['required', 'integer', Rule::in(config('billing.months'))], 'invoice' => ['nullable', 'integer']]);
        $user = $request->user();
        if ($user->hasLifetimeFreeAccess()) {
            return response()->json(['message' => 'Your account needs no subscription, so there is nothing to pay.'], 422);
        }
        try {
            $order = $online->start($user, (int) $data['months']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The payment window could not be opened. No money was taken. Please try again in a few minutes.'], 503);
        }
        if ($order instanceof PlanPayment || $order->signed_at) {
            return $this->done($request, $order instanceof PlanPayment ? $order : null);
        }

        return response()->json(['order' => $order->gateway_order_id, 'checkout' => [
            'key' => Razorpay::key(),
            'order_id' => $order->gateway_order_id,
            'amount' => $order->paise(),
            'currency' => 'INR',
            'name' => config('billing.payee'),
            'description' => 'Apna Invoice subscription, ' . ($order->months === 1 ? '1 month' : "{$order->months} months"),
            'image' => asset('brand/dst-logo.webp'),
            // The owner's contact details are not for a team member to see.
            'prefill' => Team::isMember() ? (object) [] : array_filter(['name' => $user->name, 'email' => $user->email, 'contact' => $user->phone]),
            'theme' => ['color' => '#115e67'],
        ]]);
    }

    /** After paying, signed by Razorpay. Without a signature it only asks how the order stands. */
    public function confirm(Request $request, OnlinePayments $online): JsonResponse
    {
        abort_unless(Razorpay::ready(), 404);
        $data = $request->validate([
            'order' => ['required', 'string', 'max:40'],
            'payment' => ['nullable', 'string', 'max:40'],
            'signature' => ['nullable', 'required_with:payment', 'string', 'max:128'],
            'invoice' => ['nullable', 'integer'],
        ]);
        $order = PlanOrder::where('user_id', $request->user()->id)->where('gateway_order_id', $data['order'])->firstOrFail();

        if (! empty($data['payment'])) {
            if (! Razorpay::signedPayment($order->gateway_order_id, $data['payment'], $data['signature'])) {
                return response()->json(['message' => 'This payment could not be confirmed. If money left your account, write to ' . config('billing.email') . '.'], 422);
            }
            PlanOrder::whereKey($order->id)->where('status', 'open')->whereNull('signed_at')
                ->update(['gateway_payment_id' => $data['payment'], 'signed_at' => now()]);
            $order->refresh();
        }

        // Razorpay may be slow to answer here. Its own message, or the check every few minutes, finishes it then.
        $payment = rescue(fn () => $online->check($order));
        if ($payment || $order->fresh()->signed_at) {
            return $this->done($request, $payment);
        }

        return response()->json(['paid' => false]);
    }

    /** Back to the draft that was waiting, or to the subscription page. */
    private function done(Request $request, ?PlanPayment $payment): JsonResponse
    {
        $request->session()->flash('status', $payment
            ? "Payment received. Your subscription runs until {$payment->ends_on->format('d M Y')}."
            : 'Payment received. Your subscription starts in a few minutes, and we will email you. You can go on making invoices now.');
        $draft = $request->integer('invoice');
        $back = $draft && $request->user()->ensureCompany()->invoices()->whereKey($draft)->where('status', 'draft')->exists();

        return response()->json(['paid' => (bool) $payment, 'redirect' => $back ? route('invoices.show', $draft) : route('plan.index')]);
    }
}
