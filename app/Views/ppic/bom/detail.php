<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$typeLabel = static fn (string $t): string => match ($t) {
    'RM'            => lang('Production.bom.type_rm'),
    'JASA'          => lang('Production.bom.type_jasa'),
    'QC_CONSUMABLE' => lang('Production.bom.type_qc'),
    default         => $t,
};
$statusLabel = match ((string) ($detail['status'] ?? '')) {
    'ACTIVE'        => lang('Production.bom.default_active'),
    'BELUM_DEFAULT' => lang('Production.bom.belum_default'),
    default         => lang('Production.bom.inactive'),
};
$typeChip = static fn (string $t): string => match ($t) {
    'RM'            => 'jfn-chip-amber',
    'JASA'          => 'jfn-chip-blue',
    'QC_CONSUMABLE' => 'jfn-chip-indigo',
    default         => 'jfn-chip-gray',
};
$componentRequirements = array_values(array_filter($detail['requirements'] ?? [], static fn (array $row): bool => ($row['item_type'] ?? '') !== 'QC_CONSUMABLE'));
$qcRequirements = array_values(array_filter($detail['requirements'] ?? [], static fn (array $row): bool => ($row['item_type'] ?? '') === 'QC_CONSUMABLE'));
$totalItemsCount = count($componentRequirements);
$fmtQty = static fn (mixed $v): string => rtrim(rtrim(number_format((float) ($v ?? 0), 4, ',', '.'), '0'), ',');
?>
<!-- Header Bar (selaras pola detail Retur & PRO) -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="d-inline-flex align-items-center gap-1 text-decoration-none text-muted small fw-medium mb-2" href="<?= site_url('production/bom') ?>">
      &larr; <?= esc(lang('Production.bom.back_to_list')) ?>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-mono fw-bold px-3 py-1 rounded" style="background: var(--badge-warning-bg); color: var(--badge-warning-text); font-size: 1.15rem; border: 1px solid var(--badge-warning-border);">
        <?= esc($detail['item_code']) ?>
      </span>
      <span class="jfn-chip jfn-chip-gold"><?= esc(lang('Production.bom.version_badge', ['ver' => (string) $detail['version']])) ?></span>
      <span class="jfn-chip <?= ($detail['status'] ?? '') === 'ACTIVE' ? 'jfn-chip-green' : (($detail['status'] ?? '') === 'BELUM_DEFAULT' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>"><?= esc($statusLabel) ?></span>
    </div>
  </div>
  <?php if ($canManage): ?>
    <div class="jfn-page-actions ppic-actions">
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/' . $detail['id'] . '/edit') ?>"><?= esc(lang('Production.bom.create_new_ver_btn')) ?></a>
      <?php if (! empty($detail['eligible_for_default'])): ?>
        <?php $confirmDefault = ! empty($detail['active_version'])
            ? lang('Production.bom.confirm_default_msg_r', ['old' => $detail['active_version'], 'ver' => $detail['version']])
            : lang('Production.bom.confirm_default_msg_n', ['ver' => $detail['version']]); ?>
        <form method="post" action="<?= site_url('production/bom/' . $detail['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="<?= esc(lang('Production.bom.confirm_default_title', ['ver' => (string) $detail['version']]), 'attr') ?>" data-confirm-msg="<?= esc($confirmDefault, 'attr') ?>" data-confirm-ok="<?= esc(lang('Production.bom.confirm_default_ok'), 'attr') ?>" data-confirm-variant="primary">
          <?= csrf_field() ?>
          <input type="hidden" name="is_active" value="1">
          <button class="btn-jfn-secondary" type="submit"><?= esc(lang('Production.bom.set_default')) ?></button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<!-- 2-Card Header Grid -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.bom.header_info_title')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-5">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.code_product')) ?></div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($detail['item_code']) ?></div>
        </div>
        <div class="col-sm-7">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.name_product')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($detail['item_name']) ?></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.bom_notes')) ?></div>
          <div class="jfn-kv-value"><?= ! empty($detail['notes']) ? esc((string) $detail['notes']) : '<span class="text-muted">-</span>' ?></div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.bom.status_history_title')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.col_version')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-gold"><?= esc(lang('Production.bom.version_badge', ['ver' => (string) $detail['version']])) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.col_status')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip <?= ($detail['status'] ?? '') === 'ACTIVE' ? 'jfn-chip-green' : (($detail['status'] ?? '') === 'BELUM_DEFAULT' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>"><?= esc($statusLabel) ?></span></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label"><?= esc(lang('Production.bom.created_at_label')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($detail['created_at'] ?? null)) ?></div>
        </div>
      </div>
    </section>
  </div>
