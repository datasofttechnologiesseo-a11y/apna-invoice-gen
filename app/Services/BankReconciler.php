<?php

namespace App\Services;

use App\Models\AdvanceRefund;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\CustomerAdvance;
use App\Models\Expense;
use App\Models\OtherReceipt;
use App\Models\Payment;
use App\Models\PurchasePayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Finds what a bank line is in the books.
 *
 *   money in  -> a receipt recorded against an invoice (Payment), a customer's
 *                advance, or other money received (interest, capital, a loan)
 *   money out -> a payment to a vendor (PurchasePayment), an advance paid
 *                back to a customer, or an expense paid from the bank (not
 *                cash, not one mirrored from a bill)
 *
 * A candidate has the same amount (to the paisa) and a date within a few
 * days of the bank date (cheques clear late, UPI posts next morning). The
 * closest date wins; a reference number found in the bank narration wins
 * outright. Anything already matched to another line is not offered again.
 */
class BankReconciler
{
    public const DAYS = 5;

    /**
     * What each matched line of a business is matched to ("type#id" => line
     * id), read once and kept up to date by match() and unmatch(), so a page
     * of fifty lines does not read every match fifty times.
     *
     * @var array<int, array<string, int>>
     */
    private array $taken = [];

    /** @return array<string, int> */
    public function taken(int $companyId): array
    {
        return $this->taken[$companyId] ??= BankStatementLine::where('company_id', $companyId)->where('status', 'matched')
            ->get(['id', 'matched_type', 'matched_id'])
            ->mapWithKeys(fn ($l) => [$l->matched_type . '#' . $l->matched_id => $l->id])->all();
    }

