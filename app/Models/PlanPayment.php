<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A UPI payment for the monthly plan, as the customer reported it. */
class PlanPayment extends Model
{
    protected $fillable = ['months', 'amount', 'upi_reference'];

    protected $casts = [
        'months' => 'integer',
        'amount' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The number on its payment receipt. */
    public function receiptNumber(): string
    {
        return 'AIS-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string
    {
        return ['pending' => 'Being checked', 'approved' => 'Confirmed', 'rejected' => 'Not found'][$this->status] ?? $this->status;
    }

    public function periodLabel(): string
    {
        return $this->months === 1 ? '1 month' : $this->months . ' months';
    }
}
