<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\OpeningBalancePayment;
use App\Models\Vendor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Opening balances of customers and vendors, the way Tally and Zoho Books
 * keep them: an amount owed on the day the books start here, which shows as
 * the first line of the party's ledger, is aged from that date, counts in
 * receivables or payables, and is settled by recording money against it.
 */
class OpeningBalances
{
    private static ?bool $available = null;

    public static function available(): bool
    {
        return self::$available ??= Schema::hasColumn('customers', 'opening_balance')
            && Schema::hasColumn('vendors', 'opening_balance')
            && Schema::hasTable('opening_balance_payments');
    }

    public static function typeOf(Customer|Vendor $party): string
    {
        return $party instanceof Customer ? 'customer' : 'vendor';
    }

    /** Validation for the two fields on the customer and vendor forms. */
    public static function rules(): array
    {
        return [
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'opening_balance_on' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    /** The two fields from validated input, ready to save (nothing when the tables are not there yet). */
    public static function fromInput(array $data): array
    {
        if (! self::available() || ! array_key_exists('opening_balance', $data)) {
            return [];
        }
        $amount = round((float) ($data['opening_balance'] ?? 0), 2);

        return [
            'opening_balance' => $amount,
            'opening_balance_on' => $amount > 0 ? ($data['opening_balance_on'] ?? Carbon::now('Asia/Kolkata')->toDateString()) : null,
        ];
    }

    /**
     * The opening balance fields to save on a party, refusing an amount
     * below what has already been received or paid against it.
     */
    public function fieldsFor(Customer|Vendor|null $party, array $data): array
    {
        $fields = self::fromInput($data);
        if ($fields && $party?->exists) {
            $paid = (float) $this->payments($party)->sum('amount');
            if ($fields['opening_balance'] + 0.004 < $paid) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'opening_balance' => '₹' . inr($paid) . ' is already recorded against the opening balance. Remove those entries from the ledger first.',
                ]);
            }
        }

        return $fields;
    }

    /** @return Collection<int, OpeningBalancePayment> */
    public function payments(Customer|Vendor $party): Collection
    {
        if (! self::available()) {
            return collect();
        }

        return OpeningBalancePayment::where('company_id', $party->company_id)
            ->where('party_type', self::typeOf($party))->where('party_id', $party->id)
            ->orderBy('paid_on')->orderBy('id')->get();
    }

    /** What is still owed on the opening balance. */
    public function due(Customer|Vendor $party): float
    {
        if (! self::available() || (float) $party->opening_balance <= 0) {
            return 0.0;
        }

        return max(0.0, round((float) $party->opening_balance - (float) $this->payments($party)->sum('amount'), 2));
    }

    /**
     * Open opening balances of a company's customers or vendors, as aging
     * documents (party_id, party, gstin, due, balance).
     */
    public function agingDocs(Company $company, string $type): Collection
    {
        if (! self::available()) {
            return collect();
        }
        $parties = ($type === 'customer' ? $company->customers() : $company->vendors())
            ->where('opening_balance', '>', 0)->get();
        if ($parties->isEmpty()) {
            return collect();
        }
        $paid = OpeningBalancePayment::where('company_id', $company->id)->where('party_type', $type)
            ->whereIn('party_id', $parties->pluck('id'))
            ->selectRaw('party_id, SUM(amount) as s')->groupBy('party_id')->pluck('s', 'party_id');

        return $parties->map(fn ($p) => [
            'party_id' => $p->id,
            'party' => $p->name,
            'gstin' => $p->gstin,
            'due' => $p->opening_balance_on ?? $p->created_at,
            'balance' => round((float) $p->opening_balance - (float) ($paid[$p->id] ?? 0), 2),
        ])->filter(fn ($d) => $d['balance'] > 0.004)->values();
    }

    /** Total still owed on opening balances: receivables (customer) or payables (vendor). */
    public function total(Company $company, string $type): float
    {
        return round((float) $this->agingDocs($company, $type)->sum('balance'), 2);
    }
}
