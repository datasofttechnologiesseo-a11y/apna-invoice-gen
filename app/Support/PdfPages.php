<?php

namespace App\Support;

/** "SE/26-27/0011 · Page 1 of 2" in the bottom margin of a PDF with more than one page. */
class PdfPages
{
    /** @param int|null $perCopy pages in one copy, when the file holds several copies of the same document */
    public static function number($pdf, string $name, ?int $perCopy = null): void
    {
        $dom = $pdf->getDomPDF();
        $canvas = $dom->getCanvas();
        $perCopy = $perCopy ?: max(1, (int) $canvas->get_page_count());
        if ($perCopy < 2) {
            return;
        }

        $canvas->page_script(function (int $page, int $total, $canvas, $fontMetrics) use ($perCopy, $name) {
            $text = $name . ' · Page ' . ((($page - 1) % $perCopy) + 1) . ' of ' . $perCopy;
            $font = $fontMetrics->getFont('DejaVu Sans');
            $size = 6.5;
            $width = $fontMetrics->getTextWidth($text, $font, $size);
            // In the bottom margin, clear of the content itself.
            $canvas->text($canvas->get_width() - $width - 34, $canvas->get_height() - 20, $text, $font, $size, [0.35, 0.35, 0.35]);
        });
    }

    /** Lays the PDF out now and numbers it, for a caller that only downloads or streams it. */
    public static function numbered($pdf, string $name)
    {
        $pdf->render();
        self::number($pdf, $name);

        return $pdf;
    }
}
