<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the owner that their password or email was changed, so that a change
 * they did not make is noticed. Sending never undoes or delays the change.
 */
class AccountSafetyMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(public string $heading, public array $lines, public string $button, public string $url) {}

    public static function passwordChanged(User $user): void
    {
        self::sendTo($user->email, new self('Your password was changed', [
            "Hello {$user->name},",
            'The password of your Apna Invoice account was changed on ' . self::indianTime() . '. Every other computer and phone has been signed out.',
            'If this was you, there is nothing to do. If it was not, set a new password now and reply to this email.',
        ], 'Set a new password', route('password.request')));
    }

    /** To the address that was replaced: the new one gets its own confirmation link. */
    public static function emailChanged(User $user, string $before): void
    {
        [$name, $domain] = array_pad(explode('@', (string) $user->email, 2), 2, '');
        self::sendTo($before, new self('Your sign-in email was changed', [
            "Hello {$user->name},",
            'The email of your Apna Invoice account was changed on ' . self::indianTime() . ' to ' . mb_substr($name, 0, 2) . "***@{$domain}. This address can no longer be used to sign in.",
            'If this was you, there is nothing to do. If it was not, reply to this email at once and we will help you get the account back.',
        ], 'Open Apna Invoice', route('login')));
    }

    private static function indianTime(): string
    {
        return now('Asia/Kolkata')->format('d M Y, h:i A');
    }

    private static function sendTo(?string $email, self $mail): void
    {
        if (blank($email)) {
            return;
        }
        try {
            Mail::to($email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
        }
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
