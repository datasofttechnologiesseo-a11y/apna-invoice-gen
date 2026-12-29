<?php

namespace App\Services\Statements;

/**
 * Finds the transactions table among words that only have a place on a page
 * (a PDF, or a text file laid out with spaces) and gives it back as rows.
 *
 * Banks draw this table in many ways: headings over two or three lines,
 * narrations that wrap below or on both sides of the date, amounts lined up
 * to the right. Each amount is put under its heading and then checked with
 * the running balance, which settles whether money came in or went out.
 */
class PositionedTable
{
    private const MONEY = '/^[₹+\-(]*(?:rs\.?|inr)?[+\-]?(?:\d[\d,]*\.\d{1,2}|\d{1,3}(?:,\d{2,3})+)\)?-?\(?(?:cr|dr|c|d)?\.?\)?$/iu';

    private const DATE = '/(?<![\d\/.-])(\d{4}-\d{1,2}-\d{1,2}|\d{1,2}\s?[\/.\-]\s?(?:\d{1,2}|[A-Za-z]{3,9})\s?[\/.\-,]\s?(?:\d{4}|\d{2})|\d{1,2} [A-Za-z]{3,9},? (?:\d{4}|\d{2})|[A-Za-z]{3,9} \d{1,2}, ?\d{4})(?!\d)/';

    private const NOT_A_LINE = '/\b(opening|closing|available)\s+bal|\bb\/f\b|\bc\/f\b|brought\s+forward|carried\s+(forward|over)|^\W*(grand\s+|page\s+|sub\s*)?totals?\b|statement\s+summary|end\s+of\s+(the\s+)?statement/i';

    /** Lines whose amount does not agree with the running balance. */
    public int $doubtful = 0;

    /**
     * @param  array<int, array{page: int, x0: float, x1: float, y: float, size: float, text: string}>  $words
     * @param  callable(array<int, string>): ?array<string, int>  $headings  names the columns, or null when a row is not the headings
     * @return array<int, array<int, string>> a heading row and one row per transaction, or nothing
     */
    public function rows(array $words, callable $headings): array
    {
        $entries = [];
        $columns = null;
        foreach ($this->lines($words) as $lines) {
            [$start, $found] = $this->heading($lines, $headings);
            if ($found) {
                $columns = $found;
            }
            if ($columns) {
                array_push($entries, ...$this->page(array_slice($lines, $start), $columns, (bool) $found));
            }
        }
        if (! $entries) {
            return [];
        }
        $this->settle($entries);

        $rows = [['Date', 'Description', 'Reference', 'Debit', 'Credit', 'Balance']];
        foreach ($entries as $e) {
            if ($e['amount'] > 0) {
                $amount = number_format($e['amount'], 2, '.', '');
                $rows[] = [$e['date'], $e['description'], $e['reference'], $e['in'] ? '' : $amount, $e['in'] ? $amount : '',
                    $e['balance'] === null ? '' : number_format($e['balance'], 2, '.', '')];
            }
        }

        return count($rows) > 1 ? $rows : [];
    }

    /** Words gathered into lines, top to bottom, for each page. */
    private function lines(array $words): array
    {
        $pages = [];
        foreach ($words as $w) {
            $pages[$w['page']][] = $w;
        }
        ksort($pages);

        return array_values(array_map(function (array $all) {
            usort($all, fn ($a, $b) => $b['y'] <=> $a['y'] ?: $a['x0'] <=> $b['x0']);
            $lines = [];
            foreach ($all as $w) {
                $last = array_key_last($lines);
                if ($last !== null && $lines[$last]['y'] - $w['y'] <= 0.3 * min($w['size'], $lines[$last]['size'])) {
                    $lines[$last]['words'][] = $w;
                } else {
                    $lines[] = ['y' => $w['y'], 'size' => $w['size'], 'words' => [$w]];
                }
            }
            foreach ($lines as &$line) {
                usort($line['words'], fn ($a, $b) => $a['x0'] <=> $b['x0']);
                $joined = [];
                foreach ($line['words'] as $w) {
                    $k = array_key_last($joined);
                    if ($k !== null) {
                        $p = $joined[$k];
                        if ($p['text'] === $w['text'] && abs($p['x0'] - $w['x0']) < 0.15 * $w['size'] && mb_strlen($w['text']) > 1) {
                            continue; // printed twice to look bold
                        }
                        // Letters drawn one by one belong to one word.
                        if ($w['x0'] - $p['x1'] < 0.12 * $w['size'] && $w['x0'] - $p['x1'] > -0.5 * $w['size']) {
                            $joined[$k]['text'] .= $w['text'];
                            $joined[$k]['x1'] = max($p['x1'], $w['x1']);

                            continue;
                        }
                    }
                    $joined[] = $w;
                }
                $line['words'] = $joined;
            }

            return $lines;
        }, $pages));
    }

