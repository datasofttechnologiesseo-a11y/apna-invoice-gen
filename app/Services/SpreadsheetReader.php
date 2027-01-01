<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads the first sheet of an uploaded .xlsx / .ods / .csv into rows of
 * strings. The header row is the first row with at least two non-empty
 * cells, so a title line above the table (as Tally and most exports add)
 * is skipped automatically.
 */
class SpreadsheetReader
{
    /** Cells kept per row. A few bytes can name column 16,384 on every row. */
    public const MAX_COLUMNS = 256;

    /** The most columns and rows Excel and LibreOffice sheets have. */
    private const SHEET_COLUMNS = 16384;

    private const SHEET_ROWS = 1048576;

    /** The most a workbook may unpack to (100 MB). Real ones of 10 MB stay below it. */
    public const MAX_UNPACKED = 100 * 1024 * 1024;

    /** The most text in a workbook's shared list of strings, which is held in memory (30 MB). */
    private const SHARED_TEXT = 30 * 1024 * 1024;

    /** Sheets in one workbook, and sheets times described columns: each pair is kept in memory. */
    private const SHEETS = 1000;

    private const SHEETS_BY_COLUMNS = 200000;

    /** Work the library does to see whether number formats are dates: it grows with the square of their length. */
    private const FORMAT_WORK = 100000000;

    /**
     * What the library loads as one piece, and the most parts (elements and
     * attributes) one piece may have. A cell or a shared string has a few.
     */
    private const PIECES = ['si' => 20000, 'c' => 20000, 'table-cell' => 20000, 'covered-table-cell' => 20000, 'automatic-styles' => 200000];

    /**
     * @return array{headers: array<int, string>, rows: array<int, array{line: int, cells: array<int, string>}>}
     */
    public function read(UploadedFile $file, int $maxRows): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $reader = match ($ext) {
            'xlsx' => new XlsxReader(),
            'ods' => new OdsReader(),
            'csv', 'txt' => new CsvReader($this->csvOptions($file->getRealPath())),
            default => throw new \InvalidArgumentException('Upload an Excel (.xlsx), OpenDocument (.ods) or CSV file.'),
        };

