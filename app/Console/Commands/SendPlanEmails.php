<?php

namespace App\Console\Commands;

use App\Mail\PlanMail;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Daily: a renewal reminder a few days before a plan ends, on the day before,
 * and a note the day after if it was not renewed. Accounts registered before
 * 2027 get the same three around the end of their open months.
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
            : $query->where(function ($q) {
                foreach ([...config('billing.email_days'), -1] as $days) {
                    $day = now()->addDays($days)->toDateString();
                    $q->orWhereDate('plan_ends_on', $day);
                    if ($day === config('billing.early_until')) {
                        $q->orWhere(fn ($w) => $w->where('created_at', '<', config('billing.early_before'))->whereNull('plan_ends_on'));
                    }
                }
            });

        if ($this->option('dry-run')) {
            $this->info($query->count() . ' would be sent.');

            return self::SUCCESS;
        }

        $sent = 0;
        $query->chunkById(100, function ($users) use (&$sent) {
            foreach ($users as $user) {
                // A payment sent in already is being checked: nothing to ask for.
                if (! $this->option('notice') && ! $user->plan_ends_on && PlanPayment::where('user_id', $user->id)->where('status', 'pending')->exists()) {
                    continue;
                }
                try {
                    Mail::to($user->email)->send(match (true) {
                        (bool) $this->option('notice') => PlanMail::introduced($user),
                        ! $user->plan_ends_on => now()->toDateString() > config('billing.early_until') ? PlanMail::earlyOver($user) : PlanMail::earlyEnding($user),
                        $user->plan_ends_on->lt(now()->startOfDay()) => PlanMail::ended($user),
                        default => PlanMail::endingSoon($user),
                    });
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