    /** Neighbouring words as one cell each. */
    private function cells(array $words, float $gap = 0.6): array
    {
        $cells = [];
        foreach ($words as $w) {
            $k = array_key_last($cells);
            if ($k !== null && $w['x0'] - $cells[$k]['x1'] <= $gap * $w['size']) {
                $cells[$k]['text'] .= ' ' . $w['text'];
                $cells[$k]['x1'] = max($cells[$k]['x1'], $w['x1']);
                $cells[$k]['words'][] = $w;
            } else {
                $cells[] = ['x0' => $w['x0'], 'x1' => $w['x1'], 'size' => $w['size'], 'text' => $w['text'], 'words' => [$w]];
            }
        }

        return $cells;
    }

    /**
     * The headings may stand on one line or be stacked over up to four.
     *
     * @return array{0: int, 1: ?array<int, array>} the first line below them, and the columns
     */
    private function heading(array $lines, callable $headings): array
    {
        $best = null;
        foreach ($lines as $i => $line) {
            foreach ([0.6, 0.4] as $gap) {
                $stack = [];
                for ($n = 0; $n < 4 && isset($lines[$i + $n]); $n++) {
                    $next = $lines[$i + $n];
                    $text = implode(' ', array_column($next['words'], 'text'));
                    if ($n > 0 && ($lines[$i + $n - 1]['y'] - $next['y'] > 2 * max($line['size'], $next['size']) || preg_match(self::DATE, $text) || $this->amounts($next['words']))) {
                        break;
                    }
                    foreach ($this->cells($next['words'], $gap) as $cell) {
                        $over = array_keys(array_filter($stack, fn ($s) => min($s['x1'], $cell['x1']) - max($s['x0'], $cell['x0']) > 0));
                        if (count($over) === 1) {
                            $s = &$stack[$over[0]];
                            $s['text'] .= ' ' . $cell['text'];
                            $s['x0'] = min($s['x0'], $cell['x0']);
                            $s['x1'] = max($s['x1'], $cell['x1']);
                            unset($s);
                        } elseif (! $over) {
                            $stack[] = $cell;
                        }
                    }
                    $cells = $stack;
                    usort($cells, fn ($a, $b) => $a['x0'] <=> $b['x0']);
                    $map = $headings(array_column($cells, 'text'));
                    if ($map && (! $best || count($map) > $best['count'])) {
                        $names = array_flip($map);
                        $best = ['count' => count($map), 'line' => $i, 'start' => $i + $n + 1,
                            'columns' => array_map(fn ($c, $k) => ['key' => $names[$k] ?? null, 'x0' => $c['x0'], 'x1' => $c['x1']], $cells, array_keys($cells))];
                    }
                }
            }
            if ($best && $i >= $best['line'] + 3) {
                break;
            }
        }

        return $best ? [$best['start'], $best['columns']] : [0, null];
    }

