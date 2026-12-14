<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id', 'product_id',
        'description', 'hsn_sac',
        'quantity', 'unit', 'rate', 'discount', 'amount',
        'gst_rate', 'cgst_amount', 'sgst_amount', 'igst_amount',
        'total', 'sort_order',
        'tax_category', 'cess_rate', 'cess_amount', 'cess_per_unit',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'rate' => 'decimal:2',
        'discount' => 'decimal:2',
        'amount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'cgst_amount' => 'decimal:2',
        'sgst_amount' => 'decimal:2',
        'igst_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'cess_rate' => 'decimal:3',
        'cess_amount' => 'decimal:2',
        'cess_per_unit' => 'decimal:4',
    ];

    /**
     * Taxable, nil rated, exempt or non-GST, as reported (a taxable line at
     * 0% is nil rated). See App\Support\TaxCategory.
     */
    public function taxCategory(): string
    {
        return \App\Support\TaxCategory::effective($this->tax_category ?? null, $this->gst_rate);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
