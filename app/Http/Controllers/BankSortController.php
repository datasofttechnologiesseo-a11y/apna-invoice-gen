<?php

namespace App\Http\Controllers;

use App\Models\BankStatement;
use App\Models\OtherReceipt;
use App\Services\BankLineSorter;
use App\Services\BankReconciler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Expenses and other income from the bank statement: checked, then recorded together. */
class BankSortController extends Controller
{
    public function index(Request $request, BankLineSorter $sorter, BankReconciler $reconciler): View
    {
        $company = $request->user()->ensureCompany();
        $reconciler->releaseOrphans($company);
        $account = (string) $request->query('account', '');

        return view('bank.sort', $sorter->review($company, $account) + [
            'company' => $company,
            'account' => $account,
            'accounts' => BankStatement::where('company_id', $company->id)->distinct()->orderBy('account_name')->pluck('account_name'),
            'expenseCategories' => config('expense_categories', []),
            'receiptCategories' => OtherReceipt::available() ? config('receipt_categories', []) : [],
        ]);
    }

    public function store(Request $request, BankLineSorter $sorter): RedirectResponse
    {
        $data = $request->validate([
            'pick' => ['required', 'array', 'max:' . BankLineSorter::SHOWN],
            'pick.*' => ['integer'],
            'as' => ['array', 'max:' . BankLineSorter::SHOWN],
            'as.*' => ['nullable', 'string', 'max:40'],
        ], ['pick.required' => 'Tick the lines to record.']);

        $choices = [];
        $blank = 0;
        foreach (array_unique($data['pick']) as $id) {
            $as = $data['as'][$id] ?? null;
            $as ? $choices[(int) $id] = $as : $blank++;
        }
        $done = $sorter->record($request->user()->ensureCompany(), $request->user(), $choices);

        $n = fn (int $c, string $one, string $many) => $c . ' ' . ($c === 1 ? $one : $many);
        $said = array_filter([
            $done['expenses'] ? $n($done['expenses'], 'expense', 'expenses') . ' of ₹' . inr($done['out']) . ' added' : null,
            $done['income'] ? $n($done['income'], 'receipt', 'receipts') . ' of ₹' . inr($done['in']) . ' added' : null,
            $done['ignored'] ? $n($done['ignored'], 'line', 'lines') . ' left out of the books' : null,
        ]);
        $left = $done['skipped'] + $blank;
        $back = redirect()->route('bank.sort', array_filter(['account' => (string) $request->input('account', '')]));
        $rest = $left ? ' ' . $n($left, 'line was', 'lines were') . ' not recorded: no type was chosen, or the line has changed. ' . ($left === 1 ? 'It is' : 'They are') . ' still in your list.' : '';

        return $said
            ? $back->with('status', Str::ucfirst(implode(', ', $said)) . '.' . $rest)
            : $back->with('error', 'Nothing was recorded.' . $rest);
    }
}
