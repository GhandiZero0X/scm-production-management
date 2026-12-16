<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">PRO Result &amp; Rekap HPP <?php if (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Input hasil akhir produksi hanya aktif setelah seluruh WO (L1-L3 &amp; WO-QC) berstatus Completed &amp; Lulus QC. Snapshot HPP bersih dikunci permanen.
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/results/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/results/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/results/create') ?>">+ Input PRO Result (<?= count($readyPros) ?> Siap)</a>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($success)): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
<?php if (! empty($error)): ?><div class="alert alert-warning"><?= esc($error) ?></div><?php endif; ?>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Daftar PRO Result &amp; Snapshot HPP</h2>
    <span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. PRO</th>
          <th>Produk Jadi (FG)</th>
          <th class="jfn-num">Target</th>
          <th class="jfn-num">Hasil Aktual</th>
          <th class="jfn-num">Total HPP Snapshot</th>
          <th class="jfn-num">HPP / Unit Final</th>
          <th>Status QC (IR)</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td class="jfn-num"><?= esc($fmtNum($row['qty_target'])) ?> pcs</td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($row['qty_produced'])) ?> pcs</td>
          <td class="jfn-num"><?= esc($fmtRp($row['total_hpp_snapshot'])) ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtRp($row['hpp_per_unit_snapshot'])) ?></td>
          <td><span class="jfn-chip <?= $row['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($row['status']) ?></span></td>
          <td><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/results/' . $row['id']) ?>">Detail</a></td>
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
