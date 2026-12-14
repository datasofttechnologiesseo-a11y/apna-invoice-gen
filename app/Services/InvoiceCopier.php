<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\PlaceOfSupply;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A fresh draft from an issued (or draft) invoice: same customer, lines and
 * presentation; new date; no number, payments or credits. Taxed as a new
 * invoice would be on that date: the customer may have moved state, or the
 * business joined the composition scheme. Used by "Duplicate" and by
 * recurring invoices.
 */
class InvoiceCopier
{
    public function __construct(private readonly InvoiceCalculator $calculator) {}

    public function draftFrom(Invoice $invoice, int $userId, Carbon $date): Invoice
    {
        $invoice->loadMissing('items');
        // Keep the original payment-term gap (due less issue); without one,
        // the customer's or the business's payment terms.
        $termDays = ($invoice->invoice_date && $invoice->due_date)
            ? (int) $invoice->invoice_date->diffInDays($invoice->due_date)
            : $invoice->company->creditDaysFor($invoice->customer);

        $company = $invoice->company;
        $customer = $invoice->customer;
        $supplyType = $invoice->supply_type ?: 'regular';
        // A place of supply chosen on the original is kept on the copy.
        $posOverride = $invoice->overriddenPlaceOfSupply();
        [$isInterstate, $noTax] = $this->calculator->taxBasis($company->state_id, PlaceOfSupply::resolve($posOverride, $customer?->state_id), $supplyType, (bool) $invoice->reverse_charge);
        $noTax = $noTax || (bool) $company->composition_dealer;
        $calc = $this->calculator->recalculate(new Invoice(), $invoice->items->map(fn ($item) => $item->only([
            'product_id', 'description', 'hsn_sac', 'quantity', 'unit', 'rate', 'discount', 'gst_rate', 'sort_order',
            'tax_category', 'cess_rate', 'cess_per_unit',
        ]))->all(), $isInterstate, $noTax);

        return DB::transaction(function () use ($invoice, $userId, $date, $termDays, $customer, $isInterstate, $calc, $posOverride) {
            $new = Invoice::create([
                'user_id' => $userId,
                'company_id' => $invoice->company_id,
                'customer_id' => $invoice->customer_id,
                'invoice_number' => null,
                'invoice_date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays($termDays)->toDateString(),
                'place_of_supply_state_id' => $posOverride ?? $customer?->state_id ?? $invoice->place_of_supply_state_id,
                'place_of_supply_override_id' => $posOverride,
                'is_interstate' => $isInterstate,
                'reverse_charge' => $invoice->reverse_charge,
                'supply_type' => $invoice->supply_type ?: 'regular',
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->exchange_rate,
                'status' => 'draft',
                'style' => $invoice->style,
                'notes' => $invoice->notes,
                'terms' => $invoice->terms,
                ...$calc['totals'],
                'paid_amount' => 0,
                'credited_amount' => 0,
                'balance' => $calc['totals']['grand_total'],
            ]);

            $new->items()->createMany($calc['items']);

            return $new;
        });
    }
}
