<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanOrder;
use App\Models\PlanPayment;
use App\Services\PlanService;
use App\Services\OnlinePayments;
use App\Services\Razorpay;
use App\Services\RazorpayRefused;
use App\Support\SubscriptionList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Subscription payments: made online, or reported by customers and matched with the bank account. */
class PlanPaymentController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        // Renewals moved to the subscriptions list; old links still work.
        if ($request->query('status') === 'renewals') {
            return redirect()->route('admin.subscriptions.index', ['group' => 'ending']);
        }
        $status = in_array($request->query('status'), ['approved', 'rejected', 'refunded'], true) ? $request->query('status') : 'pending';

        return view('admin.plan-payments.index', [
            'status' => $status,
            'counts' => PlanPayment::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'payments' => PlanPayment::with('user:id,name,email,phone,plan_ends_on')->where('status', $status)
                ->orderBy('id', $status === 'pending' ? 'asc' : 'desc')->paginate(30)->withQueryString(),
            'figures' => SubscriptionList::figures(),
            'lookAt' => OnlinePayments::tableReady() ? OnlinePayments::needingUs()->with('user:id,name,email')->latest('id')->limit(20)->get() : collect(),
        ]);
    }

    /** An online payment that started no subscription: ask Razorpay again, or take it off the list. */
    public function order(Request $request, PlanOrder $order, OnlinePayments $online): RedirectResponse
    {
        if ($request->input('do') === 'done') {
            PlanOrder::whereKey($order->id)->whereIn('status', ['mismatch', 'no_account', 'open'])->update(['status' => 'closed', 'billing' => null]);
            AuditLog::record('plan.payment_looked_at', "Online payment {$order->gateway_payment_id} marked as dealt with");

            return back()->with('status', 'Taken off the list.');
        }
        try {
            $payment = $online->check($order);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return $payment ? back()->with('status', "Confirmed. The subscription runs to {$payment->ends_on->format('d M Y')}.")
            : back()->with('error', 'Razorpay has no completed payment for it that fits.');
    }

    /** Our own GST invoices and credit notes of a month, for filing. Credit notes are taken off, so their amounts are minus. */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $month = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $request->validate(['month' => ['required', 'date_format:Y-m']])['month']);
        $between = [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()];
        $invoices = PlanPayment::whereNotNull('invoice_number')->whereBetween('invoice_date', $between)->orderBy('invoice_number')->get();
        $credits = PlanPayment::whereNotNull('credit_note_number')->whereBetween('refunded_on', $between)->orderBy('credit_note_number')->get();
        // A name typed by a customer must not run as a formula in Excel.
        $text = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

        return response()->streamDownload(function () use ($invoices, $credits, $text) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Invoice number', 'Invoice date', 'Customer', 'GSTIN', 'Place of supply', 'SAC', 'Rate %', 'Taxable value', 'IGST', 'CGST', 'SGST', 'Invoice value', 'Payment reference', 'Document', 'Against invoice'], escape: '');
            foreach ([...$invoices->map(fn ($p) => [$p, false]), ...$credits->map(fn ($p) => [$p, true])] as [$p, $credit]) {
                $b = $p->billing;
                $sign = $credit ? -1 : 1;
                fputcsv($out, [$credit ? $p->credit_note_number : $p->invoice_number, ($credit ? $p->refunded_on : $p->invoice_date)->format('d-m-Y'), $text($b['buyer']['name']), $text($b['buyer']['gstin']), $b['buyer']['state_code'] . '-' . $b['buyer']['state'],
                    $b['sac'], $b['tax']['rate'], ...array_map(fn ($k) => number_format($sign * $b['tax'][$k], 2, '.', ''), ['taxable', 'igst', 'cgst', 'sgst']), number_format($sign * $p->amount, 2, '.', ''), $text($p->upi_reference ?? $p->paidWith()),
                    $credit ? 'Credit note' : 'Tax invoice', $credit ? $p->invoice_number : ''], escape: '');
            }
            fclose($out);
        }, 'Apna-Invoice-GST-invoices-' . $month->format('Y-m') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function approve(Request $request, PlanPayment $payment, PlanService $plans): RedirectResponse
    {
        // The money that came in may cover fewer or more months than were chosen.
        $data = $request->validate(['months' => ['nullable', 'integer', Rule::in([...config('billing.months'), $payment->months])]]);
        if (! $plans->approve($payment, $request->user(), isset($data['months']) ? (int) $data['months'] : null)) {
            return back()->with('error', 'This payment was already confirmed or refunded, or its account no longer exists.');
        }
        AuditLog::record('plan.payment_approved', "Plan payment {$payment->upi_reference} confirmed for user #{$payment->user_id}");
        rescue(fn () => Mail::to($payment->user->email)->send(PlanMail::confirmed($payment)));

        return back()->with('status', "Confirmed. The plan runs to {$payment->ends_on->format('d M Y')}.");
    }

    /** An online payment is sent back through Razorpay. For any other, the money was sent from our bank or UPI app and is only recorded. */
    public function refund(Request $request, PlanPayment $payment, PlanService $plans, Razorpay $razorpay): RedirectResponse
    {
        $data = $request->validate([
            // The refund policy: a mistake is always put right, a change of mind only on a yearly plan.
            'refund_for' => ['required', $payment->refundableUntil() ? 'in:mistake,policy' : 'in:mistake'],
            'refund_reason' => ['required', 'string', 'max:120'],
            'refund_reference' => ['nullable', 'string', 'max:40'],
        ], ['refund_for.required' => 'Choose why it is refunded.', 'refund_for.in' => 'A 1 month subscription is refunded only when the money was paid by mistake.', 'refund_reason.required' => 'Write the reason for the refund. It is printed on the credit note.']);
        $reference = $data['refund_reference'] ?? null;
        $online = $payment->gateway_payment_id !== null;
        if ($online && $payment->canRefund()) {
            // Razorpay's own message about this refund is then no news to us.
            Cache::put("plan-refunding:{$payment->id}", 1, now()->addMinutes(30));
            try {
                $reference = $razorpay->refund($payment->gateway_payment_id, (int) round((float) $payment->amount * 100), sprintf('plan-refund-%06d', $payment->id));
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', $e instanceof RazorpayRefused ? 'Nothing was refunded. ' . $e->getMessage()
                    : 'Razorpay did not answer, so we do not know yet whether the money went back. Press Refund again in a minute. It is never sent twice. Do not pay it back another way.');
            }
            $sent = true;
        }
        if (! $plans->refund($payment, $request->user(), $data['refund_reason'], $reference, $sent ?? false)) {
            return back()->with('error', 'Only the latest confirmed payment of an account can be refunded.');
        }
        AuditLog::record('plan.payment_refunded', "{$payment->periodLabel()}, ₹{$payment->amount}, taken back from user #{$payment->user_id}" . ($payment->credit_note_number ? ", credit note {$payment->credit_note_number}" : ''));
        $user = $payment->user()->first();
        if ($user) {
            rescue(fn () => Mail::to($user->email)->send(PlanMail::refunded($payment->setRelation('user', $user))));
        }

        return back()->with('status', ($online ? "₹{$payment->amount} is on its way back to the customer, {$payment->refund_reference}. " : 'Recorded. ') . ($user?->plan_ends_on ? "The subscription now ends on {$user->plan_ends_on->format('d M Y')}." : 'The account has no subscription now.'));
    }

    /** The customer's invoice, receipt or credit note. */
    public function document(Request $request, PlanPayment $payment): \Illuminate\Http\Response
    {
        return \App\Http\Controllers\PlanController::document($payment, $request->boolean('credit_note'));
    }

    public function reject(Request $request, PlanPayment $payment, PlanService $plans): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);
        if (! $plans->reject($payment, $request->user(), $data['note'] ?? null)) {
            return back()->with('error', 'Only a payment still being checked can be marked as not found.');
        }
        AuditLog::record('plan.payment_rejected', "Plan payment {$payment->upi_reference} not found, user #{$payment->user_id}");
        if ($payment->user) {
            rescue(fn () => Mail::to($payment->user->email)->send(PlanMail::notFound($payment)));
        }

        return back()->with('status', 'Marked as not found. The customer has been told.');
    }
}
