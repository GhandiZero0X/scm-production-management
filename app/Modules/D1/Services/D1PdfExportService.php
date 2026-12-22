<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Libraries\AppClock;
use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Shared PDF export service for Domain 1 (Sales, Manager SO, Manajemen/Pimpinan)
 * & shared master data exports — styling & kop surat mengikuti PDF Warehouse/Gudang.
 */
final class D1PdfExportService
{
    public const MAX_PDF_ROWS = 1000;

    /**
     * Render tabel laporan/master data ke bytes PDF (A4 Landscape).
     *
     * @param array{
     *   title: string,
     *   subtitle?: string,
     *   division?: string,
     *   filter_label?: string,
     *   headers: list<string>,
     *   rows: list<list<scalar|null>>,
     *   numeric_cols?: list<int>,
     *   mono_cols?: list<int>,
     *   downloader_name?: string,
     *   printed_at?: string,
     *   paper?: string,
     *   orientation?: string,
     *   summary_row?: list<string>|null
     * } $config
     */
    public static function renderTablePdf(array $config): string
    {
        $html        = self::buildHtml($config);
        $paper       = (string) ($config['paper'] ?? 'A4');
        $orientation = (string) ($config['orientation'] ?? 'landscape');

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        $downloader = (string) ($config['downloader_name'] ?? self::resolveDownloaderName());
        $printedAt  = (string) ($config['printed_at'] ?? AppClock::formatDisplayWib(AppClock::nowWib(), 'd/m/Y H:i') . ' WIB');

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();

        $leftText = 'Dicetak oleh: ' . $downloader . ' • ' . $printedAt;
        $canvas->page_text(34, $h - 24, $leftText, $font, 7.2, [0.42, 0.45, 0.50]);
        $canvas->page_text($w - 110, $h - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, [0.42, 0.45, 0.50]);

        return (string) $dompdf->output();
    }

