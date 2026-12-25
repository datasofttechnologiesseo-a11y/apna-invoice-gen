<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What customers owe, one row per open invoice and per unpaid opening balance
 * (dues from before the books were kept here), with its age. One source for
 * the aging page, its PDF and CSV, and the phone app.
 *
 * Age is counted from the due date, or the invoice date when none is set.
 */
class AgingRows
{
    public function for(Company $company, Carbon $today): Collection
    {
        $rows = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid'])
            ->where('balance', '>', 0)
            ->with('customer')
            ->orderBy('due_date')
            ->get()
            ->map(fn ($inv) => [
                'invoice_id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'invoice_date' => $inv->invoice_date,
                'due_date' => $inv->due_date,
                'customer_id' => $inv->customer_id,
                'customer_name' => $inv->customer?->name ?? '',
                'customer_gstin' => $inv->customer?->gstin,
                'grand_total' => (float) $inv->grand_total,
                'paid_amount' => (float) $inv->paid_amount,
                'credited_amount' => (float) $inv->credited_amount,
                'balance' => (float) $inv->balance,
            ] + $this->age($inv->due_date ?? $inv->invoice_date, $today));

        $opening = app(OpeningBalances::class)->agingDocs($company, 'customer')
            ->map(fn ($d) => [
                'invoice_id' => null,
                'invoice_number' => 'Opening balance',
                'invoice_date' => $d['due'],
                'due_date' => null,
                'customer_id' => $d['party_id'],
                'customer_name' => $d['party'],
                'customer_gstin' => $d['gstin'],
                'grand_total' => $d['balance'],
                'paid_amount' => 0.0,
                'credited_amount' => 0.0,
                'balance' => $d['balance'],
            ] + $this->age($d['due'], $today));

        return $rows->toBase()->concat($opening)->values();
    }

    /** @return array{days_overdue: int, bucket: string} */
    private function age(?Carbon $base, Carbon $today): array
    {
        $days = $base ? (int) max(0, $today->diffInDays($base->copy()->startOfDay(), false) * -1) : 0;

        // "Current" takes in what is not due yet and up to 30 days late.
        return ['days_overdue' => $days, 'bucket' => match (true) {
            $days <= 30 => 'current',
            $days <= 60 => '30-60',
            $days <= 90 => '60-90',
            default => '90+',
        }];
    }
}
