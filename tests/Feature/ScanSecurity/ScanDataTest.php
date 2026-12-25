<?php

namespace Tests\Feature\ScanSecurity;

use App\Models\{AdvanceAdjustment, CreditNote, CustomerAdvance, Expense, GstReturnFiling, Invoice, Quotation};
use App\Services\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Money\MoneyAuditBase;

class ScanDataTest extends MoneyAuditBase
{
    private function line(array $x = []): array
    {
        return $x + ['description' => 'Fan', 'hsn_sac' => '8414', 'quantity' => 1, 'rate' => 1000, 'gst_rate' => 18];
    }

    private function xlsx(string $sheet): string
    {
        $p = tempnam(sys_get_temp_dir(), 'scan') . '.xlsx';
        $z = new \ZipArchive();
        $z->open($p, \ZipArchive::CREATE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $z->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $sheet . '</worksheet>');
        $z->close();

        return $p;
    }

    private function growth(string $p): array
    {
        $size = filesize($p);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $out = 'read';
        try {
            app(SpreadsheetReader::class)->read(new UploadedFile($p, 'c.xlsx', null, null, true), 2000);
        } catch (\Throwable $e) {
            $out = get_class($e) . ': ' . substr($e->getMessage(), 0, 90);
        }
        @unlink($p);

        return [round((memory_get_peak_usage() - $before) / 1048576, 1), "file {$size} bytes, {$out}"];
    }

    public function test_a_small_workbook_cannot_expand_to_every_column(): void
    {
        $rows = '';
        for ($i = 1; $i <= 200; $i++) {
            $rows .= "<row r=\"$i\"><c r=\"A$i\"><v>1</v></c><c r=\"XFD$i\"><v>1</v></c></row>";
        }
        // One such row costs about 26 MB while it is read; what must not grow is what is kept.
        [$mb, $note] = $this->growth($this->xlsx("<sheetData>$rows</sheetData>"));
        $this->assertLessThan(40, $mb, $note);
    }

    public function test_app_cannot_reverse_an_advance_adjustment_reported_in_a_filed_return(): void
    {
        $this->actingAs($this->user)->post(route('advances.store'), ['customer_id' => $this->customer->id, 'amount' => 1180, 'received_on' => '2026-08-20', 'method' => 'neft', 'supply_kind' => 'services', 'gst_rate' => 18])->assertSessionHasNoErrors();
        $adv = CustomerAdvance::firstOrFail();
        $inv = $this->issue([$this->line(['hsn_sac' => '998311', 'rate' => 5000])], '2026-09-10');
        $this->actingAs($this->user)->post(route('invoices.advances.adjust', $inv), ['customer_advance_id' => $adv->id, 'amount' => 1180])->assertSessionHasNoErrors();
        $adj = AdvanceAdjustment::firstOrFail();
        GstReturnFiling::create(['company_id' => $this->company->id, 'return_type' => 'gstr1', 'period_start' => $adj->adjusted_on->copy()->startOfMonth(), 'quarterly' => false, 'filed_on' => '2026-09-30', 'user_id' => $this->user->id]);
        $this->delete(route('payments.destroy', $adj->payment_id));
        $this->assertSame(1, AdvanceAdjustment::count(), 'the website refuses');
        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/payments/{$adj->payment_id}")->assertStatus(422);
        $this->assertSame(1, AdvanceAdjustment::count());
    }

    private function draftIssuedMeanwhile(string $table): Invoice
    {
        $this->actingAs($this->user)->post(route('invoices.store'), ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-20', 'items' => [$this->line()]]);
        $inv = Invoice::firstOrFail();
        $done = false;
        DB::listen(function ($q) use (&$done, $inv, $table) {
            if (! $done && str_contains(str_replace('`', '"', $q->sql), $table)) {
                $done = true;
                DB::table('invoices')->where('id', $inv->id)->update(['status' => 'final', 'finalized_at' => now(), 'invoice_number' => 'INV-0001']);
            }
        });

        return $inv;
    }

    public function test_app_update_never_rewrites_an_invoice_issued_meanwhile(): void
    {
        $inv = $this->draftIssuedMeanwhile('from "customers"');
        Sanctum::actingAs($this->user);
        $this->putJson("/api/invoices/{$inv->id}", ['customer_id' => $this->customer->id, 'invoice_date' => '2026-09-20', 'items' => [$this->line(['rate' => 7777])]]);
        $this->assertSame(['1180.00', 'final'], [(string) $inv->fresh()->grand_total, $inv->fresh()->status]);
    }

    public function test_the_same_quotation_sent_twice_is_saved_once(): void
    {
        $b = ['customer_id' => $this->customer->id, 'quote_date' => '2026-09-20', 'items' => [$this->line()]];
        $this->actingAs($this->user)->post(route('quotations.store'), $b)->assertSessionHasNoErrors();
        $this->post(route('quotations.store'), $b);
        $this->assertSame(1, Quotation::count());
    }

    public function test_the_same_expense_sent_twice_is_saved_once(): void
    {
        $e = ['entry_date' => '2026-09-20', 'category' => 'rent', 'description' => 'Rent', 'amount' => 500, 'payment_method' => 'bank', 'reference_number' => 'R1'];
        $this->actingAs($this->user)->post(route('finance.expenses.store'), $e)->assertSessionHasNoErrors();
        $this->post(route('finance.expenses.store'), $e);
        $this->assertSame(1, Expense::count());
    }

    public function test_the_same_part_credit_note_sent_twice_is_saved_once(): void
    {
        $inv = $this->issue([$this->line()]);
        for ($i = 0; $i < 2; $i++) {
            try { $this->creditNote($inv->fresh(), ['amount' => 100])->assertSessionHasNoErrors(); } catch (\Throwable $e) { if (! $i) throw $e; }
        }
        $this->assertSame(1, CreditNote::count());
    }

}
