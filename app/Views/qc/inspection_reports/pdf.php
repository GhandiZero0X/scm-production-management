<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$filters     = $filters ?? [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Cetak Laporan Inspeksi (IR)') ?></title>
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
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .muted { color: #475569; font-size: 7pt; }
    .status-posted { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-hold { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .status-closed { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #e5e7eb; color: #374151; border: 1px solid #d1d5db; }
  </style>
</head>
<body>
  <?php
  $divisionName = 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI QUALITY CONTROL';
  $docTitle     = 'INSPEKSI BARANG JADI';
  $docNumber    = '';
  $docSubtitle  = 'Status: ' . (($filters['status'] ?? '') !== '' ? $filters['status'] : 'Semua Status');
  require $__sharedDir . '_official_letterhead.php';
  ?>
  <div class="jfn-filter-strip">
    <strong>Dicetak oleh:</strong> <?= esc($printedBy) ?> &bull; <strong>Waktu Cetak:</strong> <?= esc($printedAt) ?> &bull; <strong>Filter Status:</strong> <?= esc(($filters['status'] ?? '') !== '' ? $filters['status'] : 'Semua Status') ?>
  </div>

  <table class="kpi-table">
    <tr>
      <td class="kpi-cell">
        <div class="kpi-label">Total IR Bulan Ini</div>
        <div class="kpi-val"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label">Posted (Lolos)</div>
        <div class="kpi-val"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label">Hold Pending</div>
        <div class="kpi-val"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label">Closed (Hold Selesai)</div>
        <div class="kpi-val"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 12%;">Nomor IR</th>
        <th style="width: 16%;">PRO &amp; Produk</th>
        <th style="width: 22%;">Parameter Mutu</th>
        <th style="width: 7%;" class="text-right">Kuantitas Insp.</th>
        <th style="width: 7%;" class="text-right">Accepted</th>
        <th style="width: 7%;" class="text-right">Sisa Hold</th>
        <th style="width: 7%;" class="text-right">Rejected</th>
        <th style="width: 9%;">Status</th>
        <th style="width: 13%;">Inspektur &amp; Waktu</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)) : ?>
        <tr>
          <td colspan="9" class="text-center" style="padding: 16px; color: #6b7280;">Belum ada data Laporan Inspeksi.</td>
        </tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php
            $status = (string) ($r['status'] ?? '');
            $badgeClass = $status === 'Posted'
              ? 'status-posted'
              : ($status === 'Hold Pending' ? 'status-hold' : 'status-closed');
          ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($r['ir_number'] ?? '-')) ?></strong></td>
            <td>
              <div class="mono"><strong><?= esc((string) ($r['pro_number'] ?? '-')) ?></strong></div>
              <div class="muted"><?= esc((string) ($r['item_name'] ?? '-')) ?></div>
            </td>
            <td>
              <?php if (! empty($r['parameters'])) : ?>
                <?php foreach ($r['parameters'] as $p) : ?>
                  <div><?= esc((string) ($p['param_name'] ?? '-')) ?>: <strong><?= esc((string) ($p['recorded_value_text'] ?: '-')) ?></strong></div>
                <?php endforeach; ?>
              <?php else : ?>
                <span class="muted">-</span>
              <?php endif; ?>
            </td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_inspected'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_accepted'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_hold_remaining'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_rejected'] ?? 0), 0, ',', '.') ?></td>
            <td><span class="<?= $badgeClass ?>"><?= esc($status) ?></span></td>
            <td>
              <div><strong><?= esc((string) ($r['inspector_name'] ?? '-')) ?></strong></div>
              <div class="muted mono"><?= esc(substr((string) ($r['inspected_at'] ?? ''), 0, 16)) ?></div>
              <?php if (! empty($r['id']) && ! empty($r['inspector_id'])): ?>
                <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml('inspection_reports', (int) $r['id'], 'INSPECTOR', (int) $r['inspector_id'], (string) ($r['inspected_at'] ?? ''), (string) ($r['ir_number'] ?? ''), (string) ($r['status'] ?? ''), 34) ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
