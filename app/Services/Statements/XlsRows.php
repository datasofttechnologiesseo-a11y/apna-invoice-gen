<?php

namespace App\Services\Statements;

/**
 * Reads the sheets of an old Excel (.xls, Excel 95 to 2003) workbook into rows
 * of strings. Many Indian banks still give the statement in this format.
 * Values only: no formulas are run, nothing in the file is executed.
 */
class XlsRows
{
    private const MAX_COLUMNS = 256;

    private bool $wide = true;      // Excel 97 and later store text as Unicode

    private string $codepage = 'CP1252';

    private int $epoch = 25569;     // days from the sheet's day 0 to 1 Jan 1970

    /** @var array<int, string> */
    private array $strings = [];

    /** @var array<int, string> */
    private array $formats = [];

    /** @var array<int, int> */
    private array $styles = [];

    /** @return array<int, array<int, array<int, string>>> sheets, in order */
    public static function read(string $bytes, int $maxRows): array
    {
        return (new self())->sheets($bytes, $maxRows);
    }

    private function sheets(string $bytes, int $maxRows): array
    {
        $streams = $this->streams($bytes);
        if (isset($streams['encryptedpackage'])) {
            throw new \InvalidArgumentException('This Excel file has a password. Open it in Excel, remove the password and upload it again, or upload the PDF statement.');
        }
        $book = $streams['workbook'] ?? $streams['book'] ?? null;
        if ($book === null) {
            throw new \InvalidArgumentException('This is not an Excel statement. Download it again from net banking as Excel, CSV or PDF.');
        }

        $offsets = [];
        $pos = 0;
        while ($record = $this->record($book, $pos)) {
            [$type, $data, $pos] = $record;
            switch ($type) {
                case 0x0809: // start of the workbook
                    $this->wide = $this->u16($data, 0) >= 0x0600;
                    break;
                case 0x002F:
                    throw new \InvalidArgumentException('This Excel file has a password. Open it in Excel, remove the password and upload it again, or upload the PDF statement.');
                case 0x0042:
                    $page = $this->u16($data, 0);
                    $this->codepage = $page >= 1250 && $page <= 1258 ? 'CP' . $page : 'CP1252';
                    break;
                case 0x0022:
                    $this->epoch = $this->u16($data, 0) === 1 ? 24107 : 25569;
                    break;
                case 0x041E:
                    $this->formats[$this->u16($data, 0)] = $this->wide ? $this->text($data, 2, 2) : substr($data, 3);
                    break;
                case 0x00E0:
                    $this->styles[] = $this->u16($data, 2);
                    break;
                case 0x0085:
                    if (strlen($data) >= 6 && ord($data[5]) === 0) {
                        $offsets[] = $this->u32($data, 0);
                    }
                    break;
                case 0x00FC:
                    $pos = $this->sharedStrings($book, $data, $pos);
                    break;
                case 0x000A:
                    break 2;
            }
        }

        return array_map(fn (int $at) => $this->sheet($book, $at, $maxRows), array_slice($offsets, 0, 10));
    }

