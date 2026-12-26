<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Rules\ValidGstin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $company = $request->user()->ensureCompany();

        $customers = $company->customers()
            ->with('state')
            ->withDues(\App\Models\Invoice::todayInIndia())
            // Name, mobile, email or GSTIN, as on the website.
            ->when(trim((string) $request->search), fn ($q, $s) => $q->search($s))
            ->orderBy('name')
            ->paginate(min((int) $request->integer('per_page', 20), 100));

        return CustomerResource::collection($customers);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $user->ensureCompany();

        $data = $this->validated($request);
        $data['company_id'] = $company->id;
        $customer = $user->customers()->create($data);
        $customer->load('state');

        return (new CustomerResource($customer))->response()->setStatusCode(201);
    }

    public function show(Request $request, Customer $customer): CustomerResource
    {
        $this->authorizeCustomer($request, $customer);
        $customer->load('state');

        return new CustomerResource($customer);
    }

    /**
     * Customer ledger — chronological debits (invoices) and credits (payments +
     * credit notes) with a running balance. Mirrors the web CustomerController::ledger
     * exactly so the figures match the desktop report a CA reconciles against.
     */
    public function ledger(Request $request, Customer $customer): JsonResponse
    {
        $this->authorizeCustomer($request, $customer);
        // The website's own ledger, so the two can never disagree: opening
        // balance, advances and refunds included.
        $ledger = app(\App\Http\Controllers\CustomerController::class)->ledgerData($request, $customer->company, $customer);
        $totals = $ledger['totals'];

        // App versions in use know three entry types and stop working on any
        // other, so the rest are sent as the nearest of those. The wording
        // (particulars) still says what each one is.
        $typeForApp = ['opening' => 'invoice', 'advance' => 'payment', 'refund' => 'payment'];
        $day = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
        $entries = $ledger['entries']->map(fn ($e) => [
            'date' => $day($e['date']),
            'type' => $typeForApp[$e['type']] ?? $e['type'],
            'ref' => $e['ref'],
            'particulars' => $e['particulars'],
            'debit' => $e['debit'],
            'credit' => $e['credit'],
            'balance' => round($e['balance'], 2),
        ])->values();

        return response()->json([
            'customer' => new CustomerResource($customer),
            'totals' => $totals,
            'entries' => $entries,
        ]);
    }

    public function update(Request $request, Customer $customer): CustomerResource
    {
        $this->authorizeCustomer($request, $customer);
        $customer->update($this->validated($request));
        $customer->load('state');

        return new CustomerResource($customer);
    }

    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        $this->authorizeCustomer($request, $customer);

        if ($blocker = $customer->deletionBlocker()) {
            return response()->json(['message' => $blocker], 422);
        }

        $customer->delete();

        return response()->json(['message' => 'Customer deleted.']);
    }

    private function authorizeCustomer(Request $request, Customer $customer): void
    {
        // Match the web controller: ownership is by user_id, which lets a user
        // touch customers across any of their companies.
        abort_unless($customer->user_id === $request->user()->id, 403);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // A GSTIN left as it was saved is not checked again, as on the web.
            'gstin' => ['nullable', 'string', new ValidGstin($request->input('state_id') ? (int) $request->input('state_id') : null, $request->route('customer')?->gstin)],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_id' => ['required', 'exists:states,id'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'country' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $data['country'] = $data['country'] ?? 'India';

        return $data;
    }
}
