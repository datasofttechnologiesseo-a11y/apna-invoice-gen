<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\State;
use App\Services\InvoiceCalculator;
use App\Services\Reminders\ReminderService;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceCalculator $calculator) {}

    /**
     * Parse a ?from / ?to query value into a date, or null.
     *
     * Returns null for anything unparseable rather than throwing: these come
     * off links, bookmarks and hand-edited URLs, and a mistyped date should
     * quietly widen the list, not 500 the invoice page.
     */
    private function parseFilterDate(?string $value): ?\Illuminate\Support\Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        // One set of filters for the list, its status chips and its totals:
        // the chips count within the same search and dates, so "Overdue 3"
        // means three of the invoices this search would show.
        $today = Invoice::todayInIndia();
        $filtered = function (?string $status) use ($company, $request, $today) {
            return $company->invoices()
                ->when($status, function ($q, $s) use ($today) {
                    // "outstanding" and "overdue" are views, not stored statuses:
                    // issued invoices with money still owed (and past the due date).
                    if ($s === 'outstanding' || $s === 'overdue') {
                        $q->whereIn('status', ['final', 'partially_paid'])->where('balance', '>', 0);

                        return $s === 'overdue' ? $q->overdueOn($today) : $q;
                    }
                    if ($s === 'paid') {
                        // Credited in full is not paid: nothing was received.
                        return $q->where('status', 'paid')->where('paid_amount', '>', 0);
                    }

                    return $q->where('status', $s);
                })
                // Invoice::scopeSearch, shared with the search box's typeahead.
                ->when($request->search, fn ($q, $s) => $q->search($s))
                // ?from / ?to bound the list by invoice date. Unparseable input is ignored.
                ->when($this->parseFilterDate($request->query('from')), fn ($q, $d) => $q->whereDate('invoice_date', '>=', $d->toDateString()))
                ->when($this->parseFilterDate($request->query('to')), fn ($q, $d) => $q->whereDate('invoice_date', '<=', $d->toDateString()));
        };

        $status = is_string($request->status) ? $request->status : null;
        $invoices = $filtered($status)
            ->with(['customer', 'company'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $chipCounts = [];
        foreach (['' => null, 'draft' => 'draft', 'outstanding' => 'outstanding', 'overdue' => 'overdue', 'paid' => 'paid', 'cancelled' => 'cancelled'] as $key => $s) {
            $chipCounts[$key] = $filtered($s)->count();
        }
        // Totals of everything the filter matches, not just this page. Only
        // issued invoices are billed and owed: a draft is not a bill yet and a
        // cancelled one is not owed, so neither adds to Total or To receive
        // (the same figure the Unpaid tab, Customers and the dashboard show).
        // On the Drafts tab the total is what the drafts add up to.
        $billed = $status === 'draft' ? "status = 'draft'" : "status NOT IN ('draft', 'cancelled')";
        $listTotals = $filtered($status)->toBase()
            ->selectRaw("COUNT(*) as n, COALESCE(SUM(CASE WHEN {$billed} THEN grand_total ELSE 0 END), 0) as total, COALESCE(SUM(CASE WHEN status IN ('final', 'partially_paid') AND balance > 0 THEN balance ELSE 0 END), 0) as balance")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('final', 'partially_paid') AND balance > 0 AND DATE(" . Invoice::DUE_ON_SQL . ') < ? THEN balance ELSE 0 END), 0) as overdue', [$today])
            ->first();

        // Section-tab stats — total + a "needs attention" sub-stat per doc
        // type. Two extra count() queries; cheap and lets the tab strip show
        // useful info ("3 outstanding", "4 this month") without nav.
        $salesStats = [
            'invoices' => [
                'total' => $company->invoices()->count(),
                // Outstanding = finalised but unpaid (or partially paid)
                'open' => $company->invoices()
                    ->whereIn('status', ['final', 'partially_paid'])
                    ->where('balance', '>', 0)
                    ->count(),
            ],
            'purchases' => [
                'total' => $company->purchaseBills()->count(),
                // Unpaid = still owed to vendors, the purchase-side "outstanding".
                'unpaid' => $company->purchaseBills()->where('balance', '>', 0)->count(),
            ],
        ];

        return view('invoices.index', compact('invoices', 'company', 'salesStats', 'chipCounts', 'listTotals'));
    }

    public function templatePreview(Request $request, string $template): Response|RedirectResponse
    {
        $templates = config('invoice_templates');
        abort_unless(isset($templates[$template]), 404);
        $tpl = $templates[$template];

        $user = $request->user();
        $company = $user->ensureCompany();

        // Build an ephemeral invoice for preview (not saved).
        // Templates now start with a blank items row to avoid confusion when
        // the user clicks "Use this template", but a preview PDF with zero
        // amounts would be misleading — so we inject one clearly-labelled
        // SAMPLE row just for the rendered preview.
        $calc = app(\App\Services\InvoiceCalculator::class);
        $isInterstate = false; // Preview uses same-state customer
        $previewItems = [[
            'description' => 'Sample item',
            'hsn_sac' => '998313',
            'quantity' => 1,
            'unit' => 'unit',
            'rate' => 10000,
            'gst_rate' => $tpl['items'][0]['gst_rate'] ?? 18,
        ]];
        $result = $calc->recalculate(new Invoice(), $previewItems, $isInterstate);

        $fakeState = $company->state ?? State::first();
        // Build a sample GSTIN whose first two digits match the customer's state
        // code, so the rendered preview is internally consistent (a careful
        // reader noticing a 27-prefix GSTIN on a Haryana customer would think
        // the template is buggy).
        $sampleStateCode = str_pad((string) ($fakeState?->gst_code ?? '27'), 2, '0', STR_PAD_LEFT);
        $sampleGstin = $sampleStateCode . 'ABCDE1234F1Z5';

        $fakeCustomer = new Customer([
            'name' => 'Sample Customer Pvt. Ltd.',
            'gstin' => $sampleGstin,
            'address_line1' => '123 Demo Street',
            'address_line2' => 'Sample Area',
            'city' => $fakeState?->name ? explode(' ', $fakeState->name)[0] : 'Sample City',
            'state_id' => $fakeState?->id,
            'postal_code' => '400001',
            'country' => 'India',
            'email' => 'sample@customer.com',
            'phone' => '+91 98765 43210',
        ]);
        $fakeCustomer->setRelation('state', $fakeState);

        $invoice = new Invoice([
            'user_id' => $user->id,
            'company_id' => $company->id,
            'customer_id' => 0,
            'invoice_number' => $company->invoice_prefix . '-SAMPLE',
            'invoice_date' => now(),
            'due_date' => now()->addDays(30),
            'place_of_supply_state_id' => $fakeState?->id,
            'is_interstate' => $isInterstate,
            'reverse_charge' => false,
            'currency' => $tpl['currency'] ?? $company->default_currency,
            'exchange_rate' => 1,
            'status' => 'draft',
            'terms' => $company->default_terms ?? "Sample terms.\nYour own terms print here.",
            ...$result['totals'],
            'paid_amount' => 0,
            'balance' => $result['totals']['grand_total'],
        ]);
        $invoice->id = 0;
        $invoice->setRelation('company', $company);
        $invoice->setRelation('customer', $fakeCustomer);
        $invoice->setRelation('placeOfSupply', $fakeState);

        $items = collect($result['items'])->map(fn ($i) => new InvoiceItem($i));
        $invoice->setRelation('items', $items);

        $amountInWords = \App\Support\NumberToWords::indianRupees(
            (float) $invoice->grand_total,
            $invoice->currency
        );

        $style = $tpl['style'] ?? 'classic';

        $pdf = \App\Support\InvoicePdf::make(compact('invoice', 'amountInWords', 'style'));

        return $pdf->stream('preview-' . $template . '.pdf');
    }

    public function templates(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        // Setup is no longer a hard gate. The form itself shows nudges for missing
        // company state / customers, and lets the user create a customer inline.
        // Anyone who clicks "Browse templates" expects to see templates — show them.

        $calc = $this->calculator;
        $templates = collect(config('invoice_templates'))->map(function ($tpl) use ($calc) {
            $result = $calc->recalculate(new Invoice(), $tpl['items'], isInterstate: false);
            $tpl['totals'] = $result['totals'];
            $tpl['computed_items'] = $result['items'];
            return $tpl;
        })->all();

        return view('invoices.templates', [
            'templates' => $templates,
            'company' => $company,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        // Setup is NOT a hard gate. New users land on a blank invoice and the
        // form's inline nudges + "+ New customer" modal let them fill missing
        // pieces without leaving. Missing company state shows a banner above
        // the form (handled in the view) — the calculator defaults to
        // intra-state (CGST/SGST) when company state is null, and finalize()
        // blocks issuing a taxed invoice until the state is set.

        // Eager-load state so the combobox can show "Acme — Maharashtra" without N+1.
        $customers = $company->customers()->with('state:id,name')->orderBy('name')->get();
        $states = State::orderBy('name')->get();

        $templateKey = $request->query('template');
        $templates = config('invoice_templates');
        $template = $templateKey && isset($templates[$templateKey]) ? $templates[$templateKey] : null;

        $invoice = new Invoice([
            'invoice_date' => now()->toDateString(),
            // Filled in below from the payment terms (the customer's own, else the business's).
            'due_date' => null,
            'currency' => $template['currency'] ?? $company->default_currency,
            'terms' => $company->default_terms,
            'status' => 'draft',
            'style' => $template['style'] ?? 'classic',
        ]);

        // Pre-select the customer: one named in the link (from the customer's
        // page or the end of setup), else the only customer the business has,
        // so the first invoice does not ask to pick again the customer that
        // was just added.
        $preselect = $customers->firstWhere('id', (int) $request->query('customer_id'))
            ?? ($customers->count() === 1 ? $customers->first() : null);
        if ($preselect) {
            $invoice->customer_id = $preselect->id;
        }
        $invoice->due_date = now()->addDays($company->creditDaysFor($preselect))->toDateString();

        // Pre-fill items from template (ephemeral — not persisted until submit)
        $templateItems = collect($template['items'] ?? [])->map(fn ($i, $idx) => (new InvoiceItem($i))->forceFill(['id' => null]));
        $invoice->setRelation('items', $templateItems);

        // "Speak the bill": the sentence is read again here, so a customer or
        // item added a moment ago is found, and the price can be read the
        // other way (?amount=each, ?gst=included) without speaking again.
        $spoken = null;
        $sentence = is_string($request->query('spoken'))
            ? \Illuminate\Support\Facades\Cache::get(SpokenBillController::key($user->id, $request->query('spoken')))
            : null;
        if (is_string($sentence)) {
            $spoken = app(\App\Services\SpokenBill::class)->read($sentence, $company, array_filter([
                'amount' => in_array($request->query('amount'), ['each', 'total'], true) ? $request->query('amount') : null,
                'gst' => in_array($request->query('gst'), ['included', 'extra'], true) ? $request->query('gst') : null,
            ]));
            // The customer named in the link (a "did you mean" choice), else the one
            // heard. A name that is not on the books selects nobody.
            $picked = $customers->firstWhere('id', (int) $request->query('customer_id'))
                ?? $customers->firstWhere('id', $spoken['customer']['id'])
                ?? ($spoken['customer']['name'] === null ? $preselect : null);
            $invoice->customer_id = $picked?->id;
            $invoice->due_date = now()->addDays($company->creditDaysFor($picked))->toDateString();
            $invoice->setRelation('items', collect($spoken['lines'])->map(fn ($l) => (new InvoiceItem([
                'product_id' => $l['product_id'], 'description' => $l['description'], 'hsn_sac' => $l['hsn_sac'],
                'quantity' => $l['quantity'], 'unit' => $l['unit'], 'rate' => $l['rate'], 'gst_rate' => $l['gst_rate'],
                'tax_category' => $l['tax_category'],
            ]))->forceFill(['id' => null])));
            if ($picked) {
                $spoken['notes'] = array_values(array_filter($spoken['notes'], fn ($n) => ! str_starts_with($n, 'No customer name was heard')));
            }
            $spoken['picked_customer'] = $picked?->id;
            $spoken['token'] = $request->query('spoken');
        }

        // Made for money that came into the bank: dated that day, for that
        // amount. In a month already closed or filed, dated today instead.
        $bankLine = \App\Models\BankStatementLine::waiting($request, $company->id, true);
        if ($bankLine) {
            $open = ! $company->isBooksLockedOn($bankLine->txn_date)
                && app(\App\Services\CustomerAdvances::class)->filedProblem($company, $bankLine->txn_date) === null;
            $picked = $customers->firstWhere('id', (int) $request->query('customer_id'))
                ?? app(\App\Services\BankSettlement::class)->customerNamed($bankLine, $customers);
            $day = $open ? $bankLine->txn_date->copy() : now();
            $invoice->customer_id = $picked?->id;
            $invoice->invoice_date = $day->toDateString();
            $invoice->due_date = $day->copy()->addDays($company->creditDaysFor($picked))->toDateString();
            $rate = $company->gstin && ! $company->composition_dealer ? 18 : 0;
            $invoice->setRelation('items', collect([(new InvoiceItem([
                'description' => '', 'quantity' => 1, 'gst_rate' => $rate,
                'rate' => round((float) $bankLine->credit / (1 + $rate / 100), 2),
            ]))->forceFill(['id' => null])]));
        }

        return view('invoices.edit', [
            'invoice' => $invoice,
            'company' => $company,
            'customers' => $customers,
            'states' => $states,
            'previewNumber' => $company->nextInvoiceNumber(),
            'templateLabel' => $template['label'] ?? null,
            'spoken' => $spoken,
            'bankLine' => $bankLine,
        ]);
    }

    /**
     * A debit note on an issued invoice (Section 34(3)): the supplier charged
     * too little, or more is now due. It is drafted like an invoice for the
     * same customer and place of supply, with its own DN series, and reported
     * in GSTR-1 Table 9B as a debit note against the invoice.
     */
    public function createDebitNote(Request $request, Invoice $invoice): View|RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        if (! Invoice::documentTypesReady() || $invoice->isDraft() || $invoice->isCancelled() || $invoice->isDebitNote()) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'A debit note is issued against an invoice that is issued and not cancelled.');
        }
        $company = $invoice->company;
        $invoice->load('items');
        $first = $invoice->items->first();
        $draft = new Invoice([
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays($company->creditDaysFor($invoice->customer))->toDateString(),
            'currency' => $invoice->currency,
            'status' => 'draft',
            'style' => $invoice->style,
            'reverse_charge' => $invoice->reverse_charge,
            'supply_type' => $invoice->supply_type,
            'lut_arn' => $invoice->lut_arn,
            'place_of_supply_override_id' => $invoice->place_of_supply_override_id,
            'notes' => 'Debit note against invoice ' . $invoice->invoice_number . ' dated ' . $invoice->invoice_date->format('d M Y') . '.',
        ]);
        $draft->customer_id = $invoice->customer_id;
        $draft->document_type = 'debit_note';
        $draft->original_invoice_id = $invoice->id;
        $draft->setRelation('originalInvoice', $invoice);
        $draft->setRelation('items', collect([new InvoiceItem([
            'description' => 'Price difference on ' . ($first?->description ?? 'invoice ' . $invoice->invoice_number),
            'hsn_sac' => $first?->hsn_sac, 'quantity' => 1, 'unit' => $first?->unit, 'rate' => 0, 'gst_rate' => $first?->gst_rate ?? 18,
        ])]));

        return view('invoices.edit', [
            'invoice' => $draft,
            'company' => $company,
            'customers' => $company->customers()->with('state:id,name')->whereKey($invoice->customer_id)->get(),
            'states' => State::orderBy('name')->get(),
            'previewNumber' => Invoice::nextDebitNoteNumber($company->id, now()),
            'templateLabel' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $data = $this->validateInvoice($request, $company);
        // A closed year takes no new documents, drafts included: a draft dated
        // there could never be issued.
        if ($company->isBooksLockedOn($data['invoice_date'])) {
            return back()->withInput()->withErrors(['invoice_date' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the invoice after that."]);
        }
        // Safety net: backfill blank/"0" descriptions from the product name.
        $data = $this->hydrateProductDescriptions($data, $company->id);

        $data = $this->applyInvoiceDiscount($data);
        $customer = $company->customers()->findOrFail($data['customer_id']);
        // Exports / SEZ are inter-state and, under a LUT, carry no tax.
        $supplyType = $data['supply_type'] ?? 'regular';
        \App\Support\ZeroRatedSupply::guard($supplyType, $data, $customer);
        // Place of supply: the customer's state, or the one chosen on the form.
        $data[\App\Support\PlaceOfSupply::FIELD] = \App\Support\PlaceOfSupply::overrideFrom($data, $customer->state_id, $supplyType);
        $posState = \App\Support\PlaceOfSupply::resolve($data[\App\Support\PlaceOfSupply::FIELD], $customer->state_id);
        [$isInterstate, $noTax] = $this->calculator->taxBasis($company->state_id, $posState, $supplyType, (bool) ($data['reverse_charge'] ?? false));
        // A composition dealer issues a bill of supply and cannot collect tax
        // on it (s.10(4), s.31(3)(c)): the rate stays on the line, the tax is nil.
        $noTax = $noTax || (bool) $company->composition_dealer;
        $calc = $this->calculator->recalculate(new Invoice(), $data['items'], $isInterstate, $noTax);
        $this->guardPaidAmount($data, $calc);

        // The same form sent again (no reply came on a slow connection, or Back
        // and Save) must not make a second draft. The key is for this form and
        // exactly what it holds: change anything and it is a new invoice.
        $formKey = is_string($request->input('form_key')) && $request->input('form_key') !== ''
            ? 'invoices:form:' . $company->id . ':' . $user->id . ':' . hash('sha256', json_encode($request->except(['_token', '_offline_id', 'post_save_action'])))
            : null;
        $alreadySaved = false;

        $invoice = DB::transaction(function () use ($user, $company, $customer, $data, $calc, $isInterstate, $supplyType, $formKey, &$alreadySaved, $request) {
            if ($formKey) {
                // One at a time per business: a retry can arrive while the
                // first is still being saved.
                $company->newQuery()->whereKey($company->id)->lockForUpdate()->first();
                $first = ($id = Cache::get($formKey)) ? $company->invoices()->find($id) : null;
                if ($first) {
                    $alreadySaved = true;

                    return $first;
                }
            }

            $invoice = $user->invoices()->create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                // Non-GST businesses may pre-pick a custom number (kept at issue);
                // blank/GST-registered stays null and auto-numbers at finalize.
                'invoice_number' => ($data['invoice_number'] ?? null) ?: null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'place_of_supply_state_id' => \App\Support\PlaceOfSupply::resolve($data[\App\Support\PlaceOfSupply::FIELD], $customer->state_id),
                'place_of_supply_override_id' => $data[\App\Support\PlaceOfSupply::FIELD],
                'is_interstate' => $isInterstate,
                'reverse_charge' => (bool) ($data['reverse_charge'] ?? false),
                ...\App\Support\ZeroRatedSupply::attributes($supplyType, $data),
                // Transporter / e-way bill fields — previously missing on the create
                // path, causing user input to validate then silently vanish on draft save.
                'transporter_name' => $data['transporter_name'] ?? null,
                'transporter_id' => $data['transporter_id'] ?? null,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'transport_mode' => $data['transport_mode'] ?? null,
                'eway_bill_number' => $data['eway_bill_number'] ?? null,
                'ship_to_name' => $data['ship_to_name'] ?? null,
                'ship_to_address_line1' => $data['ship_to_address_line1'] ?? null,
                'ship_to_address_line2' => $data['ship_to_address_line2'] ?? null,
                'ship_to_city' => $data['ship_to_city'] ?? null,
                'ship_to_state_id' => $data['ship_to_state_id'] ?? null,
                'ship_to_postal_code' => $data['ship_to_postal_code'] ?? null,
                'ship_to_gstin' => $data['ship_to_gstin'] ?? null,
                'currency' => 'INR',
                'exchange_rate' => 1,
                'status' => 'draft',
                'style' => $data['style'] ?? 'classic',
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? null,
                ...$calc['totals'],
                // Clamp to >= 0: an advance larger than the total must not record a
                // negative balance. Payments recorded later recompute from the
                // payments sum (see recordPayment) and clamp the same way.
                'balance' => max(0, round($calc['totals']['grand_total'] - (float) ($data['paid_amount'] ?? 0), 2)),
                'paid_amount' => (float) ($data['paid_amount'] ?? 0),
                ...$this->paidVia($data),
            ]);

            $invoice->items()->createMany($calc['items']);
            if ($bankLine = \App\Models\BankStatementLine::waiting($request, $company->id, true)) {
                $invoice->forceFill(['bank_statement_line_id' => $bankLine->id])->save();
            }
            // A debit note on an issued invoice of the same customer.
            if (Invoice::documentTypesReady() && ($data['document_type'] ?? null) === 'debit_note' && ! empty($data['original_invoice_id'])) {
                $original = $company->invoices()->whereKey($data['original_invoice_id'])->where('customer_id', $customer->id)
                    ->whereNotNull('finalized_at')->where('document_type', 'invoice')->first();
                if (! $original || $original->status === 'cancelled') {
                    // Saving it as an ordinary invoice instead would be a silent
                    // surprise: say why and keep the form.
                    throw \Illuminate\Validation\ValidationException::withMessages(['customer_id' => 'A debit note must be for the same customer as its issued invoice.']);
                }
                if ($invoice->invoice_date->lt($original->invoice_date)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invoice_date' => 'A debit note cannot be dated before its invoice (' . $original->invoice_date->format('d M Y') . ').']);
                }
                $invoice->forceFill(['document_type' => 'debit_note', 'original_invoice_id' => $original->id])->save();
            }

            if ($formKey) {
                Cache::put($formKey, $invoice->id, now()->addDays(3));
            }

            return $invoice;
        });

        if ($alreadySaved) {
            return $this->afterSave($request, $invoice, 'This was already saved the first time. No second copy was made.');
        }

        return $this->afterSave($request, $invoice, $invoice->isDebitNote() ? 'Draft debit note created.' : 'Draft invoice created.');
    }

    /**
     * Duplicate any invoice into a fresh editable DRAFT. Removes the re-keying
     * friction of repeat/recurring billing: copies the customer, line items and
     * presentation, but resets the number, dates, status, and all payment/credit
     * history so the copy is a clean new draft. Shipment-specific fields
     * (transporter, e-way bill, ship-to) are intentionally NOT copied.
     */
    public function duplicate(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $copy = app(\App\Services\InvoiceDuplicator::class)->duplicate($invoice, $request->user());

        return redirect()->route('invoices.edit', $copy)
            ->with('status', 'Invoice copied to a new draft. Check the date and details, then save.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        // Eager-load items.product so the PDF/show description fallback (when
        // legacy data has description="0" or empty) can render product->name
        // without N+1 queries.
        $invoice->load(['items.product:id,name', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']);
        $amountInWords = NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency);

        // First-invoice celebration: cheap COUNT, only matters once in a user's
        // lifetime. The view also gates on localStorage so revisits don't repeat
        // the moment. Both gates together = banner fires exactly once for real.
        $isFirstFinalized = $invoice->finalized_at !== null
            && $request->user()->invoices()->whereNotNull('finalized_at')->count() === 1;

        return view('invoices.show', compact('invoice', 'amountInWords', 'isFirstFinalized'));
    }

    public function edit(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        abort_unless($invoice->isSoftEditable(), 403, 'This invoice cannot be edited.');

        // Scope the customer dropdown and counter preview to the invoice's OWN
        // company, not the currently-active company. Lets users edit invoices
        // that belong to a non-active company without needing to switch first.
        $company = $invoice->company;
        $customers = $company->customers()->with('state:id,name')->orderBy('name')->get();
        $states = State::orderBy('name')->get();
        $invoice->load('items');

        return view('invoices.edit', [
            'invoice' => $invoice,
            'company' => $company,
            'customers' => $customers,
            'states' => $states,
            'previewNumber' => $invoice->nextNumberPreview(),
            'restricted' => ! $invoice->isEditable(),
        ]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        abort_unless($invoice->isSoftEditable(), 403, 'This invoice cannot be edited.');

        // An issued invoice in a closed year is final, notes and due date included.
        if (! $invoice->isEditable() && $invoice->company->isBooksLockedOn($invoice->invoice_date)) {
            return back()->with('error', "Books are locked up to {$invoice->company->books_locked_until->format('d M Y')}. This invoice can no longer be changed.");
        }

        // Finalized invoices: only notes, terms, due_date, and transporter fields
        // may change. Amounts, items, customer, and invoice number are immutable.
        if (! $invoice->isEditable()) {
            $soft = $request->validate([
                // An issued invoice's due date can move, but never before the invoice date.
                'due_date' => ['nullable', 'date', 'after_or_equal:' . $invoice->invoice_date->toDateString()],
                'notes' => ['nullable', 'string'],
                'terms' => ['nullable', 'string'],
                'transporter_name' => ['nullable', 'string', 'max:120'],
                'transporter_id' => ['nullable', 'string', 'max:40'],
                'vehicle_number' => ['nullable', 'string', 'max:30'],
                'transport_mode' => ['nullable', 'string', 'in:Road,Rail,Air,Ship'],
                'eway_bill_number' => ['nullable', 'string', 'max:30'],
            ]);

            $invoice->update([
                'due_date' => $soft['due_date'] ?? null,
                'notes' => $soft['notes'] ?? null,
                'terms' => $soft['terms'] ?? null,
                'transporter_name' => $soft['transporter_name'] ?? null,
                'transporter_id' => $soft['transporter_id'] ?? null,
                'vehicle_number' => $soft['vehicle_number'] ?? null,
                'transport_mode' => $soft['transport_mode'] ?? null,
                'eway_bill_number' => $soft['eway_bill_number'] ?? null,
            ]);

            return redirect()->route('invoices.show', $invoice)
                ->with('status', 'Invoice details updated. Amounts, items and customer cannot be changed after issue.');
        }

        $company = $invoice->company;
        $data = $this->validateInvoice($request, $company);
        // Safety net: backfill blank/"0" descriptions from the product name.
        $data = $this->hydrateProductDescriptions($data, $company->id);
        $data = $this->applyInvoiceDiscount($data);
        $user = $request->user();
        $customer = $company->customers()->findOrFail($data['customer_id']);
        if ($invoice->isDebitNote() && ($original = $invoice->originalInvoice)) {
            // The note is reported against the original's customer (GSTR-1 9B).
            if ((int) $original->customer_id !== (int) $customer->id) {
                throw \Illuminate\Validation\ValidationException::withMessages(['customer_id' => 'A debit note stays with the customer of invoice ' . $original->invoice_number . '.']);
            }
            if (\Illuminate\Support\Carbon::parse($data['invoice_date'])->lt($original->invoice_date)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice_date' => 'A debit note cannot be dated before its invoice (' . $original->invoice_date->format('d M Y') . ').']);
            }
        }
        $supplyType = $data['supply_type'] ?? ($invoice->supply_type ?: 'regular');
        \App\Support\ZeroRatedSupply::guard($supplyType, $data, $customer);
        // Place of supply: the customer's state, or the one chosen on the form
        // (left as it was when a client does not send the field).
        $data[\App\Support\PlaceOfSupply::FIELD] = \App\Support\PlaceOfSupply::overrideFrom($data, $customer->state_id, $supplyType,
            $invoice->overriddenPlaceOfSupply(), $request->exists(\App\Support\PlaceOfSupply::FIELD));
        $posState = \App\Support\PlaceOfSupply::resolve($data[\App\Support\PlaceOfSupply::FIELD], $customer->state_id);
        [$isInterstate, $noTax] = $this->calculator->taxBasis($company->state_id, $posState, $supplyType, (bool) ($data['reverse_charge'] ?? false));
        // A composition dealer issues a bill of supply and cannot collect tax
        // on it (s.10(4), s.31(3)(c)): the rate stays on the line, the tax is nil.
        $noTax = $noTax || (bool) $company->composition_dealer;
        $calc = $this->calculator->recalculate($invoice, $data['items'], $isInterstate, $noTax);
        $this->guardPaidAmount($data, $calc);

        $saved = DB::transaction(function () use ($invoice, $customer, $data, $calc, $isInterstate, $supplyType) {
            // Issued in another tab or on the app since this request began.
            if (! $invoice->lockIfDraft()) {
                return false;
            }
            $paid = (float) ($data['paid_amount'] ?? 0);
            $invoice->update([
                'customer_id' => $customer->id,
                // Draft-only path (issued invoices take the soft-edit branch above),
                // so the custom number is still freely editable here.
                'invoice_number' => ($data['invoice_number'] ?? null) ?: null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'place_of_supply_state_id' => \App\Support\PlaceOfSupply::resolve($data[\App\Support\PlaceOfSupply::FIELD], $customer->state_id),
                'place_of_supply_override_id' => $data[\App\Support\PlaceOfSupply::FIELD],
                'is_interstate' => $isInterstate,
                'reverse_charge' => (bool) ($data['reverse_charge'] ?? false),
                ...\App\Support\ZeroRatedSupply::attributes($supplyType, $data),
                'transporter_name' => $data['transporter_name'] ?? null,
                'transporter_id' => $data['transporter_id'] ?? null,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'transport_mode' => $data['transport_mode'] ?? null,
                'eway_bill_number' => $data['eway_bill_number'] ?? null,
                'ship_to_name' => $data['ship_to_name'] ?? null,
                'ship_to_address_line1' => $data['ship_to_address_line1'] ?? null,
                'ship_to_address_line2' => $data['ship_to_address_line2'] ?? null,
                'ship_to_city' => $data['ship_to_city'] ?? null,
                'ship_to_state_id' => $data['ship_to_state_id'] ?? null,
                'ship_to_postal_code' => $data['ship_to_postal_code'] ?? null,
                'ship_to_gstin' => $data['ship_to_gstin'] ?? null,
                'currency' => 'INR',
                'exchange_rate' => 1,
                'style' => $data['style'] ?? $invoice->style ?? 'classic',
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? null,
                ...$calc['totals'],
                'paid_amount' => $paid,
                ...$this->paidVia($data),
                'balance' => max(0, round($calc['totals']['grand_total'] - $paid, 2)),
            ]);

            $invoice->items()->delete();
            $invoice->items()->createMany($calc['items']);

            return true;
        });
        if (! $saved) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', 'This invoice was issued or cancelled while you were editing it, so your changes were not saved.');
        }

        return $this->afterSave($request, $invoice, 'Invoice updated.');
    }

    /**
     * Where the invoice form goes after saving, by the button used
     * (post_save_action):
     *  - issue: the saved draft with the "Issue this invoice?" confirmation
     *    open, so issuing runs every check finalize() makes and still asks
     *    once. Saving no longer hands out a PDF marked DRAFT as the main step.
     *  - pdf:   the invoice page, which then downloads the PDF (?download=1).
     *    For a draft that is a preview, numbered "DRAFT".
     *  - none:  the invoice page.
     */
    private function afterSave(Request $request, Invoice $invoice, string $saved): RedirectResponse
    {
        $action = $request->input('post_save_action');
        $invoice->refresh();
        // Tells the next page to drop the copy of this form kept on the device.
        $request->session()->flash('kept_invoice_done', $request->routeIs('invoices.store') ? 'new' : (string) $invoice->id);

        if ($action === 'issue' && $invoice->isDraft()) {
            return redirect()->route('invoices.show', ['invoice' => $invoice, 'issue' => 1])
                ->with('status', 'Draft saved. Check it and issue.');
        }
        if ($action === 'pdf') {
            return redirect()->route('invoices.show', ['invoice' => $invoice, 'download' => 1])
                ->with('status', $invoice->isDraft() ? 'Draft saved. Downloading a preview PDF.' : 'Invoice saved. Downloading PDF.');
        }

        return redirect()->route('invoices.show', $invoice)->with('status', $saved);
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);

        // Only a draft can be deleted (it never had a number). An issued
        // invoice stays in the books, cancelled or not: its number belongs to
        // the series reported in GSTR-1 Table 13, so deleting the row would
        // leave an unexplained gap. Cancelling is how an issued invoice is
        // voided. See Invoice::canBeDeleted().
        if ($invoice->isCancelled() && ! $invoice->canBeDeleted()) {
            return redirect()->route('invoices.show', $invoice)->with(
                'error',
                "Invoice {$invoice->invoice_number} is cancelled and stays on record for GST. An issued invoice number cannot be deleted."
            );
        }
        abort_unless(
            $invoice->canBeDeleted(),
            403,
            'Issued invoices cannot be deleted. Cancel the invoice instead; it stays on record for GST.'
        );

        // Books-period lock: anything dated inside a closed FY stays.
        if ($invoice->company->isBooksLockedOn($invoice->invoice_date)) {
            return redirect()->back()->with(
                'error',
                "Books are locked up to {$invoice->company->books_locked_until->format('d M Y')}. This draft cannot be deleted."
            );
        }

        $reopened = DB::transaction(function () use ($invoice) {
            // Issued in another tab or on the app since this request began.
            if ($invoice->isDraft() && ! $invoice->lockIfDraft()) {
                return null;
            }

            \App\Models\AuditLog::record('invoice.deleted',
                "Draft #{$invoice->id} deleted",
                $invoice,
                $invoice->only(['invoice_number', 'invoice_date', 'grand_total', 'status', 'cancelled_at', 'cancellation_reason'])
            );

            // A draft made from a quotation: deleting it must reopen the
            // quote, or the quote stays "converted" pointing at nothing and
            // can never be converted again.
            $reopened = \App\Models\Quotation::where('converted_to_invoice_id', $invoice->id)
                ->update(['status' => 'accepted', 'converted_to_invoice_id' => null, 'converted_at' => null]);
            $invoice->delete();

            return $reopened;
        });
        if ($reopened === null) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'This invoice was issued in the meantime, so it was not deleted.');
        }

        $successMessage = 'Draft deleted.' . ($reopened ? ' Its quotation is open again and can be converted.' : '');

        return redirect()->route('invoices.index')->with('status', $successMessage);
    }

    public function finalize(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        if ($request->hasHeader('X-Offline-Id') && ! $invoice->isDraft()) {
            // Its first try, before the connection went, had issued it already.
            return redirect()->route('invoices.show', $invoice)->with('status', "Invoice {$invoice->invoice_number} was already issued.");
        }
        abort_unless($invoice->isDraft(), 403);

        $plans = app(\App\Services\PlanService::class);
        $toPlan = function () use ($plans, $request, $invoice) {
            $message = $plans->neededMessage($request->user());

            return \App\Support\Team::can('plan.index')
                ? redirect()->route('plan.index', ['invoice' => $invoice->id])->with('warning', $message)
                : back()->withErrors(['finalize' => $message . ' Ask the owner of the business.']);
        };
        if (! $invoice->isDebitNote() && ! $plans->canIssue($request->user())) {
            return $toPlan();
        }

        if ($invoice->items()->count() === 0) {
            return back()->withErrors(['finalize' => 'Cannot issue an invoice with no line items.']);
        }
        if ($invoice->isDebitNote()) {
            $original = $invoice->originalInvoice;
            if (! $original || $original->status === 'cancelled' || (int) $original->customer_id !== (int) $invoice->customer_id) {
                return back()->withErrors(['finalize' => 'This debit note can only be issued against an issued, not cancelled, invoice of the same customer.']);
            }
        }
        if ((float) $invoice->grand_total <= 0) {
            return back()->withErrors(['finalize' => 'Cannot issue a zero-amount invoice.']);
        }
        if ($rows = $this->rowsMissingHsn($invoice)) {
            return back()->withErrors(['finalize' => 'Enter the HSN/SAC code on row ' . implode(', ', $rows) . ' before issuing. It is required when either party has a GSTIN.']);
        }

        // GST place-of-supply integrity. When the company's own state is unknown,
        // the calculator cannot tell an intra-state sale (CGST/SGST) from an
        // inter-state one (IGST) and defaults to intra-state — so a taxed invoice
        // could be issued with the wrong tax heads. Block here. The draft is
        // editable: once the operator sets the state and saves the invoice again,
        // recalculate() applies the correct split, then finalisation is allowed.
        if (! $invoice->company->state_id && ((float) $invoice->total_tax > 0 || $invoice->company->gstin)) {
            return redirect()->back()->with('error', 'Business state is not set, so CGST/SGST or IGST cannot be worked out. Set it in Company settings, then open and save this draft before issuing it.');
        }

        // Books-period lock: cannot issue an invoice into a closed FY.
        if ($invoice->company->isBooksLockedOn($invoice->invoice_date)) {
            return redirect()->back()->with('error', "Books are locked up to {$invoice->company->books_locked_until->format('d M Y')}. Cannot issue an invoice dated on or before that.");
        }

        // A tax invoice is issued on its date (s.31): one dated after today
        // cannot be issued yet, and the e-invoice portal refuses future dates.
        if ($invoice->invoice_date && $invoice->invoice_date->isAfter(now()->endOfDay())) {
            return back()->withErrors(['finalize' => 'This invoice is dated ' . $invoice->invoice_date->format('d M Y') . '. Issue it on that day, or change its date to today.']);
        }

        // The tax split was worked out when the draft was saved. If the
        // customer's state (or yours) has changed since, issuing now would print
        // CGST+SGST on what is now an inter-state sale, or the other way round.
        // A draft can be worked out again safely, so do it here rather than
        // send the user back to open and re-save it.
        $splitUpdated = false;
        if ($invoice->taxBasisIsStale()) {
            if (! $this->refreshTaxBasis($invoice)) {
                return redirect()->back()->with('error', "The customer's state or your business state has changed, and the amount already received is more than the new total. Open the draft, check the amounts and save it, then issue it.");
            }
            $splitUpdated = true;
        }

        $issued = $plans->oneAtATime($request->user(), fn () => DB::transaction(function () use ($invoice, $plans, $request) {
            $company = $invoice->company()->lockForUpdate()->first();

            // A double-click or a second tab sends "issue" twice. The second
            // request waits on the lock above; by then the invoice is issued,
            // and numbering it again would silently turn INV-0001 into INV-0002.
            $invoice->refresh();
            if (! $invoice->isDraft()) {
                return false;
            }
            // Counted again, one at a time: another invoice may have been issued meanwhile.
            if (! $invoice->isDebitNote() && ! $plans->canIssue($request->user())) {
                return null;
            }

            if ($invoice->isDebitNote()) {
                // A debit note has its own series (Rule 53), not the invoice
                // counter. A number typed on the draft is kept, but it never
                // teaches the invoice series: that would number the next tax
                // invoices DN/...
                $number = filled($invoice->invoice_number)
                    ? $invoice->invoice_number
                    : Invoice::nextDebitNoteNumber($company->id, $invoice->invoice_date);
            } elseif (filled($invoice->invoice_number)) {
                // The business chose a number on the draft - keep it, whether or
                // not it is GST-registered. Overwriting it here was the half of
                // the change that would have been missed: the field accepts a
                // number, the draft stores it, and then issuing silently
                // replaced it with the auto series.
                //
                // The series is carried forward from it so the next auto-numbered
                // bill continues (5464 -> 5465) instead of restarting at 0001.
                $number = $invoice->invoice_number;
                $company->learnSeriesFrom($number, $invoice->invoice_date);
            } else {
                // Atomic: resets counter on FY boundary, increments, stamps format.
                // Skip past any number a custom-numbered invoice already claimed,
                // otherwise the unique (company_id, invoice_number) index would
                // reject the insert with a 500.
                do {
                    $number = $company->bumpCounterForFinalize($invoice->invoice_date?->toDateString());
                } while (Invoice::where('company_id', $company->id)
                    ->where('id', '!=', $invoice->id)
                    ->where('invoice_number', $number)
                    ->exists());
            }

            $invoice->update([
                'invoice_number' => $number,
                'place_of_supply_state_id' => $invoice->placeOfSupplyForIssue(),
                'status' => (float) $invoice->paid_amount >= (float) $invoice->grand_total ? 'paid' : ((float) $invoice->paid_amount > 0 ? 'partially_paid' : 'final'),
                'finalized_at' => now(),
            ]);

            // The recipient is frozen as printed; later customer edits must not
            // rewrite an issued document (Rule 46(d)/(e), GSTR-1 integrity).
            $invoice->snapshotCustomer();

            // The advance typed on the draft becomes a real receipt, so the
            // first recorded payment no longer wipes it (paid is recomputed
            // from the payments table from here on).
            $invoice->bookAdvanceAsPayment();
            // Items that track stock leave the shelf when the invoice is issued
            // (a debit note adds value, not goods).
            if (! $invoice->isDebitNote()) {
                app(\App\Services\StockLedger::class)->recordInvoice($invoice);
            }

            return true;
        }));

        if ($issued === null) {
            return $toPlan();
        }
        if (! $issued) {
            return redirect()->route('invoices.show', $invoice)
                ->with('status', 'This invoice was already issued as ' . $invoice->invoice_number . '.');
        }

        \App\Models\AuditLog::record('invoice.finalized',
            "Invoice {$invoice->fresh()->invoice_number} issued · ₹" . inr($invoice->grand_total),
            $invoice
        );

        // Made from a bank line: the money is recorded and the line matched.
        $fromBank = null;
        if ($invoice->bank_statement_line_id && ! $invoice->isDebitNote()) {
            try {
                $fromBank = app(\App\Services\BankSettlement::class)->settleNew($invoice->fresh());
            } catch (\Illuminate\Validation\ValidationException) {
                // The invoice is issued; the line stays in the list to review.
            }
        }

        // Review invite, "alternate invoice" moment: after the user's 2nd, 4th,
        // 6th… issued invoice, until they have left the review. The invoice
        // page shows it a moment after loading, and it closes with one click
        // so the share buttons are never more than a click away.
        $reviewPrompt = app(\App\Services\ReviewPrompt::class);
        $user = $request->user();
        $issuedCount = $user->invoices()->whereNotNull('finalized_at')->count();
        $askForReview = $reviewPrompt->shouldPromptAfterIssue($user, $issuedCount);
        if ($askForReview) {
            $reviewPrompt->markShown($user);
        }

        // Ask, once, whether the money is already in (a cash sale, UPI at the
        // counter), so the payment is booked there and then. Not when the
        // advance typed on the draft already settled it.
        $fresh = $invoice->fresh();
        $askPayment = (bool) ($fresh->company->ask_payment_on_issue ?? true)
            && in_array($fresh->status, ['final', 'partially_paid'], true)
            && (float) $fresh->balance > 0.004;

        return redirect()->route('invoices.show', $invoice)
            ->with('status', ucfirst($invoice->docWord()) . ' ' . $invoice->fresh()->invoice_number . ' issued.'
                . ($fromBank ? ' ₹' . inr($fromBank->amount) . " received in the bank is recorded on it (receipt {$fromBank->receipt_number}) and the bank line is matched."
                    : ($invoice->bank_statement_line_id && ! $invoice->isDebitNote() ? ' The bank line was not matched. Open Bank reconciliation to match it.' : ''))
                . ($splitUpdated ? ($invoice->fresh()->is_interstate
                    ? " The customer is now in another state, so IGST was charged."
                    : " The customer is now in your state, so CGST and SGST were charged.") : ''))
            ->with('review_invite', $askForReview)
            ->with('ask_payment', $askPayment);
    }

    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);

        // Payments are only legally meaningful on issued invoices. Blocking
        // payment against drafts keeps the audit trail clean.
        abort_if($invoice->isDraft(), 422, 'Issue the invoice before recording payments.');
        abort_if($invoice->status === 'cancelled', 422, 'Cancelled invoices cannot accept payments.');

        // Remaining also subtracts credited_amount — a credit note reduces how
        // much is actually owed, so the payment cap shouldn't let users overpay
        // into a negative balance just because paid alone hasn't hit grand_total.
        // Round to paise before it becomes the "max" validation bound — an
        // unrounded float tail (e.g. 999.9999998) would reject an exact full
        // payment of 1000.00 by a hair.
        $remaining = round(max(0, (float) $invoice->grand_total - (float) $invoice->paid_amount - (float) $invoice->credited_amount), 2);
        $methods = array_keys(config('payment_methods.methods'));

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', "max:{$remaining}"],
            'method' => ['required', 'string', 'in:' . implode(',', $methods)],
            // Money cannot be received for a bill before the bill exists.
            'received_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $invoice->invoice_date->toDateString()],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            // Section 51 / 194-x of Income Tax Act: TDS deducted at source by the
            // customer. Stored for Form 26AS reconciliation. 30% cap is the
            // maximum legal TDS rate in India (lottery 194B + 206AA penalty).
            'tds_amount' => ['nullable', 'numeric', 'min:0', 'lt:amount'],
            'tds_section' => ['nullable', 'string', 'max:16'],
            'tds_rate' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]);

        // A receipt dated inside a closed period would change that period's
        // books. Money received today against an old invoice is fine - the
        // lock is on the receipt date, not the invoice date.
        if ($invoice->company->isBooksLockedOn($data['received_at'])) {
            return back()->withErrors(['received_at' => "Books are locked up to {$invoice->company->books_locked_until->format('d M Y')}. Date the receipt after that."])->withInput();
        }

        $payment = DB::transaction(function () use ($invoice, $data, $request) {
            // Lock the company row and increment the receipt counter atomically
            // so concurrent payments can never get the same receipt number.
            $company = $invoice->company()->lockForUpdate()->first();

            // The cap above was read before the lock. A double-submitted or
            // two-tab payment must be checked again against what is owed now,
            // or both go through and the invoice is paid twice.
            $invoice->refresh();
            $owed = round((float) $invoice->grand_total - (float) $invoice->payments()->sum('amount') - (float) $invoice->credited_amount, 2);
            if ($invoice->isDraft() || $invoice->status === 'cancelled' || (float) $data['amount'] > $owed + 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => $owed > 0
                        ? 'A payment was just recorded. Only ₹' . inr(max(0, $owed)) . ' is still owed on this invoice.'
                        : 'A payment was just recorded. Nothing more is owed on this invoice.',
                ]);
            }
            // A part payment passes the amount check twice; its bank reference
            // does not. Checked under the lock so two tabs cannot both pass.
            if ($duplicate = $invoice->duplicatePaymentReference($data['reference_number'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reference_number' => $duplicate]);
            }
            // Without a reference, the same amount, method and date a moment ago
            // is the same payment sent twice, unless the user says otherwise.
            if (empty($data['confirm_duplicate'])
                && ($repeat = $invoice->recentDuplicatePayment((float) $data['amount'], $data['method'], $data['received_at'], \App\Support\Offline::enteredAt($request)))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['confirm_duplicate' => $repeat]);
            }

            $company->increment('receipt_counter');

            $receiptNumber = $company->receipt_prefix . '-' .
                str_pad((string) $company->receipt_counter, $company->receipt_number_padding, '0', STR_PAD_LEFT);

            $payment = Payment::create([
                'user_id' => $invoice->user_id,
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'receipt_number' => $receiptNumber,
                'received_at' => $data['received_at'],
                'amount' => $data['amount'],
                'tds_amount' => (float) ($data['tds_amount'] ?? 0),
                'tds_section' => ! empty($data['tds_amount']) ? ($data['tds_section'] ?? null) : null,
                'tds_rate' => ! empty($data['tds_amount']) ? ($data['tds_rate'] ?? null) : null,
                'method' => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            // Recompute from authoritative sources (payments + credit notes),
            // not by nudging existing fields. Credit notes reduce the effective
            // amount owed — a paid-plus-credited total that covers grand_total
            // means the invoice is settled, same rule as CreditNoteController.
            $paid = (float) $invoice->payments()->sum('amount');
            $credited = (float) $invoice->credited_amount;
            $balance = round((float) $invoice->grand_total - $paid - $credited, 2);
            $settled = round($paid + $credited, 2) >= round((float) $invoice->grand_total, 2);
            $status = $settled ? 'paid' : ($paid > 0 ? 'partially_paid' : 'final');

            $invoice->update([
                'paid_amount' => $paid,
                'balance' => $balance,
                'status' => $status,
            ]);

            return $payment;
        });

        \App\Models\AuditLog::record('payment.recorded',
            "₹" . inr($payment->amount) . " · " . strtoupper($payment->method) . " · Receipt {$payment->receipt_number} · Invoice {$invoice->invoice_number}",
            $payment
        );

        // The next step is on the page: send or print the receipt. A review
        // invite held back for the "has it been paid?" question shows now.
        return back()->with('status', "Payment recorded. Receipt {$payment->receipt_number} issued.")
            ->with('just_paid', $payment->id)
            ->with('review_invite', $request->boolean('then_review'));
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        $this->authorizePayment($request, $payment);
        $payment->load(['invoice.company.state', 'invoice.customer.state']);

        $pdf = Pdf::loadView($payment->isRefund() ? 'payments.refund-voucher' : 'payments.receipt', ['payment' => $payment])
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);

        $safeNumber = preg_replace('~[\\\\/\\:\\*\\?"<>\\|\\s]+~', '-', $payment->receipt_number);
        // ?inline=1 opens it in the browser, to print.
        $name = ($payment->isRefund() ? 'refund-voucher-' : 'receipt-') . $safeNumber . '.pdf';
        return $request->boolean('inline') ? $pdf->stream($name) : $pdf->download($name);
    }

    /**
     * Pay back what the customer is owed on an invoice: a credit note that
     * came to more than the balance, or an overpayment. Recorded as a refund
     * voucher (RFD-0001...), stored as a negative payment so the invoice
     * balance, the cash received and the customer ledger all net it out.
     */
    public function recordRefund(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        abort_if($invoice->isDraft() || $invoice->status === 'cancelled', 422, 'Only an issued invoice can have a refund.');

        $due = round(-((float) $invoice->grand_total - (float) $invoice->paid_amount - (float) $invoice->credited_amount), 2);
        if ($due <= 0.004) {
            return back()->with('error', 'Nothing is owed to the customer on this invoice.');
        }

        $data = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0.01', 'max:' . $due],
            'refund_method' => ['required', 'string', 'in:' . implode(',', array_keys(config('payment_methods.methods')))],
            'refunded_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $invoice->invoice_date->toDateString()],
            'refund_reference' => ['nullable', 'string', 'max:80'],
            'refund_notes' => ['nullable', 'string', 'max:500'],
        ], [
            'refund_amount.max' => 'Only Rs. ' . inr($due) . ' is owed to the customer on this invoice.',
        ]);

        if ($invoice->company->isBooksLockedOn($data['refunded_at'])) {
            return back()->withErrors(['refunded_at' => "Books are locked up to {$invoice->company->books_locked_until->format('d M Y')}. Date the refund after that."])->withInput();
        }

        $payment = DB::transaction(function () use ($invoice, $data) {
            $company = $invoice->company()->lockForUpdate()->first();
            $invoice->refresh();

            // Checked again under the lock: two tabs must not refund twice.
            $owed = round((float) $invoice->payments()->sum('amount') + (float) $invoice->credited_amount - (float) $invoice->grand_total, 2);
            if ((float) $data['refund_amount'] > $owed + 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'refund_amount' => $owed > 0 ? 'Only Rs. ' . inr($owed) . ' is owed to the customer now.' : 'Nothing is owed to the customer any more.',
                ]);
            }

            // Own series, RFD-0001, so receipt numbers stay continuous.
            $n = Payment::where('company_id', $company->id)->where('amount', '<', 0)->count();
            do {
                $n++;
                $number = 'RFD-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            } while (Payment::where('company_id', $company->id)->where('receipt_number', $number)->exists());

            $payment = Payment::create([
                'user_id' => $invoice->user_id,
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'receipt_number' => $number,
                'received_at' => $data['refunded_at'],
                'amount' => -round((float) $data['refund_amount'], 2),
                'tds_amount' => 0,
                'method' => $data['refund_method'],
                'reference_number' => $data['refund_reference'] ?? null,
                'notes' => $data['refund_notes'] ?? null,
            ]);

            $paid = (float) $invoice->payments()->sum('amount');
            $credited = (float) $invoice->credited_amount;
            $settled = ($paid + $credited) >= (float) $invoice->grand_total - 0.004;
            $invoice->update([
                'paid_amount' => $paid,
                'balance' => round((float) $invoice->grand_total - $paid - $credited, 2),
                'status' => $settled ? 'paid' : ($paid > 0 ? 'partially_paid' : 'final'),
            ]);

            return $payment;
        });

        \App\Models\AuditLog::record('payment.refunded',
            'Refund Rs. ' . inr(abs((float) $payment->amount)) . ' · ' . strtoupper($payment->method) . " · Voucher {$payment->receipt_number} · Invoice {$invoice->invoice_number}",
            $payment
        );

        return back()->with('status', "Refund recorded. Voucher {$payment->receipt_number} issued.")
            ->with('status_action', ['label' => 'Print the refund voucher', 'href' => route('payments.receipt', ['payment' => $payment, 'inline' => 1])]);
    }

    public function deletePayment(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorizePayment($request, $payment);
        $invoice = $payment->invoice;

        // Books-lock: cannot reverse a payment whose date or whose underlying
        // invoice is in a closed FY — would silently re-open a settled balance.
        $company = $invoice->company;
        if ($company->isBooksLockedOn($payment->received_at)) {
            return redirect()->back()->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This payment cannot be reversed.");
        }

        // A receipt that adjusts an advance took its tax back in GSTR-1
        // Table 11B of that month. Once that return is filed, removing it
        // would change a filed return.
        if (\App\Services\CustomerAdvances::available()
            && ($adj = \App\Models\AdvanceAdjustment::where('payment_id', $payment->id)->first())
            && ($problem = app(\App\Services\CustomerAdvances::class)->filedProblem($company, \Illuminate\Support\Carbon::parse($adj->adjusted_on)))) {
            return redirect()->back()->with('error', $problem . ' This advance adjustment was reported in it, so it cannot be reversed here.');
        }

        // Capture snapshot BEFORE delete for the audit log.
        $snapshot = $payment->only([
            'receipt_number', 'amount', 'tds_amount', 'tds_section',
            'method', 'reference_number', 'received_at',
        ]);

        DB::transaction(function () use ($payment, $invoice) {
            // The same company lock recordPayment and credit notes take, then
            // the invoice read again under it: a payment or credit note saved
            // while this request was on its way would otherwise be overwritten
            // by the paid and credited figures loaded before the lock.
            $invoice->company()->lockForUpdate()->first();
            $invoice->refresh();

            $payment->delete();

            $paid = (float) $invoice->payments()->sum('amount');
            $credited = (float) $invoice->credited_amount;
            $balance = round((float) $invoice->grand_total - $paid - $credited, 2);
            $settled = round($paid + $credited, 2) >= round((float) $invoice->grand_total, 2);
            $status = $settled ? 'paid' : ($paid > 0 ? 'partially_paid' : 'final');

            $invoice->update([
                'paid_amount' => $paid,
                'balance' => $balance,
                'status' => $status,
            ]);
        });

        \App\Models\AuditLog::record('payment.reversed',
            "Receipt {$snapshot['receipt_number']} reversed · ₹" . inr($snapshot['amount']) . " · Invoice {$invoice->invoice_number}",
            $invoice,
            $snapshot
        );

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Payment reversed.');
    }

    private function authorizePayment(Request $request, Payment $payment): void
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
    }

    public function sendReminder(Request $request, Invoice $invoice, ReminderService $reminders): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        abort_unless($reminders->isEligible($invoice), 422, 'This invoice is not eligible for reminders.');

        $data = $request->validate([
            'channel' => ['required', 'in:email,whatsapp,sms'],
        ]);

        $record = $reminders->send($invoice, $data['channel'], 'manual');

        if ($record->status === 'sent') {
            return back()->with('status', "Reminder sent via {$data['channel']} to {$record->recipient}.");
        }
        if ($record->status === 'skipped') {
            // Not a failure — the invoice was paid (or cancelled) between the
            // eligibility check and the send. Tell the user politely, not with
            // a red error banner.
            return back()->with('status', $record->error ?: 'No reminder sent. This invoice is already settled.');
        }
        return back()->withErrors(['reminder' => $record->error ?: 'Failed to send reminder.']);
    }

    /**
     * Export invoices as a GSTR-1-friendly CSV for the user's CA.
     *
     * Format columns map directly to the GSTR-1 B2B / B2C(L) sections:
     *   Invoice No, Date, Customer GSTIN, Customer Name, State, B2B/B2C,
     *   Reverse Charge, Place of Supply, Invoice Type, Taxable Value,
     *   CGST, SGST, IGST, Cess, Total, HSN/SAC summary
     *
     * Period accepted via ?from=YYYY-MM-DD&to=YYYY-MM-DD (defaults to current month).
     */
    public function gstr1Csv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $company = $request->user()->ensureCompany();
        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfMonth();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        // Same build as the GSTR-1 page, the offline-tool workbook and GSTR-3B.
        $g = app(\App\Services\Gstr1Builder::class)->build($company, $from, $to);

        $invoices = $company->invoices()
            ->whereIn('status', ['final', 'partially_paid', 'paid'])
            ->whereBetween('invoice_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['customer.state', 'placeOfSupply', 'items', 'originalInvoice'])
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
        $notes = \App\Models\CreditNote::where('company_id', $company->id)
            ->whereBetween('credit_note_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['invoice.customer.state', 'invoice.placeOfSupply'])
            ->orderBy('credit_note_date')->orderBy('id')
            ->get();

        $filename = 'gstr1-' . $from->format('Y-m') . '-to-' . $to->format('Y-m') . '.csv';

        return response()->streamDownload(function () use ($invoices, $notes, $g, $company, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            $n = fn ($v) => number_format((float) $v, 2, '.', '');
            $table = function (Invoice $inv): string {
                if ($inv->isDebitNote()) {
                    // Reported as a note (type D) against its invoice, like
                    // GSTR-1 itself: 9B, or netted into 7 for a small B2C sale.
                    $orig = $inv->originalInvoice ?? $inv;
                    if (! empty($inv->billedCustomer()?->gstin)) {
                        return 'CDNR (9B)';
                    }

                    return ($orig->isExport() || ($orig->is_interstate && (float) $orig->grand_total > \App\Services\Gstr1Builder::b2clLimit($orig->invoice_date)))
                        ? 'CDNUR (9B)' : 'B2CS (7)';
                }
                if ($inv->isExport()) {
                    return 'Export (6A)';
                }
                if ($inv->isSez()) {
                    return 'SEZ (6B)';
                }
                if (! empty($inv->billedCustomer()?->gstin)) {
                    return $inv->reverse_charge ? 'B2B (4B)' : 'B2B (4A)';
                }

                return ($inv->is_interstate && (float) $inv->grand_total > \App\Services\Gstr1Builder::b2clLimit($inv->invoice_date)) ? 'B2CL (5)' : 'B2CS (7)';
            };

            // Context block
            csv_put($out, ["GSTR-1 Outward Supplies"]);
            csv_put($out, ["Supplier", $company->name . ($company->gstin ? ' (GSTIN: ' . $company->gstin . ')' : '')]);
            csv_put($out, ["Period", $from->format('d-M-Y') . ' to ' . $to->format('d-M-Y')]);
            csv_put($out, ["Generated", now()->format('d-M-Y H:i')]);
            csv_put($out, []);

            // Invoice register
            csv_put($out, [
                'Invoice No', 'Date', 'Customer Name', 'Customer GSTIN', 'Customer State',
                'Type', 'Reverse Charge', 'Place of Supply', 'Invoice Type',
                'Taxable Value (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'IGST (Rs.)', 'Cess (Rs.)', 'Round-off', 'Total (Rs.)',
                'GSTR-1 Table',
            ]);

            $totalTaxable = $totalCgst = $totalSgst = $totalIgst = $totalGrand = 0;
            $b2bCount = $b2cCount = 0;

            foreach ($invoices as $inv) {
                // As issued, not as the customer row reads today: a GSTIN added
                // in June must not turn April's B2C invoices into B2B.
                $customer = $inv->billedCustomer();
                $isB2B = ! empty($customer?->gstin);
                $isB2B ? $b2bCount++ : $b2cCount++;

                $totalTaxable += (float) $inv->subtotal;
                $totalCgst += (float) $inv->total_cgst;
                $totalSgst += (float) $inv->total_sgst;
                $totalIgst += (float) $inv->total_igst;
                $totalGrand += (float) $inv->grand_total;

                // A reverse-charge invoice carries ₹0 tax but is still a tax
                // invoice (the recipient pays), and so is a zero-rated export or
                // SEZ supply under LUT ("supply meant for export under LUT"):
                // only composition dealers and exempt/nil supplies issue a
                // bill of supply (Rule 49).
                $invoiceType = $inv->isDebitNote() ? 'Debit Note' : (($inv->isCompositionBill()
                    || (($inv->total_tax ?? 0) == 0 && ! $inv->reverse_charge && ! $inv->isZeroRated()))
                    ? 'Bill of Supply' : 'Tax Invoice');

                csv_put($out, [
                    $inv->invoice_number,
                    $inv->invoice_date?->format('d-M-Y'),
                    $customer?->name,
                    $customer?->gstin ?: '',
                    $customer?->state?->name ?: '',
                    $isB2B ? 'B2B' : 'B2C',
                    $inv->reverse_charge ? 'Yes' : 'No',
                    $inv->placeOfSupply?->name ?: '',
                    $invoiceType,
                    $n($inv->subtotal),
                    $n($inv->total_cgst),
                    $n($inv->total_sgst),
                    $n($inv->total_igst),
                    '0.00',
                    $n($inv->round_off ?? 0),
                    $n($inv->grand_total),
                    $table($inv),
                ]);
            }

            csv_put($out, []);
            csv_put($out, [
                '', '', '', '', '', 'TOTAL', '', '', '',
                $n($totalTaxable), $n($totalCgst), $n($totalSgst), $n($totalIgst), '0.00', '', $n($totalGrand), '',
            ]);
            csv_put($out, []);
            csv_put($out, ["Summary"]);
            csv_put($out, ["B2B Invoices (with GSTIN)", $b2bCount]);
            csv_put($out, ["B2C Invoices (without GSTIN)", $b2cCount]);
            csv_put($out, ["Total Invoices", $b2bCount + $b2cCount]);

            // Credit notes (Table 9B; notes on small B2C invoices net inside Table 7)
            csv_put($out, []);
            csv_put($out, ["Credit Notes (GSTR-1 Table 9B)"]);
            csv_put($out, ['Note No', 'Date', 'Against Invoice', 'Invoice Date', 'Customer Name', 'Customer GSTIN',
                'Taxable Value (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'IGST (Rs.)', 'Note Value (Rs.)', 'GSTR-1 Table']);
            foreach ($notes as $cn) {
                $inv = $cn->invoice;
                $customer = $inv?->billedCustomer();
                $where = ! $inv ? '' : (! empty($customer?->gstin) ? 'CDNR (9B)'
                    : (in_array($table($inv), ['B2CL (5)', 'Export (6A)'], true) ? 'CDNUR (9B)' : 'Netted in B2CS (7)'));
                csv_put($out, [
                    $cn->credit_note_number, $cn->credit_note_date?->format('d-M-Y'),
                    $inv?->invoice_number, $inv?->invoice_date?->format('d-M-Y'),
                    $customer?->name, $customer?->gstin ?: '',
                    $n($cn->taxable_value), $n($cn->total_cgst), $n($cn->total_sgst), $n($cn->total_igst), $n($cn->amount), $where,
                ]);
            }
            if ($notes->isEmpty()) {
                csv_put($out, ['None in this period']);
            }

            // Table-wise totals and the GSTR-3B tie-out
            csv_put($out, []);
            csv_put($out, ["GSTR-1 Table-wise Totals"]);
            csv_put($out, ['Table', 'Section', 'Records', 'Taxable Value (Rs.)', 'IGST (Rs.)', 'CGST (Rs.)', 'SGST/UTGST (Rs.)']);
            foreach ($g['tables'] as $t) {
                csv_put($out, [$t['table'], $t['label'], $t['records'], $n($t['taxable']), $n($t['igst']), $n($t['cgst']), $n($t['sgst'])]);
            }
            $s = $g['summary'];
            csv_put($out, []);
            csv_put($out, ['GSTR-3B 3.1(a) - net taxable outward (excl. reverse charge)', '', '', $n($s['taxable']), $n($s['igst']), $n($s['cgst']), $n($s['sgst'])]);
            csv_put($out, ['GSTR-3B 3.1(c) - nil rated', '', '', $n($s['nil'])]);

            // HSN-wise summary (Table 12), B2B and B2C separately
            csv_put($out, []);
            csv_put($out, ["HSN/SAC Summary (GSTR-1 Table 12)"]);
            csv_put($out, ['Tab', 'HSN/SAC', 'Description', 'UQC', 'Total Quantity', 'Rate (%)', 'Total Value (Rs.)', 'Taxable Value (Rs.)', 'CGST (Rs.)', 'SGST (Rs.)', 'IGST (Rs.)']);
            foreach ($g['hsn'] as $h) {
                csv_put($out, [
                    $h['tab'], $h['hsn'] ?: '-', $h['description'], $h['uqc'],
                    number_format((float) $h['qty'], 2, '.', ''), 0 + (float) $h['rate'],
                    $n($h['value']), $n($h['taxable']), $n($h['cgst']), $n($h['sgst']), $n($h['igst']),
                ]);
            }

            // Documents issued (Table 13)
            csv_put($out, []);
            csv_put($out, ["Documents Issued (GSTR-1 Table 13)"]);
            csv_put($out, ['Nature of Document', 'Sr. No. From', 'Sr. No. To', 'Total Number', 'Cancelled']);
            foreach ($g['docs'] as $d) {
                csv_put($out, [$d['nature'], $d['from'], $d['to'], $d['total'], $d['cancelled']]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items.product:id,name', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']);
        $amountInWords = NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency);
        $style = $invoice->style ?: 'classic';

        // Default to ink-saving "print" mode for downloads. Users who want the
        // colourful version can append ?color=1 to the URL.
        $print = ! $request->boolean('color');

        // CGST Rule 48(1): goods → 3 copies, services → 2 copies. Auto-detected
        // from line items. Caller can override the count with ?copies=1|2|3, or
        // pick exactly which copies with ?copyTypes=recipient,transporter,supplier.
        $copyLabels = $request->filled('copyTypes')
            ? $invoice->copyLabelsFor(array_filter(array_map('trim', explode(',', (string) $request->input('copyTypes')))))
            : $invoice->copyLabels(
                $request->has('copies')
                    ? max(1, min(3, (int) $request->input('copies')))
                    : $invoice->defaultCopyCount()
            );

        $pdf = \App\Support\InvoicePdf::make(compact('invoice', 'amountInWords', 'style', 'print', 'copyLabels'));

        $filename = 'invoice-' . $invoice->filenameSafeNumber() . '.pdf';

        return $pdf->download($filename);
    }

    public function printView(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['items.product:id,name', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']);
        $amountInWords = NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency);

        // Thermal 80mm receipt layout for kirana/retail counter printers (2"/3").
        // Same data, different template — @page size: 80mm + single-column flow.
        // Selected via ?format=thermal so the existing "Print view" button keeps
        // its A4 behaviour and the new "Thermal print" button passes the flag.
        $format = $request->query('format') === 'thermal' ? 'thermal' : 'a4';
        if ($format === 'thermal') {
            return view('invoices.print-thermal', compact('invoice', 'amountInWords'));
        }

        return view('invoices.print', compact('invoice', 'amountInWords'));
    }

    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);
    }

    /**
     * Server-side safety net for line-item descriptions.
     *
     * If the JS combobox failed to propagate the product name into the
     * description field — or if the user typed a placeholder like "0" — fall
     * back to the product's name so the PDF doesn't end up showing "0" or
     * an empty description column. We never overwrite a real, meaningful
     * description that the user typed; we only fill the obviously-bad ones.
     */
    /**
     * The web form sends one invoice-level discount instead of a discount per
     * line. Spread it across the lines before tax. Requests that still send
     * per-line discounts (the API, older clients) are left exactly as they are.
     */
    /**
     * An advance on a draft cannot exceed the bill: at issue it becomes a
     * receipt, and a receipt larger than the invoice would leave a negative
     * balance nobody asked for.
     */
    /**
     * How the "Paid amount" was paid, for the receipt booked at issue. Nothing
     * paid, nothing stored.
     */
    private function paidVia(array $data): array
    {
        $paid = (float) ($data['paid_amount'] ?? 0) > 0;

        return [
            'paid_method' => $paid ? ($data['paid_method'] ?? null) : null,
            'paid_reference' => $paid ? (trim((string) ($data['paid_reference'] ?? '')) ?: null) : null,
        ];
    }

    /**
     * Rows (1-based) with no HSN/SAC code, when the code is required: Rule
     * 46(g) once either party has a GSTIN, the same rule the invoice form
     * applies on save. A draft made from a quotation, whose form does not
     * ask for it, could otherwise be issued without one.
     *
     * @return list<int>
     */
    private function rowsMissingHsn(Invoice $invoice): array
    {
        if (! $invoice->company?->gstin && ! $invoice->billedCustomer()?->gstin) {
            return [];
        }

        return $invoice->items()->orderBy('sort_order')->orderBy('id')->get()->values()
            ->filter(fn ($item) => trim((string) $item->hsn_sac) === '')
            ->keys()->map(fn ($k) => $k + 1)->all();
    }

    /**
     * Work a draft's tax out again from its saved lines, for the customer's
     * and business's states as they are now (finalize(), when the split it was
     * saved with no longer matches). Same calculation as saving the draft.
     * False, changing nothing, when an amount already received would exceed
     * the new total.
     */
    private function refreshTaxBasis(Invoice $invoice): bool
    {
        $company = $invoice->company;
        $customer = $invoice->customer;
        $posState = \App\Support\PlaceOfSupply::resolve($invoice->overriddenPlaceOfSupply(), $customer->state_id);
        [$isInterstate, $noTax] = $this->calculator->taxBasis(
            $company->state_id, $posState, $invoice->supply_type ?: 'regular', (bool) $invoice->reverse_charge
        );
        $noTax = $noTax || (bool) $company->composition_dealer;
        $lines = $invoice->items()->get()->map(fn ($i) => $i->only([
            'product_id', 'description', 'hsn_sac', 'quantity', 'unit', 'rate', 'discount', 'gst_rate', 'sort_order',
            'tax_category', 'cess_rate', 'cess_per_unit',
        ]))->all();
        $calc = $this->calculator->recalculate($invoice, $lines, $isInterstate, $noTax);

        $paid = (float) $invoice->paid_amount;
        if ($paid > (float) $calc['totals']['grand_total'] + 0.001) {
            return false;
        }

        DB::transaction(function () use ($invoice, $posState, $calc, $isInterstate, $paid) {
            // Issued by another request meanwhile: finalize() finds that next.
            if (! $invoice->lockIfDraft()) {
                return;
            }
            $invoice->update([
                'is_interstate' => $isInterstate,
                'place_of_supply_state_id' => $posState,
                ...$calc['totals'],
                'balance' => max(0, round($calc['totals']['grand_total'] - $paid, 2)),
            ]);
            $invoice->items()->delete();
            $invoice->items()->createMany($calc['items']);
        });
        $invoice->refresh();

        return true;
    }

    private function guardPaidAmount(array $data, array $calc): void
    {
        \App\Support\AmountLimits::guardTotals($calc['totals']);
        $paid = round((float) ($data['paid_amount'] ?? 0), 2);
        $grand = (float) $calc['totals']['grand_total'];
        if ($paid > $grand + 0.001) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'paid_amount' => 'Paid amount (₹' . inr($paid) . ') cannot be more than the grand total (₹' . inr($grand) . ').',
            ]);
        }
    }

    private function applyInvoiceDiscount(array $data): array
    {
        if (! array_key_exists('invoice_discount', $data)) {
            return $data;
        }

        // Against what the lines come to after their own discounts, so the two
        // together can never exceed the items total.
        $gross = $this->calculator->valueAfterLineDiscounts($data['items']);
        if ((float) $data['invoice_discount'] > $gross + 0.001) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'invoice_discount' => 'Discount (₹' . inr((float) $data['invoice_discount']) . ') cannot be more than the items total (₹' . inr($gross) . ').',
            ]);
        }

        $data['items'] = $this->calculator->apportionDiscount($data['items'], (float) ($data['invoice_discount'] ?? 0));

        return $data;
    }

    private function hydrateProductDescriptions(array $data, int $companyId): array
    {
        if (empty($data['items']) || ! is_array($data['items'])) {
            return $data;
        }

        // Collect product ids referenced by any item to fetch in one query.
        $productIds = collect($data['items'])
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return $data;
        }

        $productNames = \App\Models\Product::query()
            ->where('company_id', $companyId)
            ->whereIn('id', $productIds)
            ->pluck('name', 'id');

        foreach ($data['items'] as $i => $item) {
            $pid = $item['product_id'] ?? null;
            if (! $pid || ! isset($productNames[$pid])) {
                continue;
            }
            $desc = trim((string) ($item['description'] ?? ''));
            // Treat empty / "0" / "0.0" / "0.00" etc. as "needs fallback" — these
            // are the failure modes we've seen from a broken combobox or a stray
            // numeric paste. A real description like "Item #0" passes through.
            $looksLikeJunk = $desc === '' || preg_match('/^0+(\.0+)?$/', $desc) === 1;
            if ($looksLikeJunk) {
                $data['items'][$i]['description'] = $productNames[$pid];
            }
        }

        return $data;
    }

    /**
     * Validate the invoice form.
     *
     * Accepts the full Company instance (not just id) so HSN/SAC validation
     * can be conditional: HSN is legally required ONLY when at least one
     * party is GST-registered (Rule 46(g)). Cash sales between two
     * unregistered parties don't need HSN — forcing it would be friction
     * without compliance value.
     */
    private function validateInvoice(Request $request, \App\Models\Company $company): array
    {
        $companyId = $company->id;
        $customerId = (int) $request->input('customer_id');
        $customer = $customerId ? $company->customers()->find($customerId) : null;
        $hsnRequired = ! empty($company->gstin) || ! empty($customer?->gstin);

        $rules = [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'document_type' => ['nullable', Rule::in(['invoice', 'debit_note'])],
            'original_invoice_id' => ['nullable', 'integer'],
            // Custom invoice number, available to every business.
            //
            // Rule 46(b) requires a consecutive series unique to the financial
            // year, and a GST-registered supplier remains responsible for that.
            // But the series belongs to the business, not to us: a firm moving
            // over mid-year has to continue the numbering its books and its
            // buyers already carry, and refusing that forces them to either
            // restart their series or stay on their old tool.
            //
            // So the field is editable and the one thing that would actually
            // produce a defective document - two invoices sharing a number,
            // which breaks the buyer's input credit - is refused outright.
            // A custom number also teaches the counter (see
            // Company::learnSeriesFrom) so later auto-numbers continue the
            // same series rather than diverging from it.
            // Rule 46(b): at most 16 characters, letters/digits/"-"/"/" only.
            'invoice_number' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9\/-]+$/',
                Rule::unique('invoices', 'invoice_number')
                    ->where(fn ($q) => $q->where('company_id', $companyId))
                    ->ignore($request->route('invoice')?->id)],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'reverse_charge' => ['nullable', 'boolean'],
            ...\App\Support\ZeroRatedSupply::rules(),
            'style' => ['nullable', 'string', 'in:' . implode(',', array_keys(config('invoice_styles')))],
            'transporter_name' => ['nullable', 'string', 'max:120'],
            'transporter_id' => ['nullable', 'string', 'max:40'],
            'vehicle_number' => ['nullable', 'string', 'max:30'],
            'transport_mode' => ['nullable', 'string', 'in:Road,Rail,Air,Ship'],
            'eway_bill_number' => ['nullable', 'string', 'max:30'],
            // Ship-to override (goods delivered somewhere other than Bill-to).
            'ship_to_name' => ['nullable', 'string', 'max:255'],
            'ship_to_address_line1' => ['nullable', 'string', 'max:255'],
            'ship_to_address_line2' => ['nullable', 'string', 'max:255'],
            'ship_to_city' => ['nullable', 'string', 'max:100'],
            'ship_to_state_id' => ['nullable', 'exists:states,id'],
            // Place of supply chosen instead of the customer's state (blank = automatic).
            ...\App\Support\PlaceOfSupply::rules(),
            'ship_to_postal_code' => ['nullable', 'string', 'max:10'],
            'ship_to_gstin' => ['nullable', 'string', new \App\Rules\ValidGstin(
                $request->input('ship_to_state_id') ? (int) $request->input('ship_to_state_id') : null
            )],
            'notes' => ['nullable', 'string'],
            'terms' => ['nullable', 'string'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_method' => ['nullable', Rule::in(array_keys(config('payment_methods.methods', [])))],
            'paid_reference' => ['nullable', 'string', 'max:80'],
            // One discount for the whole invoice (the form's bottom box); it is
            // spread across the lines before tax - see apportionDiscount().
            'invoice_discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'nullable',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('company_id', $companyId)),
            ],
            // Description is OPTIONAL — if blank and a product is picked, the
            // server backfills it from the product's name (see hydrateProduct-
            // Descriptions). Cap at 150 — the invoice_items.description column
            // is VARCHAR(255), and 150 is plenty for a real line-item description.
            'items.*.description' => ['nullable', 'string', 'max:150'],
            // HSN required only when either party is GST-registered.
            'items.*.hsn_sac' => [$hsnRequired ? 'required' : 'nullable', 'string', 'max:10'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:' . \App\Support\AmountLimits::QUANTITY, 'decimal:0,3'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:' . \App\Support\AmountLimits::MONEY, 'decimal:0,2'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.gst_rate' => ['required', 'numeric', 'in:' . implode(',', config('gst.allowed_values'))],
            // Tax category (nil / exempt / non-GST) and compensation cess.
            ...\App\Support\TaxCategory::itemRules(),
        ];

        return $request->validate($rules, $this->itemErrorMessages($request));
    }

    /** Most invoices one bulk action takes at a time. */
    public const BULK_LIMIT = 50;

    /**
     * Invoices list, bulk "Download PDFs": one ZIP with the PDF of every
     * selected issued invoice (drafts have no number yet and are skipped).
     * Each PDF is the same as the invoice's own Download PDF.
     */
    public function bulkPdf(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $invoices = $this->bulkSelection($request);
        if ($invoices instanceof RedirectResponse) {
            return $invoices;
        }
        $issued = $invoices->reject(fn (Invoice $inv) => $inv->isDraft());
        if ($issued->isEmpty()) {
            return back()->with('error', 'Drafts have no PDF to send yet. Select issued invoices to download.');
        }

        $path = tempnam(sys_get_temp_dir(), 'inv-zip-');
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'The ZIP file could not be made. Try again.');
        }
        $used = [];
        foreach ($issued as $invoice) {
            $name = 'invoice-' . $invoice->filenameSafeNumber();
            $file = $name . '.pdf';
            for ($n = 2; isset($used[$file]); $n++) {
                $file = $name . '-' . $n . '.pdf';
            }
            $used[$file] = true;
            $zip->addFromString($file, $this->renderInvoicePdf($invoice));
        }
        $zip->close();

        \App\Models\AuditLog::record('invoice.bulk_pdf', count($used) . ' invoice PDFs downloaded as a ZIP', null);

        return response()->download($path, 'invoices-' . now()->format('Y-m-d') . '.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Invoices list, bulk "Send reminders": the payment reminder email for
     * each selected invoice that still has money owed and a customer email.
     * The same mail and daily limit as the reminder on the invoice page.
     */
    public function bulkRemind(Request $request, ReminderService $reminders): RedirectResponse
    {
        $invoices = $this->bulkSelection($request);
        if ($invoices instanceof RedirectResponse) {
            return $invoices;
        }

        $sent = 0;
        $notDue = 0;
        $noEmail = 0;
        $failed = 0;
        foreach ($invoices as $invoice) {
            if (! $reminders->isEligible($invoice)) {
                $notDue++;
                continue;
            }
            $record = $reminders->send($invoice, 'email', 'manual');
            match (true) {
                $record->status === 'sent' => $sent++,
                $record->status === 'skipped' => $notDue++,
                str_contains((string) $record->error, 'No email') => $noEmail++,
                default => $failed++,
            };
        }

        $parts = [];
        if ($notDue) {
            $parts[] = $notDue . ' ' . Str::plural('invoice', $notDue) . ' with nothing to pay';
        }
        if ($noEmail) {
            $parts[] = $noEmail . ' with no customer email';
        }
        if ($failed) {
            $parts[] = $failed . ' not sent, try again later';
        }
        $skipped = $parts ? ' Skipped: ' . implode(', ', $parts) . '.' : '';

        if ($sent === 0) {
            return back()->with('error', 'No reminder sent.' . $skipped);
        }

        return back()->with('status', 'Payment ' . Str::plural('reminder', $sent) . ' emailed for ' . $sent . ' ' . Str::plural('invoice', $sent) . '.' . $skipped);
    }

    /**
     * The invoices ticked on the list, limited to this user's own and to
     * BULK_LIMIT. A redirect back says what is wrong with the selection.
     *
     * @return \Illuminate\Support\Collection<int, Invoice>|RedirectResponse
     */
    private function bulkSelection(Request $request): \Illuminate\Support\Collection|RedirectResponse
    {
        $ids = collect((array) $request->input('ids', []))
            ->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return back()->with('error', 'Select at least one invoice first.');
        }
        if ($ids->count() > self::BULK_LIMIT) {
            return back()->with('error', 'Select up to ' . self::BULK_LIMIT . ' invoices at a time.');
        }
        $company = $request->user()->ensureCompany();

        return Invoice::query()
            ->where('user_id', $request->user()->id)
            ->where('company_id', $company->id)
            ->whereIn('id', $ids)
            ->orderBy('invoice_date')->orderBy('id')
            ->get();
    }

    /** The PDF bytes the invoice's own Download PDF gives, with its default copies. */
    private function renderInvoicePdf(Invoice $invoice): string
    {
        $invoice->load(['items.product:id,name', 'customer.state', 'company.state', 'placeOfSupply', 'shipToState']);
        $amountInWords = NumberToWords::indianRupees((float) $invoice->grand_total, $invoice->currency);
        $style = $invoice->style ?: 'classic';
        $print = true;
        $copyLabels = $invoice->copyLabels($invoice->defaultCopyCount());

        return \App\Support\InvoicePdf::make(compact('invoice', 'amountInWords', 'style', 'print', 'copyLabels'))
            ->output();
    }

    /**
     * Human, row-numbered messages for the per-item rules. Turns Laravel's
     * default "The items.2.hsn_sac field is required" into "Row 3: enter the
     * HSN/SAC code" so a user with a long invoice can see which line failed.
     */
    private function itemErrorMessages(Request $request): array
    {
        $messages = [
            'items.required' => 'Add at least one line item to the invoice.',
            'items.min' => 'Add at least one line item to the invoice.',
            'invoice_number.unique' => 'You already have an invoice with this number. Pick a different one, or leave it blank to auto-number.',
        ];

        foreach (array_keys((array) $request->input('items', [])) as $i) {
            $n = ((int) $i) + 1;
            $messages["items.$i.hsn_sac.required"] = "Row {$n}: enter the HSN/SAC code (required because a GSTIN is present).";
            $messages["items.$i.hsn_sac.max"] = "Row {$n}: the HSN/SAC code is too long.";
            $messages["items.$i.quantity.required"] = "Row {$n}: enter a quantity.";
            $messages["items.$i.quantity.numeric"] = "Row {$n}: quantity must be a number.";
            $messages["items.$i.quantity.min"] = "Row {$n}: quantity must be more than zero.";
            $messages["items.$i.rate.required"] = "Row {$n}: enter a rate.";
            $messages["items.$i.rate.numeric"] = "Row {$n}: rate must be a number.";
            $messages["items.$i.rate.min"] = "Row {$n}: rate cannot be negative.";
            $messages["items.$i.quantity.max"] = "Row {$n}: the quantity is too large.";
            $messages["items.$i.rate.max"] = "Row {$n}: the rate is too large.";
            $messages["items.$i.discount.numeric"] = "Row {$n}: discount must be a number.";
            $messages["items.$i.discount.min"] = "Row {$n}: discount cannot be negative.";
            $messages["items.$i.gst_rate.required"] = "Row {$n}: select a GST rate.";
            $messages["items.$i.gst_rate.in"] = "Row {$n}: choose a valid GST rate.";
            $messages["items.$i.description.max"] = "Row {$n}: the description is too long (max 150 characters).";
            $messages["items.$i.product_id.exists"] = "Row {$n}: the selected product is not valid.";
        }

        return $messages;
    }
}
