<?php

namespace App\Services;

use App\Support\PdfPages;
use App\Support\SafeExport;
use App\Reports\Report;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns any Report into the four formats an Indian business and its CA
 * expect from every list: Excel (real .xlsx, numbers as numbers in lakh/crore
 * grouping), CSV (UTF-8 with BOM so Excel shows ₹ correctly), PDF and a
 * print-ready page.
 */
class ReportExporter
{
    /** Excel number format with Indian grouping: 1,23,45,678.90 */
    private const INR_FORMAT = '[>=10000000]##\,##\,##\,##0.00;[>=100000]##\,##\,##0.00;##,##0.00';
    private const QTY_FORMAT = '#,##0.###';

    /**
     * What the on-screen report shows (web page and mobile app): the first
     * $limit rows, and totals that cover every row, not just the ones shown.
     *
     * @return array{columns: array, rows: array, totals: ?array, truncated: bool}
     */
    public function screen(Report $report, int $limit): array
    {
        $rows = [];
        $truncated = false;
        foreach ($report->rows() as $row) {
            if (count($rows) >= $limit) {
                $truncated = true;
                break;
            }
            $rows[] = $row;
        }
        $columns = $report->columns();
        $totals = null;
        if (collect($columns)->contains(fn ($c) => ! empty($c['total']))) {
            $totals = $this->totals($columns, $truncated ? $this->materialise($report) : $rows) ?? [];
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'truncated' => $truncated];
    }

    public function xlsx(Report $report): StreamedResponse
    {
        $columns = $report->columns();
        $rows = $this->materialise($report);
        $totals = $this->totals($columns, $rows);

        return response()->streamDownload(function () use ($report, $columns, $rows, $totals) {
            $options = new Options();
            // Prints as a CA would set it: A4, one page wide, headings on every sheet.
            $options->setPageSetup(new PageSetup($report->landscape() ? PageOrientation::LANDSCAPE : PageOrientation::PORTRAIT, PaperSize::A4, 0, 1));
            $options->setPageMargin(new PageMargin(0.5, 0.4, 0.5, 0.4));
            $options->setHeaderFooter(new HeaderFooter(null, htmlspecialchars('&L' . str_replace('&', '&&', $report->title()) . '&RPage &P of &N', ENT_XML1)));
            foreach ($columns as $i => $col) {
                $width = $this->columnWidth($col);
                if (($col['type'] ?? 'text') === 'money') {
                    // Wide enough for the largest figure, or Excel shows ######.
                    $largest = max(array_map(fn ($r) => strlen(inr_col((float) ($r[$col['key']] ?? 0))), array_merge($rows, $totals ? [$totals] : [], [[]])));
                    $width = max(13, $largest + 3);
                }
                $options->setColumnWidth($width, $i + 1);
            }
            $last = max(0, count($columns) - 1);
            $options->mergeCells(0, 1, $last, 1);
            $options->mergeCells(0, 2, $last, 2);
            $options->mergeCells(0, 3, $last, 3);

            $writer = new Writer($options);
            $file = tempnam(sys_get_temp_dir(), 'report-');
            $writer->openToFile($file);
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $report->title()), 0, 31));
            $sheet->setSheetView((new SheetView())->setFreezeRow(6));
            $sheet->setPrintTitleRows('$5:$5');
            if ($rows) {
                $sheet->setAutoFilter(new AutoFilter(0, 5, $last, 5 + count($rows)));
            }

            $company = $report->company();
            $writer->addRow(SafeExport::row([$report->title()], (new Style())->setFontBold()->setFontSize(14)));
            $writer->addRow(SafeExport::row([$company->name . ($company->gstin ? '  ·  GSTIN ' . $company->gstin : '')], (new Style())->setFontBold()));
            $writer->addRow(SafeExport::row([$report->subtitle() . '  ·  Generated ' . now()->format('d M Y, h:i A')], (new Style())->setFontColor('555555')));
            $writer->addRow(SafeExport::row([]));

            $head = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('167C88');
            // Amounts sit on the right, and so do their headings.
            $headRight = (clone $head)->setCellAlignment(CellAlignment::RIGHT);
            $writer->addRow(new Row(array_map(
                fn ($col) => SafeExport::cell($col['label'], in_array($col['type'] ?? 'text', ['money', 'qty', 'number', 'percent'], true) ? $headRight : $head),
                array_values($columns),
            )));

            $styles = $this->columnStyles($columns);
            foreach ($rows as $row) {
                $cells = [];
                foreach ($columns as $i => $col) {
                    $cells[] = SafeExport::cell($this->cellValue($col, $row[$col['key']] ?? null), $styles[$i]);
                }
                $writer->addRow(new Row($cells));
            }

            if ($totals !== null) {
                $cells = [];
                foreach ($columns as $i => $col) {
                    $value = $i === 0 ? 'Total' : (array_key_exists($col['key'], $totals) ? $totals[$col['key']] : '');
                    $style = (clone $styles[$i])->setFontBold();
                    $cells[] = SafeExport::cell($value, $style);
                }
                $writer->addRow(new Row($cells));
            }

