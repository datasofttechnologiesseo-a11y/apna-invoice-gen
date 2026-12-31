<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanPayment;
use App\Models\PlanReminder;
use App\Models\User;
use App\Reports\AdminSubscriptionList;
use App\Services\PlanService;
use App\Services\ReportExporter;
use App\Support\SubscriptionList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every account's subscription: when it started, when it ends and which reminders went out. */
class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.subscriptions.index', [
            'users' => SubscriptionList::query($request)->paginate(25)->withQueryString(),
            'figures' => SubscriptionList::figures(),
        ]);
    }

    public function export(Request $request, ReportExporter $exporter): StreamedResponse
    {
        $report = new AdminSubscriptionList($request);
        AuditLog::record('admin.subscriptions.exported', 'Subscriptions downloaded');

        return $request->query('format') === 'csv' ? $exporter->csv($report) : $exporter->xlsx($report);
    }

    /** Months paid for in cash or by bank transfer, or given at no charge. */
    public function addMonths(Request $request, User $user, PlanService $plans): RedirectResponse
    {
        $data = $request->validate([
            'months' => ['required', 'integer', Rule::in(config('billing.months'))],
            'paid_by' => ['required', Rule::in(array_keys(PlanPayment::PAID_BY))],
            'admin_note' => ['nullable', 'string', 'max:120'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['paid_by.required' => 'Choose how it was paid.']);
        $back = redirect()->to(route('admin.users.show', $user) . '#subscription');
        $payment = $plans->enabled() && SubscriptionList::find($user)
            ? $plans->addByHand($user, (int) $data['months'], $data['paid_by'], $data['admin_note'] ?? null, $data['ends_on'] ?? null, $request->user()) : null;
        if (! $payment) {
            return $back->with('error', 'Nothing was added. The subscription may have changed since you opened this page, or a payment is waiting to be checked.');
        }
        AuditLog::record('plan.months_added', "{$payment->periodLabel()} added to user #{$user->id}, " . strtolower($payment->paidWith()) . ", ₹{$payment->amount}");
        rescue(fn () => Mail::to($user->email)->send(PlanMail::confirmed($payment)));

        return $back->with('status', "Added {$payment->periodLabel()}. The subscription runs to {$payment->ends_on->format('d M Y')}.");
    }

    public function remind(Request $request, User $user): RedirectResponse
    {
        $account = SubscriptionList::find($user);
        if (! $account || ! SubscriptionList::describe($account)['can_remind']) {
            return back()->with('error', 'This account does not need a reminder now.');
        }
        // One a day is enough, and a double click must not send two.
        $sentToday = fn () => $user->planReminders()->where('sent', true)->where('created_at', '>=', now()->startOfDay())->exists();
        $lock = Cache::lock("plan-reminder:{$user->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', 'This reminder is being sent already.');
        }
        try {
            if ($sentToday()) {
                return back()->with('error', "A reminder was already sent to {$user->email} today.");
            }
            $sent = PlanReminder::deliver($user, PlanReminder::kindFor($user), $request->user());
        } finally {
            $lock->release();
        }
        if (! $sent) {
            return back()->with('error', "The email to {$user->email} could not be sent. Check the mail settings on the server.");
        }
        AuditLog::record('plan.reminder_sent', "Subscription reminder sent to user #{$user->id}");

        return back()->with('status', "Reminder sent to {$user->email}.");
    }
}
