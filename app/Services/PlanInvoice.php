<?php

namespace App\Services;

use App\Models\Company;
use App\Models\PlanPayment;
use App\Models\State;
use App\Models\User;

/**
 * Our own GST invoice for a subscription payment. The price includes GST, so
 * the tax is taken out of it: CGST and SGST for a customer in our state, IGST
 * for any other. Without BILLING_GSTIN there is a plain payment receipt instead.
 */
class PlanInvoice
{
    public static function ready(): bool
    {
        return (string) config('billing.gstin') !== '';
    }

    /** Whom the invoice is made out to: the business open now, or the first one. */
    public static function buyer(User $user): array
    {
        $own = $user->companies()->with('state')->orderBy('id')->get();
        $company = $own->firstWhere('id', $user->active_company_id) ?? $own->first();
        $gstin = strtoupper(trim((string) $company?->gstin));
        $state = $gstin !== '' ? State::firstWhere('gst_code', substr($gstin, 0, 2)) ?? $company->state : $company?->state;

        return [
            'name' => $company?->name ?: $user->name,
            'gstin' => $gstin ?: null,
            'address' => collect([$company?->address_line1, $company?->address_line2, $company?->city, $company?->postal_code])->filter()->implode(', ') ?: null,
            'state' => $state?->name,
            'state_code' => $state?->gst_code,
        ];
    }

    /** What to store on a payment when its invoice is issued. Call inside a transaction. */
    public static function issue(PlanPayment $payment, User $user): array
    {
        if (! self::ready() || $payment->invoice_number || (float) $payment->amount <= 0) {
            return [];
        }

        $gstin = strtoupper((string) config('billing.gstin'));
        $home = State::firstWhere('gst_code', substr($gstin, 0, 2));
        $buyer = $payment->billing['buyer'] ?? self::buyer($user);
        // No state on record: the place of supply is where we are.
        $buyer['state_code'] ??= $home?->gst_code ?? substr($gstin, 0, 2);
        $buyer['state'] ??= $home?->name;

        return [
            'invoice_number' => self::nextNumber('AI', 'invoice_number'),
            'invoice_date' => now()->toDateString(),
            'billing' => self::discountOn($payment) + [
                'buyer' => $buyer,
                'seller' => ['name' => config('billing.payee'), 'gstin' => $gstin, 'address' => config('billing.address'), 'state' => $home?->name, 'state_code' => substr($gstin, 0, 2)],
                'sac' => (string) config('billing.sac'),
                'tax' => self::tax((float) $payment->amount, $buyer['state_code'] !== substr($gstin, 0, 2)),
            ],
        ];
    }

    /**
     * The discount of the yearly plan, GST included. Section 15(3)
     * asks for it on the invoice. None for a payment made at the full price.
     *
     * @return array{discount?: float}
     */
    private static function discountOn(PlanPayment $payment): array
    {
        $off = PlanService::fullPrice($payment->months) - (float) $payment->amount;

        return $off > 0 && (float) $payment->amount === (float) PlanService::amount($payment->months) ? ['discount' => $off] : [];
    }

    /** The credit note for a refunded payment, where it had a GST invoice. Call inside a transaction. */
    public static function creditNoteNumber(PlanPayment $payment): ?string
    {
        return $payment->invoice_number ? self::nextNumber('AC', 'credit_note_number') : null;
    }

    /** "AI/26-27/00001": the numbers start again each financial year. */
    private static function nextNumber(string $prefix, string $column): string
    {
        [$from, $to] = Company::financialYearFor(now());
        $series = sprintf('%s/%02d-%02d/', $prefix, $from % 100, $to % 100);
        $last = PlanPayment::where($column, 'like', $series . '%')->lockForUpdate()->max($column);

        return $series . str_pad((string) ((int) substr((string) $last, strlen($series)) + 1), 5, '0', STR_PAD_LEFT);
    }

    /** Taxable value and tax always add up to the amount paid. */
    public static function tax(float $amount, bool $interstate): array
    {
        $rate = (float) config('billing.gst_rate');
        $part = fn (float $r) => round($amount * $r / (100 + $rate), 2);
        $igst = $interstate ? $part($rate) : 0.0;
        $half = $interstate ? 0.0 : $part($rate / 2);

        return ['rate' => $rate, 'taxable' => round($amount - $igst - 2 * $half, 2), 'igst' => $igst, 'cgst' => $half, 'sgst' => $half];
    }
}