    /** @return array<int, array> the amounts on a line, "1,200.00 Cr" as one */
    private function amounts(array $words): array
    {
        $found = [];
        foreach ($words as $i => $w) {
            if (preg_match(self::MONEY, $w['text'])) {
                $next = $words[$i + 1] ?? null;
                if ($next && preg_match('/^\(?(cr|dr)\.?\)?$/i', $next['text']) && $next['x0'] - $w['x1'] < 0.8 * $w['size']) {
                    $w['mark'] = $next['text'];
                }
                $found[$i] = $w;
            }
        }

        return $found;
    }

    /** The transactions of one page. */
    private function page(array $lines, array $columns, bool $hasHeading): array
    {
        $keys = array_column($columns, 'key');
        $dateColumn = $columns[array_search('date', $keys, true)];
        $dated = [];
        foreach ($lines as $i => &$line) {
            $line['date'] = null;
            $size = $line['size'];
            $near = array_filter($line['words'], fn ($w) => $w['x1'] > $dateColumn['x0'] - 2.5 * $size && $w['x0'] < $dateColumn['x1'] + 2 * $size);
            if (! $near) {
                continue;
            }
            $below = $lines[$i + 1]['words'] ?? [];
            foreach ($this->cells($near) as $cell) {
                $text = $cell['text'];
                // "05 Oct" with the year on the next line, before "05 Oct 05"
                // of two dates side by side is taken for the year 2005.
                $year = array_filter($below, fn ($w) => preg_match('/^[\/.\-]?(20\d{2})$/', $w['text']) && abs($w['x0'] - $cell['x0']) < 1.5 * $size);
                if ($year && $lines[$i]['y'] - $lines[$i + 1]['y'] < 1.7 * $size
                    && preg_match('/^(\d{1,2}([\/.\- ])(?:\d{1,2}|[A-Za-z]{3,9}))[\/.\-]?(?=\s|$)/', $text, $m)) {
                    $line['date'] = $m[1] . $m[2] . preg_replace('/\D/', '', reset($year)['text']);
                    $from = 0;
                    $to = strlen($m[0]);
                    unset($lines[$i + 1]['words'][array_key_first($year)]);
                    $lines[$i + 1]['words'] = array_values($lines[$i + 1]['words']);
                } elseif (preg_match(self::DATE, $text, $m, PREG_OFFSET_CAPTURE)) {
                    $line['date'] = $m[1][0];
                    $from = $m[1][1];
                    $to = $from + strlen($m[1][0]);
                }
                if ($line['date'] !== null) {
                    $near = array_filter($near, fn ($w) => $w['x0'] >= $cell['x0'] && $w['x1'] <= $cell['x1']);
                    break;
                }
            }
            if ($line['date'] !== null) {
                // Those words are used up.
                $at = 0;
                foreach ($near as $k => $w) {
                    if ($at < $to && $at + strlen($w['text']) > $from) {
                        unset($line['words'][$k]);
                    }
                    $at += strlen($w['text']) + 1;
                }
                $line['words'] = array_values($line['words']);
                $dated[] = $i;
            }
        }
        unset($line);
        if (! $dated) {
            return [];
        }

        $place = $this->amountPlaces(array_map(fn ($i) => $lines[$i], $dated), $columns);
        $isText = fn (array $line) => ! $line['date'] && $line['words'] && ! $this->amounts($line['words'])
            && ! preg_match(self::NOT_A_LINE, $t = implode(' ', array_column($line['words'], 'text'))) && ! preg_match('/^\W*page\b.*\d/i', $t);

        $columns = $this->textPlaces($lines, $columns);

        // On the first line below the headings, does the narration start above the date?
        $above = $hasHeading && $dated[0] > 0 && count(array_filter(array_slice($lines, 0, $dated[0]), $isText)) > 0;

        $entries = [];
        foreach ($dated as $n => $i) {
            $lineNow = $lines[$i];
            $text = implode(' ', array_column($lineNow['words'], 'text'));
            $entry = ['date' => $lineNow['date'], 'parts' => [], 'debit' => 0.0, 'credit' => 0.0, 'amount' => 0.0, 'in' => true, 'sure' => false, 'balance' => null, 'reference' => '',
                'skip' => (bool) preg_match(self::NOT_A_LINE, $text) && count($this->amounts($lineNow['words'])) < 2];

            $first = $n > 0 ? $this->border($lines, $dated[$n - 1], $i) + 1 : ($above ? $this->reach($lines, $i, -1, $isText) : $i);
            $next = $dated[$n + 1] ?? null;
            $last = $next === null ? $this->reach($lines, $i, 1, $isText) : $this->border($lines, $i, $next);
            for ($k = $first; $k <= $last; $k++) {
                if ($k !== $i && ! $isText($lines[$k])) {
                    if ($k > $i && preg_match(self::NOT_A_LINE, implode(' ', array_column($lines[$k]['words'], 'text')))) {
                        break;
                    }
                    if ($entry['balance'] !== null || $entry['debit'] || $entry['credit'] || $entry['amount']) {
                        continue;
                    }
                }
                $this->read($lines[$k], $columns, $place, $entry);
            }
            $entry['description'] = trim(implode(' ', $entry['parts']));
            if ($entry['skip']) {
                $entry['amount'] = $entry['debit'] = $entry['credit'] = 0.0;
            } elseif ($entry['debit'] > 0 || $entry['credit'] > 0) {
                $entry['in'] = $entry['credit'] > 0;
                $entry['amount'] = $entry['in'] ? $entry['credit'] : $entry['debit'];
            }
            $entries[] = $entry;
        }

        return $entries;
    }

