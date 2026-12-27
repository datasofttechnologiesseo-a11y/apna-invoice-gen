<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The invoice PDF, fitted to its pages. Every place that hands out the PDF
 * (download, share link, email, API, bulk ZIP) renders it here, so they all
 * give the same sheets.
 *
 * The type is as large as the page allows (App\Support\PdfFit): a bill of a few
 * lines is set large, a longer one steps down only as far as it must to stay on
 * the fewest sheets. A bill of more pages carries its number and "Page 1 of 2"
 * on each.
 */
class InvoicePdf
{
    /**
     * @param array<string, mixed> $data the view's data: invoice, amountInWords, style, print, copyLabels
     * @return \Barryvdh\DomPDF\PDF (or whatever is bound as dompdf.wrapper)
     */
    public static function make(array $data)
    {
        $copies = $data['copyLabels'] ?? $data['invoice']->copyLabels(1);
        $data['copyLabels'] = array_values($copies);
        $count = max(1, count($copies));

        // One copy is enough to choose the size; the copies are all alike.
        $one = ['copyLabels' => [$data['copyLabels'][0]]] + $data;
        [$pdf, $size, $pages] = PdfFit::best(fn (string $size) => self::render($one, $size));
        if ($count > 1) {
            $pdf = self::render($data, $size);
        }

        if ($pages > 1) {
            // Each copy is numbered on its own.
            PdfPages::number($pdf, $data['invoice']->isDraft() ? 'Draft' : (string) $data['invoice']->invoice_number, $pages);
        }

        return $pdf;
    }

    private static function render(array $data, string $size)
    {
        $pdf = Pdf::loadView('invoices.pdf', $data + ['size' => $size])
            ->setPaper('A4')
            ->setOption(['isRemoteEnabled' => true]);
        $pdf->render();

        return $pdf;
    }
}
