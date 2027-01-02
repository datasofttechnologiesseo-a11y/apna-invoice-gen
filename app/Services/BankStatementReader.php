<?php

namespace App\Services;

use App\Services\Statements\PdfText;
use App\Services\Statements\PositionedTable;
use App\Services\Statements\XlsRows;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads a bank statement as the bank gives it into lines: date, description,
 * reference, debit, credit, balance. Takes PDF, Excel (.xlsx and the old
 * .xls), OpenDocument, CSV, text, OFX and MT940. The kind is told from what is
 * in the file, as banks often name a web page or a text file ".xls".
 *
 * Indian banks put account details above the table and name the columns
 * differently (HDFC "Withdrawal Amt." / "Deposit Amt.", SBI "Debit" /
 * "Credit", ICICI "Withdrawal Amount (INR)", some a single "Amount" with a
 * "Dr/Cr" column). The table starts at the first row that has a date column
 * and money columns; everything above it is skipped, as are opening/closing
 * balance and total rows.
 */
class BankStatementReader
{
    public const MAX_LINES = 5000;

    /** Lines with an amount whose date could not be read, from the last read(). */
    public int $unreadable = 0;

    /** Lines read from a PDF or laid-out text whose amount disagrees with the balance. */
    public int $doubtful = 0;

    /** @return array<int, array{date: string, description: string, reference: ?string, debit: float, credit: float, balance: ?float}> */
    public function read(UploadedFile $file, string $password = ''): array
    {
        $this->unreadable = $this->doubtful = 0;
        $path = (string) $file->getRealPath();
        $head = (string) file_get_contents($path, false, null, 0, 1024);

        if (str_starts_with($head, "PK\x03\x04")) {
            return $this->parse($this->rows($this->zipReader($path), $path));
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            return $this->firstTable(XlsRows::read((string) file_get_contents($path), self::MAX_LINES + 100));
        }
        if (str_contains($head, '%PDF-')) {
            return $this->pdf((string) file_get_contents($path), $password);
        }
        if (preg_match('/^(\xFF\xD8\xFF|\x89PNG|GIF8|RIFF|II\*\0|MM\0\*)/', $head)) {
            throw new \InvalidArgumentException('This is a photo or a scan. Download the statement from net banking as PDF, Excel or CSV and upload that.');
        }

        $text = $this->utf8((string) file_get_contents($path));
        if (preg_match('/[\x00-\x08\x0E-\x19]/', substr($text, 0, 4096))) {
            throw new \InvalidArgumentException('This file cannot be read. Upload the statement as PDF, Excel (.xls or .xlsx) or CSV.');
        }
        $start = ltrim($text);
        if (stripos($text, '<STMTTRN>') !== false) {
            return $this->finish($this->ofx($text));
        }
        if (preg_match('/^:61:/m', $text)) {
            return $this->finish($this->mt940($text));
        }
        if (str_starts_with($start, '<')) {
            return $this->firstTable(str_contains(substr($start, 0, 4096), 'urn:schemas-microsoft-com:office:spreadsheet') ? $this->xmlSheets($start) : [$this->webPage($text)]);
        }

        return $this->text($text);
    }

    private function zipReader(string $path): XlsxReader|OdsReader
    {
        $zip = new \ZipArchive();
        $isOds = $isXlsx = false;
        if ($zip->open($path) === true) {
            $isOds = $zip->locateName('content.xml') !== false;
            $isXlsx = $zip->locateName('xl/workbook.xml') !== false || $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') === false;
            $zip->close();
        }
        if (! $isOds && ! $isXlsx) {
            throw new \InvalidArgumentException('This is not a statement file. If it is a zip, open it and upload the PDF, Excel or CSV file inside.');
        }

        return $isOds ? new OdsReader() : new XlsxReader();
    }

    /** The first sheet or table that has transactions. @param array<int, array<int, array<int, string>>> $sheets */
    private function firstTable(array $sheets): array
    {
        foreach ($sheets as $rows) {
            if ($this->findHeader($rows)[0] !== null) {
                return $this->parse($rows);
            }
        }

        return $this->parse($sheets[0] ?? []);
    }

    private function pdf(string $bytes, string $password): array
    {
        $words = PdfText::words($bytes, $password);
        if (! array_filter($words, fn ($w) => preg_match('/[A-Za-z0-9]{2}/', $w['text']))) {
            throw new \InvalidArgumentException('This PDF is a scan or a photo, so there is no text to read. Download the statement from net banking as PDF, Excel or CSV and upload that.');
        }

        return $this->laidOut($words)
            ?? throw new \InvalidArgumentException('The transactions table could not be found in this PDF. Download the same statement as Excel or CSV from net banking and upload that.');
    }

