<?php

namespace App\Services\Statements;

/**
 * Reads the words of a PDF with their place on the page, in plain PHP so
 * nothing has to be installed on the server. Opens files protected with a
 * password when it is given. A scanned page is a picture and has no words.
 *
 * Words: ['page', 'x0', 'x1', 'y' (up the page), 'size', 'text'].
 */
class PdfText
{
    private const MAX_PAGES = 300;

    private const MAX_UNPACKED = 40 * 1024 * 1024;

    /** @var array<int, mixed> */
    private array $objects = [];

    /** @var array<int, array<string, mixed>> */
    private array $trailers = [];

    private ?string $key = null;

    private bool $aes = false;

    private int $version = 0;

    private int $unpacked = 0;

    /** @var array<int, array> */
    private array $words = [];

    /** @var array<string, array> */
    private array $fonts = [];

    private int $page = 0;

    /** @var array<int, array> words of the page being read, by the way they run */
    private array $sides = [];

    private int $count = 0;

    // Reading position of the piece being parsed.
    private string $s = '';

    private int $p = 0;

    /** @return array<int, array{page: int, x0: float, x1: float, y: float, size: float, text: string}> */
    public static function words(string $bytes, string $password = ''): array
    {
        return (new self())->run($bytes, $password);
    }

    private function run(string $bytes, string $password): array
    {
        $this->load($bytes);
        $encrypt = null;
        $id = '';
        foreach ($this->trailers as $t) {
            $encrypt ??= $t['Encrypt'] ?? null;
            $ids = $this->get($t['ID'] ?? null);
            $id = $id !== '' ? $id : (is_array($ids) && ($ids[0] ?? null) instanceof PdfString ? $ids[0]->v : '');
        }
        if ($encrypt !== null) {
            $this->unlock((array) $this->get($encrypt), $id, $password);
        }
        $this->packedObjects();

        $pages = $this->pages();
        if (! $pages) {
            throw new \InvalidArgumentException('This PDF is damaged and could not be opened. Download it again from net banking and upload that.');
        }
        foreach ($pages as $i => [$page, $resources]) {
            $this->page = $i;
            $this->sides = [];
            $content = '';
            $parts = $page['Contents'] ?? null;
            $parts = $this->get($parts) instanceof PdfStream ? [$parts] : (array) $this->get($parts);
            foreach ($parts as $part) {
                $content .= $this->data($this->get($part)) . "\n";
            }
            $this->draw($content, (array) $this->get($resources), [1, 0, 0, 1, 0, 0], 0);
            // The way most of the page is written; the rest is print up the margin.
            usort($this->sides, fn ($a, $b) => count($b) <=> count($a));
            array_push($this->words, ...($this->sides[0] ?? []));
        }

        return $this->words;
    }

    // ---- The file: objects, streams, pages ------------------------------

    private function load(string $bytes): void
    {
        $this->s = $bytes;
        $at = 0;
        while (preg_match('/(?<![0-9])(\d{1,8})\s+(\d{1,5})\s+obj\b|\btrailer\b/', $bytes, $m, PREG_OFFSET_CAPTURE, $at)) {
            $this->p = $m[0][1] + strlen($m[0][0]);
            $value = $this->value();
            if (! isset($m[1])) {
                if (is_array($value)) {
                    $this->trailers[] = $value;
                }
                $at = max($this->p, $m[0][1] + 7);

                continue;
            }
            $number = (int) $m[1][0];
            if (is_array($value) && preg_match('/\G\s*stream\r?\n?/', $bytes, $s, 0, $this->p)) {
                $from = $this->p + strlen($s[0]);
                $length = is_int($value['Length'] ?? null) ? $value['Length'] : -1;
                if ($length < 0 || ! preg_match('/\G\s*endstream/', $bytes, $x, 0, min(strlen($bytes), $from + $length))) {
                    $end = strpos($bytes, 'endstream', $from);
                    $length = ($end === false ? strlen($bytes) : $end) - $from;
                }
                $value = new PdfStream($value, substr($bytes, $from, $length), $number, (int) $m[2][0]);
                $this->p = $from + $length;
                if ($this->name($value->dict['Type'] ?? null) === 'XRef') {
                    $this->trailers[] = $value->dict;
                }
            }
            $this->objects[$number] = $value; // the last one in the file is the current one
            $at = max($this->p, $m[0][1] + strlen($m[0][0]));
        }
    }

