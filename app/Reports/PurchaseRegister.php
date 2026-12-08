<?php

namespace App\Reports;

use Illuminate\Support\Facades\DB;

/**
 * Purchase register: supplier invoices with input-tax split and payables.
 * The period is the month a bill is booked in, as GSTR-3B and the P&L count
 * it: its own date, or the later day it was entered when its month was
 * locked. The invoice date is still the date shown.
 */
class PurchaseRegister extends Report
{
    public function title(): string
    {
        return 'Purchase Register';
    }

    private ?bool $lateBooked = null;

    private ?bool $hasNotes = null;

    public function columns(): array
    {
        // "Booked on" only for a business that has booked a bill after its
        // own month was locked; the register is unchanged for everyone else.
        $this->lateBooked ??= $this->company->purchaseBills()->whereNotNull('booked_on')->exists();
        // "Supplier notes" only for a business that has booked a supplier's
        // credit or debit note: then Payable + notes - Paid = Balance.
        $this->hasNotes ??= \App\Models\SupplierNote::available()
            && \App\Models\SupplierNote::where('company_id', $this->company->id)->exists();

        return array_values(array_filter([
            ['key' => 'number', 'label' => 'Vendor Invoice No.', 'width' => 18],
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            $this->lateBooked ? ['key' => 'booked', 'label' => 'Booked on', 'type' => 'date'] : null,
            ['key' => 'vendor', 'label' => 'Vendor', 'width' => 28],
            ['key' => 'gstin', 'label' => 'Vendor GSTIN', 'width' => 18],
            ['key' => 'taxable', 'label' => 'Taxable', 'type' => 'money', 'total' => true],
            ['key' => 'cgst', 'label' => 'CGST', 'type' => 'money', 'total' => true],
            ['key' => 'sgst', 'label' => 'SGST/UTGST', 'type' => 'money', 'total' => true],
            ['key' => 'igst', 'label' => 'IGST', 'type' => 'money', 'total' => true],
            ['key' => 'itc', 'label' => 'ITC Claimable', 'type' => 'money', 'total' => true],
            ['key' => 'rcm', 'label' => 'Reverse Charge'],
            ['key' => 'total', 'label' => 'Payable', 'type' => 'money', 'total' => true],
            $this->hasNotes ? ['key' => 'notes', 'label' => 'Supplier notes', 'type' => 'money', 'total' => true] : null,
            ['key' => 'paid', 'label' => 'Paid', 'type' => 'money', 'total' => true],
            ['key' => 'balance', 'label' => 'Balance', 'type' => 'money', 'total' => true],
            ['key' => 'due', 'label' => 'Due Date', 'type' => 'date'],
        ]));
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $status = $this->request->query('status');
        $s = $this->request->query('search');

        // The same filters as the purchases list (PurchaseBillController::index).
        $vendorId = $this->request->filled('vendor') ? (int) $this->request->query('vendor') : null;
        $query = $this->company->purchaseBills()
            ->with('vendor')
            ->when($vendorId, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($s, fn ($q) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('bill_number', $s)
                    ->orWhereHas('vendor', fn ($v) => $v->whereLiteralLike('name', $s)
                        ->orWhereLiteralLike('gstin', strtoupper($s)));
            }))
            ->when($status === 'unpaid', fn ($q) => $q->where('balance', '>', 0))
            ->when($status === 'paid', fn ($q) => $q->where('balance', '<=', 0))
            ->when($status === 'overdue', fn ($q) => $q->where('balance', '>', 0)->whereDate('due_date', '<', today()))
            ->when($from, fn ($q, $d) => $q->where(DB::raw('COALESCE(booked_on, bill_date)'), '>=', $d->copy()->startOfDay()))
            ->when($to, fn ($q, $d) => $q->where(DB::raw('COALESCE(booked_on, bill_date)'), '<=', $d->copy()->endOfDay()))
            ->orderBy(DB::raw('COALESCE(booked_on, bill_date)'))
            ->orderBy('id');

        $quarterly = $this->company->filesGstr3bQuarterly();
        foreach ($query->lazy() as $bill) {
            yield [
                '_url' => route('purchases.show', $bill),
                'number' => $bill->bill_number,
                'date' => $bill->bill_date,
                'booked' => $bill->booked_on && ! $bill->booked_on->isSameDay($bill->bill_date) ? $bill->booked_on : null,
                'vendor' => $bill->vendor?->name,
                'gstin' => $bill->vendor?->gstin,
                'taxable' => (float) $bill->subtotal,
                'cgst' => (float) $bill->total_cgst,
                'sgst' => (float) $bill->total_sgst,
                'igst' => (float) $bill->total_igst,
                // Credit past the s.16(4) time limit is not claimable.
                // Checked against the end of the return the bill falls in
                // (month, or quarter for a QRMP filer), as GSTR-3B does.
                'itc' => $bill->itc_eligible && ! $bill->isItcTimeBarred($this->company->returnPeriodEnd($bill->bookedDate(), $quarterly)) ? (float) $bill->total_tax : 0,
                'rcm' => $bill->reverse_charge ? 'Yes' : 'No',
                'total' => (float) $bill->grand_total,
                // Debit notes less credit notes from the supplier.
                'notes' => round((float) $bill->debited_amount - (float) $bill->credited_amount, 2),
                'paid' => (float) $bill->paid_amount,
                'balance' => (float) $bill->balance,
                'due' => $bill->due_date,
            ];
        }
    }
}
