<?php
$record      = $record ?? [];
$details     = is_array($record['details'] ?? null) ? $record['details'] : [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
$result      = strtoupper((string) ($record['result_status'] ?? '-'));
$inspAtText  = formatDisplayWib((string) ($record['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Hasil Inspeksi Lini WO') ?></title>
  <?php
  $pageSize     = 'A4 portrait';
  $pageMargin   = '12mm 12mm 16mm 12mm';
  $baseFontSize = '8.5pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .meta-grid { margin-bottom: 10px; border-spacing: 8px 0; border-collapse: separate; margin-left: -8px; margin-right: -8px; width: calc(100% + 16px); }
    .meta-box { width: 50%; border: 1px solid #cbd5e1; border-radius: 3px; background: #f8fafc; padding: 7px 9px; vertical-align: top; }
    .meta-title { font-size: 7pt; font-weight: bold; color: #475569; text-transform: uppercase; margin-bottom: 4px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
    .meta-row { font-size: 8pt; margin-bottom: 2px; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .pass { color: #166534; font-weight: bold; }
    .fail { color: #991b1b; font-weight: bold; }
    .notes-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 8px; border-radius: 3px; margin-top: 10px; font-size: 8pt; }
    .sign-table { margin-top: 24px; }
    .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 18px; }
    .sign-space { height: 50px; }
    .sign-name { font-weight: bold; border-top: 1px solid #334155; padding-top: 4px; display: inline-block; min-width: 170px; }
  </style>
</head>
<body>
  <?php
  $divisionName = 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI QUALITY CONTROL';
  $docTitle     = 'HASIL INSPEKSI QC LINI WO';
  $docNumber    = (string) ($record['inspection_number'] ?? '-');
  $docSubtitle  = 'Keputusan: ' . $result;
  require $__sharedDir . '_official_letterhead.php';
  ?>

  <div class="jfn-filter-strip">
    <strong>Dicetak oleh:</strong> <?= esc($printedBy) ?> &bull; <strong>Waktu Cetak:</strong> <?= esc($printedAt) ?>
  </div>

  <table class="meta-grid">
    <tr>
      <td class="meta-box">
        <div class="meta-title">Informasi Work Order</div>
        <div class="meta-row"><strong>Nomor WO:</strong> <span class="mono"><?= esc((string) ($record['wo_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong>Tahap / Lini:</strong> <?= esc((string) ($record['wo_type'] ?? '-')) ?> (Pengecekan ke-<?= (int) ($record['check_sequence'] ?? 1) ?>)</div>
        <div class="meta-row"><strong>Nomor PRO:</strong> <span class="mono"><?= esc((string) ($record['pro_number'] ?? '-')) ?></span></div>
      </td>
      <td class="meta-box">
        <div class="meta-title">Status &amp; Pemeriksa</div>
        <div class="meta-row"><strong>Keputusan QC:</strong> <?= esc($result) ?></div>
        <div class="meta-row"><strong>Inspektur QC:</strong> <?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
        <div class="meta-row"><strong>Waktu Inspeksi:</strong> <span class="mono"><?= esc($inspAtText) ?></span></div>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width:28px;" class="text-center">No</th>
        <th>Parameter Mutu</th>
        <th>Hasil Ukur</th>
        <th style="width:65px;" class="text-center">Status</th>
        <th>Catatan</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($details === []): ?>
        <tr><td colspan="5" class="text-center" style="color:#64748b;">Detail parameter tidak tersedia.</td></tr>
      <?php else: ?>
        <?php foreach ($details as $idx => $d): ?>
          <?php
          $valText = ($d['measured_value'] ?? null) !== null && $d['measured_value'] !== ''
              ? ($d['measured_value'] . (! empty($d['unit_label']) ? ' ' . $d['unit_label'] : ''))
              : (string) ($d['result_label'] ?? '-');
          ?>
          <tr>
            <td class="text-center"><?= $idx + 1 ?></td>
            <td><strong class="mono"><?= esc((string) ($d['param_code'] ?? '')) ?></strong> <?= esc((string) ($d['param_name'] ?? '')) ?></td>
            <td class="mono"><?= esc($valText) ?></td>
            <td class="text-center <?= ! empty($d['is_passed']) ? 'pass' : 'fail' ?>"><?= ! empty($d['is_passed']) ? 'LULUS' : 'GAGAL' ?></td>
            <td><?= esc((string) ($d['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="notes-box">
    <strong>Catatan Temuan QC:</strong>
    <?= esc(! empty($record['notes']) ? (string) $record['notes'] : 'Tidak ada catatan temuan.') ?>
  </div>

  <table class="sign-table">
    <tr>
      <td>
        <div>Diperiksa Oleh,</div>
        <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
            'wo_qc_inspections',
            (int) ($record['id'] ?? 0),
            'INSPECTOR',
            ! empty($record['inspector_id']) ? (int) $record['inspector_id'] : null,
            isset($record['inspected_at']) ? (string) $record['inspected_at'] : null,
            (string) ($record['inspection_number'] ?? ''),
            '',
            60
        ) ?>
        <div class="sign-name"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
        <div style="font-size:7pt; color:#475569; margin-top:2px;">Inspektur Quality Control</div>
      </td>
      <td>
        <div>Mengetahui,</div>
        <div class="sign-space"></div>
        <div class="sign-name">( _____________________ )</div>
        <div style="font-size:7pt; color:#475569; margin-top:2px;">Supervisor Produksi / PPIC</div>
      </td>
    </tr>
  </table>
</body>
</html>