    /** Objects kept together inside compressed streams. */
    private function packedObjects(): void
    {
        foreach ($this->objects as $o) {
            if (! $o instanceof PdfStream || $this->name($o->dict['Type'] ?? null) !== 'ObjStm') {
                continue;
            }
            $data = $this->data($o);
            $first = (int) $this->get($o->dict['First'] ?? 0);
            $heads = preg_split('/\s+/', trim(substr($data, 0, $first)), -1, PREG_SPLIT_NO_EMPTY);
            for ($i = 0; $i + 1 < count($heads); $i += 2) {
                if (! array_key_exists((int) $heads[$i], $this->objects)) {
                    $this->s = $data;
                    $this->p = $first + (int) $heads[$i + 1];
                    $this->objects[(int) $heads[$i]] = $this->value();
                }
            }
        }
    }

    /** @return array<int, array{0: array, 1: mixed}> */
    private function pages(): array
    {
        $found = [];
        $seen = [];
        $walk = function ($ref, $resources, int $depth) use (&$walk, &$found, &$seen) {
            if ($ref instanceof PdfRef) {
                if (isset($seen[$ref->n])) {
                    return;
                }
                $seen[$ref->n] = true;
            }
            $node = $this->get($ref);
            if (! is_array($node) || $depth > 40 || count($found) >= self::MAX_PAGES) {
                return;
            }
            $resources = $node['Resources'] ?? $resources;
            if (isset($node['Kids'])) {
                foreach ((array) $this->get($node['Kids']) as $kid) {
                    $walk($kid, $resources, $depth + 1);
                }
            } else {
                $found[] = [$node, $resources];
            }
        };
        foreach (array_reverse($this->trailers) as $t) {
            $root = $this->get($t['Root'] ?? null);
            if (is_array($root) && isset($root['Pages'])) {
                $walk($root['Pages'], null, 0);
                if ($found) {
                    return $found;
                }
            }
        }
        foreach ($this->objects as $o) {
            if (is_array($o) && $this->name($o['Type'] ?? null) === 'Page') {
                $walk($o, null, 0);
            }
        }

        return $found;
    }

    private function get(mixed $v): mixed
    {
        for ($i = 0; $v instanceof PdfRef && $i < 20; $i++) {
            $v = $this->objects[$v->n] ?? null;
        }

        return $v instanceof PdfRef ? null : $v;
    }

    private function name(mixed $v): string
    {
        $v = $this->get($v);

        return $v instanceof PdfName ? $v->v : '';
    }

    private function data(mixed $o): string
    {
        if (! $o instanceof PdfStream) {
            return '';
        }
        $data = $this->key !== null && $this->name($o->dict['Type'] ?? null) !== 'XRef' ? $this->decrypt($o->raw, $o->n, $o->g) : $o->raw;
        $filters = $this->get($o->dict['Filter'] ?? null);
        $filters = $filters instanceof PdfName ? [$filters] : (array) $filters;
        $params = $this->get($o->dict['DecodeParms'] ?? null);
        $params = is_array($params) && array_is_list($params) ? $params : [$params];
        foreach ($filters as $i => $f) {
            $data = match ($this->name($f)) {
                'FlateDecode', 'Fl' => $this->predict($this->inflate($data), (array) $this->get($params[$i] ?? null)),
                'ASCIIHexDecode', 'AHx' => (string) @hex2bin(substr($h = preg_replace('/[^0-9A-Fa-f]/', '', strstr($data . '>', '>', true)), 0, strlen($h) & ~1)),
                'ASCII85Decode', 'A85' => $this->ascii85($data),
                'LZWDecode', 'LZW' => $this->predict($this->lzw($data, (array) $this->get($params[$i] ?? null)), (array) $this->get($params[$i] ?? null)),
                'Crypt' => $data,
                default => '',
            };
            $this->unpacked += strlen($data);
            if ($this->unpacked > self::MAX_UNPACKED) {
                throw new \InvalidArgumentException('This PDF is too large once opened. Download the statement for fewer months and upload that.');
            }
        }

        return $data;
    }

    private function inflate(string $data): string
    {
        $left = max(1, self::MAX_UNPACKED - $this->unpacked + 1);
        $out = @gzuncompress($data, $left);
        if ($out === false) {
            // A cut or slightly damaged stream: keep what can be read.
            $z = inflate_init(ZLIB_ENCODING_DEFLATE);
            $out = '';
            foreach (str_split($data, 1024) as $bit) {
                $more = @inflate_add($z, $bit);
                if ($more === false || strlen($out) > $left) {
                    break;
                }
                $out .= $more;
            }
        }

        return $out;
    }

