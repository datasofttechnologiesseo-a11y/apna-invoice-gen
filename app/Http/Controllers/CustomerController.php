<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\State;
use App\Rules\ValidGstin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        $owedOnly = $request->boolean('owing');
        $sort = $request->query('sort') === 'outstanding' ? 'outstanding' : 'name';
        $owing = fn ($q) => $q->whereIn('status', ['final', 'partially_paid'])->where('balance', '>', 0);
        $today = \App\Models\Invoice::todayInIndia();

        $customers = $company->customers()
            ->with('state')
            // What each customer owes: the unpaid balance of their issued
            // invoices, the same figure as the ledger and Receivables aging.
            ->withSum(['invoices as outstanding' => fn ($q) => $q->whereIn('status', ['final', 'partially_paid'])], 'balance')
            // The oldest unpaid due date already past, for "overdue n days".
            ->withMin(['invoices as oldest_overdue_due' => fn ($q) => $owing($q)
                ->whereRaw('DATE(' . \App\Models\Invoice::DUE_ON_SQL . ') < ?', [$today])], \Illuminate\Support\Facades\DB::raw(\App\Models\Invoice::DUE_ON_SQL))
            // Customer::scopeSearch - name, mobile, email or GSTIN, and the
            // same definition the invoice list searches customers by.
            ->when($request->search, fn ($q, $s) => $q->search($s))
            ->when($owedOnly, fn ($q) => $q->whereHas('invoices', $owing))
            ->when($sort === 'outstanding', fn ($q) => $q->orderByDesc('outstanding'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        // The collections line above the list: every customer of this
        // business, whatever the search or filter.
        $receivable = $company->invoices()
            ->whereNotNull('customer_id')
            ->where(fn ($q) => $owing($q))
            ->selectRaw('COALESCE(SUM(balance), 0) as total, COUNT(DISTINCT customer_id) as customers')
            ->toBase()->first();
        $collections = ['total' => (float) $receivable->total, 'customers' => (int) $receivable->customers];

        return view('customers.index', compact('customers', 'company', 'collections', 'owedOnly', 'sort', 'today'));
    }

    public function create(): View
    {
        $customer = new Customer(['country' => 'India']);
        $states = State::orderBy('name')->get();
        return view('customers.edit', compact('customer', 'states'));
    }

    /**
     * Customer ledger — every invoice + payment + balance for one customer.
     * What a CA opens first when reconciling a customer's account.
     */
    public function ledger(Request $request, Customer $customer): View
    {
        $company = $request->user()->ensureCompany();
        abort_unless($customer->company_id === $company->id, 403);

        return view('customers.ledger', $this->ledgerData($request, $company, $customer));
    }

    /**
     * The statement as a PDF, for the customer: same entries, same period.
     * ?inline=1 opens it in the browser to print.
     */
    public function ledgerPdf(Request $request, Customer $customer): \Symfony\Component\HttpFoundation\Response
    {
        $company = $request->user()->ensureCompany();
        abort_unless($customer->company_id === $company->id, 403);

        $data = $this->ledgerData($request, $company, $customer);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('customers.ledger-pdf', $data)->setPaper('a4');
        \App\Support\PdfPages::numbered($pdf, 'Statement of account · ' . $customer->name);
        $name = 'statement-' . (\Illuminate\Support\Str::slug($customer->name) ?: $customer->id)
            . ($data['from'] ? '-' . $data['from']->format('Ymd') . '-' . $data['to']->format('Ymd') : '') . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    /**
     * Ledger entries for a customer, optionally for a period (?from, ?to):
     * everything before the period is carried in as the opening balance, so
     * the closing balance is the same whatever period is picked. Also what
     * the app's ledger (Api\CustomerController) is built from.
     */
    public function ledgerData(Request $request, \App\Models\Company $company, Customer $customer): array
    {
        $customer->load('state');
        $parse = function ($v) {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $parse($request->query('from'));
        $to = $parse($request->query('to'));
        if ($from && ! $to) {
            $to = \Illuminate\Support\Carbon::parse(\App\Models\Invoice::todayInIndia());
        }
        if ($to && ! $from) {
            $from = \Illuminate\Support\Carbon::create(2017, 7, 1);
        }
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $invoices = $customer->invoices()
            ->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->with(['payments', 'creditNotes']) // read per invoice below
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();

        $totals = [
            'invoiced' => (float) $invoices->sum('grand_total'),
            'received' => (float) $invoices->sum('paid_amount'),
            'credited' => (float) $invoices->sum('credited_amount'),
        ];
        // Advances received before the invoice: a credit when received; the
        // receipt booked on the invoice when one is adjusted is not new money.
        $advances = $this->advanceLedger($customer, $invoices);
        $totals['received'] += $advances['open'];
        // Opening balance: what the customer owed when the books started here.
        $ob = $this->openingLedger($customer);
        $totals['invoiced'] += $ob['amount'];
        $totals['received'] += $ob['paid'];
        $totals['outstanding'] = $totals['invoiced'] - $totals['received'] - $totals['credited'];

        // Build a chronological ledger of debits (invoices) and credits (payments + credit notes)
        $entries = collect($advances['entries'])->concat($ob['entries']);
        foreach ($invoices as $inv) {
            $entries->push([
                'date' => $inv->invoice_date,
                'type' => 'invoice',
                'ref' => $inv->invoice_number,
                'particulars' => $inv->isDebitNote() ? 'Debit note raised' : 'Invoice raised',
                'debit' => (float) $inv->grand_total,
                'credit' => 0.0,
                'invoice' => $inv,
            ]);
            foreach ($inv->payments as $p) {
                if (isset($advances['skip'][$p->id])) {
                    continue;
                }
                $refund = (float) $p->amount < 0;
                $entries->push([
                    'date' => $p->received_at ?? $p->created_at,
                    'type' => $refund ? 'refund' : 'payment',
                    'ref' => $refund ? $p->receipt_number : ($p->reference_number ?: 'Payment'),
                    'particulars' => ($refund ? 'Refund paid · ' : 'Payment received · ') . strtoupper($p->method ?? 'received'),
                    'debit' => $refund ? abs((float) $p->amount) : 0.0,
                    'credit' => $refund ? 0.0 : (float) $p->amount,
                ]);
            }
            foreach ($inv->creditNotes as $cn) {
                $entries->push([
                    'date' => $cn->credit_note_date,
                    'type' => 'credit_note',
                    'ref' => $cn->credit_note_number,
                    'particulars' => 'Credit note · ' . $cn->reasonLabel(),
                    'debit' => 0.0,
                    'credit' => (float) $cn->amount,
                ]);
            }
        }
        // Same day: the invoice first, then what settles it (credit note,
        // then payment). Sorting the type names alphabetically put a credit
        // note before its own invoice and the running balance went negative.
        $typeOrder = ['opening' => -1, 'invoice' => 0, 'credit_note' => 1, 'payment' => 2, 'advance' => 2, 'refund' => 3];
        $day = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
        $entries = $entries->sortBy([
            fn ($a, $b) => strcmp($day($a['date']), $day($b['date'])),
            fn ($a, $b) => ($typeOrder[$a['type']] ?? 9) <=> ($typeOrder[$b['type']] ?? 9),
        ])->values();

        // A period: what came before is the opening balance, and the totals
        // are the period's own.
        $opening = 0.0;
        if ($from) {
            $before = $entries->filter(fn ($e) => $day($e['date']) < $from->toDateString());
            $opening = round($before->sum(fn ($e) => $e['debit'] - $e['credit']), 2);
            $entries = $entries->filter(fn ($e) => $day($e['date']) >= $from->toDateString() && $day($e['date']) <= $to->toDateString())->values();
            $totals = [
                'invoiced' => round($entries->sum('debit'), 2),
                'received' => round($entries->whereIn('type', ['payment', 'advance'])->sum('credit'), 2),
                'credited' => round($entries->where('type', 'credit_note')->sum('credit'), 2),
            ];
            $totals['outstanding'] = round($opening + $totals['invoiced'] - $totals['received'] - $totals['credited'], 2);
        }
        $totals['opening'] = $opening;

        // Running balance
        $running = $opening;
        foreach ($entries as $i => $e) {
            $running += ($e['debit'] - $e['credit']);
            $entries[$i] = array_merge($e, ['balance' => $running]);
        }

        $openAdvances = $advances['list'];
        $openingBalance = $ob['panel'];

        return compact('customer', 'company', 'entries', 'totals', 'from', 'to', 'openAdvances', 'openingBalance');
    }

    /**
     * Ledger lines for the customer's opening balance and money received
     * against it, and what the ledger page shows to record more.
     *
     * @return array{entries: list<array>, amount: float, paid: float, panel: ?array}
     */
    private function openingLedger(Customer $customer): array
    {
        if (! \App\Services\OpeningBalances::available() || (float) $customer->opening_balance <= 0) {
            return ['entries' => [], 'amount' => 0.0, 'paid' => 0.0, 'panel' => null];
        }
        $service = app(\App\Services\OpeningBalances::class);
        $payments = $service->payments($customer);
        $entries = [[
            'date' => $customer->opening_balance_on ?? $customer->created_at,
            'type' => 'opening',
            'ref' => 'Opening',
            'particulars' => 'Opening balance (owed when the books started here)',
            'debit' => (float) $customer->opening_balance,
            'credit' => 0.0,
        ]];
        foreach ($payments as $p) {
            $entries[] = [
                'date' => $p->paid_on,
                'type' => 'payment',
                'ref' => $p->reference_number ?: 'Receipt',
                'particulars' => 'Payment received · ' . strtoupper((string) $p->method) . ' · against opening balance',
                'debit' => 0.0,
                'credit' => (float) $p->amount,
            ];
        }

        return [
            'entries' => $entries,
            'amount' => (float) $customer->opening_balance,
            'paid' => (float) $payments->sum('amount'),
            'panel' => ['due' => $service->due($customer), 'payments' => $payments, 'amount' => (float) $customer->opening_balance],
        ];
    }

    /**
     * Ledger lines for advances received from the customer (receipt
     * vouchers), the payment ids on invoices that only adjust one, and what
     * is still unadjusted.
     *
     * @return array{entries: list<array>, skip: array<int, true>, open: float, list: \Illuminate\Support\Collection}
     */
    private function advanceLedger(Customer $customer, $invoices): array
    {
        $none = ['entries' => [], 'skip' => [], 'open' => 0.0, 'list' => collect()];
        if (! \App\Services\CustomerAdvances::available()) {
            return $none;
        }
        $all = \App\Models\CustomerAdvance::where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->with(\App\Services\CustomerAdvances::refundsAvailable() ? ['adjustments', 'refunds'] : ['adjustments'])
            ->orderBy('received_on')->orderBy('id')->get();
        if ($all->isEmpty()) {
            return $none;
        }
        $entries = $all->map(fn ($a) => [
            'date' => $a->received_on,
            'type' => 'advance',
            'ref' => $a->voucher_number,
            'particulars' => 'Advance received · ' . strtoupper((string) $a->method),
            'debit' => 0.0,
            'credit' => (float) $a->amount,
        ])->all();
        $refunded = 0.0;
        if (\App\Services\CustomerAdvances::refundsAvailable()) {
            foreach ($all->flatMap(fn ($a) => $a->refunds) as $r) {
                $entries[] = [
                    'date' => $r->refunded_on,
                    'type' => 'refund',
                    'ref' => $r->voucher_number,
                    'particulars' => 'Advance refunded · ' . strtoupper((string) $r->method),
                    'debit' => (float) $r->amount,
                    'credit' => 0.0,
                ];
                $refunded += (float) $r->amount;
            }
        }
        // Only receipts on the invoices listed here (issued ones); an advance
        // adjusted against an invoice later cancelled stays a credit as booked.
        $paymentIds = $invoices->flatMap(fn ($inv) => $inv->payments->pluck('id'))->all();
        $skip = $all->flatMap(fn ($a) => $a->adjustments->pluck('payment_id'))->filter()
            ->filter(fn ($id) => in_array($id, $paymentIds, true))
            ->mapWithKeys(fn ($id) => [$id => true])->all();
        $adjustedHere = $all->flatMap(fn ($a) => $a->adjustments)->filter(fn ($j) => isset($skip[$j->payment_id]))->sum('amount');

        return [
            'entries' => $entries,
            'skip' => $skip,
            // Advance money not already inside the invoices' paid amounts.
            'open' => round((float) $all->sum('amount') - (float) $adjustedHere - $refunded, 2),
            'list' => $all->filter(fn ($a) => $a->remaining() > 0.004)->values(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        $data = $this->validated($request);
        $data['company_id'] = $company->id;
        $data = array_merge($data, app(\App\Services\OpeningBalances::class)->fieldsFor(null, $request->only('opening_balance', 'opening_balance_on')));
        $customer = $user->customers()->create($data);
        return redirect()->route('customers.index')->with('status', "Customer '{$customer->name}' added to {$company->name}.")
            ->with('status_action', ['label' => 'Create an invoice for ' . $customer->name, 'href' => route('invoices.create', ['customer_id' => $customer->id])]);
    }

    /**
     * JSON endpoint for the inline "+ New customer" modal on invoice/quotation
     * forms. Lets the user add a customer without leaving the page (no refresh,
     * no lost data). Returns the new customer payload so the frontend can
     * inject it into the dropdown and select it immediately.
     *
     * The validation is intentionally a subset of `validated()` — the modal
     * only collects the fields needed for a GST-compliant invoice (name,
     * state, optional GSTIN/phone/email). The user can fill address etc.
     * later via the full edit page if needed.
     */
    public function quickStore(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gstin' => ['nullable', 'string', new ValidGstin($request->input('state_id') ? (int) $request->input('state_id') : null)],
            'state_id' => ['required', 'exists:states,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        // Quick-add has no country box: a customer put in "Foreign Country"
        // (GST code 96) is abroad, not in India - edit the country later.
        $data['country'] = \App\Models\State::whereKey($data['state_id'])->value('gst_code') === '96' ? 'Outside India' : 'India';
        $data['company_id'] = $company->id;
        $customer = $user->customers()->create($data);
        $customer->load('state');

        return response()->json([
            'id' => $customer->id,
            'name' => $customer->name,
            'gstin' => $customer->gstin,
            // A number, not the text the form sent: the invoice form compares
            // it with the business's state to choose CGST/SGST or IGST.
            'state_id' => (int) $customer->state_id,
            'state_name' => $customer->state?->name,
            'state_gst_code' => $customer->state?->gst_code,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'has_gstin' => ! empty($customer->gstin),
            'message' => "Customer '{$customer->name}' added.",
        ], 201);
    }

    public function edit(Request $request, Customer $customer): View
    {
        abort_unless($customer->user_id === $request->user()->id, 403);
        $states = State::orderBy('name')->get();
        return view('customers.edit', compact('customer', 'states'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->user_id === $request->user()->id, 403);

        $data = $this->validated($request);
        $data = array_merge($data, app(\App\Services\OpeningBalances::class)->fieldsFor($customer, $request->only('opening_balance', 'opening_balance_on')));
        $customer->update($data);
        return redirect()->route('customers.index')->with('status', "Customer '{$customer->name}' updated.");
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->user_id === $request->user()->id, 403);

        if ($blocker = $customer->deletionBlocker()) {
            return back()->withErrors(['customer' => $blocker]);
        }

        $customer->delete();
        return redirect()->route('customers.index')->with('status', 'Customer deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gstin' => ['nullable', 'string', new ValidGstin($request->input('state_id') ? (int) $request->input('state_id') : null, $request->route('customer')?->gstin)],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_id' => ['required', 'exists:states,id'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'country' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            // Blank = the business's usual payment terms.
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ] + \App\Services\OpeningBalances::rules());
        unset($data['opening_balance'], $data['opening_balance_on']);

        return $data;
    }
}
