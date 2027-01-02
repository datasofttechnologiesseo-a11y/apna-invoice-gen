<?php

namespace App\Services;

use App\Exceptions\BooksLockedException;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Purchase invoices (the supplier invoices you receive) and the payments made
 * against them. The web pages and the mobile app both go through here, so a
 * bill is validated, taxed, booked, locked, paid and removed by the same rules
 * whichever door it came in by.
 *
 * Writes inside a closed period throw App\Exceptions\BooksLockedException,
 * which each door renders its own way.
 */
class PurchaseBook
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly StockLedger $stock,
    ) {}

    // ---- Reading ------------------------------------------------------------

    /**
     * The purchase invoices list with its filters: one vendor, a search on the
     * bill number / vendor name / GSTIN, status (unpaid | paid | overdue) and
     * a bill-date range.
     */
    public function listQuery(Company $company, Request $request, ?Vendor $vendor = null): HasMany|Builder
    {
        return $company->purchaseBills()
            ->with('vendor:id,name,gstin')
            ->when($vendor, fn ($q) => $q->where('vendor_id', $vendor->id))
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('bill_number', $s)
                    ->orWhereHas('vendor', fn ($v) => $v->whereLiteralLike('name', $s)
                        ->orWhereLiteralLike('gstin', strtoupper($s)));
            }))
            ->when($request->status === 'unpaid', fn ($q) => $q->where('balance', '>', 0))
            ->when($request->status === 'paid', fn ($q) => $q->where('balance', '<=', 0))
            ->when($request->status === 'overdue', fn ($q) => $q->where('balance', '>', 0)->whereDate('due_date', '<', today()))
            // By the date a bill counts in the books, as the purchase register,
            // GSTR-3B and the P&L: a bill booked late counts when it was booked.
            ->when($request->from, fn ($q, $d) => $q->whereDate(DB::raw('COALESCE(booked_on, bill_date)'), '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate(DB::raw('COALESCE(booked_on, bill_date)'), '<=', $d))
            ->orderByDesc('bill_date')
            ->orderByDesc('id');
    }

    /** The payables strip above the list. */
    public function summary(Company $company): array
    {
        $open = $company->purchaseBills()->where('balance', '>', 0);

        return [
            'payable' => (float) (clone $open)->sum('balance'),
            'open_count' => (clone $open)->count(),
            'overdue' => (float) (clone $open)->whereDate('due_date', '<', today())->sum('balance'),
            'due_7_days' => (float) (clone $open)->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(7))->sum('balance'),
            // The credit this month's GSTR-3B takes on purchase invoices: by the
            // month a bill is booked in (a late one counts when it is entered),
            // leaving out credit past the s.16(4) time limit.
            'itc_this_month' => round((float) $company->purchaseBills()
                ->where('itc_eligible', true)
                ->whereBetween(DB::raw('COALESCE(booked_on, bill_date)'), [now()->startOfMonth(), now()->endOfMonth()])
                ->get(['id', 'bill_date', 'booked_on', 'total_tax'])
                ->reject(fn (PurchaseBill $b) => $b->isItcTimeBarred(now()->endOfMonth()))
                ->sum('total_tax'), 2),
        ];
    }

    /**
     * Soft warnings about the input credit on a bill, for its page and its
     * edit form: past the s.16(4) time limit, or reversed under Rule 37
     * because the supplier was not paid within 180 days. Nothing is blocked.
     *
     * @return array{time_bar?: string, rule37?: string}
     */
    public function creditNotes(PurchaseBill $bill): array
    {
        if (! $bill->exists || ! $bill->itc_eligible) {
            return [];
        }
        if ($bill->isItcTimeBarred()) {
            return ['time_bar' => $this->timeBarNote($bill)];
        }
        $notes = [];
        if ($bill->rule37Applies() && (float) $bill->balance > 0 && now()->gt($bill->rule37PayBy()->endOfDay())) {
            $r37 = $bill->rule37Position();
            $credit = $r37['total'] > 0 ? round(($r37['igst'] + $r37['cgst'] + $r37['sgst']) * $r37['unpaid'] / $r37['total'], 2) : 0.0;
            $notes['rule37'] = 'Not paid within 180 days of the invoice date (by '.$bill->rule37PayBy()->format('d M Y').'). Input credit of ₹'.inr($credit)
                .' on the unpaid part is reversed in the GSTR-3B for '.$bill->rule37ReversalOn()->format('F Y')
                .' (Rule 37). It is claimed again in the month you pay.';
        }

        return $notes;
    }

    /** Why the credit on a time-barred bill is left out of GSTR-3B. */
    public function timeBarNote(PurchaseBill $bill): string
    {
        $deadline = PurchaseBill::itcPeriodDeadline($bill->bill_date);

        return 'Its input tax credit is time-barred: under Section 16(4) credit on an invoice dated '
            .$bill->bill_date->format('d M Y').' can be claimed only up to the GSTR-3B for '.$deadline->format('F Y')
            .'. The GST is left out of GSTR-3B and stays a cost.';
    }

    /** What the page says after a bill is recorded (late booking, time bar). */
    public function createdMessage(PurchaseBill $bill): string
    {
        // A new bill carries a booked date when its own date was locked, or
        // when it came in after its s.16(4) credit limit (see create()).
        $lateBooking = $bill->booked_on !== null && $bill->company->isBooksLockedOn($bill->bill_date);
        $pastLimit = $bill->booked_on !== null && ! $lateBooking;

        $status = $lateBooking
            ? "Purchase invoice {$bill->bill_number} recorded. Its date ({$bill->bill_date->format('d M Y')}) is in a locked period, so it is booked on {$bill->booked_on->format('d M Y')} and its input tax credit counts in ".$bill->booked_on->format('F Y')."'s GSTR-3B."
            : "Purchase invoice {$bill->bill_number} recorded and added to expenses.";
        // Recorded all the same (it is a real cost), but its credit is lost.
        if ($bill->itc_eligible && $bill->isItcTimeBarred()) {
            $status = "Purchase invoice {$bill->bill_number} recorded"
                .($lateBooking ? " and booked on {$bill->booked_on->format('d M Y')}, as its date is in a locked period. "
                    : ($pastLimit ? " and booked on {$bill->booked_on->format('d M Y')}, so the return already filed for ".$bill->bill_date->format('F Y').' does not change. ' : ' and added to expenses. '))
                .$this->timeBarNote($bill);
        }

        return $status;
    }

    public function methodLabel(?string $method): string
    {
        return config("payment_methods.methods.{$method}.label") ?? strtoupper((string) $method);
    }

    // ---- Validation ---------------------------------------------------------

    public function validated(Request $request, Company $company, ?int $ignoreId = null): array
    {
        $methods = array_keys(config('payment_methods.methods', []));
        $categories = array_keys(config('expense_categories', []));

        $data = $request->validate([
            'vendor_id' => ['required', 'integer'],
            'bill_number' => ['required', 'string', 'max:40',
                // One vendor cannot give you the same bill number twice in a
                // financial year; most start again from 1 in April.
                Rule::unique('purchase_bills', 'bill_number')
                    ->where(fn ($q) => $q->where('company_id', $company->id)->where('vendor_id', (int) $request->input('vendor_id'))
                        ->whereBetween('bill_date', self::financialYear($request->input('bill_date'))))
                    ->ignore($ignoreId)],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'is_interstate' => ['nullable', 'boolean'],
            'reverse_charge' => ['nullable', 'boolean'],
            'itc_eligible' => ['nullable', 'boolean'],
            // Import of goods, import of services, ISD invoice (GSTR-3B 4(A)(1), (2), (4)).
            'bill_type' => ['nullable', 'string', 'in:'.implode(',', array_keys(PurchaseBill::TYPES))],
            'bill_of_entry_number' => ['nullable', 'required_if:bill_type,import_goods', 'string', 'max:20'],
            'bill_of_entry_date' => ['nullable', 'required_if:bill_type,import_goods', 'date', 'before_or_equal:today'],
            'port_code' => ['nullable', 'required_if:bill_type,import_goods', 'string', 'regex:/^[A-Za-z0-9]{6}$/'],
            'expense_category' => ['nullable', 'string', 'in:'.implode(',', $categories)],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'paid_now' => ['nullable', 'numeric', 'min:0', 'max:' . \App\Support\AmountLimits::MONEY],
            // One discount for the whole bill (bottom box), spread before tax.
            'bill_discount' => ['nullable', 'numeric', 'min:0', 'max:' . \App\Support\AmountLimits::MONEY],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'string', 'in:'.implode(',', $methods)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.hsn_sac' => ['nullable', 'string', 'max:10'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:' . \App\Support\AmountLimits::QUANTITY, 'decimal:0,3'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:' . \App\Support\AmountLimits::MONEY, 'decimal:0,2'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:' . \App\Support\AmountLimits::MONEY],
            'items.*.gst_rate' => ['required', 'numeric', 'in:'.implode(',', config('gst.allowed_values'))],
            // Rule 42: what the line's credit is used for (common by default).
            'items.*.itc_use' => ['nullable', 'in:'.implode(',', \App\Support\TaxCategory::ITC_USES)],
        ], [
            // Shown under the field, so they name the problem and the fix.
            'vendor_id.required' => 'Select the vendor.',
            'bill_number.required' => "Enter the vendor's invoice number.",
            'bill_number.unique' => 'This invoice number from this vendor is already recorded.',
            'bill_date.before_or_equal' => 'The invoice date cannot be in the future.',
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date.',
            'paid_on.before_or_equal' => 'The payment date cannot be in the future.',
            'bill_of_entry_number.required_if' => 'Enter the bill of entry number.',
            'bill_of_entry_date.required_if' => 'Enter the bill of entry date.',
            'bill_of_entry_date.before_or_equal' => 'The bill of entry date cannot be in the future.',
            'port_code.required_if' => 'Enter the 6 character port code, as on the bill of entry.',
            'port_code.regex' => 'The port code has 6 letters or digits, such as INNSA1.',
            'items.required' => 'Add at least one line.',
            'items.*.description.required' => 'Enter a description.',
            'items.*.quantity.min' => 'Quantity must be more than 0.',
            'items.*.gst_rate.in' => 'Choose a GST rate from the list.',
        ], [
            'items.*.description' => 'description',
            'items.*.hsn_sac' => 'HSN/SAC',
            'items.*.quantity' => 'quantity',
            'items.*.unit' => 'unit',
            'items.*.rate' => 'rate',
            'items.*.gst_rate' => 'GST rate',
            'items.*.product_id' => 'item',
        ]);

        if (array_key_exists('bill_discount', $data)) {
            $gross = $this->calculator->valueAfterLineDiscounts($data['items']);
            if ((float) $data['bill_discount'] > $gross + 0.001) {
                throw ValidationException::withMessages([
                    'bill_discount' => 'Discount cannot be more than the items total (₹'.inr($gross).').',
                ]);
            }
            $data['items'] = $this->calculator->apportionDiscount($data['items'], (float) ($data['bill_discount'] ?? 0));
        }

        $this->refuseSameSupplierInvoice($company, $data, $ignoreId);

        // Checkboxes: absent means unticked. ITC defaults to ticked in the form.
        $data['itc_eligible'] = $request->boolean('itc_eligible') && ! $company->composition_dealer;
        $data['reverse_charge'] = $request->boolean('reverse_charge');
        if ($request->has('is_interstate')) {
            $data['is_interstate'] = $request->boolean('is_interstate');
        }

        return $data;
    }

    /** Validation rules for a payment against this bill. */
    public function paymentRules(PurchaseBill $bill): array
    {
        $remaining = round(max(0, (float) $bill->balance), 2);
        $methods = array_keys(config('payment_methods.methods', []));

        return [
            'amount' => ['required', 'numeric', 'min:0.01', "max:{$remaining}"],
            'method' => ['required', 'string', 'in:'.implode(',', $methods)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /**
     * First and last moment of the financial year of a date (today's for a
     * date that cannot be read, which has its own message).
     *
     * @return array{Carbon, Carbon}
     */
    public static function financialYear(mixed $date): array
    {
        try {
            $d = Carbon::parse($date ?: 'today');
        } catch (\Throwable) {
            $d = Carbon::today();
        }
        $start = Carbon::create($d->month >= 4 ? $d->year : $d->year - 1, 4, 1)->startOfDay();

        return [$start, $start->copy()->addYear()->subDay()->endOfDay()];
    }

    /**
     * One supplier invoice is booked once. The supplier is its GSTIN, which
     * can sit on two vendor records, and the number is compared the way
     * GSTR-2B matching compares it ("DC/2026/0117" is "DC-2026-117"), within
     * the financial year of the bill date (suppliers restart numbering each
     * year). Booking it twice claimed its input credit twice.
     */
    private function refuseSameSupplierInvoice(Company $company, array $data, ?int $ignoreId): void
    {
        $gstin = $company->vendors()->whereKey((int) $data['vendor_id'])->value('gstin');
        if (! $gstin) {
            return;
        }
        $matcher = app(Gstr2bMatcher::class);
        $key = $matcher->key($gstin, (string) $data['bill_number']);

        $same = $company->purchaseBills()
            ->with('vendor:id,name')
            ->whereHas('vendor', fn ($v) => $v->where('gstin', strtoupper($gstin)))
            ->whereBetween('bill_date', self::financialYear($data['bill_date']))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'vendor_id', 'bill_number', 'bill_date'])
            ->first(fn (PurchaseBill $b) => $matcher->key($gstin, $b->bill_number) === $key);

        if ($same) {
            throw ValidationException::withMessages([
                'bill_number' => "This invoice is already recorded as purchase invoice {$same->bill_number} dated {$same->bill_date->format('d M Y')}"
                    ." from {$same->vendor->name} (GSTIN {$gstin}). A supplier invoice can be recorded only once.",
            ]);
        }
    }

    // ---- Writing ------------------------------------------------------------

    /** Record a new purchase invoice (and the payment made with it, if any). */
    public function create(Company $company, User $user, array $data): PurchaseBill
    {
        // A supplier invoice that arrives after its month is locked keeps its
        // own date but is booked today, so the locked month's figures (and
        // the GSTR-3B already filed for it) do not change. Its input credit is
        // claimed in this month's return (s.16(4) allows a later month).
        if ($company->isBooksLockedOn($data['bill_date'])) {
            if ($company->isBooksLockedOn(now()->toDateString())) {
                throw new BooksLockedException("Books are locked up to {$company->books_locked_until->format('d M Y')}. Cannot add a purchase invoice dated on or before that.");
            }
            $data['booked_on'] = now()->toDateString();
        }
        // Entered after the s.16(4) limit for its credit (30 November after
        // its financial year): no return can carry that credit any more, and
        // the return for its own month was filed long ago. It is booked
        // today, where its GST counts as a cost, and the old return is left
        // as it was filed.
        elseif (now('Asia/Kolkata')->endOfMonth()->gt(PurchaseBill::itcPeriodDeadline(Carbon::parse($data['bill_date'])))) {
            $data['booked_on'] = now('Asia/Kolkata')->toDateString();
        }
        // A payment made with the bill is checked like any other payment.
        if ((float) ($data['paid_now'] ?? 0) > 0 && $company->isBooksLockedOn($data['paid_on'] ?? ($data['booked_on'] ?? $data['bill_date']))) {
            throw new BooksLockedException("Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the payment after that.", 'paid_on');
        }

        $bill = DB::transaction(function () use ($company, $user, $data) {
            $bill = $this->persist($company, $user, new PurchaseBill, $data);

            // "Paid now": the common case of a bill settled on the spot.
            if ((float) ($data['paid_now'] ?? 0) > 0) {
                $bill->payments()->create([
                    'user_id' => $user->id,
                    'company_id' => $company->id,
                    'paid_on' => $data['paid_on'] ?? ($data['booked_on'] ?? $data['bill_date']),
                    'amount' => min((float) $data['paid_now'], (float) $bill->grand_total),
                    'method' => $data['payment_method'] ?? 'neft',
                    'reference_number' => $data['reference_number'] ?? null,
                ]);
                $bill->syncPaymentTotals();
            }

            return $bill;
        });

        AuditLog::record('purchase_bill.created',
            "Purchase invoice {$bill->bill_number} from {$bill->vendor->name} · ₹".inr((float) $bill->grand_total),
            $bill);

        return $bill;
    }

    public function update(PurchaseBill $bill, User $user, array $data): PurchaseBill
    {
        $company = $bill->company;

        $lockedNow = $bill->booked_on
            // Booked late: its booked date decides, and its own (locked) date
            // may stay as it is, but cannot move to another locked date.
            ? $company->isBooksLockedOn($bill->booked_on)
                || ($data['bill_date'] !== $bill->bill_date->toDateString() && $company->isBooksLockedOn($data['bill_date']))
            : $company->isBooksLockedOn($bill->bill_date) || $company->isBooksLockedOn($data['bill_date']);
        if ($lockedNow) {
            throw new BooksLockedException("Books are locked up to {$company->books_locked_until->format('d M Y')}. This purchase invoice cannot be changed.");
        }

        $before = $this->auditSnapshot($bill);
        DB::transaction(function () use ($company, $user, $bill, $data) {
            $this->persist($company, $user, $bill, $data);
            $bill->syncPaymentTotals();
            // Cutting the bill below what is already paid would leave a
            // negative balance that no payables list or aging shows.
            if ((float) $bill->paid_amount > $bill->netTotal() + 0.004) {
                throw ValidationException::withMessages([
                    'items' => 'Payments of ₹'.inr((float) $bill->paid_amount)
                        .' are more than the new total of ₹'.inr($bill->netTotal())
                        .'. Remove a payment on the purchase invoice page first, then edit.',
                ]);
            }
            $this->refuseEditBelowNotes($bill);
        });

        // The bill carries input tax credit, so an edit is logged with the
        // figures before and after.
        $after = $this->auditSnapshot($bill);
        $total = (float) $before['grand_total'] === (float) $after['grand_total']
            ? '₹'.inr((float) $after['grand_total'])
            : '₹'.inr((float) $before['grand_total']).' to ₹'.inr((float) $after['grand_total']);
        AuditLog::record('purchase_bill.updated',
            "Purchase invoice {$bill->bill_number} from {$bill->vendor->name} updated · {$total}",
            $bill,
            ['before' => $before, 'after' => $after]);

        return $bill;
    }

    /**
     * Delete a bill with its lines, payments, stock and mirrored expense.
     *
     * @return string the bill's label ("INV-1 from Vendor") for the message
     */
    public function delete(PurchaseBill $bill): string
    {
        $company = $bill->company;

        if ($company->isBooksLockedOn($bill->bookedDate())) {
            throw new BooksLockedException("Books are locked up to {$company->books_locked_until->format('d M Y')}. This purchase invoice cannot be deleted.");
        }
        // Money already paid to the supplier cannot vanish with the bill: it
        // would drop out of cash paid, the vendor's account and the bank
        // match. The same rule as a paid sales invoice, which cannot be
        // cancelled. Remove the payments first (each one is logged).
        if ($bill->payments()->exists()) {
            throw ValidationException::withMessages(['bill' => 'This purchase invoice has payments of ₹'.inr((float) $bill->payments()->sum('amount'))
                .' recorded. Remove the payments first if they were entered by mistake, then delete the invoice.']);
        }
        // The supplier's notes count in the returns of their own months.
        if (\App\Models\SupplierNote::available() && $bill->supplierNotes()->exists()) {
            throw ValidationException::withMessages(['bill' => 'This purchase invoice has supplier credit or debit notes recorded. Remove the notes first, then delete the invoice.']);
        }

        $label = "{$bill->bill_number} from {$bill->vendor->name}";
        $snapshot = $this->auditSnapshot($bill);
        DB::transaction(function () use ($bill) {
            if ($bill->expense_id) {
                Expense::where('id', $bill->expense_id)->delete();
            }
            $this->stock->removePurchase($bill);
            $bill->delete();
        });

        AuditLog::record('purchase_bill.deleted', "Purchase invoice {$label} deleted · ₹".inr((float) $snapshot['grand_total']), $bill, $snapshot);

        return $label;
    }

    /** Record a payment validated against paymentRules(). */
    public function recordPayment(PurchaseBill $purchaseBill, User $user, array $data): PurchasePayment
    {
        if ($purchaseBill->company->isBooksLockedOn($data['paid_on'])) {
            throw new BooksLockedException("Books are locked up to {$purchaseBill->company->books_locked_until->format('d M Y')}. Date the payment after that.", 'paid_on');
        }
        $reference = trim((string) ($data['reference_number'] ?? ''));
        $data['reference_number'] = $reference !== '' ? $reference : null;

        $payment = DB::transaction(function () use ($user, $purchaseBill, $data, $reference) {
            // Lock the bill row, then check again: the cap in the rules was
            // read before the lock, so a double submit or a second tab would
            // otherwise pay the vendor twice and leave a negative payable.
            $bill = PurchaseBill::whereKey($purchaseBill->id)->lockForUpdate()->firstOrFail();

            // The bank reference identifies one transfer. A part payment sent
            // twice passes the cap, so the reference is what stops it.
            if ($reference !== '' && $bill->payments()->whereRaw('LOWER(reference_number) = ?', [mb_strtolower($reference)])->exists()) {
                throw ValidationException::withMessages([
                    'reference_number' => "A payment with reference {$reference} is already recorded on this purchase invoice.",
                ]);
            }
            // Without a reference, the same amount, method and date a moment
            // ago is the same payment sent twice (a double click), unless the
            // user says it is a second payment. The same rule as sales receipts.
            if ($reference === '' && empty($data['confirm_duplicate'])) {
                $repeat = $bill->payments()->where('method', $data['method'])
                    ->whereDate('paid_on', Carbon::parse($data['paid_on'])->toDateString())
                    ->whereRaw('ABS(amount - ?) < 0.005', [round((float) $data['amount'], 2)])
                    ->where('created_at', '>=', now()->subMinutes(Invoice::DUPLICATE_PAYMENT_MINUTES))
                    ->latest('id')->first();
                if ($repeat) {
                    throw ValidationException::withMessages([
                        'confirm_duplicate' => 'A payment of ₹'.inr($data['amount']).' by '.$this->methodLabel($data['method'])
                            .' on this date was recorded '.$repeat->created_at->diffForHumans().'. If this is a second payment, tick "Record as a separate payment" and save again.',
                    ]);
                }
            }
            $owed = round($bill->netTotal() - (float) $bill->payments()->sum('amount'), 2);
            if ((float) $data['amount'] > $owed + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => $owed > 0
                        ? 'A payment was just recorded. Only ₹'.inr($owed).' is still owed on this purchase invoice.'
                        : 'A payment was just recorded. Nothing more is owed on this purchase invoice.',
                ]);
            }

            unset($data['confirm_duplicate']);
            $payment = $bill->payments()->create(array_merge($data, [
                'user_id' => $user->id,
                'company_id' => $bill->company_id,
            ]));
            $bill->syncPaymentTotals();
            $purchaseBill->setRawAttributes($bill->getAttributes(), true);

            return $payment;
        });

        AuditLog::record('purchase_payment.recorded',
            '₹'.inr((float) $payment->amount).' paid · '.$this->methodLabel($payment->method)
                .($payment->reference_number ? " · Ref {$payment->reference_number}" : '')
                ." · Purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name}",
            $payment,
            $this->paymentSnapshot($payment, $purchaseBill));

        return $payment;
    }

    public function removePayment(PurchaseBill $purchaseBill, PurchasePayment $payment): void
    {
        if ($purchaseBill->company->isBooksLockedOn($payment->paid_on)) {
            throw new BooksLockedException("Books are locked up to {$purchaseBill->company->books_locked_until->format('d M Y')}. This payment cannot be removed.");
        }

        $snapshot = $this->paymentSnapshot($payment, $purchaseBill);
        DB::transaction(function () use ($purchaseBill, $payment) {
            $payment->delete();
            $purchaseBill->syncPaymentTotals();
        });

        // The payment row is gone; the entry keeps what it was.
        AuditLog::record('purchase_payment.removed',
            '₹'.inr((float) $snapshot['amount']).' payment removed · '.$this->methodLabel($snapshot['method'])
                ." · Purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name}",
            $purchaseBill,
            $snapshot);
    }

    // ------------------------------------------------------------------

    /**
     * Write the bill, its lines and the mirrored expense row from validated
     * input. Taxes come from InvoiceCalculator so a purchase line is rounded
     * exactly like a sales line (each head at half the rate).
     */
    private function persist(Company $company, User $user, PurchaseBill $bill, array $data): PurchaseBill
    {
        $vendor = $company->vendors()->findOrFail($data['vendor_id']);
        // A vendor saved with a GSTIN but no state still has a state: the
        // GSTIN's first two digits. Without it the bill fell back to CGST+SGST.
        $vendorStateId = $vendor->state_id
            ?: ($vendor->gstin ? State::where('gst_code', substr($vendor->gstin, 0, 2))->value('id') : null);
        $isInterstate = array_key_exists('is_interstate', $data)
            ? (bool) $data['is_interstate']
            : $this->calculator->isInterstate($company->state_id, $vendorStateId);
        $reverseCharge = (bool) ($data['reverse_charge'] ?? false);

        // The kind of inward document. An import is an inter-State supply
        // (s.7(2) and 7(4) IGST Act), so its tax is IGST; import of services
        // is taxed under reverse charge (s.5(3) IGST Act); IGST on imported
        // goods is paid at customs and an ISD invoice is a distribution of
        // credit, neither under reverse charge.
        $type = PurchaseBill::typesAvailable() ? ($data['bill_type'] ?? $bill->type()) : PurchaseBill::TYPE_REGULAR;
        if (in_array($type, [PurchaseBill::TYPE_IMPORT_GOODS, PurchaseBill::TYPE_IMPORT_SERVICES], true)) {
            $isInterstate = true;
        }
        if ($type !== PurchaseBill::TYPE_REGULAR) {
            $reverseCharge = $type === PurchaseBill::TYPE_IMPORT_SERVICES;
        }

        // Under reverse charge the heads are the tax YOU pay, so they are
        // computed normally; only the amount owed to the vendor leaves them out.
        $calc = $this->calculator->recalculate(new Invoice, $data['items'], $isInterstate, false);
        $t = $calc['totals'];
        \App\Support\AmountLimits::guardTotals($t);

        // Owed to the vendor: the value only when the tax is paid elsewhere
        // (by you under reverse charge, or at customs on imported goods);
        // nothing on an ISD invoice, which only passes on credit.
        $owedToVendor = match (true) {
            $type === PurchaseBill::TYPE_ISD => 0.0,
            $reverseCharge, $type === PurchaseBill::TYPE_IMPORT_GOODS => $t['subtotal'],
            default => $t['subtotal'] + $t['total_tax'],
        };
        $grandTotal = round($owedToVendor);
        $roundOff = round($grandTotal - $owedToVendor, 2);

        $bill->fill([
            'user_id' => $bill->user_id ?? $user->id,
            'company_id' => $company->id,
            'vendor_id' => $vendor->id,
            'bill_number' => trim($data['bill_number']),
            'bill_date' => $data['bill_date'],
            'booked_on' => $data['booked_on'] ?? $bill->booked_on,
            'due_date' => $data['due_date'] ?? null,
            'is_interstate' => $isInterstate,
            'reverse_charge' => $reverseCharge,
            'itc_eligible' => (bool) ($data['itc_eligible'] ?? true) && ! $company->composition_dealer,
            'subtotal' => $t['subtotal'],
            'total_cgst' => $t['total_cgst'],
            'total_sgst' => $t['total_sgst'],
            'total_igst' => $t['total_igst'],
            'total_tax' => $t['total_tax'],
            'round_off' => $roundOff,
            'grand_total' => $grandTotal,
            'expense_category' => $data['expense_category'] ?? ($bill->expense_category ?: $this->defaultCategory($company, $data['items'])),
            'reference_number' => $data['reference_number'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        if (PurchaseBill::typesAvailable()) {
            $import = $type === PurchaseBill::TYPE_IMPORT_GOODS;
            $bill->fill([
                'bill_type' => $type,
                'bill_of_entry_number' => $import ? strtoupper(trim((string) ($data['bill_of_entry_number'] ?? ''))) ?: null : null,
                'bill_of_entry_date' => $import ? ($data['bill_of_entry_date'] ?? null) : null,
                'port_code' => $import ? strtoupper(trim((string) ($data['port_code'] ?? ''))) ?: null : null,
            ]);
        }
        if (! $bill->exists) {
            $bill->balance = $grandTotal;
            // An ISD invoice owes nothing to anyone.
            $bill->status = $type === PurchaseBill::TYPE_ISD ? PurchaseBill::STATUS_PAID : PurchaseBill::STATUS_UNPAID;
        }
        $bill->save();

        $bill->items()->delete();
        // Lines linked to an item of this company keep the link: that is what
        // brings stock in for items that track it.
        $ownProducts = $company->products()->pluck('id')->all();
        // Rule 42: how each line's credit is used, as picked on the form.
        $itcUses = array_map(fn ($i) => \App\Support\TaxCategory::itcUse($i['itc_use'] ?? null), array_values($data['items']));
        $bill->items()->createMany(array_map(function ($row, $k) use ($ownProducts, $itcUses) {
            $row['product_id'] = in_array((int) ($row['product_id'] ?? 0), $ownProducts, true) ? (int) $row['product_id'] : null;
            if (\App\Support\TaxCategory::columnsReady()) {
                $row['itc_use'] = $itcUses[$k] ?? \App\Support\TaxCategory::ITC_COMMON;
            }

            return $row;
        }, $calc['items'], array_keys($calc['items'])));
        $this->stock->syncPurchase($bill);

        // Mirror into the expense ledger so the P&L and expense exports see
        // it (same pattern as cash memos). GST that is not claimable is still
        // part of what the purchase cost, so it travels as gst_amount with
        // itc_eligible = false and the P&L treats it as cost.
        $expenseAttrs = [
            'user_id' => $bill->user_id,
            'purchase_bill_id' => $bill->id,
            'entry_date' => $bill->bookedDate(),
            'category' => $bill->expense_category ?: 'misc',
            'vendor_name' => $vendor->name,
            'description' => "Purchase invoice {$bill->bill_number} from {$vendor->name}",
            // An ISD invoice passes on credit only; the cost is in the books
            // of the office that bought the service.
            'amount' => $type === PurchaseBill::TYPE_ISD ? 0 : $t['subtotal'],
            'gst_amount' => $t['total_tax'],
            'is_interstate' => $isInterstate,
            // Credit past the s.16(4) time limit is not claimable either: its
            // GST is a cost, as GSTR-3B leaves it out.
            'itc_eligible' => $bill->itc_eligible && ! $bill->isItcTimeBarred(),
            // The expense ledger has its own, shorter list of payment methods.
            'payment_method' => match ($data['payment_method'] ?? 'neft') {
                'neft', 'rtgs', 'imps' => 'bank',
                'upi', 'card', 'cash', 'cheque' => $data['payment_method'],
                default => 'other',
            },
            'reference_number' => $bill->reference_number,
            'notes' => $bill->notes,
        ];
        if ($bill->expense_id && ($expense = Expense::find($bill->expense_id))) {
            $expense->update($expenseAttrs);
        } else {
            $expense = $company->expenses()->create($expenseAttrs);
            $bill->forceFill(['expense_id' => $expense->id])->save();
        }

        return $bill->load('vendor');
    }

    /**
     * After an edit, the supplier's notes must still fit the bill: a bill
     * with notes stays a supplier tax invoice outside reverse charge, and its
     * credit notes cannot come to more than the bill and its debit notes.
     */
    private function refuseEditBelowNotes(PurchaseBill $bill): void
    {
        if (! \App\Models\SupplierNote::available() || ! $bill->supplierNotes()->exists()) {
            return;
        }
        if (! $bill->takesSupplierNotes()) {
            throw ValidationException::withMessages([
                'bill_type' => 'The supplier has issued notes on this invoice. Remove the notes first to mark it reverse charge, import or ISD.',
            ]);
        }
        if ((float) $bill->credited_amount > (float) $bill->grand_total + (float) $bill->debited_amount + 0.5) {
            throw ValidationException::withMessages([
                'items' => 'Credit notes of ₹'.inr((float) $bill->credited_amount).' are more than the new total of ₹'
                    .inr((float) $bill->grand_total + (float) $bill->debited_amount).'. Remove a credit note first, then edit.',
            ]);
        }
        $notes = $bill->supplierNotes()->get();
        $wrongHeads = $notes->contains(fn ($n) => $bill->is_interstate
            ? (float) $n->total_cgst + (float) $n->total_sgst > 0
            : (float) $n->total_igst > 0);
        if ($wrongHeads) {
            throw ValidationException::withMessages([
                'items' => "The supplier's notes on this invoice were booked with its present tax type. Remove the notes first to change between IGST and CGST + SGST.",
            ]);
        }
        // The notes' expense entries follow the bill's category and credit.
        foreach ($notes as $note) {
            $note->setRelation('purchaseBill', $bill);
            if ($note->expense_id) {
                Expense::whereKey($note->expense_id)->update([
                    'category' => $bill->expense_category ?: 'misc',
                    'itc_eligible' => $note->movesItc(),
                ]);
            }
        }
    }

    /**
     * Category when none was chosen: goods bought for stock when a line is
     * linked to a goods item (and that category exists), otherwise
     * Miscellaneous as before.
     */
    private function defaultCategory(Company $company, array $items): string
    {
        $ids = collect($items)->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($ids && array_key_exists('purchases', config('expense_categories', []))
            && $company->products()->whereIn('id', $ids)->where('kind', 'goods')->exists()) {
            return 'purchases';
        }

        return 'misc';
    }

    /** The figures an activity-log entry keeps for a purchase invoice. */
    private function auditSnapshot(PurchaseBill $bill): array
    {
        return [
            'bill_number' => $bill->bill_number,
            'bill_date' => $bill->bill_date?->toDateString(),
            'vendor_id' => $bill->vendor_id,
            'subtotal' => (float) $bill->subtotal,
            'total_tax' => (float) $bill->total_tax,
            'grand_total' => (float) $bill->grand_total,
            'itc_eligible' => (bool) $bill->itc_eligible,
            'reverse_charge' => (bool) $bill->reverse_charge,
        ];
    }

    private function paymentSnapshot(PurchasePayment $payment, PurchaseBill $bill): array
    {
        return [
            'purchase_bill' => $bill->bill_number,
            'amount' => (float) $payment->amount,
            'method' => $payment->method,
            'paid_on' => $payment->paid_on?->toDateString(),
            'reference_number' => $payment->reference_number,
        ];
    }
}
