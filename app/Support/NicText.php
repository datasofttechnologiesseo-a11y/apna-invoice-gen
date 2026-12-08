<?php

namespace App\Support;

/**
 * Text and number clean-up for the NIC portals' JSON files (e-invoice IRP and
 * e-way bill). Both refuse a whole upload over one bad character or an
 * over-long field, so values are made single-line, trimmed to the allowed
 * characters and cut to length before they go in.
 */
class NicText
{
    /**
     * A single line of text: no line breaks or control characters, no double
     * quotes (the IRP schema refuses them), squeezed spaces, cut to $max.
     * With $allowed (a regex character class body) anything outside it is
     * dropped as well, for the e-way bill's narrower character set.
     */
    public static function line(?string $value, int $max, ?string $allowed = null): string
    {
        $text = str_replace('"', "'", (string) $value);
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        if ($allowed !== null) {
            $text = preg_replace('/[^' . $allowed . ']/u', '', $text) ?? '';
        }
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return trim(mb_substr($text, 0, $max));
    }

    /** Digits only, or null when there are none. */
    public static function digits(?string $value): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $value);

        return $d === '' ? null : $d;
    }

    /** A six-digit Indian PIN code as a number, or null. */
    public static function pin(?string $value): ?int
    {
        $d = self::digits($value);

        return $d !== null && preg_match('/^[1-9][0-9]{5}$/', $d) ? (int) $d : null;
    }

    /** A phone number the IRP takes (6 to 12 digits), or null. */
    public static function phone(?string $value): ?string
    {
        $d = self::digits($value);
        // +91 98220 12345 and 098220 12345 are the same ten-digit number.
        if ($d !== null && strlen($d) > 10) {
            $d = substr($d, -10);
        }

        return $d !== null && strlen($d) >= 6 && strlen($d) <= 12 ? $d : null;
    }

    /** An email the IRP takes (6 to 100 characters), or null. */
    public static function email(?string $value): ?string
    {
        $e = trim((string) $value);

        return $e !== '' && strlen($e) >= 6 && strlen($e) <= 100 && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    public static function money($value): float
    {
        return round((float) $value, 2);
    }

    /** A number for the file: 18.0 goes in as 18, 2.5 as 2.5. */
    public static function rate($value): int|float
    {
        $r = round((float) $value, 3);

        return floor($r) === $r ? (int) $r : $r;
    }
}