    /** How far narration runs above the first or below the last date on a page. */
    private function reach(array $lines, int $i, int $step, callable $isText): int
    {
        while (isset($lines[$i + $step]) && $isText($lines[$i + $step]) && abs($lines[$i]['y'] - $lines[$i + $step]['y']) <= 1.7 * $lines[$i]['size']) {
            $i += $step;
        }

        return $i;
    }

    /** Between two dates, the last line that belongs to the upper one: the widest gap parts them, the lowest of equal ones. */
    private function border(array $lines, int $a, int $b): int
    {
        $wide = -1.0;
        $at = $a;
        for ($k = $a; $k < $b; $k++) {
            $gap = $lines[$k]['y'] - $lines[$k + 1]['y'];
            if ($gap > $wide - 0.05 * $lines[$k]['size']) {
                $wide = max($wide, $gap);
                $at = $k;
            }
        }

        return $at;
    }

    /**
     * Where each amount column really is. A right-aligned column of figures
     * ends at one place; when there are as many such places as headings, they
     * go together in order. Otherwise a figure goes to the heading it is under.
     */
    private function amountPlaces(array $lines, array $columns): array
    {
        $money = array_values(array_filter($columns, fn ($c) => in_array($c['key'], ['debit', 'credit', 'amount', 'balance'], true)));
        $all = [];
        foreach ($lines as $line) {
            array_push($all, ...array_values($this->amounts($line['words'])));
        }
        $under = fn (array $w) => array_values(array_filter($money, fn ($c) => min($c['x1'], $w['x1']) - max($c['x0'], $w['x0']) > 0));

        foreach (['x1', 'x0'] as $edge) {
            $sorted = $all;
            usort($sorted, fn ($a, $b) => $a[$edge] <=> $b[$edge]);
            $groups = [];
            foreach ($sorted as $w) {
                $k = array_key_last($groups);
                if ($k !== null && $w[$edge] - $groups[$k]['at'] <= 0.35 * $w['size']) {
                    $groups[$k]['words'][] = $w;
                } else {
                    $groups[] = ['at' => $w[$edge], 'words' => [$w]];
                }
            }
            if (count($groups) !== count($money)) {
                continue;
            }
            $agree = true;
            foreach ($groups as $k => $g) {
                foreach ($g['words'] as $w) {
                    $heads = $under($w);
                    if (count($heads) === 1 && $heads[0]['key'] !== $money[$k]['key'] && $heads[0]['key'] !== null) {
                        $agree = false;
                    }
                }
            }
            if ($agree) {
                return array_map(fn ($g, $c) => ['key' => $c['key'], 'x0' => min(array_column($g['words'], 'x0')), 'x1' => max(array_column($g['words'], 'x1')), 'size' => 0], $groups, $money);
            }
        }

        $places = [];
        foreach ($money as $c) {
            $x0 = $c['x0'];
            $x1 = $c['x1'];
            foreach ($all as $w) {
                $heads = $under($w);
                if (count($heads) === 1 && $heads[0] === $c) {
                    $x0 = min($x0, $w['x0']);
                    $x1 = max($x1, $w['x1']);
                }
            }
            $places[] = ['key' => $c['key'], 'x0' => $x0, 'x1' => $x1];
        }

        return $places;
    }

