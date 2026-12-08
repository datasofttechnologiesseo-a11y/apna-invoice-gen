<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A return the business marked as filed on the GST portal (see
 * App\Http\Controllers\GstReturnsController). `figures` keeps the totals the
 * books showed when it was marked, so a later change to that period shows.
 */
class GstReturnFiling extends Model
{
    public const TYPES = [
        'gstr1' => 'GSTR-1',
        'iff' => 'IFF',
        'gstr3b' => 'GSTR-3B',
        'pmt06' => 'PMT-06',
        'cmp08' => 'CMP-08',
        'gstr4' => 'GSTR-4',
        'gstr9' => 'GSTR-9',
    ];

    protected $fillable = ['company_id', 'return_type', 'period_start', 'quarterly', 'filed_on', 'arn', 'figures', 'user_id'];

    protected $casts = [
        'period_start' => 'date',
        'quarterly' => 'boolean',
        'filed_on' => 'date',
        'figures' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->return_type] ?? strtoupper($this->return_type);
    }
}
