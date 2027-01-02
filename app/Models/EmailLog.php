<?php

namespace App\Models;

use App\Mail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email the site sent, or tried to send (App\Mail\Recording). */
class EmailLog extends Model
{
    public const UPDATED_AT = null;

    /** kind => [name, the emails of that kind]. */
    public const KINDS = [
        'code' => ['Sign-up code', [Mail\OtpEmail::class]],
        'welcome' => ['Getting started', [Mail\OnboardingEmail::class]],
        'confirm' => ['Email confirmation', [\Illuminate\Auth\Notifications\VerifyEmail::class]],
        'reset' => ['Password reset', [\Illuminate\Auth\Notifications\ResetPassword::class]],
        'safety' => ['Security notice', [Mail\AccountSafetyMail::class]],
        'plan' => ['Subscription', [Mail\PlanMail::class]],
        'message' => ['Message from admin', [Mail\BroadcastMail::class]],
        'backup' => ['Backup', [Mail\BackupMail::class]],
        'invite' => ['Team invitation', [Mail\TeamInviteMail::class]],
        'invoice' => ['Invoice to a customer', [Mail\InvoiceMail::class]],
        'quotation' => ['Quotation to a customer', [Mail\QuotationMail::class]],
        'reminder' => ['Payment reminder to a customer', [Mail\PaymentReminderMail::class]],
        'contact' => ['Contact form', [Mail\ContactMessage::class]],
        'admin_code' => ['Admin code', [Mail\AdminCodeMail::class]],
        'other' => ['Other', []],
    ];

    /** Sent by a user to their own customer. The text is between the two of them, so it is not kept. */
    public const TO_CUSTOMERS = ['invoice', 'quotation', 'reminder'];

    public const STATUSES = ['sent' => 'Sent', 'failed' => 'Not sent', 'sending' => 'Not finished', 'local' => 'Not sent, test mode'];

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Emails of the last day that did not go out. Nothing, and no fault, while the table is not there yet. */
    public static function failedLately(): int
    {
        return rescue(fn () => self::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(), 0, false);
    }

    public static function kindOf(?string $class): string
    {
        foreach (self::KINDS as $kind => [, $classes]) {
            if ($class && in_array($class, $classes, true)) {
                return $kind;
            }
        }

        return 'other';
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? 'Other';
    }

    public function toCustomer(): bool
    {
        return in_array($this->kind, self::TO_CUSTOMERS, true);
    }

    /** Why there is no text to show, or why a part of it is hidden. */
    public function bodyNote(): ?string
    {
        return match (true) {
            $this->toCustomer() => 'This is between the business and its customer, so the text is not kept.',
            $this->kind === 'message' => 'Written in Messages. Open it there to read the text.',
            $this->body === null => 'The text of this email was not kept.',
            in_array($this->kind, ['code', 'admin_code'], true) => 'The code is hidden, because it opens the account.',
            in_array($this->kind, ['reset', 'confirm', 'invite'], true) => 'The link is hidden, because it opens the account.',
            default => null,
        };
    }
}
