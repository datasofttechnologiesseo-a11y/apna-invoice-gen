<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\RecurringInvoice;
use App\Services\InvoiceCopier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Makes the drafts of recurring invoices that are due. A day the server
 * missed is caught up (up to twelve drafts a schedule a run), each dated
 * its own day. Nothing is issued or sent: the business does that.
 */
class RunRecurringInvoices extends Command
{
    protected $signature = 'invoices:run-recurring';

    protected $description = 'Create the draft invoices of recurring schedules that are due';

    public function handle(InvoiceCopier $copier): int
    {
        if (! RecurringInvoice::available()) {
            return self::SUCCESS;
        }
        $today = Carbon::today();
        $made = 0;
        $failed = 0;
        // Ids first: walking the query in pages while each run moves rows out
        // of "due" would skip some of them.
        $ids = RecurringInvoice::where('active', true)->whereDate('next_on', '<=', $today)->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            try {
                $made += $this->runOne($id, $copier, $today);
            } catch (\Throwable $e) {
                // One bad schedule must not stop the others.
                $failed++;
                report($e);
            }
        }
        $this->info("{$made} draft invoice(s) made." . ($failed ? " {$failed} schedule(s) failed." : ''));

        return self::SUCCESS;
    }

    /**
     * One schedule, one draft at a time. Each draft and the move of next_on
     * commit together under a row lock, so a crash, a second run started by
     * hand or a double submit never makes the same date twice.
     */
    private function runOne(int $id, InvoiceCopier $copier, Carbon $today): int
    {
        $made = 0;
        for ($i = 0; $i < 12; $i++) {
            $done = DB::transaction(function () use ($id, $copier, $today, &$made) {
                $r = RecurringInvoice::whereKey($id)->lockForUpdate()->first();
                if (! $r || ! $r->active || $r->next_on->gt($today)) {
                    return true;
                }
                if ($r->finished()) {
                    $r->forceFill(['active' => false])->save();

                    return true;
                }
                $source = $r->source()->with(['items', 'company', 'customer'])->first();
                if (! $source || $source->isCancelled() || ! $source->customer) {
                    $r->forceFill(['active' => false])->save();

                    return true;
                }
                $on = $r->next_on->copy();
                // Already made for this date (the schedule was saved again).
                if ($r->last_run_on && $r->last_run_on->gte($on)) {
                    $r->forceFill(['next_on' => $r->after($on)])->save();

                    return false;
                }
                if ($r->company->isBooksLockedOn($on->toDateString())) {
                    $r->forceFill(['next_on' => $r->after($on)])->save();

                    return false;
                }
                $draft = $copier->draftFrom($source, $r->user_id, $on);
                AuditLog::record('invoice.recurring_draft',
                    "Draft #{$draft->id} made from recurring invoice " . $source->displayNumber() . ' for ' . $on->format('d M Y'), $draft);
                $r->forceFill(['last_run_on' => $on, 'runs' => $r->runs + 1, 'next_on' => $r->after($on)]);
                if ($r->finished()) {
                    $r->active = false;
                }
                $r->save();
                $made++;

                return false;
            });
            if ($done) {
                break;
            }
        }

        return $made;
    }
}
