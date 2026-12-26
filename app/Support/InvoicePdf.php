<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The invoice PDF, fitted to its pages. Every place that hands out the PDF
 * (download, share link, email, API, bulk ZIP) renders it here, so they all
 * give the same sheets.
 *
 * A bill is set in the normal layout. When that needs more than one page and
 * a tighter setting of the same content needs fewer, the tighter one is used:
 * an ordinary bill stays on one page instead of leaving its last lines alone
 * on a second. A bill that still needs more pages carries its number and
 * "Page 1 of 2" on each.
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

        $pdf = self::render($data, false);
        $pages = self::pages($pdf) / $count;

        if ($pages > 1) {
            // One copy is enough to see whether the tighter setting saves a page.
            $tight = self::render(['copyLabels' => [$data['copyLabels'][0]]] + $data, true);
            $tightPages = self::pages($tight);
            if ($tightPages < $pages) {
                $pdf = $count === 1 ? $tight : self::render($data, true);
                $pages = $tightPages;
            }
        }

        if ($pages > 1) {
            // Each copy is numbered on its own.
            PdfPages::number($pdf, $data['invoice']->isDraft() ? 'Draft' : (string) $data['invoice']->invoice_number, (int) $pages);
        }

        return $pdf;
    }

    private static function render(array $data, bool $tight)
    {
        $pdf = Pdf::loadView('invoices.pdf', $data + ['tight' => $tight])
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
