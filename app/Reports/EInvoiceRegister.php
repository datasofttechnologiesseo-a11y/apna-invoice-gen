<?php

namespace App\Reports;

use App\Models\Invoice;
use App\Services\EInvoiceJson;
use App\Support\ReturnPeriod;

/**
 * E-invoices: the B2B, SEZ and export invoices of a return period, with the
 * IRN and acknowledgement recorded from the IRP portal. Same period as the
 * E-invoices screen (?month=YYYY-MM, &frequency=quarterly); a plain from/to
 * also works.
 */
class EInvoiceRegister extends Report
{
    public function title(): string
    {
        return 'E-invoices';
    }

    public function columns(): array
    {
        return [
            ['key' => 'number', 'label' => 'Invoice No.'],
            ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
            ['key' => 'customer', 'label' => 'Customer', 'width' => 28],
            ['key' => 'gstin', 'label' => 'GSTIN', 'width' => 18],
            ['key' => 'value', 'label' => 'Invoice Value', 'type' => 'money', 'total' => true],
            ['key' => 'irn', 'label' => 'IRN', 'width' => 66],
            ['key' => 'ack_no', 'label' => 'Ack No.', 'width' => 18],
            ['key' => 'ack_date', 'label' => 'Ack Date', 'type' => 'date'],
            ['key' => 'status', 'label' => 'Status', 'width' => 16],
        ];
    }

    public function rows(): iterable
    {
        [$from, $to] = $this->dateRange();
        $checker = app(EInvoiceJson::class);

        $query = $this->company->invoices()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->when($from, fn ($q, $d) => $q->whereDate('invoice_date', '>=', $d->toDateString()))
            ->when($to, fn ($q, $d) => $q->whereDate('invoice_date', '<=', $d->toDateString()))
            ->with(['items', 'company.state', 'customer.state', 'placeOfSupply', 'shipToState'])
            ->orderBy('invoice_date')
            ->orderBy('id');

        foreach ($query->lazy() as $inv) {
            /** @var Invoice $inv */
            if (! EInvoiceJson::covers($inv)) {
                continue;
            }
            $cust = $inv->billedCustomer();
            $status = $inv->irn ? 'IRN recorded' : ($checker->check($inv)['errors'] ? 'Needs details' : 'Ready');
            yield [
                '_url' => route('invoices.einvoice', $inv),
                'number' => $inv->invoice_number,
                'date' => $inv->invoice_date,
                'customer' => $cust?->name,
                'gstin' => $cust?->gstin,
                'value' => (float) $inv->grand_total,
                'irn' => $inv->irn,
                'ack_no' => $inv->irn_ack_number,
                'ack_date' => $inv->irn_ack_date,
                'status' => $status,
            ];
        }
    }

    public function subtitle(): string
    {
        if ($this->usesReturnPeriod()) {
            return ReturnPeriod::fromRequest($this->request)->label();
        }

        return parent::subtitle();
    }

    /** Kept off the reports hub: the E-invoices screen is where this lives. */
    public function group(): string
    {
        return 'Lists';
    }

    public function landscape(): bool
    {
        return true;
    }

    protected function dateRange(): array
    {
        if ($this->usesReturnPeriod()) {
            $period = ReturnPeriod::fromRequest($this->request);

            return [$period->start->copy()->startOfDay(), $period->end->copy()->startOfDay()];
        }

        return parent::dateRange();
    }

    /** ?month= (or nothing at all) means a return period, as on the screen. */
    private function usesReturnPeriod(): bool
    {
        return $this->request->filled('month') || ! ($this->request->filled('from') || $this->request->filled('to'));
    }
}
