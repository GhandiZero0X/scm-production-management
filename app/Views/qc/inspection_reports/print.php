<?php
$ir          = $ir ?? [];
$params      = is_array($ir['parameters'] ?? null) ? $ir['parameters'] : [];
$resolutions = is_array($ir['resolutions'] ?? null) ? $ir['resolutions'] : [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$status      = (string) ($ir['status'] ?? 'Posted');
$irId        = (int) ($ir['id'] ?? 0);

$statusChipLabel = match ($status) {
    'Posted'       => 'IR Posted • Siap Cetak',
    'Hold Pending' => 'IR Hold Pending • Pratinjau',
    'Closed'       => 'IR Closed • Arsip Cetak',
    default        => $status . ' • Siap Cetak',
};

$statusChipClass = $status === 'Hold Pending'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';

$inspDateFormatted = formatDisplayWib((string) ($ir['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
if ($inspDateFormatted !== '-') {
    $inspDateFormatted .= ' WIB';
}
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('qc/inspection-reports') ?>" class="do-preview-back-btn">
      &larr; Kembali ke Daftar IR
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title">Cetak Inspeksi Barang Jadi</h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc($statusChipLabel) ?></span>
      </div>
      <p class="do-preview-subtitle">
        Pratinjau dokumen resmi Inspeksi Barang Jadi akhir hasil produksi <strong class="do-print-mono"><?= esc((string) ($ir['ir_number'] ?? '-')) ?></strong>.
      </p>
    </div>
  </div>
  <a href="<?= site_url('qc/inspection-reports/' . $irId . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span>Cetak Inspeksi Barang Jadi</span>
  </a>
</div>

<div class="do-print-sheet">
  <div class="do-print-header">
    <div class="do-print-brand">
      <div class="do-print-logo-box">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara">
      </div>
      <div>
        <h2 class="do-print-company">PT JATIM FOOD NUSANTARA</h2>
        <p class="do-print-company-sub">
          Divisi Quality Control &amp; Jaminan Mutu<br>
          Kawasan Industri Rungkut, Surabaya &mdash; Jawa Timur
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge">DOKUMEN MUTU RESMI</div>
      <div class="do-print-doctype">LAPORAN INSPEKSI (IR)</div>
      <div class="do-print-doc-meta">
        <span>No. IR: <strong class="do-print-mono"><?= esc((string) ($ir['ir_number'] ?? '-')) ?></strong></span>
        <span>Tanggal Inspeksi: <strong class="do-print-mono"><?= esc($inspDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title">Informasi Produksi (PRO)</div>
      <div class="do-print-kv">
        <span class="do-print-k">Nomor PRO</span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($ir['pro_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Produk (FG)</span>
        <span class="do-print-v"><?= esc((string) ($ir['item_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Kode Item</span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($ir['item_code'] ?? '-')) ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title">Status &amp; Pemeriksa</div>
      <div class="do-print-kv">
        <span class="do-print-k">Status IR</span>
        <span class="do-print-v"><?= esc($status) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Inspektur QC</span>
        <span class="do-print-v"><?= esc((string) ($ir['inspector_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Waktu Inspeksi</span>
        <span class="do-print-v do-print-mono"><?= esc($inspDateFormatted) ?></span>
      </div>
    </div>
  </div>

  <table class="do-print-table" style="margin-bottom: 16px;">
    <thead>
      <tr>
        <th style="text-align:center;">Kuantitas Diinspeksi</th>
        <th style="text-align:center;">Kuantitas Accepted (Lolos)</th>
        <th style="text-align:center;">Kuantitas Hold (Sisa)</th>
        <th style="text-align:center;">Kuantitas Rejected (Ditolak)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center; font-weight:700;" class="do-print-mono"><?= number_format((float) ($ir['qty_inspected'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#166534;" class="do-print-mono"><?= number_format((float) ($ir['qty_accepted'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#92400e;" class="do-print-mono"><?= number_format((float) ($ir['qty_hold_remaining'] ?? $ir['qty_hold'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#991b1b;" class="do-print-mono"><?= number_format((float) ($ir['qty_rejected'] ?? 0), 0, ',', '.') ?></td>
      </tr>
    </tbody>
  </table>

  <?php if (! empty($ir['hold_notes'])): ?>
    <div class="do-print-notes"><strong>Catatan Hold:</strong> <?= esc((string) $ir['hold_notes']) ?></div>
  <?php endif; ?>

  <table class="do-print-table" style="margin-bottom: 16px;">
    <thead>
      <tr>
        <th style="width:40px; text-align:center;">No</th>
        <th>Parameter Mutu</th>
        <th>Nilai / Hasil</th>
        <th style="width:110px; text-align:center;">Status</th>
        <th>Catatan</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($params === []): ?>
        <tr><td colspan="5" style="text-align:center; color:#64748b;">Detail parameter mutu tidak tersedia.</td></tr>
      <?php else: ?>
        <?php foreach ($params as $idx => $p): ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><strong class="do-print-mono"><?= esc((string) ($p['param_code'] ?? '')) ?></strong> <?= esc((string) ($p['param_name'] ?? '')) ?></td>
            <td class="do-print-mono"><?= esc((string) ($p['recorded_value_text'] ?? $p['recorded_value_num'] ?? $p['result_label'] ?? '-')) ?></td>
            <td style="text-align:center; font-weight:700; color:<?= ! empty($p['is_passed']) ? '#166534' : '#991b1b' ?>;"><?= ! empty($p['is_passed']) ? 'MEMENUHI' : 'GAGAL' ?></td>
            <td><?= esc((string) ($p['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ($resolutions !== []): ?>
    <table class="do-print-table" style="margin-bottom: 16px;">
      <thead>
        <tr>
          <th style="width:40px; text-align:center;">No</th>
          <th>Tipe Penyelesaian Hold</th>
          <th style="text-align:right;">Kuantitas</th>
          <th>Diputuskan Oleh</th>
          <th>Waktu</th>
          <th>Catatan</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($resolutions as $idx => $r): ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><?= esc((string) ($r['resolution_type'] === 'RELEASE_ACCEPTED' ? 'Release Accepted' : 'Confirm Rejected')) ?></td>
            <td style="text-align:right;" class="do-print-mono"><?= number_format((float) ($r['qty_resolved'] ?? 0), 0, ',', '.') ?></td>
            <td><?= esc((string) ($r['resolved_by_name'] ?? '-')) ?></td>
            <td class="do-print-mono"><?= formatDisplayWib((string) ($r['resolved_at'] ?? ''), 'd/m/Y H:i', '-') ?></td>
            <td><?= esc((string) ($r['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <div class="do-print-signatures" style="grid-template-columns: repeat(2, 1fr);">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Diperiksa Oleh,</div>
        <div class="do-print-sig-role">Inspektur Quality Control</div>
      </div>
      <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'inspection_reports',
          (int) ($ir['id'] ?? 0),
          'INSPECTOR',
          ! empty($ir['inspector_id']) ? (int) $ir['inspector_id'] : null,
          isset($ir['inspected_at']) ? (string) $ir['inspected_at'] : null,
          (string) ($ir['ir_number'] ?? ''),
          (string) ($ir['status'] ?? ''),
          72
      ) ?>
      <div class="do-print-sig-line"><?= esc((string) ($ir['inspector_name'] ?? $printedBy)) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Mengetahui,</div>
        <div class="do-print-sig-role">Manager PPIC / Gudang</div>
      </div>
      <div class="do-print-sig-line">Nama &amp; Tanda Tangan</div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
