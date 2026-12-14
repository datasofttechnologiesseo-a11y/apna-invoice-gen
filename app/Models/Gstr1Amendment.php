<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction to an invoice or credit note already in a filed GSTR-1,
 * reported in the GSTR-1 of the month it is recorded in. See
 * App\Services\Gstr1Amendments.
 */
class Gstr1Amendment extends Model
{
    public const KIND_DETAILS = 'details';
    public const KIND_NIL = 'nil';

    protected $fillable = [
        'company_id', 'invoice_id', 'credit_note_id', 'amended_on', 'kind',
        'revised_gstin', 'revised_pos_state_id', 'original', 'revised', 'reason',
    ];

    protected $casts = [
        'amended_on' => 'date',
        'original' => 'array',
        'revised' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function isNil(): bool
    {
        return $this->kind === self::KIND_NIL;
    }

    /** "Table 9A (B2BA)" and the like: where the portal takes it. */
    public function tableLabel(): string
    {
        $o = $this->originalFigures();
        $r = $this->revised;
        if (($o['doc'] ?? '') === 'credit_note') {
            return 'Table 9C (CDNRA)';
        }

        return match (true) {
            $o['kind'] === 'b2cs' && ($r['kind'] ?? '') === 'b2b' => 'Table 10 (B2CSA) and Table 4A',
            $o['kind'] === 'b2cs' => 'Table 10 (B2CSA)',
            $o['kind'] === 'b2cl' && in_array($r['kind'] ?? '', ['b2cl', 'nil'], true) => 'Table 9A (B2CLA)',
            $o['kind'] === 'b2cl' && ($r['kind'] ?? '') === 'b2cs' => 'Table 9A (B2CLA) and Table 7',
            default => 'Table 9A (B2BA)',
        };
    }

    public function documentNumber(): string
    {
        return (string) ($this->originalFigures()['number'] ?? '');
    }

    /**
     * The document as first reported (the `original` column).
     *
     * Inside this class `$this->original` is Eloquent's own record of the
     * row as loaded, not the column, so the column is read by name here.
     */
    private function originalFigures(): array
    {
        return (array) $this->getAttribute('original');
    }
}