    private function sheet(string $book, int $pos, int $maxRows): array
    {
        $rows = [];
        $waiting = null; // a formula whose text answer is in the next record
        $depth = 0;
        while ($record = $this->record($book, $pos)) {
            [$type, $data, $pos] = $record;
            if ($type === 0x0809) {
                $depth++;
            } elseif ($type === 0x000A) {
                if (--$depth <= 0) {
                    break;
                }
            }
            if ($depth > 1) {
                continue; // a chart inside the sheet
            }
            if ($type === 0x0207 && $waiting) {
                $rows[$waiting[0]][$waiting[1]] = $this->wide ? $this->text($data, 0, 2) : $this->plain(substr($data, 2, $this->u16($data, 0)));
                $waiting = null;

                continue;
            }
            if (! in_array($type, [0x00FD, 0x0204, 0x00D6, 0x0203, 0x027E, 0x00BD, 0x0006], true) || strlen($data) < 10) {
                continue;
            }
            $row = $this->u16($data, 0);
            $col = $this->u16($data, 2);
            if ($row >= $maxRows || $col >= self::MAX_COLUMNS) {
                continue;
            }
            $style = $this->u16($data, 4);
            switch ($type) {
                case 0x00FD:
                    $rows[$row][$col] = $this->strings[$this->u32($data, 6)] ?? '';
                    break;
                case 0x0204:
                case 0x00D6:
                    $rows[$row][$col] = $this->wide ? $this->text($data, 6, 2) : $this->plain(substr($data, 8, $this->u16($data, 6)));
                    break;
                case 0x0203:
                    $rows[$row][$col] = strlen($data) >= 14 ? $this->number(unpack('e', $data, 6)[1], $style) : '';
                    break;
                case 0x027E:
                    $rows[$row][$col] = $this->number($this->packed($this->u32($data, 6)), $style);
                    break;
                case 0x00BD:
                    for ($at = 4, $c = $col; $at + 8 <= strlen($data) && $c < self::MAX_COLUMNS; $at += 6, $c++) {
                        $rows[$row][$c] = $this->number($this->packed($this->u32($data, $at + 2)), $this->u16($data, $at));
                    }
                    break;
                case 0x0006:
                    if (strlen($data) < 14) {
                        break;
                    }
                    if ($this->u16($data, 12) === 0xFFFF) {
                        $waiting = ord($data[6]) === 0 ? [$row, $col] : null;
                    } else {
                        $rows[$row][$col] = $this->number(unpack('e', $data, 6)[1], $style);
                    }
                    break;
            }
        }
        ksort($rows);

        return array_map(function (array $cells) {
            ksort($cells);

            return array_map(fn ($c) => trim((string) $c), $cells);
        }, array_values($rows));
    }

    /** The table of texts, which may run on through "continue" records. Returns the next position. */
    private function sharedStrings(string $book, string $data, int $pos): int
    {
        $parts = [$data];
        while (($next = $this->record($book, $pos)) && $next[0] === 0x003C) {
            $parts[] = $next[1];
            $pos = $next[2];
        }
        $part = 0;
        $at = 8;
        $left = function () use (&$parts, &$part, &$at): int {
            while (isset($parts[$part]) && $at >= strlen($parts[$part])) {
                $part++;
                $at = 0;
            }

            return isset($parts[$part]) ? strlen($parts[$part]) - $at : 0;
        };
        $take = function (int $n) use (&$parts, &$part, &$at, $left): string {
            $out = '';
            while ($n > 0 && ($have = $left()) > 0) {
                $bit = substr($parts[$part], $at, min($n, $have));
                $at += strlen($bit);
                $n -= strlen($bit);
                $out .= $bit;
            }

            return $out;
        };

        $count = $this->u32($data, 4);
        for ($i = 0; $i < $count && $left() > 0; $i++) {
            $chars = $this->u16($take(2), 0);
            $flags = ord($take(1) ?: "\0");
            $runs = $flags & 8 ? $this->u16($take(2), 0) : 0;
            $extra = $flags & 4 ? $this->u32($take(4), 0) : 0;
            $double = (bool) ($flags & 1);
            $text = '';
            while ($chars > 0) {
                $before = $part;
                if ($left() === 0) {
                    break;
                }
                if ($part !== $before) {
                    // Text carried over into the next record says again how it is stored.
                    $double = (bool) (ord($take(1) ?: "\0") & 1);
                }
                $n = min($chars, max(1, intdiv(strlen($parts[$part]) - $at, $double ? 2 : 1)));
                $bit = $take($double ? $n * 2 : $n);
                $text .= mb_convert_encoding($bit, 'UTF-8', $double ? 'UTF-16LE' : 'ISO-8859-1');
                $chars -= $n;
            }
            $take($runs * 4 + $extra);
            $this->strings[] = $text;
        }

        return $pos;
    }

    private function number(float $v, int $style): string
    {
        $format = $this->styles[$style] ?? 0;
        $isDate = ($format >= 14 && $format <= 22) || ($format >= 27 && $format <= 36) || ($format >= 50 && $format <= 58)
            || preg_match('/[dy]/i', preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $this->formats[$format] ?? ''));
        if ($isDate && $v >= 1 && $v < 200000) {
            return gmdate('Y-m-d', (int) round((floor($v) - $this->epoch) * 86400));
        }

