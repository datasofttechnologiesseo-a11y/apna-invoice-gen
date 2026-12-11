<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * The Export button on every list carries the screen's query string
 * (x-export-toolbar: request()->except('page')), and the toolbar promises
 * "what you export is exactly what you are looking at". Several list filters
 * the screen applies are not understood by the matching App\Reports class, so
 * the file silently holds a different set of rows (or none) while its
 * subtitle still names the filter.
 */
class ExportIgnoresScreenFiltersTest extends ReportsAuditCase
{
    private function names(string $key, string $col, array $query): array
    {
        $rows = $this->csvRows($this->export($key, 'csv', $query));
        $head = array_search($col, $rows[4] ?? [], true);
        $this->assertNotFalse($head, "no {$col} column in {$key}");

        return collect(array_slice($rows, 5))->filter(fn ($r) => ($r[0] ?? '') !== 'Total')->pluck($head)->values()->all();
    }

    /** Invoices > "Overdue" chip > Export: the screen lists the overdue invoice, the file is empty. */
    public function test_overdue_chip_export_carries_the_overdue_invoices(): void
    {
        $inv = $this->issue($this->customer, '2026-10-01', 1000, 18, '85444999', 1, '2026-10-31');
        $screen = $this->actingAs($this->user)->get(route('invoices.index', ['status' => 'overdue']))->viewData('invoices');
        $this->assertSame([$inv->id], $screen->pluck('id')->all(), 'precondition: the Overdue chip lists it');

        $this->assertSame([$inv->invoice_number], $this->names('sales-register', 'Invoice No.', ['status' => 'overdue']),
            'Sales register export for status=overdue is empty (where status = "overdue" matches no stored status).');
    }

    /** Vendors > a vendor's Purchases > Export: the file has every vendor's bills. */
    public function test_one_vendors_purchase_export_holds_only_that_vendor(): void
    {
        $a = $this->makeVendor('Alpha Metals', '27AAACA1111F1Z1');
        $b = $this->makeVendor('Beta Wires', '27AAACB2222F1Z2');
        $this->bill($a, '2026-11-10', 'A-1', 1000);
        $this->bill($b, '2026-11-11', 'B-1', 2000);

        $this->assertSame(['Alpha Metals'], $this->names('purchase-register', 'Vendor', ['vendor' => $a->id]),
            'Purchase register ignores ?vendor= that the purchases list filters by.');
    }

    /** Purchases list searched by vendor GSTIN shows the bill; the export is empty. */
    public function test_purchase_export_finds_what_the_list_finds_by_gstin(): void
    {
        $a = $this->makeVendor('Alpha Metals', '27AAACA1111F1Z1');
        $this->bill($a, '2026-11-10', 'A-1', 1000);
        $screen = $this->actingAs($this->user)->get(route('purchases.index', ['search' => '27AAACA1111F1Z1']))->viewData('bills');
        $this->assertCount(1, $screen, 'precondition: the list finds it by GSTIN');

        $this->assertSame(['Alpha Metals'], $this->names('purchase-register', 'Vendor', ['search' => '27AAACA1111F1Z1']));
    }

    /** Customers > "Owing" tick box > Export: the file lists customers who owe nothing. */
    public function test_customers_export_with_owing_filter(): void
    {
        $this->issue($this->customer, '2026-11-10', 1000);
        $this->makeCustomer('Settled Sons', null);

        $this->assertSame(['Patil Traders'], $this->names('customers', 'Name', ['owing' => 1]),
            'CustomerList ignores ?owing=1.');
    }

    /** Items > "Low on stock" tile > Export: the file lists every item. */
    public function test_items_export_with_low_stock_filter(): void
    {
        $this->company->products()->create(['user_id' => $this->user->id, 'name' => 'Low item', 'kind' => 'goods', 'hsn_sac' => '85444999', 'unit' => 'NOS',
            'rate' => 100, 'gst_rate' => 18, 'track_stock' => true, 'opening_stock' => 2, 'low_stock_level' => 5, 'is_active' => true]);
        $this->company->products()->create(['user_id' => $this->user->id, 'name' => 'Plenty item', 'kind' => 'goods', 'hsn_sac' => '85444999', 'unit' => 'NOS',
            'rate' => 100, 'gst_rate' => 18, 'track_stock' => true, 'opening_stock' => 50, 'low_stock_level' => 5, 'is_active' => true]);
        $screen = $this->actingAs($this->user)->get(route('products.index', ['stock' => 'low']))->viewData('products');
        $this->assertSame(['Low item'], $screen->pluck('name')->all(), 'precondition');

        $this->assertSame(['Low item'], $this->names('products', 'Name', ['stock' => 'low']), 'ProductList ignores ?stock=low.');
    }

    /** Search box on /reports/vendor-payments: subtitle says Search: "Alpha", rows are everybody's. */
    public function test_vendor_payments_export_honours_search(): void
    {
        $a = $this->makeVendor('Alpha Metals', '27AAACA1111F1Z1');
        $b = $this->makeVendor('Beta Wires', '27AAACB2222F1Z2');
        $this->bill($a, '2026-11-10', 'A-1', 1000, 18, ['paid_now' => 1180]);
        $this->bill($b, '2026-11-11', 'B-1', 2000, 18, ['paid_now' => 2360]);

        $this->assertSame(['Alpha Metals'], $this->names('vendor-payments', 'Vendor', ['from' => '2026-11-01', 'to' => '2026-11-30', 'search' => 'Alpha']));
    }

    /** Search box on /reports/hsn-summary: subtitle says Search: "8544", all HSNs and the full total come out. */
    public function test_hsn_summary_export_honours_search(): void
    {
        $this->issue($this->customer, '2026-11-15', 1000, 18, '85444999');
        $this->issue($this->customer, '2026-11-16', 500, 5, '09023020');

        $this->assertSame(['85444999'], $this->names('hsn-summary', 'HSN/SAC', ['from' => '2026-11-01', 'to' => '2026-11-30', 'search' => '8544']));
    }

    /**
     * A bill dated May but booked in October (its month was locked): the
     * purchases list for October (by bill date) does not show it, the
     * October export from that list (by booked date) does.
     */
    public function test_purchase_list_and_its_export_agree_on_a_late_booked_bill(): void
    {
        $v = $this->makeVendor('Alpha Metals', '27AAACA1111F1Z1');
        $this->bill($v, '2026-10-20', 'ON-TIME', 1000);
        $late = $this->bill($v, '2026-10-21', 'LATE', 2000);
        $late->forceFill(['bill_date' => '2026-05-10', 'booked_on' => '2026-10-21'])->save();
        $q = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $screen = $this->actingAs($this->user)->get(route('purchases.index', $q))->viewData('bills')->pluck('bill_number')->all();

        $this->assertEqualsCanonicalizing($screen, $this->names('purchase-register', 'Vendor Invoice No.', $q));
    }
}
