<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The whole database, every night. The admin overview says so when the last
// good copy is more than a day old.
Schedule::command('backup:database')
    ->dailyAt('01:30')
    ->withoutOverlapping(120)
    ->onOneServer();

// Payment reminder automation. Runs once a day at the hour configured in
// config/reminders.php. Uses withoutOverlapping to be safe on misconfigured
// schedulers (e.g. the cron firing twice).
Schedule::command('invoices:send-reminders')
    ->dailyAt(str_pad((string) config('reminders.send_hour', 8), 2, '0', STR_PAD_LEFT) . ':00')
    ->withoutOverlapping()
    ->onOneServer();

// Recurring invoices: today's draft copies, early, before the business opens.
Schedule::command('invoices:run-recurring')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->onOneServer();

// Weekly user data backup emails. Sunday morning — inbox arrival time that
// doesn't compete with Monday business emails and gives the user time to
// download before the week starts.
Schedule::command('backups:send-weekly')
    ->weeklyOn(0, '07:00') // 0 = Sunday
    ->withoutOverlapping()
    ->onOneServer();

// Activation/retention drip. Daily mid-morning send of day-1/3/7 nudges to
// users who signed up but haven't created their first invoice yet.
Schedule::command('emails:send-activation')
    ->dailyAt('09:30')
    ->withoutOverlapping()
    ->onOneServer();

// Lighter copies of article covers. A cover uploaded in the admin gets its
// copies at once; this picks up the older ones.
Schedule::command('blog:images')
    ->dailyAt('02:15')
    ->withoutOverlapping()
    ->onOneServer();

// Every confirmed subscription payment has our GST invoice.
Schedule::command('plan:invoices')
    ->dailyAt('09:30')
    ->withoutOverlapping()
    ->onOneServer();

// Online payments that neither the page nor Razorpay's message reported to us.
Schedule::command('plan:orders')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->onOneServer();

// Plan renewal reminders, a few days before the end.
Schedule::command('plan:emails')
    ->dailyAt('10:00')
    ->withoutOverlapping()
    ->onOneServer();

// Messages an admin has started (Admin, Messages): a few emails each minute.
Schedule::command('messages:send')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->onOneServer();

// DPDP erasure completion. Daily sweep that hard-deletes depersonalised
// accounts once their retained GST records have aged past the retention window,
// so personal data is never kept longer than the law requires.
Schedule::command('accounts:purge-erased')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer();

// Entries made without internet: the record of what was already saved is
// needed only until the device has had its answer.
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('offline_entries')->where('created_at', '<', now()->subDays(90))->delete())
    ->name('offline:prune')
    ->dailyAt('03:50')
    ->onOneServer();

// The list in Admin, Emails.
Schedule::call(fn () => \App\Models\EmailLog::where('created_at', '<', now()->subDays((int) config('admin.email_days')))->delete())
    ->name('emails:prune')
    ->dailyAt('03:55')
    ->onOneServer();

// Note: database sessions are garbage-collected automatically via the session
// lottery in config/session.php (default 2/100 requests), so we don't schedule
// an explicit prune command. If session volume ever becomes an issue, add
// `delete from sessions where last_activity < (unix_timestamp() - 172800)`
// as a daily DB job.
