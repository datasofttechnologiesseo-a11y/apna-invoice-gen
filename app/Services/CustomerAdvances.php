<?php

namespace App\Services;

use App\Models\AdvanceAdjustment;
use App\Models\AdvanceRefund;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\GstReturnFiling;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Advances received before an invoice: the receipt voucher (Rule 50), the
 * later adjustment against an invoice, and what GSTR-1 Table 11 reports.
 *
 * Law applied:
 *  - Services: GST is due when the advance is received (time of supply,
 *    s.13(2)(b) CGST Act). The amount received includes the tax.
 *  - Goods: no GST on advances (Notification 66/2017-CT of 15 Nov 2017), so
 *    the voucher shows no tax and nothing goes to Table 11.
 *  - Rule 50 provisos: where the rate is not known, tax at 18%; where it is
 *    not known whether the supply is inter-state, treat it as inter-state.
 *  - Table 11A: advances received in the period for which no invoice was
 *    issued in the same period (so an advance adjusted in its own period is
 *    reported net of that). Table 11B: in the period of adjustment, the tax
 *    on advances reported in an earlier 11A, so it is not paid twice.
 */
class CustomerAdvances
{
    private static ?bool $available = null;

    /** The tables exist (false until the migration has run). */
    public static function available(): bool
    {
        return self::$available ??= Schema::hasTable('customer_advances') && Schema::hasTable('advance_adjustments');
    }

    private static ?bool $refundsAvailable = null;

    /** The refund table exists (false until its migration has run). */
    public static function refundsAvailable(): bool
    {
        return self::$refundsAvailable ??= self::available() && Schema::hasTable('advance_refunds');
    }

