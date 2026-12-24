<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$generatedAt = $generatedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i');
$actorName   = (string) ($actor['full_name'] ?? 'QC Inspector');
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Laporan Daftar Inspeksi Barang Retur (IRR) — PT Jatim Food Nusantara</title>
  <?php
  $pageSize     = 'A4 landscape';
  $pageMargin   = '10mm 10mm 14mm 10mm';
  $baseFontSize = '8pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .kpi-table { margin-bottom: 10px; border-spacing: 6px 0; border-collapse: separate; margin-left: -6px; margin-right: -6px; width: calc(100% + 12px); }
    .kpi-cell { border: 1px solid #cbd5e1; border-radius: 3px; background: #f8fafc; padding: 6px 8px; width: 25%; }
    .kpi-label { font-size: 7pt; color: #475569; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 13pt; font-weight: bold; color: #0f172a; margin-top: 2px; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; text-transform: uppercase; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .muted { color: #475569; font-size: 7pt; }
    .text-center { text-align: center !important; }
  </style>
</head>
<body>
  <?php
  $divisionName = 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI QUALITY CONTROL';
  $docTitle     = 'LAPORAN INSPEKSI RETUR (IRR)';
  $docNumber    = '';
  $docSubtitle  = 'Daftar & Status Pemeriksaan Retur Pelanggan';
  require $__sharedDir . '_official_letterhead.php';
  ?>
  <div class="jfn-filter-strip">
    <strong>Dicetak oleh:</strong> <?= esc($actorName) ?> &bull; <strong>Waktu Cetak:</strong> <?= esc($generatedAt) ?> WIB
  </div>

  <table class="kpi-table">
    <tr>
      <td class="kpi-cell"><div class="kpi-label">Total Retur</div><div class="kpi-val"><?= (int) ($kpis['total_returns'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">Menunggu Tahap 1</div><div class="kpi-val"><?= (int) ($kpis['pending_stage1'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">Siap Tahap 2 (IRR)</div><div class="kpi-val"><?= (int) ($kpis['ready_stage2'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">IRR Selesai</div><div class="kpi-val"><?= (int) ($kpis['completed_irr'] ?? 0) ?></div></td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 15%;">No. Retur / IRR</th>
        <th style="width: 24%;">Pelanggan &amp; Produk</th>
        <th style="width: 13%;">Tanda Terima (RR)</th>
        <th style="width: 22%;">Klasifikasi &amp; Catatan Fisik</th>
        <th style="width: 15%;">Disposisi</th>
        <th style="width: 11%;">Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []) : ?>
        <tr><td colspan="6" class="text-center" style="padding: 16px; color: #6b7280;">Belum ada data retur.</td></tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php
            $rr  = $r['return_receipt'] ?? null;
            $irr = $r['return_inspection'] ?? null;
          ?>
          <tr>
            <td class="mono">
              <strong><?= esc((string) ($r['return_number'] ?? '')) ?></strong><br>
              <span class="muted"><?= $irr ? esc((string) ($irr['ir_return_number'] ?? '')) : 'IRR: Belum terbit' ?></span>
            </td>
            <td>
              <strong><?= esc((string) ($r['customer_name'] ?? '-')) ?></strong><br>
              <span class="muted"><?= esc((string) ($r['item_code'] ?? '')) ?> &bull; <?= esc((string) ($r['item_name'] ?? '')) ?> (<?= number_format((float) ($r['qty_return_total'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($r['unit_code'] ?? 'PCS')) ?>)</span>
            </td>
            <td class="mono"><?= $rr ? esc((string) ($rr['rr_number'] ?? '-')) : 'Belum tiba di gudang' ?></td>
            <td>
              <?php if ($irr) : ?>
                <strong><?= esc((string) ($irr['defect_classification'] ?? '-')) ?></strong><br>
                <?= esc((string) ($irr['physical_condition_notes'] ?? '-')) ?>
              <?php else : ?>
                -
              <?php endif; ?>
            </td>
            <td><?= esc((string) ($r['disposition_label'] ?? 'Belum Ada Disposisi')) ?></td>
            <td><?= esc((string) ($r['status'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
  <table style="width:100%;margin-top:16px;border-collapse:collapse;">
    <tr>
      <td style="width:70%;"></td>
      <td style="width:30%;text-align:center;font-size:8px;vertical-align:top;">
        <div><strong>Diverifikasi Oleh (QC Inspector)</strong></div>
        <?php
        $firstRet = is_array($rows ?? null) && $rows !== [] ? $rows[0] : [];
        if (! empty($firstRet['id']) && ! empty($firstRet['inspector_id'])):
            echo \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml('return_inspections', (int) $firstRet['id'], 'INSPECTOR', (int) $firstRet['inspector_id'], (string) ($firstRet['inspected_at'] ?? ''), (string) ($firstRet['ir_return_number'] ?? ''), '', 44);
        endif;
        ?>
        <div style="border-top:1px solid #374151;width:75%;margin:4px auto 2px auto;"></div>
        <div><strong><?= esc($actorName) ?></strong></div>
      </td>
    </tr>
  </table>
</body>
</html>