        if ($ext === 'xlsx' || $ext === 'ods') {
            self::refuseOversized($file->getRealPath());
        }
        $reader->open($file->getRealPath());
        $headers = null;
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    if (++$line > self::SHEET_ROWS) {
                        break 2;
                    }
                    $cells = array_map(fn ($v) => $this->stringify($v), self::firstColumns($row->toArray()));
                    if ($headers === null) {
                        if (count(array_filter($cells, fn ($c) => $c !== '')) >= 2) {
                            $headers = $cells;
                        }
                        continue;
                    }
                    if (count(array_filter($cells, fn ($c) => $c !== '')) === 0) {
                        continue;
                    }
                    $rows[] = ['line' => $line, 'cells' => $cells];
                    if (count($rows) > $maxRows) {
                        break 2;
                    }
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }

        return ['headers' => $headers ?? [], 'rows' => $rows];
    }

    /** The cells worth keeping of a row, under their own column numbers. */
    public static function firstColumns(array $cells): array
    {
        return count($cells) > self::MAX_COLUMNS
            ? array_filter($cells, fn ($i) => $i < self::MAX_COLUMNS, ARRAY_FILTER_USE_KEY)
            : $cells;
    }

    /**
     * Refuses a workbook that declares more columns, rows or spaces than a
     * sheet can have. OpenSpout reserves memory for whatever these attributes
     * say, so a tiny file could use up the server's memory
     * (GHSA-84qc-g7hh-cwgg). The fixed version for all of these, 4.33.3,
     * needs PHP 8.3. The same goes for a workbook that lists one sheet
     * thousands of times (GHSA-7g7f-p94m-g5hm), for one with very long or
     * very finely split strings (GHSA-pq3h-25qj-3r5g) and for number formats
     * of thousands of open brackets (GHSA-2fvc-2hc6-3v92). Every part of
     * the zip is checked, as the workbook itself says which one is a sheet.
     */
    public static function refuseOversized(string $path): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return; // the reader itself reports a file it cannot open
        }
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();

        // Counted by unpacking, as the size written in the zip can be false.
        $unpacked = 0;
        foreach ($parts as $part) {
            $in = str_ends_with($part, '/') ? false : @fopen('zip://' . $path . '#' . $part, 'rb');
            while ($in && ! feof($in) && ($chunk = @fread($in, 1048576)) !== false && $chunk !== '') {
                if (($unpacked += strlen($chunk)) > self::MAX_UNPACKED) {
                    fclose($in);
                    throw new \InvalidArgumentException('This file is too large once opened. Copy only the rows you need into a new file and upload that.');
                }
            }
            $in && fclose($in);
        }

        $errors = libxml_use_internal_errors(true);
        $sheets = $describedColumns = $sharedText = $formatWork = 0;
        $sheetIds = [];
        try {
            foreach ($parts as $part) {
                $xml = new \XMLReader();
                if (str_ends_with($part, '/') || ! @$xml->open('zip://' . $path . '#' . $part, null, LIBXML_NONET)) {
                    continue;
                }
                $columns = $spaces = $cols = $inPiece = 0;
                $piece = $pieceDepth = null;
                while (@$xml->read()) {
                    if ($piece !== null && $xml->depth <= $pieceDepth) {
                        $piece = null;
                    }
                    if ($xml->nodeType !== \XMLReader::ELEMENT) {
                        if ($piece === 'si' && ($sharedText += strlen($xml->value)) > self::SHARED_TEXT) {
                            $xml->close();
                            throw new \InvalidArgumentException('This file is too large once opened. Copy only the rows you need into a new file and upload that.');
                        }
                        continue;
                    }
                    if ($piece === null && isset(self::PIECES[$xml->localName]) && ! $xml->isEmptyElement) {
                        [$piece, $pieceDepth, $inPiece] = [$xml->localName, $xml->depth, 0];
                    }
                    if ($piece !== null) {
                        $inPiece += 1 + $xml->attributeCount;
                    }
                    if ($xml->localName === 'sheet') {
                        $sheets++;
                        $id = (string) $xml->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                        $repeated = $id !== '' && isset($sheetIds[$id]);
                        $sheetIds[$id] = true;
                    }
                    if ($xml->localName === 'col') {
                        $describedColumns = max($describedColumns, ++$cols);
                    }
                    if ($xml->localName === 'table-cell') {
                        $spaces = 0;
                    }
                    $number = fn (string $name) => (int) $xml->getAttribute($name);
                    $tooBig = match ($xml->localName) {
                        'row' => ($last = (int) (explode(':', (string) $xml->getAttribute('spans'))[1] ?? 0)) > self::SHEET_COLUMNS || $last < 0,
                        'table-row' => ($columns = 0) || $number('table:number-rows-repeated') > self::SHEET_ROWS,
                        'table-cell' => ($columns += max(1, $number('table:number-columns-repeated'))) > self::SHEET_COLUMNS,
                        // The library repeats all three; 32,767 is the longest text a cell holds.
                        'sheet' => $repeated || $sheets > self::SHEETS || $sheets * $describedColumns > self::SHEETS_BY_COLUMNS,
                        'col' => $cols > self::SHEET_COLUMNS || $sheets * $describedColumns > self::SHEETS_BY_COLUMNS,
                        // Excel allows 255 characters in one.
                        'numFmt' => ($formatWork += strlen((string) $xml->getAttribute('formatCode')) ** 2) > self::FORMAT_WORK,
                        's', 'tab', 'line-break' => $number('text:c') < 0 || ($spaces += $number('text:c')) > 32767,
                        default => false,
                    };
                    if ($tooBig || ($piece !== null && $inPiece > self::PIECES[$piece])) {
                        $xml->close();
                        throw new \InvalidArgumentException('The sheet says it has more rows or columns than a spreadsheet can hold. Copy the data into a new file and upload that.');
                    }
                }
                $xml->close();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }

    private function stringify(mixed $v): string
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1e15) {
            // Excel stores 9876543210 and 560001 as numbers; keep them whole.
            return number_format($v, 0, '.', '');
        }

        return trim((string) $v);
    }

    /** Excel in India often saves CSV with ";" or tabs; sniff the first line. */
    private function csvOptions(string $path): CsvOptions
    {
        $options = new CsvOptions();
        $first = (string) fgets(fopen($path, 'r'));
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $options->FIELD_DELIMITER = (string) array_key_first($counts);

        return $options;
    }
}
