<?php

namespace App\Services\Reminders;

use App\Models\Invoice;
use App\Models\InvoiceReminder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ReminderService
{
    /** @var array<string, ReminderChannel> */
    private array $channels;

    public function __construct()
    {
        $this->channels = [
            'email'    => new EmailReminderChannel(),
            'whatsapp' => new WhatsAppReminderChannel(),
            'sms'      => new SmsReminderChannel(),
        ];
    }

    /**
     * Return days past due as a signed integer:
     *   positive  -> invoice is overdue (past the due date)
     *   zero      -> invoice is due today
     *   negative  -> invoice is not yet due (due date in future)
     *
     * We compute the difference with absolute=true and manually set the sign
     * so the result is stable across Carbon 2 vs Carbon 3 (which changed the
     * signed-diff convention in 2024).
     */
    public function daysPastDue(Invoice $invoice, ?CarbonInterface $asOf = null): int
    {
        $ref = ($asOf ?? Carbon::now())->copy()->startOfDay();
        $due = ($invoice->due_date ?? $invoice->invoice_date)->copy()->startOfDay();

        $days = (int) $ref->diffInDays($due, true);
        if ($ref->equalTo($due)) {
            return 0;
        }
        return $ref->greaterThan($due) ? $days : -$days;
    }

    /**
     * True if this invoice is currently eligible to receive reminders
     * (has a balance, is issued, not cancelled).
     */
    public function isEligible(Invoice $invoice): bool
    {
        return $invoice->finalized_at !== null
            && ! $invoice->isCancelled()
            && (float) $invoice->balance > 0;
    }

    /**
     * Has this invoice already received an auto-reminder at this threshold
     * on this channel? (Prevents duplicates across scheduler runs.)
     */
    public function alreadySentAutomatic(Invoice $invoice, string $channel, int $threshold): bool
    {
        return InvoiceReminder::where('invoice_id', $invoice->id)
            ->where('channel', $channel)
            // A reminder sent at a later stage covers the earlier ones: an
            // invoice first seen 11 days late gets one mail, not three.
            ->where('days_past_due', '>=', $threshold)
            ->where('trigger', 'auto')
            ->where('status', 'sent')
            ->exists();
    }

    /**
     * Send a reminder through the named channel. Logs the attempt regardless
     * of success. Returns the InvoiceReminder row.
     */
    public function send(Invoice $invoice, string $channel, string $trigger = 'manual', ?int $thresholdOverride = null): InvoiceReminder
    {
        $ch = $this->channels[$channel] ?? null;
        if (! $ch) {
            return $this->log($invoice, $channel, '', 'failed', 0, $trigger, "Unknown channel {$channel}");
        }

        // Refresh from DB before doing anything else. Eligibility was already
        // checked by callers, but a payment may have landed between that check
        // and this send. Re-verify so we never send "Balance Due" after paid.
        // A reminder for a paid bill costs the customer's trust.
        $invoice->refresh();
        if (! $this->isEligible($invoice)) {
            return $this->log($invoice, $channel, '', 'skipped', 0, $trigger, 'No reminder sent. This invoice has been paid or cancelled.');
        }

        if (! $ch->isAvailable()) {
            return $this->log($invoice, $channel, '', 'failed', 0, $trigger, "Reminders by {$channel} are not set up.");
        }

        $recipient = $ch->recipientFor($invoice);
        if (! $recipient) {
            return $this->log($invoice, $channel, '', 'failed', 0, $trigger, "No {$channel} contact saved for this customer.");
        }

        // A customer should not get more than a few reminders a day for one
        // bill, however often the button is pressed (web or app).
        if ($trigger === 'manual') {
            $cap = (int) config('reminders.manual_daily_cap', 5);
            $sentToday = InvoiceReminder::where('invoice_id', $invoice->id)
                ->where('trigger', 'manual')->where('status', 'sent')
                ->where('sent_at', '>=', now()->startOfDay())
                ->count();
            if ($cap > 0 && $sentToday >= $cap) {
                return $this->log($invoice, $channel, $recipient, 'failed', $this->daysPastDue($invoice), $trigger,
                    "{$cap} reminders have already been sent for this invoice today. Try again tomorrow.");
            }
        }

        // The mail is worded by the real days (a reminder before the due date
        // names the date, not "due today"); the log keeps the threshold the
        // automatic run is tracking, if any.
        $realDays = $this->daysPastDue($invoice);
        $ok = $ch->send($invoice, $realDays);

        return $this->log(
            $invoice,
            $channel,
            $recipient,
            $ok ? 'sent' : 'failed',
            $thresholdOverride ?? $realDays,
            $trigger,
            $ok ? null : "Reminder could not be sent. Try again later.",
        );
    }

    /**
     * Run automation for a single invoice — walks all configured thresholds
     * and sends if the invoice has hit a new threshold that hasn't been sent yet.
     *
     * Returns the list of newly-sent InvoiceReminder records.
     *
     * @return array<InvoiceReminder>
     */
    public function runAutomaticFor(Invoice $invoice): array
    {
        if (! config('reminders.enabled', true)) return [];
        if (! $this->isEligible($invoice)) return [];

        $days = $this->daysPastDue($invoice);
        $thresholds = collect(config('reminders.thresholds', []))
            ->filter(fn ($t) => $days >= (int) $t)
            ->sort()
            ->values();

        // Walk every channel that's enabled & available.
        $enabledChannels = collect(config('reminders.channels', []))
            ->filter(fn ($c) => ($c['enabled'] ?? false) === true)
            ->keys()
            ->filter(fn ($k) => isset($this->channels[$k]) && $this->channels[$k]->isAvailable());

        // Only the latest stage reached: an invoice already 11 days late when
        // first seen gets the 7-day reminder (worded "11 days overdue"), not
        // the 0-, 3- and 7-day ones in one go.
        $threshold = $thresholds->last();
        if ($threshold === null) {
            return [];
        }
        $sent = [];
        foreach ($enabledChannels as $channel) {
            if ($this->alreadySentAutomatic($invoice, $channel, (int) $threshold)) {
                continue;
            }
            // No email saved for the customer: the reason is noted once for
            // this stage, not again on every daily run. Once an email is
            // added, the reminder goes out on the next run.
            if (! $this->channels[$channel]->recipientFor($invoice)
                && InvoiceReminder::where('invoice_id', $invoice->id)
                    ->where('channel', $channel)
                    ->where('trigger', 'auto')
                    ->where('days_past_due', '>=', (int) $threshold)
                    ->exists()) {
                continue;
            }
            $sent[] = $this->send($invoice, $channel, 'auto', (int) $threshold);
        }

        return $sent;
    }

    private function log(Invoice $invoice, string $channel, string $recipient, string $status, int $days, string $trigger, ?string $error = null): InvoiceReminder
    {
        return InvoiceReminder::create([
            'invoice_id' => $invoice->id,
            'company_id' => $invoice->company_id,
            'channel' => $channel,
            'recipient' => $recipient,
            'status' => $status,
            'days_past_due' => $days,
            'trigger' => $trigger,
            'error' => $error,
            'sent_at' => now(),
        ]);
    }
}
