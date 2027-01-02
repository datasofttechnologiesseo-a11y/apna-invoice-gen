<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier's tax invoice as received. Amounts follow the sales invoice
 * conventions (subtotal = taxable, heads, round-off, grand total), with two
 * purchase-side twists:
 *
 *  - reverse_charge: the vendor's bill carries no tax; the heads hold the
 *    tax YOU must pay (GSTR-3B 3.1(d)) and may claim; grand_total excludes it.
 *  - itc_eligible: false for blocked credit (s.17(5)); the GST is then a cost
 *    in the P&L and left out of ITC.
 */
class PurchaseBill extends Model
{
    use HasFactory;

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';

    /**
     * What kind of inward document this is, for GSTR-3B Table 4(A). Every
     * bill saved before types existed is 'regular'.
     */
    public const TYPE_REGULAR = 'regular';
    public const TYPE_IMPORT_GOODS = 'import_goods';
    public const TYPE_IMPORT_SERVICES = 'import_services';
    public const TYPE_ISD = 'isd';

    public const TYPES = [
        self::TYPE_REGULAR => 'Supplier tax invoice',
        self::TYPE_IMPORT_GOODS => 'Import of goods (bill of entry)',
        self::TYPE_IMPORT_SERVICES => 'Import of services',
        self::TYPE_ISD => 'ISD invoice',
    ];

    protected $fillable = [
        'user_id', 'company_id', 'vendor_id',
        'bill_number', 'bill_date', 'booked_on', 'due_date',
        'is_interstate', 'reverse_charge', 'itc_eligible',
        'bill_type', 'bill_of_entry_number', 'bill_of_entry_date', 'port_code',
        'subtotal', 'total_cgst', 'total_sgst', 'total_igst', 'total_tax',
        'round_off', 'grand_total', 'paid_amount', 'balance', 'status',
        'expense_category', 'reference_number', 'notes', 'expense_id',
    ];

    protected $casts = [
        'bill_date' => 'date',
        'booked_on' => 'date',
        'due_date' => 'date',
        'bill_of_entry_date' => 'date',
        'credited_amount' => 'decimal:2',
        'debited_amount' => 'decimal:2',
        'is_interstate' => 'boolean',
        'reverse_charge' => 'boolean',
        'itc_eligible' => 'boolean',
        'subtotal' => 'decimal:2',
        'total_cgst' => 'decimal:2',
        'total_sgst' => 'decimal:2',
        'total_igst' => 'decimal:2',
        'total_tax' => 'decimal:2',
        'round_off' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function stockMovements(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseBillItem::class)->orderBy('sort_order');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** Credit and debit notes the supplier issued against this invoice (s.34). */
    public function supplierNotes(): HasMany
    {
        return $this->hasMany(SupplierNote::class)->orderBy('note_date')->orderBy('id');
    }

    /**
     * Whether the bill type and note columns exist yet. Until the migration
     * has run, every bill is saved and read as it always was.
     */
    public static function typesAvailable(): bool
    {
        static $available = null;

        return $available ??= \Illuminate\Support\Facades\Schema::hasColumn('purchase_bills', 'bill_type');
    }

    /** The bill's type; a bill saved before types existed is regular. */
    public function type(): string
    {
        return $this->bill_type ?: self::TYPE_REGULAR;
    }

    public function isRegularType(): bool
    {
        return $this->type() === self::TYPE_REGULAR;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type()] ?? self::TYPES[self::TYPE_REGULAR];
    }

    /**
     * Whether the supplier's credit or debit notes can be booked against this
     * bill here: a supplier tax invoice not under reverse charge. Notes on
     * imports, ISD invoices and reverse charge bills are adjusted on the bill.
     */
    public function takesSupplierNotes(): bool
    {
        return $this->isRegularType() && ! $this->reverse_charge && SupplierNote::available();
    }

