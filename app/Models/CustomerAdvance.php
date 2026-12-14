<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money received from a customer before the invoice, with its receipt
 * voucher (Rule 50 CGST Rules). For services the GST on it is due now
 * (s.13(2) CGST Act) and is reported in GSTR-1 Table 11A; for goods no tax
 * is due on an advance (Notification 66/2017-CT), so none is worked out.
 * Later it is adjusted against invoices of the same customer.
 */
class CustomerAdvance extends Model
{
    public const KINDS = ['services' => 'Services', 'goods' => 'Goods'];

    protected $fillable = [
        'user_id', 'company_id', 'customer_id', 'voucher_number', 'received_on', 'amount',
        'method', 'reference_number', 'supply_kind', 'description', 'gst_rate',
        'place_of_supply_state_id', 'is_interstate', 'taxable_value', 'igst', 'cgst', 'sgst', 'notes',
    ];

    protected $casts = [
        'received_on' => 'date',
        'amount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'is_interstate' => 'boolean',
        'taxable_value' => 'decimal:2',
        'igst' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_state_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AdvanceAdjustment::class)->orderBy('adjusted_on')->orderBy('id');
    }

    /** Parts paid back to the customer (Rule 51 refund vouchers). */
    public function refunds(): HasMany
    {
        return $this->hasMany(AdvanceRefund::class)->orderBy('refunded_on')->orderBy('id');
    }

    public function refundedAmount(): float
    {
        if (! \App\Services\CustomerAdvances::refundsAvailable()) {
            return 0.0;
        }

        return round((float) ($this->relationLoaded('refunds')
            ? $this->refunds->sum('amount')
            : $this->refunds()->sum('amount')), 2);
    }

    public function isServices(): bool
    {
        return $this->supply_kind !== 'goods';
    }

    public function totalTax(): float
    {
        return round((float) $this->igst + (float) $this->cgst + (float) $this->sgst, 2);
    }

    public function adjustedAmount(): float
    {
        return round((float) ($this->relationLoaded('adjustments')
            ? $this->adjustments->sum('amount')
            : $this->adjustments()->sum('amount')), 2);
    }

    /** What is left to adjust against invoices or pay back. */
    public function remaining(): float
    {
        return max(0.0, round((float) $this->amount - $this->adjustedAmount() - $this->refundedAmount(), 2));
    }

    public function methodLabel(): string
    {
        return config('payment_methods.methods.' . $this->method . '.label', ucfirst((string) $this->method));
    }

    /** "SGST" or "UTGST", by the place of supply (as on invoices). */
    public function stateTaxLabel(): string
    {
        return $this->placeOfSupply?->is_union_territory ? 'UTGST' : 'SGST';
    }

    /**
     * The tax inside an advance received for services, tax included in the
     * amount (the amount received is the value plus tax). Each head is worked
     * out on the value as on an invoice, and the value is what is left after
     * the tax, so value + tax is exactly the money received.
     *
     * @return array{taxable_value: float, igst: float, cgst: float, sgst: float}
     */
    public static function taxOn(float $amount, float $rate, bool $interstate, bool $services): array
    {
        $amount = round($amount, 2);
        if (! $services || $rate <= 0) {
            return ['taxable_value' => $amount, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        }
        $value = round($amount * 100 / (100 + $rate), 2);
        if ($interstate) {
            $igst = round($value * $rate / 100, 2);

            return ['taxable_value' => round($amount - $igst, 2), 'igst' => $igst, 'cgst' => 0.0, 'sgst' => 0.0];
        }
        $half = round($value * $rate / 200, 2);

        return ['taxable_value' => round($amount - 2 * $half, 2), 'igst' => 0.0, 'cgst' => $half, 'sgst' => $half];
    }
}
