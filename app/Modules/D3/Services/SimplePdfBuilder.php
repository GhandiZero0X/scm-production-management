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

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 16mm 14mm 16mm 14mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5px; color: #2B2622; margin: 0; }
  .header { border-bottom: 2px solid #E07A15; padding-bottom: 8px; margin-bottom: 10px; }
  .company { font-size: 9px; font-weight: bold; color: #E07A15; text-transform: uppercase; letter-spacing: 0.5px; }
  h1 { font-size: 14px; margin: 2px 0 4px 0; color: #1F1B18; }
  .subtitle { font-size: 9px; color: #6B645C; margin: 0; }
  .summary { font-size: 8.5px; color: #4A433D; background: #FBF8F3; border: 1px solid #E6DFD3; padding: 6px 8px; border-radius: 4px; margin-bottom: 10px; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #F5F1EA; color: #2B2622; font-weight: bold; text-align: left; padding: 6px 7px; border: 1px solid #DDD5C7; font-size: 8.5px; }
  td { padding: 5px 7px; border: 1px solid #E8E2D7; font-size: 8.5px; vertical-align: top; }
  tr:nth-child(even) td { background: #FCFBF8; }
  .footer { margin-top: 10px; font-size: 8px; color: #7C746B; text-align: right; }
</style>
</head>
<body>
  <div class="header">
    <div class="company">PT Jatim Food Nusantara - SCM &amp; Production (D3)</div>
    <h1>{$esc($title)}</h1>
    <p class="subtitle">{$esc($subtitle)}</p>
  </div>
  {$summaryHtml}
  <table>
    <thead><tr>{$ths}</tr></thead>
    <tbody>{$trs}</tbody>
  </table>
  <div class="footer">Dicetak pada: {$esc($printedAt)}</div>
</body>
</html>
HTML;
    }
}
