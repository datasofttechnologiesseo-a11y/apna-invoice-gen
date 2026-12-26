<?php

namespace App\Services;

use App\Models\Company;
use App\Models\StockMovement;
use App\Models\SupplierNote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the stock on hand cost, as on a day, for items that track stock.
 *
 * Cost is the weighted average of everything bought up to that day: the
 * opening stock at its purchase price, plus every purchase invoice line at
 * its taxable value after discount. GST that cannot be claimed (input credit
 * not taken on the bill) is part of the cost; claimable GST is not (AS 2,
 * para 7), and so is GST whose time limit had passed when the bill was
 * booked. Supplier credit and debit notes change the cost: goods sent back
 * leave the average with their cost, a price correction moves it. An item never bought and with no purchase price has no known cost.
 *
 * A bill recorded after its month was locked counts from the day it was
 * booked, like its expense: the profit of the locked period does not move.
 *
 * Worked out from the bills each time, so correcting a bill corrects the
 * cost. products.purchase_rate is only the price of the opening stock.
 */
class StockValuation
{
    /**
     * @return array<int, array{qty: float, cost: ?float, value: float}> keyed by product id
     */
    public function asOn(Company $company, Carbon|string $date, ?array $productIds = null): array
    {
        $day = Carbon::parse($date)->toDateString();
        $products = $company->products()->where('track_stock', true)
            ->when($productIds !== null, fn ($q) => $q->whereIn('id', $productIds))
            ->get(['id', 'opening_stock', 'purchase_rate']);
        if ($products->isEmpty()) {
            return [];
        }
        $ids = $products->pluck('id')->all();

        $moved = StockMovement::where('company_id', $company->id)->whereIn('product_id', $ids)
            ->inBooksBy($day)
            ->groupBy('product_id')->pluck(DB::raw('SUM(quantity)'), 'product_id');

        // The bill's own row in the expense ledger says whether its GST ended
        // up as a cost (blocked, or past the time limit). A composition dealer
        // takes no credit at all (Section 10(4)), from the day it joined.
        $since = CompositionReturns::since($company)?->toDateString();
        $gstIsCost = '(COALESCE(e.itc_eligible, b.itc_eligible) = 0' . ($since ? " OR COALESCE(b.booked_on, b.bill_date) >= '{$since}'" : '') . ')';
        $bought = DB::table('purchase_bill_items as i')
            ->join('purchase_bills as b', 'b.id', '=', 'i.purchase_bill_id')
            ->leftJoin('expenses as e', 'e.id', '=', 'b.expense_id')
            ->where('b.company_id', $company->id)
            ->whereIn('i.product_id', $ids)
            ->whereDate(DB::raw('COALESCE(b.booked_on, b.bill_date)'), '<=', $day)
            ->where('i.quantity', '>', 0)
            ->groupBy('i.product_id')
            ->select('i.product_id',
                DB::raw('SUM(i.quantity) as qty'),
                DB::raw("SUM(i.amount + CASE WHEN {$gstIsCost} THEN i.cgst_amount + i.sgst_amount + i.igst_amount ELSE 0 END) as cost"))
            ->get()->keyBy('product_id');
        $noted = $this->supplierNotes($company, $day, $ids);

        $out = [];
        foreach ($products as $p) {
            $opening = (float) $p->opening_stock;
            $openingRate = $p->purchase_rate !== null ? (float) $p->purchase_rate : null;
            $qtyIn = (float) ($bought[$p->id]->qty ?? 0);
            $costIn = (float) ($bought[$p->id]->cost ?? 0);
            if (isset($noted[$p->id]) && $qtyIn + $noted[$p->id]['qty'] > 0.0005) {
                $qtyIn += $noted[$p->id]['qty'];
                $costIn = max(0.0, $costIn + $noted[$p->id]['cost']);
            }
            if ($opening > 0 && $openingRate !== null) {
                $qtyIn += $opening;
                $costIn += $opening * $openingRate;
            }
            $cost = $qtyIn > 0 ? round($costIn / $qtyIn, 4) : $openingRate;
            $qty = round($opening + (float) ($moved[$p->id] ?? 0), 3);
            $out[$p->id] = [
                'qty' => $qty,
                'cost' => $cost,
                'value' => $cost !== null ? round(max(0, $qty) * $cost, 2) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * What supplier credit and debit notes booked up to a day change: the
     * quantity sent back and its cost, or a price correction spread over the
     * lines of the invoice it corrects.
     *
     * @return array<int, array{qty: float, cost: float}> keyed by product id
     */
    private function supplierNotes(Company $company, string $day, array $productIds): array
    {
        if (! SupplierNote::available()) {
            return [];
        }
        $notes = SupplierNote::where('company_id', $company->id)
            ->whereDate(DB::raw('COALESCE(booked_on, note_date)'), '<=', $day)
            ->with(['purchaseBill.items', 'stockMovements'])->get();

        $since = CompositionReturns::since($company)?->toDateString();
        $out = [];
        foreach ($notes as $note) {
            $lines = $note->purchaseBill?->items ?? collect();
            $total = (float) $lines->sum('amount');
            if ($total <= 0) {
                continue;
            }
            // GST of the note is part of the cost when the invoice's was.
            $value = (float) $note->taxable_value;
            $billOn = $note->purchaseBill->booked_on ?? $note->purchaseBill->bill_date;
            if (($since && $billOn->toDateString() >= $since) || ! $note->purchaseBill->itc_eligible || $note->purchaseBill->isItcTimeBarred()) {
                $value += $note->tax();
            }
            // Goods sent back: spread over what went back, at the price paid.
            $returned = $note->stockMovements->where('kind', 'purchase_return')->groupBy('product_id')
                ->map(fn ($g) => abs((float) $g->sum('quantity')));
            $weights = [];
            foreach ($lines->whereNotNull('product_id')->groupBy('product_id') as $id => $own) {
                $bought = (float) $own->sum('quantity');
                $weights[$id] = $returned->isEmpty()
                    ? (float) $own->sum('amount')
                    : ($bought > 0 ? (float) $own->sum('amount') / $bought * (float) ($returned[$id] ?? 0) : 0.0);
            }
            $base = $returned->isEmpty() ? $total : array_sum($weights);
            if ($base <= 0) {
                continue;
            }
            foreach ($weights as $id => $weight) {
                if (! in_array((int) $id, $productIds, true) || $weight <= 0) {
                    continue;
                }
                $out[$id] ??= ['qty' => 0.0, 'cost' => 0.0];
                $out[$id]['qty'] -= (float) ($returned[$id] ?? 0);
                $out[$id]['cost'] += $note->sign() * $value * $weight / $base;
            }
        }

        return $out;
    }

    /**
     * Stock added by a count (positive stock adjustments) in a period, at
     * cost as on its last day. Goods found on a count were already on the
     * shelf, usually bought before the books were kept here, so they are not
     * a profit of the period: the P&L adds them to the opening stock.
     * Stock lost on a count (a negative adjustment) stays a cost.
     */
    public function addedByCount(Company $company, Carbon|string $from, Carbon|string $to): float
    {
        $added = StockMovement::where('company_id', $company->id)->where('kind', 'adjustment')->where('quantity', '>', 0)
            ->whereDate('moved_on', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('moved_on', '<=', Carbon::parse($to)->toDateString())
            ->groupBy('product_id')->pluck(DB::raw('SUM(quantity)'), 'product_id');
        if ($added->isEmpty()) {
            return 0.0;
        }
        $costs = $this->asOn($company, $to, $added->keys()->all());

        $total = 0.0;
        foreach ($added as $id => $qty) {
            $total += (float) $qty * (float) ($costs[$id]['cost'] ?? 0);
        }

        return round($total, 2);
    }

    /** Total cost of the stock on hand as on a day. */
    public function totalAsOn(Company $company, Carbon|string $date): float
    {
        return round(array_sum(array_column($this->asOn($company, $date), 'value')), 2);
    }
}
