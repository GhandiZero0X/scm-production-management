<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$pendingWos   = $notifData['pending_material'] ?? [];
$spbbLanjutan = $notifData['spbb_lanjutan'] ?? [];
$nearExpiry   = $notifData['near_expiry'] ?? [];
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Notifikasi Produksi (PPIC)</h1>
    <p class="jfn-caption mt-1 mb-0">
      Pemantauan peringatan Pending Material, pengecualian pengajuan SPBB Lanjutan, dan sisa bahan baku WH-PROD mendekati kedaluwarsa.
    </p>
  </div>
  <span class="jfn-chip jfn-chip-amber"><?= (int) ($notifData['total_count'] ?? 0) ?> Notifikasi Aktif</span>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--red"><div class="jfn-kpi-title">WO Pending Material</div><div class="jfn-kpi-value"><?= count($pendingWos) ?> WO</div><div class="jfn-kpi-caption">Tertahan karena stok kurang</div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">Pengajuan SPBB Lanjutan</div><div class="jfn-kpi-value"><?= count($spbbLanjutan) ?> Dokumen</div><div class="jfn-kpi-caption">Pengecualian bahan cadangan habis</div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">WH-PROD Near-Expiry</div><div class="jfn-kpi-value"><?= count($nearExpiry) ?> Batch</div><div class="jfn-kpi-caption">Prioritas pemakaian FEFO</div></div></div>
</div>

<!-- 1. Pending Material -->
<section class="jfn-info-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">1. Work Order Tertahan (Pending Material)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>No. WO</th><th>No. PRO</th><th>Tahap</th><th>Produk FG</th><th class="jfn-num">Target</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php if ($pendingWos === []): ?>
        <tr><td colspan="6" class="text-center jfn-caption">Tidak ada WO berstatus Pending Material.</td></tr>
      <?php endif; ?>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></td>
          <td><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></td>
          <td class="jfn-num"><?= esc(number_format((float) $wo['qty_target'], 0, ',', '.')) ?> pcs</td>
          <td><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders/' . $wo['id']) ?>">Pantau WO</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 2. Pengajuan SPBB Lanjutan -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">2. Notifikasi Pengajuan SPBB Lanjutan (Evaluasi Takaran BOM)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead><tr><th>No. SPBB Lanjutan</th><th>Work Order</th><th>Acuan SPBB Awal</th><th>Alasan Bahan Habis</th><th>Status Gudang</th></tr></thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php $st = (string) ($spbb['status'] ?? 'Requested'); ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? '-'))) ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? 'SPBB #' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? '-') ?></td>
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