    /** A table that is only words in places, not cells. */
    private function laidOut(array $words): ?array
    {
        $table = new PositionedTable();
        $rows = $table->rows($words, fn (array $cells) => $this->mapHeader($cells));
        if (! $rows) {
            return null;
        }
        $this->doubtful = $table->doubtful;

        return $this->parse($rows);
    }

    /** CSV with whichever separator gives a table, or columns made with spaces. */
    private function text(string $text): array
    {
        $sample = substr($text, 0, 4096);
        $counts = [',' => substr_count($sample, ','), ';' => substr_count($sample, ';'), "\t" => substr_count($sample, "\t"), '|' => substr_count($sample, '|'), '~' => substr_count($sample, '~')];
        arsort($counts);
        $first = null;
        foreach (array_keys(array_filter($counts)) as $separator) {
            $rows = $this->separated($text, (string) $separator);
            $first ??= $rows;
            if ($this->findHeader($rows)[0] !== null) {
                return $this->parse($rows);
            }
        }

        $words = [];
        $page = 0;
        foreach (preg_split('/\r\n|\r|\n/', $text) as $n => $line) {
            $page += substr_count($line, "\f");
            if ($n > 40000) {
                break;
            }
            $line = str_replace(["\f", "\t"], [' ', '    '], $line);
            if (preg_match('/^[\s\-=_+*|]*$/', $line)) {
                continue;
            }
            preg_match_all('/[^\s|]+/u', $line, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [$word, $at]) {
                $x = mb_strlen(substr($line, 0, $at));
                $words[] = ['page' => $page, 'x0' => (float) $x, 'x1' => (float) $x + mb_strlen($word), 'y' => -2.4 * $n, 'size' => 2.0, 'text' => $word];
            }
        }

        return $this->laidOut($words) ?? $this->parse($first ?? []);
    }

