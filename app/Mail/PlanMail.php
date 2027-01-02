<?php

namespace App\Mail;

use App\Http\Controllers\PlanController;
use App\Models\PlanPayment;
use App\Models\User;
use App\Services\PlanInvoice;
use App\Services\PlanService;
use App\Services\ReferralRewards;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Every email about the monthly plan: a heading, a few lines and one button. */
class PlanMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(public string $heading, public array $lines, public string $button, public string $url, public ?PlanPayment $receiptFor = null) {}

    public static function toCheck(PlanPayment $p): self
    {
        return new self("Plan payment to check: ₹{$p->amount}", [
            "{$p->user->name} ({$p->user->email}) reported a UPI payment of ₹{$p->amount} for {$p->periodLabel()}.",
            "UPI reference number: {$p->upi_reference}",
            'Look for it in the bank account, then confirm it.',
        ], 'Open plan payments', route('admin.plan-payments.index'));
    }

    public static function received(PlanPayment $p, bool $open): self
    {
        return new self('We have your payment details', [
            "Hello {$p->user->name},",
            "You reported a payment of ₹{$p->amount} for {$p->periodLabel()} (UPI reference {$p->upi_reference}).",
            $open ? 'We are matching it with our bank account. You can issue invoices and make quotations in the meantime.'
                : 'We are matching it with our bank account. Your subscription starts as soon as it is confirmed.',
            'We will email you the dates and a ' . (PlanInvoice::ready() ? 'GST invoice' : 'receipt') . '.',
        ], 'See its progress', route('plan.index'));
    }

    public static function confirmed(PlanPayment $p): self
    {
        return new self('Your Apna Invoice subscription is active', [
            "Hello {$p->user->name},",
            match ($p->paid_by) {
                'none' => "We have added {$p->periodLabel()} to your subscription at no charge.",
                'cash' => "We received your cash payment of ₹{$p->amount}.",
                'bank' => "We received your payment of ₹{$p->amount} by bank transfer.",
                default => "We received your payment of ₹{$p->amount} ({$p->paidWith()}).",
            },
            "This period runs from {$p->starts_on->format('d M Y')} to {$p->ends_on->format('d M Y')}." . ((float) $p->amount > 0 ? " Your {$p->documentLabel()} is attached." : ''),
        ], 'Open your subscription', route('plan.index'), $p);
    }

    /** To us: money came in, but no subscription could be started for it. */
    public static function needsUs(\App\Models\PlanOrder $o, string $why): self
    {
        return new self("Online payment to look at: ₹{$o->amount}", [
            "A payment for a subscription started none, because {$why}.",
            "Asked for: ₹{$o->amount}. Razorpay payment ID: {$o->gateway_payment_id}",
            'Look it up in the Razorpay dashboard, under Transactions. Refund it there, or add the months to the account by hand.',
        ], 'Open subscription payments', route('admin.plan-payments.index'));
    }

    /** To us: returned in the Razorpay dashboard, or disputed by the customer. */
    public static function takenBack(PlanPayment $p, bool $disputed): self
    {
        return new self(($disputed ? 'Disputed' : 'Refunded in Razorpay') . ": ₹{$p->amount}", [
            $disputed ? "The bank of {$p->user?->name} disputes the payment {$p->gateway_payment_id}. Answer it in the Razorpay dashboard, under Disputes."
                : "The payment {$p->gateway_payment_id} of {$p->user?->name} was refunded outside Apna Invoice.",
            "Their subscription still runs until {$p->ends_on->format('d M Y')}."
                . ($disputed ? ' If the money is taken back, press Refund on the payment.' : ' Press Refund on the payment to end it and make the GST credit note. Money already returned is not sent again.'),
        ], 'Open subscription payments', route('admin.plan-payments.index', ['status' => 'approved']));
    }

    /** To us: a refund that Razorpay accepted and could not complete. */
    public static function refundFailed(PlanPayment $p): self
    {
        return new self("Refund did not go through: ₹{$p->amount}", [
            "The refund of payment {$p->gateway_payment_id}" . ($p->user ? " to {$p->user->name}" : '') . ' did not reach them. The money is back in your Razorpay balance.',
            'Open the payment in the Razorpay dashboard and refund it again there, or send the money from your bank.',
            $p->status === 'refunded' ? 'Apna Invoice already shows it as refunded, with its credit note, so nothing needs to be changed here.' : 'Apna Invoice still shows it as paid.',
        ], 'Open subscription payments', route('admin.plan-payments.index', ['status' => 'refunded']));
    }

    /** For a payment confirmed before its invoice could be issued. */
    public static function invoice(PlanPayment $p): self
    {
        return new self('GST invoice for your Apna Invoice subscription', [
            "Hello {$p->user->name},",
            "The GST invoice {$p->invoice_number} for your payment of ₹{$p->amount} is attached.",
            'You can also download it on the Subscription page.',
        ], 'Open your subscription', route('plan.index'), $p);
    }

    public static function refunded(PlanPayment $p): self
    {
        $end = $p->user->plan_ends_on;

        return new self((float) $p->amount > 0 ? "Your refund of ₹{$p->amount}" : 'A change to your Apna Invoice subscription', array_values(array_filter([
            "Hello {$p->user->name},",
            (float) $p->amount > 0
                ? "We have returned ₹{$p->amount} for {$p->periodLabel()} of Apna Invoice" . ($p->refund_reference ? ", reference {$p->refund_reference}" : '') . '. Your bank may take a few days to show it.'
                : "We have taken back {$p->periodLabel()} that were added to your subscription.",
            "Reason: {$p->refund_reason}",
            $p->credit_note_number ? "The GST credit note {$p->credit_note_number} is attached." : null,
            match (true) {
                $end === null => 'Your account has no subscription now. Old invoices, reports and downloads stay open.',
                $end->gte(now()->startOfDay()) => 'Your subscription now runs until ' . $end->format('d M Y') . '.',
                default => 'Your subscription ended on ' . $end->format('d M Y') . '. Old invoices, reports and downloads stay open.',
            },
        ])), 'Open your subscription', route('plan.index'), $p);
    }

    public static function notFound(PlanPayment $p): self
    {
        return new self('We could not find your plan payment', array_values(array_filter([
            "Hello {$p->user->name},",
            "We could not find a payment of ₹{$p->amount} with UPI reference {$p->upi_reference}.",
            $p->note,
            'If the amount left your account, reply with a screenshot of the payment and we will look again. If the number was typed wrongly, send the right one from your plan page.',
        ])), 'Open your plan', route('plan.index'));
    }

    public static function endingSoon(User $user): self
    {
        $months = ReferralRewards::monthsLeft($user);

        return new self('Your Apna Invoice subscription ends on ' . $user->plan_ends_on->format('d M Y'), array_values(array_filter([
            "Hello {$user->name},",
            'Renew it before then to keep issuing invoices and making quotations. The new period starts after the current one, so you lose no days.',
            $months ? 'You have ' . $months . ' ' . \Illuminate\Support\Str::plural('month', $months) . ' from referring friends. Start it on the plan page and there is nothing to pay for it.' : null,
            'Your invoices, reports and downloads stay open either way.',
        ])), 'Renew now', route('plan.index'));
    }

    /** The day after the last one. */
    public static function ended(User $user): self
    {
        return new self('Your Apna Invoice subscription ended on ' . $user->plan_ends_on->format('d M Y'), [
            "Hello {$user->name},",
            'Renew it to issue invoices and make quotations again. The new period starts on the day you pay.',
            'You can still save drafts, and your old invoices, reports, returns and downloads stay open.',
        ], 'Renew now', route('plan.index'));
    }

    public static function friendCounted(User $user, User $friend): self
    {
        $all = ReferralRewards::friends();
        $n = ReferralRewards::towardsNext($user);
        $earned = $n === 0;

        return new self($earned ? 'You have earned 1 month of Apna Invoice' : "{$n} of {$all} friends have joined with your code", [
            "Hello {$user->name},",
            "{$friend->name} signed up with your referral code and has issued their first invoice.",
            $earned
                ? "That makes {$all} friends, so you get 1 month of the plan at no charge. Start it when you need it, on the plan page."
                : ($all - $n) . ' more and you get 1 month of the plan at no charge.',
        ], $earned ? 'Open your plan' : 'See your referrals', route($earned ? 'plan.index' : 'referrals.index'));
    }

    /** To accounts registered before 2027, shortly before their open months end. */
    public static function earlyEnding(User $user): self
    {
        $until = PlanService::earlyUntil($user);

        return new self('Subscribe by ' . $until->format('d M Y') . ' to go on billing', [
            "Hello {$user->name},",
            "You registered early, so Apna Invoice has cost you nothing so far. That runs until {$until->format('d M Y')}.",
            "From {$until->copy()->addDay()->format('d M Y')} a subscription is needed to issue new invoices and make new quotations. It is ₹" . config('billing.price') . ' a month, GST included, paid ' . config('billing.pay_by') . '. ' . config('billing.yearly_text'),
            'If you subscribe now, your months still start on ' . $until->copy()->addDay()->format('d M Y') . ', so you lose nothing by paying early.',
            'Your old invoices, reports, returns and downloads stay open either way.',
        ], 'Subscribe', route('plan.index'));
    }

    private static function howToPay(): string
    {
        return \App\Services\Razorpay::ready() ? 'Pay ' . config('billing.pay_by') . ' on the Subscription page, and you can go on at once.' : 'Pay by UPI, enter the reference number, and you can go on at once.';
    }

    /** The day after. */
    public static function earlyOver(User $user): self
    {
        return new self('Subscribe to continue invoicing', [
            "Hello {$user->name},",
            PlanService::earlyOverMessage(PlanService::earlyUntil($user)) . ' A subscription is now needed to issue new invoices and make new quotations.',
            'It is ₹' . config('billing.price') . ' a month, GST included. ' . config('billing.yearly_text') . ' ' . self::howToPay(),
            'You can still save drafts, and your old invoices, reports, returns and downloads stay open.',
        ], 'Subscribe', route('plan.index'));
    }

    /** Sent by an admin, to an account that has used what came with it. */
    public static function usedUp(User $user): self
    {
        return new self('Subscribe to continue invoicing', [
            "Hello {$user->name},",
            'You have issued the ' . config('billing.included_invoices') . ' invoices that come with your Apna Invoice account. A subscription is needed to issue more.',
            'It is ₹' . config('billing.price') . ' a month, GST included. ' . config('billing.yearly_text') . ' ' . self::howToPay(),
            'You can still save drafts, and your old invoices, reports, returns and downloads stay open.',
        ], 'Subscribe', route('plan.index'));
    }

    public static function introduced(User $user): self
    {
        $price = config('billing.price');
        $until = PlanService::earlyUntil($user);

        return new self('A change to Apna Invoice pricing', [
            "Hello {$user->name},",
            "Apna Invoice now has a monthly subscription of ₹{$price}, GST included. You registered early, so you pay nothing until {$until->format('d M Y')} and can make as many invoices and quotations as you like.",
            "From {$until->copy()->addDay()->format('d M Y')} a subscription is needed to issue new invoices and make new quotations.",
            ReferralRewards::offer(),
            'Everything you have made stays yours. Old invoices, reports, returns and downloads stay open without a subscription.',
        ], 'See the subscription', route('plan.index'));
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $p = $this->receiptFor;
        if ($p?->status === 'refunded') {
            return $p->credit_note_number
                ? [Attachment::fromData(fn () => PlanController::creditNotePdf($p)->output(), $p->creditNoteFile())->withMime('application/pdf')]
                : [];
        }

        return $p && (float) $p->amount > 0
            ? [Attachment::fromData(fn () => PlanController::receiptPdf($p)->output(), $p->documentFile())->withMime('application/pdf')]
            : [];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading, replyTo: [config('billing.email')]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.plan');
    }
}
