<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A credit or debit note received from a supplier against one of their
 * invoices (s.34 CGST Act). The purchase side twin of CreditNote: the number
 * and date are the supplier's own, typed in as printed on the note.
 *
 *  - credit: we owe the supplier less, and the input tax credit taken on the
 *    invoice comes down in the return for the month the note is booked.
 *  - debit:  we owe more, and the extra tax is credit, subject to the s.16(4)
 *    time limit counted from the debit note's own date.
 */
class SupplierNote extends Model
{
    public const KIND_CREDIT = 'credit';
    public const KIND_DEBIT = 'debit';

    /** Why a supplier issues each kind of note. */
    public const REASONS = [
        self::KIND_CREDIT => [
            'purchase_return' => 'Goods returned to the supplier',
            'rate_difference' => 'Rate or quantity charged too high',
            'discount' => 'Discount after the invoice',
            'deficiency' => 'Deficient goods or service',
            'other' => 'Other',
        ],
        self::KIND_DEBIT => [
            'rate_increase' => 'Rate or quantity charged too low',
            'additional_charges' => 'Freight or other charges added',
            'other' => 'Other',
        ],
    ];

    protected $fillable = [
        'user_id', 'company_id', 'purchase_bill_id',
        'kind', 'note_number', 'note_date', 'booked_on',
        'amount', 'taxable_value', 'total_cgst', 'total_sgst', 'total_igst',
        'reason', 'notes', 'expense_id',
    ];

    protected $casts = [
        'note_date' => 'date',
        'booked_on' => 'date',
        'amount' => 'decimal:2',
        'taxable_value' => 'decimal:2',
        'total_cgst' => 'decimal:2',
        'total_sgst' => 'decimal:2',
        'total_igst' => 'decimal:2',
    ];

    /** Goods sent back to the supplier on this note (purchase return). */
    public function stockMovements(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    /**
     * Whether the supplier_notes table exists yet. Until the migration has run
     * on a database, every return and report reads as it always did.
     */
    public static function available(): bool
    {
        static $available = null;

        return $available ??= \Illuminate\Support\Facades\Schema::hasTable('supplier_notes');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function purchaseBill(): BelongsTo
    {
        return $this->belongsTo(PurchaseBill::class);
    }

    public function isCredit(): bool
    {
        return $this->kind === self::KIND_CREDIT;
    }

    public function kindLabel(): string
    {
        return $this->isCredit() ? 'Credit note' : 'Debit note';
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->kind][$this->reason] ?? ucfirst(str_replace('_', ' ', (string) $this->reason));
    }

    public function tax(): float
    {
        return round((float) $this->total_cgst + (float) $this->total_sgst + (float) $this->total_igst, 2);
    }

    /** +1 for a debit note (we owe more), -1 for a credit note. */
    public function sign(): int
    {
        return $this->isCredit() ? -1 : 1;
    }

    /** The date the note counts in the books, GSTR-3B and the P&L. */
    public function bookedDate(): ?\Illuminate\Support\Carbon
    {
        return $this->booked_on ?? $this->note_date;
    }

    /**
     * Whether this note moves input tax credit at all, for the return whose
     * period ends on $periodEnd (default: the month it is booked in).
     *
     *  - credit note: only when credit was taken on the invoice (eligible,
     *    not past s.16(4)); there is nothing to reduce otherwise.
     *  - debit note: when the invoice's credit is eligible and the return is
     *    within the s.16(4) limit counted from the debit note's own date
     *    (the Finance Act 2020 removed the link to the invoice's date).
     */
    public function movesItc(?\Carbon\CarbonInterface $periodEnd = null): bool
    {
        $bill = $this->purchaseBill;
        if (! $bill || ! $bill->itc_eligible || ! $bill->isRegularType() || $bill->reverse_charge) {
            return false;
        }
        if ($this->isCredit()) {
            return ! $bill->isItcTimeBarred();
        }

        return ! $this->isItcTimeBarred($periodEnd);
    }

    /**
     * s.34(2): the last day a supplier can issue a credit note that reduces
     * GST on an invoice: 30 November after the end of the invoice's
     * financial year (sales side twin: Invoice::creditNoteDeadline()).
     */
    public static function section34Deadline(\Carbon\CarbonInterface $billDate): \Illuminate\Support\Carbon
    {
        $fyEndYear = $billDate->month >= 4 ? $billDate->year + 1 : $billDate->year;

        return \Illuminate\Support\Carbon::create($fyEndYear, 11, 30)->endOfDay();
    }

    /** A debit note past the s.16(4) limit for the given return (default: its booked month). */
    public function isItcTimeBarred(?\Carbon\CarbonInterface $periodEnd = null): bool
    {
        if ($this->isCredit() || ! $this->note_date) {
            return false;
        }
        $periodEnd ??= $this->bookedDate()->copy()->endOfMonth();

        return $periodEnd->copy()->startOfDay()->gt(PurchaseBill::itcPeriodDeadline($this->note_date));
    }
}
