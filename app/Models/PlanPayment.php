<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment for the monthly plan: made on the page through Razorpay, reported by the customer, or added by an admin. */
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
        'refunded_on' => 'date',
        'billing' => 'array',
    ];

    /** How months added by an admin were paid for. */
    public const PAID_BY = ['cash' => 'Cash', 'bank' => 'Bank transfer', 'none' => 'No charge'];

    private const METHODS = ['upi' => 'UPI', 'card' => 'Card', 'netbanking' => 'Net banking', 'wallet' => 'Wallet'];

    /** "UPI", "Card": how a payment on the page was made. */
    public function methodLabel(): string
    {
        return self::METHODS[$this->gateway_method] ?? 'Online payment';
    }

    /** "UPI reference 123456789012", "Card, payment ID pay_AbC", "Cash", "Month earned by referring friends". */
    public function paidWith(): string
    {
        if ($this->gateway_payment_id) {
            return $this->methodLabel() . ', payment ID ' . $this->gateway_payment_id;
        }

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

    public function creditNoteFile(): string
    {
        return 'Apna-Invoice-GST-credit-note-' . str_replace('/', '-', (string) $this->credit_note_number) . '.pdf';
    }

    /**
     * Only the last period can be taken back, so the ones after it never move.
     * Months earned by referring friends were not paid for.
     */
    public function canRefund(): bool
    {
        return $this->status === 'approved' && ((float) $this->amount > 0 || $this->paid_by !== null)
            && (! $this->user || $this->user->plan_ends_on?->toDateString() === $this->ends_on?->toDateString());
    }

    /** The last day the customer may change their mind. Null for a length that is not refunded. */
    public function refundableUntil(): ?\Illuminate\Support\Carbon
    {
        return $this->months >= config('billing.refund_from_months') ? $this->created_at->copy()->addDays((int) config('billing.refund_days'))->endOfDay() : null;
    }

    public function statusLabel(): string
    {
        return ['pending' => 'Being checked', 'approved' => 'Confirmed', 'rejected' => 'Not found', 'refunded' => (float) $this->amount > 0 ? 'Refunded' : 'Cancelled'][$this->status] ?? $this->status;
    }

    public function periodLabel(): string
    {
        return $this->months === 1 ? '1 month' : $this->months . ' months';
    }
}
