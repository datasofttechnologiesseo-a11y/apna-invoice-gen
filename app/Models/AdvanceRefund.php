<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of an advance paid back to the customer because no invoice followed,
 * with its refund voucher (Rule 51 CGST Rules). For services the tax on it
 * comes off GSTR-1 Table 11, as an adjustment does.
 */
class AdvanceRefund extends Model
{
    protected $fillable = [
        'company_id', 'customer_advance_id', 'voucher_number', 'refunded_on', 'amount', 'method',
        'reference_number', 'taxable_value', 'igst', 'cgst', 'sgst', 'reason',
    ];

    protected $casts = [
        'refunded_on' => 'date',
        'amount' => 'decimal:2',
        'taxable_value' => 'decimal:2',
        'igst' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
    ];

    public function advance(): BelongsTo
    {
        return $this->belongsTo(CustomerAdvance::class, 'customer_advance_id');
    }

    public function totalTax(): float
    {
        return round((float) $this->igst + (float) $this->cgst + (float) $this->sgst, 2);
    }

    public function methodLabel(): string
    {
        return config('payment_methods.methods.' . $this->method . '.label', ucfirst((string) $this->method));
    }
}
