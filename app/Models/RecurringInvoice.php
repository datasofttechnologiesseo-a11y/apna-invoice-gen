<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/** An invoice repeated as a new draft every week, month, quarter or year. */
class RecurringInvoice extends Model
{
    public const FREQUENCIES = [
        'weekly' => 'Every week',
        'monthly' => 'Every month',
        'quarterly' => 'Every 3 months',
        'yearly' => 'Every year',
    ];

    protected $fillable = [
        'company_id', 'user_id', 'source_invoice_id', 'frequency', 'next_on', 'anchor_day', 'ends_on', 'last_run_on', 'runs', 'active',
    ];

    protected $casts = [
        'next_on' => 'date',
        'ends_on' => 'date',
        'last_run_on' => 'date',
        'active' => 'boolean',
        'runs' => 'integer',
    ];

    public static function available(): bool
    {
        static $available = null;

        return $available ??= Schema::hasTable('recurring_invoices');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id');
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }

    /**
     * The date after $date on this schedule. Monthly and longer keep to the
     * day of the month first chosen: the 31st falls on 28 Feb, then 31 Mar.
     */
    public function after(Carbon $date): Carbon
    {
        if ($this->frequency === 'weekly') {
            return $date->copy()->addWeek();
        }
        $months = ['quarterly' => 3, 'yearly' => 12][$this->frequency] ?? 1;
        $next = $date->copy()->startOfMonth()->addMonthsNoOverflow($months);
        $day = (int) ($this->anchor_day ?: $date->day);

        return $next->day(min($day, $next->daysInMonth));
    }

    public function finished(): bool
    {
        return $this->ends_on !== null && $this->next_on->gt($this->ends_on);
    }
}
