<?php

namespace App\Console\Commands;

use App\Mail\PlanMail;
use App\Models\PlanPayment;
use App\Services\PlanInvoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Daily: every confirmed subscription payment has our GST invoice. They are
 * issued as a payment is confirmed; this catches those confirmed before
 * BILLING_GSTIN was set, and emails them to the customer.
 */
class IssuePlanInvoices extends Command
{
    protected $signature = 'plan:invoices';

    protected $description = 'Issue and email the GST invoice for confirmed subscription payments that have none';

    public function handle(): int
    {
        if (! PlanInvoice::ready()) {
            $this->warn('No GSTIN is set (BILLING_GSTIN), so no GST invoice can be issued.');

            return self::SUCCESS;
        }

        $issued = 0;
        foreach (PlanPayment::where('status', 'approved')->where('amount', '>', 0)->whereNull('invoice_number')->orderBy('id')->pluck('id') as $id) {
            try {
                $payment = DB::transaction(function () use ($id) {
                    $row = PlanPayment::with('user')->whereKey($id)->lockForUpdate()->first();
                    if (! $row?->user || ! ($invoice = PlanInvoice::issue($row, $row->user))) {
                        return null;
                    }

                    return tap($row->forceFill($invoice))->save();
                }, 3);
                if ($payment) {
                    $issued++;
                    if (! $payment->user->erased_at) {
                        Mail::to($payment->user->email)->send(PlanMail::invoice($payment));
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->info("{$issued} issued.");

        return self::SUCCESS;
    }
}