            $writer->close();
            $this->quoteSheetName($file, $sheet->getName());
            readfile($file);
            @unlink($file);
        }, $report->filename() . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * The writer names the heading rows to repeat as Sales Register!$5:$5.
     * A sheet name with a space must be quoted there, or Excel calls the
     * file damaged.
     */
    private function quoteSheetName(string $file, string $name): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            return;
        }
        $escaped = htmlspecialchars($name, ENT_QUOTES | ENT_XML1);
        $xml = (string) $zip->getFromName('xl/workbook.xml');
        $quoted = "'" . str_replace(['&apos;', '&#039;'], ["''", "''"], $escaped) . "'";
        $fixed = preg_replace('/(<definedName name="_xlnm\.Print_Titles"[^>]*>)[^<]*!(\$)/', '$1' . addcslashes($quoted, '\\$') . '!$2', $xml);
        if ($fixed && $fixed !== $xml) {
            $zip->addFromString('xl/workbook.xml', $fixed);
        }
        $zip->close();
    }

    public function csv(Report $report): StreamedResponse
    {
        $columns = $report->columns();
        $rows = $this->materialise($report);
        $totals = $this->totals($columns, $rows);

        return response()->streamDownload(function () use ($report, $columns, $rows, $totals) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            csv_put($out, [$report->title()]);
            csv_put($out, [$report->company()->name . ($report->company()->gstin ? ' (GSTIN: ' . $report->company()->gstin . ')' : '')]);
            csv_put($out, [$report->subtitle()]);
            csv_put($out, []);
            csv_put($out, array_column($columns, 'label'));
            foreach ($rows as $row) {
                csv_put($out, array_map(fn ($col) => $this->plainValue($col, $row[$col['key']] ?? null), $columns));
            }
            if ($totals !== null) {
                $line = [];
                foreach ($columns as $i => $col) {
                    $line[] = $i === 0 ? 'Total' : (array_key_exists($col['key'], $totals) ? number_format($totals[$col['key']], 2, '.', '') : '');
                }
                csv_put($out, $line);
            }
            fclose($out);
        }, $report->filename() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(Report $report): Response
    {
        $pdf = Pdf::loadView('reports.pdf', $this->viewData($report))
            ->setPaper('A4', $report->landscape() ? 'landscape' : 'portrait');

        // A loose second sheet still says whose report it is.
        return PdfPages::numbered($pdf, $report->company()->name . ' · ' . $report->title() . ' · ' . $report->subtitle())
            ->download($report->filename() . '.pdf');
    }

    public function print(Report $report): View
    {
        return view('reports.print', $this->viewData($report));
    }

    // ------------------------------------------------------------------

    private function viewData(Report $report): array
    {
        $rows = $this->materialise($report);
        // On paper a column nobody used (cess, for most businesses) only takes room.
        $columns = array_values(array_filter($report->columns(), fn ($col) => empty($col['optional'])
            || collect($rows)->contains(fn ($r) => abs((float) ($r[$col['key']] ?? 0)) > 0.004)));

        return [
            'report' => $report,
            'company' => $report->company(),
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $this->totals($columns, $rows),
            'fmt' => fn (array $col, mixed $value) => $this->displayValue($col, $value),
        ];
    }

    private function materialise(Report $report): array
    {
        $rows = [];
        foreach ($report->rows() as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** Sum of every column flagged total => true, or null when none are. */
    private function totals(array $columns, array $rows): ?array
    {
        $totals = [];
        foreach ($columns as $col) {
            if (! empty($col['total'])) {
                $totals[$col['key']] = round(array_sum(array_map(fn ($r) => (float) ($r[$col['key']] ?? 0), $rows)), 2);
            }
        }

        return $totals ?: null;
    }

    private function columnStyles(array $columns): array
    {
        return array_map(function ($col) {
            $style = new Style();
            return match ($col['type'] ?? 'text') {
                'money' => $style->setFormat(self::INR_FORMAT),
                'qty' => $style->setFormat(self::QTY_FORMAT),
                'number' => $style->setFormat('0'),
                // General keeps 18 as "18%" and 2.5 as "2.5%" ("0.##" left "18.%").
                'percent' => $style->setFormat('General"%"'),
                // A real date: sorts by date and filters by month in Excel.
                'date' => $style->setFormat('dd-mm-yyyy'),
                'datetime' => $style->setFormat('dd-mm-yyyy hh:mm AM/PM'),
                default => $style,
            };
        }, $columns);
    }

    private function columnWidth(array $col): float
    {
        return match ($col['type'] ?? 'text') {
            'money' => 15,
            'qty', 'number', 'percent' => 10,
            'date' => 12,
            'datetime' => 21,
            default => (float) ($col['width'] ?? max(12, min(40, mb_strlen($col['label']) + 6))),
        };
    }

    /** Real numbers for Excel so totals and formulas work. */
    private function cellValue(array $col, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($col['type'] ?? 'text') {
            'money', 'qty', 'percent' => (float) $value,
            'number' => (int) $value,
            'date' => $value instanceof \DateTimeInterface ? new \DateTimeImmutable($value->format('Y-m-d')) : (string) $value,
            'datetime' => $value instanceof \DateTimeInterface ? new \DateTimeImmutable($value->format('Y-m-d H:i:s')) : (string) $value,
            default => (string) $value,
        };
    }

    private function plainValue(array $col, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($col['type'] ?? 'text') {
            'money' => number_format((float) $value, 2, '.', ''),
            'qty' => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.'),
            'number' => (string) (int) $value,
            'percent' => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'),
            'date' => $value instanceof \DateTimeInterface ? $value->format('d-m-Y') : (string) $value,
            'datetime' => $value instanceof \DateTimeInterface ? $value->format('d-m-Y h:i A') : (string) $value,
            default => (string) $value,
        };
    }

    /** What the PDF and print page show: Indian grouping, ₹-free figures. */
    public function displayValue(array $col, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($col['type'] ?? 'text') {
            'money' => inr_col((float) $value),
            'qty' => rtrim(rtrim(number_format((float) $value, 3), '0'), '.'),
            'number' => number_format((int) $value),
            'percent' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.') . '%',
            'date' => $value instanceof \DateTimeInterface ? $value->format('d M Y') : (string) $value,
            'datetime' => $value instanceof \DateTimeInterface ? $value->format('d M Y, h:i A') : (string) $value,
            default => (string) $value,
        };
    }
}
