<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Laporan Inspeksi QC Lini Work Order') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px;
      font-family: 'Plus Jakarta Sans', Arial, sans-serif;
      font-size: 12px;
      color: #2B2622;
      background: #FFFFFF;
    }
    .mono { font-family: 'Spline Sans Mono', monospace; }
    .toolbar {
      display: flex;
      justify-content: flex-end;
      gap: 8px;
      margin-bottom: 16px;
    }
    .btn {
      padding: 8px 14px;
      border-radius: 8px;
      border: 1px solid #E9E6E0;
      background: #FFFFFF;
      color: #2B2622;
      font-weight: 600;
      font-size: 12px;
      cursor: pointer;
    }
    .btn-gold {
      background: linear-gradient(135deg, #F9B115 0%, #E07A15 100%);
      border-color: transparent;
      color: #3E2723;
    }
    .doc-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      border-bottom: 2px solid #2B2622;
      padding-bottom: 12px;
      margin-bottom: 16px;
    }
    h1 { margin: 0 0 4px; font-size: 18px; }
    .muted { color: #6B645C; font-size: 11px; }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 8px;
    }
    th, td {
      border: 1px solid #E9E6E0;
      padding: 7px 8px;
      text-align: left;
      vertical-align: top;
    }
    th {
      background: #F6F4EF;
      font-weight: 700;
      font-size: 11px;
    }
    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 10.5px;
      font-weight: 700;
    }
    .badge-pass { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
    .badge-fail { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
    @media print {
      body { padding: 0; }
      .toolbar { display: none !important; }
    }
  </style>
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
