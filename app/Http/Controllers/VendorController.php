<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\State;
use App\Models\Vendor;
use App\Rules\ValidGstin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VendorController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        $vendors = $company->vendors()
            ->with('state:id,name,gst_code')
            ->withSum(['purchaseBills as payable' => fn ($q) => $q->where('balance', '>', 0)], 'balance')
            ->withCount('purchaseBills')
            ->when($request->search, fn ($q, $s) => $q->search($s))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('vendors.index', compact('company', 'vendors'));
    }

    public function create(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        return view('vendors.form', [
            'company' => $company,
            'vendor' => new Vendor(['country' => 'India']),
            'states' => State::orderBy('name')->get(),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->validated($request);
        $data = array_merge($data, app(\App\Services\OpeningBalances::class)->fieldsFor(null, $request->only('opening_balance', 'opening_balance_on')));

        $vendor = $company->vendors()->create(array_merge($data, ['user_id' => $user->id]));

        AuditLog::record('vendor.created', "Vendor {$vendor->name} added", $vendor);

        // Quick-add from the purchase bill form: hand back the row so the
        // form can select it without a reload.
        if ($request->expectsJson()) {
            return response()->json([
                'id' => $vendor->id,
                'name' => $vendor->name,
                'gstin' => $vendor->gstin,
                // Cast: the request value is a string until the model is reloaded,
                // and the form compares it with the company's integer state id.
                'state_id' => $vendor->state_id ? (int) $vendor->state_id : null,
                'state_name' => $vendor->state?->name,
            ], 201);
        }

        return redirect()->route('vendors.index')->with('status', "Vendor {$vendor->name} added.")
            ->with('status_action', ['label' => 'Enter a purchase invoice from ' . $vendor->name, 'href' => route('purchases.create', ['vendor_id' => $vendor->id])]);
    }

    public function edit(Request $request, Vendor $vendor): View
    {
        $this->authorizeVendor($request, $vendor);

        return view('vendors.form', [
            'company' => $vendor->company,
            'vendor' => $vendor,
            'states' => State::orderBy('name')->get(),
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $this->authorizeVendor($request, $vendor);
        $data = $this->validated($request);
        $vendor->update(array_merge($data, app(\App\Services\OpeningBalances::class)->fieldsFor($vendor, $request->only('opening_balance', 'opening_balance_on'))));

        return redirect()->route('vendors.index')->with('status', "Vendor {$vendor->name} updated.");
    }

    public function destroy(Request $request, Vendor $vendor): RedirectResponse
    {
        $this->authorizeVendor($request, $vendor);

        if ($vendor->purchaseBills()->exists()) {
            return back()->with('error', "{$vendor->name} has purchase invoices on record and cannot be deleted. Delete those purchase invoices first.");
        }

        $name = $vendor->name;
        $vendor->delete();

        return redirect()->route('vendors.index')->with('status', "Vendor {$name} deleted.");
    }

    /**
     * The vendor's account in your books: their invoices, your payments and
     * their credit and debit notes, with a running balance. Mirrors the
     * customer ledger (CustomerController::ledger).
     */
    public function ledger(Request $request, Vendor $vendor): View
    {
        $this->authorizeVendor($request, $vendor);

        return view('vendors.ledger', $this->ledgerData($request, $vendor));
    }

    /** The ledger as a PDF; ?inline=1 opens it in the browser to print. */
    public function ledgerPdf(Request $request, Vendor $vendor): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeVendor($request, $vendor);

        $data = $this->ledgerData($request, $vendor);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendors.ledger-pdf', $data)->setPaper('a4');
        $name = 'vendor-ledger-' . (\Illuminate\Support\Str::slug($vendor->name) ?: $vendor->id)
            . ($data['from'] ? '-' . $data['from']->format('Ymd') . '-' . $data['to']->format('Ymd') : '') . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    /**
     * Ledger entries for a vendor, optionally for a period (?from, ?to).
     * Everything before the period is carried in as the opening balance, so
     * the closing balance is the same whatever period is picked.
     *
     * The vendor's side of the account: their invoice and debit notes are
     * credits (you owe them more), your payments and their credit notes are
     * debits. A balance in credit (Cr) is what you owe the vendor.
     */
    private function ledgerData(Request $request, Vendor $vendor): array
    {
        $vendor->load('state');
        $company = $vendor->company;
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
            $to = now('Asia/Kolkata')->startOfDay();
        }
        if ($to && ! $from) {
            $from = \Illuminate\Support\Carbon::create(2017, 7, 1);
        }
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $notesAvailable = \App\Models\SupplierNote::available();
        $bills = $vendor->purchaseBills()
            ->with($notesAvailable ? ['payments', 'supplierNotes'] : ['payments'])
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get();

        $entries = collect();
        // Opening balance: what was owed to the vendor when the books started here.
        $openingBalance = null;
        if (\App\Services\OpeningBalances::available() && (float) $vendor->opening_balance > 0) {
            $service = app(\App\Services\OpeningBalances::class);
            $obPayments = $service->payments($vendor);
            $entries->push([
                'date' => $vendor->opening_balance_on ?? $vendor->created_at,
                'type' => 'opening',
                'ref' => 'Opening',
                'particulars' => 'Opening balance (owed when the books started here)',
                'debit' => 0.0,
                'credit' => (float) $vendor->opening_balance,
            ]);
            foreach ($obPayments as $p) {
                $entries->push([
                    'date' => $p->paid_on,
                    'type' => 'payment',
                    'ref' => $p->reference_number ?: 'Payment',
                    'particulars' => 'Payment made · ' . (config('payment_methods.methods.' . $p->method . '.label') ?? strtoupper((string) $p->method)) . ' · against opening balance',
                    'debit' => (float) $p->amount,
                    'credit' => 0.0,
                ]);
            }
            $openingBalance = ['due' => $service->due($vendor), 'payments' => $obPayments, 'amount' => (float) $vendor->opening_balance];
        }
        foreach ($bills as $bill) {
            $entries->push([
                'date' => $bill->bill_date,
                'type' => 'bill',
                'ref' => $bill->bill_number,
                'particulars' => 'Purchase invoice' . ($bill->isRegularType() ? '' : ' · ' . $bill->typeLabel()),
                'debit' => 0.0,
                'credit' => (float) $bill->grand_total,
                'bill' => $bill,
            ]);
            foreach ($bill->payments as $p) {
                $entries->push([
                    'date' => $p->paid_on,
                    'type' => 'payment',
                    'ref' => $p->reference_number ?: 'PV-' . str_pad((string) $p->id, 5, '0', STR_PAD_LEFT),
                    'particulars' => 'Payment made · ' . (config('payment_methods.methods.' . $p->method . '.label') ?? strtoupper((string) $p->method))
                        . ' · against ' . $bill->bill_number,
                    'debit' => (float) $p->amount,
                    'credit' => 0.0,
                    'bill' => $bill,
                ]);
            }
            foreach ($notesAvailable ? $bill->supplierNotes : [] as $n) {
                $entries->push([
                    'date' => $n->note_date,
                    'type' => $n->isCredit() ? 'credit_note' : 'debit_note',
                    'ref' => $n->note_number,
                    'particulars' => $n->kindLabel() . ' · ' . $n->reasonLabel() . ' · against ' . $bill->bill_number,
                    'debit' => $n->isCredit() ? (float) $n->amount : 0.0,
                    'credit' => $n->isCredit() ? 0.0 : (float) $n->amount,
                    'bill' => $bill,
                ]);
            }
        }
        // Same day: the invoice first, then the notes on it, then payments.
        $typeOrder = ['opening' => -1, 'bill' => 0, 'debit_note' => 1, 'credit_note' => 2, 'payment' => 3];
        $day = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
        $entries = $entries->sortBy([
            fn ($a, $b) => strcmp($day($a['date']), $day($b['date'])),
            fn ($a, $b) => ($typeOrder[$a['type']] ?? 9) <=> ($typeOrder[$b['type']] ?? 9),
        ])->values();

        $opening = 0.0;
        if ($from) {
            $before = $entries->filter(fn ($e) => $day($e['date']) < $from->toDateString());
            $opening = round($before->sum(fn ($e) => $e['credit'] - $e['debit']), 2);
            $entries = $entries->filter(fn ($e) => $day($e['date']) >= $from->toDateString() && $day($e['date']) <= $to->toDateString())->values();
        }
        $totals = [
            'opening' => $opening,
            'billed' => round($entries->whereIn('type', ['bill', 'opening'])->sum('credit'), 2),
            'paid' => round($entries->where('type', 'payment')->sum('debit'), 2),
            'credit_notes' => round($entries->where('type', 'credit_note')->sum('debit'), 2),
            'debit_notes' => round($entries->where('type', 'debit_note')->sum('credit'), 2),
        ];
        $totals['debits'] = round($totals['paid'] + $totals['credit_notes'], 2);
        $totals['credits'] = round($totals['billed'] + $totals['debit_notes'], 2);
        $totals['closing'] = round($opening + $totals['credits'] - $totals['debits'], 2);

        $running = $opening;
        foreach ($entries as $i => $e) {
            $running = round($running + $e['credit'] - $e['debit'], 2);
            $entries[$i] = array_merge($e, ['balance' => $running]);
        }

        return compact('vendor', 'company', 'entries', 'totals', 'from', 'to', 'openingBalance');
    }

    private function authorizeVendor(Request $request, Vendor $vendor): void
    {
        abort_unless($vendor->user_id === $request->user()->id, 403);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'gstin' => ['nullable', 'string', 'max:15', new ValidGstin($request->input('state_id') ? (int) $request->input('state_id') : null, $request->route('vendor')?->gstin)],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'country' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + \App\Services\OpeningBalances::rules());
        unset($data['opening_balance'], $data['opening_balance_on']);

        $data['country'] = $data['country'] ?? 'India';
        // State left blank but a GSTIN given: the GSTIN says where they are,
        // and that decides IGST vs CGST + SGST on every purchase from them.
        if (! empty($data['gstin'])) {
            $data['gstin'] = strtoupper(trim($data['gstin']));
            if (empty($data['state_id'])) {
                $data['state_id'] = \App\Models\State::where('gst_code', substr($data['gstin'], 0, 2))->value('id');
            }
        }

        return $data;
    }
}
