<?php

namespace Tests\Feature;

use App\Services\BankStatementReader;
use App\Services\Gstr2bReader;
use App\Services\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

/**
 * Small files built to use up the server's memory (GHSA-84qc-g7hh-cwgg). The
 * library's own fix needs PHP 8.3, so SpreadsheetReader::refuseOversized()
 * turns them away before the library reads them.
 */
class HarmfulSpreadsheetTest extends TestCase
{
    private function book(string $type, ?callable $change = null, ?string $inPart = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xls') . ".{$type}";
        $writer = $type === 'ods' ? new OdsWriter() : new XlsxWriter();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Name', 'City']));
        $writer->addRow(Row::fromValues(['Asha Traders', 'Pune']));
        $writer->close();
        if ($change) {
            $part = $inPart ?? ($type === 'ods' ? 'content.xml' : 'xl/worksheets/sheet1.xml');
            $zip = new \ZipArchive();
            $zip->open($path);
            $before = $zip->getFromName($part);
            $after = $change($before);
            $this->assertNotSame($before, $after, 'the file was not changed');
            $zip->addFromString($part, $after);
            $zip->close();
        }
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, "list.{$type}", null, null, true);
    }

    public function test_ordinary_files_are_read(): void
    {
        foreach (['xlsx', 'ods'] as $type) {
            $sheet = app(SpreadsheetReader::class)->read($this->book($type), 100);
            $this->assertSame(['Name', 'City'], $sheet['headers'], $type);
            $this->assertSame(['Asha Traders', 'Pune'], $sheet['rows'][0]['cells'], $type);
        }
        // Repeated spaces and tabs that a real cell can hold are kept.
        $sheet = app(SpreadsheetReader::class)->read($this->book('ods', fn ($x) => str_replace('Asha Traders', 'Asha<text:s text:c="3"/>Traders<text:tab/>Ltd', $x)), 100);
        $this->assertSame("Asha   Traders\tLtd", $sheet['rows'][0]['cells'][0]);
        // So are hundreds of number formats of the longest kind Excel allows.
        $sheet = app(SpreadsheetReader::class)->read($this->book('xlsx', fn ($x) => self::formats($x, str_repeat('<numFmt numFmtId="200" formatCode="' . str_repeat('0', 255) . '"/>', 1000)), 'xl/styles.xml'), 100);
        $this->assertSame('Asha Traders', $sheet['rows'][0]['cells'][0]);
    }

    private static function formats(string $styles, string $formats): string
    {
        $styles = preg_replace('~<numFmts.*?</numFmts>|<numFmts[^>]*/>~s', '', $styles);

        return preg_replace('/<styleSheet[^>]*>/', '$0<numFmts count="1">' . $formats . '</numFmts>', $styles, 1);
    }

    public static function harmful(): array
    {
        $ods = fn (string $node) => ['ods', fn ($x) => str_replace('Asha Traders', "Asha{$node}", $x)];
        $span = fn (string $spans) => ['xlsx', fn ($x) => preg_replace('/<row r="2"[^>]*>/', "<row r=\"2\" spans=\"{$spans}\">", $x)];

        return [
            'spaces' => $ods('<text:s text:c="900000000"/>'),
            'tabs' => $ods('<text:tab text:c="900000000"/>'),
            'line breaks' => $ods('<text:line-break text:c="900000000"/>'),
            'fewer than none' => $ods('<text:s text:c="-5"/>'),
            'columns in ods' => ['ods', fn ($x) => preg_replace('/<table:table-cell /', '<table:table-cell table:number-columns-repeated="900000000" ', $x, 1)],
            'columns in xlsx' => $span('1:900000000'),
            'negative columns' => $span('1:-9'),
            'one sheet listed thousands of times' => ['xlsx', fn ($x) => preg_replace('/<sheet [^>]*\/>/', str_repeat('$0', 25000), $x), 'xl/workbook.xml'],
            'thousands of sheets' => ['xlsx', fn ($x) => preg_replace('/<sheets>/', '<sheets>' . implode('', array_map(fn ($i) => "<sheet name=\"s{$i}\" sheetId=\"{$i}\" r:id=\"x{$i}\"/>", range(10, 25010))), $x), 'xl/workbook.xml'],
            'thousands of described columns' => ['xlsx', fn ($x) => str_replace('<sheetData>', '<cols>' . str_repeat('<col min="1" max="1" width="9"/>', 20000) . '</cols><sheetData>', $x)],
            'a cell in a million pieces' => ['xlsx', fn ($x) => preg_replace('/<is>.*?<\/is>/', '<is>' . str_repeat('<r><t>a</t></r>', 200000) . '</is>', $x, 1)],
            'a number format of open brackets' => ['xlsx', fn ($x) => self::formats($x, '<numFmt numFmtId="200" formatCode="' . str_repeat('[', 300000) . '"/>'), 'xl/styles.xml'],
            'an ods cell in a million pieces' => $ods(str_repeat('<text:span>a</text:span>', 200000)),
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('harmful')]
    public function test_a_harmful_file_is_refused_before_it_is_read(string $type, callable $change, ?string $part = null): void
    {
        $file = $this->book($type, $change, $part);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        try {
            app(SpreadsheetReader::class)->read($file, 100);
            $this->fail('the file was read');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('than a spreadsheet can hold', $e->getMessage());
        }
        $this->assertLessThan(20 * 1048576, memory_get_peak_usage() - $before);
    }

    /** Long strings that together would not fit in memory, in the list that Excel shares between sheets. */
    public function test_very_long_shared_strings_are_refused(): void
    {
        $file = $this->book('xlsx', fn ($x) => str_replace('</sst>', str_repeat('<si><t>' . str_repeat('a', 32767) . '</t></si>', 1200) . '</sst>', $x), 'xl/sharedStrings.xml');
        try {
            app(SpreadsheetReader::class)->read($file, 100);
            $this->fail('the file was read');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('too large once opened', $e->getMessage());
        }
    }

    public function test_a_file_that_unpacks_to_a_huge_size_is_refused_by_every_reader(): void
    {
        $file = $this->book('xlsx', fn ($x) => str_replace('</sheetData>', '</sheetData>' . str_repeat(' ', SpreadsheetReader::MAX_UNPACKED + 1), $x));
        $this->assertLessThan(1048576, $file->getSize());
        foreach ([fn () => app(SpreadsheetReader::class)->read($file, 100), fn () => app(BankStatementReader::class)->read($file), fn () => app(Gstr2bReader::class)->read($file)] as $read) {
            try {
                $read();
                $this->fail('the file was read');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('too large once opened', $e->getMessage());
            }
        }
    }
}
