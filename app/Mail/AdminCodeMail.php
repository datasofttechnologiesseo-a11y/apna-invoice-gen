<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The code that opens the admin panel. Sent at once, never queued. */
class AdminCodeMail extends Mailable
{
    public function __construct(public string $code, public string $ip) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code . ' is your Apna Invoice admin code');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp', with: [
            'code' => $this->code,
            'ttl' => (int) config('otp.ttl_minutes', 10),
            'heading' => 'Your admin code',
            'intro' => 'Enter this code to open the admin panel. It was asked for on ' . now('Asia/Kolkata')->format('d M Y, h:i A') . ' from the internet address ' . $this->ip . '.',
            'warning' => 'If this was not you, someone has your password. Change it now, and share this code with nobody.',
        ]);
    }
}
