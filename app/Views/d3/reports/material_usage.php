<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$queryStr = http_build_query($filters);
$fmtDec   = static function (mixed $v, int $scale, bool $trimZeros = false): string {
    $normalized = str_replace(',', '.', trim((string) ($v ?? '0')));
    if (! is_numeric($normalized)) {
        $normalized = '0';
    }
    $half    = '0.' . str_repeat('0', $scale) . '5';
    $rounded = bccomp($normalized, '0', 10) < 0 ? bcsub($normalized, $half, $scale) : bcadd($normalized, $half, $scale);
    $negative = str_starts_with($rounded, '-');
    [$intPart, $fracPart] = array_pad(explode('.', $negative ? substr($rounded, 1) : $rounded, 2), 2, '');
    $grouped = '';
    while (strlen($intPart) > 3) {
        $grouped = '.' . substr($intPart, -3) . $grouped;
        $intPart = substr($intPart, 0, -3);
    }
    $result = ($negative ? '-' : '') . $intPart . $grouped;
    if ($scale > 0) {
        $frac = str_pad($fracPart, $scale, '0');
        if ($trimZeros) {
            $frac = rtrim($frac, '0');
        }
        $result .= $frac !== '' ? ',' . $frac : '';
    }
    return $result;
};
$fmtNum   = static fn (mixed $v, int $dec = 2): string => $fmtDec($v, $dec, true);
$fmtRp    = static fn (mixed $v): string => 'Rp ' . $fmtDec($v, 2);
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.reports.material_page_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExportMaterial ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.xlsx' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span><?= esc(lang('Production.reports.download_excel')) ?></span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span><?= esc(lang('Production.reports.download_pdf')) ?></span>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="d3-kpi-grid<?= ! empty($canViewFinancials) ? ' d3-kpi-grid--5' : '' ?>">
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => lang('Production.reports.mat_kpi_rows'), 'value' => lang('Production.reports.mat_kpi_rows_val', ['count' => ($kpis['total_rows'] ?? 0)]), 'caption' => '', 'tone' => 'blue']) ?></div>
  <?php if (! empty($canViewFinancials)): ?><div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => lang('Production.reports.mat_kpi_rm'), 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_rm_cost'] ?? 0), 'caption' => lang('Production.reports.mat_kpi_rm_cap'), 'tone' => 'gold']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => lang('Production.reports.mat_kpi_qc'), 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_qc_cost'] ?? 0), 'caption' => lang('Production.reports.mat_kpi_qc_cap'), 'tone' => 'blue']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => lang('Production.reports.mat_kpi_utility'), 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_jasa_cost'] ?? 0), 'caption' => '', 'tone' => 'amber']) ?></div><?php endif; ?>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => lang('Production.reports.mat_kpi_leftover'), 'value' => \App\Modules\D3\Support\D3Presenter::qty($kpis['total_leftover'] ?? 0, 2), 'caption' => lang('Production.reports.mat_kpi_leftover_cap', ['val' => \App\Modules\D3\Support\D3Presenter::qty($kpis['total_wh_prod'] ?? 0, 2)]), 'tone' => 'green']) ?></div>
</div>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q"><?= esc(lang('Production.reports.mat_filter_search')) ?></label><input class="form-control" id="q" name="q" type="search" maxlength="100" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Production.reports.mat_filter_search_ph'), 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="wo_type"><?= esc(lang('Production.reports.mat_filter_stage')) ?></label><select class="form-select" id="wo_type" name="wo_type"><option value=""><?= esc(lang('Production.reports.mat_filter_stage_all')) ?></option><option value="L1" <?= $filters['wo_type'] === 'L1' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_stage_l1')) ?></option><option value="L2" <?= $filters['wo_type'] === 'L2' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_stage_l2')) ?></option><option value="L3" <?= $filters['wo_type'] === 'L3' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_stage_l3')) ?></option></select></div>
    <div><label class="form-label jfn-label" for="item_type"><?= esc(lang('Production.reports.mat_filter_type')) ?></label><select class="form-select" id="item_type" name="item_type"><option value=""><?= esc(lang('Production.reports.mat_filter_type_all')) ?></option><option value="RM" <?= $filters['item_type'] === 'RM' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_type_rm')) ?></option><option value="JASA" <?= $filters['item_type'] === 'JASA' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_type_jasa')) ?></option><option value="QC_CONSUMABLE" <?= $filters['item_type'] === 'QC_CONSUMABLE' ? 'selected' : '' ?>><?= esc(lang('Production.reports.mat_type_qc')) ?></option></select></div>
    <div><label class="form-label jfn-label" for="date_from"><?= esc(lang('Production.reports.date_from')) ?></label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from']) ?>"></div>
    <div><label class="form-label jfn-label" for="date_to"><?= esc(lang('Production.reports.date_to')) ?></label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to']) ?>"></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('reports/material-usage'), 'submitLabel' => lang('Production.reports.filter_btn'), 'resetLabel' => lang('Production.reports.reset_btn')]) ?>
  </form>
