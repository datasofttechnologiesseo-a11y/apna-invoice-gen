<?php

namespace App\Reports;

use App\Services\Aging;

/** What you owe vendors, in 0-30 / 31-60 / 61-90 / 90+ day buckets. */
class PayablesAging extends Report
{
    public function usesDates(): bool
    {
        return false;
    }

    public function group(): string
    {
        return 'Outstanding';
    }

    public function title(): string
    {
        return 'Payables Aging';
    }

    public function subtitle(): string
    {
        return 'As on ' . now()->format('d M Y') . ' · days past due date';
    }

    public function columns(): array
    {
        return array_merge(Aging::columns('Vendor'), [
            ['key' => 'refund_due', 'label' => 'Refund due', 'type' => 'money', 'total' => true],
            ['key' => 'net', 'label' => 'Net (ledger)', 'type' => 'money', 'total' => true],
        ]);
    }

    public function rows(): iterable
    {
        $bills = $this->company->purchaseBills()
            ->where('balance', '>', 0)
            ->with('vendor')
            ->get()
            ->map(fn ($bill) => [
                'party_id' => $bill->vendor_id,
                'party' => $bill->vendor?->name ?? '-',
                'gstin' => $bill->vendor?->gstin,
                'due' => $bill->due_date ?? $bill->bill_date,
                'balance' => (float) $bill->balance,
            ]);

        $docs = $bills->concat(app(\App\Services\OpeningBalances::class)->agingDocs($this->company, 'vendor'));
        $rows = $docs->groupBy('party_id')->map(fn ($group) => Aging::byParty($group)[0]);

        // What a vendor owes back: a credit note after the bill was paid.
        $refunds = $this->company->purchaseBills()->where('balance', '<', 0)->with('vendor')->get()->groupBy('vendor_id');
        foreach ($refunds as $vendorId => $group) {
            $vendor = $group->first()->vendor;
            $row = $rows->get($vendorId) ?? array_merge(
                ['party' => $vendor?->name ?? '-', 'gstin' => $vendor?->gstin, 'count' => 0, 'oldest' => 0, 'total' => 0.0],
                array_fill_keys(array_keys(Aging::BUCKETS), 0.0),
            );
            $row['refund_due'] = round((float) $group->sum('balance'), 2);
            $rows->put($vendorId, $row);
        }

        return $rows->map(function (array $row) {
            $row['refund_due'] = $row['refund_due'] ?? 0.0;
            $row['net'] = round($row['total'] + $row['refund_due'], 2);

            return $row;
        })->sortByDesc('total')->values()->all();
    }
}