    /** @return Collection<int, array{model: Model, label: string, score: float}> */
    public function candidates(BankStatementLine $line): Collection
    {
        $company = Company::findOrFail($line->company_id);
        $amount = $line->amount();
        $from = $line->txn_date->copy()->subDays(self::DAYS)->toDateString();
        $to = $line->txn_date->copy()->addDays(self::DAYS)->toDateString();
        // Matched to another line (this line's own match is offered again).
        $taken = collect($this->taken($line->company_id))->reject(fn ($lineId) => $lineId === $line->id);

        $found = collect();
        if ($line->isCredit()) {
            // A receipt reaches the bank net of any TDS the customer kept back
            // (Payment::netReceived()); one without TDS, in full. A credit
            // equal to a TDS receipt's gross is some other money.
            // Money received in cash never passes through the bank: matching a
            // cash receipt to a bank credit marked the credit as explained while
            // its real receipt was never recorded.
            // Nor does a receipt that only sets off an advance.
            $payments = Payment::movedMoney()->where('company_id', $company->id)->whereBetween('received_at', [$from, $to])
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                ->whereRaw('ABS((amount - COALESCE(tds_amount, 0)) - ?) < 0.005', [round($amount, 2)])
                ->with('invoice.customer')->get();
            foreach ($payments as $p) {
                $found->push(['model' => $p, 'date' => $p->received_at, 'ref' => $p->reference_number, 'label' => self::label($p)]);
            }
            if (CustomerAdvances::available()) {
                $advances = CustomerAdvance::where('company_id', $company->id)->whereBetween('received_on', [$from, $to])
                    ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                    ->whereRaw('ABS(amount - ?) < 0.005', [round($amount, 2)])->with('customer')->get();
                foreach ($advances as $a) {
                    $found->push(['model' => $a, 'date' => $a->received_on, 'ref' => $a->reference_number, 'label' => self::label($a)]);
                }
            }
            if (OtherReceipt::available()) {
                $others = OtherReceipt::where('company_id', $company->id)->whereBetween('received_on', [$from, $to])
                    ->where('method', '!=', 'cash')->whereRaw('ABS(amount - ?) < 0.005', [round($amount, 2)])->get();
                foreach ($others as $o) {
                    $found->push(['model' => $o, 'date' => $o->received_on, 'ref' => $o->reference_number, 'label' => self::label($o)]);
                }
            }
        } else {
            // A refund paid to a customer (a negative receipt) leaves the bank.
            $refunds = Payment::where('company_id', $company->id)->whereBetween('received_at', [$from, $to])
                ->where('amount', '<', 0)
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                ->whereRaw('ABS(ABS(amount) - ?) < 0.005', [round($amount, 2)])
                ->with('invoice.customer')->get();
            foreach ($refunds as $p) {
                $found->push(['model' => $p, 'date' => $p->received_at, 'ref' => $p->reference_number, 'label' => self::label($p)]);
            }
            // So does an advance paid back.
            if (CustomerAdvances::refundsAvailable()) {
                $advanceRefunds = AdvanceRefund::where('company_id', $company->id)->whereBetween('refunded_on', [$from, $to])
                    ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                    ->whereRaw('ABS(amount - ?) < 0.005', [round($amount, 2)])->with('advance.customer')->get();
                foreach ($advanceRefunds as $r) {
                    $found->push(['model' => $r, 'date' => $r->refunded_on, 'ref' => $r->reference_number, 'label' => self::label($r)]);
                }
            }
            // A vendor paid in cash never passes through the bank.
            $vendorPayments = PurchasePayment::where('company_id', $company->id)->whereBetween('paid_on', [$from, $to])
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                ->whereRaw('ABS(amount - ?) < 0.005', [round($amount, 2)])->with('purchaseBill.vendor')->get();
            foreach ($vendorPayments as $p) {
                $found->push(['model' => $p, 'date' => $p->paid_on, 'ref' => $p->reference_number, 'label' => self::label($p)]);
            }
            // An expense paid from the bank. A cash memo's row holds taxable +
            // GST before the round-off, while the seller was paid the memo's
            // grand total, so the memo is matched on that.
            $expenses = Expense::where('expenses.company_id', $company->id)->whereNull('expenses.purchase_bill_id')
                ->where(fn ($q) => $q->whereNull('expenses.payment_method')->orWhere('expenses.payment_method', '!=', 'cash'))
                ->whereBetween('expenses.entry_date', [$from, $to])
                ->leftJoin('cash_memos', 'cash_memos.id', '=', 'expenses.cash_memo_id')
                ->whereRaw('ABS(COALESCE(cash_memos.grand_total, expenses.amount + expenses.gst_amount) - ?) < 0.005', [round($amount, 2)])
                ->select('expenses.*')->get();
            foreach ($expenses as $e) {
                $found->push(['model' => $e, 'date' => $e->entry_date, 'ref' => $e->reference_number, 'label' => self::label($e)]);
            }
        }

        $narration = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $line->description . (string) $line->reference));

        return $found
            ->reject(fn ($c) => $taken->has($c['model']->getMorphClass() . '#' . $c['model']->getKey()))
            ->map(function ($c) use ($line, $narration) {
                $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $c['ref']));
                $refHit = strlen($ref) >= 4 && str_contains($narration, $ref);
                $days = abs(Carbon::parse($c['date'])->diffInDays($line->txn_date));

                return ['model' => $c['model'], 'label' => $c['label'], 'score' => ($refHit ? 100 : 0) + (self::DAYS + 1 - $days)];
            })
            ->sortByDesc('score')->values();
    }

    /**
     * What a receipt, vendor payment or expense is, in the words the bank
     * screen uses: the kind, who it is with, which document, and its date,
     * amount (to the paisa, as matching is) and reference. Two payments to
     * the same vendor for the same bill differ by date or reference.
     *
     * @return array{kind: string, party: ?string, document: ?string, date: ?string, amount: float, ref: ?string, url: ?string}
     */
    public static function describe(?Model $model): ?array
    {
        return match (true) {
            $model instanceof Payment => [
                'kind' => ($model->isRefund() ? 'Refund ' : 'Receipt ') . $model->receipt_number,
                'party' => $model->invoice?->billedCustomer()?->name,
                'document' => $model->invoice ? 'Invoice ' . $model->invoice->displayNumber() : null,
                'date' => $model->received_at?->format('d M Y'),
                'amount' => (float) $model->amount,
                'ref' => $model->reference_number,
                'url' => $model->invoice ? route('invoices.show', $model->invoice) : null,
            ],
            $model instanceof PurchasePayment => [
                'kind' => 'Payment made',
                'party' => $model->purchaseBill?->vendor?->name,
                'document' => $model->purchaseBill ? 'Purchase invoice ' . $model->purchaseBill->bill_number : null,
                'date' => $model->paid_on?->format('d M Y'),
                'amount' => (float) $model->amount,
                'ref' => $model->reference_number,
                'url' => $model->purchaseBill ? route('purchases.show', $model->purchaseBill) : null,
            ],
            $model instanceof Expense => [
                'kind' => 'Expense',
                'party' => $model->vendor_name ?: null,
                'document' => $model->categoryLabel() . ($model->description ? ': ' . $model->description : ''),
                'date' => $model->entry_date?->format('d M Y'),
                // A cash memo's seller was paid its grand total, round-off included.
                'amount' => $model->cash_memo_id && $model->cashMemo
                    ? (float) $model->cashMemo->grand_total
                    : (float) $model->amount + (float) $model->gst_amount,
                'ref' => $model->reference_number,
                'url' => route('finance.expenses.edit', $model),
            ],
            $model instanceof CustomerAdvance => [
                'kind' => 'Advance ' . $model->voucher_number,
                'party' => $model->customer?->name,
                'document' => $model->description ?: null,
                'date' => $model->received_on?->format('d M Y'),
                'amount' => (float) $model->amount,
                'ref' => $model->reference_number,
                'url' => route('advances.show', $model),
            ],
            $model instanceof AdvanceRefund => [
                'kind' => 'Advance paid back ' . $model->voucher_number,
                'party' => $model->advance?->customer?->name,
                'document' => $model->advance ? 'Advance ' . $model->advance->voucher_number : null,
                'date' => $model->refunded_on?->format('d M Y'),
                'amount' => (float) $model->amount,
                'ref' => $model->reference_number,
                'url' => $model->advance ? route('advances.show', $model->advance) : null,
            ],
            $model instanceof OtherReceipt => [
                'kind' => $model->categoryLabel(),
                'party' => $model->party_name ?: null,
                'document' => $model->description,
                'date' => $model->received_on?->format('d M Y'),
                'amount' => (float) $model->amount,
                'ref' => $model->reference_number,
                'url' => route('finance.other-income.index', ['edit' => $model->id]),
            ],
            default => null,
        };
    }

    /** Every kind of entry a bank line can be matched to. */
    public static function kinds(): array
    {
        return array_merge([Payment::class, PurchasePayment::class, Expense::class],
            CustomerAdvances::available() ? [CustomerAdvance::class] : [],
            CustomerAdvances::refundsAvailable() ? [AdvanceRefund::class] : [], OtherReceipt::available() ? [OtherReceipt::class] : []);
    }

    /** One line for the "match to" list: kind, party, document, date, amount, reference. */
    public static function label(Model $model): string
    {
        $d = self::describe($model);

        return collect([$d['kind'], $d['party'], $d['document'], $d['date'], '₹' . inr($d['amount']), $d['ref'] ? 'Ref ' . $d['ref'] : null])
            ->filter()->implode(' · ');
    }

    public function match(BankStatementLine $line, Model $model): void
    {
        $line->update([
            'status' => 'matched', 'matched_type' => $model->getMorphClass(), 'matched_id' => $model->getKey(), 'matched_at' => now(),
        ]);
        unset($this->taken[$line->company_id]);
    }

    /**
     * A line matched to a receipt, payment or expense that has since been
     * deleted goes back to "to review" (and can be matched again).
     */
    public function releaseOrphans(Company $company): int
    {
        unset($this->taken[$company->id]);

        return BankStatementLine::where('company_id', $company->id)->where('status', 'matched')
            ->whereDoesntHaveMorph('matched', self::kinds())
            ->update(['status' => 'unmatched', 'matched_type' => null, 'matched_id' => null, 'matched_at' => null]);
    }

    public function unmatch(BankStatementLine $line): void
    {
        unset($this->taken[$line->company_id]);
        $line->update(['status' => 'unmatched', 'matched_type' => null, 'matched_id' => null, 'matched_at' => null]);
    }

    /**
     * Match every unmatched line that has exactly one candidate, or one that
     * is clearly ahead (its reference number is in the narration), unless
     * another bank line fits that entry as well or better.
     */
    public function autoMatch(Company $company, ?int $statementId = null): int
    {
        $this->releaseOrphans($company);
        $count = 0;
        $lines = BankStatementLine::where('company_id', $company->id)->where('status', 'unmatched')
            ->when($statementId, fn ($q) => $q->where('bank_statement_id', $statementId))
            ->orderBy('txn_date')->get();
        $amounts = $this->amountsInBooks($company, $lines);
        $lines = $lines->filter(fn ($l) => isset($amounts[($l->isCredit() ? 'in' : 'out') . self::paise($l->amount())]));
        // A line may have to wait until a better one has taken its own entry.
        do {
            $before = $count;
            foreach ($lines as $i => $line) {
                $c = $this->candidates($line);
                if (($c->count() === 1 || ($c->count() > 1 && $c[0]['score'] >= 100 && $c[1]['score'] < 100))
                    && ! $this->fitsAnotherLine($line, $c[0])) {
                    $this->match($line, $c[0]['model']);
                    $count++;
                    unset($lines[$i]);
                }
            }
        } while ($count > $before && $lines->isNotEmpty());

        return $count;
    }

    private static function paise(mixed $amount): string
    {
        return (string) (int) round((float) $amount * 100);
    }

    /**
     * Every amount in the books around the dates of these lines, so a long
     * statement searches the books only for lines that can have a match.
     * The same entries as candidates(); it still decides which one fits.
     *
     * @param Collection<int, BankStatementLine> $lines
     * @return array<string, true>
     */
    private function amountsInBooks(Company $company, Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return [];
        }
        $range = [
            $lines->min('txn_date')->copy()->subDays(self::DAYS)->toDateString(),
            $lines->max('txn_date')->copy()->addDays(self::DAYS)->endOfDay()->toDateTimeString(),
        ];
        $found = [];
        foreach (Payment::where('company_id', $company->id)->whereBetween('received_at', $range)->toBase()->get(['amount', 'tds_amount']) as $p) {
            $found['in' . self::paise((float) $p->amount - (float) $p->tds_amount)] = true;
            if ((float) $p->amount < 0) {
                $found['out' . self::paise(-(float) $p->amount)] = true;
            }
        }
        if (CustomerAdvances::available()) {
            foreach (CustomerAdvance::where('company_id', $company->id)->whereBetween('received_on', $range)->toBase()->pluck('amount') as $a) {
                $found['in' . self::paise($a)] = true;
            }
        }
        if (CustomerAdvances::refundsAvailable()) {
            foreach (AdvanceRefund::where('company_id', $company->id)->whereBetween('refunded_on', $range)->toBase()->pluck('amount') as $a) {
                $found['out' . self::paise($a)] = true;
            }
        }
        if (OtherReceipt::available()) {
            foreach (OtherReceipt::where('company_id', $company->id)->whereBetween('received_on', $range)->toBase()->pluck('amount') as $a) {
                $found['in' . self::paise($a)] = true;
            }
        }
        foreach (PurchasePayment::where('company_id', $company->id)->whereBetween('paid_on', $range)->toBase()->pluck('amount') as $a) {
            $found['out' . self::paise($a)] = true;
        }
        $expenses = Expense::where('expenses.company_id', $company->id)->whereNull('expenses.purchase_bill_id')
            ->whereBetween('expenses.entry_date', $range)->leftJoin('cash_memos', 'cash_memos.id', '=', 'expenses.cash_memo_id')
            ->toBase()->selectRaw('COALESCE(cash_memos.grand_total, expenses.amount + expenses.gst_amount) as total')->pluck('total');
        foreach ($expenses as $a) {
            $found['out' . self::paise($a)] = true;
        }

        return $found;
    }

    /**
     * Two payments of ₹1,000 two days apart and one expense: it belongs to the
     * line of its own date, not to whichever comes first in the statement.
     * Equally near on two different dates, the user decides.
     *
     * @param array{model: Model, label: string, score: float} $entry
     */
    private function fitsAnotherLine(BankStatementLine $line, array $entry): bool
    {
        $side = $line->isCredit() ? 'credit' : 'debit';
        $others = BankStatementLine::where('company_id', $line->company_id)->where('status', 'unmatched')->where('id', '!=', $line->id)
            ->whereRaw("ABS({$side} - ?) < 0.005", [round($line->amount(), 2)])
            ->whereDate('txn_date', '>=', $line->txn_date->copy()->subDays(2 * self::DAYS))
            ->whereDate('txn_date', '<=', $line->txn_date->copy()->addDays(2 * self::DAYS))
            ->limit(50)->get();
        foreach ($others as $other) {
            $same = $this->candidates($other)->first(fn ($c) => $c['model']->is($entry['model']));
            if ($same && ($same['score'] > $entry['score'] || ($same['score'] == $entry['score'] && ! $other->txn_date->isSameDay($line->txn_date)))) {
                return true;
            }
        }

        return false;
    }
}
