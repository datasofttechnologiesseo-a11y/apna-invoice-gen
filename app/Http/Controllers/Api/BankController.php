<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\BankReconciliationController as WebBank;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Services\BankReconciler;
use App\Services\BankStatementReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The app's side of bank matching: the website's reader, suggestions and
 * matching (App\Http\Controllers\BankReconciliationController) as JSON.
 */
class BankController extends WebBank
{
    /** ?status=unmatched|matched|ignored|all & account= & page= */
    public function lines(Request $request, BankReconciler $reconciler): JsonResponse
    {
        $v = $this->overview($request, $reconciler);
        $lines = $v['lines'];

        return response()->json([
            'data' => $lines->getCollection()->map(fn (BankStatementLine $l) => $this->line($l, $v))->values(),
            'meta' => ['current_page' => $lines->currentPage(), 'last_page' => $lines->lastPage(), 'per_page' => $lines->perPage(), 'total' => $lines->total()],
            'counts' => $v['counts'],
            'totals' => ['unmatched_in' => $v['unmatchedIn'], 'unmatched_out' => $v['unmatchedOut'], 'matched_in' => $v['matchedIn'], 'matched_out' => $v['matchedOut']],
            'any_sure' => $v['anySure'],
            'accounts' => $v['accounts']->values(),
            'statements' => $v['statements']->map(fn (BankStatement $s) => [
                'id' => $s->id, 'account_name' => $s->account_name, 'period_from' => $s->period_from?->toDateString(),
                'period_to' => $s->period_to?->toDateString(), 'lines_count' => (int) $s->lines_count,
            ])->values(),
            'categories' => collect($v['categories'])->map(fn ($c, $key) => ['value' => $key, 'label' => is_array($c) ? ($c['label'] ?? $key) : $c])->values(),
            // Every open invoice, to link a money-in line to one that was not suggested.
            'open_invoices' => collect($v['openInvoices'])->values(),
            'open_purchases' => collect($v['openPurchases'])->values(),
            // For money in that is not a sale: match with candidate "new-income", a category and a description.
            'receipt_categories' => collect($v['receiptCategories'])->map(fn ($c, $key) => ['value' => $key, 'label' => $c['label'], 'income' => $c['income']])->values(),
        ]);
    }

    public function read(Request $request, BankStatementReader $reader, BankReconciler $reconciler): JsonResponse
    {
        $done = $this->import($request, $reader, $reconciler);

        return response()->json([
            'account' => $done['account'],
            'left' => $done['left'],
            'message' => $done['message'] . ($done['left'] > 0 ? '' : ' All lines are reconciled.'),
        ], 201);
    }

    public function pair(Request $request, BankStatementLine $line, BankReconciler $reconciler): JsonResponse
    {
        return $this->answer($this->matchLine($request, $line, $reconciler));
    }

    public function unpair(Request $request, BankStatementLine $line, BankReconciler $reconciler): JsonResponse
    {
        return $this->answer($this->unmatchLine($request, $line, $reconciler));
    }

    public function skip(Request $request, BankStatementLine $line): JsonResponse
    {
        return $this->answer($this->ignoreLine($request, $line));
    }

    public function pairAll(Request $request, BankReconciler $reconciler): JsonResponse
    {
        return response()->json(['message' => $this->matchAll($request, $reconciler)]);
    }

    public function settle(Request $request, BankReconciler $reconciler): JsonResponse
    {
        return response()->json(['message' => $this->recordSure($request, $reconciler)]);
    }

    public function removeStatement(Request $request, BankStatement $statement): JsonResponse
    {
        abort_unless($statement->company_id === $request->user()->ensureCompany()->id, 403);
        $statement->delete();

        return response()->json(['message' => 'Statement removed. Receipts and payments are not affected.']);
    }

    /** @param array{0: string, 1: string} $done */
    private function answer(array $done): JsonResponse
    {
        return response()->json(['message' => $done[1]], $done[0] === 'error' ? 422 : 200);
    }

    private function line(BankStatementLine $line, array $v): array
    {
        $matched = $line->status === 'matched' ? BankReconciler::describe($line->matched) : null;

        return [
            'id' => $line->id,
            'date' => $line->txn_date->toDateString(),
            'description' => $line->description,
            'reference' => $line->reference,
            'money_in' => $line->isCredit(),
            'amount' => round((float) $line->amount(), 2),
            'status' => $line->status,
            'matched' => $matched ? array_diff_key($matched, ['url' => 1]) : null,
            // Already in the books: pick which one this money is.
            'suggestions' => ($v['suggestions'][$line->id] ?? collect())->map(fn (array $c) => [
                'key' => $c['model']->getMorphClass() . '#' . $c['model']->getKey(),
            ] + array_diff_key(BankReconciler::describe($c['model']), ['url' => 1]))->values(),
            // Not in the books yet: the open bills it may pay. Matching one records the payment.
            'open_bills' => ($v['openBills'][$line->id] ?? collect())->map(fn (array $b) => [
                'key' => $b['key'], 'number' => $b['number'], 'party' => $b['party'], 'date' => $b['date'],
                'balance' => $b['balance'], 'tds' => $b['tds'],
            ])->values(),
            'already_entered' => $v['alreadyEntered'][$line->id] ?? null,
        ];
    }
}
