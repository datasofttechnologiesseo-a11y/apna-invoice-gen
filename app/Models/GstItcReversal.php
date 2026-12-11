<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A credit reversal the business accepted for a return period, as the
 * figures stood when accepted (Rule 42 common credit, GSTR-3B 4(B)(1)).
 * Stored, not recomputed, so a later edit to the books does not quietly
 * change a figure already put in a return.
 */
class GstItcReversal extends Model
{
    public const RULE_42 = 'rule42';
    public const RULE_43 = 'rule43';

    protected $fillable = [
        'company_id', 'user_id', 'rule', 'period_start', 'period_end',
        'igst', 'cgst', 'sgst', 'working',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'igst' => 'decimal:2',
        'cgst' => 'decimal:2',
        'sgst' => 'decimal:2',
        'working' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Whether the table exists yet (the migration may not have run). */
    public static function available(): bool
    {
        static $available = null;

        return $available ??= \Illuminate\Support\Facades\Schema::hasTable('gst_itc_reversals');
    }

    public function heads(): array
    {
        return [
            'igst' => round((float) $this->igst, 2),
            'cgst' => round((float) $this->cgst, 2),
            'sgst' => round((float) $this->sgst, 2),
        ];
    }
}
