<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/** Money received that is not from a sale (config/receipt_categories.php). */
class OtherReceipt extends Model
{
    protected $fillable = [
        'user_id', 'company_id', 'received_on', 'category', 'party_name', 'description', 'amount', 'method', 'reference_number',
    ];

    protected $casts = ['received_on' => 'date', 'amount' => 'decimal:2'];

    private static ?bool $available = null;

    /** The table exists (false until its migration has run). */
    public static function available(): bool
    {
        return self::$available ??= Schema::hasTable('other_receipts');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function categoryLabel(): string
    {
        return config('receipt_categories.' . $this->category . '.label', 'Other income');
    }

    public function isIncome(): bool
    {
        return (bool) config('receipt_categories.' . $this->category . '.income', false);
    }

    /** Only the kinds that add to the profit. */
    public function scopeIncome(Builder $q): Builder
    {
        return $q->whereIn('category', array_keys(array_filter(config('receipt_categories'), fn ($c) => $c['income'])));
    }

    /** Leaves out the business's own money moving between its accounts. */
    public function scopeNewMoney(Builder $q): Builder
    {
        return $q->whereNotIn('category', array_keys(array_filter(config('receipt_categories'), fn ($c) => ! empty($c['internal']))));
    }
}
