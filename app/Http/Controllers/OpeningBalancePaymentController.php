<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\OpeningBalancePayment;
use App\Models\Vendor;
use App\Services\OpeningBalances;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Money received from a customer, or paid to a vendor, against the balance
 * they started with here. Recorded from the party's ledger.
 */
class OpeningBalancePaymentController extends Controller
{
    public function storeCustomer(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->company_id === $request->user()->ensureCompany()->id, 403);

        return $this->store($request, $customer, route('customers.ledger', $customer));
    }

    public function storeVendor(Request $request, Vendor $vendor): RedirectResponse
    {
        abort_unless($vendor->user_id === $request->user()->id, 403);

        return $this->store($request, $vendor, route('vendors.ledger', $vendor));
    }

    public function destroyCustomer(Request $request, Customer $customer, OpeningBalancePayment $payment): RedirectResponse
    {
        abort_unless($customer->company_id === $request->user()->ensureCompany()->id, 403);

        return $this->destroy($customer, $payment, route('customers.ledger', $customer));
    }

    public function destroyVendor(Request $request, Vendor $vendor, OpeningBalancePayment $payment): RedirectResponse
    {
        abort_unless($vendor->user_id === $request->user()->id, 403);

        return $this->destroy($vendor, $payment, route('vendors.ledger', $vendor));
    }

    private function store(Request $request, Customer|Vendor $party, string $back): RedirectResponse
    {
        abort_unless(OpeningBalances::available(), 404);
        $service = app(OpeningBalances::class);
        $due = $service->due($party);
        $company = $party->company;

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', 'string', 'in:' . implode(',', array_keys(config('payment_methods.methods', [])))],
            'reference_number' => ['nullable', 'string', 'max:80'],
        ]);
        if ((float) $data['amount'] > $due + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Only ₹' . inr($due) . ' of the opening balance is left.']);
        }
        if ($party->opening_balance_on && $data['paid_on'] < $party->opening_balance_on->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => 'The date cannot be before the opening balance date (' . $party->opening_balance_on->format('d M Y') . ').']);
        }
        if ($company && $company->isBooksLockedOn($data['paid_on'])) {
            throw ValidationException::withMessages(['paid_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}."]);
        }

        $payment = OpeningBalancePayment::create([
            'company_id' => $party->company_id,
            'party_type' => OpeningBalances::typeOf($party),
            'party_id' => $party->id,
            'paid_on' => $data['paid_on'],
            'amount' => round((float) $data['amount'], 2),
            'method' => $data['method'],
            'reference_number' => $data['reference_number'] ?? null,
        ]);
        $word = $party instanceof Customer ? 'received from' : 'paid to';
        AuditLog::record('opening_balance.payment', '₹' . inr((float) $payment->amount) . " {$word} {$party->name} against the opening balance", $party);

        return redirect($back)->with('status', '₹' . inr((float) $payment->amount) . " {$word} {$party->name} recorded against the opening balance.");
    }

    private function destroy(Customer|Vendor $party, OpeningBalancePayment $payment, string $back): RedirectResponse
    {
        abort_unless($payment->party_type === OpeningBalances::typeOf($party) && (int) $payment->party_id === (int) $party->id, 404);
        $company = $party->company;
        if ($company && $company->isBooksLockedOn($payment->paid_on->toDateString())) {
            return redirect($back)->with('error', "Books are locked up to {$company->books_locked_until->format('d M Y')}. This entry cannot be removed.");
        }
        $amount = (float) $payment->amount;
        $payment->delete();
        AuditLog::record('opening_balance.payment_removed', '₹' . inr($amount) . " against the opening balance of {$party->name} removed", $party);

        return redirect($back)->with('status', 'Entry removed.');
    }
}