    /** Grand total adjusted by the supplier's notes: what the bill now comes to. */
    public function netTotal(): float
    {
        return round((float) $this->grand_total - (float) $this->credited_amount + (float) $this->debited_amount, 2);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isOverdue(): bool
    {
        return $this->balance > 0 && $this->due_date
            && $this->due_date->toDateString() < Invoice::todayInIndia();
    }

    /** "SGST" or "UTGST" for the state share - see Invoice::stateTaxLabel(). */
    public function stateTaxLabel(): string
    {
        $state = $this->company?->state;

        return $state?->is_union_territory ? 'UTGST' : 'SGST';
    }

    /**
     * Recompute paid/balance/status from the payments table - the single
     * source of truth, exactly as sales invoices do.
     */
    public function syncPaymentTotals(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        // The supplier's credit notes take off what is owed, debit notes add
        // to it; both are nil on every bill without notes.
        $balance = round($this->netTotal() - $paid, 2);

        $this->forceFill([
            'paid_amount' => $paid,
            'balance' => $balance,
            'status' => $balance <= 0 ? self::STATUS_PAID : ($paid > 0 ? self::STATUS_PARTIAL : self::STATUS_UNPAID),
        ])->save();
    }

    /**
     * Recompute what the supplier's notes took off and added, from the notes
     * table, then paid/balance/status. Called whenever a note is saved or
     * removed.
     */
    public function syncNoteTotals(): void
    {
        $notes = $this->supplierNotes()->reorder()->get(['kind', 'amount']);
        $this->forceFill([
            'credited_amount' => round((float) $notes->where('kind', SupplierNote::KIND_CREDIT)->sum('amount'), 2),
            'debited_amount' => round((float) $notes->where('kind', SupplierNote::KIND_DEBIT)->sum('amount'), 2),
        ]);
        $this->syncPaymentTotals();
    }

    /**
     * What the supplier owes back: a credit note on a bill already paid in
     * full leaves the balance below nil. Usually set off against the next
     * payment to the same supplier, or refunded by them.
     */
    public function refundDue(): float
    {
        return max(0.0, round(-(float) $this->balance, 2));
    }

    public function statusLabel(): string
    {
        if ($this->refundDue() > 0) {
            return 'Supplier owes you';
        }

        return match ($this->status) {
            self::STATUS_PAID => 'Paid',
            self::STATUS_PARTIAL => 'Partly paid',
            default => $this->isOverdue() ? 'Overdue' : 'Unpaid',
        };
    }

    /**
     * The date this bill counts in the books, GSTR-3B and the P&L: the day it
     * was booked when its own date fell in a locked period, else its date.
     */
    public function bookedDate(): ?\Illuminate\Support\Carbon
    {
        return $this->booked_on ?? $this->bill_date;
    }

    /**
     * CGST s.16(4): credit on a supplier invoice can be taken in a return
     * filed by 30 November after the end of the invoice's financial year.
     * The last return due before then is October's (due 20 November), and
     * for a quarterly (QRMP) filer July to September; so the return period
     * must end on or before 31 October after that year. Sales side twin:
     * Invoice::creditNoteDeadline().
     */
    public static function itcPeriodDeadline(\Carbon\CarbonInterface $billDate): \Illuminate\Support\Carbon
    {
        $fyEndYear = $billDate->month >= 4 ? $billDate->year + 1 : $billDate->year;

        return \Illuminate\Support\Carbon::create($fyEndYear, 10, 31)->endOfDay();
    }

    /**
     * Whether a document of this date, first recorded at this time, came too
     * late for its credit: the last return that could carry it is filed by 30
     * November after its financial year (s.16(4)).
     */
    public static function recordedTooLateForItc(?\Carbon\CarbonInterface $date, ?\Carbon\CarbonInterface $recordedAt): bool
    {
        return $date && $recordedAt && $recordedAt->copy()->timezone('Asia/Kolkata')->toDateString()
            > self::itcPeriodDeadline($date)->addMonthNoOverflow()->toDateString();
    }

    /**
     * Whether the credit on this bill is past the s.16(4) limit for the
     * return it falls in: by default the month it is booked in, or the
     * given return period's last day.
     */
    public function isItcTimeBarred(?\Carbon\CarbonInterface $periodEnd = null): bool
    {
        if (! $this->bill_date) {
            return false;
        }
        $periodEnd ??= $this->bookedDate()->copy()->endOfMonth();

        return $periodEnd->copy()->startOfDay()->gt(self::itcPeriodDeadline($this->bill_date));
    }

    /**
     * Rule 37 (second proviso to s.16(2)): a supplier not paid within 180
     * days of the invoice date. This is the last day a payment still counts.
     */
    public function rule37PayBy(): ?\Illuminate\Support\Carbon
    {
        return $this->bill_date?->copy()->addDays(180);
    }

    /**
     * The first day of the return period in which the credit on the part
     * still unpaid after 180 days is reversed (GSTR-3B Table 4(B)(2)). Rule
     * 37(2) puts it in the return "for the tax period immediately following"
     * the 180 days: the month (or, for a QRMP filer, the quarter) after the
     * one in which the 180th day falls. A bill booked later than that is
     * reversed on the day it was booked.
     */
    public function rule37ReversalOn(bool $quarterly = false): ?\Illuminate\Support\Carbon
    {
        if (! $this->bill_date) {
            return null;
        }
        $day180 = $this->rule37PayBy();
        $on = $quarterly
            ? \App\Support\ReturnPeriod::for($day180, true)->start->copy()->addMonthsNoOverflow(3)
            : $day180->copy()->startOfMonth()->addMonthNoOverflow();

        return $this->booked_on && $this->booked_on->gt($on) ? $this->booked_on->copy()->startOfDay() : $on->startOfDay();
    }

    /**
     * What Rule 37 works on, once the supplier's notes booked by the reversal
     * are counted: what the invoice comes to, the credit still held on it and
     * the part not paid within 180 days. A credit note already took off both
     * the amount owed and the credit (s.34), so neither is counted again. A
     * debit note only offsets credit notes here: on its own it is a later
     * document and the invoice's 180 days do not run on it.
     *
     * @return array{total: float, igst: float, cgst: float, sgst: float, unpaid: float}
     */
    public function rule37Position(bool $quarterly = false): array
    {
        $on = $this->rule37ReversalOn($quarterly);
        $payBy = $this->rule37PayBy()->toDateString();
        $notes = SupplierNote::available() ? $this->supplierNotes->filter(fn ($n) => $n->bookedDate()->lte($on)) : collect();
        $net = fn (string $own, string $note) => max(0.0, round((float) $this->{$own} + min(0.0, $notes->sum(fn ($n) => $n->sign() * (float) $n->{$note})), 2));
        $total = $net('grand_total', 'amount');
        $paidInTime = (float) $this->payments->filter(fn ($p) => $p->paid_on->toDateString() <= $payBy)->sum('amount');

        return [
            'total' => $total,
            'igst' => $net('total_igst', 'total_igst'),
            'cgst' => $net('total_cgst', 'total_cgst'),
            'sgst' => $net('total_sgst', 'total_sgst'),
            'unpaid' => max(0.0, round($total - $paidInTime, 2)),
        ];
    }

    /**
     * Whether Rule 37 can apply at all: credit taken on the supplier's
     * invoice (not reverse charge, not blocked, not time-barred) and
     * something owed to the supplier.
     */
    public function rule37Applies(): bool
    {
        // Only a supplier's tax invoice: IGST on imported goods is paid at
        // customs and an ISD invoice carries no consideration to pay.
        return $this->itc_eligible && ! $this->reverse_charge && $this->isRegularType() && (float) $this->grand_total > 0
            && (float) $this->total_tax > 0 && ! $this->isItcTimeBarred();
    }
}