</section>

<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.reports.mat_table_title')) ?></h2><span class="jfn-chip jfn-chip-green"><?= esc(lang('Production.reports.rows_badge', ['count' => count($rows)])) ?></span><?php if (! empty($truncated)): ?><span class="jfn-chip jfn-chip-amber"><?= esc(lang('Production.reports.truncated_badge', ['limit' => (string) $rowLimit])) ?></span><?php endif; ?></div>
  <div class="d3-report-tools d3-no-print" data-d3-column-settings data-report-key="material-usage" data-target-table="materialUsageTable"></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards" id="materialUsageTable" data-jfn-datatable="true" data-dt-order-col="2" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.reports.mat_col_wo_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.reports.mat_col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.reports.mat_col_wo_time')) ?></th>
          <th scope="col"><?= esc(lang('Production.reports.mat_col_item')) ?></th>
          <th scope="col"><?= esc(lang('Production.reports.mat_col_type')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_recipe')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_meter_start')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_meter_end')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_leftover')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_used')) ?></th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.reports.mat_col_cost')) ?></th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?>
        <tr><td colspan="<?= ! empty($canViewFinancials) ? 11 : 10 ?>" class="jfn-empty-state"><?= esc(lang('Production.reports.mat_empty')) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <?php
        $woDate = \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($r['wo_date'] ?? $r['pro_date'] ?? null);
        $typeStr = (string) ($r['item_type_snapshot'] ?? '');
        $typeLabel = match ($typeStr) {
            'RM'            => lang('Production.reports.mat_type_rm'),
            'JASA'          => lang('Production.reports.mat_type_jasa'),
            'QC_CONSUMABLE' => lang('Production.reports.mat_type_qc'),
            default         => $typeStr,
        };
        $typeChip = match ($typeStr) {
            'JASA'          => 'jfn-chip-blue',
            'QC_CONSUMABLE' => 'jfn-chip-indigo',
            default         => 'jfn-chip-amber',
        };
        $isJasa = $typeStr === 'JASA';
        $isQc = $typeStr === 'QC_CONSUMABLE';
        $basisLabel = match ((string) ($r['usage_basis_snapshot'] ?? '')) { 'PER_INSPECTION' => lang('Production.reports.mat_basis_inspection'), 'PER_BATCH' => lang('Production.reports.mat_basis_batch'), default => '' };
        ?>
        <tr>
          <td class="jfn-nowrap"><?php if (! empty($r['work_order_id'] ?? $r['wo_id'] ?? null)): ?><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . (int) ($r['work_order_id'] ?? $r['wo_id'])) ?>"><?= esc($r['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-wo"><?= esc($r['wo_number']) ?></span><?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($r['pro_id'])): ?><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $r['pro_id']) ?>"><?= esc($r['pro_number'] ?? '-') ?></a><?php else: ?><?= esc($r['pro_number'] ?? '-') ?><?php endif; ?></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($r['wo_date'] ?? $r['pro_date'] ?? ''), 'attr') ?>"><?= esc($woDate) ?></td>
          <td><?= esc($r['item_name']) ?><?php if ($isQc && $basisLabel !== ''): ?><div class="jfn-caption"><?= esc(lang('Production.reports.mat_basis_note', ['basis' => $basisLabel])) ?></div><?php endif; ?></td>
          <td><span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($r['qty_recipe'] ?? $r['qty_required']), 'attr') ?>"><?= esc($fmtNum($isQc ? ($r['qty_recipe'] ?? $r['qty_required']) : $r['qty_required'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) ($isJasa ? ($r['meter_start'] ?? 0) : 0), 'attr') ?>"><?= $isJasa && $r['meter_start'] !== null ? esc($fmtNum($r['meter_start'], 2)) : '0' ?></td>
          <td class="jfn-num" data-order="<?= esc((string) ($isJasa ? ($r['meter_end'] ?? 0) : 0), 'attr') ?>"><?= $isJasa && $r['meter_end'] !== null ? esc($fmtNum($r['meter_end'], 2)) : '0' ?></td>
          <td class="jfn-num" data-order="<?= esc((string) (! $isJasa ? $r['qty_leftover'] : 0), 'attr') ?>"><?= ! $isJasa ? esc($fmtNum($r['qty_leftover'], 2)) . ' ' . esc($r['unit_code']) : '0' ?></td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $r['qty_consumed'], 'attr') ?>"><?= esc($fmtNum($r['qty_consumed'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold" data-order="<?= esc((string) $r['subtotal_cost'], 'attr') ?>"><?= esc($fmtRp($r['subtotal_cost'])) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const I18N = <?= json_encode([
    'colSettingsBtn'  => lang('Production.reports.col_settings_btn'),
    'colSettingsNote' => lang('Production.reports.col_settings_note'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.D3_REPORT_COLS_I18N = I18N;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-report-columns.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