    private function separated(string $text, string $separator): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false && count($rows) <= self::MAX_LINES + 100) {
            $rows[] = array_map(fn ($v) => trim((string) $v), array_slice($cells, 0, SpreadsheetReader::MAX_COLUMNS));
        }
        fclose($stream);

        return $rows;
    }

    private function utf8(string $text): string
    {
        $text = match (true) {
            str_starts_with($text, "\xEF\xBB\xBF") => substr($text, 3),
            str_starts_with($text, "\xFF\xFE") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($text, "\xFE\xFF") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE'),
            default => $text,
        };

        return mb_check_encoding($text, 'UTF-8') ? $text : (string) @iconv('CP1252', 'UTF-8//IGNORE', $text);
    }

    /** A web page saved as ".xls", as many banks send. @return array<int, array<int, string>> */
    private function webPage(string $html): array
    {
        $errors = libxml_use_internal_errors(true);
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $rows = [];
        foreach ($page->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if (! $cell instanceof \DOMElement || ! in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    continue;
                }
                // A cell that only holds another table: that table is read by itself.
                $cells[] = $cell->getElementsByTagName('table')->length ? '' : trim(preg_replace('/[\s\x{A0}]+/u', ' ', $cell->textContent));
                for ($i = 1, $n = min(50, (int) $cell->getAttribute('colspan')); $i < $n; $i++) {
                    $cells[] = '';
                }
            }
            if (array_filter($cells, fn ($c) => $c !== '')) {
                $rows[] = array_slice($cells, 0, SpreadsheetReader::MAX_COLUMNS);
            }
            if (count($rows) > self::MAX_LINES + 100) {
                break;
            }
        }

        return $rows;
    }

    /** The XML that Excel 2003 saved. @return array<int, array<int, array<int, string>>> */
    private function xmlSheets(string $xml): array
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new \InvalidArgumentException('This file cannot be read. Upload the statement as PDF, Excel (.xls or .xlsx) or CSV.');
        }
        $errors = libxml_use_internal_errors(true);
        $page = new \DOMDocument();
        $page->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $ns = 'urn:schemas-microsoft-com:office:spreadsheet';
        $sheets = [];
        foreach ($page->getElementsByTagNameNS($ns, 'Table') as $table) {
            $rows = [];
            foreach ($table->getElementsByTagNameNS($ns, 'Row') as $row) {
                $cells = [];
                $at = 0;
                foreach ($row->getElementsByTagNameNS($ns, 'Cell') as $cell) {
                    $at = ((int) $cell->getAttributeNS($ns, 'Index') ?: $at + 1);
                    if ($at > SpreadsheetReader::MAX_COLUMNS) {
                        break;
                    }
                    $data = $cell->getElementsByTagNameNS($ns, 'Data')->item(0);
                    $value = trim((string) $data?->textContent);
                    $cells[$at - 1] = $data?->getAttributeNS($ns, 'Type') === 'DateTime' ? substr($value, 0, 10) : $value;
                    $at += (int) $cell->getAttributeNS($ns, 'MergeAcross');
                }
                $rows[] = $cells;
                if (count($rows) > self::MAX_LINES + 100) {
                    break;
                }
            }
            $sheets[] = $rows;
        }

        return $sheets;
    }

    /** OFX, the file made for accounting software. */
    private function ofx(string $text): array
    {
        $lines = [];
        foreach (array_slice(preg_split('/<STMTTRN>/i', $text), 1) as $one) {
            $one = preg_split('/<\/STMTTRN>|<\/BANKTRANLIST>/i', $one)[0];
            $get = fn (string $tag) => preg_match('/<' . $tag . '>([^<\r\n]*)/i', $one, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1)) : '';
            $amount = (float) str_replace(',', '', $get('TRNAMT'));
            $lines[] = $this->line(substr($get('DTPOSTED'), 0, 8), 'Ymd', trim($get('NAME') . ' ' . $get('MEMO')), $get('CHECKNUM') ?: ($get('REFNUM') ?: $get('FITID')), $amount);
        }

        return $lines;
    }

    /** MT940, the statement file banks give to companies. */
    private function mt940(string $text): array
    {
        $lines = [];
        preg_match_all('/^:61:(\d{6})(?:\d{4})?(R?[CD])[A-Z]?(\d+,\d*)([^\r\n]*)(.*?)(?=^:\d{2}[A-Z]?:|^-\}|\z)(?::86:(.*?)(?=^:\d{2}[A-Z]?:|^-\}|\z))?/ms', $text, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            $in = in_array($m[2], ['C', 'RD'], true);
            $reference = preg_split('/\/\//', substr($m[4], 4))[0];
            $lines[] = $this->line($m[1], 'ymd', trim(preg_replace('/\s+/', ' ', $m[6] ?? $m[5])), $reference === 'NONREF' ? '' : $reference, ((float) str_replace(',', '.', $m[3])) * ($in ? 1 : -1));
        }

        return $lines;
    }

    private function line(string $date, string $format, string $description, string $reference, float $amount): ?array
    {
        $day = \DateTime::createFromFormat('!' . $format, $date);
        if (! $day || $amount == 0.0) {
            $this->unreadable += $amount != 0.0 ? 1 : 0;

            return null;
        }

        return ['date' => $day->format('Y-m-d'), 'description' => mb_substr($description, 0, 255), 'reference' => mb_substr($reference, 0, 80) ?: null,
            'debit' => $amount < 0 ? round(-$amount, 2) : 0.0, 'credit' => $amount > 0 ? round($amount, 2) : 0.0, 'balance' => null];
    }

    private function finish(array $lines): array
    {
        $lines = array_values(array_filter($lines));
        if (! $lines) {
            throw new \InvalidArgumentException('No transactions were found in this file.');
        }
        if (count($lines) > self::MAX_LINES) {
            throw new \InvalidArgumentException('The statement has more than ' . number_format(self::MAX_LINES) . ' lines. Upload it a few months at a time.');
        }

        return $lines;
    }

    /** @param array<int, array<int, string>> $rows */
    public function parse(array $rows): array
    {
        [$headerAt, $map] = $this->findHeader($rows);
        if ($headerAt === null) {
            throw new \InvalidArgumentException('Transactions table not found. The statement needs a Date column and Debit/Credit (or Withdrawal/Deposit) columns.');
        }

        $lines = [];
        foreach (array_slice($rows, $headerAt + 1) as $cells) {
            $get = fn (?int $i) => $i === null ? '' : trim((string) ($cells[$i] ?? ''));
            $date = $this->date($get($map['date']));
            if (! $date) {
                // A blank line, a total, the footer - or a real line whose date
                // could not be read: count those so the user is told.
                $money = isset($map['amount']) ? $get($map['amount']) : ($get($map['debit'] ?? null) . $get($map['credit'] ?? null));
                if ($get($map['date']) !== '' && preg_match('/\d/', $money) && abs($this->money($money)) > 0) {
                    $this->unreadable++;
                }

                continue;
            }
            $debit = $credit = 0.0;
            if (isset($map['amount'])) {
                $amount = $this->money($get($map['amount']));
                // The Dr/Cr column as letters only: "C", "CR", "Cr.", "Credit",
                // "Deposit" mark money in; "D", "DR", "Dr.", "Debit",
                // "Withdrawal" money out. Reading only "CR" as a credit turned
                // every "C" deposit into a withdrawal.
                $type = strtoupper(preg_replace('/[^A-Za-z]/', '', $get($map['type'] ?? null)));
                $raw = strtoupper($get($map['amount']));
                $typeCredit = $type !== '' && ($type === 'C' || str_contains($type, 'CR') || str_starts_with($type, 'DEP'));
                $typeDebit = $type !== '' && ! $typeCredit && ($type === 'D' || str_contains($type, 'DR') || str_starts_with($type, 'DEB') || str_starts_with($type, 'WITH'));
                $isCredit = $typeCredit
                    || (! $typeDebit && (str_contains($raw, 'CR') || (! $type && $amount > 0 && ! str_contains($raw, 'DR'))));
                $isCredit ? $credit = abs($amount) : $debit = abs($amount);
            } else {
                $debit = abs($this->money($get($map['debit'] ?? null)));
                $credit = abs($this->money($get($map['credit'] ?? null)));
            }
            if ($debit <= 0 && $credit <= 0) {
                continue;
            }
            $desc = $get($map['description'] ?? null);
            // "Opening Balance" with its figure in the Credit column is no deposit.
            if (preg_match('/^\W*(opening|closing)\s+balance\W*$|^\W*balance\s+(b\/f|c\/f|brought forward|carried forward)\W*$/i', $desc)) {
                continue;
            }
            $lines[] = [
                'date' => $date,
                'description' => mb_substr(preg_replace('/\s+/', ' ', $desc), 0, 255),
                'reference' => mb_substr($get($map['reference'] ?? null), 0, 80) ?: null,
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
                'balance' => isset($map['balance']) && $get($map['balance']) !== '' ? round($this->money($get($map['balance'])), 2) : null,
            ];
            if (count($lines) > self::MAX_LINES) {
                throw new \InvalidArgumentException('The statement has more than ' . number_format(self::MAX_LINES) . ' lines. Upload it a few months at a time.');
            }
        }
        if (! $lines) {
            throw new \InvalidArgumentException('No transactions were found below the column headings.');
        }

        return $lines;
    }

    /** @return array{0: ?int, 1: array<string, int>} */
    private function findHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 100, true) as $at => $cells) {
            if ($map = $this->mapHeader($cells)) {
                return [$at, $map];
            }
        }

        return [null, []];
    }

    /** Which column is which, when these cells are the headings. @return array<string, int>|null */
    private function mapHeader(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $i => $text) {
            $t = strtolower(trim(preg_replace('/[\s\x{A0}]+/u', ' ', (string) $text) ?? ''));
            if ($t === '') {
                continue;
            }
            if (mb_strlen($t) > 60) {
                return null; // a sentence, not a heading
            }
            $set = function (string $key) use (&$map, $i) {
                $map[$key] ??= $i;
            };
            $out = preg_match('/withdraw|debit|\bdr\b|paid out/', $t);
            $in = preg_match('/deposit|credit|\bcr\b|paid in/', $t);
            match (true) {
                (bool) preg_match('/^(txn|tran|trans|trn|transaction|post(ing|ed)?|book(ing)?|entry)?\.?\s*(date|dt\b)/', $t) && ! str_contains($t, 'value') => $set('date'),
                (bool) preg_match('/value d(a)?t(e)?/', $t) => $set('value_date'),
                // The Dr/Cr column, before debit/credit so "Debit/Credit"
                // and "Transaction Type" are not read as an amount column.
                (bool) preg_match('/^(dr|cr)\.?\s*[\/|]\s*(cr|dr)\.?$|^type$|^(txn|tran|trans|transaction)\.?\s*type$|^debit\s*\/\s*credit$|^credit\s*\/\s*debit$|^dr\s*cr$|^(dr|cr)\s*indicator$/', $t) => $set('type'),
                // One column for both, signed or marked: "Withdrawal (Dr) / Deposit (Cr)".
                $out && $in && ! str_contains($t, 'balance') => $set(preg_match('/amount|₹|inr|\brs\b|withdraw/u', $t) ? 'amount' : 'type'),
                (bool) preg_match('/withdraw|debit|^dr\.?$|^dr\.?\s*am(oun)?t|paid out|amount out|^payments?$/', $t) => $set('debit'),
                // "Amount in" is money in; "Amount in INR" / "Amount in Rs" is the
                // one amount column, signed by the Dr/Cr column.
                (bool) preg_match('/deposit|credit|^cr\.?$|^cr\.?\s*am(oun)?t|paid in|^receipts?$|amount in(?!\s*(inr|rs\b|rupees|₹))/u', $t) => $set('credit'),
                (bool) preg_match('/balance|^bal\.?$/', $t) => $set('balance'),
                (bool) preg_match('/^(chq|cheque|ref|utr|instrument)/', $t) && ! preg_match('/narration|description|particulars|remarks/', $t) => $set('reference'),
                (bool) preg_match('/narration|description|particulars|remarks|details/', $t) => $set('description'),
                (bool) preg_match('/chq|cheque|ref|utr|instrument/', $t) => $set('reference'),
                (bool) preg_match('/^amount|^amt\b|(txn|tran|transaction)\.? (amount|amt)/', $t) => $set('amount'),
                default => null,
            };
        }
        $map['date'] ??= $map['value_date'] ?? null;
        unset($map['value_date']);
        if (! isset($map['date']) || (! isset($map['debit']) && ! isset($map['credit']) && ! isset($map['amount']))) {
            return null;
        }
        if (isset($map['debit']) || isset($map['credit'])) {
            unset($map['amount'], $map['type']);
        }

        return $map;
    }

    private function rows($reader, string $path): array
    {
        SpreadsheetReader::refuseOversized($path);
        $reader->open($path);
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_float($v) && floor($v) === $v && abs($v) < 1e15 ? number_format($v, 0, '.', '') : trim((string) $v)), SpreadsheetReader::firstColumns($row->toArray()));
                    if (count($rows) > self::MAX_LINES + 100) {
                        break 2;
                    }
                }
                break; // first sheet
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function money(string $v): float
    {
        $v = preg_replace('/\b(cr|dr|inr|rs)\b\.?/i', '', $v);
        $neg = str_contains($v, '(') && str_contains($v, ')');
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $v);
        if (preg_match('/^[0-9.]+-$/', $clean)) {
            $clean = '-' . rtrim($clean, '-'); // "1,500.00-"
        }

        return is_numeric($clean) ? ($neg ? -1 : 1) * (float) $clean : 0.0;
    }

    private function date(string $v): ?string
    {
        $v = trim(preg_replace('/\s+/', ' ', $v));
        if ($v === '' || str_contains($v, "\0") || ! preg_match('/\d/', $v)) {
            return null;
        }
        // "05-OCT-2026", "5/10/26", "05 Oct 2026 10:15": day first, as Indian
        // banks write it. A format counts only if it reads the whole value
        // without warnings (31/02 does not roll over into March).
        $v = preg_replace_callback('/[A-Za-z]{3,}/', fn ($m) => ucfirst(strtolower($m[0])), $v);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'd-m-y', 'd.m.y', 'd-M-Y', 'd M Y', 'd-M-y', 'd M y', 'd/M/Y', 'd/M/y', 'M d, Y', 'd F Y',
            'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'd M Y H:i', 'd-M-Y H:i:s',
            'd M Y H:i:s', 'd-M-Y H:i', 'd/m/y H:i', 'd/m/y H:i:s', 'd-m-y H:i', 'd-m-y H:i:s', 'd/m/Y h:i A', 'd/m/Y h:i:s A', 'd-m-Y h:i A', 'd-m-Y h:i:s A', 'd M Y h:i A', 'd-M-Y h:i:s A', 'M d Y', 'd M, Y', 'dMY', 'dMy', 'Y/m/d', 'd/M/y H:i', 'd/M/Y H:i'] as $f) {
            $d = \DateTime::createFromFormat('!' . $f, $v);
            $errors = \DateTime::getLastErrors();
            if ($d && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                $year = (int) $d->format('Y');
                if ($year >= 2000 && $year <= 2100) {
                    return Carbon::instance($d)->toDateString();
                }
                // "26" read as year 0026 by a four-digit format: try the next one.
            }
        }

        return null;
    }
}
