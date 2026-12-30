<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\OtherReceipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Other income and money received that is not from a sale. */
class OtherReceiptController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(OtherReceipt::available(), 404);
        $company = $request->user()->ensureCompany();
        $base = OtherReceipt::where('company_id', $company->id);

        return view('finance.other-income', [
            'company' => $company,
            'rows' => (clone $base)->orderByDesc('received_on')->orderByDesc('id')->paginate(30),
            'incomeTotal' => (float) (clone $base)->income()->sum('amount'),
            'allTotal' => (float) (clone $base)->sum('amount'),
            'editing' => $request->integer('edit') ? (clone $base)->find($request->integer('edit')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->ensureCompany();
        $row = self::add($company, $request->user()->id, $request->validate(self::rules(), self::messages()));

        return redirect()->route('finance.other-income.index')->with('status', $row->categoryLabel() . ' of ₹' . inr($row->amount) . ' added.');
    }

    public function update(Request $request, OtherReceipt $otherReceipt): RedirectResponse
    {
        $company = $this->own($request, $otherReceipt);
        $data = $request->validate(self::rules(), self::messages());
        self::guardLock($company, $otherReceipt->received_on);
        self::guardLock($company, $data['received_on']);
        $otherReceipt->update($data);
        // The bank line says a fixed amount: an entry changed away from it is no longer that line.
        BankStatementLine::where('company_id', $company->id)->where('matched_type', $otherReceipt->getMorphClass())->where('matched_id', $otherReceipt->id)
            ->whereRaw('ABS(credit - ?) >= 0.005', [round((float) $otherReceipt->amount, 2)])
            ->update(['status' => 'unmatched', 'matched_type' => null, 'matched_id' => null, 'matched_at' => null]);
        AuditLog::record('other_receipt.updated', $otherReceipt->categoryLabel() . ' ₹' . inr($otherReceipt->amount) . ' changed', $otherReceipt);

        return redirect()->route('finance.other-income.index')->with('status', 'Entry updated.');
    }

    public function destroy(Request $request, OtherReceipt $otherReceipt): RedirectResponse
    {
        $company = $this->own($request, $otherReceipt);
        self::guardLock($company, $otherReceipt->received_on);
        AuditLog::record('other_receipt.deleted', $otherReceipt->categoryLabel() . ' ₹' . inr($otherReceipt->amount) . ' deleted', $company);
        $otherReceipt->delete();

        return redirect()->route('finance.other-income.index')->with('status', 'Entry deleted. A bank line matched to it is back in the list to review.');
    }

    public static function rules(): array
    {
        return [
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'method' => ['required', 'string', Rule::in(array_merge(['bank'], array_keys(config('payment_methods.methods'))))],
            'reference_number' => ['nullable', 'string', 'max:80'],
        ] + self::detailRules();
    }

    /** What the user types when the date and amount come from a bank line. */
    public static function detailRules(): array
    {
        return [
            'category' => ['required', 'string', Rule::in(array_keys(config('receipt_categories')))],
            'description' => ['required', 'string', 'max:255'],
            'party_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public static function messages(): array
    {
        return [
            'category.required' => 'Choose what the money is.',
            'category.in' => 'Choose what the money is from the list.',
            'description.required' => 'Enter a description.',
            'received_on.before_or_equal' => 'The date cannot be in the future.',
        ];
    }

    /** @throws ValidationException when the books are locked on that date */
    public static function add(Company $company, int $userId, array $data): OtherReceipt
    {
        self::guardLock($company, $data['received_on']);
        $row = OtherReceipt::create(['company_id' => $company->id, 'user_id' => $userId] + $data);
        AuditLog::record('other_receipt.created', $row->categoryLabel() . ' ₹' . inr($row->amount) . ' · ' . ($row->party_name ?: $row->description), $row);

        return $row;
    }

    private static function guardLock(Company $company, mixed $date): void
    {
        if ($company->isBooksLockedOn($date)) {
            throw ValidationException::withMessages(['received_on' => "Books are locked up to {$company->books_locked_until->format('d M Y')}. An entry on or before that cannot be added or changed."]);
        }
    }

    private function own(Request $request, OtherReceipt $row): Company
    {
        $company = $request->user()->ensureCompany();
        abort_unless((int) $row->company_id === (int) $company->id, 403);

        return $company;
    }
}
