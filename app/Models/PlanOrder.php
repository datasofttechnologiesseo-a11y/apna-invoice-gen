<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A subscription payment opened on the page. It becomes a PlanPayment once the money is taken. */
class PlanOrder extends Model
{
    protected $guarded = [];

    protected $casts = ['months' => 'integer', 'amount' => 'decimal:2', 'checked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function planPayment(): BelongsTo
    {
        return $this->belongsTo(PlanPayment::class);
    }

    /** Razorpay counts in paise. */
    public function paise(): int
    {
        return (int) round((float) $this->amount * 100);
    }
}
