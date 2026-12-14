<?php

namespace App\Services;

use App\Models\Company;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the stock on hand cost, as on a day, for items that track stock.
 *
 * Cost is the weighted average of everything bought up to that day: the
 * opening stock at its purchase price, plus every purchase invoice line at
 * its taxable value after discount. GST that cannot be claimed (input credit
 * not taken on the bill) is part of the cost; claimable GST is not (AS 2,
 * para 7). An item never bought and with no purchase price has no known cost.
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
            ->whereDate('moved_on', '<=', $day)
            ->groupBy('product_id')->pluck(DB::raw('SUM(quantity)'), 'product_id');

        $bought = DB::table('purchase_bill_items as i')
            ->join('purchase_bills as b', 'b.id', '=', 'i.purchase_bill_id')
            ->where('b.company_id', $company->id)
            ->whereIn('i.product_id', $ids)
            ->whereDate('b.bill_date', '<=', $day)
            ->where('i.quantity', '>', 0)
            ->groupBy('i.product_id')
            ->select('i.product_id',
                DB::raw('SUM(i.quantity) as qty'),
                DB::raw('SUM(i.amount + CASE WHEN b.itc_eligible = 0 THEN i.cgst_amount + i.sgst_amount + i.igst_amount ELSE 0 END) as cost'))
            ->get()->keyBy('product_id');

        $out = [];
        foreach ($products as $p) {
            $opening = (float) $p->opening_stock;
            $openingRate = $p->purchase_rate !== null ? (float) $p->purchase_rate : null;
            $qtyIn = (float) ($bought[$p->id]->qty ?? 0);
            $costIn = (float) ($bought[$p->id]->cost ?? 0);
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
