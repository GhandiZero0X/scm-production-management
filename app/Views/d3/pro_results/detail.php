<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$res = $detail['result'];
$wos = $detail['work_orders'] ?? [];
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$resultStatusLabel = ($res['status'] ?? '') === 'Inspected' ? lang('Production.pro_results.status_inspected') : lang('Production.pro_results.status_waiting_qc');
$woStatusLabel = static fn (string $status): string => match ($status) {
    'Draft' => lang('Production.wo.status_draft'), 'Pending Material' => lang('Production.wo.status_pending_mat'),
    'Released' => lang('Production.wo.status_released'),
    'In Progress' => lang('Production.wo.status_in_progress'),
    'Rework' => lang('Production.wo.status_rework'),
    'Completed' => lang('Production.wo.status_completed'), default => $status,
};
$qcStatusLabel = static fn (string $status): string => match ($status) {
    'PENDING' => lang('Production.wo.qc_waiting'), 'LULUS' => lang('Production.wo.qc_pass'), 'TIDAK_LULUS' => lang('Production.wo.qc_fail'), default => $status,
};
?>
<?php
$soList = array_values(array_filter(array_map('trim', explode(',', (string) ($res['so_numbers'] ?? '')))));
?>
<!-- Header Bar (selaras pola detail Retur & PRO) -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="d-inline-flex align-items-center gap-1 text-decoration-none text-muted small fw-medium mb-2" href="<?= site_url('production/results') ?>">
      &larr; <?= esc(lang('Production.pro_results.back_to_list')) ?>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-mono fw-semibold px-3 py-1 rounded ux-bg-badge-warning-bg ux-c-badge-warning-text ux-fs-1-15rem ux-bd-1px-solid-badge-warning-border" >
        <?= esc($res['pro_number']) ?>
      </span>
      <span class="jfn-chip <?= $res['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($resultStatusLabel) ?></span>
    </div>
  </div>
  <div class="jfn-page-actions ppic-actions d-flex flex-wrap gap-2">
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.xlsx?pro_number=' . urlencode((string) $res['pro_number'])) ?>">
      <i class="bi bi-file-earmark-excel text-success" aria-hidden="true"></i>
      <span><?= esc(lang('Production.pro_results.dl_excel_mat')) ?></span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.pdf?pro_number=' . urlencode((string) $res['pro_number'])) ?>">
      <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
      <span><?= esc(lang('Production.pro_results.dl_pdf_mat')) ?></span>
    </a>
    <?php if (! empty($canViewFinancials)): ?>
      <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/production-hpp/export.xlsx?pro_number=' . urlencode((string) $res['pro_number'])) ?>">
        <i class="bi bi-file-earmark-excel text-success" aria-hidden="true"></i>
        <span><?= esc(lang('Production.pro_results.dl_excel_hpp')) ?></span>
      </a>
      <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/production-hpp/export.pdf?pro_number=' . urlencode((string) $res['pro_number'])) ?>">
        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
        <span><?= esc(lang('Production.pro_results.dl_pdf_hpp')) ?></span>
      </a>
    <?php endif; ?>
    <?php if (! empty($canQcInspect) && ($res['status'] ?? '') === 'Pending QC'): ?>
      <a class="btn-jfn-primary d-inline-flex align-items-center gap-2" href="<?= site_url('qc/inspection-reports/create?pro_result_id=' . (int) $res['id']) ?>">
        <i class="bi bi-clipboard-check" aria-hidden="true"></i>
        <span><?= esc(lang('Production.pro_results.fill_final_qc')) ?></span>
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- 2-Card Header Grid -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.pro_results.hdr_info')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_pro_ref')) ?></div>
          <div class="jfn-kv-value"><a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . (int) $res['pro_id']) ?>"><?= esc($res['pro_number']) ?></a></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_so_ref')) ?></div>
          <div class="jfn-kv-value d-flex flex-wrap gap-1">
            <?php if ($soList !== []): ?>
              <?php foreach ($soList as $soNum): ?><span class="jfn-doc-pill jfn-doc-so"><?= esc($soNum) ?></span><?php endforeach; ?>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_batch')) ?></div>
          <div class="jfn-kv-value">
            <?php if (! empty($res['batch_number'])): ?>
              <span class="jfn-doc-pill jfn-doc-batch"><?= esc($res['batch_number']) ?></span>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_product')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($res['item_code'] . ' - ' . $res['item_name']) ?></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_expired_locked')) ?></div>
          <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
            <?php
            $resExpDate   = (string) ($res['expired_date'] ?? '');
            $resShelfLife = (int) ($res['shelf_life_months_snapshot'] ?? 6);
            $resPackDate  = (string) ($res['packaging_date'] ?? '');
            ?>
            <?php if ($resExpDate !== ''): ?>
              <span class="jfn-mono fw-semibold d-inline-flex align-items-center gap-1"><i class="bi bi-calendar3 text-secondary" aria-hidden="true"></i><?= esc(date('d/m/Y', strtotime($resExpDate))) ?></span>
              <span class="jfn-caption">
                <?= esc($resPackDate !== ''
                    ? lang('Production.pro_results.expired_source_hint', ['date' => date('d/m/Y', strtotime($resPackDate)), 'months' => $resShelfLife])
                    : lang('Production.pro_results.expired_source_short', ['months' => $resShelfLife])) ?>
              </span>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.pro_results.hdr_status_rec')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_status_result')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip <?= $res['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($resultStatusLabel) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_recorded_by')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($res['created_by_name'] ?? '-') ?></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro_results.lbl_recorded_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($res['created_at'] ?? null)) ?></div>
        </div>
      </div>
    </section>
  </div>
