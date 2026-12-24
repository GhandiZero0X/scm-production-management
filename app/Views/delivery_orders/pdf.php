<?php
$do          = $do ?? [];
$items       = is_array($do['items'] ?? null) ? $do['items'] : [];
$printedBy   = $printedBy ?? 'Admin Logistik';
$logoDataUri = $logoDataUri ?? '';
$doType      = strtoupper((string) ($do['do_type'] ?? 'REGULER'));

$whOrigin = $doType === 'REJECT'
    ? 'Gudang Cacat (WH-DEFECT)'
    : 'Gudang Barang Jadi (FG)';

$doTypeLabel = match ($doType) {
    'REGULER'     => 'REGULER (Gudang Barang Jadi)',
    'REJECT'      => 'REJECT (Gudang Cacat)',
    'PENGGANTI'   => 'PENGGANTI (Retur Disetujui)',
    'REPLACEMENT' => 'PENGGANTI (Retur Disetujui)',
    default       => $doType,
};

$monthNames = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

$rawIssuedDate = (string) ($do['created_at'] ?? ($do['dispatched_at'] ?? ''));
if ($rawIssuedDate !== '' && ($ts = strtotime($rawIssuedDate)) !== false) {
    $issuedDateFormatted = date('d', $ts) . ' ' . ($monthNames[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
} else {
    $nowWib = \App\Libraries\AppClock::nowWib();
    $issuedDateFormatted = $nowWib->format('d') . ' ' . ($monthNames[(int) $nowWib->format('n')] ?? $nowWib->format('M')) . ' ' . $nowWib->format('Y');
}

$dispatchedText = '-';
if (! empty($do['dispatched_at']) && ($dispTs = strtotime((string) $do['dispatched_at'])) !== false) {
    $dispatchedText = date('d/m/Y H:i', $dispTs) . ' WIB';
} elseif (! empty($do['dispatched_at'])) {
    $dispatchedText = substr((string) $do['dispatched_at'], 0, 16);
}

$totalQty = 0.0;
foreach ($items as $it) {
    $totalQty += (float) ($it['qty_delivered'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Surat Jalan (Delivery Order)') ?></title>
  <?php
  $pageSize     = 'A4 portrait';
  $pageMargin   = '10mm 10mm 14mm 10mm';
  $baseFontSize = '8.5pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-weight: bold; color: #0f172a; }
    .info-grid { width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 16px; }
    .info-cell { width: 48.5%; border: 1px solid #d1d5db; border-radius: 6px; padding: 10px 12px; vertical-align: top; background: #ffffff; }
    .info-gap { width: 3%; }
    .box-title { font-size: 8px; font-weight: bold; color: #6b7280; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
    .kv-table td { padding: 2px 0; vertical-align: top; font-size: 9.2px; }
    .kv-k { width: 78px; color: #6b7280; }
    .items-table { margin-bottom: 14px; }
    .items-table th, .items-table td { border: 1px solid #d1d5db; padding: 7px 9px; text-align: left; vertical-align: middle; font-size: 9.2px; }
    .items-table th { background: #f3f4f6; font-weight: bold; color: #374151; font-size: 8.8px; }
    .items-table tfoot td { background: #f9fafb; font-weight: bold; }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .notes-box { border: 1px dashed #9ca3af; background: #f9fafb; padding: 9px 12px; margin-bottom: 20px; font-size: 9.2px; color: #374151; }
    .sig-table { border-collapse: separate; border-spacing: 10px 0; margin-left: -10px; margin-right: -10px; width: calc(100% + 20px); }
    .sig-box { width: 33.33%; border: 1px solid #d1d5db; padding: 10px; text-align: center; vertical-align: top; height: 105px; }
    .sig-title { font-size: 9.2px; font-weight: bold; color: #111827; }
    .sig-role { font-size: 8px; color: #6b7280; margin-top: 2px; }
    .sig-space { height: 50px; }
    .sig-line { border-top: 1px solid #6b7280; padding-top: 4px; font-size: 8.3px; color: #374151; margin: 0 6px; }
  </style>
</head>
<body>
  <?php
  $divisionName = 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI GUDANG BARANG JADI & LOGISTIK';
  $docTitle     = 'SURAT JALAN (DELIVERY ORDER)';
  $docNumber    = (string) ($do['do_number'] ?? '');
  $docSubtitle  = 'Tanggal Terbit: ' . $issuedDateFormatted;
  require $__sharedDir . '_official_letterhead.php';
  ?>

  <table class="info-grid">
    <tr>
      <td class="info-cell">
        <div class="box-title">Tujuan Pengiriman</div>
        <table class="kv-table">
          <tr>
            <td class="kv-k">Pelanggan</td>
            <td><strong><?= esc($do['customer_name'] ?? '-') ?></strong></td>
          </tr>
          <tr>
            <td class="kv-k">PIC / Kontak</td>
            <td><?= esc(! empty($do['customer_contact']) ? $do['customer_contact'] : '-') ?></td>
          </tr>
          <tr>
            <td class="kv-k">Alamat</td>
            <td><?= esc($do['shipping_address'] ?? '-') ?></td>
          </tr>
        </table>
      </td>
      <td class="info-gap"></td>
      <td class="info-cell">
        <div class="box-title">Detail Dokumen &amp; Gudang</div>
        <table class="kv-table">
          <tr>
            <td class="kv-k">Tipe DO</td>
            <td><strong><?= esc($doTypeLabel) ?></strong></td>
          </tr>
          <tr>
            <td class="kv-k">Referensi SO</td>
            <td class="mono"><?= esc($do['so_number'] ?? '-') ?></td>
          </tr>
          <tr>
            <td class="kv-k">Gudang Asal</td>
            <td><?= esc($whOrigin) ?></td>
          </tr>
          <tr>
            <td class="kv-k">Waktu Kirim</td>
            <td class="mono"><?= esc($dispatchedText) ?></td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <table class="items-table">
    <thead>
      <tr>
        <th class="text-center" style="width: 6%;">No</th>
        <th style="width: 16%;">Kode Barang</th>
        <th style="width: 30%;">Nama Barang</th>
        <th class="text-right" style="width: 14%;">Jumlah Kirim</th>
        <th style="width: 10%;">Satuan</th>
        <th style="width: 24%;">Keterangan</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($items)) : ?>
        <tr><td colspan="6" class="text-center" style="color: #6b7280; padding: 14px;">Tidak ada item pengiriman.</td></tr>
      <?php else : ?>
        <?php foreach ($items as $idx => $it) : ?>
          <tr>
            <td class="text-center"><?= $idx + 1 ?></td>
            <td class="mono"><?= esc($it['item_code'] ?? '-') ?></td>
            <td><?= esc($it['item_name'] ?? '-') ?></td>
            <td class="text-right mono"><?= number_format((float) ($it['qty_delivered'] ?? 0), 2, ',', '.') ?></td>
            <td><?= esc($it['unit_code'] ?? 'PCS') ?></td>
            <td>Sesuai Batch &amp; Segel QC</td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="3" class="text-right">Total Kuantitas Pengiriman:</td>
        <td class="text-right mono"><?= number_format($totalQty, 2, ',', '.') ?></td>
        <td colspan="2">PCS (<?= count($items) ?> Baris Item)</td>
      </tr>
    </tfoot>
  </table>

  <div class="notes-box">
    <strong>Catatan Pengiriman &amp; Ekspedisi:</strong>
    <?= esc(! empty($do['delivery_notes']) ? $do['delivery_notes'] : 'Pastikan barang diterima dalam kondisi baik dan tersegel.') ?>
  </div>

  <?php
  $doId     = (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0);
  $doNum    = (string) ($do['do_number'] ?? '');
  $doStatus = (string) ($do['status'] ?? '');
  $qrSender = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      ! empty($do['dispatched_by']) ? 'DISPATCHED' : 'CREATED',
      ! empty($do['dispatched_by']) ? (int) $do['dispatched_by'] : (! empty($do['created_by']) ? (int) $do['created_by'] : null),
      ! empty($do['dispatched_at']) ? (string) $do['dispatched_at'] : (! empty($do['created_at']) ? (string) $do['created_at'] : null),
      $doNum,
      $doStatus,
      50
  );
  $qrReceived = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      'RECEIVED',
      ! empty($do['received_confirmed_by']) ? (int) $do['received_confirmed_by'] : null,
      ! empty($do['received_at']) ? (string) $do['received_at'] : null,
      $doNum,
      $doStatus,
      50
  );
  ?>
  <table class="sig-table">
    <tr>
      <td class="sig-box">
        <div class="sig-title">Pengirim,</div>
        <div class="sig-role">Admin Gudang / Logistik</div>
        <?= $qrSender ?>
        <div class="sig-line"><?= esc((string) ($do['dispatched_by_name'] ?? $do['created_by_name'] ?? $printedBy)) ?></div>
      </td>
      <td class="sig-box">
        <div class="sig-title">Pengemudi / Ekspedisi,</div>
        <div class="sig-role">Armada Pengiriman</div>
        <div class="sig-space"></div>
        <div class="sig-line">Nama &amp; Tanda Tangan</div>
      </td>
      <td class="sig-box">
        <div class="sig-title">Diterima Oleh,</div>
        <div class="sig-role">Pelanggan / Konfirmasi Sistem</div>
        <?= $qrReceived ?>
        <div class="sig-line"><?= esc((string) ($do['received_confirmed_by_name'] ?? 'Nama, Cap & Tanda Tangan')) ?></div>
      </td>
    </tr>
  </table>
</body>
</html>
