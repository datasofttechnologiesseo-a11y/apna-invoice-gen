<?php

namespace App\Http\Controllers;

use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanPayment;
use App\Services\PlanInvoice;
use App\Services\PlanService;
use App\Services\Razorpay;
use App\Services\ReferralRewards;
use App\Support\UpiQr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    /**
     * The Subscribe button of the public pages. Signed in: the payment page.
     * Otherwise an account comes first; once the business name is filled in, or
     * after logging in, they land on the payment page.
     */
    public function subscribe(Request $request): RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('plan.index');
        }
        if (! PlanService::offerTo(null)) {
            return redirect()->route('register');
        }
        $request->session()->put(['wants_plan' => true, 'url.intended' => route('plan.index')]);

        return redirect()->route('register');
    }

    public function index(Request $request, PlanService $plans): View
    {
        $request->session()->forget('wants_plan');
        $user = $request->user();
        $price = (int) config('billing.price');
        $upi = (string) config('billing.upi_id');
        $name = (string) config('billing.payee');

        $online = Razorpay::ready();
        $options = ! PlanService::canBePaid() ? [] : array_map(fn (int $m) => [
            'months' => $m,
            'label' => $m === 1 ? '1 month' : "{$m} months",
            'amount' => $m * $price,
        ] + ($online ? [] : [
            'link' => UpiQr::buildLink($upi, $name, $m * $price, 'Apna Invoice plan'),
            'qr' => UpiQr::svgDataUri($upi, $name, $m * $price, 'Apna Invoice plan', 240),
        ]), config('billing.months'));

        // The draft that was about to be issued, to go back to after paying. Only
        // of the open business: a team member may not see the owner's others.
        $draft = $request->integer('invoice')
            ? $user->ensureCompany()->invoices()->whereKey($request->integer('invoice'))->where('status', 'draft')->first()
            : null;

        return view('plan.index', [
            'status' => $plans->status($user),
            'options' => $options,
            'online' => $online,
            'confirming' => PlanService::orderBeingConfirmed($user),
            'referralMonths' => $plans->enabled() && ! $user->hasLifetimeFreeAccess() ? ReferralRewards::monthsLeft($user) : 0,
            'referralPeriod' => PlanService::nextPeriod($user, 1),
            'draft' => $draft,
            'billTo' => PlanInvoice::ready() ? PlanInvoice::buyer($user) : null,
            'payments' => $plans->enabled() ? PlanPayment::where('user_id', $user->id)->latest('id')->limit(24)->get() : collect(),
        ]);
    }

    /** The GST invoice, or receipt, for a confirmed payment. Months earned by referring friends cost nothing and have none. */
    public function receipt(Request $request, PlanPayment $planPayment): Response
    {
        // The owner's own paper: it can name another of their businesses, which a team member may not see.
        abort_if(\App\Support\Team::isMember(), 403, 'Only the owner of the business can download this.');
        $payment = $planPayment;
        abort_unless($payment->user_id === $request->user()->id, 404);

        return self::document($payment, $request->boolean('credit_note'));
    }

    /** The invoice or receipt as given, or the credit note of a refunded payment. */
    public static function document(PlanPayment $payment, bool $creditNote): Response
    {
        if ($creditNote) {
            abort_unless($payment->credit_note_number !== null, 404);

            return self::creditNotePdf($payment)->download($payment->creditNoteFile());
        }
        abort_unless((float) $payment->amount > 0 && ($payment->status === 'approved' || $payment->invoice_number), 404);

        return self::receiptPdf($payment)->download($payment->documentFile());
    }

    public static function creditNotePdf(PlanPayment $payment)
    {
        return Pdf::loadView('plan.tax-invoice', ['payment' => $payment, 'credit' => true])->setPaper('A4');
    }

    public static function receiptPdf(PlanPayment $payment)
    {
        if ($payment->invoice_number) {
            return Pdf::loadView('plan.tax-invoice', ['payment' => $payment])->setPaper('A4');
        }

        return Pdf::loadView('plan.receipt', ['payment' => $payment, 'user' => $payment->user, 'company' => $payment->user?->companies()->orderBy('id')->first()])->setPaper('A4');
    }

    /** Start a month earned by referring friends. */
    public function useReferralMonth(Request $request, PlanService $plans): RedirectResponse
    {
        $user = $request->user();
        if (! $plans->useReferralMonth($user)) {
            return redirect()->route('plan.index')->with('error', 'You have no referral month to start.');
        }
        AuditLog::record('plan.referral_month', 'Referral month of the plan started');

        return redirect()->route('plan.index')->with('status', 'Your referral month is added. The plan runs to ' . $user->fresh()->plan_ends_on->format('d M Y') . '.');
    }

    public function store(Request $request, PlanService $plans): RedirectResponse
    {
        abort_unless($plans->enabled() && config('billing.upi_id') !== '', 404);

        // "4321 0987 6543", as some apps show it.
        if (is_string($request->input('upi_reference'))) {
            $request->merge(['upi_reference' => preg_replace('/\s+/', '', $request->input('upi_reference'))]);
        }
        $data = $request->validate([
            'months' => ['required', 'integer', Rule::in(config('billing.months'))],
            'upi_reference' => ['required', 'digits:12'],
            'invoice' => ['nullable', 'integer'],
        ], [
            'upi_reference.required' => 'Enter the 12 digit UPI reference number from your payment.',
            'upi_reference.digits' => 'The UPI reference number has 12 digits. Your UPI app shows it in the payment details, sometimes as UTR.',
        ]);

        $user = $request->user();
        $payment = $plans->report($user, (int) $data['months'], $data['upi_reference']);
        AuditLog::record('plan.payment_reported', "Plan payment of ₹{$payment->amount} reported, UPI reference {$payment->upi_reference}");

        $admins = config('admin.super_admin_emails', []);
        if ($admins !== []) {
            rescue(fn () => Mail::to($admins)->send(PlanMail::toCheck($payment)));
        }

        rescue(fn () => Mail::to($user->email)->send(PlanMail::received($payment, $plans->canIssue($user))));

        $canIssue = $plans->canIssue($user);
        $message = $canIssue && $plans->canQuote($user)
            ? 'Payment details received. You can issue invoices and make quotations while we check the payment.'
            : 'Payment details received. We will check the payment and email you when your plan starts.';
        if ($canIssue && ! empty($data['invoice']) && $user->ensureCompany()->invoices()->whereKey($data['invoice'])->where('status', 'draft')->exists()) {
            return redirect()->route('invoices.show', $data['invoice'])->with('status', $message);
        }

        return redirect()->route('plan.index')->with('status', $message);
    }
}
