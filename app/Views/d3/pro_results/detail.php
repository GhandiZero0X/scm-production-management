<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$res = $detail['result'];
$wos = $detail['work_orders'] ?? [];
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$resultStatusLabel = ($res['status'] ?? '') === 'Inspected' ? 'Sudah Diinspeksi QC' : 'Menunggu QC Akhir';
$woStatusLabel = static fn (string $status, bool $isQc = false): string => match ($status) {
    'Draft' => 'Belum Dirilis', 'Pending Material' => 'Menunggu Bahan Gudang',
    'Released' => $isQc ? 'Siap Diinspeksi QC' : 'Siap Dikerjakan',
    'In Progress' => $isQc ? 'Sedang Diinspeksi QC' : 'Sedang Dikerjakan',
    'Rework' => $isQc ? 'Inspeksi Ulang QC' : 'Perbaikan (Rework)',
    'Completed' => 'Selesai', default => $status,
};
$qcStatusLabel = static fn (string $status): string => match ($status) {
    'PENDING' => 'Menunggu QC', 'LULUS' => 'Lulus QC', 'TIDAK_LULUS' => 'Tidak Lulus QC', default => $status,
};
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/results') ?>">Kembali ke Daftar PRO Result</a>
    <div class="d-flex align-items-center gap-2">
      <h1 class="jfn-h1 mb-0">PRO Result - <?= esc($res['pro_number']) ?></h1>
      <span class="jfn-chip <?= $res['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($resultStatusLabel) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0">Produk: <strong><?= esc($res['item_code'] . ' - ' . $res['item_name']) ?></strong> | Dicatat Production oleh: <?= esc($res['created_by_name'] ?? '-') ?></p>
  </div>
  <?php if (! empty($canQcInspect) && ($res['status'] ?? '') === 'Pending QC'): ?>
    <div class="jfn-page-actions ppic-actions"><a class="btn-jfn-primary" href="<?= site_url('qc/inspection-reports/create?pro_result_id=' . (int) $res['id']) ?>">Isi IR QC Akhir</a></div>
  <?php endif; ?>
</div>

<div class="jfn-alert <?= ($res['status'] ?? '') === 'Inspected' ? 'jfn-alert-success' : 'jfn-alert-warning' ?> mb-3">
  <span><strong>Status QC Akhir:</strong> <?= ($res['status'] ?? '') === 'Inspected' ? 'Inspection Report sudah diisi QC Inspector.' : (! empty($canQcInspect) ? 'Silakan isi Inspection Report untuk menyelesaikan QC akhir.' : 'Production dan PPIC hanya memantau. Inspection Report diisi QC Inspector.') ?></span>
</div>

<div class="d3-kpi-grid">
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">Qty Target PRO</div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_target'], 0, ',', '.')) ?> pcs</div><div class="jfn-kpi-caption">Satuan dasar PCS</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">Qty Hasil Aktual</div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_produced'], 0, ',', '.')) ?> pcs</div><div class="jfn-kpi-caption">Siap / sudah IR akhir QC</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Total HPP Snapshot</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['total_hpp_snapshot'])) ?></div><div class="jfn-kpi-caption">Terkunci permanen</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">HPP per Unit Final</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['hpp_per_unit_snapshot'])) ?></div><div class="jfn-kpi-caption">Total HPP / Qty Hasil</div></div></div>
</div>

<section class="jfn-card">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rincian HPP per Work Order</h2></div>
  <div class="d3-hpp-levels">
      <?php foreach ($wos as $wo): ?>
        <div class="d3-hpp-wo-block">
          <div class="d3-hpp-wo-head">
            <span><strong><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></strong><?= ($wo['wo_type'] ?? '') === 'QC' ? ' <span class="jfn-chip jfn-chip-blue ms-1">QC Inspector</span>' : '' ?><br><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></span>
            <span class="d3-hpp-wo-chips"><span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woStatusLabel((string) $wo['status'], ($wo['wo_type'] ?? '') === 'QC')) ?></span><span class="jfn-chip <?= $wo['qc_status'] === 'LULUS' ? 'jfn-chip-green' : ($wo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'])) ?></span></span>
          </div>
          <div class="d3-hpp-wo-amounts">
            <div class="d3-hpp-amount"><span class="d3-hpp-level-label">HPP Bahan</span><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_material_snapshot'])) ?></span></div>
            <div class="d3-hpp-amount"><span class="d3-hpp-level-label">HPP Utilitas</span><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_overhead_snapshot'])) ?></span></div>
            <div class="d3-hpp-amount d3-hpp-amount--total"><span class="d3-hpp-level-label">HPP Level</span><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_level_total'])) ?></span></div>
          </div>
        </div>
      <?php endforeach; ?>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
