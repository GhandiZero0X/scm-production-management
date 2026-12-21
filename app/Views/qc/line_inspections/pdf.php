<?php
$historyList = $historyList ?? [];
$filters     = $filters ?? [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Laporan Inspeksi QC Lini Work Order') ?></title>
  <style>
    @page { margin: 16px 20px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .header-table { border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
    .header-table td { vertical-align: top; }
    .brand-title { font-size: 13px; font-weight: bold; color: #111827; margin: 0; }
    .brand-sub { font-size: 8.5px; color: #6b7280; margin: 2px 0 0; }
    .badge { display: inline-block; padding: 2px 6px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; margin-bottom: 3px; }
    .meta { text-align: right; font-size: 8.5px; color: #4b5563; line-height: 1.45; }
    .data-table th, .data-table td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #f3f4f6; font-weight: bold; font-size: 8px; color: #374151; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 8.2px; }
    .muted { color: #6b7280; font-size: 7.8px; }
    .status-pass { display: inline-block; padding: 1px 5px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-fail { display: inline-block; padding: 1px 5px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .text-center { text-align: center; }
    .footer-note { margin-top: 10px; font-size: 7.5px; color: #6b7280; text-align: right; }
  </style>
</head>
<body>
  <table class="header-table">
    <tr>
      <td style="width: 64%;">
        <table>
          <tr>
            <?php if ($logoDataUri !== '') : ?>
              <td style="width: 44px; padding-right: 8px; vertical-align: middle;">
                <img src="<?= $logoDataUri ?>" alt="Logo" style="width: 38px; height: 38px;">
              </td>
            <?php endif; ?>
            <td style="vertical-align: middle;">
              <div class="badge">D4 &bull; QUALITY CONTROL</div>
              <div class="brand-title">Laporan Riwayat Inspeksi QC Lini Work Order</div>
              <div class="brand-sub">PT Jatim Food Nusantara (&ldquo;Snack Kentang&rdquo;) &mdash; Pengendalian Mutu In-Process (L1, L2, L3)</div>
            </td>
          </tr>
        </table>
      </td>
      <td class="meta" style="width: 36%;">
        <div>Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
        <div>Waktu cetak: <span class="mono"><?= esc($printedAt) ?></span></div>
        <div>Total dokumen: <strong><?= count($historyList) ?> QCI</strong></div>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 13%;">Nomor QCI</th>
        <th style="width: 16%;">Work Order &amp; PRO</th>
        <th style="width: 12%;">Tahap</th>
        <th style="width: 6%;" class="text-center">Cek</th>
        <th style="width: 24%;">Ringkasan Parameter</th>
        <th style="width: 14%;">Catatan Temuan</th>
        <th style="width: 15%;">Inspektur &amp; Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($historyList === []) : ?>
        <tr>
          <td colspan="7" class="text-center" style="padding: 16px; color: #6b7280;">Tidak ada data riwayat inspeksi QCI.</td>
        </tr>
      <?php else : ?>
        <?php foreach ($historyList as $row) : ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($row['inspection_number'] ?? '-')) ?></strong></td>
            <td>
              <div class="mono"><strong><?= esc((string) ($row['wo_number'] ?? '-')) ?></strong></div>
              <div class="muted mono"><?= esc((string) ($row['pro_number'] ?? '-')) ?></div>
              <div class="muted"><?= esc((string) ($row['fg_name'] ?? '-')) ?></div>
            </td>
            <td><?= esc((string) (($row['wo_type'] ?? '') . ' • ' . ($row['level_name'] ?? ''))) ?></td>
            <td class="text-center mono">Ke-<?= (int) ($row['check_sequence'] ?? 1) ?></td>
            <td><?= esc((string) ($row['param_summary'] ?? '-')) ?></td>
            <td><?= esc(($row['notes'] ?? '') !== '' ? (string) $row['notes'] : '-') ?></td>
            <td>
              <div><strong><?= esc((string) ($row['inspector_name'] ?? '-')) ?></strong></div>
              <div class="muted mono" style="margin-bottom: 3px;"><?= esc((string) ($row['inspected_at_fmt'] ?? '-')) ?></div>
              <span class="<?= ($row['result_status'] ?? '') === 'LULUS' ? 'status-pass' : 'status-fail' ?>">
                <?= ($row['result_status'] ?? '') === 'LULUS' ? 'LULUS' : 'TIDAK LULUS' ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="footer-note">PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production &bull; Dicetak otomatis via DomPDF</div>
</body>
</html>
