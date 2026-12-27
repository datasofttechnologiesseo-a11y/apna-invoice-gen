<?php

namespace App\Reports;

use App\Models\AdvanceRefund;
use App\Models\CustomerAdvance;
use App\Models\OpeningBalancePayment;
use App\Models\Payment;
use App\Services\CustomerAdvances;
use App\Services\OpeningBalances;

/** Money received from customers, receipt by receipt, with TDS deducted. */
class ReceiptRegister extends Report
{
    public function title(): string
    {
        return 'Receipts Register';
    }

    public function columns(): array
    {
        return [
            ['key' => 'number', 'label' => 'Receipt No.'],
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'customer', 'label' => 'Customer', 'width' => 28],
            ['key' => 'invoice', 'label' => 'Invoice'],
            ['key' => 'method', 'label' => 'Mode'],
            ['key' => 'reference', 'label' => 'Reference', 'width' => 18],
            ['key' => 'amount', 'label' => 'Amount Received', 'type' => 'money', 'total' => true],
            ['key' => 'tds', 'label' => 'TDS Deducted', 'type' => 'money', 'total' => true],
            ['key' => 'tds_section', 'label' => 'TDS Section'],
            // What reached the bank or the cash box: amount less TDS kept back
            // by the customer. Refunds paid back show as minus amounts.
            ['key' => 'net', 'label' => 'Net Received', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $s = $this->request->query('search');
        $methods = config('payment_methods.methods', []);

        // An advance set against an invoice is listed on the day the money came
        // in, not again on the day it was set off.
        $query = Payment::movedMoney()->where('company_id', $this->company->id)
            ->with('invoice.customer')
            ->when($this->request->query('method'), fn ($q, $m) => $q->where('method', $m))
            ->when($s, fn ($q) => $q->where(function ($w) use ($s) {
                $w->whereLiteralLike('receipt_number', $s)
                    ->orWhereLiteralLike('reference_number', $s)
                    ->orWhereHas('invoice', fn ($i) => $i->whereLiteralLike('invoice_number', $s)
                        ->orWhereHas('customer', fn ($c) => $c->whereLiteralLike('name', $s)));
            }))
            ->when($from, fn ($q, $d) => $q->whereDate('received_at', '>=', $d))
            ->when($to, fn ($q, $d) => $q->whereDate('received_at', '<=', $d))
            ->orderBy('received_at')
            ->orderBy('id');

        $rows = [];
        foreach ($query->lazy() as $p) {
            $rows[] = [
                '_url' => route('payments.receipt', $p),
                'number' => $p->receipt_number,
                'date' => $p->received_at,
                // The party as billed on the invoice, as the sales register names it.
                'customer' => ($p->invoice?->billedCustomer() ?? $p->invoice?->customer)?->name,
                'invoice' => $p->invoice?->invoice_number,
                'method' => ((float) $p->amount < 0 ? 'Refund · ' : '') . ($methods[$p->method]['label'] ?? ucfirst((string) $p->method)),
                'reference' => $p->reference_number,
                'amount' => (float) $p->amount,
                'tds' => (float) ($p->tds_amount ?? 0),
                'tds_section' => $p->tds_section,
                'net' => round((float) $p->amount - (float) ($p->tds_amount ?? 0), 2),
            ];
        }
        $rows = array_merge($rows, $this->otherReceipts($from, $to, (string) $s));
        usort($rows, fn ($a, $b) => $a['date']->toDateString() <=> $b['date']->toDateString());

        yield from $rows;
    }

    /** Advances taken, advances paid back and old dues collected: money in (and out) without an invoice. */
    private function otherReceipts($from, $to, string $search): array
    {
        $method = $this->request->query('method');
        $pick = fn ($q, string $date) => $q->where('company_id', $this->company->id)
            ->when($method, fn ($w) => $w->where('method', $method))
            ->when($from, fn ($w) => $w->whereDate($date, '>=', $from))
            ->when($to, fn ($w) => $w->whereDate($date, '<=', $to))
            ->orderBy($date)->orderBy('id')->get();
        $row = fn (string $url, $number, $date, $customer, string $kind, $doc, float $amount) => [
            '_url' => $url,
            'number' => $number,
            'date' => $date,
            'customer' => $customer,
            'invoice' => $kind,
            'method' => ($amount < 0 ? 'Refund · ' : '') . $doc->methodLabel(),
            'reference' => $doc->reference_number,
            'amount' => $amount,
            'tds' => 0.0,
            'tds_section' => null,
            'net' => $amount,
        ];

        $rows = [];
        if (CustomerAdvances::available()) {
            foreach ($pick(CustomerAdvance::with('customer'), 'received_on') as $a) {
                $rows[] = $row(route('advances.show', $a), $a->voucher_number, $a->received_on, $a->customer?->name, 'Advance', $a, (float) $a->amount);
            }
        }
        if (CustomerAdvances::refundsAvailable()) {
            foreach ($pick(AdvanceRefund::with('advance.customer'), 'refunded_on') as $r) {
                $rows[] = $row(route('advances.show', $r->customer_advance_id), $r->voucher_number, $r->refunded_on, $r->advance?->customer?->name, 'Advance', $r, -(float) $r->amount);
            }
        }
        if (OpeningBalances::available()) {
            $names = $this->company->customers()->pluck('name', 'id');
            foreach ($pick(OpeningBalancePayment::where('party_type', 'customer'), 'paid_on') as $o) {
                $rows[] = $row(route('customers.ledger', $o->party_id), '', $o->paid_on, $names[$o->party_id] ?? '', 'Opening balance', $o, (float) $o->amount);
            }
        }

        return $search === '' ? $rows : array_values(array_filter($rows, fn ($r) => mb_stripos($r['number'] . ' ' . $r['customer'] . ' ' . $r['reference'], $search) !== false));
    }
}
