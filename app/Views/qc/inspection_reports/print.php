<?php
$rows      = $rows ?? [];
$kpis      = $kpis ?? [];
$filters   = $filters ?? [];
$printedBy = $printedBy ?? 'QC Inspector';
$printedAt = $printedAt ?? date('d/m/Y H:i') . ' WIB';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Cetak Laporan Inspeksi (IR)') ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/css/qc-inspection-report-print.css') ?>">
</head>
<body>
  <div class="ir-print-toolbar">
    <a href="<?= site_url('qc/inspection-reports') ?>" class="ir-print-btn">&larr; Kembali ke Laporan Inspeksi</a>
    <button type="button" class="ir-print-btn ir-print-btn--primary" onclick="window.print()">Cetak / Simpan PDF</button>
  </div>

  <div class="ir-print-sheet">
    <div class="ir-print-header">
      <div>
        <h1 class="ir-print-title">PT JATIM FOOD NUSANTARA — LAPORAN INSPEKSI (IR)</h1>
        <p class="ir-print-subtitle">Domain D4 · Quality Control &amp; Logistics — Rekap Pemeriksaan Akhir PRO Result</p>
      </div>
      <div class="ir-print-meta">
        <div>Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
        <div>Waktu Cetak: <?= esc($printedAt) ?></div>
        <div>Filter Status: <?= esc(($filters['status'] ?? '') !== '' ? $filters['status'] : 'Semua Status') ?></div>
      </div>
    </div>

    <div class="ir-print-kpis">
      <div class="ir-print-kpi">
        <div class="ir-print-kpi-label">Total IR Bulan Ini</div>
        <div class="ir-print-kpi-val"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      </div>
      <div class="ir-print-kpi">
        <div class="ir-print-kpi-label">Posted (Lolos)</div>
        <div class="ir-print-kpi-val"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      </div>
      <div class="ir-print-kpi">
        <div class="ir-print-kpi-label">Hold Pending</div>
        <div class="ir-print-kpi-val"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      </div>
      <div class="ir-print-kpi">
        <div class="ir-print-kpi-label">Closed (Hold Selesai)</div>
        <div class="ir-print-kpi-val"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      </div>
    </div>

    <table class="ir-print-table">
      <thead>
        <tr>
          <th>Nomor IR</th>
          <th>PRO &amp; Produk</th>
          <th>Parameter Mutu</th>
          <th class="text-right">Qty Inspeksi</th>
          <th class="text-right">Accepted</th>
          <th class="text-right">Sisa Hold</th>
          <th class="text-right">Rejected</th>
          <th>Status</th>
          <th>Inspektur &amp; Waktu</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)) : ?>
          <tr>
            <td colspan="9" style="text-align:center; padding:18px; color:#6b7280;">Tidak ada data Laporan Inspeksi.</td>
          </tr>
        <?php else : ?>
          <?php foreach ($rows as $r) : ?>
            <?php
              $status = (string) ($r['status'] ?? '');
              $badgeClass = $status === 'Posted'
                ? 'ir-print-badge--posted'
                : ($status === 'Hold Pending' ? 'ir-print-badge--hold' : 'ir-print-badge--closed');
            ?>
            <tr>
              <td><strong><?= esc($r['ir_number']) ?></strong></td>
              <td>
                <div><strong><?= esc($r['pro_number']) ?></strong></div>
                <div><?= esc($r['item_name']) ?></div>
              </td>
              <td>
                <?php if (! empty($r['parameters'])) : ?>
                  <?php foreach ($r['parameters'] as $p) : ?>
                    <div><?= esc($p['param_name']) ?>: <strong><?= esc($p['recorded_value_text'] ?: '-') ?></strong></div>
                  <?php endforeach; ?>
                <?php else : ?>
                  Segel: <?= esc($r['seal_integrity']) ?><br>
                  Berat: <?= number_format((float) $r['net_weight_gram'], 2, ',', '.') ?> g<br>
                  Gas/Kemasan: <?= esc($r['packaging_gas_integrity']) ?>
                <?php endif; ?>
              </td>
              <td class="text-right"><?= number_format((float) $r['qty_inspected'], 0, ',', '.') ?></td>
              <td class="text-right"><?= number_format((float) $r['qty_accepted'], 0, ',', '.') ?></td>
              <td class="text-right"><?= number_format((float) $r['qty_hold_remaining'], 0, ',', '.') ?></td>
              <td class="text-right"><?= number_format((float) $r['qty_rejected'], 0, ',', '.') ?></td>
              <td><span class="ir-print-badge <?= $badgeClass ?>"><?= esc($status) ?></span></td>
              <td>
                <div><?= esc($r['inspector_name']) ?></div>
                <div><?= esc(substr((string) $r['inspected_at'], 0, 16)) ?></div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</body>
</html>