</div>

<?php if (! empty($detail['belum_default'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong><?= esc(lang('Production.bom.belum_default')) ?>:</strong> <?= esc(lang('Production.bom.alert_belum_default')) ?></span>
  </div>
<?php endif; ?>

<?php if (in_array(($detail['status'] ?? ''), ['INACTIVE', 'BELUM_DEFAULT'], true) && empty($detail['eligible_for_default'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong><?= esc(lang('Production.bom.alert_not_eligible')) ?></strong> <?= esc(implode(' ', $detail['eligibility_errors'] ?? [])) ?></span>
  </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="d3-bom-kpi-grid">
    <?php if (! empty($canViewFinancials)): ?>
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title"><?= esc(lang('Production.bom.kpi_plafon_hpp')) ?></div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_per_unit'], 2, ',', '.')) ?></div>
      <?php $recHpp = (float) ($detail['estimated_hpp_recipe_per_unit'] ?? $detail['estimated_hpp_per_unit']); ?>
      <?php if ($recHpp < (float) $detail['estimated_hpp_per_unit']): ?>
      <div class="jfn-kpi-caption"><?= esc(lang('Production.bom.kpi_pure_recipe')) ?> <strong>Rp <?= esc(number_format($recHpp, 2, ',', '.')) ?></strong> / PCS</div>
      <?php endif; ?>
    </div>
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title"><?= esc(lang('Production.bom.kpi_est_qty', ['qty' => number_format($detail['qty'], 0, ',', '.')])) ?></div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
      <?php if ((float) ($detail['estimated_qc_consumable_total'] ?? 0) > 0): ?><div class="jfn-kpi-caption"><?= esc(lang('Production.bom.kpi_incl_qc')) ?> <strong>Rp <?= esc(number_format((float) $detail['estimated_qc_consumable_total'], 2, ',', '.')) ?></strong> (<?= esc(strtolower(lang('Production.bom.col_std'))) ?> Rp <?= esc(number_format((float) ($detail['estimated_qc_consumable_standard_total'] ?? 0), 2, ',', '.')) ?>, <?= esc(strtolower(lang('Production.bom.col_reserve'))) ?> Rp <?= esc(number_format((float) ($detail['estimated_qc_consumable_reserve_total'] ?? 0), 2, ',', '.')) ?>)</div><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('Production.bom.kpi_components')) ?></div>
      <div class="jfn-kpi-value"><?= esc(lang('Production.bom.kpi_item_unit', ['count' => (string) $totalItemsCount])) ?></div>
      <?php if ($qcRequirements !== []): ?><div class="jfn-kpi-caption"><?= esc(lang('Production.bom.kpi_plus_qc', ['count' => (string) count($qcRequirements)])) ?></div><?php endif; ?>
    </div>
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('Production.bom.kpi_used_pro')) ?></div>
      <div class="jfn-kpi-value"><?= esc((string) $detail['used_by_pro']) ?> PRO</div>
      <div class="jfn-kpi-caption"><?= esc(lang('Production.bom.kpi_used_pro_cap')) ?></div>
    </div>
</div>

<!-- Simulasi Hitung Kebutuhan -->
<section class="jfn-card mb-3">
  <form method="get" class="ppic-estimate-form">
    <div>
      <label class="form-label jfn-label" for="qty"><?= esc(lang('Production.bom.sim_label')) ?></label>
      <input class="form-control" id="qty" name="qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) (int) (float) $detail['qty']) ?>">
    </div>
    <button class="btn-jfn-primary" type="submit"><?= esc(lang('Production.bom.sim_btn')) ?></button>
  </form>
</section>

<!-- Tab Interaktif: Ringkasan & Per Tahap L1-L3 -->
<section class="jfn-card">
  <ul class="nav nav-tabs mb-3" id="bomDetailTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active fw-semibold" id="tab-summary-btn" data-bs-toggle="tab" data-bs-target="#tab-summary" type="button" role="tab"><?= esc(lang('Production.bom.tab_summary', ['count' => $totalItemsCount])) ?></button>
    </li>
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; $levelComponentItems = $level['component_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') !== 'QC_CONSUMABLE')); $levelQcItems = $level['qc_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE')); ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-lvl-<?= $lno ?>-btn" data-bs-toggle="tab" data-bs-target="#tab-lvl-<?= $lno ?>" type="button" role="tab">
          L<?= $lno ?> <?= esc($level['level_name']) ?>
        </button>
      </li>
    <?php endforeach; ?>
  </ul>

  <div class="tab-content">
    <!-- Tab Ringkasan -->
    <div class="tab-pane fade show active" id="tab-summary" role="tabpanel">
      <div class="jfn-table-wrap ppic-table-wrap">
        <table class="jfn-table ppic-table">
          <thead>
            <tr>
              <th scope="col"><?= esc(lang('Production.bom.col_item_code')) ?></th>
              <th scope="col"><?= esc(lang('Production.bom.col_item_name')) ?></th>
              <th scope="col"><?= esc(lang('Production.bom.col_type')) ?></th>
              <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_pure_recipe')) ?></th>
              <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_reserve')) ?></th>
              <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_total_qty', ['qty' => number_format($detail['qty'], 0, ',', '.')])) ?></th>
              <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_subtotal_cost')) ?></th><?php endif; ?>
              <th scope="col"><?= esc(lang('Production.bom.col_spbb')) ?></th>
            </tr>
          </thead>
          <tbody>
          <?php if ($componentRequirements === []): ?>
            <tr><td colspan="<?= ! empty($canViewFinancials) ? 8 : 7 ?>" class="jfn-empty-state"><?= esc(lang('Production.bom.empty_components')) ?></td></tr>
          <?php endif; ?>
          <?php foreach ($componentRequirements as $row): ?>
            <tr>
              <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['item_code']) ?></td>
              <td><?= esc($row['item_name']) ?></td>
              <td><span class="jfn-chip <?= $typeChip((string) $row['item_type']) ?>"><?= esc($typeLabel((string) $row['item_type'])) ?></span></td>
              <td class="jfn-num"><?= esc($fmtQty($row['qty_recipe'] ?? $row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num"><?= (float) ($row['qty_reserve'] ?? 0) > 0 ? '<span class="text-warning-emphasis fw-semibold">+' . esc($fmtQty($row['qty_reserve'])) . ' ' . esc($row['unit_code']) . '</span>' : '-' ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold">Rp <?= esc(number_format($row['subtotal'], 2, ',', '.')) ?></td><?php endif; ?>
              <td><?= $row['needs_spbb'] ? '<span class="jfn-chip jfn-chip-amber">' . esc(lang('Production.bom.yes')) . '</span>' : '<span class="jfn-chip jfn-chip-gray">' . esc(lang('Production.bom.no')) . '</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($qcRequirements !== []): ?>
      <h3 class="jfn-h3 mt-4"><?= esc(lang('Production.bom.qc_title')) ?></h3>
      <p class="jfn-caption"><?= esc(lang('Production.bom.qc_subtitle_summary')) ?></p>
      <div class="jfn-table-wrap ppic-table-wrap">
        <table class="jfn-table ppic-table">
          <thead><tr><th scope="col"><?= esc(lang('Production.bom.col_item_code')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_item_name')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_basis')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_std')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_reserve')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_total_alloc')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_subtotal_cost')) ?></th><?php endif; ?><th scope="col"><?= esc(lang('Production.bom.col_spbb')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($qcRequirements as $row): ?>
            <tr>
              <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['item_code']) ?></td>
              <td><?= esc($row['item_name']) ?></td>
              <td><?= esc($row['usage_basis_label'] ?? '-') ?></td>
              <td class="jfn-num"><?= esc($fmtQty($row['qty_recipe'] ?? $row['qty_standard'] ?? 0)) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num"><?= (float) ($row['qty_reserve'] ?? 0) > 0 ? '<span class="text-warning-emphasis fw-semibold">+' . esc($fmtQty($row['qty_reserve'])) . ' ' . esc($row['unit_code']) . '</span>' : '-' ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold">Rp <?= esc(number_format((float) ($row['subtotal'] ?? 0), 2, ',', '.')) ?></td><?php endif; ?>
              <td><span class="jfn-chip jfn-chip-amber"><?= esc(lang('Production.bom.yes')) ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Tab Per Level L1-L3 -->
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; $levelComponentItems = $level['component_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') !== 'QC_CONSUMABLE')); $levelQcItems = $level['qc_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE')); ?>
      <div class="tab-pane fade" id="tab-lvl-<?= $lno ?>" role="tabpanel">
        <?php if (! empty($canViewFinancials)): ?><div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <span class="jfn-chip jfn-chip-green"><?= esc(lang('Production.bom.col_stage_cost', ['cost' => number_format($level['estimated_cost_per_unit'], 2, ',', '.')])) ?></span>
          <?php if ((float) ($level['estimated_qc_consumable_total'] ?? 0) > 0): ?><span class="jfn-chip jfn-chip-indigo"><?= esc(lang('Production.bom.qc_title')) ?> Rp <?= esc(number_format((float) $level['estimated_qc_consumable_total'], 2, ',', '.')) ?></span><?php endif; ?>
        </div><?php endif; ?>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead>
              <tr>
                <th scope="col"><?= esc(lang('Production.bom.col_item_code')) ?></th>
                <th scope="col"><?= esc(lang('Production.bom.col_item_name')) ?></th>
                <th scope="col"><?= esc(lang('Production.bom.col_type')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_qty_pcs')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_reserve')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.detail_total')) ?></th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_std_price')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_subtotal_pcs')) ?></th><?php endif; ?>
                <th scope="col"><?= esc(lang('Production.bom.col_note')) ?></th>
              </tr>
            </thead>
            <tbody>
            <?php if ($levelComponentItems === []): ?>
              <tr>
                <td colspan="<?= ! empty($canViewFinancials) ? 9 : 7 ?>" class="text-center py-3 jfn-caption">
                  <?= esc(lang('Production.bom.empty_stage_items')) ?>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($levelComponentItems as $item): ?>
              <tr>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($item['item_code']) ?></td>
                <td><?= esc($item['item_name']) ?></td>
                <td><span class="jfn-chip <?= $typeChip((string) $item['item_type']) ?>"><?= esc($typeLabel((string) $item['item_type'])) ?></span></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_per_unit'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= (float) ($item['reserve_pct'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtQty($item['reserve_pct'])) . '% (' . esc($fmtQty($item['qty_reserve_per_unit'] ?? $item['qty_reserve'] ?? 0)) . ' ' . esc($item['unit_code']) . ')</span>' : '-' ?></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_required'])) ?> <?= esc($item['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num"><?= $item['active_standard_cost'] === null ? '<span class="text-danger">' . esc(lang('Production.bom.no_active_price')) . '</span>' : 'Rp ' . esc(number_format($item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= $item['subtotal_per_unit'] === null ? '-' : 'Rp ' . esc(number_format($item['subtotal_per_unit'], 2, ',', '.')) ?></td><?php endif; ?>
                <td><?= esc($item['spbb_note']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($levelQcItems !== []): ?>
        <h3 class="jfn-h3 mt-4"><?= esc(lang('Production.bom.qc_title')) ?></h3>
        <p class="jfn-caption"><?= esc(lang('Production.bom.qc_subtitle')) ?></p>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead><tr><th scope="col"><?= esc(lang('Production.bom.col_item_code')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_item_name')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_basis')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_std')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_qc_reserve_fixed')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_total_alloc')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_std_price')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_qc_subtotal')) ?></th><?php endif; ?><th scope="col"><?= esc(lang('Production.bom.col_note')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($levelQcItems as $item): ?>
              <tr>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($item['item_code']) ?></td>
                <td><?= esc($item['item_name']) ?></td>
                <td><?= esc($item['usage_basis_label'] ?? '-') ?></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_standard'] ?? $item['qty_per_unit'] ?? 0)) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= (float) ($item['qty_reserve'] ?? $item['qty_reserve_per_unit'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtQty($item['qty_reserve'] ?? $item['qty_reserve_per_unit'])) . ' ' . esc($item['unit_code']) . '</span>' : '-' ?></td>
                <td class="jfn-num fw-semibold"><?= esc($fmtQty($item['qty_required'])) ?> <?= esc($item['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num"><?= ($item['active_standard_cost'] ?? null) === null ? '<span class="text-danger">' . esc(lang('Production.bom.no_active_price')) . '</span>' : 'Rp ' . esc(number_format((float) $item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= ($item['subtotal'] ?? null) === null ? '-' : 'Rp ' . esc(number_format((float) $item['subtotal'], 2, ',', '.')) ?></td><?php endif; ?>
                <td><?= esc($item['spbb_note'] ?? lang('Production.bom.default_qc_note')) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?= $this->endSection() ?>