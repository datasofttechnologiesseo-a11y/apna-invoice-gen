<?php

namespace App\Support;

/**
 * Sets a document in the largest type that does not cost it a page.
 *
 * Most bills have a few lines and half a sheet to spare, so they are set
 * large and easy to read. A longer one steps down one size at a time, and
 * only as far as it must to stay on the fewest sheets it can.
 */
class PdfFit
{
    /** Largest first. The templates turn these names into type sizes. */
    public const SIZES = ['large', 'medium', 'normal', 'tight'];

    /**
     * @param callable(string $size): object $render lays the document out (one copy) in the given size
     * @return array{0: object, 1: string, 2: int} the PDF, its size and its pages
     */
    public static function best(callable $render): array
    {
        $pdf = $render('large');
        $pages = self::pages($pdf);
        if ($pages === 1) {
            return [$pdf, 'large', 1];
        }

        // The tightest setting tells the fewest pages this content can take.
        $tight = $render('tight');
        $fewest = self::pages($tight);
        if ($fewest >= $pages) {
            return [$pdf, 'large', $pages];
        }
        foreach (['medium', 'normal'] as $size) {
            $try = $render($size);
            if (self::pages($try) <= $fewest) {
                return [$try, $size, self::pages($try)];
            }
        }

        return [$tight, 'tight', $fewest];
    }

    public static function pages($pdf): int
    {
        return max(1, (int) $pdf->getDomPDF()->getCanvas()->get_page_count());
    }
}