    /**
     * Kembalikan ResponseInterface PDF inline untuk browser preview/download.
     *
     * @param array<string, mixed> $config
     */
    public static function responseInline(ResponseInterface $response, array $config, string $filename): ResponseInterface
    {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?? 'laporan.pdf';
        if (! str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        $pdfBytes = self::renderTablePdf($config);

        return $response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $safeFilename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, max-age=0, must-revalidate')
            ->setBody($pdfBytes);
    }

    public static function resolveDivisionByRole(string $roleCode = ''): string
    {
        $role = strtolower(trim($roleCode !== '' ? $roleCode : (string) (session()->get('role_code') ?? '')));

        return match ($role) {
            'manajemen'  => 'MANAJEMEN & DIREKSI',
            'manager_so' => 'DIVISI PENJUALAN & APPROVAL SO',
            'sales'      => 'DIVISI PENJUALAN & KOMERSIAL',
            'admin_master' => 'DIVISI ADMINISTRASI MASTER DATA',
            default      => 'DIVISI PENJUALAN & KOMERSIAL',
        };
    }

    public static function resolveDownloaderName(): string
    {
        try {
            $name = trim((string) (session()->get('full_name') ?? ''));
            if ($name !== '') {
                return $name;
            }
            $user = trim((string) (session()->get('username') ?? ''));
            if ($user !== '') {
                return $user;
            }
        } catch (\Throwable) {
            // CLI / isolated context
        }

        return 'Sistem';
    }

    public static function resolveLogoDataUri(): string
    {
        $candidates = [];
        if (defined('FCPATH')) {
            $candidates[] = rtrim((string) FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
        }
        if (defined('ROOTPATH')) {
            $candidates[] = rtrim((string) ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
        }

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }
            $bytes = @file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                continue;
            }
            if (function_exists('imagecreatefrompng')) {
                return 'data:image/png;base64,' . base64_encode($bytes);
            }
            break;
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            . '<circle cx="32" cy="32" r="30" fill="#F9B115"/>'
            . '<circle cx="32" cy="32" r="24" fill="#FFF8E6"/>'
            . '<text x="32" y="37" font-family="DejaVu Sans, sans-serif" font-size="16" font-weight="bold" text-anchor="middle" fill="#3E2723">JFN</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, string> $labels
     */
    public static function formatFilterLabel(array $filters, array $labels = []): string
    {
        $parts = [];
        foreach ($filters as $k => $v) {
            if ($v === null || $v === '' || $v === 0 || $v === '0') {
                continue;
            }
            $label   = $labels[$k] ?? ucwords(str_replace('_', ' ', (string) $k));
            $parts[] = $label . ': ' . (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (string) $v);
        }

        return $parts === [] ? 'Semua data (tanpa filter khusus)' : implode(' | ', $parts);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function buildHtml(array $config): string
    {
        $title       = self::esc(strtoupper((string) ($config['title'] ?? 'LAPORAN')));
        $subtitle    = self::esc((string) ($config['subtitle'] ?? 'Ringkasan Data'));
        $division    = self::esc(strtoupper((string) ($config['division'] ?? self::resolveDivisionByRole())));
        $filterLabel = self::esc((string) ($config['filter_label'] ?? 'Semua data (tanpa filter khusus)'));
        $headers     = array_values((array) ($config['headers'] ?? []));
        $rows        = array_values((array) ($config['rows'] ?? []));
        $numericCols = array_flip(array_map('intval', (array) ($config['numeric_cols'] ?? [])));
        $monoCols    = array_flip(array_map('intval', (array) ($config['mono_cols'] ?? [])));
        $summaryRow  = is_array($config['summary_row'] ?? null) ? array_values($config['summary_row']) : null;
        $logoUri     = self::esc(self::resolveLogoDataUri());
        $rowCount    = number_format(count($rows), 0, ',', '.');

        $thHtml = '';
        foreach ($headers as $idx => $h) {
            $cls = isset($numericCols[$idx]) ? ' class="num"' : '';
            $thHtml .= '<th' . $cls . '>' . self::esc((string) $h) . '</th>';
        }

        $bodyHtml = '';
        if ($rows === []) {
            $colspan = max(1, count($headers));
            $bodyHtml = '<tr><td colspan="' . $colspan . '" class="empty-cell">Tidak ada data sesuai filter yang dipilih.</td></tr>';
        } else {
            foreach ($rows as $rIdx => $row) {
                $rowCls = ($rIdx % 2 === 1) ? ' class="zebra"' : '';
                $bodyHtml .= '<tr' . $rowCls . '>';
                $cells = array_values((array) $row);
                foreach ($headers as $cIdx => $_) {
                    $val = $cells[$cIdx] ?? '';
                    $classes = [];
                    if (isset($numericCols[$cIdx])) {
                        $classes[] = 'num';
                    }
                    if (isset($monoCols[$cIdx])) {
                        $classes[] = 'mono';
                    }
                    $clsAttr = $classes !== [] ? ' class="' . implode(' ', $classes) . '"' : '';
                    $bodyHtml .= '<td' . $clsAttr . '>' . self::esc((string) $val) . '</td>';
                }
                $bodyHtml .= '</tr>';
            }
        }

        $summaryHtml = '';
        if ($summaryRow !== null && $summaryRow !== []) {
            $summaryHtml .= '<tr class="summary-row">';
            foreach ($headers as $cIdx => $_) {
                $val = $summaryRow[$cIdx] ?? '';
                $cls = isset($numericCols[$cIdx]) ? ' class="num"' : '';
                $summaryHtml .= '<td' . $cls . '>' . self::esc((string) $val) . '</td>';
            }
            $summaryHtml .= '</tr>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>{$title}</title>
  <style>
    @page { margin: 12mm 12mm 14mm 12mm; }
    * { box-sizing: border-box; }
    body {
      font-family: 'DejaVu Sans', sans-serif;
      color: #1F2937;
      font-size: 7.8px;
      line-height: 1.35;
      margin: 0;
      padding: 0;
    }
    .letterhead {
      width: 100%;
      border-collapse: collapse;
      border-bottom: 2px solid #1F2937;
      padding-bottom: 7px;
      margin-bottom: 9px;
    }
    .letterhead td {
      vertical-align: middle;
      padding: 0 0 7px 0;
    }
    .logo-cell {
      width: 58px;
      padding-right: 10px !important;
    }
    .logo-img {
      width: 48px;
      height: 48px;
      border: 0;
      display: block;
    }
    .company-name {
      font-size: 15px;
      font-weight: bold;
      color: #111827;
      letter-spacing: 0.3px;
      margin: 0 0 2px 0;
    }
    .company-div {
      font-size: 8px;
      font-weight: bold;
      color: #1F2937;
      margin: 0 0 2px 0;
    }
    .company-addr {
      font-size: 7.2px;
      color: #4B5563;
      margin: 0;
    }
    .doc-title-cell {
      text-align: right;
      vertical-align: middle;
      width: 34%;
    }
    .doc-title {
      font-size: 11.5px;
      font-weight: bold;
      color: #111827;
      letter-spacing: 0.25px;
      margin: 0 0 3px 0;
    }
    .doc-sub {
      font-size: 7.8px;
      font-weight: bold;
      color: #C26B0E;
      margin: 0;
    }
    .filter-strip {
      width: 100%;
      background-color: #F3F4F6;
      border: 1px solid #D1D5DB;
      padding: 5px 8px;
      margin-bottom: 9px;
      font-size: 7.4px;
      color: #374151;
    }
    .filter-strip strong {
      color: #111827;
    }
    table.data-table {
      width: 100%;
      border-collapse: collapse;
      table-layout: auto;
    }
    table.data-table thead {
      display: table-header-group;
    }
    table.data-table thead th {
      background-color: #1F2937;
      color: #FFFFFF;
      font-size: 7.2px;
      font-weight: bold;
      text-align: left;
      padding: 6px 5px;
      border: 1px solid #1F2937;
      vertical-align: middle;
    }
    table.data-table tbody td {
      padding: 4.5px 5px;
      border: 1px solid #D1D5DB;
      vertical-align: top;
      font-size: 7.2px;
      color: #1F2937;
      word-wrap: break-word;
    }
    table.data-table tbody tr.zebra td {
      background-color: #F9FAFB;
    }
    table.data-table tbody tr.summary-row td {
      background-color: #FFFBEB;
      font-weight: bold;
      border-top: 1.5px solid #1F2937;
      color: #111827;
    }
    .num {
      text-align: right !important;
      white-space: nowrap;
    }
    .mono {
      font-family: 'DejaVu Sans Mono', monospace;
      font-size: 6.9px;
    }
    .empty-cell {
      text-align: center;
      padding: 16px;
      color: #6B7280;
      font-style: italic;
    }
  </style>
</head>
<body>
  <table class="letterhead">
    <tr>
      <td class="logo-cell">
        <img src="{$logoUri}" alt="Logo PT Jatim Food Nusantara" class="logo-img">
      </td>
      <td>
        <div class="company-name">PT JATIM FOOD NUSANTARA</div>
        <div class="company-div">MANUFACTURING &amp; SUPPLY CHAIN MANAGEMENT &mdash; {$division}</div>
        <div class="company-addr">Kawasan Industri Sidoarjo, Jawa Timur, Indonesia &bull; Telp. (031) 890-XXXX &bull; Email: operasional@jatimfoodnusantara.co.id</div>
      </td>
      <td class="doc-title-cell">
        <div class="doc-title">{$title}</div>
        <div class="doc-sub">{$subtitle} &bull; {$rowCount} Baris</div>
      </td>
    </tr>
  </table>

  <div class="filter-strip">
    <strong>Filter Aktif:</strong> {$filterLabel}
  </div>

  <table class="data-table">
    <thead>
      <tr>{$thHtml}</tr>
    </thead>
    <tbody>
      {$bodyHtml}
      {$summaryHtml}
    </tbody>
  </table>
</body>
</html>
HTML;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
