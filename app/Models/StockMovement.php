<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One change to an item's stock: signed quantity (+ in, - out), the day it
 * happened and the document behind it (an invoice, a purchase invoice, or a
 * manual adjustment with a reason).
 */
class StockMovement extends Model
{
    public const KINDS = [
        'sale' => 'Sold',
        'sale_cancelled' => 'Sale cancelled',
        'purchase' => 'Purchased',
        'sale_return' => 'Sales return',
        'purchase_return' => 'Returned to supplier',
        'adjustment' => 'Adjustment',
    ];

    protected $fillable = [
        'company_id', 'product_id', 'user_id', 'moved_on', 'quantity', 'kind', 'source_type', 'source_id', 'note',
    ];

    protected $casts = [
        'moved_on' => 'date',
        'quantity' => 'decimal:3',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Movements in the books by a day. A purchase or supplier's note that was
     * booked later than its own date (its month was locked) comes in on the
     * day it was booked, as its cost does in the P&L.
     */
    public function scopeInBooksBy(\Illuminate\Database\Eloquent\Builder $query, string $day): void
    {
        $query->whereDate('moved_on', '<=', $day);
        $late = [new PurchaseBill, ...(SupplierNote::available() ? [new SupplierNote] : [])];
        foreach ($late as $source) {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from($source->getTable() . ' as src')
                ->whereColumn('src.id', 'stock_movements.source_id')
                ->where('stock_movements.source_type', $source->getMorphClass())
                ->whereDate('src.booked_on', '>', $day));
        }
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }
}
