<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\CustomerAdvance;
use App\Models\Invoice;
use App\Models\OpeningBalancePayment;
use App\Models\Payment;
use App\Models\PurchaseBill;
use App\Models\PurchasePayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settles open bills from a bank line.
 *
 * A bank line with no receipt or payment in the books yet is usually money
 * for a bill that is in the books: a customer paying an invoice, or the
 * business paying a supplier's purchase invoice. This finds that bill and,
 * when the user picks it, records the receipt or payment on it (dated the
 * bank date, with the bank's reference) and matches the line to it.
 *
 * A bill is offered when the line pays its whole balance, its balance less
 * TDS the customer kept back, or when the narration names its party or
 * number (a part payment). The bill must be dated on or before the bank
 * date. Nothing is recorded without a click. "Record payments on bills"
 * records only lines that are sure: exactly one bill, its whole balance, its
 * party or number in the narration, no TDS, books open on that date, and no
 * receipt, advance or old-dues payment of the same amount entered nearby
 * that may already be this money.
 *
 * A bank line cannot make a new GST invoice: it has no items, HSN or GSTIN.
 */
class BankSettlement
{
    /** Candidate key prefixes on the bank screen form. */
    public const INVOICE = 'settle-invoice';
    public const BILL = 'settle-bill';

    /** How far back an entry of the same amount may already be this money (a cheque clears late). */
    public const LOOK_BACK_DAYS = 45;

    /** TDS rates a customer most often keeps back (194Q, 194C, 194J/194C, 194H, 194J). */
    private const TDS_RATES = [0.1, 1, 2, 5, 10];

    /** Open sale and purchase invoices of each business, read once per request. */
    private array $open = [];

    public function __construct(private BankReconciler $reconciler) {}

    /**
     * @return Collection<int, array{key: string, model: Invoice|PurchaseBill, party: string, number: string, date: string,
     *     balance: float, exact: bool, named: bool, tds: ?float, tds_rate: ?float, sure: bool}>
     */
    public function openBills(BankStatementLine $line): Collection
    {
        $amount = round($line->amount(), 2);
        $day = $line->txn_date->toDateString();
        $tokens = self::tokens($line->description . ' ' . $line->reference);
        $squashed = implode('', $tokens);

        return $this->openDocs($line->company_id, $line->isCredit())
            ->filter(fn (array $d) => $d['day'] <= $day && $d['balance'] >= $amount - 0.005)
            ->map(function (array $d) use ($amount, $tokens, $squashed) {
                $d['exact'] = abs($d['balance'] - $amount) < 0.005;
                $d['named'] = self::named($d['party'], $tokens, $squashed) || self::numbered($d['number'], $tokens);
                [$d['tds'], $d['tds_rate']] = $d['exact'] ? [null, null] : $this->tdsKept($d, $amount);
                $d['sure'] = $d['exact'] && $d['named'];

                return $d;
            })
            ->filter(fn ($d) => $d['exact'] || $d['named'] || $d['tds'] !== null)
            ->sortByDesc(fn ($d) => ($d['sure'] ? 8 : 0) + ($d['named'] ? 4 : 0) + ($d['tds'] !== null ? 2 : 0) + ($d['exact'] ? 1 : 0))
            ->values();
    }

    /**
     * A receipt, advance or old-dues payment of this amount entered near the
     * bank date that is not matched to any bank line: this money may already
     * be in the books, so the line is not recorded again without a look.
     */
    public function alreadyEntered(BankStatementLine $line): ?string
    {
        $amount = round($line->amount(), 2);
        $from = $line->txn_date->copy()->subDays(self::LOOK_BACK_DAYS)->toDateString();
        $to = $line->txn_date->copy()->addDays(BankReconciler::DAYS)->toDateString();
        $taken = $this->reconciler->taken($line->company_id);
        $notTaken = fn ($m) => ! isset($taken[$m->getMorphClass() . '#' . $m->getKey()]);
        $say = fn (string $what, $date) => "A {$what} of ₹" . inr($amount) . ' is already entered on ' . Carbon::parse($date)->format('d M Y')
            . '. If this bank line is that money, do not record it again.';

        if ($line->isCredit()) {
            $p = Payment::movedMoney()->where('company_id', $line->company_id)->whereBetween('received_at', [$from, $to])
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                ->whereRaw('ABS((amount - COALESCE(tds_amount, 0)) - ?) < 0.005', [$amount])->get()->first($notTaken);
            if ($p) {
                return $say('receipt', $p->received_at);
            }
            if (CustomerAdvances::available() && ($a = CustomerAdvance::where('company_id', $line->company_id)->whereBetween('received_on', [$from, $to])
                ->whereRaw('ABS(amount - ?) < 0.005', [$amount])->first())) {
                return $say('customer advance', $a->received_on);
            }
        } else {
            $p = PurchasePayment::where('company_id', $line->company_id)->whereBetween('paid_on', [$from, $to])
                ->where(fn ($q) => $q->whereNull('method')->orWhere('method', '!=', 'cash'))
                ->whereRaw('ABS(amount - ?) < 0.005', [$amount])->get()->first($notTaken);
            if ($p) {
                return $say('payment to a supplier', $p->paid_on);
            }
        }
        if (OpeningBalances::available() && ($o = OpeningBalancePayment::where('company_id', $line->company_id)
            ->where('party_type', $line->isCredit() ? 'customer' : 'vendor')->whereBetween('paid_on', [$from, $to])
            ->whereRaw('ABS(amount - ?) < 0.005', [$amount])->first())) {
            return $say($line->isCredit() ? 'payment of old dues' : 'payment of old dues to a supplier', $o->paid_on);
        }

        return null;
    }

    /** The one bill this line surely pays, or null. */
    public function sureBill(BankStatementLine $line): ?array
    {
        $company = Company::find($line->company_id);
        if (! $company || $company->isBooksLockedOn($line->txn_date)) {
            return null;
        }
        $sure = $this->openBills($line)->where('sure', true);
        if ($sure->count() !== 1) {
            return null;
        }
        // Money already in the books, matched or not, is not recorded twice.
        if ($this->reconciler->candidates($line)->isNotEmpty() || $this->alreadyEntered($line) !== null) {
            return null;
        }

        return $sure->first();
    }

    /**
     * Record the receipt or payment for this line on the bill and match the
     * line to it. Returns the new receipt or payment.
     *
     * @throws ValidationException when the books are locked or the bill has changed
     */
    public function settle(BankStatementLine $line, string $key, User $user): Payment|PurchasePayment
    {
        $bill = $this->openBills($line)->first(fn ($d) => $d['key'] === $key);
        if (! $bill) {
            throw ValidationException::withMessages(['candidate' => 'That bill is no longer open for this amount. Reload the page and try again.']);
        }
        $company = Company::findOrFail($line->company_id);
        if ($company->isBooksLockedOn($line->txn_date)) {
            throw ValidationException::withMessages(['candidate' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. This bank line cannot be recorded."]);
        }
        $amount = round($line->amount(), 2);
        $reference = mb_substr(trim((string) ($line->reference ?: '')), 0, 80) ?: self::referenceIn((string) $line->description);
        $method = self::method($line->description . ' ' . $line->reference);

        $entry = DB::transaction(function () use ($line, $bill, $amount, $reference, $method, $user) {
            // The same bank line is recorded once, even from two tabs.
            $fresh = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== 'unmatched') {
                throw ValidationException::withMessages(['candidate' => 'This bank line was matched a moment ago.']);
            }

            if ($bill['model'] instanceof Invoice) {
                // With TDS kept back, the receipt is the invoice's balance and
                // the bank got that less the TDS, as on the payment form.
                $entry = app(PaymentBook::class)->record(Invoice::findOrFail($bill['model']->id), array_filter([
                    'amount' => $bill['tds'] !== null ? round($amount + $bill['tds'], 2) : $amount,
                    'tds_amount' => $bill['tds'],
                    'tds_rate' => $bill['tds_rate'],
                    'method' => $method, 'received_at' => $line->txn_date->toDateString(),
                    'reference_number' => $reference, 'notes' => 'From the bank statement',
                ], fn ($v) => $v !== null));
            } else {
                $entry = $this->payBill($bill['model'], $amount, $method, $line->txn_date->toDateString(), $reference, $user);
            }
            $this->reconciler->match($fresh, $entry);
            $line->setRawAttributes($fresh->fresh()->getAttributes(), true);

            return $entry;
        });
        unset($this->open[$line->company_id]);

        return $entry;
    }

    /**
     * Record every line that surely pays one bill. Returns how many.
     * A line that fails (books locked, bill changed) is left for review.
     */
    public function settleSure(Company $company, User $user): int
    {
        $count = 0;
        $lines = BankStatementLine::where('company_id', $company->id)->where('status', 'unmatched')->orderBy('txn_date')->orderBy('id')->get();
        // A sure bill is one whose whole balance is the line's amount.
        $balances = [];
        foreach ([true, false] as $sales) {
            $balances[$sales] = $this->openDocs($company->id, $sales)->mapWithKeys(fn ($d) => [(int) round($d['balance'] * 100) => true])->all();
        }
        foreach ($lines as $line) {
            if (! isset($balances[$line->isCredit()][(int) round($line->amount() * 100)])) {
                continue;
            }
            $bill = $this->sureBill($line);
            if (! $bill) {
                continue;
            }
            try {
                $this->settle($line, $bill['key'], $user);
                $count++;
            } catch (ValidationException) {
                // Left in "To review" with its suggestion.
            }
        }

        return $count;
    }

    /** Open invoices (money in) or purchase invoices (money out) of a business. */
    private function openDocs(int $companyId, bool $sales): Collection
    {
        return $this->open[$companyId][$sales ? 'in' : 'out'] ??= $sales
            ? Invoice::where('company_id', $companyId)->whereIn('status', ['final', 'partially_paid'])->where('balance', '>', 0)
                ->with('customer')->orderBy('invoice_date')->orderBy('id')->get()
                ->map(fn (Invoice $i) => [
                    'key' => self::INVOICE . '#' . $i->id, 'model' => $i,
                    'party' => (string) ($i->billedCustomer()?->name ?? ''), 'number' => (string) $i->invoice_number,
                    'day' => $i->invoice_date->toDateString(), 'date' => $i->invoice_date->format('d M Y'),
                    'balance' => round((float) $i->balance, 2),
                ])
            : PurchaseBill::where('company_id', $companyId)->whereIn('status', [PurchaseBill::STATUS_UNPAID, PurchaseBill::STATUS_PARTIAL])->where('balance', '>', 0)
                ->with('vendor')->orderBy('bill_date')->orderBy('id')->get()
                ->map(fn (PurchaseBill $b) => [
                    'key' => self::BILL . '#' . $b->id, 'model' => $b,
                    'party' => (string) ($b->vendor?->name ?? ''), 'number' => (string) $b->bill_number,
                    'day' => $b->bill_date->toDateString(), 'date' => $b->bill_date->format('d M Y'),
                    'balance' => round((float) $b->balance, 2),
                ]);
    }

    /**
     * The TDS the customer kept back, when the line is an invoice's balance
     * less a common TDS rate on its value before GST (to the rupee, as TDS is
     * rounded). Only on an invoice with nothing received yet.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function tdsKept(array $d, float $amount): array
    {
        $inv = $d['model'];
        if (! $inv instanceof Invoice || (float) $inv->paid_amount > 0) {
            return [null, null];
        }
        $kept = round($d['balance'] - $amount, 2);
        $taxable = (float) $inv->subtotal;
        if ($kept <= 0 || $taxable <= 0) {
            return [null, null];
        }
        foreach (self::TDS_RATES as $rate) {
            if (abs($kept - $taxable * $rate / 100) <= 1.0) {
                return [$kept, (float) $rate];
            }
        }

        return [null, null];
    }

    private function payBill(PurchaseBill $purchaseBill, float $amount, string $method, string $paidOn, ?string $reference, User $user): PurchasePayment
    {
        $bill = PurchaseBill::whereKey($purchaseBill->id)->lockForUpdate()->firstOrFail();
        if ($reference !== null && $bill->payments()->whereRaw('LOWER(reference_number) = ?', [mb_strtolower($reference)])->exists()) {
            throw ValidationException::withMessages(['candidate' => "A payment with reference {$reference} is already recorded on purchase invoice {$bill->bill_number}."]);
        }
        $owed = round($bill->netTotal() - (float) $bill->payments()->sum('amount'), 2);
        if ($amount > $owed + 0.001) {
            throw ValidationException::withMessages(['candidate' => 'Only ₹' . inr(max(0, $owed)) . " is still owed on purchase invoice {$bill->bill_number}."]);
        }
        $payment = $bill->payments()->create([
            'user_id' => $user->id, 'company_id' => $bill->company_id, 'amount' => $amount, 'method' => $method,
            'paid_on' => $paidOn, 'reference_number' => $reference, 'notes' => 'From the bank statement',
        ]);
        $bill->syncPaymentTotals();
        $bill->loadMissing('vendor');
        AuditLog::record('purchase_payment.recorded',
            '₹' . inr($amount) . ' paid · ' . (config("payment_methods.methods.{$method}.label") ?? strtoupper($method))
                . ($reference ? " · Ref {$reference}" : '') . " · Purchase invoice {$bill->bill_number} from {$bill->vendor?->name} · from the bank statement",
            $payment,
            ['purchase_bill' => $bill->bill_number, 'amount' => $amount, 'method' => $method, 'paid_on' => $paidOn, 'reference_number' => $reference]);

        return $payment;
    }

    /** How the money moved, read from the bank's narration. */
    public static function method(string $narration): string
    {
        $n = strtoupper($narration);

        return match (true) {
            (bool) preg_match('/\bUPI\b/', $n) => 'upi',
            (bool) preg_match('/\bRTGS\b/', $n) => 'rtgs',
            (bool) preg_match('/\bIMPS\b/', $n) => 'imps',
            (bool) preg_match('/\b(CHQ|CHEQUE|CLG|CLEARING|INWARD)\b/', $n) => 'cheque',
            default => 'neft',
        };
    }

    /** The UPI, IMPS, NEFT or RTGS number inside a narration, for banks that leave the reference column empty. */
    public static function referenceIn(string $narration): ?string
    {
        return preg_match('/\b(UPI|IMPS|NEFT|RTGS)\b/i', $narration)
            && preg_match('/(?<![A-Z0-9])([A-Z]{4,5}[A-Z0-9]?\d{9,18}|N\d{12,15}|\d{12})(?![A-Z0-9])/i', $narration, $m) ? strtoupper($m[1]) : null;
    }

    /** @return string[] the narration's words and numbers, in capitals: "UPI/CR/612345/MEHTA" is UPI, CR, 612345, MEHTA */
    private static function tokens(string $s): array
    {
        return array_values(array_filter(preg_split('/[^A-Z0-9]+/', strtoupper($s)) ?: [], fn ($t) => $t !== ''));
    }

    /**
     * The party is named in the narration: its first distinctive word (four
     * letters or more) as a word of the narration, or its whole name run
     * together ("NEFT-PUNEPIPES-..."). Banks cut names short ("PATIL CONST"),
     * so the first word is enough; "Traders" or "Shree" alone is not, and a
     * name inside a UPI handle ("@okaxis") or a reference number is not a name.
     */
    private static function named(string $party, array $tokens, string $squashed): bool
    {
        if ($party === '' || $tokens === []) {
            return false;
        }
        $whole = implode('', self::tokens($party));
        if (strlen($whole) >= 8 && str_contains($squashed, $whole)) {
            return true;
        }
        $common = ['TRADERS', 'TRADING', 'ENTERPRISES', 'ENTERPRISE', 'STORES', 'STORE', 'INDIA', 'PRIVATE', 'LIMITED', 'COMPANY', 'AGENCIES', 'AGENCY', 'INDUSTRIES', 'SERVICES', 'SOLUTIONS', 'BROTHERS', 'SONS', 'SHRI', 'SHREE', 'SRI', 'NEW', 'THE', 'AND',
            // Words a narration is made of.
            'NEFT', 'RTGS', 'IMPS', 'TRANSFER', 'PAYMENT', 'BANK', 'CREDIT', 'DEBIT'];
        foreach (self::tokens($party) as $word) {
            if (strlen($word) >= 4 && ! ctype_digit($word) && ! in_array($word, $common, true)) {
                return in_array($word, $tokens, true);
            }
        }

        return false;
    }

    /**
     * The bill's number stands on its own in the narration ("INV-0042" as
     * INV0042, INV 0042 or INV-0042), not inside a longer reference: a bill
     * numbered 1045 is not named by UTR N283104512.
     */
    private static function numbered(string $number, array $tokens): bool
    {
        $parts = self::tokens($number);
        $whole = implode('', $parts);
        if (strlen($whole) < 4 || ! preg_match('/\d/', $whole)) {
            return false;
        }
        $n = count($parts);
        for ($i = 0; $i < count($tokens); $i++) {
            // As one word, or as its parts in a row.
            if ($tokens[$i] === $whole || array_slice($tokens, $i, $n) === $parts) {
                return true;
            }
        }

        return false;
    }
}
