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
    'PENGGANTI'   => 'PENGGANTI (Retur Approved)',
    'REPLACEMENT' => 'PENGGANTI (Retur Approved)',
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
  <style>
    @page { margin: 24px 28px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10px; color: #1f2937; margin: 0; line-height: 1.45; }
    table { width: 100%; border-collapse: collapse; }
    .header-table { border-bottom: 2px solid #111827; padding-bottom: 12px; margin-bottom: 16px; }
    .header-table td { vertical-align: top; }
    .logo-box { width: 46px; height: 46px; border: 1px solid #e5e7eb; border-radius: 6px; padding: 3px; background: #f9fafb; }
    .company-name { font-size: 13.5px; font-weight: bold; color: #111827; margin: 0; }
    .company-sub { font-size: 8.8px; color: #6b7280; margin: 2px 0 0; }
    .official-badge { display: inline-block; padding: 2px 7px; font-size: 7.5px; font-weight: bold; background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; border-radius: 3px; text-transform: uppercase; margin-bottom: 4px; }
    .doctype { font-size: 12.5px; font-weight: bold; color: #111827; margin-bottom: 4px; }
    .docmeta { font-size: 8.8px; color: #4b5563; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-weight: bold; color: #111827; }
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
  <table class="header-table">
    <tr>
      <td style="width: 55%;">
        <table>
          <tr>
            <?php if ($logoDataUri !== '') : ?>
              <td style="width: 56px; padding-right: 10px;">
                <div class="logo-box">
                  <img src="<?= $logoDataUri ?>" alt="Logo" style="width: 40px; height: 40px;">
                </div>
              </td>
            <?php endif; ?>
            <td style="vertical-align: middle;">
              <div class="company-name">PT JATIM FOOD NUSANTARA</div>
              <div class="company-sub">
                Divisi Gudang Barang Jadi &amp; Logistik Distribusi<br>
                Kawasan Industri Rungkut, Surabaya &mdash; Jawa Timur
              </div>
            </td>
          </tr>
        </table>
      </td>
      <td style="width: 45%; text-align: right;">
        <div class="official-badge">DOKUMEN PENGIRIMAN RESMI</div>
        <div class="doctype">SURAT JALAN (DELIVERY ORDER)</div>
        <div class="docmeta">
          No. Surat Jalan: <span class="mono"><?= esc($do['do_number'] ?? '-') ?></span><br>
          Tanggal Terbit: <span class="mono"><?= esc($issuedDateFormatted) ?></span>
        </div>
      </td>
    </tr>
  </table>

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

  <table class="sig-table">
    <tr>
      <td class="sig-box">
        <div class="sig-title">Pengirim,</div>
        <div class="sig-role">Admin Gudang / Logistik</div>
        <div class="sig-space"></div>
        <div class="sig-line"><?= esc($printedBy) ?></div>
      </td>
      <td class="sig-box">
        <div class="sig-title">Pengemudi / Ekspedisi,</div>
        <div class="sig-role">Armada Pengiriman</div>
        <div class="sig-space"></div>
        <div class="sig-line">Nama &amp; Tanda Tangan</div>
      </td>
      <td class="sig-box">
        <div class="sig-title">Diterima Oleh,</div>
        <div class="sig-role">Pelanggan / Penerima Barang</div>
        <div class="sig-space"></div>
        <div class="sig-line">Nama, Cap &amp; Tanda Tangan</div>
      </td>
    </tr>
  </table>
</body>
</html>
