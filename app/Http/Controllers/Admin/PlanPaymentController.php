<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PlanMail;
use App\Models\AuditLog;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/** Plan payments customers reported, to be matched with the bank account. */
class PlanPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['approved', 'rejected', 'renewals'], true) ? $request->query('status') : 'pending';
        $today = now()->toDateString();
        // Ending within a week, or ended in the last month and not renewed.
        $renewals = fn () => User::query()->whereNull('erased_at')->whereNull('lifetime_free_at')
            ->whereBetween('plan_ends_on', [now()->subDays(30)->toDateString(), now()->addDays(7)->toDateString()]);

        return view('admin.plan-payments.index', [
            'status' => $status,
            'counts' => PlanPayment::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'payments' => PlanPayment::with('user:id,name,email,phone,plan_ends_on')->where('status', $status)
                ->orderBy('id', $status === 'pending' ? 'asc' : 'desc')->paginate(30)->withQueryString(),
            'active' => User::whereNull('erased_at')->whereDate('plan_ends_on', '>=', $today)->count(),
            'renewalCount' => $renewals()->count(),
            'renewals' => $status === 'renewals' ? $renewals()->orderBy('plan_ends_on')->paginate(30, ['id', 'name', 'email', 'phone', 'plan_ends_on'])->withQueryString() : null,
            'collected' => (float) PlanPayment::where('status', 'approved')->where('reviewed_at', '>=', now()->startOfMonth())->sum('amount'),
        ]);
    }

    /** Our own GST invoices of a month, for filing. */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $month = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $request->validate(['month' => ['required', 'date_format:Y-m']])['month']);
        $rows = PlanPayment::whereNotNull('invoice_number')->whereBetween('invoice_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->orderBy('invoice_number')->get();
        // A name typed by a customer must not run as a formula in Excel.
        $text = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

        return response()->streamDownload(function () use ($rows, $text) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Invoice number', 'Invoice date', 'Customer', 'GSTIN', 'Place of supply', 'SAC', 'Rate %', 'Taxable value', 'IGST', 'CGST', 'SGST', 'Invoice value', 'UPI reference'], escape: '');
            foreach ($rows as $p) {
                $b = $p->billing;
                fputcsv($out, [$p->invoice_number, $p->invoice_date->format('d-m-Y'), $text($b['buyer']['name']), $text($b['buyer']['gstin']), $b['buyer']['state_code'] . '-' . $b['buyer']['state'],
                    $b['sac'], $b['tax']['rate'], ...array_map(fn ($k) => number_format($b['tax'][$k], 2, '.', ''), ['taxable', 'igst', 'cgst', 'sgst']), $p->amount, $text($p->upi_reference)], escape: '');
            }
            fclose($out);
        }, 'Apna-Invoice-GST-invoices-' . $month->format('Y-m') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function approve(Request $request, PlanPayment $payment, PlanService $plans): RedirectResponse
    {
        if (! $plans->approve($payment, $request->user())) {
            return back()->with('error', 'This payment was already confirmed, or its account no longer exists.');
        }
        AuditLog::record('plan.payment_approved', "Plan payment {$payment->upi_reference} confirmed for user #{$payment->user_id}");
        rescue(fn () => Mail::to($payment->user->email)->send(PlanMail::confirmed($payment)));

        return back()->with('status', "Confirmed. The plan runs to {$payment->ends_on->format('d M Y')}.");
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
