<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Models\State;
use App\Models\Vendor;
use App\Services\InvoiceCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Purchase invoices - the supplier invoices you receive. The purchase side of
 * the ledger that GSTR-3B's input credit and 3.1(d) are built from, and the
 * payables you owe vendors.
 */
class PurchaseBillController extends Controller
{
    public function __construct(private readonly InvoiceCalculator $calculator) {}

    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        // From the vendors list: one vendor's purchase invoices.
        $vendor = $request->filled('vendor') ? $company->vendors()->find((int) $request->query('vendor')) : null;

        $bills = $company->purchaseBills()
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
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $open = $company->purchaseBills()->where('balance', '>', 0);
        $summary = [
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

        return view('purchases.index', [
            'company' => $company,
            'bills' => $bills,
            'vendor' => $vendor,
            'summary' => $summary,
            'salesStats' => $this->salesStats($company),
        ]);
    }

    public function create(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        // Arriving from the GSTR-2B match: the supplier's invoice number and
        // date are known; pick the vendor by GSTIN when they are already saved.
        $bill = new PurchaseBill([
            'bill_date' => $request->date('bill_date')?->toDateString() ?? now()->toDateString(),
            'bill_number' => mb_substr((string) $request->query('bill_number', ''), 0, 40) ?: null,
            'itc_eligible' => true,
        ]);
        if ($gstin = strtoupper(trim((string) $request->query('vendor_gstin', '')))) {
            $bill->vendor_id = $company->vendors()->where('gstin', $gstin)->value('id');
        }
        // Arriving from "Vendor added": that vendor is picked.
        if (! $bill->vendor_id && $request->integer('vendor_id') > 0) {
            $bill->vendor_id = $company->vendors()->whereKey($request->integer('vendor_id'))->value('id');
        }

        // "Speak the purchase": the supplier and items heard fill the form.
        $spoken = \App\Http\Controllers\SpokenBillController::draftFor($request, $company, 'purchase');
        $spokenItems = null;
        $newVendor = null;
        if ($spoken) {
            $bill->vendor_id ??= $spoken['customer']['id'];
            $spokenItems = collect($spoken['lines'])->map(fn ($l) => [
                'product_id' => $l['product_id'] ? (string) $l['product_id'] : '', 'product_name' => $l['product_id'] ? $l['description'] : null,
                'description' => $l['description'], 'hsn_sac' => (string) $l['hsn_sac'], 'quantity' => (float) $l['quantity'],
                'unit' => (string) $l['unit'], 'rate' => (float) $l['rate'], 'discount' => 0, 'gst_rate' => (float) $l['gst_rate'], 'itc_use' => 'common',
            ])->all();
            if ($bill->vendor_id) {
                $spoken['notes'] = array_values(array_filter($spoken['notes'], fn ($n) => ! str_starts_with($n, 'No supplier name was heard')));
            } elseif ($spoken['customer']['is_new']) {
                // A supplier not saved yet: the new vendor box opens with the name.
                $newVendor = ['name' => mb_substr((string) $spoken['customer']['name'], 0, 160), 'open' => true];
            }
            $spoken['picked_customer'] = $bill->vendor_id;
        }

        $data = $this->formData($company, $bill, false);
        if ($spokenItems) {
            $data['items'] = $spokenItems;
        }

        return view('purchases.form', $data + [
            'prefillVendor' => $bill->vendor_id ? null : ($newVendor ?? array_filter([
                'name' => mb_substr((string) $request->query('vendor_name', ''), 0, 160),
                'gstin' => $gstin ?: null,
            ])),
            'spoken' => $spoken,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->validated($request, $company);

        // A supplier invoice that arrives after its month is locked keeps its
        // own date but is booked today, so the locked month's figures (and
        // the GSTR-3B already filed for it) do not change. Its input credit is
        // claimed in this month's return (s.16(4) allows a later month).
        $lateBooking = false;
        if ($company->isBooksLockedOn($data['bill_date'])) {
            if ($company->isBooksLockedOn(now()->toDateString())) {
                return back()->withInput()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. Cannot add a purchase invoice dated on or before that.");
            }
            $data['booked_on'] = now()->toDateString();
            $lateBooking = true;
        }
        // Entered after the s.16(4) limit for its credit (30 November after
        // its financial year): no return can carry that credit any more, and
        // the return for its own month was filed long ago. It is booked
        // today, where its GST counts as a cost, and the old return is left
        // as it was filed.
        $pastLimit = false;
        if (! $lateBooking && now('Asia/Kolkata')->endOfMonth()->gt(PurchaseBill::itcPeriodDeadline(\Illuminate\Support\Carbon::parse($data['bill_date'])))) {
            $data['booked_on'] = now('Asia/Kolkata')->toDateString();
            $pastLimit = true;
        }
        // A payment made with the bill is checked like any other payment.
        if ((float) ($data['paid_now'] ?? 0) > 0 && $company->isBooksLockedOn($data['paid_on'] ?? ($data['booked_on'] ?? $data['bill_date']))) {
            return back()->withInput()->withErrors(['paid_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the payment after that."]);
        }

        $bill = DB::transaction(function () use ($company, $user, $data) {
            $bill = $this->persist($company, $user, new PurchaseBill(), $data);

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
            "Purchase invoice {$bill->bill_number} from {$bill->vendor->name} · ₹" . inr((float) $bill->grand_total),
            $bill);

        $status = $lateBooking
            ? "Purchase invoice {$bill->bill_number} recorded. Its date ({$bill->bill_date->format('d M Y')}) is in a locked period, so it is booked on {$bill->booked_on->format('d M Y')} and its input tax credit counts in " . $bill->booked_on->format('F Y') . "'s GSTR-3B."
            : "Purchase invoice {$bill->bill_number} recorded and added to expenses.";
        // Recorded all the same (it is a real cost), but its credit is lost.
        if ($bill->itc_eligible && $bill->isItcTimeBarred()) {
            $status = "Purchase invoice {$bill->bill_number} recorded"
                . ($lateBooking ? " and booked on {$bill->booked_on->format('d M Y')}, as its date is in a locked period. "
                    : ($pastLimit ? " and booked on {$bill->booked_on->format('d M Y')}, so the return already filed for " . $bill->bill_date->format('F Y') . ' does not change. ' : ' and added to expenses. '))
                . $this->timeBarNote($bill);
        }

        return redirect()->route('purchases.show', $bill)->with('status', $status);
    }

    public function show(Request $request, PurchaseBill $purchaseBill): View
    {
        $this->authorizeBill($request, $purchaseBill);
        $purchaseBill->load(['vendor.state', 'items.product:id,name,track_stock', 'payments', 'company.state']);

        return view('purchases.show', [
            'bill' => $purchaseBill,
            'company' => $purchaseBill->company,
            'methods' => config('payment_methods.methods', []),
            'creditNotes' => $this->creditNotes($purchaseBill),
            // The supplier's own credit and debit notes on this invoice (s.34).
            'supplierNotes' => \App\Models\SupplierNote::available() ? $purchaseBill->supplierNotes()->get() : collect(),
            'typeNotes' => $this->typeNotes($purchaseBill),
        ]);
    }

    /**
     * The supplier's invoice as booked in these books, for the file or the
     * CA: lines, tax, input credit and what has been paid. ?inline=1 opens
     * it in the browser to print.
     */
    public function pdf(Request $request, PurchaseBill $purchaseBill): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeBill($request, $purchaseBill);
        $purchaseBill->load(['vendor.state', 'items', 'payments', 'company.state']);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('purchases.pdf', [
            'bill' => $purchaseBill,
            'amountInWords' => \App\Support\NumberToWords::indianRupees((float) $purchaseBill->grand_total),
        ])->setPaper('a4', 'portrait');
        $name = 'purchase-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $purchaseBill->bill_number) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    /** A payment voucher for money paid to the supplier against this bill. */
    public function paymentVoucher(Request $request, PurchaseBill $purchaseBill, PurchasePayment $purchasePayment): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeBill($request, $purchaseBill);
        abort_unless($purchasePayment->purchase_bill_id === $purchaseBill->id, 404);
        $purchaseBill->load(['vendor.state', 'company.state']);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('purchases.payment-voucher', [
            'bill' => $purchaseBill,
            'payment' => $purchasePayment,
            'amountInWords' => \App\Support\NumberToWords::indianRupees((float) $purchasePayment->amount),
        ])->setPaper('a5', 'landscape');
        $name = 'payment-voucher-PV-' . str_pad((string) $purchasePayment->id, 5, '0', STR_PAD_LEFT) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    /**
     * Soft warnings about the input credit on a bill, for its page and its
     * edit form: past the s.16(4) time limit, or reversed under Rule 37
     * because the supplier was not paid within 180 days. Nothing is blocked.
     *
     * @return array{time_bar?: string, rule37?: string}
     */
    private function creditNotes(PurchaseBill $bill): array
    {
        if (! $bill->exists || ! $bill->itc_eligible) {
            return [];
        }
        if ($bill->isItcTimeBarred()) {
            return ['time_bar' => $this->timeBarNote($bill)];
        }
        $notes = [];
        if ($bill->rule37Applies() && (float) $bill->balance > 0 && now()->gt($bill->rule37PayBy()->endOfDay())) {
            $payBy = $bill->rule37PayBy()->toDateString();
            $paidInTime = (float) $bill->payments->filter(fn ($p) => $p->paid_on->toDateString() <= $payBy)->sum('amount');
            $unpaid = max(0.0, round((float) $bill->grand_total - $paidInTime, 2));
            $credit = round((float) $bill->total_tax * $unpaid / (float) $bill->grand_total, 2);
            $notes['rule37'] = 'Not paid within 180 days of the invoice date (by ' . $bill->rule37PayBy()->format('d M Y') . '). Input credit of ₹' . inr($credit)
                . ' on the unpaid part is reversed in the GSTR-3B for ' . $bill->rule37ReversalOn()->format('F Y')
                . ' (Rule 37). It is claimed again in the month you pay.';
        }

        return $notes;
    }

    /**
     * Soft checks on an import or ISD invoice, shown on its page and when it
     * is saved. Nothing is blocked: the user may know something we do not.
     *
     * @return array<int, string>
     */
    private function typeNotes(PurchaseBill $bill): array
    {
        $vendor = $bill->vendor;
        $abroad = in_array((string) $vendor?->state?->gst_code, ['96', '97'], true);
        $notes = [];
        if (in_array($bill->type(), [PurchaseBill::TYPE_IMPORT_GOODS, PurchaseBill::TYPE_IMPORT_SERVICES], true)) {
            if ($vendor?->gstin) {
                $notes[] = "This is marked as an import, but {$vendor->name} has an Indian GSTIN. Check the invoice type.";
            } elseif (! $abroad) {
                $notes[] = "For an import, set {$vendor?->name}'s state to Foreign Country (96) on the vendor.";
            }
        }
        if ($bill->type() === PurchaseBill::TYPE_ISD && ! $vendor?->gstin) {
            $notes[] = 'An ISD invoice comes from a registered Input Service Distributor. Add the GSTIN of the ISD to the vendor.';
        }

        return $notes;
    }

    /** Why the credit on a time-barred bill is left out of GSTR-3B. */
    private function timeBarNote(PurchaseBill $bill): string
    {
        $deadline = PurchaseBill::itcPeriodDeadline($bill->bill_date);

        return 'Its input tax credit is time-barred: under Section 16(4) credit on an invoice dated '
            . $bill->bill_date->format('d M Y') . ' can be claimed only up to the GSTR-3B for ' . $deadline->format('F Y')
            . '. The GST is left out of GSTR-3B and stays a cost.';
    }

    /**
     * A new purchase invoice filled in from this one: same vendor, lines and
     * tax treatment, dated today, with the invoice number left blank for the
     * supplier's new number. Purchases are saved straight from the form, so
     * this opens the form instead of saving a draft (sales: InvoiceController::duplicate).
     */
    public function duplicate(Request $request, PurchaseBill $purchaseBill): View
    {
        $this->authorizeBill($request, $purchaseBill);
        $company = $purchaseBill->company;
        $purchaseBill->load('items.product:id,name');

        $today = now('Asia/Kolkata')->startOfDay();
        $copy = new PurchaseBill([
            'vendor_id' => $purchaseBill->vendor_id,
            'bill_date' => $today->toDateString(),
            // The same credit period as the original.
            'due_date' => $purchaseBill->due_date
                ? $today->copy()->addDays(max(0, (int) $purchaseBill->bill_date->diffInDays($purchaseBill->due_date)))->toDateString()
                : null,
            'reverse_charge' => (bool) $purchaseBill->reverse_charge,
            'itc_eligible' => (bool) $purchaseBill->itc_eligible,
            'expense_category' => $purchaseBill->expense_category,
            'notes' => $purchaseBill->notes,
        ]);
        if (PurchaseBill::typesAvailable()) {
            $copy->bill_type = $purchaseBill->type();
        }

        return view('purchases.form', array_merge($this->formData($company, $copy, false), [
            'items' => $this->formItems($purchaseBill),
            'prefillVendor' => null,
            'duplicateOf' => $purchaseBill,
        ]));
    }

    public function edit(Request $request, PurchaseBill $purchaseBill): View
    {
        $this->authorizeBill($request, $purchaseBill);
        $purchaseBill->load('items');

        return view('purchases.form', $this->formData($purchaseBill->company, $purchaseBill, true));
    }

    public function update(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        $company = $purchaseBill->company;
        $data = $this->validated($request, $company, $purchaseBill->id);

        $lockedNow = $purchaseBill->booked_on
            // Booked late: its booked date decides, and its own (locked) date
            // may stay as it is, but cannot move to another locked date.
            ? $company->isBooksLockedOn($purchaseBill->booked_on)
                || ($data['bill_date'] !== $purchaseBill->bill_date->toDateString() && $company->isBooksLockedOn($data['bill_date']))
            : $company->isBooksLockedOn($purchaseBill->bill_date) || $company->isBooksLockedOn($data['bill_date']);
        if ($lockedNow) {
            return back()->withInput()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This purchase invoice cannot be changed.");
        }

        $before = $this->auditSnapshot($purchaseBill);
        DB::transaction(function () use ($company, $request, $purchaseBill, $data) {
            $this->persist($company, $request->user(), $purchaseBill, $data);
            $purchaseBill->syncPaymentTotals();
            // Cutting the bill below what is already paid would leave a
            // negative balance that no payables list or aging shows.
            if ((float) $purchaseBill->paid_amount > $purchaseBill->netTotal() + 0.004) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Payments of ₹' . inr((float) $purchaseBill->paid_amount)
                        . ' are more than the new total of ₹' . inr($purchaseBill->netTotal())
                        . '. Remove a payment on the purchase invoice page first, then edit.',
                ]);
            }
            $this->refuseEditBelowNotes($purchaseBill);
        });

        // The bill carries input tax credit, so an edit is logged with the
        // figures before and after.
        $after = $this->auditSnapshot($purchaseBill);
        $total = (float) $before['grand_total'] === (float) $after['grand_total']
            ? '₹' . inr((float) $after['grand_total'])
            : '₹' . inr((float) $before['grand_total']) . ' to ₹' . inr((float) $after['grand_total']);
        AuditLog::record('purchase_bill.updated',
            "Purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name} updated · {$total}",
            $purchaseBill,
            ['before' => $before, 'after' => $after]);

        return redirect()->route('purchases.show', $purchaseBill)->with('status', 'Purchase invoice updated.');
    }

    public function destroy(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        $company = $purchaseBill->company;

        if ($company->isBooksLockedOn($purchaseBill->bookedDate())) {
            return back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This purchase invoice cannot be deleted.");
        }
        // Money already paid to the supplier cannot vanish with the bill: it
        // would drop out of cash paid, the vendor's account and the bank
        // match. The same rule as a paid sales invoice, which cannot be
        // cancelled. Remove the payments first (each one is logged).
        if ($purchaseBill->payments()->exists()) {
            return back()->with('error', 'This purchase invoice has payments of ₹' . inr((float) $purchaseBill->payments()->sum('amount'))
                . ' recorded. Remove the payments first if they were entered by mistake, then delete the invoice.');
        }
        // The supplier's notes count in the returns of their own months.
        if (\App\Models\SupplierNote::available() && $purchaseBill->supplierNotes()->exists()) {
            return back()->with('error', 'This purchase invoice has supplier credit or debit notes recorded. Remove the notes first, then delete the invoice.');
        }

        $label = "{$purchaseBill->bill_number} from {$purchaseBill->vendor->name}";
        $snapshot = $this->auditSnapshot($purchaseBill);
        DB::transaction(function () use ($purchaseBill) {
            if ($purchaseBill->expense_id) {
                \App\Models\Expense::where('id', $purchaseBill->expense_id)->delete();
            }
            app(\App\Services\StockLedger::class)->removePurchase($purchaseBill);
            $purchaseBill->delete();
        });

        AuditLog::record('purchase_bill.deleted', "Purchase invoice {$label} deleted · ₹" . inr((float) $snapshot['grand_total']), $purchaseBill, $snapshot);

        return redirect()->route('purchases.index')->with('status', "Purchase invoice {$label} deleted.");
    }

    public function storePayment(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        $remaining = round(max(0, (float) $purchaseBill->balance), 2);
        $methods = array_keys(config('payment_methods.methods', []));

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', "max:{$remaining}"],
            'method' => ['required', 'string', 'in:' . implode(',', $methods)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]);

        if ($purchaseBill->company->isBooksLockedOn($data['paid_on'])) {
            return back()->withErrors(['paid_on' => "Books are locked up to {$purchaseBill->company->books_locked_until->format('d M Y')}. Date the payment after that."])->withInput();
        }
        $reference = trim((string) ($data['reference_number'] ?? ''));
        $data['reference_number'] = $reference !== '' ? $reference : null;

        $payment = DB::transaction(function () use ($request, $purchaseBill, $data, $reference) {
            // Lock the bill row, then check again: the cap above was read
            // before the lock, so a double submit or a second tab would
            // otherwise pay the vendor twice and leave a negative payable.
            $bill = PurchaseBill::whereKey($purchaseBill->id)->lockForUpdate()->firstOrFail();

            // The bank reference identifies one transfer. A part payment sent
            // twice passes the cap, so the reference is what stops it.
            if ($reference !== '' && $bill->payments()->whereRaw('LOWER(reference_number) = ?', [mb_strtolower($reference)])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'reference_number' => "A payment with reference {$reference} is already recorded on this purchase invoice.",
                ]);
            }
            // Without a reference, the same amount, method and date a moment
            // ago is the same payment sent twice (a double click), unless the
            // user says it is a second payment. The same rule as sales receipts.
            if ($reference === '' && empty($data['confirm_duplicate'])) {
                $repeat = $bill->payments()->where('method', $data['method'])
                    ->whereDate('paid_on', \Illuminate\Support\Carbon::parse($data['paid_on'])->toDateString())
                    ->whereRaw('ABS(amount - ?) < 0.005', [round((float) $data['amount'], 2)])
                    ->where('created_at', '>=', now()->subMinutes(Invoice::DUPLICATE_PAYMENT_MINUTES))
                    ->latest('id')->first();
                if ($repeat) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'confirm_duplicate' => 'A payment of ₹' . inr($data['amount']) . ' by ' . config('payment_methods.methods.' . $data['method'] . '.label', ucfirst($data['method']))
                            . ' on this date was recorded ' . $repeat->created_at->diffForHumans() . '. If this is a second payment, tick "Record as a separate payment" and save again.',
                    ]);
                }
            }
            $owed = round($bill->netTotal() - (float) $bill->payments()->sum('amount'), 2);
            if ((float) $data['amount'] > $owed + 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => $owed > 0
                        ? 'A payment was just recorded. Only ₹' . inr($owed) . ' is still owed on this purchase invoice.'
                        : 'A payment was just recorded. Nothing more is owed on this purchase invoice.',
                ]);
            }

            $payment = $bill->payments()->create(array_merge($data, [
                'user_id' => $request->user()->id,
                'company_id' => $bill->company_id,
            ]));
            $bill->syncPaymentTotals();
            $purchaseBill->setRawAttributes($bill->getAttributes(), true);

            return $payment;
        });

        AuditLog::record('purchase_payment.recorded',
            '₹' . inr((float) $payment->amount) . ' paid · ' . $this->methodLabel($payment->method)
                . ($payment->reference_number ? " · Ref {$payment->reference_number}" : '')
                . " · Purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name}",
            $payment,
            $this->paymentSnapshot($payment, $purchaseBill));

        return back()->with('status', 'Payment of ₹' . inr($data['amount']) . " to {$purchaseBill->vendor->name} recorded.");
    }

    public function destroyPayment(Request $request, PurchaseBill $purchaseBill, PurchasePayment $purchasePayment): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        abort_unless($purchasePayment->purchase_bill_id === $purchaseBill->id, 404);

        if ($purchaseBill->company->isBooksLockedOn($purchasePayment->paid_on)) {
            return back()->with('error', "Books are locked up to {$purchaseBill->company->books_locked_until->format('d M Y')}. This payment cannot be removed.");
        }

        $snapshot = $this->paymentSnapshot($purchasePayment, $purchaseBill);
        DB::transaction(function () use ($purchaseBill, $purchasePayment) {
            $purchasePayment->delete();
            $purchaseBill->syncPaymentTotals();
        });

        // The payment row is gone; the entry keeps what it was.
        AuditLog::record('purchase_payment.removed',
            '₹' . inr((float) $snapshot['amount']) . ' payment removed · ' . $this->methodLabel($snapshot['method'])
                . " · Purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name}",
            $purchaseBill,
            $snapshot);

        return back()->with('status', 'Payment removed. Purchase invoice balance restored.');
    }

    // ------------------------------------------------------------------

    /**
     * Write the bill, its lines and the mirrored expense row from validated
     * input. Taxes come from InvoiceCalculator so a purchase line is rounded
     * exactly like a sales line (each head at half the rate).
     */
    private function persist($company, $user, PurchaseBill $bill, array $data): PurchaseBill
    {
        $vendor = $company->vendors()->findOrFail($data['vendor_id']);
        // A vendor saved with a GSTIN but no state still has a state: the
        // GSTIN's first two digits. Without it the bill fell back to CGST+SGST.
        $vendorStateId = $vendor->state_id
            ?: ($vendor->gstin ? \App\Models\State::where('gst_code', substr($vendor->gstin, 0, 2))->value('id') : null);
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
        $calc = $this->calculator->recalculate(new Invoice(), $data['items'], $isInterstate, false);
        $t = $calc['totals'];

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
            'itc_eligible' => (bool) ($data['itc_eligible'] ?? true),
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
        app(\App\Services\StockLedger::class)->syncPurchase($bill);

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
        if ($bill->expense_id && ($expense = \App\Models\Expense::find($bill->expense_id))) {
            $expense->update($expenseAttrs);
        } else {
            $expense = $company->expenses()->create($expenseAttrs);
            $bill->forceFill(['expense_id' => $expense->id])->save();
        }

        return $bill->load('vendor');
    }

    /**
     * Category when none was chosen: goods bought for stock when a line is
     * linked to a goods item (and that category exists), otherwise
     * Miscellaneous as before.
     */
    private function defaultCategory($company, array $items): string
    {
        $ids = collect($items)->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($ids && array_key_exists('purchases', config('expense_categories', []))
            && $company->products()->whereIn('id', $ids)->where('kind', 'goods')->exists()) {
            return 'purchases';
        }

        return 'misc';
    }

    private function formData($company, PurchaseBill $bill, bool $isEdit): array
    {
        $vendors = $company->vendors()->with('state:id,name,gst_code')->orderBy('name')->get();
        $items = $bill->exists ? $this->formItems($bill) : [];

        return [
            'company' => $company,
            'bill' => $bill,
            'isEdit' => $isEdit,
            'vendors' => $vendors,
            'vendorStates' => $vendors->mapWithKeys(fn ($v) => [$v->id => $v->state_id]),
            'states' => State::orderBy('name')->get(),
            'utStateIds' => State::where('is_union_territory', true)->pluck('id')->values(),
            'items' => $items,
            // Items a line can be linked to (goods): picking one fills the line,
            // and for items that track stock the purchase brings stock in.
            'products' => $company->products()->where('kind', 'goods')->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'sku', 'hsn_sac', 'unit', 'gst_rate', 'rate', 'purchase_rate', 'track_stock'])
                ->map(fn ($p) => [
                    'id' => (string) $p->id, 'name' => $p->name, 'sku' => (string) $p->sku, 'hsn_sac' => $p->hsn_sac, 'unit' => $p->unit,
                    'gst_rate' => (float) $p->gst_rate, 'rate' => (float) ($p->purchase_rate ?? 0), 'track' => (bool) $p->track_stock,
                ])->values(),
            'categories' => config('expense_categories', []),
            'methods' => config('payment_methods.methods', []),
            // Supplier invoice, import of goods or services, ISD invoice.
            'billTypes' => PurchaseBill::typesAvailable() ? PurchaseBill::TYPES : [],
            // Once the supplier has issued notes on it, the type and reverse
            // charge stay as they are (the notes were booked on that basis).
            'hasSupplierNotes' => $bill->exists && \App\Models\SupplierNote::available() && $bill->supplierNotes()->exists(),
            // The form checks the s.16(4) time limit itself as the date is typed.
            'creditNotes' => $bill->exists ? array_diff_key($this->creditNotes($bill->loadMissing('payments')), ['time_bar' => true]) : [],
        ];
    }

    /** A bill's lines as the form edits them. */
    private function formItems(PurchaseBill $bill): array
    {
        $bill->loadMissing('items.product:id,name');

        return $bill->items->map(fn ($i) => [
            'product_id' => $i->product_id ? (string) $i->product_id : '',
            // Shown in the Item box even if the item was archived since.
            'product_name' => $i->product?->name,
            'description' => $i->description, 'hsn_sac' => $i->hsn_sac, 'quantity' => (float) $i->quantity,
            'unit' => $i->unit, 'rate' => (float) $i->rate, 'discount' => (float) $i->discount, 'gst_rate' => (float) $i->gst_rate,
            'itc_use' => $i->itc_use ?? 'common',
        ])->values()->all();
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
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bill_type' => 'The supplier has issued notes on this invoice. Remove the notes first to mark it reverse charge, import or ISD.',
            ]);
        }
        if ((float) $bill->credited_amount > (float) $bill->grand_total + (float) $bill->debited_amount + 0.5) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'items' => 'Credit notes of ₹' . inr((float) $bill->credited_amount) . ' are more than the new total of ₹'
                    . inr((float) $bill->grand_total + (float) $bill->debited_amount) . '. Remove a credit note first, then edit.',
            ]);
        }
        $notes = $bill->supplierNotes()->get();
        $wrongHeads = $notes->contains(fn ($n) => $bill->is_interstate
            ? (float) $n->total_cgst + (float) $n->total_sgst > 0
            : (float) $n->total_igst > 0);
        if ($wrongHeads) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'items' => "The supplier's notes on this invoice were booked with its present tax type. Remove the notes first to change between IGST and CGST + SGST.",
            ]);
        }
        // The notes' expense entries follow the bill's category and credit.
        foreach ($notes as $note) {
            $note->setRelation('purchaseBill', $bill);
            if ($note->expense_id) {
                \App\Models\Expense::whereKey($note->expense_id)->update([
                    'category' => $bill->expense_category ?: 'misc',
                    'itc_eligible' => $note->movesItc(),
                ]);
            }
        }
    }

    private function salesStats($company): array
    {
        return [
            'invoices' => [
                'total' => $company->invoices()->count(),
                'open' => $company->invoices()->whereIn('status', ['final', 'partially_paid'])->where('balance', '>', 0)->count(),
            ],
            'purchases' => [
                'total' => $company->purchaseBills()->count(),
                'unpaid' => $company->purchaseBills()->where('balance', '>', 0)->count(),
            ],
        ];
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

    private function methodLabel(?string $method): string
    {
        return config("payment_methods.methods.{$method}.label") ?? strtoupper((string) $method);
    }

    private function authorizeBill(Request $request, PurchaseBill $bill): void
    {
        abort_unless($bill->user_id === $request->user()->id, 403);
    }

    /**
     * One supplier invoice is booked once. The supplier is its GSTIN, which
     * can sit on two vendor records, and the number is compared the way
     * GSTR-2B matching compares it ("DC/2026/0117" is "DC-2026-117"), within
     * the financial year of the bill date (suppliers restart numbering each
     * year). Booking it twice claimed its input credit twice.
     */
    private function refuseSameSupplierInvoice($company, array $data, ?int $ignoreId): void
    {
        $gstin = $company->vendors()->whereKey((int) $data['vendor_id'])->value('gstin');
        if (! $gstin) {
            return;
        }
        $date = \Illuminate\Support\Carbon::parse($data['bill_date']);
        $fyStart = \Illuminate\Support\Carbon::create($date->month >= 4 ? $date->year : $date->year - 1, 4, 1);
        $matcher = app(\App\Services\Gstr2bMatcher::class);
        $key = $matcher->key($gstin, (string) $data['bill_number']);

        $same = $company->purchaseBills()
            ->with('vendor:id,name')
            ->whereHas('vendor', fn ($v) => $v->where('gstin', strtoupper($gstin)))
            ->whereBetween('bill_date', [$fyStart->copy()->startOfDay(), $fyStart->copy()->addYear()->subDay()->endOfDay()])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'vendor_id', 'bill_number', 'bill_date'])
            ->first(fn (PurchaseBill $b) => $matcher->key($gstin, $b->bill_number) === $key);

        if ($same) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bill_number' => "This invoice is already recorded as purchase invoice {$same->bill_number} dated {$same->bill_date->format('d M Y')}"
                    . " from {$same->vendor->name} (GSTIN {$gstin}). A supplier invoice can be recorded only once.",
            ]);
        }
    }

    private function validated(Request $request, $company, ?int $ignoreId = null): array
    {
        $methods = array_keys(config('payment_methods.methods', []));
        $categories = array_keys(config('expense_categories', []));

        $data = $request->validate([
            'vendor_id' => ['required', 'integer'],
            'bill_number' => ['required', 'string', 'max:40',
                // One vendor cannot give you the same bill number twice.
                \Illuminate\Validation\Rule::unique('purchase_bills', 'bill_number')
                    ->where(fn ($q) => $q->where('company_id', $company->id)->where('vendor_id', (int) $request->input('vendor_id')))
                    ->ignore($ignoreId)],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'is_interstate' => ['nullable', 'boolean'],
            'reverse_charge' => ['nullable', 'boolean'],
            'itc_eligible' => ['nullable', 'boolean'],
            // Import of goods, import of services, ISD invoice (GSTR-3B 4(A)(1), (2), (4)).
            'bill_type' => ['nullable', 'string', 'in:' . implode(',', array_keys(PurchaseBill::TYPES))],
            'bill_of_entry_number' => ['nullable', 'required_if:bill_type,import_goods', 'string', 'max:20'],
            'bill_of_entry_date' => ['nullable', 'required_if:bill_type,import_goods', 'date', 'before_or_equal:today'],
            'port_code' => ['nullable', 'required_if:bill_type,import_goods', 'string', 'regex:/^[A-Za-z0-9]{6}$/'],
            'expense_category' => ['nullable', 'string', 'in:' . implode(',', $categories)],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'paid_now' => ['nullable', 'numeric', 'min:0'],
            // One discount for the whole bill (bottom box), spread before tax.
            'bill_discount' => ['nullable', 'numeric', 'min:0'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'string', 'in:' . implode(',', $methods)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.hsn_sac' => ['nullable', 'string', 'max:10'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'decimal:0,3'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.gst_rate' => ['required', 'numeric', 'in:' . implode(',', config('gst.allowed_values'))],
            // Rule 42: what the line's credit is used for (common by default).
            'items.*.itc_use' => ['nullable', 'in:' . implode(',', \App\Support\TaxCategory::ITC_USES)],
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
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'bill_discount' => 'Discount cannot be more than the items total (₹' . inr($gross) . ').',
                ]);
            }
            $data['items'] = $this->calculator->apportionDiscount($data['items'], (float) ($data['bill_discount'] ?? 0));
        }

        $this->refuseSameSupplierInvoice($company, $data, $ignoreId);

        // Checkboxes: absent means unticked. ITC defaults to ticked in the form.
        $data['itc_eligible'] = $request->boolean('itc_eligible');
        $data['reverse_charge'] = $request->boolean('reverse_charge');
        if ($request->has('is_interstate')) {
            $data['is_interstate'] = $request->boolean('is_interstate');
        }

        return $data;
    }
}
