<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * ReportExporter::cellValue() writes a 'date' column as the string
 * "15-11-2026" (a text cell), so in Excel the Date / Due Date / Paid On
 * columns of every register cannot be sorted, filtered by month or used in
 * date formulas; sorting A-Z puts 01-12-2026 before 15-11-2026.
 */
class ExcelDatesAreTextTest extends ReportsAuditCase
{
    public function test_register_dates_are_real_excel_dates(): void
    {
        $inv = $this->issue($this->customer, '2026-11-15', 1000);
        $rows = $this->xlsxRows($this->export('sales-register', 'xlsx', ['from' => '2026-11-01', 'to' => '2026-11-30']));
        $row = collect($rows)->first(fn ($r) => ($r[0] ?? null) === $inv->invoice_number);
        $this->assertNotNull($row);

        $this->assertInstanceOf(\DateTimeInterface::class, $row[1], 'Invoice date written as text: ' . var_export($row[1], true));
    }
}
