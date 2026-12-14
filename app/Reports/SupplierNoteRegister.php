<?php

namespace App\Reports;

use App\Models\SupplierNote;
use Illuminate\Support\Facades\DB;

/**
 * Credit and debit notes received from suppliers (s.34), with the purchase
 * invoice each one corrects and the input tax credit it moves. The period is
 * the month a note is booked in, as GSTR-3B counts it. Sibling of the
 * purchase register, as the credit note register is of the sales register.
 */
class SupplierNoteRegister extends Report
{
    public function title(): string
    {
        return 'Supplier Credit and Debit Notes';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kind', 'label' => 'Type'],
            ['key' => 'number', 'label' => 'Note No.', 'width' => 16],
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'invoice', 'label' => 'Against Invoice', 'width' => 16],
            ['key' => 'invoice_date', 'label' => 'Invoice Date', 'type' => 'date'],
            ['key' => 'vendor', 'label' => 'Vendor', 'width' => 26],
            ['key' => 'gstin', 'label' => 'Vendor GSTIN', 'width' => 18],
            ['key' => 'reason', 'label' => 'Reason', 'width' => 22],
            ['key' => 'taxable', 'label' => 'Taxable', 'type' => 'money', 'total' => true],
            ['key' => 'cgst', 'label' => 'CGST', 'type' => 'money', 'total' => true],
            ['key' => 'sgst', 'label' => 'SGST/UTGST', 'type' => 'money', 'total' => true],
            ['key' => 'igst', 'label' => 'IGST', 'type' => 'money', 'total' => true],
            ['key' => 'itc', 'label' => 'ITC Effect', 'type' => 'money', 'total' => true],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(): iterable
    {
        if (! SupplierNote::available()) {
            return;
        }
        [$from, $to] = $this->dateRange();
        $s = $this->request->query('search');

        $query = SupplierNote::where('company_id', $this->company->id)
            ->with('purchaseBill.vendor')
            ->when($s, fn ($q) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('note_number', $s)
                    ->orWhereHas('purchaseBill', fn ($b) => $b->whereLiteralLike('bill_number', $s)
                        ->orWhereHas('vendor', fn ($v) => $v->whereLiteralLike('name', $s)->orWhereLiteralLike('gstin', strtoupper($s))));
            }))
            ->when($from, fn ($q, $d) => $q->where(DB::raw('COALESCE(booked_on, note_date)'), '>=', $d->copy()->startOfDay()))
            ->when($to, fn ($q, $d) => $q->where(DB::raw('COALESCE(booked_on, note_date)'), '<=', $d->copy()->endOfDay()))
            ->orderBy(DB::raw('COALESCE(booked_on, note_date)'))
            ->orderBy('id');

        foreach ($query->lazy() as $note) {
            $bill = $note->purchaseBill;
            // Signed as the note moves money: a credit note takes off.
            $sign = $note->sign();
            yield [
                '_url' => $bill ? route('purchases.show', $bill) : null,
                'kind' => $note->kindLabel(),
                'number' => $note->note_number,
                'date' => $note->note_date,
                'invoice' => $bill?->bill_number,
                'invoice_date' => $bill?->bill_date,
                'vendor' => $bill?->vendor?->name,
                'gstin' => $bill?->vendor?->gstin,
                'reason' => $note->reasonLabel(),
                'taxable' => $sign * (float) $note->taxable_value,
                'cgst' => $sign * (float) $note->total_cgst,
                'sgst' => $sign * (float) $note->total_sgst,
                'igst' => $sign * (float) $note->total_igst,
                // What the note does to input tax credit in its own month.
                'itc' => $note->movesItc() ? $sign * $note->tax() : 0.0,
                'amount' => $sign * (float) $note->amount,
            ];
        }
    }
}
