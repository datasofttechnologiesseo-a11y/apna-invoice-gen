<?php

namespace App\Mail;

use App\Models\Broadcast;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/** A message written in the admin, for one person. */
class BroadcastMail extends Mailable
{
    public function __construct(public Broadcast $broadcast, public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->broadcast->textFor($this->user, $this->broadcast->subject), replyTo: [config('contacts.email')]);
    }

    /** Only offers can be unsubscribed from. The address is signed without the host, so http or www does not matter. */
    public static function unsubscribeUrl(User $user): string
    {
        return rtrim(config('app.url'), '/') . URL::signedRoute('email.unsubscribe', ['user' => $user->id], absolute: false);
    }

    public function headers(): Headers
    {
        return new Headers(text: $this->broadcast->isOffer() ? [
            'List-Unsubscribe' => '<' . self::unsubscribeUrl($this->user) . '>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ] : []);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.broadcast', text: 'emails.broadcast-text', with: [
            'heading' => $this->broadcast->textFor($this->user, $this->broadcast->subject),
            'paragraphs' => preg_split('/\R{2,}/', trim($this->broadcast->textFor($this->user))),
            'unsubscribe' => $this->broadcast->isOffer() ? self::unsubscribeUrl($this->user) : null,
        ]);
    }
}
