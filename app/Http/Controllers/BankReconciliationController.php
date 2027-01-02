<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\CustomerAdvance;
use App\Models\OtherReceipt;
use App\Models\Payment;
use App\Models\PurchasePayment;
use App\Services\BankReconciler;
use App\Services\BankSettlement;
use App\Services\BankStatementReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bank reconciliation: upload the statement from net banking, and tick off
 * each line against a receipt, a vendor payment or an expense.
 */
class BankReconciliationController extends Controller
{
    public function index(Request $request, BankReconciler $reconciler): View
    {
        return view('bank.index', $this->overview($request, $reconciler));
    }

    /** Everything the bank page shows: totals, lines, and what each line may be. */
    protected function overview(Request $request, BankReconciler $reconciler): array
    {
        $company = $request->user()->ensureCompany();
        $reconciler->releaseOrphans($company);
        $status = in_array($request->query('status'), ['unmatched', 'matched', 'ignored', 'all'], true) ? $request->query('status') : 'unmatched';
        $account = (string) $request->query('account', '');

        $base = BankStatementLine::where('company_id', $company->id)
            ->when($account !== '', fn ($q) => $q->whereHas('statement', fn ($s) => $s->where('account_name', $account)));
        $lines = (clone $base)->when($status !== 'all', fn ($q) => $q->where('status', $status))
            // Matched rows name the party and the document, so load them in one go.
            ->with(['matched' => fn (\Illuminate\Database\Eloquent\Relations\MorphTo $m) => $m->morphWith([
                Payment::class => ['invoice.customer'],
                PurchasePayment::class => ['purchaseBill.vendor'],
                CustomerAdvance::class => ['customer'],
            ])])
            ->orderByDesc('txn_date')->orderByDesc('id')->paginate(50)->withQueryString();

        // Suggestions for the lines on screen that still need a match, and
        // open invoices for an unmatched receipt of exactly their balance.
        // With nothing in the books for a line yet: the open sale or purchase
        // invoices it may pay, to record the receipt or payment in one click.
        $suggestions = [];
        $openBills = [];
        $alreadyEntered = [];
        $anySure = false;
        $settlement = app(BankSettlement::class);
        foreach ($lines as $line) {
            if ($line->status !== 'unmatched') {
                continue;
            }
            $suggestions[$line->id] = $reconciler->candidates($line)->take(5);
            if ($suggestions[$line->id]->isEmpty()) {
                $openBills[$line->id] = $settlement->openBills($line)->take(4);
                if ($openBills[$line->id]->isNotEmpty()) {
                    $alreadyEntered[$line->id] = $settlement->alreadyEntered($line);
                    $anySure = $anySure || ($alreadyEntered[$line->id] === null && $openBills[$line->id]->where('sure', true)->count() === 1
                        && ! $company->isBooksLockedOn($line->txn_date));
                }
            }
        }
        // Lines anywhere in the account (not only this page) that surely pay one bill.

        $sum = fn (string $st, string $col) => round((float) (clone $base)->where('status', $st)->sum($col), 2);

        return [
            'company' => $company,
            'lines' => $lines,
            'status' => $status,
            'account' => $account,
            'accounts' => BankStatement::where('company_id', $company->id)->distinct()->orderBy('account_name')->pluck('account_name'),
            'statements' => BankStatement::where('company_id', $company->id)->latest()->limit(10)->get(),
            'suggestions' => $suggestions,
            'openBills' => $openBills,
            'alreadyEntered' => $alreadyEntered,
            // Shown when a line on this page surely pays one bill; the button
            // then records every such line in the account.
            'anySure' => $anySure,
            'counts' => [
                'unmatched' => (clone $base)->where('status', 'unmatched')->count(),
                'matched' => (clone $base)->where('status', 'matched')->count(),
                'ignored' => (clone $base)->where('status', 'ignored')->count(),
            ],
            'unmatchedIn' => $sum('unmatched', 'credit'),
            'unmatchedOut' => $sum('unmatched', 'debit'),
            'matchedIn' => $sum('matched', 'credit'),
            'matchedOut' => $sum('matched', 'debit'),
            'maxMb' => self::maxUploadMb(),
            'categories' => config('expense_categories', []),
            'receiptCategories' => OtherReceipt::available() ? config('receipt_categories', []) : [],
            // Every open invoice, for "Link to an invoice" on money in.
            'openInvoices' => $lines->contains(fn ($l) => $l->status === 'unmatched' && $l->isCredit())
                ? $settlement->openInvoices($company)->map(fn ($d) => array_diff_key($d, ['model' => 1]))->values() : collect(),
            'openPurchases' => $lines->contains(fn ($l) => $l->status === 'unmatched' && ! $l->isCredit())
                ? $settlement->openInvoices($company, false)->map(fn ($d) => array_diff_key($d, ['model' => 1]))->values() : collect(),
            // Drafts already made for a line on this page and not issued yet.
            'draftFor' => OtherReceipt::available() ? \App\Models\Invoice::where('company_id', $company->id)->where('status', 'draft')
                ->whereIn('bank_statement_line_id', $lines->pluck('id'))->get()->keyBy('bank_statement_line_id') : collect(),
            'bankChargeCategory' => array_key_exists('bank_charges', config('expense_categories', [])) ? 'bank_charges' : null,
        ];
    }

