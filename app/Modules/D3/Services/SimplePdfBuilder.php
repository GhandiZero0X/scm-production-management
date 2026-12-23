<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Dompdf-backed PDF generator for D3 tabular reports and master lists (matching D2 convention).
 */
class SimplePdfBuilder
{
    /**
     * @param string             $title
     * @param string             $subtitle
     * @param list<string>       $headers
     * @param list<list<string>> $rows
     * @param list<int|float>|null   $colWidths
     * @param list<string>       $summaryLines
     */
    public static function buildTablePdf(
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        ?array $colWidths = null,
        array $summaryLines = [],
        string $orientation = 'landscape'
    ): string {
        $html = self::renderTableHtml($title, $subtitle, $headers, $rows, $colWidths, $summaryLines);

        return self::renderDompdf($html, $orientation);
    }

    public static function renderDompdf(string $html, string $orientation = 'landscape'): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();
        $y      = $h - 24;
        $color  = [0.39, 0.45, 0.55];
        $nowStr = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i:s') . ' WIB';

        $canvas->line(28, $y - 5, $w - 28, $y - 5, [0.80, 0.84, 0.88], 0.5);
        $canvas->page_text(28, $y, 'Dicetak pada: ' . $nowStr, $font, 7.2, $color);
        $canvas->page_text($w - 110, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, $color);

        return $dompdf->output();
    }

    /**
     * @param list<string>       $headers
     * @param list<list<string>> $rows
     * @param list<int|float>|null   $colWidths
     * @param list<string>       $summaryLines
     */
    private static function renderTableHtml(
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        ?array $colWidths,
        array $summaryLines
    ): string {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $totalWeight = '0.0000';
        if ($colWidths !== null && count($colWidths) === count($headers)) {
            foreach ($colWidths as $weight) {
                $totalWeight = bcadd($totalWeight, is_numeric($weight) ? (string) $weight : '0', 4);
            }
        }
        $ths = '';
        foreach ($headers as $idx => $head) {
            $widthAttr = '';
            if (bccomp($totalWeight, '0.0000', 4) > 0) {
                $weight = is_numeric($colWidths[$idx]) ? (string) $colWidths[$idx] : '0';
                $pct    = bcdiv(bcmul($weight, '100', 4), $totalWeight, 2);
                $widthAttr = ' style="width:' . $pct . '%"';
            }
            $ths .= '<th' . $widthAttr . '>' . $esc($head) . '</th>';
        }

        $trs = '';
        if ($rows === []) {
            $trs = '<tr><td colspan="' . max(1, count($headers)) . '" style="text-align:center;color:#6B645C;padding:12px;">Tidak ada data untuk ditampilkan.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $trs .= '<tr>';
                foreach ($headers as $idx => $_) {
                    $trs .= '<td>' . $esc((string) ($row[$idx] ?? '')) . '</td>';
                }
                $trs .= '</tr>';
            }
        }

        $summaryHtml = '';
        if ($summaryLines !== []) {
            $summaryHtml = '<div class="summary">' . implode(' &nbsp;|&nbsp; ', array_map($esc, $summaryLines)) . '</div>';
        }

        $printedAt = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i:s') . ' WIB';
        $sharedDir = defined('APPPATH')
            ? rtrim((string) APPPATH, '/\\') . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'pdf' . DIRECTORY_SEPARATOR
            : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'pdf' . DIRECTORY_SEPARATOR;

        $stylesHtml = self::renderPartial($sharedDir . '_official_styles.php', [
            'pageSize'     => 'A4 landscape',
            'pageMargin'   => '10mm 10mm 14mm 10mm',
            'baseFontSize' => '8pt',
        ]);
        $letterheadHtml = self::renderPartial($sharedDir . '_official_letterhead.php', [
            'divisionName' => 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI PPIC & PRODUKSI',
            'docTitle'     => strtoupper($title),
            'docSubtitle'  => $subtitle,
        ]);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>{$esc($title)} — PT Jatim Food Nusantara</title>
{$stylesHtml}
<style>
  .summary { font-size: 7.5pt; color: #334155; background: #F8FAFC; border: 1px solid #CBD5E1; padding: 5px 8px; border-radius: 2px; margin-bottom: 8px; }
  .data-table { width: 100%; border-collapse: collapse; }
  .data-table thead { display: table-header-group; }
  .data-table th { background: #1E293B; color: #FFFFFF; font-weight: bold; text-align: left; padding: 5px 6px; border: 1px solid #334155; font-size: 7.5pt; }
  .data-table td { padding: 4.5px 6px; border: 1px solid #CBD5E1; font-size: 7.5pt; vertical-align: top; }
  .data-table tbody tr:nth-child(even) td { background: #F8FAFC; }
  .data-table tr { page-break-inside: avoid; }
</style>
</head>
<body>
  {$letterheadHtml}
  {$summaryHtml}
  <table class="data-table">
    <thead><tr>{$ths}</tr></thead>
    <tbody>{$trs}</tbody>
  </table>
</body>
</html>
HTML;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function renderPartial(string $path, array $data = []): string
    {
        if (! is_file($path)) {
            return '';
        }
        ob_start();
        $render = static function (string $__path, array $__data): void {
            extract($__data, EXTR_SKIP);
            require $__path;
        };
        $render($path, $data);

        return (string) ob_get_clean();
    }
}