    private function predict(string $data, array $params): string
    {
        if ((int) $this->get($params['Predictor'] ?? 1) < 10) {
            return $data;
        }
        $pixel = max(1, intdiv((int) $this->get($params['Colors'] ?? 1) * (int) $this->get($params['BitsPerComponent'] ?? 8) + 7, 8));
        $width = max(1, (int) $this->get($params['Columns'] ?? 1) * $pixel);
        $before = array_fill(0, $width, 0);
        $out = '';
        foreach (str_split($data, $width + 1) as $line) {
            $kind = ord($line[0]);
            $now = array_pad(array_values(unpack('C*', substr($line, 1)) ?: []), $width, 0);
            for ($i = 0; $i < $width; $i++) {
                $a = $i >= $pixel ? $now[$i - $pixel] : 0;
                $b = $before[$i];
                $c = $i >= $pixel ? $before[$i - $pixel] : 0;
                $q = $a + $b - $c;
                $now[$i] = ($now[$i] + match ($kind) {
                    1 => $a, 2 => $b, 3 => intdiv($a + $b, 2),
                    4 => abs($q - $a) <= abs($q - $b) && abs($q - $a) <= abs($q - $c) ? $a : (abs($q - $b) <= abs($q - $c) ? $b : $c),
                    default => 0,
                }) & 255;
            }
            $out .= pack('C*', ...$now);
            $before = $now;
        }

        return $out;
    }

    private function ascii85(string $data): string
    {
        $data = str_replace('z', '!!!!!', preg_replace('/\s+|^<~/', '', strstr($data . '~>', '~>', true)));
        $out = '';
        foreach (str_split($data, 5) as $five) {
            $n = strlen($five);
            $v = 0;
            foreach (str_split(str_pad($five, 5, 'u')) as $c) {
                $v = $v * 85 + ord($c) - 33;
            }
            $out .= substr(pack('N', $v & 0xFFFFFFFF), 0, $n - 1);
        }

        return $out;
    }

    private function lzw(string $data, array $params): string
    {
        $early = (int) $this->get($params['EarlyChange'] ?? 1);
        $table = [];
        $reset = function () use (&$table, &$bits) {
            $table = array_map('chr', range(0, 255));
            $table[256] = $table[257] = '';
            $bits = 9;
        };
        $reset();
        $out = '';
        $last = null;
        $hold = $have = 0;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $hold = (($hold << 8) | ord($data[$i])) & 0xFFFFFFF;
            $have += 8;
            if ($have < $bits) {
                continue;
            }
            $have -= $bits;
            $code = ($hold >> $have) & ((1 << $bits) - 1);
            if ($code === 257 || strlen($out) > self::MAX_UNPACKED) {
                break;
            }
            if ($code === 256) {
                $reset();
                $last = null;

                continue;
            }
            $text = $table[$code] ?? ($last !== null ? $last . $last[0] : '');
            if ($text === '') {
                break;
            }
            $out .= $text;
            if ($last !== null && count($table) < 4096) {
                $table[] = $last . $text[0];
            }
            $last = $text;
            $size = count($table) + $early;
            $bits = $size >= 2048 ? 12 : ($size >= 1024 ? 11 : ($size >= 512 ? 10 : 9));
        }

