<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Laporan Inspeksi QC Lini Work Order') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">
  <link href="<?= base_url('assets/css/qc-line-inspection-print.css') ?>" rel="stylesheet">
</head>
<body>
  <div class="toolbar">
    <button type="button" class="btn" onclick="window.close()">Tutup</button>
    <button type="button" class="btn btn-gold" onclick="window.print()">Cetak / Simpan PDF</button>
  </div>

  <div class="doc-header">
    <div>
      <h1>Laporan Riwayat Inspeksi QC Lini Work Order</h1>
      <div class="muted">PT Jatim Food Nusantara ("Snack Kentang") — Divisi Pengendalian Mutu (D4)</div>
    </div>
    <div style="text-align: right;">
      <div class="muted">Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
      <div class="muted">Tanggal cetak: <span class="mono"><?= esc($printedAt) ?></span></div>
      <div class="muted">Total catatan: <strong><?= count($historyList) ?></strong></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width: 14%;">Nomor QCI</th>
        <th style="width: 16%;">Work Order &amp; PRO</th>
        <th style="width: 12%;">Tahap</th>
        <th style="width: 7%;">Cek</th>
        <th style="width: 25%;">Ringkasan Parameter</th>
        <th style="width: 14%;">Catatan Temuan</th>
        <th style="width: 12%;">Inspektur &amp; Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($historyList === []): ?>
        <tr>
          <td colspan="7" style="text-align: center; padding: 20px;" class="muted">Tidak ada data riwayat inspeksi QCI.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($historyList as $row): ?>
          <tr>
            <td class="mono" style="font-weight: 600;"><?= esc($row['inspection_number']) ?></td>
            <td>
              <div class="mono" style="font-weight: 600;"><?= esc($row['wo_number']) ?></div>
              <div class="mono muted"><?= esc($row['pro_number']) ?></div>
              <div class="muted"><?= esc($row['fg_name']) ?></div>
            </td>
            <td><?= esc($row['wo_type'] . ' • ' . $row['level_name']) ?></td>
            <td class="mono">Ke-<?= (int) $row['check_sequence'] ?></td>
            <td><?= esc($row['param_summary']) ?></td>
            <td><?= esc($row['notes'] !== '' ? $row['notes'] : '—') ?></td>
            <td>
              <div style="font-weight: 600;"><?= esc($row['inspector_name']) ?></div>
              <div class="mono muted" style="margin-bottom: 4px;"><?= esc($row['inspected_at_fmt']) ?></div>
              <span class="badge <?= $row['result_status'] === 'LULUS' ? 'badge-pass' : 'badge-fail' ?>">
                <?= $row['result_status'] === 'LULUS' ? 'LULUS' : 'TIDAK LULUS' ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <script>
    window.addEventListener('load', function () {
      setTimeout(function () { window.print(); }, 250);
    });
  </script>
</body>
</html>
