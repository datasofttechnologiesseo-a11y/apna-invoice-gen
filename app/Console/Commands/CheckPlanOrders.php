<?php

namespace App\Console\Commands;

use App\Models\PlanOrder;
use App\Services\OnlinePayments;
use App\Services\Razorpay;
use Illuminate\Console\Command;

/**
 * Every five minutes: payments the page and Razorpay's message both missed.
 * Orders opened in the last hour each time, older ones once an hour for three
 * days, or a month if Razorpay has signed for a payment. We are emailed about one
 * that is paid and still not confirmed after an hour.
 * With --test: whether the keys work from this server.
 */
class CheckPlanOrders extends Command
{
    protected $signature = 'plan:orders {--test : Only check that Razorpay accepts this server}';

    protected $description = 'Start subscriptions whose online payment was not reported to us';

    public function handle(OnlinePayments $online, Razorpay $razorpay): int
    {
        if (! Razorpay::ready()) {
            $this->warn(Razorpay::testKeyOnLive() ? 'RAZORPAY_KEY_ID is a test key, so online payment is off on the live site.' : 'Razorpay is not set up (RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET), so online payment is off.');

            return $this->option('test') ? self::FAILURE : self::SUCCESS;
        }
        if ($this->option('test')) {
            $problem = $razorpay->problem();
            $problem ? $this->error($problem) : $this->info('Razorpay accepts this server.' . (config('billing.razorpay_webhook_secret') ? '' : ' RAZORPAY_WEBHOOK_SECRET is not set.'));

            return $problem ? self::FAILURE : self::SUCCESS;
        }

        $started = 0;
        PlanOrder::where('status', 'open')
            ->where(fn ($q) => $q->where('opened_at', '>', now()->subDays(3))->orWhere('signed_at', '>', now()->subDays(30)))
            ->where(fn ($q) => $q->where('opened_at', '>', now()->subHour())->orWhere('signed_at', '>', now()->subHours(3))->orWhereNull('checked_at')->orWhere('checked_at', '<', now()->subHour()))
            ->orderByRaw('checked_at is not null')->orderBy('checked_at')->limit(50)->get()
            ->each(function (PlanOrder $order) use ($online, &$started) {
                $started += rescue(fn () => $online->check($order)) ? 1 : 0;
            });
        OnlinePayments::needingUs()->where('status', 'open')->whereNull('alerted_at')->limit(20)->get()
            ->each(fn (PlanOrder $order) => $online->askUs($order, 'Razorpay could not be asked about it for an hour'));
        // Windows that were only looked at.
        PlanOrder::where('status', 'open')->whereNull('signed_at')->where('opened_at', '<', now()->subDays(30))->delete();
        $this->info("{$started} started.");

        return self::SUCCESS;
    }
}