    /** 10 MB, or less where the server's own PHP limit is lower. */
    public static function maxUploadMb(): int
    {
        return max(1, min(10, intdiv((int) UploadedFile::getMaxFilesize(), 1048576)));
    }

    public function upload(Request $request, BankStatementReader $reader, BankReconciler $reconciler): RedirectResponse
    {
        ['account' => $account, 'message' => $msg, 'left' => $left] = $this->import($request, $reader, $reconciler);

        return redirect()->route('bank.index', ['account' => $account])
            ->with('status', $msg . ($left > 0 ? ' ' . $left . ' ' . \Illuminate\Support\Str::plural('line', $left) . ' to review below.' : ' All lines are reconciled.'));
    }

    /** @return array{account: string, message: string, left: int} */
    protected function import(Request $request, BankStatementReader $reader, BankReconciler $reconciler): array
    {
        $company = $request->user()->ensureCompany();
        $data = $request->validate([
            'account_name' => ['required', 'string', 'max:80'],
            'file' => ['required', 'file', 'max:10240'],
            // Opens a locked PDF. Used once here and never saved.
            'statement_password' => ['nullable', 'string', 'max:127'],
        ], [
            'file.required' => 'Choose the statement file.',
            'file.max' => $tooBig = 'This file is larger than ' . self::maxUploadMb() . ' MB. Download the statement for fewer months and upload each part.',
            'file.uploaded' => $tooBig,
        ]);

        try {
            $parsed = $reader->read($request->file('file'), (string) ($data['statement_password'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'This statement could not be read. Download it again from net banking as PDF, Excel or CSV.']);
        }

        $account = trim($data['account_name']);
        [$statement, $added, $skipped] = DB::transaction(function () use ($company, $request, $account, $parsed) {
            $statement = BankStatement::create([
                'company_id' => $company->id, 'user_id' => $request->user()->id, 'account_name' => $account,
                'file_name' => mb_substr($request->file('file')->getClientOriginalName(), 0, 160),
                'period_from' => min(array_column($parsed, 'date')), 'period_to' => max(array_column($parsed, 'date')),
            ]);
            $added = $skipped = 0;
            $occurrence = [];
            // The same period may come once as Excel and once as PDF, where
            // the narration is cut differently. The date, the amount and the
            // balance after it still tell that it is the same line.
            $moneyKey = fn ($date, $debit, $credit, $balance) => $date . '|' . implode('|', array_map(fn ($v) => number_format(abs((float) $v), 2, '.', ''), [$debit, $credit, $balance]));
            $moneyKeyOf = fn ($l) => $moneyKey($l['date'], $l['debit'], $l['credit'], $l['balance']);
            $onFile = BankStatementLine::where('company_id', $company->id)
                ->whereHas('statement', fn ($s) => $s->where('account_name', $account))
                ->whereDate('txn_date', '>=', $statement->period_from)->whereDate('txn_date', '<=', $statement->period_to)
                ->get(['id', 'txn_date', 'description', 'reference', 'debit', 'credit', 'balance', 'line_hash'])
                ->map(fn ($l) => ['date' => $l->txn_date->toDateString(), 'debit' => $l->debit, 'credit' => $l->credit, 'balance' => $l->balance,
                    'description' => $l->description, 'reference' => $l->reference, 'hash' => $l->line_hash]);
            $hashes = $onFile->pluck('hash', 'hash')->all();
            $new = [];
            foreach ($parsed as $l) {
                // Same account, date, amounts, narration and running balance =
                // the same line, e.g. from overlapping statements. Two genuinely
                // identical lines in one statement (two ₹20 UPI payments to the
                // same shop) are both kept: the nth copy is its own line, and
                // uploading the file again still finds every one of them.
                $base = implode('|', [mb_strtolower($account), $l['date'], $l['debit'], $l['credit'], $l['description'], $l['reference'], $l['balance']]);
                $occurrence[$base] = ($occurrence[$base] ?? 0) + 1;
                $hash = sha1($base . '|#' . $occurrence[$base]);
                if (isset($hashes[$hash])) {
                    // Exactly this line is on file: it answers for itself, and
                    // must not hide another line of the same money below.
                    unset($hashes[$hash]);
                    $skipped++;

                    continue;
                }
                $new[$hash] = $l;
            }
            // What is on file and not in this file word for word, by its money;
            // where one of the two has no balance (OFX, MT940), by its text.
            $before = $loose = [];
            foreach ($onFile as $l) {
                if (! isset($hashes[$l['hash']])) {
                    continue;
                }
                $at = $l['date'] . '|' . $moneyKey('', $l['debit'], $l['credit'], 0);
                $loose[$at][] = $l;
                if ($l['balance'] !== null) {
                    $before[$moneyKeyOf($l)][] = $l['hash'];
                }
            }
            $used = [];
            $rows = [];
            foreach ($new as $hash => $l) {
                $twin = null;
                if ($l['balance'] !== null) {
                    $twin = collect($before[$moneyKeyOf($l)] ?? [])->first(fn ($h) => ! isset($used[$h]));
                }
                $twin ??= collect($loose[$l['date'] . '|' . $moneyKey('', $l['debit'], $l['credit'], 0)] ?? [])
                    ->first(fn ($o) => ! isset($used[$o['hash']]) && ($o['balance'] === null) !== ($l['balance'] === null) && self::sameText($o, $l))['hash'] ?? null;
                if ($twin !== null) {
                    $used[$twin] = true;
                    $skipped++;

                    continue;
                }
                $rows[$hash] = (new BankStatementLine([
                    'company_id' => $company->id, 'bank_statement_id' => $statement->id, 'txn_date' => $l['date'],
                    'description' => $l['description'], 'reference' => $l['reference'], 'debit' => $l['debit'], 'credit' => $l['credit'],
                    'balance' => $l['balance'], 'line_hash' => $hash,
                ]))->getAttributes() + ['created_at' => now(), 'updated_at' => now()];
            }
            // A year of a busy shop is thousands of lines: looked up and saved
            // in batches, not one by one. A line saved before (or by a second
            // click on the button) is left as it is.
            foreach (array_chunk($rows, 300, true) as $chunk) {
                $known = BankStatementLine::where('company_id', $company->id)->whereIn('line_hash', array_map('strval', array_keys($chunk)))->pluck('line_hash')->flip()->all();
                $new = array_values(array_diff_key($chunk, $known));
                $saved = $new ? BankStatementLine::insertOrIgnore($new) : 0;
                $added += $saved;
                $skipped += count($chunk) - $saved;
            }
            if ($added === 0) {
                // The same file again: nothing new, so no empty statement in "Recent".
                $statement->delete();

                return [null, 0, $skipped];
            }
            $statement->update(['lines_count' => $added]);

            return [$statement, $added, $skipped];
        });

        $plural = fn (int $n, string $word) => $n . ' ' . \Illuminate\Support\Str::plural($word, $n);
        if ($statement) {
            $auto = $reconciler->autoMatch($company, $statement->id);
            AuditLog::record('bank.statement_uploaded', "Bank statement ({$account}) uploaded · {$added} lines, {$auto} matched automatically", null);
            $msg = $plural($added, 'new line') . ' read' . ($skipped ? " ({$skipped} uploaded before were skipped)" : '') . ". {$auto} matched automatically.";
        } else {
            $msg = 'Nothing new in this file. All ' . $plural($skipped, 'line') . ' were uploaded before.';
        }
        if ($reader->unreadable > 0) {
            $msg .= ' ' . $plural($reader->unreadable, 'line') . ' left out because the date could not be read. Check ' . ($reader->unreadable === 1 ? 'it' : 'them') . ' in the file.';
        }
        if ($reader->doubtful > 0) {
            $msg .= ' ' . $plural($reader->doubtful, 'line') . ($reader->doubtful === 1 ? ' does' : ' do') . ' not agree with the running balance. Check ' . ($reader->doubtful === 1 ? 'it' : 'them') . ' against your statement.';
        }
        // Everything still open on this account, not just from this file.
        $left = BankStatementLine::where('company_id', $company->id)->where('status', 'unmatched')
            ->whereHas('statement', fn ($s) => $s->where('account_name', $account))->count();

        return ['account' => $account, 'message' => $msg, 'left' => $left];
    }

    /** One narration, cut differently by two kinds of file: the same words, or one begins with the other. */
    private static function sameText(array $a, array $b): bool
    {
        $plain = fn ($v) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $v));
        [$x, $y] = [$plain($a['description']), $plain($b['description'])];
        if ($x !== '' && $x === $y) {
            return true;
        }
        if (min(strlen($x), strlen($y)) >= 8 && (str_starts_with($x, $y) || str_starts_with($y, $x))) {
            return true;
        }
        $ref = $plain($a['reference']);

