<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * The sales and credit-note registers name the party the invoice was issued
 * to (Invoice::billedCustomer, frozen at issue). ReceiptRegister reads the
 * live customer row ($p->invoice->customer->name), so after the customer
 * record is edited the receipts register names someone else for the same
 * invoice and the two registers no longer tie by party.
 */
class ReceiptRegisterNamesLiveCustomerTest extends ReportsAuditCase
{
    public function test_receipts_register_names_the_party_billed(): void
    {
        $inv = $this->issue($this->customer, '2026-11-10', 1000);
        $this->pay($inv, '2026-11-12', 1180);
        $this->customer->forceFill(['name' => 'Kulkarni Steel LLP', 'gstin' => '27KLMNO9876P1Z2'])->save();
        $q = ['from' => '2026-11-01', 'to' => '2026-11-30'];

        $sales = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'sales-register'] + $q))->viewData('rows');
        $receipts = $this->actingAs($this->user)->get(route('reports.show', ['report' => 'receipts'] + $q))->viewData('rows');

        $this->assertSame('Patil Traders', $sales[0]['customer'], 'precondition');
        $this->assertSame($sales[0]['customer'], $receipts[0]['customer']);
    }
}
