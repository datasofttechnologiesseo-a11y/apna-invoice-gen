<?php

namespace App\Reports;

/**
 * Cash memos: the self-made purchase vouchers on the Cash memos screen, with
 * the same search and from/to filters.
 */
class CashMemoRegister extends Report
{
    public function title(): string
    {
        return 'Cash Memos';
    }

    public function columns(): array
    {
        return [
            ['key' => 'number', 'label' => 'Memo No.'],
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'seller', 'label' => 'Purchased From', 'width' => 28],
            ['key' => 'gstin', 'label' => 'Seller GSTIN', 'width' => 18],
            ['key' => 'taxable', 'label' => 'Taxable', 'type' => 'money', 'total' => true],
            ['key' => 'cgst', 'label' => 'CGST', 'type' => 'money', 'total' => true],
            ['key' => 'sgst', 'label' => 'SGST/UTGST', 'type' => 'money', 'total' => true],
            ['key' => 'igst', 'label' => 'IGST', 'type' => 'money', 'total' => true],
            ['key' => 'round_off', 'label' => 'Round Off', 'type' => 'money', 'total' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'total' => true],
            ['key' => 'mode', 'label' => 'Payment Mode'],
            ['key' => 'reference', 'label' => 'Reference', 'width' => 16],
        ];
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $search = $this->request->query('search');

        $query = $this->company->cashMemos()
            ->when($search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('memo_number', $s)
                    ->orWhereLiteralLike('seller_name', $s);
            }))
            ->when($from, fn ($q, $d) => $q->whereDate('memo_date', '>=', $d->toDateString()))
            ->when($to, fn ($q, $d) => $q->whereDate('memo_date', '<=', $d->toDateString()))
            ->orderBy('memo_date')
            ->orderBy('id');

        foreach ($query->lazy() as $m) {
            yield [
                '_url' => route('finance.cash-memos.show', $m),
                'number' => $m->memo_number,
                'date' => $m->memo_date,
                'seller' => $m->seller_name,
                'gstin' => $m->seller_gstin,
                'taxable' => (float) $m->taxable_value,
                'cgst' => (float) $m->total_cgst,
                'sgst' => (float) $m->total_sgst,
                'igst' => (float) $m->total_igst,
                'round_off' => (float) $m->round_off,
                'total' => (float) $m->grand_total,
                'mode' => $m->payment_mode ? ucfirst((string) $m->payment_mode) : null,
                'reference' => $m->reference_number,
            ];
        }
    }
}