        return floor($v) === $v && abs($v) < 1e15 ? number_format($v, 0, '.', '') : (string) round($v, 10);
    }

    /** A number squeezed into four bytes. */
    private function packed(int $rk): float
    {
        if ($rk & 2) {
            $v = $rk >> 2;
            $v = (float) ($v >= 0x20000000 ? $v - 0x40000000 : $v);
        } else {
            $v = unpack('e', "\0\0\0\0" . pack('V', $rk & 0xFFFFFFFC))[1];
        }

        return $rk & 1 ? $v / 100 : $v;
    }

    private function text(string $data, int $at, int $lengthBytes): string
    {
        $chars = $lengthBytes === 2 ? $this->u16($data, $at) : ord($data[$at] ?? "\0");
        $at += $lengthBytes;
        $flags = ord($data[$at++] ?? "\0");
        $at += ($flags & 8 ? 2 : 0) + ($flags & 4 ? 4 : 0);

        return $flags & 1
            ? mb_convert_encoding(substr($data, $at, $chars * 2), 'UTF-8', 'UTF-16LE')
            : mb_convert_encoding(substr($data, $at, $chars), 'UTF-8', 'ISO-8859-1');
    }

    private function plain(string $v): string
    {
        return (string) @iconv($this->codepage, 'UTF-8//IGNORE', $v);
    }

    /** @return array{0: int, 1: string, 2: int}|null type, data and where the next one starts */
    private function record(string $book, int $pos): ?array
    {
        if ($pos < 0 || $pos + 4 > strlen($book)) {
            return null;
        }
        $size = $this->u16($book, $pos + 2);

        return [$this->u16($book, $pos), substr($book, $pos + 4, $size), $pos + 4 + $size];
    }

    /** The named files inside the .xls container. @return array<string, string> */
    private function streams(string $b): array
    {
        $size = 1 << min(12, max(7, $this->u16($b, 30)));
        $sector = fn (int $n) => substr($b, ($n + 1) * $size, $size);
        $most = intdiv(strlen($b), $size) + 1;

        $list = array_values(unpack('V*', substr($b, 76, 436)) ?: []);
        for ($next = $this->u32($b, 68), $i = 0; $next < 0xFFFFFFF0 && $i < $most; $i++) {
            $more = array_values(unpack('V*', $sector($next)) ?: []);
            $next = $more ? array_pop($more) : 0xFFFFFFFE;
            array_push($list, ...$more);
        }
        $fat = '';
        foreach ($list as $n) {
            if ($n < $most) {
                $fat .= $sector($n);
            }
        }
        $chain = function (int $n, string $table, callable $piece, int $limit): string {
            $out = '';
            for ($i = 0; $n < 0xFFFFFFF0 && $i < $limit; $i++) {
                $out .= $piece($n);
                $n = $n * 4 + 4 <= strlen($table) ? $this->u32($table, $n * 4) : 0xFFFFFFFE;
            }

            return $out;
        };

        $directory = $chain($this->u32($b, 48), $fat, $sector, $most);
        $small = $chain($this->u32($b, 60), $fat, $sector, $most);
        $cutoff = $this->u32($b, 56);
        $streams = [];
        $mini = '';
        foreach (str_split($directory, 128) as $i => $entry) {
            if (strlen($entry) < 128) {
                break;
            }
            $name = strtolower(mb_convert_encoding(substr($entry, 0, max(0, min(64, $this->u16($entry, 64)) - 2)), 'UTF-8', 'UTF-16LE'));
            $start = $this->u32($entry, 116);
            $length = $this->u32($entry, 120);
            $type = ord($entry[66]);
            if ($type === 5) {
                $mini = $chain($start, $fat, $sector, $most);
            } elseif ($type === 2 && in_array($name, ['workbook', 'book', 'encryptedpackage'], true)) {
                $streams[$name] = substr($length >= $cutoff
                    ? $chain($start, $fat, $sector, $most)
                    : $chain($start, $small, fn (int $n) => substr($mini, $n * 64, 64), intdiv(strlen($mini), 64) + 1), 0, $length);
            }
        }

        return $streams;
    }

    private function u16(string $s, int $at): int
    {
        return $at + 2 <= strlen($s) ? unpack('v', $s, $at)[1] : 0;
    }

    private function u32(string $s, int $at): int
    {
        return $at + 4 <= strlen($s) ? unpack('V', $s, $at)[1] : 0;
    }
}
