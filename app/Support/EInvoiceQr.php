<?php

namespace App\Support;

use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * The e-invoice QR code (Rule 48(4)): the IRP's signed QR code, a signed
 * token, printed as it is. Its middle part is readable JSON whose "data"
 * names the seller and buyer GSTINs, document number, type and date, value,
 * item count, main HSN, IRN and IRN date, which is enough to check that the
 * code pasted belongs to the invoice it is put on.
 */
class EInvoiceQr
{
    private const TOKEN = '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/';

    public static function looksSigned(?string $token): bool
    {
        return is_string($token) && strlen($token) >= 100 && strlen($token) <= 4000 && preg_match(self::TOKEN, $token) === 1;
    }

    /**
     * The details inside a signed QR code, or null when it cannot be read.
     *
     * @return array<string, mixed>|null
     */
    public static function details(?string $token): ?array
    {
        if (! self::looksSigned($token)) {
            return null;
        }
        $part = explode('.', (string) $token)[1];
        $json = base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4), true);
        $payload = $json === false ? null : json_decode($json, true);
        if (! is_array($payload)) {
            return null;
        }
        $data = $payload['data'] ?? $payload;
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        return is_array($data) ? $data : null;
    }

    /** The QR as an SVG data URI, for the page, the print view and the PDF. */
    public static function svgDataUri(string $token, int $size = 150): string
    {
        $svg = QrCode::size($size)->margin(0)->errorCorrection('L')->format('svg')->generate($token);

        return 'data:image/svg+xml;base64,' . base64_encode((string) $svg);
    }
}
