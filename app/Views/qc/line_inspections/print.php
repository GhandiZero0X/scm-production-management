<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Laporan Inspeksi QC Lini Work Order') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= base_url('assets/css/main.css') ?>" rel="stylesheet">
  <link href="<?= base_url('assets/css/qc-line-inspection-print.css') ?>" rel="stylesheet">
</head>
<body class="qci-print-body">
  <main class="qci-print-sheet">
    <div class="qci-print-toolbar">
      <button type="button" id="btn-print-close" class="btn-jfn-secondary btn-jfn-sm">Tutup</button>
      <button type="button" id="btn-print-now" class="btn-jfn-primary btn-jfn-sm">Cetak / Simpan PDF</button>
    </div>

    <section class="jfn-info-card mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
          <span class="jfn-doc-pill jfn-doc-qc mb-2">D4 · QUALITY CONTROL</span>
          <h1 class="jfn-h2">Laporan Riwayat Inspeksi QC Lini Work Order</h1>
          <div class="jfn-caption mt-1">PT Jatim Food Nusantara ("Snack Kentang") — Pengendalian Mutu In-Process (L1, L2, L3)</div>
        </div>
        <div class="text-end">
          <div class="jfn-caption">Dicetak oleh: <strong class="text-dark"><?= esc($printedBy) ?></strong></div>
          <div class="jfn-caption">Tanggal cetak: <span class="jfn-mono"><?= esc($printedAt) ?></span></div>
          <div class="jfn-caption">Total dokumen: <strong class="text-dark"><?= count($historyList) ?> QCI</strong></div>
        </div>
      </div>
    </section>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Nomor QCI</th>
            <th>Work Order &amp; PRO</th>
            <th>Tahap</th>
            <th>Cek</th>
            <th>Ringkasan Parameter</th>
            <th>Catatan Temuan</th>
            <th>Inspektur &amp; Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($historyList === []): ?>
            <tr>
              <td colspan="7" class="text-center jfn-caption py-4">Tidak ada data riwayat inspeksi QCI.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($historyList as $row): ?>
              <tr>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc"><?= esc($row['inspection_number']) ?></span></td>
                <td>
                  <div class="jfn-mono fw-semibold"><?= esc($row['wo_number']) ?></div>
                  <div class="jfn-caption jfn-mono"><?= esc($row['pro_number']) ?></div>
                  <div class="jfn-caption"><?= esc($row['fg_name']) ?></div>
                </td>
                <td class="jfn-nowrap"><?= esc($row['wo_type'] . ' • ' . $row['level_name']) ?></td>
                <td class="jfn-mono jfn-nowrap">Ke-<?= (int) $row['check_sequence'] ?></td>
                <td><?= esc($row['param_summary']) ?></td>
                <td><?= esc($row['notes'] !== '' ? $row['notes'] : '—') ?></td>
                <td class="jfn-nowrap">
                  <div class="fw-semibold"><?= esc($row['inspector_name']) ?></div>
                  <div class="jfn-caption jfn-mono mb-1"><?= esc($row['inspected_at_fmt']) ?></div>
                  <span class="jfn-chip <?= $row['result_status'] === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>">
                    <?= $row['result_status'] === 'LULUS' ? 'LULUS' : 'TIDAK LULUS' ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>

  <script src="<?= base_url('assets/js/qc-line-inspection-print.js') ?>"></script>
</body>
</html>
