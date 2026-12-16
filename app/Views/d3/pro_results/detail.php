<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>"><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$res = $detail['result'];
$wos = $detail['work_orders'] ?? [];
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/results') ?>">Kembali ke Daftar PRO Result</a>
    <div class="d-flex align-items-center gap-2">
      <h1 class="jfn-h1 mb-0">PRO Result - <?= esc($res['pro_number']) ?></h1>
      <span class="jfn-chip <?= $res['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($res['status']) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0">Produk: <strong><?= esc($res['item_code'] . ' - ' . $res['item_name']) ?></strong> | Dicatat oleh: <?= esc($res['created_by_name'] ?? '-') ?></p>
  </div>
</div>

<?php if (! empty($success)): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">Qty Target PRO</div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_target'], 0, ',', '.')) ?> pcs</div><div class="jfn-kpi-caption">Satuan dasar PCS</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">Qty Hasil Aktual</div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_produced'], 0, ',', '.')) ?> pcs</div><div class="jfn-kpi-caption">Siap / sudah IR akhir QC</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Total HPP Snapshot</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['total_hpp_snapshot'])) ?></div><div class="jfn-kpi-caption">Terkunci permanen</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">HPP per Unit Final</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['hpp_per_unit_snapshot'])) ?></div><div class="jfn-kpi-caption">Total HPP / Qty Hasil</div></div></div>
</div>

<section class="jfn-card">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rincian HPP per Work Order</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>No. WO</th><th>Tahap</th><th>Status</th><th>QC</th><th class="jfn-num">HPP Bahan</th><th class="jfn-num">HPP Utilitas</th><th class="jfn-num">HPP Level</th></tr></thead>
      <tbody>
      <?php foreach ($wos as $wo): ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><span class="jfn-chip jfn-chip-green"><?= esc($wo['status']) ?></span></td>
          <td><span class="jfn-chip jfn-chip-green"><?= esc($wo['qc_status']) ?></span></td>
          <td class="jfn-num"><?= esc($fmtRp($wo['hpp_material_snapshot'])) ?></td>
          <td class="jfn-num"><?= esc($fmtRp($wo['hpp_overhead_snapshot'])) ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtRp($wo['hpp_level_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>
