<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\State;
use App\Models\User;
use App\Support\InvoicePdf;
use App\Support\NumberToWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An ordinary bill prints on one page. A longer one breaks cleanly: the totals
 * and the signature stay together, and each page says which one it is.
 */
class InvoicePdfPagesTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(int $lines, array $line = []): Invoice
    {
        $state = State::firstOrCreate(['gst_code' => '27'], ['code' => 'MH', 'name' => 'Maharashtra']);
        $company = new Company(['name' => 'Sharma Electricals', 'address_line1' => 'Shop 14, Laxmi Road', 'city' => 'Pune', 'postal_code' => '411002', 'country' => 'India',
            'gstin' => '27ABKPS4821M1Z3', 'bank_name' => 'HDFC Bank', 'bank_account_number' => '50200012345678', 'bank_ifsc' => 'HDFC0000146']);
        $company->setRelation('state', $state);
        $customer = new Customer(['name' => 'Deshmukh Builders', 'city' => 'Nashik', 'country' => 'India']);
        $customer->setRelation('state', $state);

        $items = collect(range(1, $lines))->map(fn ($i) => new InvoiceItem($line + [
            'description' => 'Item number ' . $i, 'hsn_sac' => '85365090', 'quantity' => 2, 'unit' => 'NOS', 'rate' => 100,
            'amount' => 200, 'gst_rate' => 18, 'cgst_amount' => 18, 'sgst_amount' => 18, 'igst_amount' => 0, 'total' => 236,
        ]));
        $total = $items->sum('total');
        $invoice = new Invoice(['invoice_number' => 'SE/26-27/0042', 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31', 'currency' => 'INR',
            'terms' => 'Interest at 18% p.a. after the due date.', 'is_interstate' => false, 'subtotal' => $items->sum('amount'),
            'total_cgst' => $items->sum('cgst_amount'), 'total_sgst' => $items->sum('sgst_amount'), 'grand_total' => $total, 'balance' => $total, 'paid_amount' => 0]);
        $invoice->status = 'final';
        foreach (['company' => $company, 'customer' => $customer, 'placeOfSupply' => $state, 'shipToState' => null, 'originalInvoice' => null, 'items' => $items] as $k => $v) {
            $invoice->setRelation($k, $v);
        }

        return $invoice;
    }

    private function data(Invoice $invoice, array $labels = ['Original for Recipient'], bool $print = true): array
    {
        return ['invoice' => $invoice, 'amountInWords' => NumberToWords::indianRupees((float) $invoice->grand_total), 'style' => 'classic', 'print' => $print, 'copyLabels' => $labels];
    }

    private function pages(array $data): int
    {
        return InvoicePdf::make($data)->getDomPDF()->getCanvas()->get_page_count();
    }

    public function test_an_ordinary_bill_is_one_page(): void
    {
        $this->assertSame(1, $this->pages($this->data($this->invoice(1))));
        $this->assertSame(1, $this->pages($this->data($this->invoice(10))));
    }

    public function test_a_long_bill_is_two_pages_and_every_copy_the_same(): void
    {
        $invoice = $this->invoice(26);
        $this->assertSame(2, $this->pages($this->data($invoice)));
        $this->assertSame(6, $this->pages($this->data($invoice, $invoice->copyLabels(3))));
    }

    public function test_eighteen_items_fit_one_page_and_no_bill_is_in_tiny_type(): void
    {
        $this->assertSame(1, $this->pages($this->data($this->invoice(18))));

        // 10 px is 7.5 points: nothing on a bill prints smaller than 7 points.
        foreach (\App\Support\PdfFit::SIZES as $s) {
            preg_match_all('/font-size:\s*([\d.]+)px/', view('invoices.pdf', ['size' => $s] + $this->data($this->invoice(3)))->render(), $m);
            $this->assertNotEmpty($m[1]);
            $this->assertGreaterThanOrEqual(9.3, min(array_map('floatval', $m[1])), $s);
        }
    }

    public function test_the_upi_code_carries_a_plain_at_sign(): void
    {
        $this->assertStringContainsString('pa=sharma@okhdfc', \App\Support\UpiQr::buildLink('sharma@okhdfc', 'Sharma Electricals', 1180, 'SE/26-27/0042'));
    }

    public function test_the_items_and_the_hsn_summary_carry_totals_and_rates(): void
    {
        $invoice = $this->invoice(4);
        $invoice->items[3]->fill(['gst_rate' => 5, 'cgst_amount' => 5, 'sgst_amount' => 5, 'total' => 210]);
        $text = preg_replace('/\s+/', ' ', strip_tags(view('invoices.pdf', $this->data($invoice))->render()));

        // One HSN at two rates is two rows of the summary, each with its rate.
        $this->assertStringContainsString('85365090 18 600 54 54 108', $text);
        $this->assertStringContainsString('85365090 5 200 5 5 10', $text);
        $this->assertStringContainsString('Total 800 59 59 118', $text);
        // The item table's own total row: quantity, taxable, GST, amount.
        $this->assertStringContainsString('Total 8 NOS 800 118 918', $text);
        $this->assertStringContainsString('Invoice no. SE/26-27/0042', $text);
    }

    public function test_quantities_in_different_units_are_not_added(): void
    {
        $invoice = $this->invoice(2);
        $invoice->items[1]->unit = 'KGS';
        $text = preg_replace('/\s+/', ' ', strip_tags(view('invoices.pdf', $this->data($invoice))->render()));

        $this->assertStringContainsString('Total 400 72 472', $text);
    }

    public function test_the_ink_saving_bill_has_no_filled_areas(): void
    {
        $html = view('invoices.pdf', $this->data($this->invoice(5)))->render();
        preg_match_all('/background:\s*(#[0-9a-fA-F]{3,6})/', $html, $m);

        $this->assertSame([], array_values(array_diff(array_map('strtolower', $m[1]), ['#ffffff', '#fff'])));
    }
}
