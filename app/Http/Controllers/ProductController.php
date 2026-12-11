<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user()->ensureCompany();

        // active | archived | all.
        //
        // This used to be a single "Show archived" checkbox, which did not say
        // what it did: ticking it did not add the archived products to the list,
        // it replaced the list with only them. Three named states say plainly
        // which set you are looking at.
        //
        // `only_inactive=1` was the old spelling and is still sitting in
        // bookmarks and browser history, so it keeps working and means archived.
        $status = $request->query('status');
        if (! in_array($status, ['active', 'archived', 'all'], true)) {
            $status = $request->boolean('only_inactive') ? 'archived' : 'active';
        }

        $products = $company->products()
            // The list asks each row whether it has any history, to decide
            // between Archive and Delete. Counting here keeps that one query
            // instead of one per row.
            ->withCount(['invoiceItems', 'purchaseBillItems', 'quotationItems', 'stockMovements'])
            // Stock on hand for items that track it, in the same query.
            ->withSum('stockMovements', 'quantity')
            // Stock filters use the real stock on hand: opening stock plus every movement.
            ->when(in_array($request->stock, ['low', 'out'], true), function ($q) use ($request) {
                $onHand = '(products.opening_stock + COALESCE((SELECT SUM(sm.quantity) FROM stock_movements sm WHERE sm.product_id = products.id), 0))';
                $q->where('track_stock', true);
                $request->stock === 'out'
                    ? $q->whereRaw("{$onHand} <= 0")
                    : $q->whereNotNull('low_stock_level')->whereRaw("{$onHand} > 0")->whereRaw("{$onHand} <= products.low_stock_level");
            })
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('name', $s)
                  ->orWhereLiteralLike('sku', $s)
                  ->orWhereLiteralLike('hsn_sac', $s);
            }))
            ->when($request->kind, fn ($q, $k) => $q->where('kind', $k))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'archived', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        // Shown on the Archived tab. Without it there is no way to tell an
        // empty archive from a filter that is hiding things from you.
        $archivedCount = $company->products()->where('is_active', false)->count();

        // Inventory at a glance, for items that track stock: what it is worth,
        // what is running low and what has run out.
        // The value counts archived items too: their goods are still on the
        // shelf, and the card opens the Stock summary, which counts them.
        $allTracked = $company->products()->where('track_stock', true)
            ->withSum('stockMovements', 'quantity')
            ->get(['id', 'is_active', 'opening_stock', 'low_stock_level', 'purchase_rate', 'rate']);
        $tracked = $allTracked->where('is_active', true);
        // At weighted average cost, or sale price when no cost is known, the
        // same figure as the Stock summary the card opens.
        $costs = $tracked->isEmpty() ? [] : app(\App\Services\StockValuation::class)->asOn($company, now('Asia/Kolkata'), $allTracked->pluck('id')->all());
        $inventory = $tracked->isEmpty() ? null : [
            'items' => $tracked->filter(fn ($p) => $p->stockOnHand() > 0)->count(),
            'value' => round($allTracked->sum(fn ($p) => round(max(0, $p->stockOnHand()) * (float) ($costs[$p->id]['cost'] ?? $p->rate), 2)), 2),
            'low' => $tracked->filter(fn ($p) => $p->low_stock_level !== null && $p->stockOnHand() > 0 && $p->stockOnHand() <= (float) $p->low_stock_level)->count(),
            'out' => $tracked->filter(fn ($p) => $p->stockOnHand() <= 0)->count(),
        ];

        return view('products.index', compact('products', 'company', 'status', 'archivedCount', 'inventory'));
    }

    public function create(Request $request): View
    {
        $product = new Product([
            'kind' => 'goods',
            'unit' => 'NOS',
            'gst_rate' => 18,
            'is_active' => true,
        ]);
        // Pass company so the view can decide whether HSN/SAC is required —
        // Rule 46(g) only applies to GST-registered suppliers. Non-registered
        // shopkeepers shouldn't be forced to enter HSN at the catalogue level.
        $company = $request->user()->ensureCompany();
        return view('products.edit', compact('product', 'company'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        $data = $this->validated($request, $company->id);
        $data['user_id'] = $user->id;
        $data['company_id'] = $company->id;
        // DB column is NOT NULL — coerce missing HSN to empty string. Validation
        // already enforced "required" for GST-registered suppliers; if we land
        // here without HSN, the user is un-registered and the field is optional.
        $data['hsn_sac'] = $data['hsn_sac'] ?? '';
        if (array_key_exists('track_stock', $data)) {
            $data = $this->stockFields($data);
        }

        $product = Product::create($data);
        return redirect()->route('products.index')
            ->with('status', "Item '{$product->name}' added.")
            ->with('status_action', ['label' => 'Bill it on a new invoice', 'href' => route('invoices.create')]);
    }

    public function edit(Request $request, Product $product): View
    {
        $this->authorize($request, $product);
        // Same rationale as create() — view needs the company's GSTIN status.
        $company = $request->user()->ensureCompany();
        return view('products.edit', compact('product', 'company'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->authorize($request, $product);
        $data = $this->validated($request, $product->company_id, $product->id);
        // Same NOT-NULL coercion as store() — see comment there.
        $data['hsn_sac'] = $data['hsn_sac'] ?? '';
        if (array_key_exists('track_stock', $data)) {
            $data = $this->stockFields($data);
        }
        $product->update($data);
        return redirect()->route('products.index')
            ->with('status', "Item '{$product->name}' updated.");
    }

    /** Stock history of one item, with a running balance, and the adjust form. */
    public function stock(Request $request, Product $product): View
    {
        $this->authorize($request, $product);
        $movements = $product->stockMovements()->with('source')->orderBy('moved_on')->orderBy('id')->get();
        $running = (float) $product->opening_stock;
        $rows = $movements->map(function ($m) use (&$running) {
            $running = round($running + (float) $m->quantity, 3);

            return ['movement' => $m, 'balance' => $running];
        })->reverse()->values();

        // Valued the way the Stock summary and the P&L value it: weighted
        // average purchase cost, or the sale price when no cost is known.
        $cost = app(\App\Services\StockValuation::class)->asOn($product->company, now('Asia/Kolkata'), [$product->id])[$product->id]['cost'] ?? null;

        return view('products.stock', [
            'product' => $product,
            'rows' => $rows,
            'onHand' => $running,
            'cost' => $cost,
        ]);
    }

    /**
     * Add or remove stock by hand (damage, a return), or enter a physical
     * count: the shop counts the shelf and the books are set to that number,
     * the difference posted as one adjustment.
     */
    public function adjustStock(Request $request, Product $product): RedirectResponse
    {
        $this->authorize($request, $product);
        abort_unless($product->track_stock, 422, 'Turn on stock tracking for this item first.');
        $data = $request->validate([
            'direction' => ['required', 'in:in,out,count'],
            // A count can be zero (the shelf is empty); adding or removing nothing cannot.
            'quantity' => ['required', 'numeric', $request->input('direction') === 'count' ? 'min:0' : 'min:0.001', 'max:999999999'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:200'],
        ], [
            'quantity.min' => $request->input('direction') === 'count' ? 'The count cannot be below zero.' : 'Enter a quantity above zero.',
        ]);
        $company = $product->company;
        if ($company && $company->isBooksLockedOn($data['moved_on'])) {
            return back()->withInput()->withErrors(['moved_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. Date the adjustment after that."]);
        }
        $ledger = app(\App\Services\StockLedger::class);
        $unit = $product->unit;
        $num = fn (float $v) => 0 + round($v, 3);

        if ($data['direction'] === 'count') {
            $counted = round((float) $data['quantity'], 3);
            $books = $ledger->onHand($product, $data['moved_on']);
            $qty = round($counted - $books, 3);
            if (abs($qty) < 0.0005) {
                return redirect()->route('products.stock', $product)
                    ->with('status', "Stock already matches the count: {$num($counted)} {$unit}. Nothing changed.");
            }
            $ledger->adjust($product, $data['moved_on'], $qty,
                $data['reason'] . ": counted {$num($counted)}, books showed {$num($books)}", $request->user());

            return redirect()->route('products.stock', $product)
                ->with('status', 'Count saved. ' . ($qty > 0 ? 'Added ' : 'Removed ') . $num(abs($qty)) . " {$unit} to match. In stock now: " . $num($product->stockOnHand()) . '.');
        }

        $qty = (float) $data['quantity'] * ($data['direction'] === 'out' ? -1 : 1);
        $ledger->adjust($product, $data['moved_on'], $qty, $data['reason'], $request->user());

        return redirect()->route('products.stock', $product)
            ->with('status', ($qty > 0 ? 'Added ' : 'Removed ') . $num(abs($qty)) . ' ' . $unit . '. In stock now: ' . $num($product->stockOnHand()) . '.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->authorize($request, $product);

        // Keep history intact (GST audit trail, stock ledger). Archive the item
        // if it has ever been billed, bought or quoted, or has stock movements;
        // delete it only if it was never used. Deleting would also erase its
        // stock history, which cascades with the item.
        $usedOn = $product->usedOn();
        if ($usedOn !== null) {
            $product->update(['is_active' => false]);
            return redirect()->route('products.index')
                ->with('status', "'{$product->name}' is used on {$usedOn}, so it was archived, not deleted. It will not appear on new invoices. Restore it any time from the Archived tab.");
        }

        $product->delete();
        return redirect()->route('products.index')
            ->with('status', "'{$product->name}' deleted.");
    }

    /**
     * Put an archived product back in the catalogue.
     *
     * Archiving was reachable from the list but un-archiving was not. The only
     * route back was to tick a checkbox labelled "Show archived", open Edit on
     * the row, and happen to notice an "Active" tick box further down the form.
     * People reasonably read that as "archived means gone", which is the
     * opposite of what archiving is for.
     */
    public function restore(Request $request, Product $product): RedirectResponse
    {
        $this->authorize($request, $product);

        $product->update(['is_active' => true]);

        return redirect()->route('products.index')
            ->with('status', "'{$product->name}' restored. It will appear on new invoices again.");
    }

    /**
     * JSON endpoint used by the invoice form for autocomplete.
     * Scoped to the current active company.
     */
    public function search(Request $request): JsonResponse
    {
        $company = $request->user()->ensureCompany();
        $q = trim((string) $request->query('q', ''));

        $products = $company->products()
            ->where('is_active', true)
            ->when($q !== '', fn ($qb) => $qb->where(function ($w) use ($q) {
                $w->whereLiteralLike('name', $q)
                  ->orWhereLiteralLike('sku', $q)
                  ->orWhereLiteralLike('hsn_sac', $q);
            }))
            ->orderBy('name')
            ->limit(50)
            ->withSum('stockMovements', 'quantity')
            ->get()
            // "stock" is on hand for items that track it, null otherwise; the
            // invoice line shows it and warns when selling more than that.
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'hsn_sac' => $p->hsn_sac, 'unit' => $p->unit,
                'rate' => $p->rate, 'gst_rate' => $p->gst_rate, 'purchase_rate' => $p->purchase_rate,
                'tax_category' => $p->tax_category ?? 'taxable', 'cess_rate' => (float) ($p->cess_rate ?? 0),
                'cess_per_unit' => (float) ($p->cess_per_unit ?? 0),
                'stock' => $p->track_stock ? $p->stockOnHand() : null,
            ]);

        return response()->json($products);
    }

    /**
     * Lightweight JSON endpoint for "+ Add new product" inline-create from
     * inside the invoice form. Only name + rate + gst_rate are required; HSN,
     * SKU, kind, unit get sane defaults so a shopkeeper can save in two
     * keystrokes and fill the formal product record later from Products.
     *
     * Indian SME UX: most users at this point just want "name and price". The
     * full taxonomy (kind goods/service, UQC unit, 4-8 digit HSN) is captured
     * later in Products → Edit when they have time.
     */
    public function quickStore(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();
        $gstRates = config('gst.allowed_values');
        $uqcCodes = collect(config('uqc_units.codes'))->pluck('code')->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // HSN/SAC is required by Rule 46(g) on the invoice line, but at the
            // product level we let the user defer it. They'll still type it into
            // the invoice row if missing. 4-8 digits if provided.
            'hsn_sac' => ['nullable', 'string', 'regex:/^[0-9]{4,8}$/'],
            'rate' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'gst_rate' => ['required', 'numeric', Rule::in($gstRates)],
            'unit' => ['nullable', 'string', Rule::in($uqcCodes)],
            'kind' => ['nullable', 'in:goods,service'],
        ]);

        $product = Product::create([
            'user_id' => $user->id,
            'company_id' => $company->id,
            'name' => $data['name'],
            'hsn_sac' => $data['hsn_sac'] ?? '',
            'rate' => $data['rate'],
            'gst_rate' => $data['gst_rate'],
            'unit' => $data['unit'] ?? 'NOS',
            'kind' => $data['kind'] ?? 'goods',
            'is_active' => true,
        ]);

        return response()->json([
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'hsn_sac' => $product->hsn_sac,
            'unit' => $product->unit,
            'rate' => $product->rate,
            'gst_rate' => $product->gst_rate,
            'message' => "Item '{$product->name}' added.",
        ], 201);
    }

    private function authorize(Request $request, Product $product): void
    {
        abort_unless($product->user_id === $request->user()->id, 403);
    }

    private function validated(Request $request, int $companyId, ?int $ignoreId = null): array
    {
        $uqcCodes = collect(config('uqc_units.codes'))->pluck('code')->all();
        $gstRates = config('gst.allowed_values');

        // HSN is required only if the supplier (company) is GST-registered —
        // Rule 46(g) doesn't apply to non-registered dealers, so forcing the
        // field would just be friction. Unregistered shopkeepers can still
        // add an HSN if they want; it just won't block save when missing.
        $company = \App\Models\Company::find($companyId);
        $hsnRequired = ! empty($company?->gstin);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'nullable', 'string', 'max:60',
                Rule::unique('products', 'sku')
                    ->where(fn ($q) => $q->where('company_id', $companyId))
                    ->ignore($ignoreId),
            ],
            'kind' => ['required', 'in:goods,service'],
            // HSN: 4/6/8 digits (goods). SAC: 6 digits starting with 99 (service).
            // Allow either to keep the form simple; shopkeepers commonly enter 4.
            // Required only when supplier is GST-registered (see above).
            'hsn_sac' => [$hsnRequired ? 'required' : 'nullable', 'string', 'regex:/^[0-9]{4,8}$/'],
            'unit' => ['required', 'string', Rule::in($uqcCodes)],
            'rate' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'gst_rate' => ['required', 'numeric', Rule::in($gstRates)],
            // Nil rated / exempt / non-GST, and compensation cess: copied onto
            // new invoice lines when the item is picked.
            ...(\App\Support\TaxCategory::columnsReady() ? [
                'tax_category' => ['nullable', 'string', Rule::in(\App\Support\TaxCategory::ALL)],
                'cess_rate' => ['nullable', 'numeric', 'min:0', 'max:400'],
            ] : []),
            ...(\App\Support\TaxCategory::perUnitCessReady() ? [
                'cess_per_unit' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            ] : []),
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            // Stock (optional). Services never track stock.
            'track_stock' => ['nullable', 'boolean'],
            'opening_stock' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'low_stock_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'purchase_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ]);
    }

    /** Stock fields as stored: services and untracked items keep the defaults. */
    private function stockFields(array $data): array
    {
        $track = ($data['kind'] ?? 'goods') === 'goods' && ! empty($data['track_stock']);
        $data['track_stock'] = $track;
        $data['opening_stock'] = $track ? (float) ($data['opening_stock'] ?? 0) : ($data['opening_stock'] ?? 0);
        if (array_key_exists('low_stock_level', $data) && $data['low_stock_level'] === '') {
            $data['low_stock_level'] = null;
        }

        return $data;
    }
}
