<?php

namespace Tests\Feature\Audit\Dec2026\Reports;

/**
 * SafeExport::csvField() only neutralises a leading + or - when the value
 * also contains one of ( ! | : " =. A phone typed "+91-98765-43210" (the
 * phone field is a free 30-char string) is written raw; Excel opening the
 * CSV evaluates it as =+91-98765-43210 and shows -141884.
 */
class CsvPhoneBecomesFormulaTest extends ReportsAuditCase
{
    public function test_plus_prefixed_phone_is_written_inert(): void
    {
        $this->makeCustomer('Hyphen Phone', null, ['phone' => '+91-98765-43210']);
        $row = collect($this->csvRows($this->export('customers', 'csv')))->first(fn ($r) => ($r[0] ?? null) === 'Hyphen Phone');

        $this->assertStringStartsNotWith('+', $row[3], 'Phone left as a live Excel formula: ' . $row[3]);
    }
}
