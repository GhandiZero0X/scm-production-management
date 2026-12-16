<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Request SPBB Lanjutan</h1>
    <p class="jfn-caption mt-1 mb-0">
      Pengecualian permintaan bahan baku tambahan bila cadangan dari Master BOM habis di Gudang Produksi. Wajib mencantumkan alasan &amp; otomatis mengirim notifikasi ke PPIC Manager.
    </p>
  </div>
  <div class="jfn-page-actions">
    <a class="btn-jfn-primary" href="<?= site_url('production/spbb-requests/create') ?>">+ Ajukan SPBB Lanjutan</a>
  </div>
</div>

<?php if (! empty($success)): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
<?php if (! empty($error)): ?><div class="alert alert-warning"><?= esc($error) ?></div><?php endif; ?>

<div class="jfn-alert jfn-alert-danger mb-3">
  <span><strong>Peringatan Pengecualian SPBB Lanjutan:</strong> Perbaikan (Rework) wajib memakai bahan cadangan dari SPBB Awal selama masih tersedia di WH-PROD. Ajukan SPBB Lanjutan hanya jika bahan cadangan benar-benar habis.</span>
</div>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Riwayat Pengajuan SPBB Lanjutan</h2>
    <span class="jfn-chip jfn-chip-amber"><?= count($rows) ?> dokumen</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. SPBB Lanjutan</th>
          <th>Work Order</th>
          <th>Acuan SPBB Awal</th>
          <th>Alasan Bahan Habis</th>
          <th>Status Gudang</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <?php $st = (string) ($row['status'] ?? 'Requested'); ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['spbb_number'] ?? $row['doc_number'] ?? '-') ?></span></td>
          <td><?= esc($row['wo_number'] ?? ('WO #' . ($row['work_order_id'] ?? '-'))) ?></td>
          <td><?= esc($row['parent_spbb_number'] ?? ($row['parent_spbb_id'] ? 'SPBB #' . $row['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($row['request_notes'] ?? $row['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($st) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?= $this->include('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
