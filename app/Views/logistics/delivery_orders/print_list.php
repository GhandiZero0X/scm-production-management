<?php
$rows      = $rows ?? [];
$kpis      = $kpis ?? [];
$printedBy = $printedBy ?? 'Admin Logistik';
$printedAt = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Rekap Surat Jalan (DO)') ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
</head>
<body>
  <div class="do-print-toolbar">
    <a href="<?= site_url('logistics/delivery-orders') ?>" class="do-print-btn">&larr; Kembali ke Daftar DO</a>
    <button type="button" class="do-print-btn do-print-btn--primary" onclick="window.print()">Cetak / Simpan PDF</button>
  </div>

  <div class="do-print-sheet">
    <div class="do-print-header">
      <div style="display:flex; align-items:center; gap:14px;">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara" style="width:54px; height:54px; object-fit:contain; flex-shrink:0;">
        <div>
          <h1 class="do-print-title" style="margin:0; font-size:18px; letter-spacing:0.02em;">PT JATIM FOOD NUSANTARA</h1>
          <p class="do-print-subtitle" style="margin:2px 0 0; font-size:12.5px; color:#6b7280;">Divisi Logistik &amp; Pengiriman &mdash; Rekap Surat Jalan (DO)</p>
        </div>
      </div>
      <div style="text-align:right; font-size:11.5px; color:#4b5563;">
        <div>Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
        <div>Waktu Cetak: <?= esc($printedAt) ?></div>
      </div>
    </div>

    <table class="do-print-table">
      <thead>
        <tr>
          <th>Nomor DO</th>
          <th>Tipe</th>
          <th>Nomor SO</th>
          <th>Pelanggan</th>
          <th>Penagihan</th>
          <th>Status</th>
          <th>Waktu Kirim</th>
          <th>Waktu Diterima</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)) : ?>
          <tr><td colspan="8" class="text-center" style="color:#6b7280;">Tidak ada data Surat Jalan.</td></tr>
        <?php else : ?>
          <?php foreach ($rows as $r) : ?>
            <?php $isBill = ($r['is_billable'] === true || $r['is_billable'] === 't' || $r['is_billable'] === 1 || $r['is_billable'] === '1'); ?>
            <tr>
              <td><strong><?= esc($r['do_number'] ?? '-') ?></strong></td>
              <td><?= esc($r['do_type'] ?? '-') ?></td>
              <td><?= esc($r['so_number'] ?? '-') ?></td>
              <td><?= esc($r['customer_name'] ?? '-') ?></td>
              <td><?= $isBill ? 'Ditagihkan' : 'Gratis' ?></td>
              <td><strong><?= esc($r['status'] ?? '-') ?></strong></td>
              <td><?= esc(! empty($r['dispatched_at']) ? substr((string) $r['dispatched_at'], 0, 16) : '-') ?></td>
              <td><?= esc(! empty($r['received_at']) ? substr((string) $r['received_at'], 0, 16) : '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</body>
</html>
