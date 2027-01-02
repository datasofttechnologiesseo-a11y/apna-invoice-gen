<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    /**
     * Zero-rated supplies (s.16 IGST Act) alongside the regular kind. Exports
     * and supplies to an SEZ are always inter-state (s.7(5)); "with IGST" pays
     * the tax and claims it back as a refund, "under LUT" charges none.
     */
    public const SUPPLY_TYPES = [
        'regular' => 'Regular (within India)',
        'export_igst' => 'Export (with payment of IGST)',
        'export_lut' => 'Export (under LUT/bond, without IGST)',
        'sez_igst' => 'Supply to SEZ (with payment of IGST)',
        'sez_lut' => 'Supply to SEZ (under LUT/bond, without IGST)',
    ];

    protected $fillable = [
        'user_id', 'company_id', 'customer_id',
        'invoice_number', 'invoice_date', 'due_date',
        'place_of_supply_state_id', 'place_of_supply_override_id', 'is_interstate', 'reverse_charge',
        'supply_type', 'export_port_code', 'shipping_bill_number', 'shipping_bill_date',
        'transporter_name', 'transporter_id', 'vehicle_number', 'transport_mode', 'eway_bill_number',
        'ship_to_name', 'ship_to_address_line1', 'ship_to_address_line2',
        'ship_to_city', 'ship_to_state_id', 'ship_to_postal_code', 'ship_to_gstin',
        'currency', 'exchange_rate', 'status', 'style',
        'subtotal', 'total_cgst', 'total_sgst', 'total_igst', 'total_cess', 'total_tax',
        'round_off', 'grand_total', 'paid_amount', 'paid_method', 'paid_reference', 'credited_amount', 'balance',
        'document_type', 'original_invoice_id',
        'customer_snapshot',
        'notes', 'terms', 'finalized_at',
        'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'finalized_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'shipping_bill_date' => 'date',
        'irn_ack_date' => 'datetime',
        'eway_bill_date' => 'datetime',
        'eway_bill_valid_until' => 'datetime',
        'transport_doc_date' => 'date',
        'transport_distance_km' => 'integer',
        'is_interstate' => 'boolean',
        'reverse_charge' => 'boolean',
        'subtotal' => 'decimal:2',
        'total_cgst' => 'decimal:2',
        'total_sgst' => 'decimal:2',
        'total_igst' => 'decimal:2',
        'total_cess' => 'decimal:2',
        'total_tax' => 'decimal:2',
        'round_off' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'credited_amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'customer_snapshot' => 'array',
        'company_snapshot' => 'array',
        'exchange_rate' => 'decimal:6',
    ];

    protected static function booted(): void
    {
        // The referral offer: an invoice issued for the first time by someone
        // who was referred counts for their referrer's reward. Runs
        // after the issue is committed, from the web, the app or a team member.
        static::saved(function (Invoice $invoice) {
            $justIssued = $invoice->finalized_at !== null
                && ($invoice->wasRecentlyCreated || $invoice->wasChanged('finalized_at'))
                && $invoice->getOriginal('finalized_at') === null;
            if ($justIssued && $invoice->user_id) {
                $userId = (int) $invoice->user_id;
                \Illuminate\Support\Facades\DB::afterCommit(
                    // Never in the way of the invoice. Still pending, it is tried again with the next one.
                    fn () => rescue(fn () => app(\App\Services\ReferralRewards::class)->invoiceIssuedBy($userId))
                );
            }
        });
    }

    // GSTINs are upper case by definition (checksum alphabet is 0-9A-Z).
    // Normalise on write and on read so old rows saved in mixed case still
    // print correctly on the invoice.
    protected function shipToGstin(): Attribute
    {
        return Attribute::make(
            get: fn (?string $v) => $v === null ? null : strtoupper($v),
            set: fn (?string $v) => $v === null ? null : strtoupper(trim($v)),
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_state_id');
    }

    public function shipToState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'ship_to_state_id');
    }

    /** True if any ship-to field is set (so we render a separate "Ship to" block). */
    public function hasSeparateShipTo(): bool
    {
        return filled($this->ship_to_name)
            || filled($this->ship_to_address_line1)
            || filled($this->ship_to_address_line2)
            || filled($this->ship_to_city)
            || filled($this->ship_to_state_id)
            || filled($this->ship_to_postal_code)
            || filled($this->ship_to_gstin);
    }

    public function items(): HasMany
    {
        // Deterministic line order — sort_order is stamped from the row's array
        // position in InvoiceCalculator. id is the fallback when two rows tie
        // (legacy rows from before the sort_order fill all share sort_order=0).
        return $this->hasMany(InvoiceItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * A bank transfer has one reference (UTR / cheque no.): the same reference
     * twice on one invoice is the same money booked twice, from a double
     * submit, an app retry or a second tab. Null when the reference is free.
     */
    public function duplicatePaymentReference(?string $reference): ?string
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            return null;
        }
        $existing = $this->payments()->reorder()
            ->whereRaw('UPPER(TRIM(reference_number)) = ?', [strtoupper($reference)])
            ->first(['receipt_number']);

        return $existing
            ? "A payment with reference {$reference} is already recorded on this invoice (receipt {$existing->receipt_number})."
            : null;
    }

    /** Minutes within which an identical payment is taken for a repeat of the same one. */
    public const DUPLICATE_PAYMENT_MINUTES = 10;

    /**
     * A payment with no reference (cash, or UPI without a UTR) cannot be told
     * apart by duplicatePaymentReference(). The same amount, method and date
     * recorded on this invoice in the last few minutes is almost always the
     * same payment submitted twice (double click, back button, second tab or
     * a retried app request), so it is refused unless the user confirms it is
     * a second payment. Returns the message to show, or null.
     */
    public function recentDuplicatePayment(float $amount, string $method, string $receivedOn, ?\Illuminate\Support\Carbon $enteredAt = null): ?string
    {
        // Entered without internet and sent later: the first try was made around the time of entry.
        $since = ($enteredAt && $enteredAt->lt(now()) ? $enteredAt : now())->copy()->subMinutes(self::DUPLICATE_PAYMENT_MINUTES);
        $existing = $this->payments()->reorder()
            ->where('method', $method)
            ->whereDate('received_at', \Illuminate\Support\Carbon::parse($receivedOn)->toDateString())
            ->whereRaw('ABS(amount - ?) < 0.005', [round($amount, 2)])
            ->where('created_at', '>=', $since)
            ->latest('id')
            ->first(['receipt_number', 'created_at']);

        if (! $existing) {
            return null;
        }
        $label = config("payment_methods.methods.{$method}.label", ucfirst($method));

        return 'A payment of ₹' . inr($amount) . " by {$label} on this date was recorded "
            . $existing->created_at->diffForHumans() . " (receipt {$existing->receipt_number}). "
            . 'If this is a second payment, tick "Record as a separate payment" and save again.';
    }

    /**
     * The status as people read it, the same on every screen and document:
     * Draft, Issued, Partly paid, Paid, Cancelled. ("final" is the stored key
     * for an issued invoice; it was shown raw as "Final" on some lists.)
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'final' => 'Issued',
            'partially_paid' => 'Partly paid',
            'paid' => $this->isCreditedInFull() ? 'Credited' : 'Paid',
            'cancelled' => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    /**
     * Settled by credit notes with nothing received (goods returned, bill
     * withdrawn). Stored as "paid" because nothing is owed, but nobody paid,
     * so it is shown as "Credited" and kept off the Paid tab.
     */
    public function isCreditedInFull(): bool
    {
        return $this->status === 'paid' && abs((float) $this->paid_amount) < 0.005 && (float) $this->credited_amount > 0;
    }

    /**
     * Issued, money still owed, and past the due date (India time). Shown as
     * "Overdue" on lists; the stored status is unchanged.
     */
    public function isOverdue(): bool
    {
        $due = $this->effectiveDueDate();

        return in_array($this->status, ['final', 'partially_paid'], true)
            && (float) $this->balance > 0
            && $due !== null
            && $due->toDateString() < self::todayInIndia();
    }

    /**
     * The date payment falls due: the due date, or the invoice date when none
     * was set (payment on receipt). Receivables aging and reminders age an
     * invoice the same way, so every screen agrees on what is overdue.
     */
    public function effectiveDueDate(): ?\Illuminate\Support\Carbon
    {
        return $this->due_date ?? $this->invoice_date;
    }

    /** SQL for the same date, for queries. */
    public const DUE_ON_SQL = 'COALESCE(invoices.due_date, invoices.invoice_date)';

    /** Issued, money owed, and past the date payment was due (see effectiveDueDate). */
    public function scopeOverdueOn(Builder $query, string $today): Builder
    {
        return $query->whereIn('invoices.status', ['final', 'partially_paid'])
            ->where('invoices.balance', '>', 0)
            ->whereRaw('DATE(' . self::DUE_ON_SQL . ') < ?', [$today]);
    }

    /** Whole days past the due date, or 0. */
    public function overdueDays(): int
    {
        return $this->isOverdue()
            ? (int) $this->effectiveDueDate()->copy()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse(self::todayInIndia()))
            : 0;
    }

    /** The status a list shows: the stored one, or "overdue" when it is. */
    public function displayStatus(): string
    {
        if ($this->isOverdue()) {
            return 'overdue';
        }

        return $this->isCreditedInFull() ? 'credited' : (string) $this->status;
    }

    public function displayStatusLabel(): string
    {
        return $this->isOverdue() ? 'Overdue' : $this->statusLabel();
    }

    /** "Overdue 12 days", "Due today", "Due 18 Nov", or null when nothing is owed. */
    public function dueLabel(): ?string
    {
        if (! in_array($this->status, ['final', 'partially_paid'], true) || (float) $this->balance <= 0 || ! $this->effectiveDueDate()) {
            return null;
        }
        if ($this->isOverdue()) {
            $d = $this->overdueDays();

            return 'Overdue ' . $d . ' ' . ($d === 1 ? 'day' : 'days');
        }

        $due = $this->effectiveDueDate();

        return $due->toDateString() === self::todayInIndia() ? 'Due today' : 'Due ' . $due->format('d M');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_at')->orderBy('id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(InvoiceReminder::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('credit_note_date')->orderBy('id');
    }

    /** Amount left unpaid after payments AND credit notes have been applied. */
    public function effectiveBalance(): float
    {
        return max(0, (float) $this->grand_total - (float) $this->paid_amount - (float) $this->credited_amount);
    }

    /**
     * Invoices eligible for payment reminders — issued, not cancelled, with
     * an outstanding balance. Single source of truth for the schedule command
     * and the ReminderService alike.
     */
    public function scopeEligibleForReminders($query)
    {
        return $query->whereNotNull('finalized_at')
            ->where('status', '!=', 'cancelled')
            ->whereNull('cancelled_at')
            ->where('balance', '>', 0);
    }

    /**
     * Free-text match on what someone actually has in front of them when they
     * go looking for a bill: the invoice number, the customer, or the amount
     * off a bank statement.
     *
     * It lives on the model because two callers need the same answer - the
     * invoice list filter and the search box's typeahead. If they drifted, the
     * dropdown would offer a bill that pressing Enter then failed to find,
     * which is worse than having no dropdown at all.
     *
     * Customer matching delegates to Customer::scopeSearch so the name, mobile,
     * email and GSTIN rules stay in one place too.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        // A bank statement gives you an amount, not a bill number, so "11,800"
        // and "₹11800" have to find the invoice too.
        $amount = str_replace([',', ' ', '₹'], '', $term);

        return $query->where(function (Builder $w) use ($term, $amount) {
            $w->whereLiteralLike('invoice_number', $term)
              ->orWhereHas('customer', fn (Builder $c) => $c->search($term));

            if (is_numeric($amount)) {
                $w->orWhere('grand_total', (float) $amount);
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Freeze the recipient as printed on the issued invoice (Rule 46(d)/(e))
     * so later edits to the customer record - a new GSTIN, a moved office -
     * never rewrite a document that has already gone out, nor flip its
     * B2B/B2C classification in GSTR-1.
     */
    public function snapshotCustomer(): void
    {
        $c = $this->customer;
        if (! $c) {
            return;
        }
        $s = $c->state;

        $this->forceFill(['customer_snapshot' => [
            'name' => $c->name,
            'gstin' => $c->gstin,
            'address_line1' => $c->address_line1,
            'address_line2' => $c->address_line2,
            'city' => $c->city,
            'postal_code' => $c->postal_code,
            'country' => $c->country,
            'phone' => $c->phone,
            'email' => $c->email,
            'state' => $s ? [
                'id' => $s->id,
                'name' => $s->name,
                'gst_code' => $s->gst_code,
                'is_union_territory' => (bool) $s->is_union_territory,
            ] : null,
        ]])->save();
        $this->snapshotCompany();
    }

    /** The business as it is printed on this invoice, kept with it from issue (Rule 46(a)). */
    private function snapshotCompany(): void
    {
        $c = $this->company;
        if (! $c || ! (self::$keepsCompany ??= \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'company_snapshot'))) {
            return;
        }
        $s = $c->state;

        $this->forceFill(['company_snapshot' => $c->only(['name', 'gstin', 'pan', 'address_line1', 'address_line2', 'city', 'postal_code', 'country'])
            + ['composition_dealer' => (bool) $c->composition_dealer, 'state' => $s?->only(['id', 'name', 'gst_code', 'is_union_territory'])]])->save();
    }

    private static ?bool $keepsCompany = null;

    /**
     * The business as it should appear on this document: as it was at issue,
     * so a new name, GSTIN, address or scheme never rewrites an invoice that
     * has gone out. An address or PAN left blank then is filled from today's
     * record. Logo, phone, bank and UPI details are always today's. Drafts,
     * and invoices issued before this was kept, read the business record.
     */
    public function seller(): ?Company
    {
        $snap = $this->company_snapshot;
        $now = $this->company;
        if (! $snap || ! $now) {
            return $now;
        }
        $seller = clone $now;
        $keep = collect($snap)->except('state');
        if (blank($snap['address_line1']) && blank($snap['address_line2']) && blank($snap['city'])) {
            $keep = $keep->except(['address_line1', 'address_line2', 'city', 'postal_code', 'country']);
        } elseif (! empty($snap['state'])) {
            $seller->setRelation('state', (new State())->forceFill($snap['state']));
            $keep['state_id'] = $snap['state']['id'];
        }
        if (blank($snap['pan'])) {
            $keep = $keep->except('pan');
        }

        return $seller->forceFill($keep->all());
    }

    /**
     * The business for the files uploaded on the e-invoice and e-way bill
     * portals: as it was at issue, so the file agrees with the printed
     * invoice. What was blank then is filled from today's record (see
     * portalCustomer()), the address only while the state is the same.
     */
    public function portalSeller(): ?Company
    {
        $seller = $this->seller();
        $now = $this->company;
        if (! $seller || ! $now || ! $this->company_snapshot) {
            return $seller;
        }
        if (blank($seller->gstin)) {
            $seller->forceFill(['gstin' => $now->gstin]);
        }
        if ((int) $seller->state_id !== (int) $now->state_id) {
            return $seller;
        }
        if (blank($seller->address_line1) && filled($now->address_line1)) {
            $seller->forceFill(['address_line1' => $now->address_line1, 'address_line2' => $now->address_line2]);
        }
        foreach (['city', 'postal_code'] as $field) {
            if (blank($seller->{$field}) && filled($now->{$field})) {
                $seller->forceFill([$field => $now->{$field}]);
            }
        }

        return $seller;
    }

    /** A composition dealer's bill of supply. Never an issued invoice that charged GST: a dealer cannot. */
    public function isCompositionBill(): bool
    {
        return (bool) $this->seller()?->composition_dealer && ($this->isDraft() || (float) $this->total_tax <= 0);
    }

    /**
     * The customer as it should appear on this document: the snapshot taken
     * at issue when there is one (issued invoices), otherwise the live row
     * (drafts). Returned as an unsaved Customer with its state attached, so
     * views keep reading $cust->name, $cust->state->gst_code unchanged.
     */
    public function billedCustomer(): ?Customer
    {
        $snap = $this->customer_snapshot;
        if (! $snap) {
            return $this->customer;
        }

        // forceFill: the snapshot keys are trusted and must not be filtered by
        // the model's fillable list.
        $cust = (new Customer())->forceFill(collect($snap)->except('state')->all());
        $cust->exists = false;
        $cust->setRelation('state', $snap['state'] ? (new State($snap['state']))->forceFill(['id' => $snap['state']['id']]) : null);
        if (! empty($snap['state']['id'])) {
            $cust->forceFill(['state_id' => $snap['state']['id']]);
        }
        if ($this->customer_id) {
            $cust->forceFill(['id' => $this->customer_id]);
        }

        return $cust;
    }

    /**
     * The billed customer for the files uploaded on the e-invoice and e-way
     * bill portals. What was frozen at issue stays as it is. Only an address,
     * city or PIN code left blank at issue is read from the customer's record
     * as it is today: the portals refuse a file without them, and "edit the
     * customer" would otherwise never complete an invoice already issued.
     * Name, GSTIN and state always come from the issue, and nothing is filled
     * if the customer has since moved to another state.
     */
    public function portalCustomer(): ?Customer
    {
        $billed = $this->billedCustomer();
        $now = $this->customer;
        if (! $billed || ! $now || ! $this->customer_snapshot || (int) $billed->state_id !== (int) $now->state_id) {
            return $billed;
        }

        if (blank($billed->address_line1) && filled($now->address_line1)) {
            $billed->forceFill(['address_line1' => $now->address_line1, 'address_line2' => $now->address_line2]);
        }
        foreach (['city', 'postal_code'] as $field) {
            if (blank($billed->{$field}) && filled($now->{$field})) {
                $billed->forceFill([$field => $now->{$field}]);
            }
        }

        return $billed;
    }

    /**
     * "SGST" or "UTGST" for the state share of an intra-state supply. UTGST
     * applies when the place of supply is a Union Territory without a
     * legislature (Chandigarh, DNH & DD, Lakshadweep, A&N, Ladakh); Delhi,
     * Puducherry and J&K have legislatures and levy SGST. The amounts are
     * identical - only the printed head differs.
     */
    public function stockMovements(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    public function supplyType(): string
    {
        return array_key_exists((string) $this->supply_type, self::SUPPLY_TYPES) ? $this->supply_type : 'regular';
    }

    public function isExport(): bool
    {
        return str_starts_with($this->supplyType(), 'export_');
    }

    public function isSez(): bool
    {
        return str_starts_with($this->supplyType(), 'sez_');
    }

    public function isZeroRated(): bool
    {
        return $this->supplyType() !== 'regular';
    }

    /** Under a Letter of Undertaking / bond: zero-rated without paying IGST. */
    public function isUnderLut(): bool
    {
        return str_ends_with($this->supplyType(), '_lut');
    }

    /**
     * The line Rule 46 requires on an export / SEZ invoice, in the words of
     * the proviso: with or without payment of integrated tax.
     */
    public function zeroRatedEndorsement(): ?string
    {
        if (! $this->isZeroRated()) {
            return null;
        }
        $what = $this->isExport() ? 'SUPPLY MEANT FOR EXPORT' : 'SUPPLY TO SEZ UNIT OR SEZ DEVELOPER FOR AUTHORISED OPERATIONS';

        return $this->isUnderLut()
            ? $what . ' UNDER BOND OR LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX'
            : $what . ' ON PAYMENT OF INTEGRATED TAX';
    }

    /**
     * True when a draft's saved tax split no longer matches the parties: the
     * customer moved state, or the business did, after the draft was saved.
     * Issuing it as-is would print the wrong heads (CGST+SGST vs IGST).
     */
    public function taxBasisIsStale(): bool
    {
        $customer = $this->customer;
        $company = $this->company;
        // A composition dealer issues a bill of supply and cannot collect tax
        // (s.10(4), s.31(3)(c)): a draft saved with GST before the business
        // joined the scheme must be worked out again before it is issued.
        if ($company?->composition_dealer && (float) $this->total_tax > 0) {
            return true;
        }
        if (! $customer?->state_id || ! $company?->state_id || (float) $this->total_tax <= 0) {
            return false; // no tax heads to get wrong
        }
        // A place of supply chosen on the draft decides the split, not the
        // customer's state (see App\Support\PlaceOfSupply).
        $interstate = $this->isZeroRated()
            || app(\App\Services\InvoiceCalculator::class)->isInterstate($company->state_id, $this->overriddenPlaceOfSupply() ?? $customer->state_id);
        if ((bool) $this->is_interstate === $interstate) {
            return false;
        }
        // Only a change made after the draft was saved counts; anything older
        // is how the draft was deliberately saved.
        $savedAt = $this->updated_at;

        return $savedAt !== null
            && (($customer->updated_at && $customer->updated_at->gt($savedAt))
                || ($company->updated_at && $company->updated_at->gt($savedAt)));
    }

    /**
     * Place of supply to print at issue: the customer's state as it is now,
     * when that agrees with the saved tax split (a customer who moved between
     * two other states still gets IGST, but the new state must be printed);
     * otherwise what the draft stored.
     */
    public function placeOfSupplyForIssue(): ?int
    {
        // Chosen on the draft: printed and reported as chosen.
        if ($chosen = $this->overriddenPlaceOfSupply()) {
            return $chosen;
        }
        $state = $this->customer?->state_id;
        $companyState = $this->company?->state_id;
        if (! $state || ! $companyState) {
            return $this->place_of_supply_state_id;
        }
        $interstate = $this->isZeroRated() || app(\App\Services\InvoiceCalculator::class)->isInterstate($companyState, $state);

        return (bool) $this->is_interstate === $interstate ? $state : $this->place_of_supply_state_id;
    }

    /**
     * The place of supply chosen on the draft instead of the customer's
     * state, or null when it is automatic. Never for an export (always 96).
     */
    public function overriddenPlaceOfSupply(): ?int
    {
        $id = (int) ($this->attributes['place_of_supply_override_id'] ?? 0);

        return $id > 0 && ! $this->isExport() ? $id : null;
    }

    public function stateTaxLabel(): string
    {
        $state = $this->placeOfSupply ?? $this->customer?->state ?? $this->company?->state;

        return $state?->is_union_territory ? 'UTGST' : 'SGST';
    }

    public function canBeCancelled(): bool
    {
        // Only issued invoices can be cancelled. Drafts should be deleted,
        // cancelled invoices can't be re-cancelled. Once money has moved
        // against it - a receipt or a credit note - cancelling would leave
        // those documents pointing at nothing and drop the receipts out of
        // the books; the correction is a credit note (s.34).
        return ! $this->isDraft()
            && ! $this->isCancelled()
            && (float) $this->paid_amount <= 0
            && (float) $this->credited_amount <= 0
            && ! $this->irnCancelWindowClosed();
    }

    /**
     * Rule 48(4): an e-invoice can be cancelled on the IRP only within 24
     * hours of its IRN. After that the IRP keeps it and fills it into
     * GSTR-1, so the books must keep it too; the correction is a credit note.
     */
    public function irnCancelWindowClosed(): bool
    {
        return $this->irn && $this->irn_ack_date && $this->irn_ack_date->lt(now()->subDay());
    }

    /**
     * Shown before cancelling once the GSTR-1 due date for the invoice's month
     * has passed (the monthly 11th, the earliest a QRMP filer's IFF could
     * also have carried it). The app cannot see whether the return was filed,
     * so this warns and never blocks. A reported invoice is corrected with a
     * credit note (Section 34), not by cancelling it.
     */
    public function gstr1CancelWarning(?\Carbon\Carbon $today = null): ?string
    {
        if (! $this->invoice_date || $this->isDraft()) {
            return null;
        }
        // Debit notes issued against it stay valid on their own: say so.
        if (self::documentTypesReady() && ! $this->isDebitNote()) {
            $notes = self::where('original_invoice_id', $this->id)->whereNotNull('finalized_at')->where('status', '!=', 'cancelled')->pluck('invoice_number');
            if ($notes->isNotEmpty()) {
                return 'Debit note ' . $notes->implode(', ') . ' was issued against this invoice and stays in your returns. Cancel or adjust it as well if it no longer applies.';
            }
        }
        if ($this->irn && $this->irn_ack_date && ! $this->irnCancelWindowClosed()) {
            return 'This is an e-invoice. Cancel its IRN on the e-invoice portal too, by '
                . $this->irn_ack_date->copy()->addDay()->timezone('Asia/Kolkata')->format('d M Y, h:i A')
                . '. After 24 hours the IRP cannot cancel it.';
        }
        $period = \App\Support\ReturnPeriod::for($this->invoice_date->copy());
        // Marked filed here, after this invoice was issued: it is on the portal.
        if ($filed = $this->filedGstr1()) {
            return "GSTR-1 for {$period->label()} was filed on {$filed->filed_on->format('d M Y')} with this invoice in it. "
                . 'Cancelling here does not take it off the portal. Issue a credit note instead (Section 34), or amend it in Table 9A of your next GSTR-1.';
        }
        $due = $period->gstr1Due();
        $today ??= \Carbon\Carbon::parse(self::todayInIndia());
        if ($today->lte($due)) {
            return null;
        }

        return "GSTR-1 for {$period->label()} was due on {$due->format('d M Y')}, so this invoice may already be reported. "
            . 'If it is, issue a credit note instead (Section 34).';
    }

    /**
     * The GSTR-1 (or IFF) marked filed for this invoice's month that already
     * carried it: filed after the invoice was issued. Null when none.
     */
    public function filedGstr1(): ?GstReturnFiling
    {
        if (! $this->invoice_date || $this->isDraft() || ! $this->company_id) {
            return null;
        }
        $month = $this->invoice_date->copy()->startOfMonth();
        $issued = ($this->finalized_at ?? $this->created_at)?->copy()->startOfDay();

        return GstReturnFiling::where('company_id', $this->company_id)->whereIn('return_type', ['gstr1', 'iff'])
            ->whereDate('period_start', '<=', $month->toDateString())->get()
            ->first(fn ($f) => ($f->quarterly && $f->return_type === 'gstr1'
                    ? $f->period_start->copy()->addMonthsNoOverflow(2)->endOfMonth()
                    : $f->period_start->copy()->endOfMonth())->gte($month)
                && (! $issued || $f->filed_on->copy()->endOfDay()->gte($issued)));
    }

    /** An issued invoice with value left to credit (the Section 34(2) window is checked separately). */
    public function canIssueCreditNote(): bool
    {
        return ! $this->isDraft()
            && ! $this->isCancelled()
            && (float) $this->grand_total > (float) $this->credited_amount;
    }

    /**
     * Only a draft can be deleted. An invoice that was issued keeps its row
     * for good, cancelled or not: its number is part of the series reported
     * in GSTR-1 Table 13, and a deleted row leaves a gap nobody can explain
     * to the officer. (A cancelled row that never got a number is a draft in
     * all but name, so it may go.)
     */
    public function canBeDeleted(): bool
    {
        if ($this->isEditable()) {
            return true;
        }

        return $this->isCancelled() && $this->finalized_at === null && blank($this->invoice_number);
    }

    /** Today's date in India: the day every "not in the future" rule is read against. */
    public static function todayInIndia(): string
    {
        return now('Asia/Kolkata')->toDateString();
    }

    /**
     * Why this draft cannot be issued yet because of its date, or null.
     * s.31: an invoice is issued before or at the time of supply, and the
     * e-invoice portal refuses a document dated after the day it is
     * reported. A draft may carry a later date; it is issued on that day.
     */
    public function issueDateProblem(): ?string
    {
        if ($this->invoice_date && $this->invoice_date->toDateString() > self::todayInIndia()) {
            return 'This invoice is dated ' . $this->invoice_date->format('d M Y')
                . '. Issue it on that day, or change the date to today or earlier.';
        }

        return null;
    }

    /**
     * The books lock for a draft's date. A new draft cannot be dated inside
     * a closed period. An existing draft is checked only when its date
     * changes, so one already left there can still be opened and moved out.
     */
    public static function draftDateLockProblem(Company $company, ?string $date, ?self $existing = null): ?string
    {
        if (blank($date) || ! $company->isBooksLockedOn($date)) {
            return null;
        }
        if ($existing?->invoice_date && $existing->invoice_date->toDateString() === \Illuminate\Support\Carbon::parse($date)->toDateString()) {
            return null;
        }

        return "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the invoice after that.";
    }

    /**
     * An issued invoice dated inside closed books is frozen as filed: not
     * even its notes, due date or transport details change.
     */
    public function softEditLockProblem(): ?string
    {
        $company = $this->company;

        return $company && $company->isBooksLockedOn($this->invoice_date)
            ? "Books are locked up to {$company->books_locked_until->format('d M Y')}. This invoice cannot be changed."
            : null;
    }

    /**
     * Validation for the fields an issued invoice may still change (notes,
     * terms, due date, transport). A due date before the invoice date would
     * make the bill overdue before it existed; that is checked only when the
     * due date is changed, so an older invoice saved that way keeps working.
     */
    public function softEditRules(array $input): array
    {
        $due = ['nullable', 'date'];
        $given = $input['due_date'] ?? null;
        if ($this->invoice_date && filled($given) && is_string($given)) {
            try {
                $changed = \Illuminate\Support\Carbon::parse($given)->toDateString() !== $this->due_date?->toDateString();
            } catch (\Throwable) {
                $changed = true; // not a date: the 'date' rule answers it
            }
            if ($changed) {
                $due[] = 'after_or_equal:' . $this->invoice_date->toDateString();
            }
        }

        return [
            'due_date' => $due,
            'notes' => ['nullable', 'string'],
            'terms' => ['nullable', 'string'],
            'transporter_name' => ['nullable', 'string', 'max:120'],
            'transporter_id' => ['nullable', 'string', 'max:40'],
            'vehicle_number' => ['nullable', 'string', 'max:30'],
            'transport_mode' => ['nullable', 'string', 'in:Road,Rail,Air,Ship'],
            'eway_bill_number' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function softEditMessages(): array
    {
        return [
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date ('
                . $this->invoice_date?->format('d M Y') . ').',
        ];
    }

    /**
     * Whether a "pay" prompt (UPI QR, "Scan to pay", "Pay via UPI") belongs
     * on this invoice: something is still owed and it has not been cancelled.
     */
    public function isPayable(): bool
    {
        return ! $this->isCancelled() && (float) $this->balance > 0;
    }

    /** Full edit (line items, customer, dates, amounts). Drafts only. */
    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Call inside a transaction before writing a draft's figures: waits for
     * anyone issuing this invoice (they hold the same company lock) and says
     * whether it is still a draft. Without it a save that had already passed
     * isEditable() rewrote an invoice issued in the meantime.
     */
    public function lockIfDraft(): bool
    {
        $this->company()->lockForUpdate()->first();

        return static::whereKey($this->getKey())->lockForUpdate()->value('status') === 'draft';
    }

    /**
     * Soft-edit allowed (notes, terms, due date, transporter details).
     * Finalized invoices can fix non-amount fields; cancelled cannot.
     */
    public function isSoftEditable(): bool
    {
        return in_array($this->status, ['draft', 'final', 'partially_paid', 'paid'], true);
    }

    /**
     * Single source of truth for "what name do we show for this invoice?".
     *
     * Logic is driven by status — NOT by inspecting the invoice_number string —
     * so the answer stays correct even if the operator chose an unusual prefix
     * (e.g. starting with "DRAFT-" by accident in Company settings).
     *
     *   • status === 'draft'           → "Draft #{id}"     (no number assigned yet)
     *   • status === 'cancelled' + no number → "Draft #{id}" (cancelled before finalize)
     *   • Anything else with a number  → the assigned invoice_number
     *   • Defensive: if status is non-draft but the number is empty for any
     *     reason, fall back to "Draft #{id}" so the UI never renders a blank.
     */
    public function displayNumber(): string
    {
        if ($this->isDraft() || ! $this->invoice_number) {
            return 'Draft #' . $this->id;
        }
        return $this->invoice_number;
    }

    /**
     * File-system-safe name for PDF downloads. Invoice numbers under the
     * FY-format option (e.g. "ACME/2026-27/0001") contain '/' which Symfony's
     * Content-Disposition header rejects. Replace any forbidden chars with '-'.
     */
    public function filenameSafeNumber(): string
    {
        $raw = $this->isDraft() ? 'draft-' . $this->id : ($this->invoice_number ?: 'draft-' . $this->id);
        // Forbidden in Content-Disposition + most file systems
        return preg_replace('~[\\\\/\\:\\*\\?"<>\\|\\s]+~', '-', $raw);
    }

    /**
     * Last legally-permitted date to issue a credit note against this invoice.
     *
     * CGST Section 34(2): a credit note must be declared in the return for
     * the month of issue, but NO LATER THAN the 30th day of November
     * following the end of the financial year in which the original supply
     * was made. After this date the supplier loses the right to reduce their
     * GST liability via a credit note (commercial credit notes without GST
     * impact are still possible, but those are out of scope for our tool).
     *
     * Indian FY runs Apr 1 → Mar 31. So:
     *   • Supply on 15-Aug-2024 (FY 2024-25) → CN deadline 30-Nov-2025
     *   • Supply on 02-Apr-2024 (FY 2024-25) → CN deadline 30-Nov-2025
     *   • Supply on 31-Mar-2025 (FY 2024-25) → CN deadline 30-Nov-2025
     */
    public function creditNoteDeadline(): ?\Carbon\Carbon
    {
        if (! $this->invoice_date) {
            return null;
        }
        $invoiceMonth = (int) $this->invoice_date->format('n');
        $invoiceYear = (int) $this->invoice_date->format('Y');
        // FY end year: if month >= April, FY ends in (year + 1); else (year)
        $fyEndYear = $invoiceMonth >= 4 ? $invoiceYear + 1 : $invoiceYear;
        return \Carbon\Carbon::create($fyEndYear, 11, 30)->endOfDay();
    }

    /**
     * Whether the Section 34(2) window for this invoice has closed.
     * Driven by today's date vs creditNoteDeadline().
     */
    public function isCreditNoteWindowClosed(?\Carbon\Carbon $on = null): bool
    {
        $deadline = $this->creditNoteDeadline();
        if (! $deadline) {
            return false;
        }
        return ($on ?? now())->gt($deadline);
    }

    /**
     * Whole days left before the Section 34(2) credit-note window closes.
     * Negative once the deadline has passed, null if no invoice date. Used to
     * warn the operator *before* the window shuts, not only when they try to
     * issue a credit note after it has.
     */
    public function creditNoteDaysLeft(?\Carbon\Carbon $on = null): ?int
    {
        $deadline = $this->creditNoteDeadline();
        if (! $deadline) {
            return null;
        }
        return (int) ($on ?? now())->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);
    }

    /** Whether the document-type columns exist (their migration has run). */
    public static function documentTypesReady(): bool
    {
        static $ready = null;

        return $ready ??= \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'document_type');
    }

    /** A debit note (Section 34(3)): more value or tax on an invoice already issued. */
    public function isDebitNote(): bool
    {
        return ($this->document_type ?? 'invoice') === 'debit_note';
    }

    /** The invoice a debit note adds to. */
    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_invoice_id');
    }

    /**
     * Next debit note number of the business for the date's financial year,
     * its own series as Rule 53 asks: DN/26-27/0001.
     */
    public static function nextDebitNoteNumber(int $companyId, $date): string
    {
        $d = \Illuminate\Support\Carbon::parse($date ?? now());
        $fy = $d->month >= 4 ? $d->year : $d->year - 1;
        $prefix = 'DN/' . substr((string) $fy, 2) . '-' . substr((string) ($fy + 1), 2) . '/';
        $n = self::where('company_id', $companyId)->where('invoice_number', 'like', $prefix . '%')->count();
        do {
            $number = $prefix . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        } while (self::where('company_id', $companyId)->where('invoice_number', $number)->exists());

        return $number;
    }

    /** The number this draft would get if issued now: its own series for a debit note. */
    public function nextNumberPreview(): ?string
    {
        if ($this->isDebitNote()) {
            return self::nextDebitNoteNumber((int) $this->company_id, now());
        }

        return $this->company?->nextInvoiceNumber();
    }

    /** "invoice" or "debit note", for sentences. */
    public function docWord(): string
    {
        return $this->isDebitNote() ? 'debit note' : 'invoice';
    }

    /**
     * Decide what title goes on the invoice (heading + PDF + print + email).
     *
     * Three-way logic, driven entirely by the company's GST profile + tax
     * actually charged. No operator action required.
     *
     *   • Company has no GSTIN
     *       → "Invoice"  (unregistered seller, outside CGST Rules 46/49)
     *   • Company is a composition dealer
     *       → "Bill of Supply"  (CGST Rule 49 + Section 31(3)(c) — composition
     *         dealers cannot collect tax on supplies, must NOT issue Tax Invoice)
     *   • Otherwise (registered, regular scheme)
     *       → "Tax Invoice"  (CGST Rule 46 — registered person, taxable supply)
     *
     * The composition branch is paired with a mandatory footer note on the
     * PDF — see invoices/pdf.blade.php — which the regulation also requires.
     */
    public function documentTitle(): string
    {
        if ($this->isDebitNote()) {
            return 'Debit Note';
        }
        if (! $this->seller()?->gstin) {
            return 'Invoice';
        }
        if ($this->isCompositionBill()) {
            return 'Bill of Supply';
        }
        // Rule 49: only nil-rated or exempt goods or services, so no tax at
        // all, is a bill of supply, as the GSTR-1 export calls it. Not a
        // reverse-charge invoice (the buyer pays the tax) or a zero-rated
        // export or SEZ supply. Invoices issued before this rule came in keep
        // the title they were issued with.
        $issuedBefore = $this->finalized_at && $this->finalized_at->lt(self::NIL_BILL_OF_SUPPLY_FROM);
        if (! $issuedBefore && $this->exists && (float) $this->total_tax == 0.0 && ! $this->reverse_charge && ! $this->isZeroRated()
            && ($this->relationLoaded('items') ? $this->items->where('gst_rate', '>', 0)->isEmpty() : $this->items()->where('gst_rate', '>', 0)->doesntExist())) {
            return 'Bill of Supply';
        }

        return 'Tax Invoice';
    }

    /** From when an all-nil invoice is titled "Bill of Supply" (see documentTitle). */
    public const NIL_BILL_OF_SUPPLY_FROM = '2026-12-08 00:00:00';

    /**
     * CGST Rule 48(1): when goods are supplied, three copies of the invoice
     * are required (Original/Recipient, Duplicate/Transporter, Triplicate/
     * Supplier). For services, only two copies (Original/Recipient,
     * Duplicate/Supplier).
     *
     * Goods carry HSN codes; services use SAC codes which start with '99'.
     * If any line item is goods (or HSN is missing — safer default), we
     * treat the whole invoice as a goods supply.
     */
    public function defaultCopyCount(): int
    {
        $items = $this->items ?? collect();
        if ($items->isEmpty()) {
            return 3;
        }
        $allServices = $items->every(fn ($i) => is_string($i->hsn_sac) && str_starts_with(trim($i->hsn_sac), '99'));
        return $allServices ? 2 : 3;
    }

    /**
     * Labels for printed copies, ordered as required by Rule 48(1).
     * Returns 1, 2 or 3 entries depending on $count.
     */
    public function copyLabels(int $count): array
    {
        $count = max(1, min(3, $count));
        return match ($count) {
            1 => ['Original for Recipient'],
            2 => ['Original for Recipient', 'Duplicate for Supplier'],
            3 => ['Original for Recipient', 'Duplicate for Transporter', 'Triplicate for Supplier'],
        };
    }

    /**
     * Labels for a caller-selected subset of copies. Accepts any of the keys
     * 'recipient' (Customer), 'transporter' (Delivery) and 'supplier'
     * (Supplier); the returned labels are always kept in Rule 48(1) order
     * regardless of the order the keys are passed in. Unknown keys are ignored;
     * an empty/invalid selection falls back to a single recipient copy.
     */
    public function copyLabelsFor(array $types): array
    {
        // Rule 48(1), goods: Original/Recipient, Duplicate/Transporter,
        // Triplicate/Supplier. Rule 48(2), services: Original/Recipient,
        // Duplicate/Supplier - there is no transporter copy.
        $services = $this->defaultCopyCount() === 2;
        $map = [
            'recipient' => 'Original for Recipient',
            'transporter' => 'Duplicate for Transporter',
            'supplier' => $services ? 'Duplicate for Supplier' : 'Triplicate for Supplier',
        ];

        $labels = [];
        foreach ($map as $key => $label) {
            if ($services && $key === 'transporter') {
                continue;
            }
            if (in_array($key, $types, true)) {
                $labels[] = $label;
            }
        }

        return $labels ?: ['Original for Recipient'];
    }

    /**
     * A draft can carry an advance - the "Paid amount" box on the form - with
     * no Payment row behind it. Give it one when the invoice is issued, so
     * every later recompute from payments()->sum('amount') still counts the
     * advance instead of wiping it on the first recorded payment. Returns
     * the receipt created, or null when there was nothing to book.
     *
     * Caller must hold the transaction; the company row is locked here for
     * the receipt counter, as recordPayment does.
     */
    public function bookAdvanceAsPayment(): ?Payment
    {
        $received = (float) $this->payments()->sum('amount');
        $advance = round((float) $this->paid_amount - $received, 2);
        // Never a receipt for more than the bill: an advance typed larger than
        // the total would book money the customer was never asked for.
        $advance = min($advance, round((float) $this->grand_total - $received, 2));
        if ($advance <= 0) {
            return null;
        }
        if ((float) $this->paid_amount > (float) $this->grand_total) {
            $this->forceFill([
                'paid_amount' => $this->grand_total,
                'balance' => round(0 - (float) $this->credited_amount, 2),
                'status' => 'paid',
            ])->save();
        }

        $company = $this->company()->lockForUpdate()->first();
        $company->increment('receipt_counter');
        $receiptNumber = $company->receipt_prefix . '-' .
            str_pad((string) $company->receipt_counter, $company->receipt_number_padding, '0', STR_PAD_LEFT);

        // As chosen next to "Paid amount" on the form; invoices from before
        // that choice existed (and API clients that do not send it) book cash.
        $methods = array_keys(config('payment_methods.methods', []));
        $method = in_array($this->paid_method, $methods, true)
            ? $this->paid_method
            : (in_array('cash', $methods, true) ? 'cash' : ($methods[0] ?? 'cash'));

        return Payment::create([
            'user_id' => $this->user_id,
            'company_id' => $this->company_id,
            'invoice_id' => $this->id,
            'receipt_number' => $receiptNumber,
            'received_at' => ($this->invoice_date ?? now())->toDateString(),
            'amount' => $advance,
            'tds_amount' => 0,
            'method' => $method,
            'reference_number' => $this->paid_reference ?: null,
            'notes' => 'Advance recorded on the invoice',
        ]);
    }

    /**
     * Generate the share/reminder message text — WhatsApp, SMS, email body all
     * use this so a single source of truth controls what customers see.
     *
     * Crucially: balance is read fresh from $this at call time. The well known
     * pattern of "got a Balance Due message AFTER I paid cash" cannot happen
     * here because:
     *   1. ReminderService::isEligible() rejects invoices with balance ≤ 0
     *   2. This method emits a "Thank you for payment" message when paid
     *   3. Reminders are synchronous (not queued) so there is no race with payments
     *
     * @param string $context  'share' (manual click), 'reminder' (payment chase), 'thanks' (post-payment)
     */
    public function shareMessageText(string $context = 'share'): string
    {
        $cust = $this->customer;
        $company = $this->company;
        $name = trim($cust?->name ?? '') ?: 'there';
        $business = trim($company?->name ?? '') ?: 'Us';
        $docTitle = $this->documentTitle();
        $number = $this->invoice_number ?: ('#' . $this->id);
        // Indian grouping (₹1,17,000.00) - the message goes to an Indian customer.
        $grand = inr((float) $this->grand_total);
        // What is owed is the total less payments AND credit notes (the
        // balance column), so a credited bill is never chased for its total.
        $balance = (float) $this->balance;
        $paid = (float) $this->paid_amount;
        $credited = (float) $this->credited_amount;
        $upi = trim((string) ($company?->upi_id ?? ''));

        // Build a public link only if the invoice is finalized — drafts have no
        // shareable identity yet, and cancelled invoices are blocked at the
        // public route (HTTP 410). Generating it for those wastes signed tokens.
        $url = $this->finalized_at && ! $this->isCancelled()
            ? \App\Http\Controllers\InvoiceShareController::makePublicUrl($this)
            : null;

        $lines = ["Hi {$name},"];
        $lines[] = '';

        if ($this->isCancelled()) {
            $lines[] = "{$docTitle} {$number} has been cancelled. Please ignore it.";
            $lines[] = '';
            $lines[] = 'Regards,';
            $lines[] = $business;
            return implode("\n", $lines);
        }

        // PAID IN FULL — explicit thank-you message. Prevents the well known
        // trust-killer where users get "Balance Due" reminders after paying.
        // It quotes what was actually paid, as the rest may have been credited.
        if ($balance <= 0 && $paid > 0) {
            $lines[] = 'Thank you for the payment of ₹' . inr($paid) . " for {$docTitle} {$number}.";
            if ($url) {
                $lines[] = '';
                $lines[] = "Receipt: {$url}";
            }
            $lines[] = '';
            $lines[] = 'Regards,';
            $lines[] = $business;
            return implode("\n", $lines);
        }

        // Nothing paid and nothing owed: credit notes cover the whole bill.
        // No due date, no overdue days, no "pay" prompt.
        if ($balance <= 0 && $credited > 0) {
            $lines[] = "{$docTitle} {$number} for ₹{$grand} is fully credited. Nothing is due.";
            if ($url) {
                $lines[] = '';
                $lines[] = "View & download: {$url}";
            }
            $lines[] = '';
            $lines[] = 'Regards,';
            $lines[] = $business;
            return implode("\n", $lines);
        }

        // PART PAID OR PART CREDITED: quote what is still owed.
        if (($paid > 0 || $credited > 0) && $balance > 0) {
            $balStr = inr($balance);
            $lines[] = "Sharing {$docTitle} {$number} for ₹{$grand}.";
            if ($paid > 0) {
                $lines[] = 'Already received: ₹' . inr($paid) . '.';
            }
            if ($credited > 0) {
                $lines[] = 'Credit notes: ₹' . inr($credited) . '.';
            }
            $dueClause = $this->due_date
                ? " (due by " . $this->due_date->format('d M Y') . ")"
                : '';
            $lines[] = "Balance: ₹{$balStr}{$dueClause}.";
        } else {
            // Fully unpaid — vary the language based on overdue/due-today/future.
            $today = \Illuminate\Support\Carbon::now()->startOfDay();
            $due = $this->due_date?->copy()->startOfDay();
            $intro = match (true) {
                $due === null               => "Sharing {$docTitle} {$number} for ₹{$grand}.",
                $today->greaterThan($due)   => "{$docTitle} {$number} for ₹{$grand} is "
                                                . (int) $today->diffInDays($due, true)
                                                . " day(s) overdue.",
                $today->equalTo($due)       => "{$docTitle} {$number} for ₹{$grand} is due today.",
                default                     => "Sharing {$docTitle} {$number} for ₹{$grand}. Due by " . $due->format('d M Y') . ".",
            };
            $lines[] = $intro;
        }

        if ($url) {
            $lines[] = '';
            $lines[] = "View & download: {$url}";
        }
        if ($upi !== '') {
            $lines[] = "Pay via UPI: {$upi}";
        }
        $lines[] = '';
        $lines[] = 'Regards,';
        $lines[] = $business;

        return implode("\n", $lines);
    }

    /**
     * Convenience helper for callers that want a `wa.me/<digits>?text=...` URL.
     * Returns null when there's no usable phone (UI hides the button in that case).
     */
    public function whatsAppShareLink(string $context = 'share'): ?string
    {
        $digits = self::whatsAppNumber($this->customer?->phone);
        if ($digits === null) return null;
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($this->shareMessageText($context));
    }

    /**
     * A phone number as wa.me needs it: digits only, with the country code.
     * Most customers are saved as a bare 10-digit Indian mobile
     * ("98765 00001"), and wa.me/9876500001 opens no chat, so:
     *   9876500001        → 919876500001
     *   09876500001       → 919876500001
     *   +91 98765 00001   → 919876500001 (already has the code)
     *   +1 415 555 0100   → 14155550100  (left as typed)
     * Null when there are fewer than 10 digits.
     */
    public static function whatsAppNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) < 10) {
            return null;
        }
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        if (strlen($digits) === 11 && $digits[0] === '0') {
            return '91' . substr($digits, 1);
        }
        // "0091 98765 00001": the international prefix, not part of the number.
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        return $digits;
    }
}
