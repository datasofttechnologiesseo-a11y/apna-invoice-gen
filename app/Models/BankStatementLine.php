<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of a bank statement: money in (credit) or out (debit), and what
 * it has been matched to in the books.
 */
class BankStatementLine extends Model
{
    protected $fillable = [
        'company_id', 'bank_statement_id', 'txn_date', 'description', 'reference', 'debit', 'credit', 'balance',
        'status', 'matched_type', 'matched_id', 'matched_at', 'line_hash',
    ];

    protected $casts = [
        'txn_date' => 'date',
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
        'balance' => 'decimal:2',
        'matched_at' => 'datetime',
    ];

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function matched(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The line a form was opened for (?bank_line=), while it is not matched yet.
     * $lock, inside a transaction, keeps two tabs from recording it twice.
     */
    public static function waiting(\Illuminate\Http\Request $request, int $companyId, bool $in, bool $lock = false): ?self
    {
        $id = $request->integer('bank_line');

        return $id && \App\Support\Team::can('bank.index')
            ? self::where('company_id', $companyId)->where('status', 'unmatched')->where($in ? 'credit' : 'debit', '>', 0)
                ->when($lock, fn ($q) => $q->lockForUpdate())->find($id)
            : null;
    }

    /** As waiting(), locked; stops the save when the line was matched meanwhile. */
    public static function claim(\Illuminate\Http\Request $request, int $companyId, bool $in): ?self
    {
        $line = self::waiting($request, $companyId, $in, true);
        if (! $line && $request->filled('bank_line')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bank_line' => 'This bank line is already matched, so nothing was saved. Open Bank reconciliation to see it.']);
        }

        return $line;
    }

    public function isCredit(): bool
    {
        return (float) $this->credit > 0;
    }

    public function amount(): float
    {
        return (float) $this->credit > 0 ? (float) $this->credit : (float) $this->debit;
    }
}
