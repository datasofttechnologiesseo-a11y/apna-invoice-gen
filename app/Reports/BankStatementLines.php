<?php

namespace App\Reports;

use App\Models\BankStatementLine;
use App\Models\Payment;
use App\Models\PurchasePayment;
use App\Services\BankReconciler;

/**
 * Bank statement lines with what each was matched to in the books. Same
 * tab (?status=unmatched|matched|ignored|all) and account as the Bank
 * reconciliation screen; ?from/?to narrow it by transaction date.
 */
class BankStatementLines extends Report
{
    private const STATUSES = ['unmatched' => 'To review', 'matched' => 'Matched', 'ignored' => 'Ignored'];

    public function title(): string
    {
        return 'Bank Reconciliation';
    }

    public function columns(): array
    {
        return [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'account', 'label' => 'Bank Account', 'width' => 20],
            ['key' => 'narration', 'label' => 'Narration', 'width' => 40],
            ['key' => 'reference', 'label' => 'Reference', 'width' => 18],
            ['key' => 'in', 'label' => 'Money In', 'type' => 'money', 'total' => true],
            ['key' => 'out', 'label' => 'Money Out', 'type' => 'money', 'total' => true],
            ['key' => 'balance', 'label' => 'Balance', 'type' => 'money'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'matched', 'label' => 'Matched To', 'width' => 30],
            ['key' => 'party', 'label' => 'Party', 'width' => 24],
        ];
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $status = $this->status();
        $account = (string) $this->request->query('account', '');

        $query = BankStatementLine::where('company_id', $this->company->id)
            ->when($account !== '', fn ($q) => $q->whereHas('statement', fn ($s) => $s->where('account_name', $account)))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($from, fn ($q, $d) => $q->whereDate('txn_date', '>=', $d->toDateString()))
            ->when($to, fn ($q, $d) => $q->whereDate('txn_date', '<=', $d->toDateString()))
            ->when($this->request->query('search'), fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('description', $s)->orWhereLiteralLike('reference', $s);
            }))
            ->with(['statement', 'matched' => fn (\Illuminate\Database\Eloquent\Relations\MorphTo $m) => $m->morphWith([
                Payment::class => ['invoice.customer'],
                PurchasePayment::class => ['purchaseBill.vendor'],
                \App\Models\CustomerAdvance::class => ['customer'],
            ])])
            ->orderBy('txn_date')
            ->orderBy('id');

        foreach ($query->get() as $line) {
            $m = $line->status === 'matched' ? BankReconciler::describe($line->matched) : null;
            yield [
                'date' => $line->txn_date,
                'account' => $line->statement?->account_name,
                'narration' => $line->description,
                'reference' => $line->reference,
                'in' => (float) $line->credit,
                'out' => (float) $line->debit,
                'balance' => $line->balance !== null ? (float) $line->balance : null,
                'status' => self::STATUSES[$line->status] ?? ucfirst((string) $line->status),
                'matched' => $m ? trim($m['kind'] . ($m['document'] ? ', ' . $m['document'] : '')) : null,
                'party' => $m['party'] ?? null,
            ];
        }
    }

    /** The screen opens on "To review"; the export follows the tab in view. */
    private function status(): string
    {
        $s = $this->request->query('status');

        return in_array($s, ['unmatched', 'matched', 'ignored', 'all'], true) ? $s : 'unmatched';
    }

    protected function filterLabels(): array
    {
        $labels = parent::filterLabels();
        $s = $this->status();
        $labels[] = $s === 'all' ? 'All lines' : (self::STATUSES[$s] ?? $s);
        if (filled($this->request->query('account'))) {
            $labels[] = 'Account: ' . $this->request->query('account');
        }

        return $labels;
    }

    public function group(): string
    {
        return 'Lists';
    }

    public function landscape(): bool
    {
        return true;
    }
}
