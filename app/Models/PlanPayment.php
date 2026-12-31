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
        'invoice_date' => 'date',
        'billing' => 'array',
    ];

    /** How months added by an admin were paid for. */
    public const PAID_BY = ['cash' => 'Cash', 'bank' => 'Bank transfer', 'none' => 'No charge'];

    /** "UPI reference 123456789012", "Cash", "Month earned by referring friends". */
    public function paidWith(): string
    {
        return $this->upi_reference ? 'UPI reference ' . $this->upi_reference : (self::PAID_BY[$this->paid_by] ?? 'Month earned by referring friends');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The number on its payment receipt. */
    public function receiptNumber(): string
    {
        return 'AIS-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** The document given for it: "GST invoice", or "receipt" where none was issued. */
    public function documentLabel(): string
    {
        return $this->invoice_number ? 'GST invoice' : 'receipt';
    }

    public function documentFile(): string
    {
        return 'Apna-Invoice-' . ($this->invoice_number ? 'GST-invoice-' . str_replace('/', '-', $this->invoice_number) : 'receipt-' . $this->receiptNumber()) . '.pdf';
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
