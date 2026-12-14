<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\State;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** One Maharashtra business; documents go through the real web routes. */
abstract class ReportsAuditCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected State $mh;
    protected State $ka;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-08 11:00', 'Asia/Kolkata'));
        $this->mh = State::factory()->create(['gst_code' => '27', 'name' => 'Maharashtra', 'code' => 'MH']);
        $this->ka = State::factory()->create(['gst_code' => '29', 'name' => 'Karnataka', 'code' => 'KA']);
        $this->user = User::factory()->create();
        $this->company = Company::factory()->create([
            'user_id' => $this->user->id, 'state_id' => $this->mh->id, 'gstin' => '27ABCDE1234F1Z5', 'name' => 'Sharma Electricals',
            'composition_dealer' => false, 'invoice_prefix' => 'INV', 'invoice_counter' => 0,
        ]);
        $this->user->forceFill(['active_company_id' => $this->company->id])->save();
        $this->customer = $this->makeCustomer('Patil Traders', '27FGHIJ5678K1Z3');
    }

    protected function makeCustomer(string $name, ?string $gstin = null, array $extra = []): Customer
    {
        return Customer::factory()->create(array_merge([
            'user_id' => $this->user->id, 'company_id' => $this->company->id, 'state_id' => $this->mh->id,
            'gstin' => $gstin, 'name' => $name, 'phone' => null, 'email' => null,
        ], $extra));
    }

    protected function makeVendor(string $name, ?string $gstin = null): Vendor
    {
        return $this->company->vendors()->create([
            'user_id' => $this->user->id, 'name' => $name, 'state_id' => $this->mh->id, 'gstin' => $gstin,
        ]);
    }

    protected function issue(Customer $c, string $date, float $rate, float $gst = 18, string $hsn = '85444999', float $qty = 1, ?string $due = null): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), [
            'customer_id' => $c->id, 'invoice_date' => $date, 'due_date' => $due,
            'items' => [['description' => 'Copper wire', 'hsn_sac' => $hsn, 'quantity' => $qty, 'unit' => 'MTR', 'rate' => $rate, 'gst_rate' => $gst]],
        ])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('invoices.finalize', $inv))->assertSessionHasNoErrors();

        return $inv->fresh();
    }

    protected function pay(Invoice $inv, string $date, float $amount, array $extra = []): void
    {
        $this->actingAs($this->user)->post(route('invoices.payments', $inv), array_merge([
            'amount' => $amount, 'method' => 'neft', 'received_at' => $date,
        ], $extra))->assertSessionHasNoErrors();
    }

    protected function bill(Vendor $v, string $date, string $number, float $rate, float $gst = 18, array $extra = []): PurchaseBill
    {
        $this->actingAs($this->user)->post(route('purchases.store'), array_merge([
            'vendor_id' => $v->id, 'bill_number' => $number, 'bill_date' => $date,
            'itc_eligible' => 1, 'reverse_charge' => 0, 'payment_method' => 'neft', 'paid_on' => $date,
            'items' => [['description' => 'Copper rod', 'hsn_sac' => '74071010', 'quantity' => 1, 'unit' => 'NOS', 'rate' => $rate, 'gst_rate' => $gst]],
        ], $extra))->assertSessionHasNoErrors();

        return PurchaseBill::where('company_id', $this->company->id)->latest('id')->firstOrFail();
    }

    protected function export(string $key, string $format, array $query = []): string
    {
        $res = $this->actingAs($this->user)->get(route('reports.export', ['report' => $key, 'format' => $format] + $query));
        $res->assertOk();

        return $res->streamedContent();
    }

    protected function csvRows(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $rows[] = $r;
        }
        fclose($fh);

        return $rows;
    }

    /** Rows of the first sheet, as OpenSpout reads the cells (typed). */
    protected function xlsxRows(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'rep') . '.xlsx';
        file_put_contents($path, $content);
        $reader = new Reader();
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        @unlink($path);

        return $rows;
    }
}
