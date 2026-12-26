<?php

namespace App\Support;

use App\Models\Quotation;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The PDF of a quotation, proforma invoice or delivery challan, fitted to its
 * pages the way InvoicePdf fits a bill: in the largest type that does not cost
 * it a page (App\Support\PdfFit), with page numbers when there is more than one. Download, share link and email all
 * render it here.
 */
class QuotationPdf
{
    /** Rule 55(2), CGST Rules: the three copies of a delivery challan. */
    public const CHALLAN_COPIES = ['Original for Consignee', 'Duplicate for Transporter', 'Triplicate for Consigner'];

    /** @return \Barryvdh\DomPDF\PDF */
    public static function make(Quotation $quotation, bool $print = true, int $copies = 1)
    {
        $quotation->loadMissing(['items.product:id,name', 'customer.state', 'company.state']);
        $labels = $quotation->docType() === 'challan'
            ? array_slice(self::CHALLAN_COPIES, 0, max(1, min(3, $copies)))
            : [null];
        $data = [
            'quotation' => $quotation,
            'amountInWords' => NumberToWords::indianRupees((float) $quotation->grand_total, $quotation->currency),
            'print' => $print,
            'copyLabels' => $labels,
        ];

        $one = ['copyLabels' => [$labels[0]]] + $data;
        [$pdf, $size, $pages] = PdfFit::best(fn (string $size) => self::render($one, $size));
        if (count($labels) > 1) {
            $pdf = self::render($data, $size);
        }
        PdfPages::number($pdf, (string) ($quotation->quote_number ?: 'Draft'), $pages);

        return $pdf;
    }

    private static function render(array $data, string $size)
    {
        $pdf = Pdf::loadView('quotations.pdf', $data + ['size' => $size])
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);
        $pdf->render();

        return $pdf;
    }
}
