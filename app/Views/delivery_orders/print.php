<?php
$do        = $do ?? [];
$items     = is_array($do['items'] ?? null) ? $do['items'] : [];
$printedBy = $printedBy ?? 'Admin Logistik';
$doType    = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
$status    = (string) ($do['status'] ?? 'Siap Kirim');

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

$statusChipLabel = match ($status) {
    'Kirim'      => 'DO Diposting Kirim • Siap Cetak',
    'Diterima'   => 'DO Diterima • Arsip Cetak',
    'Siap Kirim' => 'DO Siap Kirim • Siap Cetak',
    default      => $status . ' • Siap Cetak',
};

$statusChipClass = $status === 'Siap Kirim'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';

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
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Action Header (disembunyikan saat cetak) -->
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('delivery-orders') ?>" class="do-preview-back-btn">
      &larr; Kembali ke Daftar DO
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title">Cetak Surat Jalan (Delivery Order)</h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc($statusChipLabel) ?></span>
      </div>
      <p class="do-preview-subtitle">
        Pratinjau dokumen Surat Jalan resmi setelah penerbitan Nomor DO <strong class="do-print-mono"><?= esc($do['do_number'] ?? '-') ?></strong>.
      </p>
    </div>
  </div>
  <a href="<?= site_url('delivery-orders/' . (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0) . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span>Cetak Surat Jalan</span>
  </a>
</div>

<!-- Printable Document Sheet -->
<div class="do-print-sheet">
  <div class="do-print-header">
    <div class="do-print-brand">
      <div class="do-print-logo-box">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara">
      </div>
      <div>
        <h2 class="do-print-company">PT JATIM FOOD NUSANTARA</h2>
        <p class="do-print-company-sub">
          Divisi Gudang Barang Jadi &amp; Logistik Distribusi<br>
          Kawasan Industri Rungkut, Surabaya &mdash; Jawa Timur
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge">DOKUMEN PENGIRIMAN RESMI</div>
      <div class="do-print-doctype">SURAT JALAN (DELIVERY ORDER)</div>
      <div class="do-print-doc-meta">
        <span>No. Surat Jalan: <strong class="do-print-mono"><?= esc($do['do_number'] ?? '-') ?></strong></span>
        <span>Tanggal Terbit: <strong class="do-print-mono"><?= esc($issuedDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title">Tujuan Pengiriman</div>
      <div class="do-print-kv">
        <span class="do-print-k">Pelanggan</span>
        <strong><?= esc($do['customer_name'] ?? '-') ?></strong>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">PIC / Kontak</span>
        <span><?= esc(! empty($do['customer_contact']) ? $do['customer_contact'] : '-') ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Alamat</span>
        <span><?= esc($do['shipping_address'] ?? '-') ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title">Detail Dokumen &amp; Gudang</div>
      <div class="do-print-kv">
        <span class="do-print-k">Tipe DO</span>
        <strong><?= esc($doTypeLabel) ?></strong>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Referensi SO</span>
        <span class="do-print-mono"><?= esc($do['so_number'] ?? '-') ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Gudang Asal</span>
        <span><?= esc($whOrigin) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Waktu Kirim</span>
        <span class="do-print-mono"><?= esc($dispatchedText) ?></span>
      </div>
    </div>
  </div>

  <div class="do-print-table-wrap">
    <table class="do-print-table">
      <thead>
        <tr>
          <th class="text-center" style="width:48px;">No</th>
          <th style="width:120px;">Kode Barang</th>
          <th>Nama Barang</th>
          <th class="text-right" style="width:120px;">Jumlah Kirim</th>
          <th style="width:80px;">Satuan</th>
          <th style="width:180px;">Keterangan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)) : ?>
          <tr><td colspan="6" class="text-center" style="color:#6b7280;">Tidak ada item pengiriman.</td></tr>
        <?php else : ?>
          <?php foreach ($items as $idx => $it) : ?>
            <tr>
              <td class="text-center"><?= $idx + 1 ?></td>
              <td><span class="do-print-mono"><?= esc($it['item_code'] ?? '-') ?></span></td>
              <td><?= esc($it['item_name'] ?? '-') ?></td>
              <td class="do-print-qty"><?= number_format((float) ($it['qty_delivered'] ?? 0), 2, ',', '.') ?></td>
              <td><?= esc($it['unit_code'] ?? 'PCS') ?></td>
              <td>Sesuai Batch &amp; Segel QC</td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" class="text-right"><strong>Total Kuantitas Pengiriman:</strong></td>
          <td class="do-print-qty"><strong><?= number_format($totalQty, 2, ',', '.') ?></strong></td>
          <td colspan="2">PCS (<?= count($items) ?> Baris Item)</td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="do-print-notes">
    <strong>Catatan Pengiriman &amp; Ekspedisi:</strong>
    <?= esc(! empty($do['delivery_notes']) ? $do['delivery_notes'] : 'Pastikan barang diterima dalam kondisi baik dan tersegel.') ?>
  </div>

  <?php
  $doId = (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0);
  $doNum = (string) ($do['do_number'] ?? '');
  $senderUserId = ! empty($do['dispatched_by']) ? (int) $do['dispatched_by'] : (! empty($do['created_by']) ? (int) $do['created_by'] : null);
  $senderRole   = ! empty($do['dispatched_by']) ? 'DISPATCHED' : 'CREATED';
  $senderAt     = ! empty($do['dispatched_by']) ? ($do['dispatched_at'] ?? null) : ($do['created_at'] ?? null);
  $qrSender = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      $senderRole,
      $senderUserId,
      $senderAt !== null ? (string) $senderAt : null,
      $doNum,
      $status,
      72
  );
  $qrReceived = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      'RECEIVED',
      ! empty($do['received_confirmed_by']) ? (int) $do['received_confirmed_by'] : null,
      isset($do['received_at']) ? (string) $do['received_at'] : null,
      $doNum,
      $status,
      72
  );
  ?>
  <div class="do-print-signatures">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Pengirim,</div>
        <div class="do-print-sig-role">Admin Gudang / Logistik</div>
      </div>
      <?= $qrSender ?>
      <div class="do-print-sig-line"><?= esc($printedBy) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Pengemudi / Ekspedisi,</div>
        <div class="do-print-sig-role">Armada Pengiriman</div>
      </div>
      <div class="do-print-sig-line">Nama &amp; Tanda Tangan</div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Diterima Oleh,</div>
        <div class="do-print-sig-role">Pelanggan / Penerima Barang</div>
      </div>
      <?= $qrReceived ?>
      <div class="do-print-sig-line">Nama, Cap &amp; Tanda Tangan</div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
