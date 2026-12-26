<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'gstin', 'company_id',
        'address_line1', 'address_line2', 'city', 'state_id', 'postal_code', 'country',
        'phone', 'email', 'credit_days', 'opening_balance', 'opening_balance_on',
    ];

    protected $casts = [
        'credit_days' => 'integer',
        'opening_balance' => 'decimal:2',
        'opening_balance_on' => 'date',
    ];

    // GSTINs are case-insensitive identifiers whose canonical form is upper
    // case (the checksum alphabet is 0-9A-Z). Normalise on write and on read
    // so invoices/PDFs always show the statutory form even for rows saved
    // before this cast existed.
    protected function gstin(): Attribute
    {
        return Attribute::make(
            get: fn (?string $v) => $v === null ? null : strtoupper($v),
            set: fn (?string $v) => $v === null ? null : strtoupper(trim($v)),
        );
    }

    /**
     * Free-text match on the four things a business actually looks a customer
     * up by: name, mobile, email, GSTIN.
     *
     * It lives on the model because both the customer list and the invoice
     * list search customers, and they had drifted - invoices matched name and
     * phone, the customer page matched name and email, so the same term found
     * different people depending on which screen you were standing on.
     *
     * Phone is normalised on both sides, because the number a shopkeeper
     * types ("+91 98765-43210") is almost never punctuated the way the one on
     * file is ("9876543210").
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        $digits = preg_replace('/\D/', '', $term);

        return $query->where(function (Builder $w) use ($term, $digits) {
            $w->whereLiteralLike('name', $term)
              ->orWhereLiteralLike('email', $term)
              ->orWhereLiteralLike('gstin', strtoupper($term))
              ->orWhereLiteralLike('phone', $term);

            // Four digits is the shortest fragment worth matching; below that
            // every customer with a phone number comes back.
            if (strlen($digits) >= 4) {
                $w->orWhereRaw(
                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone,''),' ',''),'-',''),'+',''),'(',''),')','') LIKE ?",
                    ["%{$digits}%"]
                );
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Why this customer cannot be deleted, or null if it can. Invoices and
     * quotations keep the customer they were made for; deleting one with a
     * quotation hit the database's foreign key and showed a server error.
     */
    public function deletionBlocker(): ?string
    {
        return match (true) {
            $this->invoices()->exists() => 'This customer has invoices and cannot be deleted.',
            \App\Models\Quotation::where('customer_id', $this->id)->exists() => 'This customer has quotations and cannot be deleted. Delete the quotations first.',
            // Deleting the customer took the advance with it, though its receipt
            // voucher was given and its tax may be in a filed return.
            \App\Services\CustomerAdvances::available() && \App\Models\CustomerAdvance::where('customer_id', $this->id)->exists()
                => 'This customer has advances recorded and cannot be deleted.',
            default => null,
        };
    }

    /**
     * What each customer owes (outstanding): the unpaid balance of their issued
     * invoices, the same figure as the ledger and Receivables aging. And the
     * oldest unpaid due date already past (oldest_overdue_due), for "overdue
     * n days". Used by the customer list on the website and in the app.
     */
    public function scopeWithDues($query, string $today)
    {
        return $query
            ->withSum(['invoices as outstanding' => fn ($q) => $q->whereIn('status', ['final', 'partially_paid'])], 'balance')
            ->withMin(['invoices as oldest_overdue_due' => fn ($q) => $q->whereIn('status', ['final', 'partially_paid'])->where('balance', '>', 0)
                ->whereRaw('DATE(' . Invoice::DUE_ON_SQL . ') < ?', [$today])], \Illuminate\Support\Facades\DB::raw(Invoice::DUE_ON_SQL));
    }
}
