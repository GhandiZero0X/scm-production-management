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
  <style>
    @page { margin: 16px 20px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .header-table { border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 10px; }
    .header-table td { vertical-align: top; }
    .brand-title { font-size: 13px; font-weight: bold; color: #111827; margin: 0; }
    .brand-sub { font-size: 8.5px; color: #6b7280; margin: 2px 0 0; }
    .badge { display: inline-block; padding: 2px 6px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; margin-bottom: 3px; }
    .meta { text-align: right; font-size: 8.5px; color: #4b5563; line-height: 1.45; }
    .kpi-table { margin-bottom: 10px; border-spacing: 6px 0; border-collapse: separate; margin-left: -6px; margin-right: -6px; width: calc(100% + 12px); }
    .kpi-cell { border: 1px solid #d1d5db; border-radius: 4px; background: #f9fafb; padding: 6px 8px; width: 25%; }
    .kpi-label { font-size: 7.5px; color: #6b7280; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 14px; font-weight: bold; color: #111827; margin-top: 2px; }
    .data-table th, .data-table td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #f3f4f6; font-weight: bold; font-size: 8px; color: #374151; }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 8px; }
    .muted { color: #6b7280; font-size: 7.8px; }
    .status-posted { display: inline-block; padding: 1px 5px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-hold { display: inline-block; padding: 1px 5px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .status-closed { display: inline-block; padding: 1px 5px; font-size: 7.5px; font-weight: bold; border-radius: 3px; background: #e5e7eb; color: #374151; border: 1px solid #d1d5db; }
    .footer-note { margin-top: 10px; font-size: 7.5px; color: #6b7280; text-align: right; }
  </style>
</head>
<body>
  <table class="header-table">
    <tr>
      <td style="width: 65%;">
        <table>
          <tr>
            <?php if ($logoDataUri !== '') : ?>
              <td style="width: 44px; padding-right: 8px; vertical-align: middle;">
                <img src="<?= $logoDataUri ?>" alt="Logo" style="width: 38px; height: 38px;">
              </td>
            <?php endif; ?>
            <td style="vertical-align: middle;">
              <div class="badge">D4 &bull; QUALITY CONTROL</div>
              <div class="brand-title">PT JATIM FOOD NUSANTARA &mdash; LAPORAN INSPEKSI (IR)</div>
              <div class="brand-sub">Rekap Pemeriksaan Akhir PRO Result &amp; Penyelesaian Hold</div>
            </td>
          </tr>
        </table>
      </td>
      <td class="meta" style="width: 35%;">
        <div>Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
        <div>Waktu Cetak: <span class="mono"><?= esc($printedAt) ?></span></div>
        <div>Filter Status: <strong><?= esc(($filters['status'] ?? '') !== '' ? $filters['status'] : 'Semua Status') ?></strong></div>
      </td>
    </tr>
  </table>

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
        <th style="width: 7%;" class="text-right">Qty Insp.</th>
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
          <td colspan="9" class="text-center" style="padding: 16px; color: #6b7280;">Tidak ada data Laporan Inspeksi.</td>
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
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="footer-note">PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production &bull; Dicetak otomatis via DomPDF</div>
</body>
</html>
