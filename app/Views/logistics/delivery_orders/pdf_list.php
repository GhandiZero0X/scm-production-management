<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$printedBy   = $printedBy ?? 'Admin Logistik';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Rekap Surat Jalan (DO)') ?></title>
  <style>
    @page { margin: 16px 20px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .header-table { border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
    .header-table td { vertical-align: top; }
    .brand-title { font-size: 13px; font-weight: bold; color: #111827; margin: 0; }
    .brand-sub { font-size: 8.5px; color: #6b7280; margin: 2px 0 0; }
    .meta { text-align: right; font-size: 8.5px; color: #4b5563; line-height: 1.45; }
    .data-table th, .data-table td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #f3f4f6; font-weight: bold; font-size: 8px; color: #374151; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 8px; }
    .text-center { text-align: center !important; }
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
              <div class="brand-title">PT JATIM FOOD NUSANTARA</div>
              <div class="brand-sub">Divisi Logistik &amp; Pengiriman &mdash; Rekap Surat Jalan (DO)</div>
            </td>
          </tr>
        </table>
      </td>
      <td class="meta" style="width: 35%;">
        <div>Dicetak oleh: <strong><?= esc($printedBy) ?></strong></div>
        <div>Waktu Cetak: <span class="mono"><?= esc($printedAt) ?></span></div>
        <div>Total Dokumen: <strong><?= count($rows) ?> DO</strong></div>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 14%;">Nomor DO</th>
        <th style="width: 10%;">Tipe</th>
        <th style="width: 14%;">Nomor SO</th>
        <th style="width: 22%;">Pelanggan</th>
        <th style="width: 10%;">Penagihan</th>
        <th style="width: 10%;">Status</th>
        <th style="width: 10%;">Waktu Kirim</th>
        <th style="width: 10%;">Waktu Diterima</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)) : ?>
        <tr><td colspan="8" class="text-center" style="padding: 16px; color: #6b7280;">Tidak ada data Surat Jalan.</td></tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php $isBill = ($r['is_billable'] === true || $r['is_billable'] === 't' || $r['is_billable'] === 1 || $r['is_billable'] === '1'); ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($r['do_number'] ?? '-')) ?></strong></td>
            <td><?= esc((string) ($r['do_type'] ?? '-')) ?></td>
            <td class="mono"><?= esc((string) ($r['so_number'] ?? '-')) ?></td>
            <td><?= esc((string) ($r['customer_name'] ?? '-')) ?></td>
            <td><?= $isBill ? 'Ditagihkan' : 'Gratis' ?></td>
            <td><strong><?= esc((string) ($r['status'] ?? '-')) ?></strong></td>
            <td class="mono"><?= esc(! empty($r['dispatched_at']) ? substr((string) $r['dispatched_at'], 0, 16) : '-') ?></td>
            <td class="mono"><?= esc(! empty($r['received_at']) ? substr((string) $r['received_at'], 0, 16) : '-') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="footer-note">PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production &bull; Dicetak otomatis via DomPDF</div>
</body>
</html>
