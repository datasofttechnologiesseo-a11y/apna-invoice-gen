<?php

namespace App\Models;

use App\Support\MessageAudience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** One message from the admin to many users. Emails go out by themselves (messages:send); WhatsApp is sent by hand from its list. */
class Broadcast extends Model
{
    public const CHANNELS = ['email' => 'Email', 'whatsapp' => 'WhatsApp'];

    public const KINDS = ['account' => 'About their account', 'offer' => 'Offer, news or tips'];

    protected $fillable = ['channel', 'kind', 'subject', 'body', 'button_label', 'button_url', 'audience', 'created_by'];

    protected $casts = ['audience' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    protected $attributes = ['status' => 'draft'];

    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isEmail(): bool
    {
        return $this->channel === 'email';
    }

    public function isOffer(): bool
    {
        return $this->kind === 'offer';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function title(): string
    {
        return $this->subject ?: \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $this->body), 60);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'sending' => $this->isEmail() ? 'Sending' : 'In progress',
            'paused' => 'Paused, mail server problem',
            'stopped' => 'Stopped',
            default => 'Finished',
        };
    }

    /** {name} and {business} filled in for one person. */
    public function textFor(User $user, ?string $text = null): string
    {
        $business = $user->companies->sortBy('id')->first()?->name;

        return strtr($text ?? $this->body, ['{name}' => $user->name, '{business}' => $business ?: 'your business']);
    }

    /** The chat with the message typed in, or null without a usable number. */
    public function whatsAppLink(User $user): ?string
    {
        $digits = Invoice::whatsAppNumber($user->phone);
        $text = $this->textFor($user) . ($this->isOffer() ? "\n\nReply STOP if you do not want these messages." : '');

        return $digits ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($text) : null;
    }

    /** Write down who a draft is for. Done again each time the draft is saved. */
    public function fillRecipients(): int
    {
        return DB::transaction(function () {
            $this->recipients()->delete();
            MessageAudience::reachable(MessageAudience::pick($this->audience), $this->channel, $this->kind)
                ->select('users.id', 'users.phone')->chunkById(500, function ($users) {
                    BroadcastRecipient::insert($users->filter(fn ($u) => $this->isEmail() || Invoice::whatsAppNumber($u->phone))->map(fn ($u) => [
                        'broadcast_id' => $this->id, 'user_id' => $u->id, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now(),
                    ])->values()->all());
                }, 'users.id', 'id');

            return $this->recipients()->count();
        });
    }

    /** @return array<string, int> */
    public function totals(): array
    {
        return $this->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all()
            + array_fill_keys(array_keys(BroadcastRecipient::LABELS), 0);
    }

    /** Finished once nobody is waiting. */
    public function finishIfDone(): void
    {
        if ($this->status === 'sending' && ! $this->recipients()->whereIn('status', ['waiting', 'sending'])->exists()) {
            $this->forceFill(['status' => 'done', 'finished_at' => now()])->save();
        }
    }
}
