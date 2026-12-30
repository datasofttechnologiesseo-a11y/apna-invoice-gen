<?php

namespace App\Reports;

use App\Models\AdvanceRefund;
use App\Models\CreditNote;
use App\Models\CustomerAdvance;
use App\Models\OpeningBalancePayment;
use App\Models\OtherReceipt;
use App\Models\Payment;
use App\Models\PurchasePayment;
use App\Models\SupplierNote;
use App\Services\CustomerAdvances;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything entered for a day, in one list: bills, notes, receipts, payments
 * and expenses. Money in and money out are what actually moved, so a bill
 * shows its value and the payment for it stands on its own line.
 *
 * Purchase invoices and supplier notes also keep an expense entry for the
 * profit and loss account; those copies are left out here.
 */
class DayBook extends Report
{
    public function title(): string
    {
        return 'Day Book';
    }

    public function columns(): array
    {
        return [
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'type', 'label' => 'Entry', 'width' => 20],
            ['key' => 'number', 'label' => 'Number', 'width' => 18],
            ['key' => 'party', 'label' => 'Party', 'width' => 28],
            ['key' => 'method', 'label' => 'Mode'],
            ['key' => 'value', 'label' => 'Bill Value', 'type' => 'money'],
            ['key' => 'in', 'label' => 'Money In', 'type' => 'money', 'total' => true],
            ['key' => 'out', 'label' => 'Money Out', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(): iterable
    {
        $rows = [...$this->sales(), ...$this->purchases(), ...$this->money(), ...$this->expenses()];
        $needle = mb_strtolower(trim((string) $this->request->query('search')));
        if ($needle !== '') {
            $rows = array_filter($rows, fn ($r) => str_contains(mb_strtolower($r['type'] . ' ' . $r['number'] . ' ' . $r['party'] . ' ' . $r['method']), $needle));
        }
        // Stable: entries of a day stay in the order they are listed above.
        usort($rows, fn ($a, $b) => $a['date']->toDateString() <=> $b['date']->toDateString());

        return $rows;
    }

    private function sales(): array
    {
        $rows = [];
        $invoices = $this->between($this->company->invoices()->with('customer')->where('status', '!=', 'draft'), 'invoice_date');
        foreach ($invoices->orderBy('id')->lazy() as $inv) {
            $cancelled = $inv->status === 'cancelled';
            $rows[] = $this->row($inv->invoice_date, ($inv->isDebitNote() ? 'Debit note' : 'Invoice') . ($cancelled ? ' (cancelled)' : ''),
                $inv->invoice_number, $inv->billedCustomer()?->name, null, $cancelled ? 0 : $inv->grand_total, 0, route('invoices.show', $inv));
        }
        foreach ($this->between(CreditNote::where('company_id', $this->company->id)->with('invoice.customer'), 'credit_note_date')->orderBy('id')->lazy() as $cn) {
            $rows[] = $this->row($cn->credit_note_date, 'Credit note', $cn->credit_note_number, $cn->invoice?->billedCustomer()?->name, null, $cn->amount, 0, route('credit-notes.pdf', $cn));
        }

        return $rows;
    }

    private function purchases(): array
    {
        $rows = [];
        $booked = fn (string $date) => DB::raw("COALESCE(booked_on, {$date})");
        foreach ($this->between($this->company->purchaseBills()->with('vendor'), $booked('bill_date'))->orderBy('id')->lazy() as $bill) {
            $rows[] = $this->row($bill->bookedDate(), 'Purchase invoice', $bill->bill_number, $bill->vendor?->name, null, $bill->grand_total, 0, route('purchases.show', $bill));
        }
        if (SupplierNote::available()) {
            $notes = SupplierNote::where('company_id', $this->company->id)->with('purchaseBill.vendor');
            foreach ($this->between($notes, $booked('note_date'))->orderBy('id')->lazy() as $n) {
                $rows[] = $this->row($n->booked_on ?? $n->note_date, 'Supplier ' . str_replace('_', ' ', $n->kind) . ' note', $n->note_number, $n->purchaseBill?->vendor?->name, null, $n->amount, 0,
                    $n->purchase_bill_id ? route('purchases.show', $n->purchase_bill_id) : null);
            }
        }

        return $rows;
    }

    private function money(): array
    {
        $rows = [];
        $payments = Payment::where('company_id', $this->company->id)->movedMoney()->with('invoice.customer');
        foreach ($this->between($payments, 'received_at')->orderBy('id')->lazy() as $p) {
            // What reached the bank or the cash box: tax the customer deducted did not.
            $rows[] = $this->row($p->received_at, (float) $p->amount < 0 ? 'Refund to customer' : 'Payment received', $p->receipt_number,
                $p->invoice?->billedCustomer()?->name, $p->method, null, $p->netReceived(), route('payments.receipt', $p));
        }
        if (CustomerAdvances::available()) {
            foreach ($this->between(CustomerAdvance::where('company_id', $this->company->id)->with('customer'), 'received_on')->orderBy('id')->lazy() as $a) {
                $rows[] = $this->row($a->received_on, 'Advance received', $a->voucher_number, $a->customer?->name, $a->method, null, $a->amount, route('advances.index'));
            }
        }
        if (OtherReceipt::available()) {
            foreach ($this->between(OtherReceipt::where('company_id', $this->company->id), 'received_on')->orderBy('id')->lazy() as $o) {
                $rows[] = $this->row($o->received_on, $o->categoryLabel(), $o->reference_number, $o->party_name ?: $o->description, $o->method, null, $o->amount,
                    route('finance.other-income.index', ['edit' => $o->id]));
            }
        }
        if (Schema::hasTable('advance_refunds')) {
            foreach ($this->between(AdvanceRefund::where('company_id', $this->company->id)->with('advance.customer'), 'refunded_on')->orderBy('id')->lazy() as $r) {
                $rows[] = $this->row($r->refunded_on, 'Advance refunded', $r->voucher_number, $r->advance?->customer?->name, $r->method, null, -(float) $r->amount, route('advances.index'));
            }
        }
        foreach ($this->between(PurchasePayment::where('company_id', $this->company->id)->with('purchaseBill.vendor'), 'paid_on')->orderBy('id')->lazy() as $p) {
            $rows[] = $this->row($p->paid_on, 'Payment made', $p->purchaseBill?->bill_number, $p->purchaseBill?->vendor?->name, $p->method, null, -(float) $p->amount,
                $p->purchaseBill ? route('purchases.show', $p->purchaseBill) : null);
        }
        if (Schema::hasTable('opening_balance_payments')) {
            $names = fn (string $table, $ids) => DB::table($table)->whereIn('id', $ids)->pluck('name', 'id');
            $opening = $this->between(OpeningBalancePayment::where('company_id', $this->company->id), 'paid_on')->orderBy('id')->get();
            $customers = $names('customers', $opening->where('party_type', 'customer')->pluck('party_id'));
            $vendors = $names('vendors', $opening->where('party_type', 'vendor')->pluck('party_id'));
            foreach ($opening as $p) {
                $fromCustomer = $p->party_type === 'customer';
                $rows[] = $this->row($p->paid_on, $fromCustomer ? 'Old balance received' : 'Old balance paid', $p->reference_number,
                    ($fromCustomer ? $customers : $vendors)[$p->party_id] ?? null, $p->method, null, ($fromCustomer ? 1 : -1) * (float) $p->amount,
                    route($fromCustomer ? 'customers.ledger' : 'vendors.ledger', $p->party_id));
            }
        }

        return $rows;
    }

    private function expenses(): array
    {
        $rows = [];
        $query = $this->company->expenses()->with('cashMemo:id,memo_number,grand_total')->whereNull('purchase_bill_id');
        if (SupplierNote::available()) {
            $query->whereNotIn('id', SupplierNote::where('company_id', $this->company->id)->whereNotNull('expense_id')->select('expense_id'));
        }
        foreach ($this->between($query, 'entry_date')->orderBy('id')->lazy() as $e) {
            $rows[] = $this->row($e->entry_date, $e->cash_memo_id ? 'Cash memo' : 'Expense', $e->cash_memo_id ? ($e->cashMemo?->memo_number ?: $e->reference_number) : $e->reference_number,
                $e->vendor_name ?: trim((string) $e->description) ?: $e->categoryLabel(),
                $e->payment_method, null, -($e->cashMemo ? (float) $e->cashMemo->grand_total : (float) $e->amount + (float) $e->gst_amount),
                $e->cash_memo_id ? route('finance.cash-memos.show', $e->cash_memo_id) : route('finance.expenses.edit', $e));
        }

        return $rows;
    }

    private function between($query, $column)
    {
        [$from, $to] = $this->dateRange();

        return $query
            ->when($from, fn ($q, $d) => $q->where($column, '>=', $d->toDateString()))
            ->when($to, fn ($q, $d) => $q->where($column, '<', $d->copy()->addDay()->toDateString()));
    }

    /** $money is what came in; less than nothing is what went out. */
    private function row(?Carbon $date, string $type, ?string $number, ?string $party, ?string $method, mixed $value, mixed $money, ?string $url): array
    {
        $money = round((float) $money, 2);

        return [
            '_url' => $url,
            'date' => $date,
            'type' => $type,
            'number' => $number,
            'party' => $party,
            'method' => $method ? config("payment_methods.methods.{$method}.label", ucfirst(str_replace('_', ' ', $method))) : null,
            'value' => $value === null ? null : (float) $value,
            'in' => $money > 0 ? $money : 0.0,
            'out' => $money < 0 ? -$money : 0.0,
        ];
    }
}