</div>

<!-- Balanced KPI Grid -->
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--blue h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_target')) ?></div><div class="jfn-kpi-value"><?= esc(number_format((float) $res['qty_target'], 0, ',', '.')) ?> pcs</div></div></div>
  <div class="col-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--green h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_good')) ?></div><div class="jfn-kpi-value"><?= esc(number_format((float) ($res['qty_good'] ?? $res['qty_produced']), 0, ',', '.')) ?> pcs</div></div></div>
  <div class="col-6 col-xl-3"><div class="jfn-kpi-card h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_reject')) ?></div><div class="jfn-kpi-value"><?= esc(number_format((float) ($res['qty_reject'] ?? 0), 0, ',', '.')) ?> pcs</div></div></div>
  <?php $resVar = (float) ($res['qty_good'] ?? $res['qty_produced']) - (float) $res['qty_target']; ?>
  <div class="col-6 col-xl-3"><div class="jfn-kpi-card h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_diff')) ?></div><div class="jfn-kpi-value"><?= esc(($resVar > 0 ? '+' : '') . number_format($resVar, 0, ',', '.')) ?> pcs</div><?php if (! empty($res['variance_reason'])): ?><div class="jfn-caption"><?= esc($res['variance_reason']) ?></div><?php endif; ?></div></div>
  <?php if (! empty($canViewFinancials)): ?>
    <div class="col-12 col-md-6"><div class="jfn-kpi-card jfn-kpi-card--gold h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_total_hpp')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($res['total_hpp_snapshot'])) ?></div></div></div>
    <div class="col-12 col-md-6"><div class="jfn-kpi-card jfn-kpi-card--amber h-100"><div class="jfn-kpi-title"><?= esc(lang('Production.pro_results.col_hpp_unit')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($res['hpp_per_unit_snapshot'])) ?></div></div></div>
  <?php endif; ?>
</div>

