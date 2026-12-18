<?php
$do        = $do ?? [];
$items     = is_array($do['items'] ?? null) ? $do['items'] : [];
$printedBy = $printedBy ?? 'Admin Logistik';
$printedAt = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$doType    = (string) ($do['do_type'] ?? 'REGULER');
$whOrigin  = $doType === 'REJECT' ? 'Gudang Cacat (WH-DEFECT)' : 'Gudang Barang Jadi (WH-FG)';
$totalQty  = 0.0;
foreach ($items as $it) {
    $totalQty += (float) ($it['qty_delivered'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Cetak Surat Jalan (DO)') ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
</head>
<body>
  <div class="do-print-toolbar">
    <a href="<?= site_url('logistics/delivery-orders') ?>" class="do-print-btn">&larr; Kembali ke Daftar DO</a>
    <button type="button" class="do-print-btn do-print-btn--primary" onclick="window.print()">Cetak Surat Jalan</button>
  </div>

  <div class="do-print-sheet">
    <div class="do-print-header">
      <div style="display:flex; align-items:center; gap:14px;">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara" style="width:54px; height:54px; object-fit:contain; flex-shrink:0;">
        <div>
          <h1 class="do-print-title" style="margin:0; font-size:18px; letter-spacing:0.02em;">PT JATIM FOOD NUSANTARA</h1>
          <p class="do-print-subtitle" style="margin:2px 0 0; font-size:12.5px; color:#6b7280;">Divisi Logistik &amp; Pengiriman &mdash; Surat Jalan (DO)</p>
        </div>
      </div>
      <div style="text-align:right;">
        <div class="do-print-docno"><?= esc($do['do_number'] ?? '-') ?></div>
        <div style="font-size:11.5px; color:#4b5563;">Status: <strong><?= esc($do['status'] ?? '-') ?></strong></div>
        <div style="font-size:11px; color:#6b7280;">Dicetak: <?= esc($printedAt) ?></div>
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
          <span class="do-print-k">Alamat</span>
          <span><?= esc($do['shipping_address'] ?? '-') ?></span>
        </div>
      </div>

      <div class="do-print-box">
        <div class="do-print-box-title">Detail Dokumen &amp; Gudang</div>
        <div class="do-print-kv">
          <span class="do-print-k">Tipe DO</span>
          <strong><?= esc($doType) ?></strong>
        </div>
        <div class="do-print-kv">
          <span class="do-print-k">Referensi SO</span>
          <span><?= esc($do['so_number'] ?? '-') ?></span>
        </div>
        <div class="do-print-kv">
          <span class="do-print-k">Gudang Asal</span>
          <span><?= esc($whOrigin) ?></span>
        </div>
        <div class="do-print-kv">
          <span class="do-print-k">Waktu Kirim</span>
          <span><?= esc(! empty($do['dispatched_at']) ? substr((string) $do['dispatched_at'], 0, 16) : '-') ?></span>
        </div>
      </div>
    </div>

    <table class="do-print-table">
      <thead>
        <tr>
          <th class="text-center" style="width:48px;">No</th>
          <th>Kode Barang</th>
          <th>Nama Barang</th>
          <th class="text-right">Jumlah Kirim</th>
          <th>Satuan</th>
          <th>Keterangan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)) : ?>
          <tr><td colspan="6" class="text-center" style="color:#6b7280;">Tidak ada item pengiriman.</td></tr>
        <?php else : ?>
          <?php foreach ($items as $idx => $it) : ?>
            <tr>
              <td class="text-center"><?= $idx + 1 ?></td>
              <td><strong><?= esc($it['item_code'] ?? '-') ?></strong></td>
              <td><?= esc($it['item_name'] ?? '-') ?></td>
              <td class="text-right"><strong><?= number_format((float) ($it['qty_delivered'] ?? 0), 2, ',', '.') ?></strong></td>
              <td><?= esc($it['unit_code'] ?? 'PCS') ?></td>
              <td>Sesuai Batch &amp; Segel QC</td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" class="text-right"><strong>Total Kuantitas Pengiriman:</strong></td>
          <td class="text-right"><strong><?= number_format($totalQty, 2, ',', '.') ?></strong></td>
          <td colspan="2"><?= count($items) ?> Baris Item</td>
        </tr>
      </tfoot>
    </table>

    <div class="do-print-notes">
      <strong>Catatan Pengiriman &amp; Ekspedisi:</strong>
      <?= esc(! empty($do['delivery_notes']) ? $do['delivery_notes'] : 'Pastikan barang diterima dalam kondisi baik dan tersegel.') ?>
    </div>

    <div class="do-print-signatures">
      <div class="do-print-sig-box">
        <div>
          <div><strong>Pengirim,</strong></div>
          <div style="font-size:11px; color:#6b7280;">Admin Gudang / Logistik</div>
        </div>
        <div class="do-print-sig-line"><?= esc($printedBy) ?></div>
      </div>
      <div class="do-print-sig-box">
        <div>
          <div><strong>Pengemudi / Ekspedisi,</strong></div>
          <div style="font-size:11px; color:#6b7280;">Armada Pengiriman</div>
        </div>
        <div class="do-print-sig-line">Nama &amp; Tanda Tangan</div>
      </div>
      <div class="do-print-sig-box">
        <div>
          <div><strong>Diterima Oleh,</strong></div>
          <div style="font-size:11px; color:#6b7280;">Pelanggan / Penerima Barang</div>
        </div>
        <div class="do-print-sig-line">Nama, Cap &amp; Tanda Tangan</div>
      </div>
    </div>
  </div>
</body>
</html>
