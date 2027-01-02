<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\PurchaseBill;
use App\Models\SupplierNote;
use App\Services\SupplierNoteSplit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Credit and debit notes received from a supplier against one of their
 * invoices (s.34 CGST Act). The purchase side of CreditNoteController: the
 * note is the supplier's document, so its number, date, taxable value and
 * GST are typed in as printed.
 *
 *  - A credit note takes off what we owe the supplier and the input tax
 *    credit, in the GSTR-3B of the month it is booked (net in 4(A)(5)).
 *  - A debit note adds to both, the credit subject to s.16(4) counted from
 *    the debit note's own date.
 *
 * Each note mirrors into the expense ledger like its bill, so the P&L
 * expense is net of the supplier's notes.
 */
class SupplierNoteController extends Controller
{
    public function create(Request $request, PurchaseBill $purchaseBill): View|RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        if ($refusal = $this->refusal($purchaseBill)) {
            return redirect()->route('purchases.show', $purchaseBill)->with('error', $refusal);
        }
        $kind = $request->query('kind') === SupplierNote::KIND_DEBIT ? SupplierNote::KIND_DEBIT : SupplierNote::KIND_CREDIT;
        $purchaseBill->load('vendor');

        return view('purchases.note-form', [
            'bill' => $purchaseBill,
            'kind' => $kind,
            'returnable' => $kind === SupplierNote::KIND_CREDIT ? app(\App\Services\StockLedger::class)->returnableLines($purchaseBill) : [],
            'left' => app(SupplierNoteSplit::class)->leftToCredit($purchaseBill),
            'rate' => (float) $purchaseBill->subtotal > 0 ? round((float) $purchaseBill->total_tax / (float) $purchaseBill->subtotal * 100, 2) : 0.0,
        ]);
    }

    public function store(Request $request, PurchaseBill $purchaseBill): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        if ($refusal = $this->refusal($purchaseBill)) {
            return redirect()->route('purchases.show', $purchaseBill)->with('error', $refusal);
        }
        $company = $purchaseBill->company;
        $kind = $request->input('kind') === SupplierNote::KIND_DEBIT ? SupplierNote::KIND_DEBIT : SupplierNote::KIND_CREDIT;

        $data = $request->validate([
            'kind' => ['required', 'in:credit,debit'],
            'note_number' => ['required', 'string', 'max:40'],
            // A note corrects an invoice already issued: not before it.
            'note_date' => ['required', 'date', 'after_or_equal:' . $purchaseBill->bill_date->toDateString(), 'before_or_equal:today'],
            'reason' => ['required', 'string', 'in:' . implode(',', array_keys(SupplierNote::REASONS[$kind]))],
            'taxable_value' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'tax' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'returned' => ['nullable', 'array'],
            'returned.*' => ['nullable', 'numeric', 'min:0'],
        ], [
            'note_number.required' => "Enter the supplier's note number.",
            'note_date.after_or_equal' => 'A note cannot be dated before the invoice (' . $purchaseBill->bill_date->format('d M Y') . ').',
            'note_date.before_or_equal' => 'The note date cannot be in the future.',
            'taxable_value.required' => 'Enter the taxable value on the note.',
        ]);
        $data['note_number'] = trim($data['note_number']);
        $tax = ($data['tax'] ?? null) === null || $data['tax'] === '' ? null : (float) $data['tax'];
        if ($tax !== null) {
            Expense::assertGstWithinSlab((float) $data['taxable_value'], $tax);
        }
        $this->refuseSameNote($purchaseBill, $kind, $data['note_number'], $data['note_date']);

        // Goods returned: the quantity sent back per tracked line, no more
        // than is left of it after earlier returns.
        $returnable = [];
        $returned = [];
        if ($kind === SupplierNote::KIND_CREDIT && $data['reason'] === 'purchase_return') {
            $returnable = app(\App\Services\StockLedger::class)->returnableLines($purchaseBill);
            foreach ((array) ($data['returned'] ?? []) as $itemId => $qty) {
                $qty = round((float) $qty, 3);
                if ($qty <= 0) {
                    continue;
                }
                if (! isset($returnable[$itemId])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['returned' => 'That line is not on this invoice.']);
                }
                if ($qty > $returnable[$itemId]['left'] + 0.0005) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["returned.$itemId" => 'Only ' . (0 + $returnable[$itemId]['left']) . ' of ' . $returnable[$itemId]['item']->description . ' is left to return.']);
                }
                $returned[$itemId] = $qty;
            }
        }

        // Dated in a locked month: booked today, as a late purchase invoice
        // is, so the return already filed for that month does not change.
        $bookedOn = null;
        if ($company->isBooksLockedOn($data['note_date'])) {
            if ($company->isBooksLockedOn(now()->toDateString())) {
                return back()->withInput()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. Cannot add a note dated on or before that.");
            }
            $bookedOn = now()->toDateString();
        }

        $note = DB::transaction(function () use ($request, $purchaseBill, $data, $kind, $tax, $bookedOn, $returnable, $returned) {
            // Lock the bill, then work out the split: a second note saved at the
            // same moment must see this one.
            $bill = PurchaseBill::whereKey($purchaseBill->id)->lockForUpdate()->firstOrFail();
            $split = app(SupplierNoteSplit::class)->for($bill, $kind, (float) $data['taxable_value'], $tax);
            $this->assertNoteFits($bill, $kind, $split);

            $note = SupplierNote::create([
                'user_id' => $bill->user_id,
                'company_id' => $bill->company_id,
                'purchase_bill_id' => $bill->id,
                'kind' => $kind,
                'note_number' => $data['note_number'],
                'note_date' => $data['note_date'],
                'booked_on' => $bookedOn,
                'amount' => $split['amount'],
                'taxable_value' => $split['taxable_value'],
                'total_cgst' => $split['total_cgst'],
                'total_sgst' => $split['total_sgst'],
                'total_igst' => $split['total_igst'],
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
            ]);
            $note->setRelation('purchaseBill', $bill->load('vendor'));
            $this->mirrorExpense($note);
            if ($returned) {
                app(\App\Services\StockLedger::class)->recordPurchaseReturn($note, $returnable, $returned);
            }
            $bill->syncNoteTotals();
            $purchaseBill->setRawAttributes($bill->getAttributes(), true);

            return $note;
        });

        AuditLog::record('supplier_note.created',
            "Supplier {$note->kindLabel()} {$note->note_number} · ₹" . inr((float) $note->amount)
                . " · {$note->reasonLabel()} · on purchase invoice {$purchaseBill->bill_number} from {$purchaseBill->vendor->name}",
            $note, $this->snapshot($note));

        $status = "{$note->kindLabel()} {$note->note_number} for ₹" . inr((float) $note->amount) . ' recorded.';
        if ($note->booked_on) {
            $status .= " Its date is in a locked period, so it is booked on {$note->booked_on->format('d M Y')}.";
        }
        if (! $note->isCredit() && $purchaseBill->itc_eligible && $note->isItcTimeBarred()) {
            $status .= ' Its input tax credit is time-barred under Section 16(4) (limit: GSTR-3B for '
                . PurchaseBill::itcPeriodDeadline($note->note_date)->format('F Y') . '), so its GST is a cost.';
        }
        // s.34(2): the supplier can reduce its tax by a credit note only up to
        // 30 November after the year of the supply. Advice only.
        if ($note->isCredit() && $note->note_date->gt(SupplierNote::section34Deadline($purchaseBill->bill_date))) {
            $status .= ' This credit note is dated after the Section 34(2) time limit for the invoice, so the supplier cannot reduce GST with it. Ask the supplier if it is a financial credit note without GST.';
        }

        return redirect()->route('purchases.show', $purchaseBill)->with('status', $status);
    }

    public function destroy(Request $request, PurchaseBill $purchaseBill, SupplierNote $supplierNote): RedirectResponse
    {
        $this->authorizeBill($request, $purchaseBill);
        abort_unless($supplierNote->purchase_bill_id === $purchaseBill->id, 404);
        $company = $purchaseBill->company;

        if ($company->isBooksLockedOn($supplierNote->bookedDate())) {
            return back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This note cannot be removed.");
        }

        $snapshot = $this->snapshot($supplierNote);
        DB::transaction(function () use ($purchaseBill, $supplierNote) {
            $bill = PurchaseBill::whereKey($purchaseBill->id)->lockForUpdate()->firstOrFail();
            if ($supplierNote->expense_id) {
                Expense::where('id', $supplierNote->expense_id)->delete();
            }
            $supplierNote->stockMovements()->delete();
            $supplierNote->delete();
            $bill->syncNoteTotals();
        });

        AuditLog::record('supplier_note.deleted',
            "Supplier {$supplierNote->kindLabel()} {$snapshot['note_number']} removed · ₹" . inr((float) $snapshot['amount'])
                . " · on purchase invoice {$purchaseBill->bill_number}",
            $purchaseBill, $snapshot);

        return redirect()->route('purchases.show', $purchaseBill)->with('status', "{$supplierNote->kindLabel()} {$snapshot['note_number']} removed.");
    }

    // ------------------------------------------------------------------

    /** Why notes cannot be booked on this bill here, or null when they can. */
    private function refusal(PurchaseBill $bill): ?string
    {
        if (! SupplierNote::available()) {
            return 'Supplier notes are not set up yet. Please try again in a few minutes.';
        }
        if ($bill->reverse_charge || ! $bill->isRegularType()) {
            return 'Notes are recorded against a supplier tax invoice. For reverse charge, imports and ISD invoices, edit the invoice itself.';
        }

        return null;
    }

    /**
     * One supplier note is booked once: the same number and kind from the
     * same supplier (by GSTIN when there is one, compared as GSTR-2B
     * matching compares it, else the vendor record) in a financial year,
     * as suppliers start their numbers again in April.
     */
    private function refuseSameNote(PurchaseBill $bill, string $kind, string $number, string $date): void
    {
        $vendor = $bill->vendor;
        $matcher = app(\App\Services\Gstr2bMatcher::class);
        $gstin = (string) $vendor?->gstin;
        $key = $matcher->key($gstin, $number);

        $same = SupplierNote::where('company_id', $bill->company_id)->where('kind', $kind)
            ->whereBetween('note_date', \App\Services\PurchaseBook::financialYear($date))
            ->whereHas('purchaseBill', fn ($b) => $gstin !== ''
                ? $b->whereHas('vendor', fn ($v) => $v->where('gstin', strtoupper($gstin)))
                : $b->where('vendor_id', $bill->vendor_id))
            ->with('purchaseBill:id,bill_number')
            ->get(['id', 'purchase_bill_id', 'note_number', 'note_date'])
            ->first(fn (SupplierNote $n) => $matcher->key($gstin, $n->note_number) === $key);

        if ($same) {
            throw ValidationException::withMessages([
                'note_number' => "This {$kind} note is already recorded as {$same->note_number} dated {$same->note_date->format('d M Y')}"
                    . " on purchase invoice {$same->purchaseBill?->bill_number}.",
            ]);
        }
    }

    /** A credit note cannot take off more than is left on the invoice. */
    private function assertNoteFits(PurchaseBill $bill, string $kind, array $split): void
    {
        if ($split['amount'] < 0.01) {
            throw ValidationException::withMessages(['taxable_value' => 'Enter the value of the note.']);
        }
        if ($kind !== SupplierNote::KIND_CREDIT) {
            return;
        }
        $left = app(SupplierNoteSplit::class)->leftToCredit($bill);
        $leftTax = round($left['total_cgst'] + $left['total_sgst'] + $left['total_igst'], 2);
        $noteTax = round($split['total_cgst'] + $split['total_sgst'] + $split['total_igst'], 2);
        if ($split['taxable_value'] > $left['taxable_value'] + 0.005) {
            throw ValidationException::withMessages([
                'taxable_value' => 'Only ₹' . inr($left['taxable_value']) . ' of taxable value is left on this invoice to credit.',
            ]);
        }
        if ($noteTax > $leftTax + 0.005) {
            throw ValidationException::withMessages([
                'tax' => 'Only ₹' . inr($leftTax) . ' of GST is left on this invoice to credit.',
            ]);
        }
    }

    /**
     * The note in the expense ledger, dated the day it is booked: a credit
     * note as a negative entry, a debit note as a positive one. GST whose
     * credit does not move (blocked credit, time-barred) travels with
     * itc_eligible false, so the P&L treats it as cost, as it does the bill's.
     */
    private function mirrorExpense(SupplierNote $note): void
    {
        $bill = $note->purchaseBill;
        $sign = $note->sign();
        $expense = $bill->company->expenses()->create([
            'user_id' => $bill->user_id,
            'purchase_bill_id' => $bill->id,
            'entry_date' => $note->bookedDate(),
            'category' => $bill->expense_category ?: 'misc',
            'vendor_name' => $bill->vendor?->name,
            'description' => "Supplier {$note->kindLabel()} {$note->note_number} on purchase invoice {$bill->bill_number}",
            'amount' => $sign * (float) $note->taxable_value,
            'gst_amount' => $sign * $note->tax(),
            'is_interstate' => (bool) $bill->is_interstate,
            'itc_eligible' => $note->movesItc(),
            'reference_number' => mb_substr($note->note_number, 0, 50),
            'notes' => $note->notes,
        ]);
        $note->forceFill(['expense_id' => $expense->id])->save();
    }

    private function snapshot(SupplierNote $note): array
    {
        return [
            'kind' => $note->kind,
            'note_number' => $note->note_number,
            'note_date' => $note->note_date?->toDateString(),
            'amount' => (float) $note->amount,
            'taxable_value' => (float) $note->taxable_value,
            'tax' => $note->tax(),
            'reason' => $note->reason,
        ];
    }

    private function authorizeBill(Request $request, PurchaseBill $bill): void
    {
        abort_unless($bill->user_id === $request->user()->id, 403);
    }
}