<section class="jfn-card">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(! empty($canViewFinancials) ? lang('Production.pro_results.sec_hpp_wo') : lang('Production.pro_results.sec_wo')) ?></h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards d3-result-hpp-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.pro_results.col_wo_no')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_created')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_finished')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_pro_no')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_stage')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_status')) ?></th><th scope="col"><?= esc(lang('Production.pro_results.col_qc')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num d3-money"><?= esc(lang('Production.pro_results.col_hpp_material')) ?></th><th scope="col" class="jfn-num d3-money"><?= esc(lang('Production.pro_results.col_hpp_utility')) ?></th><th scope="col" class="jfn-num d3-money"><?= esc(lang('Production.pro_results.col_hpp_stage')) ?></th><?php endif; ?></tr></thead>
      <tbody>
      <?php if ($wos === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_wo'), 'colspan' => ! empty($canViewFinancials) ? 10 : 7]) ?><?php endif; ?>
      <?php foreach ($wos as $wo): ?>
        <tr>
          <td class="jfn-nowrap"><a class="jfn-doc-pill jfn-doc-wo text-decoration-none" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><?= ! empty($wo['completed_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) : '<span class="text-muted">-</span>' ?></td>
          <td class="jfn-nowrap"><a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . (int) $res['pro_id']) ?>"><?= esc($res['pro_number']) ?></a></td>
          <td class="jfn-nowrap"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woStatusLabel((string) $wo['status'])) ?></span></td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= $wo['qc_status'] === 'LULUS' ? 'jfn-chip-green' : ($wo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'])) ?></span></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money jfn-nowrap"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_material_snapshot'])) ?></span></td>
          <td class="jfn-num d3-money jfn-nowrap"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_overhead_snapshot'])) ?></span></td>
          <td class="jfn-num d3-money fw-semibold jfn-nowrap"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_level_total'])) ?></span></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php $usageVariances = $detail['usage_variances'] ?? []; ?>
<section class="jfn-card mt-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Production.pro_results.sec_variance')) ?></h2>
      <span class="jfn-caption"><?= esc(lang('Production.pro_results.sec_variance_sub')) ?></span>
    </div>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro_results.col_stage')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_kind')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_item_code')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_item_name')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_bom_std')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_used')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_diff')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_reason')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($usageVariances === []): ?>
        <?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro_results.empty_variance'), 'colspan' => 8]) ?>
      <?php endif; ?>
      <?php foreach ($usageVariances as $uv): ?>
        <?php
        $stdQty = (float) ($uv['qty_standard'] ?? 0);
        $usedQty = (float) ($uv['qty_consumed'] ?? 0);
        $diffQty = (float) ($uv['variance_qty'] ?? ($usedQty - $stdQty));
        $isOver = $diffQty > 0.0001;
        $isUnder = $diffQty < -0.0001;
        $chipClass = $isOver ? 'jfn-chip-red' : ($isUnder ? 'jfn-chip-amber' : 'jfn-chip-green');
        $diffLabel = ($isOver ? '+' : '') . number_format($diffQty, 2, ',', '.') . ' ' . ($uv['unit_code'] ?? '');
        ?>
        <tr class="<?= $isOver ? 'is-danger-row' : '' ?>">
          <td class="jfn-nowrap"><?= esc(($uv['wo_type'] ?? '') . ' - ' . ($uv['level_name'] ?? '')) ?></td>
          <td class="jfn-nowrap"><?= esc(($uv['item_type_snapshot'] ?? '') === 'JASA' ? lang('Production.pro.kind_jasa') : lang('Production.pro.kind_rm')) ?></td>
          <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($uv['item_code'] ?? '') ?></td>
          <td><?= esc($uv['item_name'] ?? '') ?></td>
          <td class="jfn-num jfn-nowrap"><?= esc(number_format($stdQty, 2, ',', '.') . ' ' . ($uv['unit_code'] ?? '')) ?></td>
          <td class="jfn-num jfn-nowrap fw-semibold"><?= esc(number_format($usedQty, 2, ',', '.') . ' ' . ($uv['unit_code'] ?? '')) ?></td>
          <td class="jfn-num jfn-nowrap"><span class="jfn-chip <?= $chipClass ?>"><?= esc($diffLabel) ?></span></td>
          <td><?= ! empty($uv['variance_reason']) ? esc($uv['variance_reason']) : '-' ?></td>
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