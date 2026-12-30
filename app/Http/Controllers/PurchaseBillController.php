<?php

namespace App\Http\Controllers;

use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Models\State;
use App\Services\PurchaseBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Purchase invoices - the supplier invoices you receive. The purchase side of
 * the ledger that GSTR-3B's input credit and 3.1(d) are built from, and the
 * payables you owe vendors.
 */
class PurchaseBillController extends Controller
{
    public function __construct(private readonly PurchaseBook $book) {}

    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        // From the vendors list: one vendor's purchase invoices.
        $vendor = $request->filled('vendor') ? $company->vendors()->find((int) $request->query('vendor')) : null;

        $bills = $this->book->listQuery($company, $request, $vendor)
            ->paginate(25)
            ->withQueryString();

        return view('purchases.index', [
            'company' => $company,
            'bills' => $bills,
            'vendor' => $vendor,
            'summary' => $this->book->summary($company),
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

        // Made for money that left the bank: the payment is filled in with it.
        $bankLine = \App\Models\BankStatementLine::waiting($request, $company->id, false);
        if ($bankLine) {
            $bill->bill_date = $bankLine->txn_date->toDateString();
            $bill->vendor_id ??= app(\App\Services\BankSettlement::class)->customerNamed($bankLine, $company->vendors()->get(['id', 'name']))?->id;
            $bill->reference_number = mb_substr(trim((string) $bankLine->reference) ?: (string) \App\Services\BankSettlement::referenceIn((string) $bankLine->description), 0, 80);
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
        } elseif ($bankLine) {
            $data['items'] = [['description' => '', 'hsn_sac' => '', 'quantity' => 1, 'unit' => '', 'rate' => round((float) $bankLine->debit / 1.18, 2), 'discount' => 0, 'gst_rate' => 18]];
        }

        return view('purchases.form', $data + [
            'prefillVendor' => $bill->vendor_id ? null : ($newVendor ?? array_filter([
                'name' => mb_substr((string) $request->query('vendor_name', ''), 0, 160),
                'gstin' => $gstin ?: null,
            ])),
            'spoken' => $spoken,
            'bankLine' => $bankLine,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->book->validated($request, $company);
        $note = '';
        $bill = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $company, $user, $data, &$note) {
            $line = \App\Models\BankStatementLine::claim($request, $company->id, false);
            $bill = $this->book->create($company, $user, $data);
            if ($line) {
                // The payment typed on the form is the bank line, when it is for that money.
                $paid = $bill->payments()->first();
                $same = $paid && abs((float) $paid->amount - (float) $line->debit) <= 1;
                if ($same) {
                    app(\App\Services\BankReconciler::class)->match($line, $paid);
                }
                $note = $same ? ' The bank line is matched.' : ' The bank line of ₹' . inr((float) $line->debit) . ' was not matched, because the amount paid is different.';
            }

            return $bill;
        });

        return redirect()->route('purchases.show', $bill)->with('status', $this->book->createdMessage($bill) . $note);
    }

    public function show(Request $request, PurchaseBill $purchaseBill): View
    {
        $this->authorizeBill($request, $purchaseBill);
        $purchaseBill->load(['vendor.state', 'items.product:id,name,track_stock', 'payments', 'company.state']);

        return view('purchases.show', [
            'bill' => $purchaseBill,
            'company' => $purchaseBill->company,
            'methods' => config('payment_methods.methods', []),
            'creditNotes' => $this->book->creditNotes($purchaseBill),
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
        $data = $this->book->validated($request, $purchaseBill->company, $purchaseBill->id);
        $this->book->update($purchaseBill, $request->user(), $data);

        return redirect()->route('purchases.show', $purchaseBill)->with('status', 'Purchase invoice updated.');
    }

    public function destroy(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        try {
            $label = $this->book->delete($purchaseBill);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Payments or supplier notes on it: said at the top of the page.
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('purchases.index')->with('status', "Purchase invoice {$label} deleted.");
    }

    public function storePayment(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        $data = $request->validate($this->book->paymentRules($purchaseBill));
        $this->book->recordPayment($purchaseBill, $request->user(), $data);

        return back()->with('status', 'Payment of ₹' . inr($data['amount']) . " to {$purchaseBill->vendor->name} recorded.");
    }

    public function destroyPayment(Request $request, PurchaseBill $purchaseBill, PurchasePayment $purchasePayment): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        abort_unless($purchasePayment->purchase_bill_id === $purchaseBill->id, 404);

        $this->book->removePayment($purchaseBill, $purchasePayment);

        return back()->with('status', 'Payment removed. Purchase invoice balance restored.');
    }

    // ------------------------------------------------------------------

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
            'creditNotes' => $bill->exists ? array_diff_key($this->book->creditNotes($bill->loadMissing('payments')), ['time_bar' => true]) : [],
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

    private function authorizeBill(Request $request, PurchaseBill $bill): void
    {
        abort_unless($bill->user_id === $request->user()->id, 403);
    }
}