    /** Widens each text heading to where the words below it start and end, as headings are often centred. */
    private function textPlaces(array $lines, array $columns): array
    {
        $isText = fn (array $c) => ! in_array($c['key'], ['debit', 'credit', 'amount', 'balance', 'type'], true);
        $wide = $columns;
        foreach ($lines as $line) {
            $amounts = $this->amounts($line['words']);
            foreach ($this->cells(array_values(array_diff_key($line['words'], $amounts))) as $cell) {
                $over = array_keys(array_filter($columns, fn ($c) => min($c['x1'], $cell['x1']) - max($c['x0'], $cell['x0']) > 0));
                if (count($over) === 1 && $isText($columns[$k = $over[0]])) {
                    $wide[$k]['x0'] = max(min($wide[$k]['x0'], $cell['x0']), $columns[$k - 1]['x1'] ?? -INF);
                    $wide[$k]['x1'] = min(max($wide[$k]['x1'], $cell['x1']), $columns[$k + 1]['x0'] ?? INF);
                }
            }
        }

        return $wide;
    }

    /** The amount column a figure stands in, or null for a figure inside the narration. */
    private function placeOf(array $w, array $places, array $columns): ?string
    {
        $score = fn (array $c) => min($c['x1'], $w['x1']) - max($c['x0'], $w['x0']);
        $best = null;
        foreach ($places as $c) {
            if (! $best || $score($c) > $score($best)) {
                $best = $c;
            }
        }
        if ($best && $score($best) <= 0) {
            foreach ($columns as $c) {
                if (! in_array($c['key'], ['debit', 'credit', 'amount', 'balance'], true) && $score($c) > $score($best)) {
                    return null;
                }
            }
        }

        return $best['key'] ?? null;
    }

    /** Puts one line's words into the transaction. */
    private function read(array $line, array $columns, array $places, array &$entry): void
    {
        foreach ($this->amounts($line['words']) as $w) {
            $key = $this->placeOf($w, $places, $columns);
            if ($key === null) {
                continue;
            }
            $raw = $w['text'] . ' ' . ($w['mark'] ?? '');
            $value = (float) preg_replace('/[^\d.]/', '', preg_replace('/(rs|inr)\.?/i', '', rtrim($w['text'], '.')));
            $mark = preg_match('/(cr|dr|c|d)\W*$/i', trim($raw), $m) ? strtoupper($m[1][0]) : '';
            $minus = (bool) preg_match('/^[₹(]*-|^\(\d|-$/u', $w['text']) && $mark === '';
            if ($key === 'balance') {
                $entry['balance'] ??= $mark === 'D' || $minus ? -$value : $value;
            } elseif ($key === 'amount') {
                if (! $entry['amount']) {
                    $entry['amount'] = $value;
                    if ($mark !== '' || $minus) {
                        $entry['in'] = $mark === 'C';
                        $entry['sure'] = true;
                    }
                }
            } elseif ($entry[$key] == 0) {
                $entry[$key] = $value;
            }
        }
        $texts = $this->texts($line, $columns, $places);
        if ($texts['type'] !== '' && ! $entry['sure']) {
            $entry['in'] = strtoupper($texts['type'][0]) === 'C';
            $entry['sure'] = true;
        }
        if ($texts['description'] !== '') {
            $entry['parts'][] = $texts['description'];
        }
        if (preg_match('/[A-Za-z0-9]/', $texts['reference']) && $entry['reference'] === '') {
            $entry['reference'] = $texts['reference'];
        }
    }

