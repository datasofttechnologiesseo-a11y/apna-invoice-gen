<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Money received from a customer, or paid to a vendor, against the opening
 * balance they started with here (not against an invoice).
 */
class OpeningBalancePayment extends Model
{
    protected $fillable = ['company_id', 'party_type', 'party_id', 'paid_on', 'amount', 'method', 'reference_number'];

    protected $casts = [
        'paid_on' => 'date',
        'amount' => 'decimal:2',
    ];

    public function methodLabel(): string
    {
        return config('payment_methods.methods.' . $this->method . '.label', ucfirst((string) $this->method));
    }
}