        return $out;
    }

    // ---- Password -------------------------------------------------------

    private function unlock(array $e, string $id, string $password): void
    {
        $int = fn (string $k, int $d) => is_numeric($v = $this->get($e[$k] ?? null)) ? (int) $v : $d;
        $str = fn (string $k) => ($v = $this->get($e[$k] ?? null)) instanceof PdfString ? $v->v : '';
        $this->version = $int('V', 1);
        $revision = $int('R', 2);
        $method = '';
        if ($this->version >= 4) {
            $filters = (array) $this->get($e['CF'] ?? null);
            $filter = $this->name($e['StmF'] ?? null);
            if ($filter === '' || $filter === 'Identity') {
                return; // the pages themselves are not locked
            }
            $method = $this->name(((array) $this->get($filters[$filter] ?? null))['CFM'] ?? null);
        }
        $this->aes = str_starts_with($method, 'AES');
        $wrong = new \InvalidArgumentException($password === ''
            ? 'This PDF opens with a password. Enter the password your bank gave for it and upload the file again.'
            : 'The PDF password is not right. Enter the one your bank gave for this statement and upload the file again.');

        if ($this->version >= 5) {
            $u = $str('U');
            $o = $str('O');
            foreach (['', $password] as $try) {
                $try = substr($try, 0, 127);
                if ($this->hash($try, substr($u, 32, 8), '', $revision) === substr($u, 0, 32)) {
                    $wrapped = $str('UE');
                    $by = $this->hash($try, substr($u, 40, 8), '', $revision);
                } elseif ($this->hash($try, substr($o, 32, 8), substr($u, 0, 48), $revision) === substr($o, 0, 32)) {
                    $wrapped = $str('OE');
                    $by = $this->hash($try, substr($o, 40, 8), substr($u, 0, 48), $revision);
                } else {
                    continue;
                }
                $this->key = (string) openssl_decrypt($wrapped, 'aes-256-cbc', $by, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 16));

                return;
            }
            throw $wrong;
        }

        $pad = hex2bin('28BF4E5E4E758A4164004E56FFFA01082E2E00B6D0683E802F0CA9FE6453697A');
        $size = $revision === 2 ? 5 : max(5, min(16, intdiv($int('Length', $this->version >= 4 ? 128 : 40), 8)));
        $o = substr($str('O'), 0, 32);
        $openData = ($v = $this->get($e['EncryptMetadata'] ?? null)) === false;
        $test = function (string $user) use ($pad, $size, $o, $id, $int, $revision, $openData, $str): bool {
            $key = md5(substr($user . $pad, 0, 32) . $o . pack('V', $int('P', 0) & 0xFFFFFFFF) . $id . ($revision >= 4 && $openData ? "\xFF\xFF\xFF\xFF" : ''), true);
            for ($i = 0; $revision >= 3 && $i < 50; $i++) {
                $key = md5(substr($key, 0, $size), true);
            }
            $key = substr($key, 0, $size);
            if ($revision === 2) {
                $good = $this->rc4($key, $pad) === $str('U');
            } else {
                $check = md5($pad . $id, true);
                for ($i = 0; $i < 20; $i++) {
                    $check = $this->rc4($key ^ str_repeat(chr($i), $size), $check);
                }
                $good = $check === substr($str('U'), 0, 16);
            }
            $this->key = $good ? $key : null;

            return $good;
        };
        if ($test('') || ($password !== '' && $test($password))) {
            return;
        }
        if ($password !== '') {
            // The owner password opens it too: it gives back the user password.
            $key = md5(substr($password . $pad, 0, 32), true);
            for ($i = 0; $revision >= 3 && $i < 50; $i++) {
                $key = md5($key, true);
            }
            $key = substr($key, 0, $size);
            $user = $o;
            for ($i = $revision >= 3 ? 19 : 0; $i >= 0; $i--) {
                $user = $this->rc4($key ^ str_repeat(chr($i), $size), $user);
            }
            if ($test($user)) {
                return;
            }
        }
        throw $wrong;
    }

    private function hash(string $password, string $salt, string $user, int $revision): string
    {
        $k = hash('sha256', $password . $salt . $user, true);
        if ($revision < 6) {
            return $k;
        }
        for ($i = 0, $last = 0; $i < 64 || $last > $i - 32; $i++) {
            $e = (string) openssl_encrypt(str_repeat($password . $k . $user, 64), 'aes-128-cbc', substr($k, 0, 16), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($k, 16, 16));
            $k = hash(['sha256', 'sha384', 'sha512'][array_sum(unpack('C16', $e)) % 3], $e, true);
            $last = ord($e[-1]);
        }

        return substr($k, 0, 32);
    }

    private function decrypt(string $data, int $n, int $g): string
    {
        $key = $this->version >= 5 ? $this->key
            : substr(md5($this->key . substr(pack('V', $n), 0, 3) . substr(pack('V', $g), 0, 2) . ($this->aes ? 'sAlT' : ''), true), 0, min(16, strlen($this->key) + 5));
        if (! $this->aes) {
            return $this->rc4($key, $data);
        }
        $body = substr($data, 16);
        $body = substr($body, 0, strlen($body) & ~15);
        $out = strlen($data) < 32 ? '' : (string) openssl_decrypt($body, strlen($key) === 32 ? 'aes-256-cbc' : 'aes-128-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr($data, 0, 16));
        $pad = $out === '' ? 0 : ord($out[-1]);

        return $pad >= 1 && $pad <= 16 ? substr($out, 0, -$pad) : $out;
    }

    /** Written out here because newer servers leave this old cipher out. */
    private function rc4(string $key, string $data): string
    {
        $s = range(0, 255);
        for ($i = $j = 0, $n = strlen($key); $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $n])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }
        $mask = '';
        for ($i = $j = $c = 0, $n = strlen($data); $c < $n; $c++) {
            $i = ($i + 1) & 255;
            $t = $s[$i];
            $j = ($j + $t) & 255;
            $s[$i] = $s[$j];
            $s[$j] = $t;
            $mask .= chr($s[($s[$i] + $t) & 255]);
        }

        return $data ^ $mask;
    }

    // ---- The writing of the file: numbers, names, lists -------------------

    private function value(int $depth = 0): mixed
    {
        static $end = null;
        $end ??= new PdfWord('');
        $s = &$this->s;
        $this->p += strspn($s, " \t\r\n\f\0", $this->p);
        while (($s[$this->p] ?? '') === '%') {
            $this->p += strcspn($s, "\r\n", $this->p);
            $this->p += strspn($s, " \t\r\n\f\0", $this->p);
        }
        $c = $s[$this->p] ?? '';
        if ($c === '' || $depth > 60) {
            $this->p = strlen($s);

            return $end;
        }
        if ($c === '/') {
            $n = strcspn($s, " \t\r\n\f\0()<>[]{}/%", $this->p + 1);
            $name = substr($s, $this->p + 1, $n);
            $this->p += $n + 1;

            return new PdfName(str_contains($name, '#') ? preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr(hexdec($m[1])), $name) : $name);
        }
        if ($c === '<' && ($s[$this->p + 1] ?? '') === '<') {
            $this->p += 2;
            $dict = [];
            while (true) {
                $k = $this->value($depth + 1);
                if (! $k instanceof PdfName) {
                    if ($k instanceof PdfWord && ($k->v === '>>' || $k->v === '')) {
                        return $dict;
                    }

                    continue;
                }
                $v = $this->value($depth + 1);
                if ($v instanceof PdfWord && ($v->v === '>>' || $v->v === '')) {
                    return $dict;
                }
                $dict[$k->v] = $v;
            }
        }
        if ($c === '>' && ($s[$this->p + 1] ?? '') === '>') {
            $this->p += 2;

            return new PdfWord('>>');
        }
        if ($c === '<') {
            $n = strcspn($s, '>', $this->p);
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $this->p + 1, $n - 1));
            $this->p += $n + 1;

            return new PdfString(hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex));
        }
        if ($c === '(') {
            return new PdfString($this->literal());
        }
        if ($c === '[') {
            $this->p++;
            $list = [];
            while (true) {
                $v = $this->value($depth + 1);
                if ($v instanceof PdfWord && ($v->v === ']' || $v->v === '')) {
                    return $list;
                }
                $list[] = $v;
            }
        }
        if (strpos(']{})>', $c) !== false) {
            $this->p++;

            return new PdfWord($c);
        }
        $n = max(1, strcspn($s, " \t\r\n\f\0()<>[]{}/%", $this->p));
        $word = substr($s, $this->p, $n);
        $this->p += $n;
        if (strpos('0123456789+-.', $c) !== false && preg_match('/^[+-]*\d*\.?\d*/', $word)) {
            if (ctype_digit($word) && preg_match('/\G\s+(\d{1,5})\s+R(?![A-Za-z0-9])/', $s, $m, 0, $this->p)) {
                $this->p += strlen($m[0]);

                return new PdfRef((int) $word);
            }

            return ctype_digit($word) && $n < 16 ? (int) $word : (float) preg_replace('/^[+-]*-/', '-', $word);
        }

        return match ($word) {
            'true' => true, 'false' => false, 'null' => null, default => new PdfWord($word),
        };
    }

    private function literal(): string
    {
        $out = '';
        $depth = 1;
        $this->p++;
        while ($depth > 0) {
            $n = strcspn($this->s, '()\\', $this->p);
            $out .= substr($this->s, $this->p, $n);
            $this->p += $n;
            $c = $this->s[$this->p++] ?? '';
            if ($c === '') {
                break;
            }
            if ($c === '(') {
                $depth++;
                $out .= '(';
            } elseif ($c === ')') {
                if (--$depth > 0) {
                    $out .= ')';
                }
            } elseif (preg_match('/\G([0-7]{1,3})/', $this->s, $m, 0, $this->p)) {
                $out .= chr(octdec($m[1]) & 255);
                $this->p += strlen($m[1]);
            } else {
                $e = $this->s[$this->p++] ?? '';
                if ($e === "\r" && ($this->s[$this->p] ?? '') === "\n") {
                    $this->p++;
                }
                $out .= match ($e) {
                    'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", "\r", "\n" => '', default => $e,
                };
            }
        }

        return $out;
    }

    // ---- The page: where each word is drawn -------------------------------

    private function draw(string $content, array $resources, array $ctm, int $depth): void
    {
        $keep = [$this->s, $this->p];
        [$this->s, $this->p] = [$content, 0];
        $end = strlen($content);
        $stack = $args = [];
        $tm = $line = [1, 0, 0, 1, 0, 0];
        $g = ['ctm' => $ctm, 'font' => null, 'size' => 0.0, 'tc' => 0.0, 'tw' => 0.0, 'tz' => 1.0, 'tl' => 0.0, 'ts' => 0.0];
        $num = fn (int $i) => is_int($args[$i] ?? null) || is_float($args[$i] ?? null) ? (float) $args[$i] : 0.0;
        $move = function (float $x, float $y) use (&$tm, &$line) {
            $tm = $line = $this->times([1, 0, 0, 1, $x, $y], $line);
        };

        while ($this->p < $end) {
            $v = $this->value();
            if (! $v instanceof PdfWord) {
                $args[] = $v;
                if (count($args) > 1000) {
                    $args = [];
                }

                continue;
            }
            $num = fn (int $i) => is_int($args[$i] ?? null) || is_float($args[$i] ?? null) ? (float) $args[$i] : 0.0;
            switch ($v->v) {
                case 'q':
                    if (count($stack) < 500) {
                        $stack[] = $g;
                    }
                    break;
                case 'Q':
                    $g = array_pop($stack) ?? $g;
                    break;
                case 'cm':
                    $g['ctm'] = $this->times([$num(0), $num(1), $num(2), $num(3), $num(4), $num(5)], $g['ctm']);
                    break;
                case 'BT':
                    $tm = $line = [1, 0, 0, 1, 0, 0];
                    break;
                case 'Tf':
                    $name = ($args[0] ?? null) instanceof PdfName ? $args[0]->v : '';
                    $g['font'] = $this->font(((array) $this->get($resources['Font'] ?? null))[$name] ?? null);
                    $g['size'] = $num(1);
                    break;
                case 'Tc': $g['tc'] = $num(0);
                    break;
                case 'Tw': $g['tw'] = $num(0);
                    break;
                case 'Tz': $g['tz'] = $num(0) / 100;
                    break;
                case 'TL': $g['tl'] = $num(0);
                    break;
                case 'Ts': $g['ts'] = $num(0);
                    break;
                case 'Td': $move($num(0), $num(1));
                    break;
                case 'TD':
                    $g['tl'] = -$num(1);
                    $move($num(0), $num(1));
                    break;
                case 'Tm': $tm = $line = [$num(0), $num(1), $num(2), $num(3), $num(4), $num(5)];
                    break;
                case 'T*': $move(0, -$g['tl']);
                    break;
                case 'Tj': $this->show([$args[0] ?? null], $g, $tm);
                    break;
                case 'TJ': $this->show((array) ($args[0] ?? []), $g, $tm);
                    break;
                case "'":
                    $move(0, -$g['tl']);
                    $this->show([$args[0] ?? null], $g, $tm);
                    break;
                case '"':
                    $g['tw'] = $num(0);
                    $g['tc'] = $num(1);
                    $move(0, -$g['tl']);
                    $this->show([$args[2] ?? null], $g, $tm);
                    break;
                case 'Do':
                    $name = ($args[0] ?? null) instanceof PdfName ? $args[0]->v : '';
                    $form = $this->get(((array) $this->get($resources['XObject'] ?? null))[$name] ?? null);
                    if ($depth < 8 && $form instanceof PdfStream && $this->name($form->dict['Subtype'] ?? null) === 'Form') {
                        $m = array_map(fn ($x) => (float) $this->get($x), (array) $this->get($form->dict['Matrix'] ?? []));
                        $this->draw($this->data($form), (array) ($this->get($form->dict['Resources'] ?? null) ?? $resources),
                            count($m) === 6 ? $this->times($m, $g['ctm']) : $g['ctm'], $depth + 1);
                    }
                    break;
                case 'ID': // a small picture drawn in place
                    $at = preg_match('/\sEI(?=\s|$)/', $content, $m, PREG_OFFSET_CAPTURE, $this->p) ? $m[0][1] + 3 : $end;
                    $this->p = $at;
                    break;
            }
            $args = [];
        }
        [$this->s, $this->p] = $keep;
    }

    private function times(array $a, array $b): array
    {
        return [
            $a[0] * $b[0] + $a[1] * $b[2], $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2], $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4], $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    }

    private function show(array $parts, array $g, array &$tm): void
    {
        $font = $g['font'];
        if (! $font) {
            return;
        }
        $x = 0.0;
        $text = '';
        $from = 0.0;
        $flush = function (float $to) use (&$text, &$from, $g, &$tm) {
            if ($text !== '') {
                $this->word($text, $from, $to, $g, $tm);
            }
            $text = '';
        };
        foreach ($parts as $part) {
            if (is_int($part) || is_float($part)) {
                $step = -$part / 1000 * $g['size'] * $g['tz'];
                if (abs($step) > abs($g['size']) * 0.15 && $text !== '') {
                    $flush($x);
                }
                $x += $step;

                continue;
            }
            if (! $part instanceof PdfString) {
                continue;
            }
            foreach (str_split($part->v, $font['bytes']) as $code) {
                $n = $font['bytes'] === 2 ? (strlen($code) === 2 ? unpack('n', $code)[1] : 0) : ord($code);
                $char = $font['map'][$n] ?? '';
                $wide = ($font['widths'][$n] ?? $font['default']) * $font['scale'] * $g['size'];
                $next = $x + ($wide + $g['tc'] + ($font['bytes'] === 1 && $n === 32 ? $g['tw'] : 0)) * $g['tz'];
                if (trim($char, " \t\r\n\0\u{A0}") === '' || $char === "\u{A0}") {
                    $flush($x);
                } else {
                    if ($text === '') {
                        $from = $x;
                    }
                    $text .= $char;
                    if ($g['tc'] > $g['size'] * 0.5) {
                        $flush($x + $wide * $g['tz']);
                    }
                }
                $x = $next;
            }
        }
        $flush($x);
        $tm = $this->times([1, 0, 0, 1, $x, 0], $tm);
    }

    private function word(string $text, float $from, float $to, array $g, array $tm): void
    {
        $m = $this->times($tm, $g['ctm']);
        $place = fn (float $x, float $y): array => [$x * $m[0] + $y * $m[2] + $m[4], $x * $m[1] + $y * $m[3] + $m[5]];
        [$x0, $y0] = $place($from, $g['ts']);
        [$x1, $y1] = $place($to, $g['ts']);
        [$x2, $y2] = $place($from, $g['ts'] + $g['size']);
        $wide = abs($x1 - $x0);
        $tall = abs($y1 - $y0);
        if (min($wide, $tall) > max($wide, $tall) * 0.2) {
            return; // written across the page, such as a watermark
        }
        // Turned so that the text runs left to right, whichever way the page lies.
        [$way, $a, $b, $c] = $wide >= $tall
            ? ($x1 >= $x0 ? [0, $x0, $x1, $y0] : [2, -$x0, -$x1, -$y0])
            : ($y1 >= $y0 ? [1, $y0, $y1, -$x0] : [3, -$y0, -$y1, $x0]);
        if (++$this->count > 400000) {
            throw new \InvalidArgumentException('This PDF is too large. Download the statement for fewer months and upload that.');
        }
        $this->sides[$way][] = ['page' => $this->page, 'x0' => $a, 'x1' => $b, 'y' => $c, 'size' => max(1.0, hypot($x2 - $x0, $y2 - $y0)), 'text' => $text];
    }

    // ---- Fonts: which letter each code is, and how wide --------------------

    private function font(mixed $ref): ?array
    {
        $id = $ref instanceof PdfRef ? 'r' . $ref->n : null;
        if ($id !== null && isset($this->fonts[$id])) {
            return $this->fonts[$id];
        }
        $f = $this->get($ref);
        if (! is_array($f)) {
            return null;
        }
        [$keepS, $keepP] = [$this->s, $this->p];
        $toUnicode = $this->get($f['ToUnicode'] ?? null);
        [$map, $bytes] = $toUnicode instanceof PdfStream ? $this->cmap($this->data($toUnicode)) : [[], null];
        $widths = [];
        $scale = 0.001;

        if ($this->name($f['Subtype'] ?? null) === 'Type0') {
            $bytes = 2;
            $kids = (array) $this->get($f['DescendantFonts'] ?? null);
            $kid = (array) $this->get($kids[0] ?? null);
            $default = is_numeric($d = $this->get($kid['DW'] ?? null)) ? (float) $d : 1000.0;
            $w = array_map(fn ($x) => $this->get($x), (array) $this->get($kid['W'] ?? null));
            for ($i = 0; $i + 1 < count($w);) {
                if (is_array($w[$i + 1])) {
                    foreach ($w[$i + 1] as $k => $one) {
                        $widths[(int) $w[$i] + $k] = (float) $this->get($one);
                    }
                    $i += 2;
                } else {
                    for ($c = (int) $w[$i], $last = min(65535, (int) $w[$i + 1]); $c <= $last; $c++) {
                        $widths[$c] = (float) ($w[$i + 2] ?? $default);
                    }
                    $i += 3;
                }
            }
        } else {
            $bytes = 1;
            $map += $this->encoding($this->get($f['Encoding'] ?? null));
            $first = (int) $this->get($f['FirstChar'] ?? 0);
            foreach ((array) $this->get($f['Widths'] ?? null) as $i => $one) {
                $widths[$first + $i] = (float) $this->get($one);
            }
            $matrix = (array) $this->get($f['FontMatrix'] ?? null);
            if ($this->name($f['Subtype'] ?? null) === 'Type3' && is_numeric($this->get($matrix[0] ?? null))) {
                $scale = abs((float) $this->get($matrix[0]));
            }
            $courier = stripos($this->name($f['BaseFont'] ?? null), 'courier') !== false;
            $default = $courier ? 600.0 : 556.0;
            if (! $widths && ! $courier) {
                // The built-in fonts name no widths: close enough to place a word.
                foreach ($map as $code => $char) {
                    $widths[$code] = match (true) {
                        strpos(" .,:;/|!'il()[]-ftjI", $char) !== false => 290.0,
                        ctype_upper($char) => 690.0,
                        strpos('mwMW%@', $char) !== false => 850.0,
                        default => 556.0,
                    };
                }
            }
        }
        [$this->s, $this->p] = [$keepS, $keepP];
        $font = ['map' => $map, 'bytes' => $bytes, 'widths' => $widths, 'default' => $default, 'scale' => $scale];

        return $id !== null ? $this->fonts[$id] = $font : $font;
    }

    /** @return array{0: array<int, string>, 1: ?int} */
    private function cmap(string $data): array
    {
        $map = [];
        $char = fn (string $hex) => (string) @mb_convert_encoding((string) @hex2bin(str_pad($hex, (int) (ceil(max(4, strlen($hex)) / 4) * 4), '0', STR_PAD_LEFT)), 'UTF-8', 'UTF-16BE');
        preg_match_all('/beginbfchar(.*?)endbfchar/s', $data, $blocks);
        foreach ($blocks[1] as $b) {
            preg_match_all('/<\s*([0-9A-Fa-f]+)\s*>\s*<\s*([0-9A-Fa-f ]*)\s*>/', $b, $m, PREG_SET_ORDER);
            foreach ($m as $one) {
                $map[hexdec(substr($one[1], -4))] = $char(str_replace(' ', '', $one[2]));
            }
        }
        preg_match_all('/beginbfrange(.*?)endbfrange/s', $data, $blocks);
        foreach ($blocks[1] as $b) {
            preg_match_all('/<\s*([0-9A-Fa-f]+)\s*>\s*<\s*([0-9A-Fa-f]+)\s*>\s*(?:<\s*([0-9A-Fa-f ]+)\s*>|\[(.*?)\])/s', $b, $m, PREG_SET_ORDER);
            foreach ($m as $one) {
                $from = hexdec(substr($one[1], -4));
                $to = min(hexdec(substr($one[2], -4)), $from + 65535);
                if (isset($one[4])) {
                    preg_match_all('/<\s*([0-9A-Fa-f ]*)\s*>/', $one[4], $list);
                    foreach ($list[1] as $k => $hex) {
                        $map[$from + $k] = $char(str_replace(' ', '', $hex));
                    }

                    continue;
                }
                $hex = str_replace(' ', '', $one[3]);
                $start = hexdec(substr($hex, -4));
                for ($c = $from; $c <= $to; $c++) {
                    $map[$c] = $char(substr($hex, 0, -4) . str_pad(dechex(($start + $c - $from) & 0xFFFF), 4, '0', STR_PAD_LEFT));
                }
            }
        }

        return [$map, null];
    }

    /** @return array<int, string> */
    private function encoding(mixed $e): array
    {
        $base = $e instanceof PdfName ? $e->v : (is_array($e) ? $this->name($e['BaseEncoding'] ?? null) : '');
        $map = [];
        for ($i = 32; $i < 256; $i++) {
            $map[$i] = $i < 127 ? chr($i) : (string) @iconv($base === 'MacRomanEncoding' ? 'MACINTOSH' : 'CP1252', 'UTF-8//IGNORE', chr($i));
        }
        if (is_array($e)) {
            $names = ['zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9',
                'space' => ' ', 'nbspace' => ' ', 'period' => '.', 'comma' => ',', 'hyphen' => '-', 'minus' => '-', 'endash' => '-', 'emdash' => '-', 'slash' => '/', 'colon' => ':',
                'semicolon' => ';', 'parenleft' => '(', 'parenright' => ')', 'plus' => '+', 'ampersand' => '&', 'at' => '@', 'asterisk' => '*', 'underscore' => '_', 'percent' => '%',
                'numbersign' => '#', 'quotesingle' => "'", 'quoteright' => "'", 'quotedbl' => '"', 'equal' => '=', 'bracketleft' => '[', 'bracketright' => ']', 'bar' => '|', 'backslash' => '\\',
                'exclam' => '!', 'question' => '?', 'less' => '<', 'greater' => '>', 'rupee' => '₹', 'Rupee' => '₹', 'indianrupee' => '₹', 'fi' => 'fi', 'fl' => 'fl', 'dollar' => '$'];
            $code = 0;
            foreach ((array) $this->get($e['Differences'] ?? null) as $d) {
                if (is_int($d)) {
                    $code = $d;
                } elseif ($d instanceof PdfName) {
                    $map[$code++] = $names[$d->v] ?? (strlen($d->v) === 1 ? $d->v
                        : (preg_match('/^(?:uni|u)([0-9A-Fa-f]{4,6})/', $d->v, $m) ? (string) mb_chr(hexdec($m[1])) : ''));
                }
            }
        }

        return $map;
    }
}

/** @internal */
final class PdfName
{
    public function __construct(public string $v) {}
}

/** @internal */
final class PdfString
{
    public function __construct(public string $v) {}
}

/** @internal */
final class PdfWord
{
    public function __construct(public string $v) {}
}

/** @internal */
final class PdfRef
{
    public function __construct(public int $n) {}
}

/** @internal */
final class PdfStream
{
    public function __construct(public array $dict, public string $raw, public int $n, public int $g) {}
}
