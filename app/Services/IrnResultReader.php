<?php

namespace App\Services;

use App\Support\EInvoiceQr;
use Illuminate\Http\UploadedFile;

/**
 * Reads what the e-invoice portal gives back after the IRN is generated:
 * the JSON of the generated e-invoice(s) (one or a list, with Irn, AckNo,
 * AckDt and SignedQRCode, sometimes wrapped in "Data" or "data"), or the
 * Excel / CSV export of the bulk upload result with IRN and acknowledgement
 * columns. Each result is tied to an invoice by its document number, taken
 * from the row or from the signed QR code.
 */
class IrnResultReader
{
    public function __construct(private SpreadsheetReader $sheets)
    {
    }

    /**
     * @return list<array{doc_no: ?string, irn: string, ack_no: ?string, ack_date: ?string, signed_qr: ?string}>
     */
    public function read(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
        if (in_array($ext, ['json', 'txt'], true)) {
            $data = json_decode((string) file_get_contents($file->getRealPath()), true);
            if (! is_array($data)) {
                throw new \InvalidArgumentException('This file is not valid JSON. Upload the file downloaded from the e-invoice portal.');
            }

            return $this->fromJson($data);
        }

        return $this->fromSheet($this->sheets->read($file, 5000));
    }

    private function fromJson(array $data): array
    {
        $found = [];
        $walk = function ($node) use (&$walk, &$found) {
            if (is_string($node) && str_starts_with(ltrim($node), '{')) {
                $node = json_decode($node, true);
            }
            if (! is_array($node)) {
                return;
            }
            $irn = $node['Irn'] ?? $node['irn'] ?? $node['IRN'] ?? null;
            if (is_string($irn) && $irn !== '') {
                $found[] = $this->result(
                    $node['DocDtls']['No'] ?? $node['DocNo'] ?? $node['docNo'] ?? null,
                    $irn,
                    $node['AckNo'] ?? $node['ackNo'] ?? null,
                    $node['AckDt'] ?? $node['ackDt'] ?? null,
                    $node['SignedQRCode'] ?? $node['signedQRCode'] ?? $node['SignedQrCode'] ?? null,
                );

                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($data);

        return $found;
    }

    private function fromSheet(array $sheet): array
    {
        $col = function (array $names) use ($sheet): ?int {
            foreach ($sheet['headers'] as $i => $h) {
                $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $h));
                if (in_array($key, $names, true)) {
                    return $i;
                }
            }

            return null;
        };
        $irnCol = $col(['irn', 'irnno', 'irnnumber', 'invoicereferencenumber']);
        if ($irnCol === null) {
            throw new \InvalidArgumentException('No IRN column found in this file. Upload the result file downloaded from the e-invoice portal.');
        }
        $docCol = $col(['docno', 'documentno', 'documentnumber', 'invoiceno', 'invoicenumber', 'docnumber']);
        $ackCol = $col(['ackno', 'acknowledgementno', 'acknowledgementnumber', 'acknumber']);
        $dateCol = $col(['ackdt', 'ackdate', 'acknowledgementdate', 'irndate', 'irndt']);
        $qrCol = $col(['signedqrcode', 'signedqr', 'qrcode']);

        $found = [];
        foreach ($sheet['rows'] as $row) {
            $cells = $row['cells'];
            $irn = trim((string) ($cells[$irnCol] ?? ''));
            if ($irn === '') {
                continue;
            }
            $found[] = $this->result(
                $docCol !== null ? ($cells[$docCol] ?? null) : null,
                $irn,
                $ackCol !== null ? ($cells[$ackCol] ?? null) : null,
                $dateCol !== null ? ($cells[$dateCol] ?? null) : null,
                $qrCol !== null ? ($cells[$qrCol] ?? null) : null,
            );
        }

        return $found;
    }

    private function result($docNo, $irn, $ackNo, $ackDate, $qr): array
    {
        $qr = is_string($qr) && EInvoiceQr::looksSigned(trim($qr)) ? trim($qr) : null;
        $docNo = is_scalar($docNo) && trim((string) $docNo) !== '' ? trim((string) $docNo) : null;
        $docNo ??= EInvoiceQr::details($qr)['DocNo'] ?? null;

        return [
            'doc_no' => $docNo !== null ? (string) $docNo : null,
            'irn' => strtolower(trim((string) $irn)),
            'ack_no' => is_scalar($ackNo) && trim((string) $ackNo) !== '' ? preg_replace('/\D+/', '', (string) $ackNo) : null,
            'ack_date' => is_scalar($ackDate) && trim((string) $ackDate) !== '' ? trim((string) $ackDate) : null,
            'signed_qr' => $qr,
        ];
    }
}
