<?php

namespace App\Console\Commands;

use App\Mail\PlanMail;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Daily: a renewal reminder a few days before a plan ends.
 * With --notice, run once by hand: tells the early accounts, which need no
 * plan until the end of the financial year, about it. Add --dry-run to see how many would be written to.
 */
class SendPlanEmails extends Command
{
    protected $signature = 'plan:emails {--notice : Tell existing customers about the plan} {--dry-run : Only count}';

    protected $description = 'Send plan renewal reminders, or the one-time notice to existing customers';

    public function handle(PlanService $plans): int
    {
        if (! $plans->enabled()) {
            $this->warn('No UPI ID is set (BILLING_UPI_ID), so the plan is off. Nothing sent.');

            return self::SUCCESS;
        }

        if ($this->option('notice') && now()->toDateString() > config('billing.early_until')) {
            $this->warn('The early period is over. Nothing sent.');

            return self::SUCCESS;
        }

        $query = User::query()->whereNull('erased_at')->whereNotNull('email_verified_at')->whereNull('lifetime_free_at');
        $this->option('notice')
            ? $query->whereNull('plan_notice_sent_at')->where('created_at', '<', config('billing.early_before'))
            : $query->whereDate('plan_ends_on', now()->addDays((int) config('billing.remind_days'))->toDateString());

        if ($this->option('dry-run')) {
            $this->info($query->count() . ' would be sent.');

            return self::SUCCESS;
        }

        $sent = 0;
        $query->chunkById(100, function ($users) use (&$sent) {
            foreach ($users as $user) {
                try {
                    Mail::to($user->email)->send($this->option('notice') ? PlanMail::introduced($user) : PlanMail::endingSoon($user));
                    if ($this->option('notice')) {
                        $user->forceFill(['plan_notice_sent_at' => now()])->save();
                    }
                    $sent++;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
        $this->info("{$sent} sent.");

        return self::SUCCESS;
    }
}
