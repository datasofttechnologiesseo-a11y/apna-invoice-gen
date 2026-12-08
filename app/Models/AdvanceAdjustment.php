<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of an advance set against an invoice. It books a receipt on the
 * invoice (payment_id) so the invoice's paid amount goes up, and carries the
 * share of the advance's tax that GSTR-1 Table 11B takes back.
 */
class AdvanceAdjustment extends Model
{
    protected $fillable = [
        'company_id', 'customer_advance_id', 'invoice_id', 'payment_id', 'adjusted_on',
        'amount', 'taxable_value', 'igst', 'cgst', 'sgst',
    ];

    protected $casts = [
        'adjusted_on' => 'date',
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
