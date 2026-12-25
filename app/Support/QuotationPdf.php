<?php

namespace App\Support;

use App\Models\Quotation;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The PDF of a quotation, proforma invoice or delivery challan, fitted to its
 * pages the way InvoicePdf fits a bill: the normal layout when it holds, a
 * tighter setting of the same content when that saves a page, and page
 * numbers when there is more than one. Download, share link and email all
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

        $pdf = self::render($data, false);
        $pages = self::pages($pdf) / count($labels);
        if ($pages > 1) {
            $tight = self::render($data, true);
            $tightPages = self::pages($tight) / count($labels);
            if ($tightPages < $pages) {
                [$pdf, $pages] = [$tight, $tightPages];
            }
        }
        PdfPages::number($pdf, (string) ($quotation->quote_number ?: 'Draft'), (int) $pages);

        return $pdf;
    }

    private static function render(array $data, bool $tight)
    {
        $pdf = Pdf::loadView('quotations.pdf', $data + ['tight' => $tight])
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);
        $pdf->render();

        return $pdf;
    }

    private static function pages($pdf): int
    {
        return max(1, (int) $pdf->getDomPDF()->getCanvas()->get_page_count());
    }
}
