<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Libraries\AppClock;
use App\Services\DocumentQrSignatureService;
use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Shared PDF export service for Domain 1 (Sales, Manager Sales, Manajemen/Pimpinan)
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
            'manager_sales' => 'DIVISI PENJUALAN & APPROVAL SO',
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

    /**
     * Render bytes PDF detail satu Sales Order (Reguler atau Reject).
     *
     * @param array<string, mixed> $order
     */
    public static function renderSalesOrderDetailBytes(array $order): string
    {
        $html = self::buildSalesOrderDetailHtml($order);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $downloader = self::resolveDownloaderName();
        $printedAt  = AppClock::formatDisplayWib(AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();

        $canvas->page_text(34, $h - 24, 'Dicetak oleh: ' . $downloader . ' • ' . $printedAt, $font, 7.2, [0.42, 0.45, 0.50]);
        $canvas->page_text($w - 110, $h - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, [0.42, 0.45, 0.50]);

        return (string) $dompdf->output();
    }

    /**
     * Kembalikan ResponseInterface inline dari bytes PDF yang sudah dirender/diarsipkan.
     */
    public static function streamInlinePdfBytes(
        ResponseInterface $response,
        string $pdfBytes,
        string $filename
    ): ResponseInterface {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?? 'dokumen.pdf';
        if (! str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        return $response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $safeFilename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, max-age=0, must-revalidate')
            ->setBody($pdfBytes);
    }

    /**
     * Render detail satu Sales Order (Reguler atau Reject) ke PDF A4 Portrait dengan kop surat resmi.
     *
     * @param array<string, mixed> $order
     */
    public static function responseSalesOrderDetail(
        ResponseInterface $response,
        array $order,
        string $filename
    ): ResponseInterface {
        return self::streamInlinePdfBytes($response, self::renderSalesOrderDetailBytes($order), $filename);
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function buildSalesOrderDetailHtml(array $order): string
    {
        $logoUri   = self::esc(self::resolveLogoDataUri());
        $division  = self::esc(self::resolveDivisionByRole());
        $soNumber  = self::esc((string) ($order['so_number'] ?? '-'));
        $soType    = strtoupper((string) ($order['so_type'] ?? 'REGULER'));
        $isReject  = $soType === 'REJECT';
        $status    = self::esc((string) ($order['status'] ?? 'Draft'));
        $soDate    = ! empty($order['so_date']) ? AppClock::formatDisplayWib((string) $order['so_date'], 'd/m/Y') : '-';
        $zone      = self::esc(strtoupper((string) ($order['hpp_zone'] ?? ($isReject ? '-' : 'AMAN'))));
        $apprLevel = self::esc(strtoupper((string) ($order['approval_level'] ?? '-')));

        $custCode  = self::esc((string) ($order['customer_code'] ?? '-'));
        $custName  = self::esc((string) ($order['customer_name'] ?? '-'));
        $address   = self::esc((string) ($order['shipping_address'] ?? '-'));
        $createdBy = self::esc((string) ($order['created_by_name'] ?? '-'));
        $apprBy    = self::esc((string) ($order['approved_by_name'] ?? '-'));
        $apprAt    = ! empty($order['approved_at']) ? AppClock::formatDisplayWib((string) $order['approved_at'], 'd/m/Y H:i') . ' WIB' : '-';

        $grossAmt  = 'Rp ' . number_format((float) ($order['gross_amount'] ?? 0), 0, ',', '.');
        $discAmt   = 'Rp ' . number_format((float) ($order['total_discount_amount'] ?? 0), 0, ',', '.');
        $netAmt    = 'Rp ' . number_format((float) ($order['net_amount'] ?? 0), 0, ',', '.');

        $fmtRp = static fn($v): string => 'Rp ' . number_format((float) $v, 0, ',', '.');

        $itemsHtml = '';
        $items = is_array($order['items'] ?? null) ? $order['items'] : [];
        foreach ($items as $idx => $it) {
            $no       = $idx + 1;
            $code     = self::esc((string) ($it['item_code'] ?? '-'));
            $name     = self::esc((string) ($it['item_name'] ?? '-'));
            $unit     = self::esc((string) ($it['unit_code'] ?? 'PCS'));
            $factor   = number_format((float) ($it['conversion_factor_snapshot'] ?? 1), 0, ',', '.');
            $qtyOrd   = number_format((float) ($it['qty_ordered'] ?? 0), 0, ',', '.');
            $qtyOrdB  = number_format((float) ($it['qty_ordered_base'] ?? 0), 0, ',', '.');
            $qtyDel   = number_format((float) ($it['qty_delivered'] ?? 0), 0, ',', '.');
            $normP    = $fmtRp($it['base_unit_price'] ?? 0);
            $discP    = $fmtRp($it['tiered_discount_amount'] ?? 0);
            $netP     = $fmtRp($it['net_unit_price'] ?? 0);
            $subNet   = $fmtRp($it['subtotal_net'] ?? 0);
            $itemZone = self::esc($isReject ? 'WH-DEFECT' : strtoupper((string) ($it['hpp_zone'] ?? 'AMAN')));
            $zebra    = ($idx % 2 === 1) ? ' class="zebra"' : '';

            $itemsHtml .= <<<ROW
            <tr{$zebra}>
              <td class="center">{$no}</td>
              <td><strong>{$code}</strong><br><span class="muted">{$name}</span></td>
              <td class="center">{$unit}<br><span class="muted">@{$factor} PCS</span></td>
              <td class="num">{$qtyOrd}<br><span class="muted">{$qtyOrdB} PCS</span></td>
              <td class="num">{$qtyDel}</td>
              <td class="num">{$normP}</td>
              <td class="num">{$discP}</td>
              <td class="num">{$netP}</td>
              <td class="num"><strong>{$subNet}</strong></td>
              <td class="center">{$itemZone}</td>
            </tr>
ROW;
        }

        if ($itemsHtml === '') {
            $itemsHtml = '<tr><td colspan="10" class="center muted" style="padding:12px;">Tidak ada item pada Sales Order ini.</td></tr>';
        }

        // Info Kredit / Non-Profit / Jaminan (bila ada)
        $govRows = '';
        $hasCredit = ($order['credit_limit_snapshot'] ?? null) !== null || ($order['credit_exposure_snapshot'] ?? null) !== null;
        if ($hasCredit) {
            $govRows .= '<tr>'
                . '<td width="25%"><span class="lbl">Batas Kredit (Snapshot)</span><br><strong>' . $fmtRp($order['credit_limit_snapshot'] ?? 0) . '</strong></td>'
                . '<td width="25%"><span class="lbl">Eksposur (Snapshot)</span><br><strong>' . $fmtRp($order['credit_exposure_snapshot'] ?? 0) . '</strong></td>'
                . '<td width="25%"><span class="lbl">Tunggakan DO</span><br><strong>' . $fmtRp($order['arrears_amount_snapshot'] ?? 0) . '</strong></td>'
                . '<td width="25%"><span class="lbl">Kebutuhan Jaminan Min.</span><br><strong>' . $fmtRp($order['required_guarantee_amount'] ?? 0) . '</strong></td>'
                . '</tr>';
        }
        if (! empty($order['non_profit_reason'])) {
            $npReason = self::esc((string) $order['non_profit_reason']);
            $npNotes  = self::esc((string) ($order['non_profit_notes'] ?? '-'));
            $govRows .= '<tr><td colspan="4"><span class="lbl">Alasan Non-Profit (Di Bawah HPP):</span> <strong>' . $npReason . '</strong> &mdash; ' . $npNotes . '</td></tr>';
        }
        if (! empty($order['settlement_option'])) {
            $opt   = self::esc((string) $order['settlement_option']);
            $gInfo = '';
            if ($opt === 'JAMINAN') {
                $gInfo = ' &bull; ' . self::esc((string) ($order['guarantee_type'] ?? 'DP'))
                    . ' ' . $fmtRp($order['guarantee_value'] ?? 0)
                    . (! empty($order['guarantee_doc_number']) ? ' &bull; Ref: ' . self::esc((string) $order['guarantee_doc_number']) : '')
                    . ' &bull; Status: <strong>' . self::esc((string) ($order['guarantee_status'] ?? 'AKTIF')) . '</strong>';
            }
            $govRows .= '<tr><td colspan="4"><span class="lbl">Opsi Penyelesaian Kredit:</span> <strong>' . $opt . '</strong>' . $gInfo . '</td></tr>';
        }

        $govBoxHtml = $govRows !== ''
            ? '<table class="meta-box" style="margin-top:8px;">' . $govRows . '</table>'
            : '';

        $qrCreatorSo = DocumentQrSignatureService::renderPdfSignatureHtml(
            'sales_orders',
            (int) ($order['id'] ?? 0),
            'CREATOR',
            ! empty($order['created_by']) ? (int) $order['created_by'] : null,
            ! empty($order['created_at']) ? (string) $order['created_at'] : null,
            (string) ($order['so_number'] ?? ''),
            (string) ($order['status'] ?? '')
        );
        $qrApprovedSo = DocumentQrSignatureService::renderPdfSignatureHtml(
            'sales_orders',
            (int) ($order['id'] ?? 0),
            'APPROVED',
            ! empty($order['approved_by']) ? (int) $order['approved_by'] : null,
            ! empty($order['approved_at']) ? (string) $order['approved_at'] : null,
            (string) ($order['so_number'] ?? ''),
            (string) ($order['status'] ?? '')
        );

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Sales Order {$soNumber}</title>
  <style>
    @page { margin: 12mm 12mm 15mm 12mm; }
    * { box-sizing: border-box; }
    body {
      font-family: 'DejaVu Sans', sans-serif;
      color: #1F2937;
      font-size: 8px;
      line-height: 1.4;
      margin: 0;
      padding: 0;
    }
    .letterhead {
      width: 100%;
      border-collapse: collapse;
      border-bottom: 2px solid #1F2937;
      margin-bottom: 10px;
    }
    .letterhead td { vertical-align: middle; padding: 0 0 8px 0; }
    .logo-cell { width: 58px; padding-right: 10px !important; }
    .logo-img { width: 48px; height: 48px; border: 0; display: block; }
    .company-name { font-size: 14.5px; font-weight: bold; color: #111827; margin: 0 0 2px 0; }
    .company-div { font-size: 7.8px; font-weight: bold; color: #1F2937; margin: 0 0 2px 0; }
    .company-addr { font-size: 7px; color: #4B5563; margin: 0; }
    .doc-title-cell { text-align: right; width: 34%; }
    .doc-title { font-size: 12px; font-weight: bold; color: #111827; margin: 0 0 2px 0; }
    .doc-no { font-size: 9.5px; font-weight: bold; color: #C26B0E; margin: 0 0 2px 0; font-family: 'DejaVu Sans Mono', monospace; }
    .doc-sub { font-size: 7.4px; color: #4B5563; margin: 0; }
    .meta-box {
      width: 100%;
      border-collapse: collapse;
      border: 1px solid #D1D5DB;
      background-color: #F9FAFB;
      margin-bottom: 10px;
    }
    .meta-box td {
      padding: 5px 8px;
      border: 1px solid #E5E7EB;
      vertical-align: top;
      font-size: 7.5px;
    }
    .lbl { color: #6B7280; font-size: 6.8px; text-transform: uppercase; }
    .section-title {
      font-size: 8.5px;
      font-weight: bold;
      color: #111827;
      margin: 10px 0 4px 0;
      text-transform: uppercase;
    }
    table.data-table { width: 100%; border-collapse: collapse; }
    table.data-table thead { display: table-header-group; }
    table.data-table thead th {
      background-color: #1F2937;
      color: #FFFFFF;
      font-size: 7px;
      font-weight: bold;
      padding: 6px 4px;
      border: 1px solid #1F2937;
      text-align: left;
    }
    table.data-table tbody td {
      padding: 5px 4px;
      border: 1px solid #D1D5DB;
      font-size: 7.1px;
      vertical-align: top;
    }
    table.data-table tbody tr.zebra td { background-color: #F9FAFB; }
    .num { text-align: right !important; white-space: nowrap; }
    .center { text-align: center !important; }
    .muted { color: #6B7280; font-size: 6.5px; }
    .totals-wrap { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .totals-box { width: 42%; border-collapse: collapse; border: 1px solid #D1D5DB; margin-left: auto; }
    .totals-box td { padding: 5px 8px; border-bottom: 1px solid #E5E7EB; font-size: 7.8px; }
    .totals-box tr.grand td {
      background-color: #FFFBEB;
      font-weight: bold;
      font-size: 9px;
      color: #111827;
      border-top: 1.5px solid #1F2937;
      border-bottom: 0;
    }
    .sign-table { width: 100%; border-collapse: collapse; margin-top: 26px; }
    .sign-table td { width: 33.3%; text-align: center; vertical-align: top; font-size: 7.5px; }
    .sign-space { height: 42px; }
    .sign-line { border-top: 1px solid #374151; width: 70%; margin: 0 auto 3px auto; }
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
        <div class="doc-title">SALES ORDER ({$soType})</div>
        <div class="doc-no">{$soNumber}</div>
        <div class="doc-sub">Status: <strong>{$status}</strong></div>
      </td>
    </tr>
  </table>

  <table class="meta-box">
    <tr>
      <td width="40%">
        <span class="lbl">Customer</span><br>
        <strong>{$custCode} &mdash; {$custName}</strong><br>
        <span class="muted">{$address}</span>
      </td>
      <td width="20%">
        <span class="lbl">Tanggal SO</span><br>
        <strong>{$soDate}</strong>
      </td>
      <td width="20%">
        <span class="lbl">Zona HPP</span><br>
        <strong>{$zone}</strong>
      </td>
      <td width="20%">
        <span class="lbl">Level Approval</span><br>
        <strong>{$apprLevel}</strong>
      </td>
    </tr>
    <tr>
      <td><span class="lbl">Dibuat Oleh:</span> <strong>{$createdBy}</strong></td>
      <td colspan="2"><span class="lbl">Disetujui Oleh:</span> <strong>{$apprBy}</strong></td>
      <td><span class="lbl">Tgl Setuju:</span> <strong>{$apprAt}</strong></td>
    </tr>
  </table>

  {$govBoxHtml}

  <div class="section-title">Rincian Item Sales Order</div>
  <table class="data-table">
    <thead>
      <tr>
        <th class="center" width="4%">No</th>
        <th width="22%">Kode &amp; Nama Item</th>
        <th class="center" width="10%">Satuan</th>
        <th class="num" width="10%">Qty Pesan</th>
        <th class="num" width="7%">Terkirim</th>
        <th class="num" width="10%">Harga Normal</th>
        <th class="num" width="9%">Diskon</th>
        <th class="num" width="10%">Harga Netto</th>
        <th class="num" width="11%">Subtotal Netto</th>
        <th class="center" width="7%">Zona</th>
      </tr>
    </thead>
    <tbody>
      {$itemsHtml}
    </tbody>
  </table>

  <table class="totals-wrap">
    <tr>
      <td width="58%" style="vertical-align:top; padding-right:12px;">
        <div class="muted">Dokumen ini dicetak langsung dari sistem ERP PT Jatim Food Nusantara sebagai arsip resmi Sales Order.</div>
      </td>
      <td width="42%">
        <table class="totals-box" style="width:100%;">
          <tr><td>Penjualan Kotor</td><td class="num">{$grossAmt}</td></tr>
          <tr><td>Total Diskon</td><td class="num">- {$discAmt}</td></tr>
          <tr class="grand"><td>Total Netto</td><td class="num">{$netAmt}</td></tr>
        </table>
      </td>
    </tr>
  </table>

  <table class="sign-table">
    <tr>
      <td style="width:50%;">Dibuat Oleh (Sales){$qrCreatorSo}<div class="sign-line"></div><strong>{$createdBy}</strong></td>
      <td style="width:50%;">Disetujui Oleh{$qrApprovedSo}<div class="sign-line"></div><strong>{$apprBy}</strong></td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    /**
     * Render bytes PDF detail satu Retur Penjualan (RET).
     *
     * @param array<string, mixed>       $ret
     * @param list<array<string, mixed>> $items
     */
    public static function renderSalesReturnDetailBytes(array $ret, array $items): string
    {
        $html = self::buildSalesReturnDetailHtml($ret, $items);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $downloader = self::resolveDownloaderName();
        $printedAt  = AppClock::formatDisplayWib(AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();

        $canvas->page_text(34, $h - 24, 'Dicetak oleh: ' . $downloader . ' • ' . $printedAt, $font, 7.2, [0.42, 0.45, 0.50]);
        $canvas->page_text($w - 110, $h - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, [0.42, 0.45, 0.50]);

        return (string) $dompdf->output();
    }

    /**
     * Render detail satu Retur Penjualan (RET) ke PDF A4 Portrait dengan kop surat resmi.
     *
     * @param array<string, mixed>       $ret
     * @param list<array<string, mixed>> $items
     */
    public static function responseSalesReturnDetail(
        ResponseInterface $response,
        array $ret,
        array $items,
        string $filename
    ): ResponseInterface {
        return self::streamInlinePdfBytes($response, self::renderSalesReturnDetailBytes($ret, $items), $filename);
    }

    /**
     * @param array<string, mixed>       $ret
     * @param list<array<string, mixed>> $items
     */
    private static function buildSalesReturnDetailHtml(array $ret, array $items): string
    {
        $logoUri   = self::esc(self::resolveLogoDataUri());
        $division  = self::esc(self::resolveDivisionByRole());
        $retNumber = self::esc((string) ($ret['return_number'] ?? '-'));
        $doNumber  = self::esc((string) ($ret['do_number'] ?? '-'));
        $soNumber  = self::esc((string) ($ret['so_number'] ?? '-'));
        $status    = self::esc((string) ($ret['status'] ?? 'Pending QC'));
        $custCode  = self::esc((string) ($ret['customer_code'] ?? '-'));
        $custName  = self::esc((string) ($ret['customer_name'] ?? '-'));

        $rcvSnap = (string) ($ret['do_received_at_snapshot'] ?? $ret['received_at'] ?? '');
        $subAt   = (string) ($ret['submitted_at'] ?? '');
        $rcvText = $rcvSnap !== '' ? AppClock::formatDisplayWib($rcvSnap, 'd/m/Y H:i') . ' WIB' : '-';
        $subText = $subAt !== '' ? AppClock::formatDisplayWib($subAt, 'd/m/Y H:i') . ' WIB' : '-';

        $elapsedText = '-';
        if ($rcvSnap !== '' && $subAt !== '') {
            $rcvDt = AppClock::parseWib($rcvSnap);
            $subDt = AppClock::parseWib($subAt);
            if ($rcvDt !== null && $subDt !== null && $subDt->getTimestamp() >= $rcvDt->getTimestamp()) {
                $totalMins = (int) floor(($subDt->getTimestamp() - $rcvDt->getTimestamp()) / 60);
                $days = intdiv($totalMins, 1440);
                $hrs  = intdiv($totalMins % 1440, 60);
                $mins = $totalMins % 60;
                $elapsedText = ($days > 0 ? "{$days} hari " : '') . "{$hrs} jam {$mins} menit";
            }
        }
        $elapsedSafe = self::esc($elapsedText);

        $claimNotes = self::esc((string) ($ret['claim_notes'] ?? '-'));
        $excNotes   = trim((string) ($ret['exception_notes'] ?? ''));
        $qcNotes    = self::esc((string) ($ret['qc_verification_notes'] ?? '-'));
        $createdBy  = self::esc((string) ($ret['created_by_name'] ?? '-'));
        $qcBy       = self::esc((string) ($ret['qc_verified_by_name'] ?? '-'));
        $qcAt       = ! empty($ret['qc_verified_at']) ? AppClock::formatDisplayWib((string) $ret['qc_verified_at'], 'd/m/Y H:i') . ' WIB' : '-';
        $apprBy     = self::esc((string) ($ret['approved_by_name'] ?? '-'));
        $apprAt     = ! empty($ret['approved_at']) ? AppClock::formatDisplayWib((string) $ret['approved_at'], 'd/m/Y H:i') . ' WIB' : '-';

        $excHtml = $excNotes !== ''
            ? '<tr><td colspan="3" style="background-color:#FFFBEB;"><span class="lbl" style="color:#B45309;">Catatan Pengecualian (exception_notes):</span><br>' . self::esc($excNotes) . '</td></tr>'
            : '';

        $itemsHtml = '';
        foreach ($items as $idx => $it) {
            $no       = $idx + 1;
            $code     = self::esc((string) ($it['item_code'] ?? '-'));
            $name     = self::esc((string) ($it['item_name'] ?? '-'));
            $unit     = self::esc((string) ($it['unit_code'] ?? 'PCS'));
            $qtyRet   = number_format((float) ($it['qty_return'] ?? 0), 0, ',', '.');
            $qtyRetB  = number_format((float) ($it['qty_return_base'] ?? 0), 0, ',', '.');
            $qtyDef   = number_format((float) ($it['qty_received_defect'] ?? 0), 0, ',', '.');
            $qtyDefB  = number_format((float) ($it['qty_received_defect_base'] ?? 0), 0, ',', '.');
            $qtyRep   = number_format((float) ($it['qty_replaced'] ?? 0), 0, ',', '.');
            $qtyRepB  = number_format((float) ($it['qty_replaced_base'] ?? 0), 0, ',', '.');

            $flags = [];
            if (! empty($it['exceeds_qty_limit']) && $it['exceeds_qty_limit'] !== 'f') {
                $flags[] = '> 20% Kumulatif';
            }
            if (! empty($it['below_min_order_qty']) && $it['below_min_order_qty'] !== 'f') {
                $flags[] = '< 1.000 PCS';
            }
            $flagText = self::esc($flags !== [] ? implode(', ', $flags) : 'Normal');
            $zebra    = ($idx % 2 === 1) ? ' class="zebra"' : '';

            $itemsHtml .= <<<ROW
            <tr{$zebra}>
              <td class="center">{$no}</td>
              <td><strong>{$code}</strong><br><span class="muted">{$name}</span></td>
              <td class="center">{$unit}</td>
              <td class="center">{$flagText}</td>
              <td class="num"><strong>{$qtyRet} {$unit}</strong><br><span class="muted">{$qtyRetB} PCS</span></td>
              <td class="num">{$qtyDef} {$unit}<br><span class="muted">{$qtyDefB} PCS</span></td>
              <td class="num">{$qtyRep} {$unit}<br><span class="muted">{$qtyRepB} PCS</span></td>
            </tr>
ROW;
        }

        if ($itemsHtml === '') {
            $itemsHtml = '<tr><td colspan="7" class="center muted" style="padding:12px;">Tidak ada item pada dokumen retur ini.</td></tr>';
        }

        $qrCreatorRet = DocumentQrSignatureService::renderPdfSignatureHtml(
            'sales_returns',
            (int) ($ret['id'] ?? 0),
            'CREATOR',
            ! empty($ret['created_by']) ? (int) $ret['created_by'] : null,
            ! empty($ret['submitted_at']) ? (string) $ret['submitted_at'] : null,
            (string) ($ret['return_number'] ?? ''),
            (string) ($ret['status'] ?? '')
        );
        $qrQcRet = DocumentQrSignatureService::renderPdfSignatureHtml(
            'sales_returns',
            (int) ($ret['id'] ?? 0),
            'QC',
            ! empty($ret['qc_verified_by']) ? (int) $ret['qc_verified_by'] : null,
            ! empty($ret['qc_verified_at']) ? (string) $ret['qc_verified_at'] : null,
            (string) ($ret['return_number'] ?? ''),
            (string) ($ret['status'] ?? '')
        );
        $qrApprRet = DocumentQrSignatureService::renderPdfSignatureHtml(
            'sales_returns',
            (int) ($ret['id'] ?? 0),
            'APPROVED',
            ! empty($ret['approved_by']) ? (int) $ret['approved_by'] : null,
            ! empty($ret['approved_at']) ? (string) $ret['approved_at'] : null,
            (string) ($ret['return_number'] ?? ''),
            (string) ($ret['status'] ?? '')
        );

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Retur Penjualan {$retNumber}</title>
  <style>
    @page { margin: 12mm 12mm 15mm 12mm; }
    * { box-sizing: border-box; }
    body {
      font-family: 'DejaVu Sans', sans-serif;
      color: #1F2937;
      font-size: 8px;
      line-height: 1.4;
      margin: 0;
      padding: 0;
    }
    .letterhead {
      width: 100%;
      border-collapse: collapse;
      border-bottom: 2px solid #1F2937;
      margin-bottom: 10px;
    }
    .letterhead td { vertical-align: middle; padding: 0 0 8px 0; }
    .logo-cell { width: 58px; padding-right: 10px !important; }
    .logo-img { width: 48px; height: 48px; border: 0; display: block; }
    .company-name { font-size: 14.5px; font-weight: bold; color: #111827; margin: 0 0 2px 0; }
    .company-div { font-size: 7.8px; font-weight: bold; color: #1F2937; margin: 0 0 2px 0; }
    .company-addr { font-size: 7px; color: #4B5563; margin: 0; }
    .doc-title-cell { text-align: right; width: 34%; }
    .doc-title { font-size: 12px; font-weight: bold; color: #111827; margin: 0 0 2px 0; }
    .doc-no { font-size: 9.5px; font-weight: bold; color: #C26B0E; margin: 0 0 2px 0; font-family: 'DejaVu Sans Mono', monospace; }
    .doc-sub { font-size: 7.4px; color: #4B5563; margin: 0; }
    .meta-box {
      width: 100%;
      border-collapse: collapse;
      border: 1px solid #D1D5DB;
      background-color: #F9FAFB;
      margin-bottom: 10px;
    }
    .meta-box td {
      padding: 5px 8px;
      border: 1px solid #E5E7EB;
      vertical-align: top;
      font-size: 7.5px;
    }
    .lbl { color: #6B7280; font-size: 6.8px; text-transform: uppercase; }
    .section-title {
      font-size: 8.5px;
      font-weight: bold;
      color: #111827;
      margin: 10px 0 4px 0;
      text-transform: uppercase;
    }
    table.data-table { width: 100%; border-collapse: collapse; }
    table.data-table thead { display: table-header-group; }
    table.data-table thead th {
      background-color: #1F2937;
      color: #FFFFFF;
      font-size: 7.2px;
      font-weight: bold;
      padding: 6px 5px;
      border: 1px solid #1F2937;
      text-align: left;
    }
    table.data-table tbody td {
      padding: 5px 5px;
      border: 1px solid #D1D5DB;
      font-size: 7.2px;
      vertical-align: top;
    }
    table.data-table tbody tr.zebra td { background-color: #F9FAFB; }
    .num { text-align: right !important; white-space: nowrap; }
    .center { text-align: center !important; }
    .muted { color: #6B7280; font-size: 6.6px; }
    .sign-table { width: 100%; border-collapse: collapse; margin-top: 26px; }
    .sign-table td { width: 33.3%; text-align: center; vertical-align: top; font-size: 7.5px; }
    .sign-space { height: 42px; }
    .sign-line { border-top: 1px solid #374151; width: 70%; margin: 0 auto 3px auto; }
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
        <div class="doc-title">RETUR PENJUALAN</div>
        <div class="doc-no">{$retNumber}</div>
        <div class="doc-sub">Status: <strong>{$status}</strong></div>
      </td>
    </tr>
  </table>

  <table class="meta-box">
    <tr>
      <td width="40%">
        <span class="lbl">Customer</span><br>
        <strong>{$custCode} &mdash; {$custName}</strong>
      </td>
      <td width="30%">
        <span class="lbl">No. DO Acuan</span><br>
        <strong>{$doNumber}</strong>
      </td>
      <td width="30%">
        <span class="lbl">No. SO Acuan</span><br>
        <strong>{$soNumber}</strong>
      </td>
    </tr>
    <tr>
      <td><span class="lbl">DO Diterima (Snapshot)</span><br><strong>{$rcvText}</strong></td>
      <td><span class="lbl">Diajukan Pada</span><br><strong>{$subText}</strong></td>
      <td><span class="lbl">Durasi Sejak Diterima</span><br><strong>{$elapsedSafe}</strong></td>
    </tr>
    <tr>
      <td colspan="3"><span class="lbl">Keluhan Customer</span><br>{$claimNotes}</td>
    </tr>
    {$excHtml}
    <tr>
      <td><span class="lbl">Diverifikasi QC Oleh</span><br><strong>{$qcBy}</strong><br><span class="muted">{$qcAt}</span></td>
      <td><span class="lbl">Disetujui Manager Sales</span><br><strong>{$apprBy}</strong><br><span class="muted">{$apprAt}</span></td>
      <td><span class="lbl">Catatan Verifikasi QC</span><br>{$qcNotes}</td>
    </tr>
  </table>

  <div class="section-title">Rincian Item Retur</div>
  <table class="data-table">
    <thead>
      <tr>
        <th class="center" width="5%">No</th>
        <th width="27%">Kode &amp; Nama Item FG</th>
        <th class="center" width="9%">Satuan</th>
        <th class="center" width="14%">Flag Pengecualian</th>
        <th class="num" width="15%">Qty Retur</th>
        <th class="num" width="15%">Qty Diterima Defect</th>
        <th class="num" width="15%">Qty Diganti (DO)</th>
      </tr>
    </thead>
    <tbody>
      {$itemsHtml}
    </tbody>
  </table>

  <table class="sign-table">
    <tr>
      <td>Diajukan Oleh (Sales){$qrCreatorRet}<div class="sign-line"></div><strong>{$createdBy}</strong></td>
      <td>Verifikasi QC{$qrQcRet}<div class="sign-line"></div><strong>{$qcBy}</strong></td>
      <td>Disetujui (Manager Sales){$qrApprRet}<div class="sign-line"></div><strong>{$apprBy}</strong></td>
    </tr>
  </table>
</body>
</html>
HTML;
    }
}
