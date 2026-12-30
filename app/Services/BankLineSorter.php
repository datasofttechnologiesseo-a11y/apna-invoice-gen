<?php

namespace App\Services;

use App\Http\Controllers\OtherReceiptController;
use App\Models\AuditLog;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Expense;
use App\Models\OtherReceipt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sorts the bank lines that are not in the books into expenses and other
 * income, for the user to check and record together.
 *
 * What a line is comes from what the user chose for the same party before,
 * else from the narration's own words (config/bank_wording.php). Nothing is
 * kept separately for this: the earlier choices are the bank lines already
 * matched or ignored, so a category corrected on an expense is learned too.
 *
 * Left out, because recording them here could enter money twice: a line with
 * a possible entry in the books or an open bill it may pay.
 */
class BankLineSorter
{
    /** Lines on one screen, and how many are looked at to fill it. */
    public const SHOWN = 60;

    private const LOOKED_AT = 200;

    /** Words of a narration that do not name anybody. */
    private const NOISE = ['UPI', 'NEFT', 'RTGS', 'IMPS', 'ACH', 'ECS', 'NACH', 'POS', 'CHQ', 'CHEQUE', 'CLG', 'CLEARING', 'INWARD', 'OUTWARD', 'BIL', 'BILL', 'BILLPAY', 'INB', 'MOB', 'MMT', 'IB', 'NET', 'BANKING',
        'TRANSFER', 'TRF', 'TFR', 'PAYMENT', 'PAY', 'PAID', 'PMT', 'FROM', 'TO', 'BY', 'FOR', 'THE', 'AND', 'OF', 'REF', 'NO', 'TXN', 'UTR', 'DEBIT', 'CREDIT', 'DR', 'CR', 'BANK', 'ONLINE', 'PHONEPE', 'PAYTM', 'GPAY', 'BHIM', 'OK', 'COLLECT',
        'INCL', 'INCLUDING', 'GST', 'CGST', 'SGST', 'IGST', 'CHARGE', 'CHARGES', 'CHRG', 'CHRGS', 'CHG', 'CHGS', 'FEE', 'FEES', 'SMS', 'ALERT', 'ALERTS', 'ANNUAL', 'QUARTERLY', 'MONTHLY', 'CARD', 'LOCKER', 'MIN', 'BAL', 'BALANCE', 'MAINTENANCE', 'NON',
        'INT', 'INTEREST', 'PD', 'COLL', 'COLLECTED', 'SAVINGS', 'SAVING', 'CURRENT', 'ACCOUNT', 'AC', 'SB', 'CA', 'OD', 'CC', 'ON', 'QTR', 'QUARTER', 'HALF', 'YEAR', 'MONTH',
        'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];

    public function __construct(private readonly BankReconciler $reconciler, private readonly BankSettlement $settlement)
    {
    }

    /**
     * The lines to check, those with a sure answer first.
     *
     * @return array{rows: Collection<int, array>, more: int, elsewhere: int, locked: int}
     */
    public function review(Company $company, string $account = ''): array
    {
        $open = BankStatementLine::where('company_id', $company->id)->where('status', 'unmatched')
            ->when($account !== '', fn ($q) => $q->whereHas('statement', fn ($s) => $s->where('account_name', $account)))
            ->orderBy('txn_date')->orderBy('id')->get();
        [$locked, $open] = $open->partition(fn ($l) => $company->isBooksLockedOn($l->txn_date));

        $learned = $this->learned($company);
        $people = ['in' => $company->customers()->get(['id', 'name']), 'out' => $company->vendors()->get(['id', 'name'])];
        $sorted = $open->map(fn ($l) => ['line' => $l] + $this->suggest($l, $learned, $people))
            ->sortBy(fn ($r) => $r['tick'] ? 0 : ($r['as'] ? 1 : 2))->values();

        $rows = collect();
        $elsewhere = $looked = 0;
        foreach ($sorted as $r) {
            if ($rows->count() >= self::SHOWN || $looked >= self::LOOKED_AT) {
                break;
            }
            $looked++;
            if ($this->belongsElsewhere($r['line'])) {
                $elsewhere++;

                continue;
            }
            if ($entered = $this->settlement->alreadyEntered($r['line'])) {
                $r = ['tick' => false, 'note' => $entered] + $r;
            }
            $rows->push($r);
        }

        return ['rows' => $rows, 'more' => $sorted->count() - $looked, 'elsewhere' => $elsewhere, 'locked' => $locked->count()];
    }

    /**
     * What one line most likely is.
     *
     * @return array{as: ?string, tick: bool, note: ?string, learned: bool}
     */
    private function suggest(BankStatementLine $line, array $learned, array $people): array
    {
        $side = $line->isCredit() ? 'in' : 'out';
        $party = self::party((string) $line->description);
        if ($known = $party ? ($learned[$side][$party] ?? null) : null) {
            // One short name ("ROHAN") can be two people, and a party paid for
            // different things is the user's to decide.
            return ['as' => $known['as'], 'tick' => $known['steady'] && strlen($party) >= 7, 'note' => 'As you recorded it last time.', 'learned' => true];
        }
        if ($person = $this->settlement->customerNamed($line, $people[$side])) {
            return ['as' => null, 'tick' => false, 'learned' => false, 'note' => $side === 'in'
                ? "Looks like money from your customer {$person->name}. Link it to an invoice or record an advance on Bank reconciliation."
                : "Looks like a payment to your vendor {$person->name}. If it is for a purchase, enter the purchase invoice instead."];
        }
        $text = strtoupper($line->description . ' ' . $line->reference);
        foreach (config("bank_wording.{$side}", []) as $rule) {
            if (preg_match($rule['words'], $text)) {
                return ['as' => $rule['as'], 'tick' => ($rule['sure'] ?? false) && ! (($rule['unnamed'] ?? false) && $party !== null),
                    'note' => $rule['note'] ?? null, 'learned' => false];
            }
        }

        return ['as' => null, 'tick' => false, 'note' => null, 'learned' => false];
    }

    /**
     * What the user chose for each party before, the latest first.
     *
     * @return array{in: array<string, array{as: string, steady: bool}>, out: array<string, array{as: string, steady: bool}>}
     */
    private function learned(Company $company): array
    {
        $types = [(new Expense)->getMorphClass(), (new OtherReceipt)->getMorphClass()];
        $lines = BankStatementLine::where('company_id', $company->id)
            ->where(fn ($q) => $q->where('status', 'ignored')->orWhere(fn ($m) => $m->where('status', 'matched')->whereIn('matched_type', $types)))
            ->orderByDesc('txn_date')->orderByDesc('id')->limit(3000)->get(['id', 'description', 'credit', 'debit', 'status', 'matched_type', 'matched_id']);
        $category = [
            $types[0] => Expense::whereIn('id', $lines->where('matched_type', $types[0])->pluck('matched_id'))->pluck('category', 'id'),
            $types[1] => OtherReceipt::available() ? OtherReceipt::whereIn('id', $lines->where('matched_type', $types[1])->pluck('matched_id'))->pluck('category', 'id') : collect(),
        ];

        $found = ['in' => [], 'out' => []];
        foreach ($lines as $l) {
            $as = $l->status === 'ignored' ? 'ignore' : ($category[$l->matched_type][$l->matched_id] ?? null);
            $side = $l->isCredit() ? 'in' : 'out';
            $party = self::party((string) $l->description);
            if (! $as || ! $party || ! $this->allowed($side, $as)) {
                continue;
            }
            if (! isset($found[$side][$party])) {
                $found[$side][$party] = ['as' => $as, 'steady' => true];
            } elseif ($found[$side][$party]['as'] !== $as) {
                $found[$side][$party]['steady'] = false;
            }
        }

        return $found;
    }

    /**
     * Who a narration names, as its first two words that are not the bank's
     * own: "UPI-RAMESH KUMAR-ramesh@okaxis-6354" is "RAMESH KUMAR". Null when
     * it names nobody ("BANK CHARGES INCL GST").
     */
    public static function party(string $narration): ?string
    {
        // A UPI address repeats the name in another form.
        $text = preg_replace('/\S*@\S*/', ' ', str_replace(['/', '-'], ' ', strtoupper(preg_replace('/[^\s\/-]+@[^\s\/-]+/', ' ', $narration))));
        $words = array_filter(preg_split('/[^A-Z0-9]+/', (string) $text) ?: [],
            fn ($w) => strlen($w) >= 3 && ! preg_match('/\d/', $w) && ! in_array($w, self::NOISE, true));

        return $words ? implode(' ', array_slice(array_values($words), 0, 2)) : null;
    }

    /** It may already be in the books, or pay an open bill: decided on the bank screen. */
    private function belongsElsewhere(BankStatementLine $line): bool
    {
        return $this->reconciler->candidates($line)->isNotEmpty() || $this->settlement->openBills($line)->isNotEmpty();
    }

    public function allowed(string $side, string $as): bool
    {
        return $as === 'ignore' || ($side === 'out'
            ? array_key_exists($as, config('expense_categories', []))
            : OtherReceipt::available() && array_key_exists($as, config('receipt_categories', [])));
    }

    /**
     * Record the lines the user ticked, each for its own date and exact
     * amount. A line that was matched meanwhile, is in locked books or may be
     * in the books already is skipped and stays in the list.
     *
     * @param array<int, string> $choices line id => category or "ignore"
     * @return array{expenses: int, income: int, ignored: int, skipped: int, out: float, in: float}
     */
    public function record(Company $company, User $user, array $choices): array
    {
        $done = ['expenses' => 0, 'income' => 0, 'ignored' => 0, 'skipped' => 0, 'out' => 0.0, 'in' => 0.0];
        foreach ($choices as $id => $as) {
            $what = DB::transaction(function () use ($company, $user, $id, $as) {
                // The same line is recorded once, even from two tabs.
                $line = BankStatementLine::where('company_id', $company->id)->whereKey($id)->lockForUpdate()->first();
                if (! $line || $line->status !== 'unmatched' || $company->isBooksLockedOn($line->txn_date)
                    || ! $this->allowed($line->isCredit() ? 'in' : 'out', $as) || $this->belongsElsewhere($line)) {
                    return null;
                }
                if ($as === 'ignore') {
                    $line->update(['status' => 'ignored', 'matched_type' => null, 'matched_id' => null, 'matched_at' => now()]);

                    return ['ignored', 0.0];
                }
                $entry = $line->isCredit() ? $this->income($company, $user, $line, $as) : $this->expense($company, $user, $line, $as);
                $this->reconciler->match($line, $entry);

                return [$line->isCredit() ? 'income' : 'expenses', $line->amount()];
            });
            if (! $what) {
                $done['skipped']++;

                continue;
            }
            $done[$what[0]]++;
            $done[$what[0] === 'income' ? 'in' : 'out'] += $what[1];
        }

        return $done;
    }

    private function expense(Company $company, User $user, BankStatementLine $line, string $category): Expense
    {
        $expense = $company->expenses()->create([
            'user_id' => $user->id, 'entry_date' => $line->txn_date->toDateString(), 'category' => $category,
            'description' => $this->description($line, config("expense_categories.{$category}.label")),
            'amount' => round((float) $line->debit, 2), 'gst_amount' => 0, 'is_interstate' => false,
            'itc_eligible' => ! $company->composition_dealer, 'payment_method' => 'bank',
            'reference_number' => mb_substr((string) $line->reference, 0, 50) ?: null,
        ]);
        AuditLog::record('expense.created', 'Expense ₹' . inr($expense->amount) . ' · ' . $expense->description . ' (from a bank line)', $expense);

        return $expense;
    }

    private function income(Company $company, User $user, BankStatementLine $line, string $category): OtherReceipt
    {
        return OtherReceiptController::add($company, $user->id, [
            'received_on' => $line->txn_date->toDateString(), 'amount' => round((float) $line->credit, 2), 'method' => 'bank', 'category' => $category,
            'description' => $this->description($line, config("receipt_categories.{$category}.label")),
            'reference_number' => mb_substr((string) $line->reference, 0, 80) ?: BankSettlement::referenceIn((string) $line->description),
        ]);
    }

    private function description(BankStatementLine $line, string $else): string
    {
        return mb_substr(trim((string) $line->description), 0, 255) ?: $else;
    }
}
