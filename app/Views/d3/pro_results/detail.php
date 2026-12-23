<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$res = $detail['result'];
$wos = $detail['work_orders'] ?? [];
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$resultStatusLabel = ($res['status'] ?? '') === 'Inspected' ? 'Sudah Diinspeksi QC' : 'Menunggu QC Akhir';
$woStatusLabel = static fn (string $status): string => match ($status) {
    'Draft' => 'Belum Dirilis', 'Pending Material' => 'Menunggu Bahan',
    'Released' => 'Siap Dikerjakan',
    'In Progress' => 'Sedang Dikerjakan',
    'Rework' => 'Rework',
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
    <?php
    $soList = array_values(array_filter(array_map('trim', explode(',', (string) ($res['so_numbers'] ?? '')))));
    ?>
    <div class="d3-wo-meta mt-2">
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">PRO:</span> <a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $res['pro_id']) ?>"><?= esc($res['pro_number']) ?></a></div>
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">No. SO:</span> <?php if ($soList !== []): ?><?php foreach ($soList as $soNum): ?><span class="jfn-doc-pill jfn-doc-code"><?= esc($soNum) ?></span><?php endforeach; ?><?php else: ?><strong>-</strong><?php endif; ?></div>
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">Batch:</span> <?php if (! empty($res['batch_number'])): ?><span class="jfn-doc-pill jfn-doc-batch"><?= esc($res['batch_number']) ?></span><?php else: ?><strong>-</strong><?php endif; ?></div>
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">Produk:</span> <strong><?= esc($res['item_code'] . ' - ' . $res['item_name']) ?></strong></div>
    </div>
    <div class="d3-wo-meta d3-wo-meta--time mt-2">
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">Dicatat:</span> <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($res['created_at'] ?? null)) ?></strong></div>
      <div class="d3-wo-meta__item"><span class="d3-wo-meta__label">Dicatat oleh:</span> <strong><?= esc($res['created_by_name'] ?? '-') ?></strong></div>
    </div>
  </div>
  <?php if (! empty($canQcInspect) && ($res['status'] ?? '') === 'Pending QC'): ?>
    <div class="jfn-page-actions ppic-actions"><a class="btn-jfn-primary" href="<?= site_url('qc/inspection-reports/create?pro_result_id=' . (int) $res['id']) ?>">Isi QC Akhir</a></div>
  <?php endif; ?>
</div>

<div class="d3-kpi-grid">
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">Target</div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_target'], 0, ',', '.')) ?> pcs</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">Lolos QC</div><div class="jfn-kpi-value"><?= esc(number_format((float) ($res['qty_good'] ?? $res['qty_produced']), 0, ',', '.')) ?> pcs</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card"><div class="jfn-kpi-title">Rusak</div><div class="jfn-kpi-value"><?= esc(number_format((float) ($res['qty_reject'] ?? 0), 0, ',', '.')) ?> pcs</div></div></div>
  <?php $resVar = (float) ($res['qty_good'] ?? $res['qty_produced']) - (float) $res['qty_target']; ?>
  <div class="col-md-3"><div class="jfn-kpi-card"><div class="jfn-kpi-title">Selisih</div><div class="jfn-kpi-value"><?= esc(($resVar > 0 ? '+' : '') . number_format($resVar, 0, ',', '.')) ?> pcs</div><?php if (! empty($res['variance_reason'])): ?><div class="jfn-caption"><?= esc($res['variance_reason']) ?></div><?php endif; ?></div></div>
  <?php if (! empty($canViewFinancials)): ?><div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Total HPP</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['total_hpp_snapshot'])) ?></div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">HPP per Unit</div><div class="jfn-kpi-value"><?= esc($fmtRp($res['hpp_per_unit_snapshot'])) ?></div></div></div><?php endif; ?>
</div>

<section class="jfn-card">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= ! empty($canViewFinancials) ? 'Rincian HPP per WO' : 'Rincian WO' ?></h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards d3-result-hpp-table">
      <thead><tr><th scope="col">No. WO</th><th scope="col">Dibuat</th><th scope="col">No. PRO</th><th scope="col">Tahap</th><th scope="col">Status</th><th scope="col">QC</th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num d3-money">HPP Bahan</th><th scope="col" class="jfn-num d3-money">HPP Utilitas</th><th scope="col" class="jfn-num d3-money">HPP Tahap</th><?php endif; ?></tr></thead>
      <tbody>
      <?php if ($wos === []): ?><?= view('d3/partials/ui/empty_state', ['message' => 'Belum ada WO.', 'colspan' => ! empty($canViewFinancials) ? 9 : 6]) ?><?php endif; ?>
      <?php foreach ($wos as $wo): ?>
        <tr>
          <td><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?><?php if (! empty($wo['completed_at'])): ?><div class="jfn-caption">Selesai <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) ?></div><?php endif; ?></td>
          <td class="jfn-nowrap"><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $res['pro_id']) ?>"><?= esc($res['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woStatusLabel((string) $wo['status'])) ?></span></td>
          <td><span class="jfn-chip <?= $wo['qc_status'] === 'LULUS' ? 'jfn-chip-green' : ($wo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'])) ?></span></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_material_snapshot'])) ?></span></td>
          <td class="jfn-num d3-money"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_overhead_snapshot'])) ?></span></td>
          <td class="jfn-num d3-money fw-semibold"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_level_total'])) ?></span></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
