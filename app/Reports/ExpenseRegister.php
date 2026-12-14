<?php

namespace App\Reports;

use App\Http\Controllers\FinanceController;

/**
 * Expenses: every entry on the Expenses screen for its period (the same
 * ?period= presets, or a custom from/to), category and search.
 */
class ExpenseRegister extends Report
{
    private const METHODS = ['cash' => 'Cash', 'bank' => 'Bank', 'upi' => 'UPI', 'card' => 'Card', 'cheque' => 'Cheque', 'other' => 'Other'];

    public function title(): string
    {
        return 'Expenses';
    }

    public function columns(): array
    {
        return [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'category', 'label' => 'Category', 'width' => 18],
            ['key' => 'vendor', 'label' => 'Paid To', 'width' => 24],
            ['key' => 'description', 'label' => 'Description', 'width' => 32],
            ['key' => 'taxable', 'label' => 'Amount', 'type' => 'money', 'total' => true],
            ['key' => 'gst', 'label' => 'GST', 'type' => 'money', 'total' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'total' => true],
            ['key' => 'itc', 'label' => 'ITC Eligible'],
            ['key' => 'method', 'label' => 'Payment Mode'],
            ['key' => 'reference', 'label' => 'Reference', 'width' => 16],
            ['key' => 'source', 'label' => 'Entered From'],
        ];
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $search = $this->request->query('search');

        $query = $this->company->expenses()->with('purchaseBill:id,paid_amount')
            ->when($from, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d->toDateString()))
            ->when($to, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d->toDateString()))
            ->when($this->request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->when($search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('description', $s)
                    ->orWhereLiteralLike('vendor_name', $s)
                    ->orWhereLiteralLike('reference_number', $s);
            }))
            ->orderBy('entry_date')
            ->orderBy('id');

        foreach ($query->lazy() as $e) {
            yield [
                '_url' => match (true) {
                    (bool) $e->purchase_bill_id => route('purchases.show', $e->purchase_bill_id),
                    (bool) $e->cash_memo_id => route('finance.cash-memos.show', $e->cash_memo_id),
                    default => route('finance.expenses.edit', $e),
                },
                'date' => $e->entry_date,
                'category' => $e->categoryLabel(),
                'vendor' => $e->vendor_name,
                'description' => $e->description,
                'taxable' => (float) $e->amount,
                'gst' => (float) $e->gst_amount,
                'total' => (float) $e->amount + (float) $e->gst_amount,
                'itc' => (float) $e->gst_amount > 0 ? ($e->itc_eligible ? 'Yes' : 'No') : '',
                'method' => $e->isOnCredit() ? 'On credit' : (self::METHODS[$e->payment_method] ?? ($e->payment_method ? ucfirst((string) $e->payment_method) : '')),
                'reference' => $e->reference_number,
                'source' => $e->purchase_bill_id ? 'Purchase invoice' : ($e->cash_memo_id ? 'Cash memo' : 'Expense'),
            ];
        }
    }

    /**
     * The screen picks its dates with ?period= (this month when none is
     * given). A plain ?from=/?to= without a period, as the reports hub sends,
     * is used as it is.
     */
    protected function dateRange(): array
    {
        if (! $this->request->filled('period') && ($this->request->filled('from') || $this->request->filled('to'))) {
            return parent::dateRange();
        }
        [$start, $end] = app(FinanceController::class)->resolvePeriod($this->request);

        return [$start->copy()->startOfDay(), $end->copy()->startOfDay()];
    }

    protected function filterLabels(): array
    {
        $labels = parent::filterLabels();
        if ($c = $this->request->query('category')) {
            $labels[] = 'Category: ' . config('expense_categories.' . $c . '.label', ucfirst((string) $c));
        }

        return $labels;
    }
}