    /** Validation for a refund of part or all of an advance. */
    public function refundRules(): array
    {
        return [
            'refunded_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:' . implode(',', array_keys(config('payment_methods.methods')))],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * Pay back part or all of an advance when no invoice follows, with a
     * refund voucher (Rule 51). For services the tax on the part refunded
     * comes off GSTR-1 Table 11: netted in 11A when refunded in the month the
     * advance came in, else in 11B of the month of the refund, the same way
     * Tally and the portal treat a refund voucher.
     *
     * @throws ValidationException
     */
    public function refund(CustomerAdvance $advance, array $data): AdvanceRefund
    {
        $company = $advance->company;
        $on = Carbon::parse($data['refunded_on']);
        if ($on->lt($advance->received_on)) {
            throw ValidationException::withMessages(['refunded_on' => 'A refund cannot be dated before the advance came in (' . $advance->received_on->format('d M Y') . ').']);
        }
        if ($company->isBooksLockedOn($on)) {
            throw ValidationException::withMessages(['refunded_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the refund after that."]);
        }
        if ($advance->isServices() && ($problem = $this->filedProblem($company, $on))) {
            throw ValidationException::withMessages(['refunded_on' => $problem . ' Date the refund in an open month.']);
        }

        $refund = DB::transaction(function () use ($company, $advance, $data, $on) {
            $locked = $company->newQuery()->lockForUpdate()->findOrFail($company->id);
            $advance->refresh();
            $left = $advance->remaining();
            $amount = round((float) $data['amount'], 2);
            if ($amount > $left + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Only ₹' . inr($left) . ' of this advance is left to refund.']);
            }
            // Tax share in proportion; the refund that empties the advance
            // takes what is left, so all the parts add back to the voucher.
            $last = abs($left - $amount) < 0.005;
            $used = $advance->adjustments()->get()->concat($advance->refunds()->get());
            $share = function (string $head) use ($advance, $amount, $last, $used) {
                $total = (float) $advance->{$head};

                return $last ? round($total - (float) $used->sum($head), 2) : round($total * $amount / (float) $advance->amount, 2);
            };
            $igst = $share('igst');
            $cgst = $share('cgst');
            $sgst = $share('sgst');

            return AdvanceRefund::create([
                'company_id' => $company->id,
                'customer_advance_id' => $advance->id,
                'voucher_number' => $this->nextRefundNumber($locked, $on),
                'refunded_on' => $on->toDateString(),
                'amount' => $amount,
                'method' => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'taxable_value' => round($amount - $igst - $cgst - $sgst, 2),
                'igst' => $igst,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'reason' => $data['reason'] ?? null,
            ]);
        });

        AuditLog::record('advance.refunded',
            "Advance {$advance->voucher_number} · ₹" . inr($refund->amount) . " refunded · voucher {$refund->voucher_number}",
            $advance->customer, ['customer_advance_id' => $advance->id, 'amount' => (float) $refund->amount]);

        return $refund;
    }

    /** Why a refund cannot be removed, or null. */
    public function refundDeleteProblem(AdvanceRefund $refund): ?string
    {
        $company = $refund->advance->company;
        if ($company->isBooksLockedOn($refund->refunded_on)) {
            return "Books are locked up to {$company->books_locked_until->format('d M Y')}.";
        }
        if ($refund->advance->isServices() && ($problem = $this->filedProblem($company, $refund->refunded_on))) {
            return $problem . ' The refund is in it.';
        }

        return null;
    }

    /** RFV/26-27/0001: the refund voucher series of the financial year. */
    public function nextRefundNumber(Company $company, Carbon $date): string
    {
        $fy = $date->month >= 4 ? $date->year : $date->year - 1;
        $prefix = 'RFV/' . substr((string) $fy, -2) . '-' . substr((string) ($fy + 1), -2) . '/';
        $last = AdvanceRefund::where('company_id', $company->id)
            ->where('voucher_number', 'like', $prefix . '%')
            ->pluck('voucher_number')
            ->map(fn ($n) => (int) substr((string) $n, strlen($prefix)))
            ->max() ?? 0;

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Validation rules for a new advance. */
    public function rules(Company $company): array
    {
        return [
            'customer_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('customers', 'id')->where('company_id', $company->id)],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999'],
            'method' => ['required', 'string', 'in:' . implode(',', array_keys(config('payment_methods.methods')))],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'supply_kind' => ['required', 'in:services,goods'],
            'description' => ['nullable', 'string', 'max:150'],
            'gst_rate' => ['required_if:supply_kind,services', 'nullable', 'numeric', 'in:' . implode(',', config('gst.allowed_values'))],
            'place_of_supply_state_id' => ['nullable', 'integer', 'exists:states,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Record an advance and give it the next receipt voucher number.
     *
     * @throws ValidationException
     */
    public function record(Company $company, User $user, array $data): CustomerAdvance
    {
        if ($company->isBooksLockedOn($data['received_on'])) {
            throw ValidationException::withMessages(['received_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the advance after that."]);
        }
        // A services advance goes into GSTR-1 Table 11A of its month.
        if (($data['supply_kind'] ?? 'services') !== 'goods'
            && ($problem = $this->filedProblem($company, Carbon::parse($data['received_on'])))) {
            throw ValidationException::withMessages(['received_on' => $problem . ' Date the advance in an open month.']);
        }

        $customer = $company->customers()->findOrFail($data['customer_id']);
        $services = ($data['supply_kind'] ?? 'services') !== 'goods';
        $pos = (int) ($data['place_of_supply_state_id'] ?? 0) ?: $customer->state_id;
        // Rule 50: when it is not known whether the supply is inter-state, it
        // is treated as inter-state. Without your state or the place of
        // supply that is the case.
        $interstate = ! $company->state_id || ! $pos || (int) $company->state_id !== (int) $pos;
        $rate = $services ? (float) ($data['gst_rate'] ?? 18) : 0.0;
        // A composition dealer collects no tax (s.10(4)).
        $tax = CustomerAdvance::taxOn((float) $data['amount'], $company->composition_dealer ? 0.0 : $rate, $interstate, $services);

        $advance = DB::transaction(function () use ($company, $user, $data, $customer, $services, $pos, $interstate, $rate, $tax) {
            $locked = $company->newQuery()->lockForUpdate()->find($company->id);

            return CustomerAdvance::create([
                'user_id' => $user->id,
                'company_id' => $locked->id,
                'customer_id' => $customer->id,
                'voucher_number' => $this->nextVoucherNumber($locked, Carbon::parse($data['received_on'])),
                'received_on' => $data['received_on'],
                'amount' => round((float) $data['amount'], 2),
                'method' => $data['method'],
                'reference_number' => trim((string) ($data['reference_number'] ?? '')) ?: null,
                'supply_kind' => $services ? 'services' : 'goods',
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'gst_rate' => $rate,
                'place_of_supply_state_id' => $pos ?: null,
                'is_interstate' => $interstate,
                ...$tax,
                'notes' => $data['notes'] ?? null,
            ]);
        });

        AuditLog::record('advance.recorded',
            "Advance {$advance->voucher_number} · ₹" . inr($advance->amount) . " · {$customer->name}", $advance);

        return $advance;
    }

    /**
     * Rule 50(1)(b): a serial number of up to 16 characters, unique in the
     * financial year: RV/26-27/0001.
     */
    public function nextVoucherNumber(Company $company, Carbon $date): string
    {
        $fy = $date->month >= 4 ? $date->year : $date->year - 1;
        $prefix = 'RV/' . substr((string) $fy, -2) . '-' . substr((string) ($fy + 1), -2) . '/';
        $last = CustomerAdvance::where('company_id', $company->id)
            ->where('voucher_number', 'like', $prefix . '%')
            ->pluck('voucher_number')
            ->map(fn ($n) => (int) substr((string) $n, strlen($prefix)))
            ->max() ?? 0;

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Unadjusted advances of a customer, oldest first. */
    public function openFor(Customer $customer): Collection
    {
        if (! self::available()) {
            return collect();
        }

        return CustomerAdvance::where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->with('adjustments')
            ->orderBy('received_on')->orderBy('id')
            ->get()
            ->filter(fn ($a) => $a->remaining() > 0.004)
            ->values();
    }

    /** Unadjusted advance per customer id, for receivables. */
    public function openByCustomer(Company $company): Collection
    {
        if (! self::available()) {
            return collect();
        }

        return CustomerAdvance::where('company_id', $company->id)
            ->with(['adjustments', 'customer'])
            ->get()
            ->filter(fn ($a) => $a->remaining() > 0.004)
            ->groupBy('customer_id')
            ->map(fn ($group) => [
                'customer' => $group->first()->customer,
                'count' => $group->count(),
                'remaining' => round($group->sum(fn ($a) => $a->remaining()), 2),
            ]);
    }

    /**
     * Set part of an advance against an issued invoice of the same customer.
     * A receipt is booked on the invoice for the amount (so its paid amount
     * and balance follow, as for any payment) and the share of the advance's
     * tax is kept for GSTR-1 Table 11B of the month of adjustment.
     *
     * @throws ValidationException
     */
    public function adjust(Invoice $invoice, CustomerAdvance $advance, float $amount): AdvanceAdjustment
    {
        $company = $invoice->company;
        $today = $this->adjustmentDate($invoice, $advance);
        if ($company->isBooksLockedOn($today)) {
            throw ValidationException::withMessages(['amount' => "Books are locked up to {$company->books_locked_until->format('d M Y')}."]);
        }
        if ($problem = $this->filedProblem($company, Carbon::parse($today))) {
            throw ValidationException::withMessages(['amount' => $problem]);
        }

        $adjustment = DB::transaction(function () use ($invoice, $advance, $amount, $today) {
            $company = $invoice->company()->lockForUpdate()->first();
            $invoice->refresh();
            $advance->refresh();

            if ($invoice->isDraft() || $invoice->isCancelled()) {
                throw ValidationException::withMessages(['amount' => 'Only an issued invoice can take an advance.']);
            }
            if ((int) $advance->customer_id !== (int) $invoice->customer_id || (int) $advance->company_id !== (int) $invoice->company_id) {
                throw ValidationException::withMessages(['customer_advance_id' => 'This advance is from another customer.']);
            }
            $owed = round((float) $invoice->grand_total - (float) $invoice->payments()->sum('amount') - (float) $invoice->credited_amount, 2);
            $left = $advance->remaining();
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $left + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Only ₹' . inr($left) . ' of this advance is left to adjust.']);
            }
            if ($amount > $owed + 0.001) {
                throw ValidationException::withMessages(['amount' => $owed > 0
                    ? 'Only ₹' . inr($owed) . ' is owed on this invoice.'
                    : 'Nothing is owed on this invoice.']);
            }

            // The tax share in proportion; the last adjustment takes what is
            // left, so the parts add back to the voucher exactly.
            $last = abs($left - $amount) < 0.005;
            // Parts already refunded took their share of the tax too.
            $done = $advance->adjustments()->get()->concat(self::refundsAvailable() ? $advance->refunds()->get() : []);
            $share = function (string $head) use ($advance, $amount, $last, $done) {
                $total = (float) $advance->{$head};
                if ($last) {
                    return round($total - (float) $done->sum($head), 2);
                }

                return round($total * $amount / (float) $advance->amount, 2);
            };
            $igst = $share('igst');
            $cgst = $share('cgst');
            $sgst = $share('sgst');

            // One after the highest number in use: with an earlier adjustment
            // reversed, a count of those left gave a number already taken.
            $prefix = $advance->voucher_number . '-A';
            $n = 1 + (int) Payment::where('company_id', $company->id)->where('receipt_number', 'like', $prefix . '%')
                ->pluck('receipt_number')->map(fn ($r) => (int) substr((string) $r, strlen($prefix)))->max();
            $payment = Payment::create([
                'user_id' => $invoice->user_id,
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'receipt_number' => $prefix . $n,
                'received_at' => $today,
                'amount' => $amount,
                'tds_amount' => 0,
                'method' => $advance->method,
                'reference_number' => null,
                'notes' => 'Adjusted from advance ' . $advance->voucher_number . ' received on ' . $advance->received_on->format('d M Y'),
            ]);

            $adjustment = AdvanceAdjustment::create([
                'company_id' => $company->id,
                'customer_advance_id' => $advance->id,
                'invoice_id' => $invoice->id,
                'payment_id' => $payment->id,
                'adjusted_on' => $today,
                'amount' => $amount,
                'taxable_value' => round($amount - $igst - $cgst - $sgst, 2),
                'igst' => $igst,
                'cgst' => $cgst,
                'sgst' => $sgst,
            ]);

            app(PaymentBook::class)->recompute($invoice);

            return $adjustment;
        });

        AuditLog::record('advance.adjusted',
            "Advance {$advance->voucher_number} · ₹" . inr($adjustment->amount) . " adjusted against invoice {$invoice->invoice_number}",
            $invoice, ['customer_advance_id' => $advance->id, 'amount' => (float) $adjustment->amount]);

        return $adjustment;
    }

    /**
     * The date an adjustment is booked on. GSTR-1 Table 11B reports the
     * advance's tax as adjusted in the period of the invoice that settles it,
     * so the adjustment takes the later of the invoice date and the date the
     * advance came in (as Zoho Books dates an applied advance). When that
     * date's books are locked or its GSTR-1 is already filed, it moves to
     * today, the first period still open.
     */
    public function adjustmentDate(Invoice $invoice, CustomerAdvance $advance): string
    {
        $today = Invoice::todayInIndia();
        $on = max($invoice->invoice_date->toDateString(), $advance->received_on->toDateString());
        if ($on > $today) {
            return $today;
        }
        $company = $invoice->company;
        if ($company->isBooksLockedOn($on) || $this->filedProblem($company, Carbon::parse($on))) {
            return $today;
        }

        return $on;
    }

    /** Why an unadjusted advance cannot be deleted, or null. */
    public function deleteProblem(CustomerAdvance $advance): ?string
    {
        if ($advance->adjustments()->exists()) {
            return 'This advance is adjusted against an invoice. Reverse that receipt on the invoice first.';
        }
        if (self::refundsAvailable() && $advance->refunds()->exists()) {
            return 'Part of this advance was refunded. Remove the refund first.';
        }
        $company = $advance->company;
        if ($company->isBooksLockedOn($advance->received_on)) {
            return "Books are locked up to {$company->books_locked_until->format('d M Y')}.";
        }
        if ($advance->isServices() && ($problem = $this->filedProblem($company, $advance->received_on))) {
            return $problem . ' It reported this advance, so the voucher stays.';
        }

        return null;
    }

    /**
     * GSTR-1 Table 11A (advances received, tax on them) and 11B (advances
     * adjusted, tax taken back) for a period, grouped by place of supply and
     * rate as the portal takes them; and their net for GSTR-3B 3.1(a).
     */
    public function gstr1Tables(Company $company, Carbon $from, Carbon $to): array
    {
        $empty = ['at' => [], 'atadj' => [], 'summary' => ['adv_taxable' => 0.0, 'adv_igst' => 0.0, 'adv_cgst' => 0.0, 'adv_sgst' => 0.0]];
        if (! self::available()) {
            return $empty;
        }
        $fromDay = $from->toDateString();
        $toDay = $to->toDateString();

        $received = CustomerAdvance::where('company_id', $company->id)
            ->where('supply_kind', 'services')
            ->whereBetween('received_on', [$fromDay, $toDay . ' 23:59:59'])
            ->with(array_merge(['adjustments', 'placeOfSupply'], self::refundsAvailable() ? ['refunds'] : []))
            ->get();
        $at = [];
        foreach ($received as $adv) {
            // Adjusted (or refunded) in the same period: the invoice carries
            // the tax, or none is due, so only the rest is reported.
            $same = $adv->adjustments->filter(fn ($j) => $j->adjusted_on->toDateString() >= $fromDay && $j->adjusted_on->toDateString() <= $toDay);
            if (self::refundsAvailable()) {
                $same = $same->concat($adv->refunds->filter(fn ($r) => $r->refunded_on->toDateString() >= $fromDay && $r->refunded_on->toDateString() <= $toDay));
            }
            $this->addRow($at, $adv, [
                'taxable' => (float) $adv->taxable_value - (float) $same->sum('taxable_value'),
                'igst' => (float) $adv->igst - (float) $same->sum('igst'),
                'cgst' => (float) $adv->cgst - (float) $same->sum('cgst'),
                'sgst' => (float) $adv->sgst - (float) $same->sum('sgst'),
            ]);
        }

        $adjusted = AdvanceAdjustment::where('company_id', $company->id)
            ->whereBetween('adjusted_on', [$fromDay, $toDay . ' 23:59:59'])
            ->whereHas('advance', fn ($q) => $q->where('supply_kind', 'services')->whereDate('received_on', '<', $fromDay))
            ->with('advance.placeOfSupply')
            ->get();
        if (self::refundsAvailable()) {
            $adjusted = $adjusted->concat(AdvanceRefund::where('company_id', $company->id)
                ->whereBetween('refunded_on', [$fromDay, $toDay . ' 23:59:59'])
                ->whereHas('advance', fn ($q) => $q->where('supply_kind', 'services')->whereDate('received_on', '<', $fromDay))
                ->with('advance.placeOfSupply')
                ->get());
        }
        $atadj = [];
        foreach ($adjusted as $j) {
            $this->addRow($atadj, $j->advance, [
                'taxable' => (float) $j->taxable_value, 'igst' => (float) $j->igst,
                'cgst' => (float) $j->cgst, 'sgst' => (float) $j->sgst,
            ]);
        }

        $finish = fn (array $rows) => array_values(array_filter(
            array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r), $rows),
            fn ($r) => abs($r['taxable']) >= 0.005 || abs($r['igst'] + $r['cgst'] + $r['sgst']) >= 0.005,
        ));
        $at = $finish($at);
        $atadj = $finish($atadj);
        $net = fn (string $k) => round(array_sum(array_column($at, $k)) - array_sum(array_column($atadj, $k)), 2);

        return ['at' => $at, 'atadj' => $atadj, 'summary' => [
            'adv_taxable' => $net('taxable'), 'adv_igst' => $net('igst'), 'adv_cgst' => $net('cgst'), 'adv_sgst' => $net('sgst'),
        ]];
    }

    /**
     * Tax on services advances up to the day before $before, one entry per
     * movement: received adds it, adjusted or refunded takes it back. Summed
     * over a period this is the 11A less 11B of gstr1Tables().
     *
     * @return list<array{0: Carbon, 1: \Illuminate\Database\Eloquent\Model, 2: int}>
     */
    public function taxMovements(Company $company, Carbon $before): array
    {
        if (! self::available()) {
            return [];
        }
        $out = [];
        CustomerAdvance::where('company_id', $company->id)->where('supply_kind', 'services')
            ->whereDate('received_on', '<', $before->toDateString())
            ->with(array_merge(['adjustments'], self::refundsAvailable() ? ['refunds'] : []))
            ->get()
            ->each(function ($adv) use (&$out, $before) {
                $out[] = [$adv->received_on, $adv, 1];
                foreach ($adv->adjustments as $j) {
                    $out[] = [$j->adjusted_on, $j, -1];
                }
                foreach (self::refundsAvailable() ? $adv->refunds : [] as $r) {
                    $out[] = [$r->refunded_on, $r, -1];
                }
            });

        return array_values(array_filter($out, fn ($m) => $m[0]->lt($before)));
    }

    /**
     * Why a document dated $date can no longer go into the GSTR-1 of its
     * month (that return is marked filed), or null.
     */
    public function filedProblem(Company $company, Carbon $date): ?string
    {
        $month = $date->copy()->startOfMonth();
        $filed = GstReturnFiling::where('company_id', $company->id)->whereIn('return_type', ['gstr1', 'iff'])
            ->whereDate('period_start', '<=', $month->toDateString())->get()
            ->first(fn ($f) => ($f->quarterly && $f->return_type === 'gstr1'
                ? $f->period_start->copy()->addMonthsNoOverflow(2)->endOfMonth()
                : $f->period_start->copy()->endOfMonth())->gte($month));

        return $filed ? 'GSTR-1 for ' . $month->format('F Y') . ' is marked filed.' : null;
    }

    private function addRow(array &$rows, CustomerAdvance $adv, array $g): void
    {
        $state = $adv->placeOfSupply;
        $pos = $state ? $state->gst_code . '-' . $state->name : '';
        $rate = (float) $adv->gst_rate;
        $key = $pos . '|' . $rate;
        $rows[$key] ??= ['key' => $key, 'pos' => $pos, 'sply_ty' => $adv->is_interstate ? 'INTER' : 'INTRA', 'rate' => $rate,
            'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'cess' => 0.0];
        foreach (['taxable', 'igst', 'cgst', 'sgst'] as $k) {
            $rows[$key][$k] += $g[$k];
        }
    }
}