    /** @return array{description: string, reference: string, type: string} */
    private function texts(array $line, array $columns, array $places): array
    {
        $out = ['description' => '', 'reference' => '', 'type' => ''];
        $amounts = $this->amounts($line['words']);
        $words = [];
        foreach ($line['words'] as $i => $w) {
            if (isset($amounts[$i]) && $this->placeOf($w, $places, $columns) !== null) {
                continue;
            }
            if (preg_match('/^\(?(cr|dr|c|d|credit|debit)\.?\)?$/i', $w['text'], $m)) {
                foreach ($columns as $c) {
                    if ($c['key'] === 'type' && $w['x1'] > $c['x0'] - $w['size'] && $w['x0'] < $c['x1'] + $w['size']) {
                        $out['type'] = $m[1];

                        continue 2;
                    }
                }
                if (isset($amounts[$i - 1])) {
                    continue; // "1,200.00 Cr"
                }
            }
            $words[] = $w;
        }
        $texts = array_values(array_filter($columns, fn ($c) => ! in_array($c['key'], ['debit', 'credit', 'amount', 'balance', 'type', 'date'], true)));
        if (! $texts) {
            return $out;
        }
        foreach ($this->cells($words) as $cell) {
            $score = fn (array $c, array $w) => min($c['x1'], $w['x1']) - max($c['x0'], $w['x0']);
            $over = array_filter($texts, fn ($c) => $score($c, $cell) > 0);
            $pieces = count($over) > 1 ? $cell['words'] : [$cell];
            foreach ($pieces as $piece) {
                $best = null;
                if (count($pieces) > 1) {
                    foreach ($texts as $c) {
                        $best = $c['x0'] - 0.3 * $piece['size'] <= $piece['x0'] || $best === null ? $c : $best;
                    }
                } else {
                    foreach ($texts as $c) {
                        $best = $best === null || $score($c, $piece) > $score($best, $piece) ? $c : $best;
                    }
                }
                if ($best['key'] !== null) {
                    $out[$best['key']] = trim($out[$best['key']] . ' ' . $piece['text']);
                }
            }
        }

        return $out;
    }

    /** Uses the running balance to settle money in or out, whichever way the dates run. */
    private function settle(array &$entries): void
    {
        $with = array_keys(array_filter($entries, fn ($e) => $e['balance'] !== null));
        $change = function (int $k, bool $newestFirst) use ($with, $entries): ?float {
            $other = $with[$k + ($newestFirst ? 1 : -1)] ?? null;

            return $other === null ? null : round($entries[$with[$k]]['balance'] - $entries[$other]['balance'], 2);
        };
        $fits = [];
        foreach ([false, true] as $newestFirst) {
            $fits[(int) $newestFirst] = 0;
            foreach ($with as $k => $i) {
                $c = $change($k, $newestFirst);
                $fits[(int) $newestFirst] += $c !== null && $entries[$i]['amount'] > 0 && abs(abs($c) - $entries[$i]['amount']) < 0.011 ? 1 : 0;
            }
        }
        $newestFirst = $fits[1] > $fits[0];
        if (max($fits) === 0) {
            return;
        }
        // An overdraft may be printed as a plain figure, which turns the sign round.
        $same = $turned = 0;
        $changes = [];
        foreach ($with as $k => $i) {
            $c = $change($k, $newestFirst);
            if ($c === null || $entries[$i]['amount'] <= 0) {
                continue;
            }
            $changes[$i] = $c;
            if (abs(abs($c) - $entries[$i]['amount']) < 0.011) {
                ($c > 0) === $entries[$i]['in'] ? $same++ : $turned++;
            }
        }
        foreach ($changes as $i => $c) {
            if (abs(abs($c) - $entries[$i]['amount']) >= 0.011) {
                $this->doubtful++;
            } elseif ($same >= $turned) {
                $entries[$i]['in'] = $c > 0;
            }
        }
    }
}
