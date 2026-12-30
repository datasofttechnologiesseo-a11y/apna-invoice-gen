<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashMemo;
use App\Models\Expense;
use App\Models\State;
use App\Services\CashMemoBook;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashMemoController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        $memos = $company->cashMemos()
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('memo_number', $s)
                    ->orWhereLiteralLike('seller_name', $s);
            }))
            ->when($request->from, fn ($q, $d) => $q->where('memo_date', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->where('memo_date', '<=', $d))
            ->orderByDesc('memo_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('finance.cash-memos.index', compact('company', 'memos'));
    }

    /**
     * Bulk PDF — every cash memo in the filtered range as one CA-ready
     * statement (period summary + a single line per memo). Use this when
     * the user wants to send a month / quarter to their accountant.
     */
    public function exportPdf(Request $request): Response
    {
        $company = $request->user()->ensureCompany();
        [$from, $to, $label] = $this->resolveRange($request);

        $rows = $this->filteredQuery($company, $request, $from, $to)
            ->with('items')
            ->orderBy('memo_date')->orderBy('id')->get();

        $summary = [
            'count' => $rows->count(),
            'taxable' => (float) $rows->sum('taxable_value'),
            'cgst' => (float) $rows->sum('total_cgst'),
            'sgst' => (float) $rows->sum('total_sgst'),
            'igst' => (float) $rows->sum('total_igst'),
            'grand_total' => (float) $rows->sum('grand_total'),
        ];
        $summary['total_tax'] = $summary['cgst'] + $summary['sgst'] + $summary['igst'];
        $summaryWords = NumberToWords::indianRupees($summary['grand_total']);

        $byMode = $rows->groupBy('payment_mode')->map(fn ($g) => [
            'count' => $g->count(),
            'total' => (float) $g->sum('grand_total'),
        ]);

        $pdf = Pdf::loadView('finance.cash-memos.report', compact(
            'company', 'rows', 'summary', 'summaryWords', 'byMode', 'from', 'to', 'label'
        ))->setPaper('a4', 'portrait');

        $filename = 'cash-memos-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.pdf';
        return $pdf->download($filename);
    }

    /**
     * Bulk CSV — same data as the PDF, but flat for Excel / Tally import.
     * UTF-8 BOM so ₹ renders correctly on Indian Excel installs.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        [$from, $to, $label] = $this->resolveRange($request);

        $rows = $this->filteredQuery($company, $request, $from, $to)
            ->orderBy('memo_date')->orderBy('id')->get();

        $filename = 'cash-memos-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows, $company, $label, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

            // Context block
            csv_put($out, ["Cash Memo Statement (Purchase Vouchers)"]);
            csv_put($out, ["Company", $company->name . ($company->gstin ? ' (GSTIN: ' . $company->gstin . ')' : '')]);
            csv_put($out, ["Period", $label . ' [' . $from->format('d-M-Y') . ' to ' . $to->format('d-M-Y') . ']']);
            csv_put($out, ["Generated on", now()->format('d-M-Y H:i')]);
            csv_put($out, []);

            // Header row
            csv_put($out, [
                'S.No.', 'Date', 'Memo No.', 'Seller Name', 'Seller GSTIN', 'Seller State',
                'Items', 'Taxable (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'IGST (Rs.)',
                'Round Off', 'Grand Total (Rs.)', 'Payment Mode', 'Reference', 'Notes',
            ]);

            $i = 0;
            $totals = ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'grand' => 0];

            foreach ($rows as $m) {
                $i++;
                $totals['taxable'] += (float) $m->taxable_value;
                $totals['cgst']    += (float) $m->total_cgst;
                $totals['sgst']    += (float) $m->total_sgst;
                $totals['igst']    += (float) $m->total_igst;
                $totals['grand']   += (float) $m->grand_total;

                csv_put($out, [
                    $i,
                    $m->memo_date->format('d-M-Y'),
                    $m->memo_number,
                    $m->seller_name,
                    $m->seller_gstin,
                    $m->seller_state,
                    $m->items()->count(),
                    number_format((float) $m->taxable_value, 2, '.', ''),
                    number_format((float) $m->total_cgst, 2, '.', ''),
                    number_format((float) $m->total_sgst, 2, '.', ''),
                    number_format((float) $m->total_igst, 2, '.', ''),
                    number_format((float) $m->round_off, 2, '.', ''),
                    number_format((float) $m->grand_total, 2, '.', ''),
                    strtoupper((string) $m->payment_mode),
                    $m->reference_number,
                    str_replace(["\r", "\n"], ' ', (string) $m->notes),
                ]);
            }

            // Totals row
            csv_put($out, []);
            csv_put($out, [
                '', '', '', '', '', '', 'TOTAL',
                number_format($totals['taxable'], 2, '.', ''),
                number_format($totals['cgst'], 2, '.', ''),
                number_format($totals['sgst'], 2, '.', ''),
                number_format($totals['igst'], 2, '.', ''),
                '',
                number_format($totals['grand'], 2, '.', ''),
                '', '', '',
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * Apply the same search + date filters used by index() so a CA who
     * filtered on screen exports exactly what they were looking at.
     */
    private function filteredQuery($company, Request $request, $from, $to)
    {
        return $company->cashMemos()
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('memo_number', $s)
                    ->orWhereLiteralLike('seller_name', $s);
            }))
            ->whereBetween('memo_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
    }

    /**
     * Resolve the period to export. If the user filtered by from/to on the
     * index page, those win. Otherwise default to the current month — the
     * most common "send last month to my CA" case.
     */
    private function resolveRange(Request $request): array
    {
        $from = $request->date('from');
        $to = $request->date('to');

        if ($from && $to) {
            return [$from->startOfDay(), $to->endOfDay(), $from->format('d M Y') . ' – ' . $to->format('d M Y')];
        }
        if ($from) {
            $to = now();
            return [$from->startOfDay(), $to->endOfDay(), 'From ' . $from->format('d M Y')];
        }
        // Default: current month
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();
        return [$start, $end, $start->format('F Y')];
    }

    public function create(Request $request): View
    {
        $company = $request->user()->ensureCompany();
        $memo = new CashMemo([
            'memo_date' => now()->toDateString(),
            'payment_mode' => 'cash',
            'expense_category' => 'misc',
        ]);
        $items = [['description' => '', 'hsn_sac' => '', 'quantity' => 1, 'unit' => '', 'rate' => 0, 'amount' => 0]];
        $states = State::orderBy('name')->get(['id', 'name', 'code']);
        $nextMemoNumber = $company->nextCashMemoNumber();
        $gstRate = 0;

        // Made for money that left the bank: that day, that amount.
        $bankLine = \App\Models\BankStatementLine::waiting($request, $company->id, false);
        if ($bankLine) {
            $text = $bankLine->description . ' ' . $bankLine->reference;
            $memo->memo_date = $bankLine->txn_date->toDateString();
            $memo->payment_mode = match (\App\Services\BankSettlement::method($text)) { 'upi' => 'upi', 'cheque' => 'cheque', default => 'bank' };
            $memo->reference_number = mb_substr(trim((string) $bankLine->reference) ?: (string) \App\Services\BankSettlement::referenceIn((string) $bankLine->description), 0, 60);
            $items[0]['rate'] = $items[0]['amount'] = round((float) $bankLine->debit, 2);
        }

        // "Speak the cash memo": the seller, items and GST heard fill the form.
        // A memo carries one GST rate for all its lines.
        $spoken = SpokenBillController::draftFor($request, $company, 'cash_memo');
        if ($spoken) {
            $memo->seller_name = $spoken['customer']['name'];
            $items = collect($spoken['lines'])->map(fn ($l) => [
                'description' => $l['description'], 'hsn_sac' => (string) $l['hsn_sac'], 'quantity' => (float) $l['quantity'],
                'unit' => (string) $l['unit'], 'rate' => (float) $l['rate'], 'amount' => round((float) $l['quantity'] * (float) $l['rate'], 2),
            ])->all();
            $rates = collect($spoken['lines'])->pluck('gst_rate')->map(fn ($r) => (float) $r)->unique()->values();
            if ($spoken['gst']['said']) {
                $gstRate = (float) $spoken['gst']['rate'];
            } elseif ($rates->count() === 1 && collect($spoken['lines'])->every(fn ($l) => $l['product_id'])) {
                // Saved items that share one rate keep it; anything else waits for the user to pick.
                $gstRate = $rates->first();
            } else {
                // Unsaved items are read at 18%; a cash memo from a small seller
                // usually has no GST, so it opens at none. A price said as
                // "including GST" is then the line's price as it stands.
                foreach ($spoken['lines'] as $i => $l) {
                    if ($spoken['gst']['included'] && (float) $l['gst_rate'] > 0 && $l['amount_said'] !== null) {
                        $items[$i]['rate'] = round($l['amount_is'] === 'each' ? (float) $l['amount_said'] : (float) $l['amount_said'] / max((float) $l['quantity'], 0.001), 2);
                        $items[$i]['amount'] = round($items[$i]['rate'] * $items[$i]['quantity'], 2);
                    }
                }
                if ($rates->count() > 1) {
                    $spoken['notes'][] = 'A cash memo has one GST rate for all lines. Pick it in GST rate.';
                }
            }
            $spoken['picked_customer'] = null;
        }

        return view('finance.cash-memos.form', compact('company', 'memo', 'items', 'states', 'nextMemoNumber', 'gstRate', 'spoken', 'bankLine'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->validated($request);

        if ($company->isBooksLockedOn($data['memo_date'])) {
            return redirect()->back()->withInput()
                ->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. Cannot create a cash memo dated on or before that.");
        }

        return DB::transaction(function () use ($company, $user, $data, $request) {
            $company = $company->lockForUpdate()->find($company->id);
            $bankLine = \App\Models\BankStatementLine::claim($request, $company->id, false);

            // Compute money figures from line items + GST inputs
            $computed = $this->compute($data);

            // Create the linked expense first so the memo can store expense_id
            $expense = $company->expenses()->create([
                'user_id' => $user->id,
                'entry_date' => $data['memo_date'],
                'category' => $data['expense_category'] ?? 'misc',
                'vendor_name' => $data['seller_name'],
                'description' => 'Cash purchase from ' . $data['seller_name'],
                'amount' => $computed['taxable_value'],
                'gst_amount' => $computed['total_cgst'] + $computed['total_sgst'] + $computed['total_igst'],
                'itc_eligible' => $data['itc_eligible'],
                'payment_method' => $data['payment_mode'] ?? 'cash',
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            // A number the user typed is used as it is and the series does not
            // move. The number the form offered (or none) takes the next in the series.
            $memoNumber = $company->isOfferedCashMemoNumber($data['memo_number'] ?? null, $data['memo_date'])
                ? $company->bumpCashMemoCounter($data['memo_date'])
                : trim($data['memo_number']);

            $memo = $company->cashMemos()->create([
                'user_id' => $user->id,
                'memo_number' => $memoNumber,
                'memo_date' => $data['memo_date'],
                'seller_name' => $data['seller_name'],
                'seller_address' => $data['seller_address'] ?? null,
                'seller_gstin' => $data['seller_gstin'] ?? null,
                'seller_phone' => $data['seller_phone'] ?? null,
                'seller_state' => $data['seller_state'] ?? null,
                'subtotal' => $computed['subtotal'],
                'discount' => $computed['discount'],
                'taxable_value' => $computed['taxable_value'],
                'total_cgst' => $computed['total_cgst'],
                'total_sgst' => $computed['total_sgst'],
                'total_igst' => $computed['total_igst'],
                'round_off' => $computed['round_off'],
                'grand_total' => $computed['grand_total'],
                'amount_in_words' => NumberToWords::indianRupees($computed['grand_total']),
                'itc_eligible' => $data['itc_eligible'],
                'payment_mode' => $data['payment_mode'] ?? 'cash',
                'reference_number' => $data['reference_number'] ?? null,
                'expense_category' => $data['expense_category'] ?? 'misc',
                'notes' => $data['notes'] ?? null,
                'expense_id' => $expense->id,
            ]);

            foreach ($data['items'] as $idx => $row) {
                $memo->items()->create([
                    'sort_order' => $idx,
                    'description' => $row['description'],
                    'hsn_sac' => $row['hsn_sac'] ?? null,
                    'quantity' => $row['quantity'],
                    'unit' => $row['unit'] ?? null,
                    'rate' => $row['rate'],
                    'amount' => (float) $row['quantity'] * (float) $row['rate'],
                ]);
            }

            // Back-fill expense with the cash_memo_id now that memo exists
            $expense->update(['cash_memo_id' => $memo->id]);

            AuditLog::record('cash_memo.created',
                "Cash Memo {$memoNumber} · ₹" . inr($memo->grand_total) . " · " . $memo->seller_name,
                $memo
            );

            $note = '';
            if ($bankLine) {
                // Matched only when the memo is for the money that left the bank.
                $same = abs((float) $memo->grand_total - (float) $bankLine->debit) <= 1;
                if ($same) {
                    app(\App\Services\BankReconciler::class)->match($bankLine, $expense);
                }
                $note = $same ? ' The bank line is matched.' : ' The bank line of ₹' . inr((float) $bankLine->debit) . ' was not matched, because the memo is for a different amount.';
            }

            return redirect()->route('finance.cash-memos.show', $memo)
                ->with('status', "Cash memo {$memoNumber} created and added to expenses." . $note);
        });
    }

    public function show(Request $request, CashMemo $cashMemo): View
    {
        abort_unless($cashMemo->user_id === $request->user()->id, 403);
        $cashMemo->load(['items', 'company.state']);
        return view('finance.cash-memos.show', ['memo' => $cashMemo]);
    }

    public function edit(Request $request, CashMemo $cashMemo): View
    {
        abort_unless($cashMemo->user_id === $request->user()->id, 403);
        $company = $request->user()->ensureCompany();
        $cashMemo->load('items');

        // Reconstruct the form's GST inputs (rate + intra/inter) from the stored split.
        $isInterstate = (float) $cashMemo->total_igst > 0 ? 1 : 0;
        $gstRate = $cashMemo->gstRate();

        $items = $cashMemo->items->map(fn ($i) => [
            'description' => $i->description,
            'hsn_sac' => $i->hsn_sac,
            'quantity' => (float) $i->quantity,
            'unit' => $i->unit,
            'rate' => (float) $i->rate,
            'amount' => (float) $i->amount,
        ])->all();

        $states = State::orderBy('name')->get(['id', 'name', 'code']);

        return view('finance.cash-memos.form', [
            'company' => $company,
            'memo' => $cashMemo,
            'items' => $items,
            'states' => $states,
            'nextMemoNumber' => $cashMemo->memo_number,
            'isEdit' => true,
            'gstRate' => $gstRate,
            'isInterstate' => $isInterstate,
            'discount' => (float) $cashMemo->discount,
        ]);
    }

    public function update(Request $request, CashMemo $cashMemo): RedirectResponse
    {
        abort_unless($cashMemo->user_id === $request->user()->id, 403);
        $company = $cashMemo->company;
        $data = $this->validated($request, $cashMemo->id, $cashMemo->company_id);

        // Books-lock guards BOTH the existing date and the new date.
        if ($company->isBooksLockedOn($cashMemo->memo_date) || $company->isBooksLockedOn($data['memo_date'])) {
            return redirect()->back()->withInput()
                ->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This cash memo cannot be edited.");
        }

        $cashMemo = app(CashMemoBook::class)->update($cashMemo, $data);

        return redirect()->route('finance.cash-memos.show', $cashMemo)
            ->with('status', "Cash memo {$cashMemo->memo_number} updated.");
    }

    public function pdf(Request $request, CashMemo $cashMemo): Response
    {
        abort_unless($cashMemo->user_id === $request->user()->id, 403);
        $cashMemo->load(['items', 'company.state']);

        $pdf = Pdf::loadView('finance.cash-memos.pdf', ['memo' => $cashMemo])
            ->setPaper('a4');

        $safeNumber = preg_replace('/[^A-Za-z0-9._-]/', '-', $cashMemo->memo_number);
        return $pdf->download('cash-memo-' . $safeNumber . '.pdf');
    }

    public function destroy(Request $request, CashMemo $cashMemo): RedirectResponse
    {
        abort_unless($cashMemo->user_id === $request->user()->id, 403);

        $company = $cashMemo->company;
        if ($company->isBooksLockedOn($cashMemo->memo_date)) {
            return redirect()->back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This cash memo cannot be deleted.");
        }

        $auditSnapshot = $cashMemo->only(['memo_number', 'memo_date', 'seller_name', 'grand_total', 'expense_id']);

        DB::transaction(function () use ($cashMemo) {
            // Delete linked expense too — they're a single accounting entry
            if ($cashMemo->expense_id) {
                Expense::where('id', $cashMemo->expense_id)->delete();
            }
            $cashMemo->delete();
        });

        AuditLog::record('cash_memo.deleted',
            "Cash Memo {$auditSnapshot['memo_number']} deleted · ₹" . inr($auditSnapshot['grand_total']) . " · " . $auditSnapshot['seller_name'],
            null,
            $auditSnapshot
        );

        return redirect()->route('finance.cash-memos.index')->with('status', 'Cash memo deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null, ?int $companyId = null): array
    {
        // The memo's own business when editing (it need not be the open one).
        $companyId ??= $request->user()->ensureCompany()->id;

        $data = $request->validate(app(CashMemoBook::class)->rules($companyId, $ignoreId));

        // ITC eligibility: checkbox defaults to ticked in the form, so an
        // absent value means the user unticked it (blocked credit per §17(5)).
        $data['itc_eligible'] = $request->boolean('itc_eligible') && ! $request->user()->ensureCompany()->composition_dealer;

        return $data;
    }

    /** Derive subtotal, discount, GST split, round-off, grand total from form input. */
    private function compute(array $data): array
    {
        return app(CashMemoBook::class)->compute($data);
    }
}
