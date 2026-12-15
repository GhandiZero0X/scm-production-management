<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

/**
 * Lightweight pure-PHP PDF 1.4 generator for D3 tabular reports and master lists.
 * Produces valid downloadable application/pdf documents without external dependencies.
 */
class SimplePdfBuilder
{
    private const PAGE_WIDTH  = 841.89; // A4 Landscape width in pt
    private const PAGE_HEIGHT = 595.28; // A4 Landscape height in pt
    private const MARGIN_X    = 36.0;
    private const MARGIN_TOP  = 40.0;
    private const MARGIN_BOT  = 36.0;

    /**
     * @param string            $title
     * @param string            $subtitle
     * @param list<string>      $headers
     * @param list<list<string>> $rows
     * @param list<float>|null  $colWidths Relative weights or fixed widths summing to content width
     * @param list<string>      $summaryLines
     */
    public static function buildTablePdf(
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        ?array $colWidths = null,
        array $summaryLines = []
    ): string {
        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $widths       = self::normalizeWidths($headers, $colWidths, $contentWidth);

        $pages   = [];
        $stream  = '';
        $y       = self::PAGE_HEIGHT - self::MARGIN_TOP;

        $drawHeaderBlock = static function () use (&$stream, &$y, $title, $subtitle, $summaryLines): void {
            $stream .= "BT\n/F2 14 Tf\n" . self::MARGIN_X . ' ' . sprintf('%.2F', $y) . " Td\n(" . self::esc($title) . ") Tj\nET\n";
            $y -= 16;
            if ($subtitle !== '') {
                $stream .= "BT\n/F1 9 Tf\n0.35 0.35 0.35 rg\n" . self::MARGIN_X . ' ' . sprintf('%.2F', $y) . " Td\n(" . self::esc($subtitle) . ") Tj\n0 0 0 rg\nET\n";
                $y -= 14;
            }
            foreach ($summaryLines as $line) {
                $stream .= "BT\n/F1 8.5 Tf\n0.25 0.25 0.25 rg\n" . self::MARGIN_X . ' ' . sprintf('%.2F', $y) . " Td\n(" . self::esc($line) . ") Tj\n0 0 0 rg\nET\n";
                $y -= 12;
            }
            $y -= 6;
        };

        $drawTableHeader = static function () use (&$stream, &$y, $headers, $widths, $contentWidth): void {
            $rowH = 20.0;
            $stream .= sprintf("0.95 0.93 0.89 rg\n%.2F %.2F %.2F %.2F re f\n0 0 0 rg\n", self::MARGIN_X, $y - $rowH, $contentWidth, $rowH);
            $stream .= sprintf("0.80 0.78 0.74 RG\n0.5 w\n%.2F %.2F %.2F %.2F re S\n", self::MARGIN_X, $y - $rowH, $contentWidth, $rowH);
            $x = self::MARGIN_X;
            foreach ($headers as $idx => $head) {
                $w    = $widths[$idx];
                $text = self::fitText($head, $w - 8, 8.0);
                $stream .= "BT\n/F2 8 Tf\n" . sprintf('%.2F %.2F', $x + 4, $y - 13) . " Td\n(" . self::esc($text) . ") Tj\nET\n";
                $x += $w;
            }
            $y -= $rowH;
        };

        $drawHeaderBlock();
        $drawTableHeader();

        $rowH = 18.0;
        if ($rows === []) {
            $stream .= "BT\n/F1 8.5 Tf\n" . sprintf('%.2F %.2F', self::MARGIN_X + 4, $y - 13) . " Td\n(Tidak ada data untuk ditampilkan.) Tj\nET\n";
            $y -= $rowH;
        } else {
            foreach ($rows as $rowIdx => $row) {
                if ($y - $rowH < self::MARGIN_BOT + 18) {
                    $pages[] = $stream;
                    $stream  = '';
                    $y       = self::PAGE_HEIGHT - self::MARGIN_TOP;
                    $drawTableHeader();
                }

                if ($rowIdx % 2 === 1) {
                    $stream .= sprintf("0.985 0.982 0.975 rg\n%.2F %.2F %.2F %.2F re f\n0 0 0 rg\n", self::MARGIN_X, $y - $rowH, $contentWidth, $rowH);
                }
                $stream .= sprintf("0.88 0.86 0.83 RG\n0.4 w\n%.2F %.2F m %.2F %.2F l S\n", self::MARGIN_X, $y - $rowH, self::MARGIN_X + $contentWidth, $y - $rowH);

                $x = self::MARGIN_X;
                foreach ($headers as $idx => $_) {
                    $w    = $widths[$idx];
                    $cell = (string) ($row[$idx] ?? '');
                    $text = self::fitText($cell, $w - 8, 8.0);
                    $stream .= "BT\n/F1 8 Tf\n" . sprintf('%.2F %.2F', $x + 4, $y - 12) . " Td\n(" . self::esc($text) . ") Tj\nET\n";
                    $x += $w;
                }
                $y -= $rowH;
            }
        }

        $pages[] = $stream;

        return self::assemblePdf($pages);
    }

    /**
     * @param list<string>     $headers
     * @param list<float>|null $colWidths
     * @return list<float>
     */
    private static function normalizeWidths(array $headers, ?array $colWidths, float $totalWidth): array
    {
        $count = max(1, count($headers));
        if ($colWidths === null || count($colWidths) !== $count) {
            return array_fill(0, $count, $totalWidth / $count);
        }
        $sum = array_sum($colWidths);
        if ($sum <= 0) {
            return array_fill(0, $count, $totalWidth / $count);
        }

        return array_map(static fn (float $w): float => ($w / $sum) * $totalWidth, $colWidths);
    }

    private static function fitText(string $text, float $maxWidthPt, float $fontSize): string
    {
        $clean   = preg_replace('/\s+/', ' ', trim(self::toAscii($text))) ?? '';
        $avgChar = $fontSize * 0.52;
        $maxLen  = max(3, (int) floor($maxWidthPt / $avgChar));
        if (strlen($clean) <= $maxLen) {
            return $clean;
        }

        return substr($clean, 0, max(1, $maxLen - 3)) . '...';
    }

    private static function toAscii(string $text): string
    {
        $replaced = str_replace(['–', '—', '•', '≤', '≥', '×', '÷'], ['-', '-', '-', '<=', '>=', 'x', '/'], $text);
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $replaced);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', ' ', $replaced);
    }

    private static function esc(string $text): string
    {
        $ascii = self::toAscii($text);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    /** @param list<string> $pageStreams */
    private static function assemblePdf(array $pageStreams): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font Regular, 4: Font Bold
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

        $pageIds = [];
        $nextId  = 5;
        $total   = count($pageStreams);

        foreach ($pageStreams as $idx => $content) {
            $pageNumText = sprintf('Halaman %d / %d  |  Dicetak: %s WIB', $idx + 1, $total, date('d/m/Y H:i'));
            $content    .= "BT\n/F1 7.5 Tf\n0.45 0.45 0.45 rg\n" . self::MARGIN_X . " 18 Td\n(" . self::esc($pageNumText) . ") Tj\n0 0 0 rg\nET\n";

            $contentId = $nextId++;
            $pageId    = $nextId++;
            $pageIds[] = $pageId . ' 0 R';

            $objects[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objects[$pageId]    = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentId
            );
        }

        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageIds) . "] /Count " . count($pageIds) . " >>";
        ksort($objects);

        $pdf     = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf         .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId      = max(array_keys($objects));
        $pdf       .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf       .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";

        return $pdf;
    }
}
