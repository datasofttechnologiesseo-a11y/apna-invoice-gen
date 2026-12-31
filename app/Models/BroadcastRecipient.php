<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BroadcastRecipient extends Model
{
    public const LABELS = ['waiting' => 'Waiting', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed', 'unsure' => 'Not certain', 'skipped' => 'Left out'];

    protected $fillable = ['broadcast_id', 'user_id', 'status', 'note', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }
}
