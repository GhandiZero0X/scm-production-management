<?php
$record    = $record ?? [];
$details   = is_array($record['details'] ?? null) ? $record['details'] : [];
$printedBy = $printedBy ?? 'QC Inspector';
$printedAt = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$qciId     = (int) ($record['id'] ?? 0);
$result    = strtoupper((string) ($record['result_status'] ?? '-'));

$inspDateFormatted = formatDisplayWib((string) ($record['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
if ($inspDateFormatted !== '-') {
    $inspDateFormatted .= ' WIB';
}
$statusChipClass = $result === 'TIDAK_LULUS'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('qc/line-inspections') ?>" class="do-preview-back-btn">
      &larr; Kembali ke Inspeksi Lini WO
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title">Cetak Hasil Inspeksi Per Lini WO</h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc($result) ?> &bull; Siap Cetak</span>
      </div>
      <p class="do-preview-subtitle">
        Pratinjau dokumen resmi pemeriksaan QC Lini WO <strong class="do-print-mono"><?= esc((string) ($record['inspection_number'] ?? '-')) ?></strong>.
      </p>
    </div>
  </div>
  <a href="<?= site_url('qc/line-inspections/' . $qciId . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span>Cetak Hasil Inspeksi</span>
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
      <div class="do-print-doctype">INSPEKSI QC LINI WO</div>
      <div class="do-print-doc-meta">
        <span>No. QCI: <strong class="do-print-mono"><?= esc((string) ($record['inspection_number'] ?? '-')) ?></strong></span>
        <span>Tanggal Inspeksi: <strong class="do-print-mono"><?= esc($inspDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title">Informasi Work Order</div>
      <div class="do-print-kv">
        <span class="do-print-k">Nomor WO</span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($record['wo_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Tahap / Lini</span>
        <span class="do-print-v"><?= esc((string) ($record['wo_type'] ?? '-')) ?> (Pengecekan ke-<?= (int) ($record['check_sequence'] ?? 1) ?>)</span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Nomor PRO</span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($record['pro_number'] ?? '-')) ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title">Status &amp; Pemeriksa</div>
      <div class="do-print-kv">
        <span class="do-print-k">Keputusan QC</span>
        <span class="do-print-v"><?= esc($result) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k">Inspektur QC</span>
        <span class="do-print-v"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></span>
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
        <th style="width:40px; text-align:center;">No</th>
        <th>Parameter Mutu</th>
        <th>Hasil Ukur</th>
        <th style="width:110px; text-align:center;">Status</th>
        <th>Catatan</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($details === []): ?>
        <tr><td colspan="5" style="text-align:center; color:#64748b;">Detail parameter tidak tersedia.</td></tr>
      <?php else: ?>
        <?php foreach ($details as $idx => $d): ?>
          <?php
          $valText = ($d['measured_value'] ?? null) !== null && $d['measured_value'] !== ''
              ? ($d['measured_value'] . (! empty($d['unit_label']) ? ' ' . $d['unit_label'] : ''))
              : (string) ($d['result_label'] ?? '-');
          ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><strong class="do-print-mono"><?= esc((string) ($d['param_code'] ?? '')) ?></strong> <?= esc((string) ($d['param_name'] ?? '')) ?></td>
            <td class="do-print-mono"><?= esc($valText) ?></td>
            <td style="text-align:center; font-weight:700; color:<?= ! empty($d['is_passed']) ? '#166534' : '#991b1b' ?>;"><?= ! empty($d['is_passed']) ? 'LULUS' : 'GAGAL' ?></td>
            <td><?= esc((string) ($d['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="do-print-notes">
    <strong>Catatan Temuan QC:</strong>
    <?= esc(! empty($record['notes']) ? (string) $record['notes'] : 'Tidak ada catatan temuan.') ?>
  </div>

  <div class="do-print-signatures" style="grid-template-columns: repeat(2, 1fr);">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Diperiksa Oleh,</div>
        <div class="do-print-sig-role">Inspektur Quality Control</div>
      </div>
      <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'wo_qc_inspections',
          (int) ($record['id'] ?? 0),
          'INSPECTOR',
          ! empty($record['inspector_id']) ? (int) $record['inspector_id'] : null,
          isset($record['inspected_at']) ? (string) $record['inspected_at'] : null,
          (string) ($record['inspection_number'] ?? ''),
          '',
          72
      ) ?>
      <div class="do-print-sig-line"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title">Mengetahui,</div>
        <div class="do-print-sig-role">Supervisor Produksi / PPIC</div>
      </div>
      <div class="do-print-sig-line">Nama &amp; Tanda Tangan</div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