        return strlen($ref) >= 6 && ($ref === $plain($b['reference']) || str_contains($y, $ref));
    }

    public function match(Request $request, BankStatementLine $line, BankReconciler $reconciler): RedirectResponse
    {
        return back()->with(...$this->matchLine($request, $line, $reconciler));
    }

    /** @return array{0: 'status'|'error', 1: string} */
    protected function matchLine(Request $request, BankStatementLine $line, BankReconciler $reconciler): array
    {
        $this->authorizeLine($request, $line);
        $data = $request->validate(['candidate' => ['required', 'string', 'max:120']]);
        if ($data['candidate'] === 'new-expense') {
            // Checks the lock itself, under the expense form.
            return $this->addExpense($request, $line, $reconciler);
        }
        if ($data['candidate'] === 'new-income') {
            return $this->addIncome($request, $line, $reconciler);
        }
        if ($locked = $this->lockedMessage($request, $line, 'matched')) {
            return ['error', $locked];
        }
        if (str_starts_with($data['candidate'], BankSettlement::INVOICE . '#') || str_starts_with($data['candidate'], BankSettlement::BILL . '#')) {
            abort_unless($line->status === 'unmatched', 422, 'This bank line is already matched.');
            try {
                $entry = app(BankSettlement::class)->settle($line, $data['candidate'], $request->user());
            } catch (ValidationException $e) {
                return ['error', collect($e->errors())->flatten()->first()];
            }

            return ['status', $entry instanceof Payment
                ? "Receipt {$entry->receipt_number} recorded on invoice {$entry->invoice->invoice_number} and matched."
                : "Payment recorded on purchase invoice {$entry->purchaseBill->bill_number} and matched."];
        }
        [$type, $id] = array_pad(explode('#', $data['candidate'], 2), 2, null);
        // Only something the reconciler itself offers for this line can be matched.
        $model = $reconciler->candidates($line)->first(fn ($c) => $c['model']->getMorphClass() === $type && (string) $c['model']->getKey() === (string) $id)['model'] ?? null;
        abort_unless($model, 422, 'That entry is not a match for this bank line.');
        $reconciler->match($line, $model);

        return ['status', 'Matched.'];
    }

    public function unmatch(Request $request, BankStatementLine $line, BankReconciler $reconciler): RedirectResponse
    {
        return back()->with(...$this->unmatchLine($request, $line, $reconciler));
    }

    /** @return array{0: 'status'|'error', 1: string} */
    protected function unmatchLine(Request $request, BankStatementLine $line, BankReconciler $reconciler): array
    {
        $this->authorizeLine($request, $line);
        if ($locked = $this->lockedMessage($request, $line, 'changed')) {
            return ['error', $locked];
        }
        $reconciler->unmatch($line);

        return ['status', 'Match removed. The line is back in the list to review.'];
    }

    public function ignore(Request $request, BankStatementLine $line): RedirectResponse
    {
        return back()->with(...$this->ignoreLine($request, $line));
    }

    /** @return array{0: 'status'|'error', 1: string} */
    protected function ignoreLine(Request $request, BankStatementLine $line): array
    {
        $this->authorizeLine($request, $line);
        if ($locked = $this->lockedMessage($request, $line, 'changed')) {
            return ['error', $locked];
        }
        $line->update(['status' => 'ignored', 'matched_type' => null, 'matched_id' => null, 'matched_at' => now()]);

        return ['status', 'Line marked as nothing to match.'];
    }

    public function autoMatch(Request $request, BankReconciler $reconciler): RedirectResponse
    {
        return back()->with('status', $this->matchAll($request, $reconciler));
    }

    protected function matchAll(Request $request, BankReconciler $reconciler): string
    {
        $count = $reconciler->autoMatch($request->user()->ensureCompany());

        return $count ? $count . ' more ' . \Illuminate\Support\Str::plural('line', $count) . ' matched.' : 'No new matches found. Enter the missing receipts or expenses, then try again.';
    }

    /** Record every line that surely pays one open bill (see BankSettlement). */
    public function settleSure(Request $request, BankReconciler $reconciler): RedirectResponse
    {
        return back()->with('status', $this->recordSure($request, $reconciler));
    }

    protected function recordSure(Request $request, BankReconciler $reconciler): string
    {
        $company = $request->user()->ensureCompany();
        // Lines whose receipt or payment is already in the books are matched first.
        $reconciler->autoMatch($company);
        $count = app(BankSettlement::class)->settleSure($company, $request->user());

        return $count
            ? $count . ' ' . \Illuminate\Support\Str::plural('bill', $count) . ' updated from the statement. Each payment is recorded and its bank line matched.'
            : 'Nothing was recorded. Pick the bill on each line below.';
    }

    public function destroy(Request $request, BankStatement $statement): RedirectResponse
    {
        abort_unless($statement->company_id === $request->user()->ensureCompany()->id, 403);
        $statement->delete();

        return redirect()->route('bank.index')->with('status', 'Statement removed. Receipts and payments are not affected.');
    }

    /**
     * "Add as expense" on a money-out line: the expense is entered for the
     * line's date and exact amount, paid from the bank, and matched to the
     * line, so the user stays on this screen. GST to claim needs the full
     * expense form; this quick entry has none.
     */
    private function addExpense(Request $request, BankStatementLine $line, BankReconciler $reconciler): array
    {
        if ($line->status !== 'unmatched' || ! ((float) $line->debit > 0)) {
            return ['error', 'Only a money-out line that is not matched yet can be added as an expense.'];
        }
        $data = $request->validateWithBag('expense', [
            'category' => ['required', 'string', 'in:' . implode(',', array_keys(config('expense_categories', [])))],
            'description' => ['required', 'string', 'max:255'],
            'vendor_name' => ['nullable', 'string', 'max:120'],
        ], [
            'category.required' => 'Choose a category.',
            'category.in' => 'Choose a category from the list.',
            'description.required' => 'Enter a description.',
        ]);

        $company = $request->user()->ensureCompany();
        if ($company->isBooksLockedOn($line->txn_date)) {
            throw ValidationException::withMessages(['description' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. An expense on this date cannot be added."])->errorBag('expense');
        }

        $expense = DB::transaction(function () use ($company, $request, $line, $data, $reconciler) {
            // The same line is added once, even on a double click.
            $fresh = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== 'unmatched') {
                return null;
            }
            $expense = $company->expenses()->create([
                'user_id' => $request->user()->id,
                'entry_date' => $line->txn_date->toDateString(),
                'category' => $data['category'],
                'vendor_name' => $data['vendor_name'] ?? null,
                'description' => $data['description'],
                'amount' => round((float) $line->debit, 2),
                'gst_amount' => 0,
                'is_interstate' => false,
                'itc_eligible' => ! $company->composition_dealer,
                'payment_method' => 'bank',
                'reference_number' => mb_substr((string) $line->reference, 0, 50) ?: null,
            ]);
            $reconciler->match($fresh, $expense);

            return $expense;
        });
        if (! $expense) {
            return ['error', 'This bank line was matched a moment ago.'];
        }

        AuditLog::record('expense.created',
            'Expense ₹' . inr($expense->amount) . ' · ' . ($expense->vendor_name ?: $expense->description) . ' (from a bank line)',
            $expense
        );

        return ['status', 'Expense of ₹' . inr($expense->amount) . ' added and matched.'];
    }

    /**
     * "Other income" on a money-in line: interest, capital, a loan, a refund.
     * Entered for the line's date and exact amount, and matched to it.
     */
    private function addIncome(Request $request, BankStatementLine $line, BankReconciler $reconciler): array
    {
        if ($line->status !== 'unmatched' || ! $line->isCredit() || ! OtherReceipt::available()) {
            return ['error', 'Only a money-in line that is not matched yet can be added as other income.'];
        }
        $data = $request->validateWithBag('income', OtherReceiptController::detailRules(), OtherReceiptController::messages());
        if ($locked = $this->lockedMessage($request, $line, 'added')) {
            throw ValidationException::withMessages(['description' => $locked])->errorBag('income');
        }

        $row = DB::transaction(function () use ($request, $line, $data, $reconciler) {
            // The same line is added once, even from two tabs.
            $fresh = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== 'unmatched') {
                return null;
            }
            $row = OtherReceiptController::add($request->user()->ensureCompany(), $request->user()->id, $data + [
                'received_on' => $line->txn_date->toDateString(),
                'amount' => round((float) $line->credit, 2),
                'method' => 'bank',
                'reference_number' => mb_substr((string) $line->reference, 0, 80) ?: BankSettlement::referenceIn((string) $line->description),
            ]);
            $reconciler->match($fresh, $row);

            return $row;
        });

        return $row ? ['status', $row->categoryLabel() . ' of ₹' . inr($row->amount) . ' added and matched.'] : ['error', 'This bank line was matched a moment ago.'];
    }

    /**
     * A bank line dated inside the books lock belongs to a closed period:
     * its reconciliation is part of those books, so it stays as it is.
     */
    private function lockedMessage(Request $request, BankStatementLine $line, string $what): ?string
    {
        $company = $request->user()->ensureCompany();

        return $company->isBooksLockedOn($line->txn_date)
            ? "Books are locked up to {$company->books_locked_until->format('d M Y')}. A bank line dated on or before that cannot be {$what}."
            : null;
    }

    private function authorizeLine(Request $request, BankStatementLine $line): void
    {
        abort_unless($line->company_id === $request->user()->ensureCompany()->id, 403);
    }
}
