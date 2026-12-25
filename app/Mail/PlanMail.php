<?php

namespace App\Mail;

use App\Models\PlanPayment;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Every email about the monthly plan: a heading, a few lines and one button. */
class PlanMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(public string $heading, public array $lines, public string $button, public string $url) {}

    public static function toCheck(PlanPayment $p): self
    {
        return new self("Plan payment to check: ₹{$p->amount}", [
            "{$p->user->name} ({$p->user->email}) reported a UPI payment of ₹{$p->amount} for {$p->periodLabel()}.",
            "UPI reference number: {$p->upi_reference}",
            'Look for it in the bank account, then confirm it.',
        ], 'Open plan payments', route('admin.plan-payments.index'));
    }

    public static function confirmed(PlanPayment $p): self
    {
        return new self('Your Apna Invoice plan is active', [
            "Hello {$p->user->name},",
            "We received your payment of ₹{$p->amount} (UPI reference {$p->upi_reference}).",
            "Your plan runs from {$p->starts_on->format('d M Y')} to {$p->ends_on->format('d M Y')}.",
        ], 'Open your plan', route('plan.index'));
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
        return new self('Your Apna Invoice plan ends on ' . $user->plan_ends_on->format('d M Y'), [
            "Hello {$user->name},",
            'Renew it before then to keep issuing invoices and making quotations. The new period starts after the current one, so you lose no days.',
            'Your invoices, reports and downloads stay open either way.',
        ], 'Renew the plan', route('plan.index'));
    }

    public static function introduced(User $user): self
    {
        $price = config('billing.price');
        $invoices = config('billing.included_invoices');
        $quotations = config('billing.included_quotations');
        $until = PlanService::earlyUntil($user)?->format('d M Y');

        return new self('A change to Apna Invoice pricing', [
            "Hello {$user->name},",
            "Apna Invoice now has a monthly plan of ₹{$price}, GST included. You registered early, so you pay nothing until {$until}.",
            "After that date the plan is needed for new invoices once an account has issued {$invoices}, and for new quotations once it has made {$quotations}.",
            'Everything you have made stays yours. Old invoices, reports, returns and downloads stay open without a plan.',
        ], 'See the plan', route('plan.index'));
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
