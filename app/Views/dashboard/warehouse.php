<?php
/**
 * Dashboard Gudang & Monitoring Umur Stok (Domain D2)
 * Lokasi: app/Views/dashboard/warehouse.php
 */

$kpis          = $dashboard['kpis'] ?? [];
$mutationTrend = $dashboard['mutation_trend'] ?? [];
$ageProp       = $dashboard['age_proportion'] ?? [];
$rejectComp    = $dashboard['reject_composition'] ?? [];
$monitoring    = $dashboard['monitoring_rows'] ?? [];
$monCounts     = $dashboard['monitoring_counts'] ?? ['all' => 0, 'NEAR_EXPIRY' => 0, 'EXPIRED' => 0, 'AKTIF' => 0];
$queues        = $dashboard['queues'] ?? [];
$fgAlloc       = $dashboard['fg_allocations'] ?? ['total_qty_locked' => '0.0000', 'so_count' => 0, 'rows' => []];
$whSummary     = $dashboard['warehouse_summary'] ?? [];
$activeFilter  = $ageFilter ?? 'all';

$fmtQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (bccomp($val, '0.0000', 4) === 0) {
        return '0';
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');
    $dec   = rtrim($parts[1] ?? '', '0');

    return $dec === '' ? $int : $int . ',' . $dec;
};

$fmtQtyTwo = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$whRmBreakdownParts = [];
foreach (($kpis['wh_rm_unit_breakdown'] ?? []) as $uCode => $uQty) {
    $whRmBreakdownParts[] = $fmtQty($uQty) . ' ' . $uCode;
}
$whRmBreakdownText = $whRmBreakdownParts !== [] ? implode(' • ', $whRmBreakdownParts) : '';

$initialChartPayload = [
    'mutation_trend' => $mutationTrend,
    'age_proportion' => $ageProp,
    'trend_endpoint' => site_url('warehouse/dashboard/mutation-trend'),
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Header + 2 Tombol Aksi Cepat Besar -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.dashboard.title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.dashboard.subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/stock-card') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.dashboard.btn_stock_card')) ?></a>
    <a href="<?= site_url('warehouse/receiving/create') ?>" class="btn-jfn-primary" id="btnQuickReceivingRm">
      <?= esc(lang('Warehouse.dashboard.btn_quick_receiving')) ?>
    </a>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. 4 Kotak Ringkasan Angka (KPI Datar Ber-border) -->
<section aria-label="<?= esc(lang('Warehouse.dashboard.kpi_aria'), 'attr') ?>" data-live-refresh-zone="d2-wh-dash-kpi" data-live-domain="D2">
  <div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.dashboard.kpi_wh_rm')) ?></div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_rm_total_qty'] ?? '0') . ' ' . (($kpis['wh_rm_unit_label'] ?? 'KG') === 'Unit' ? lang('Warehouse.dashboard.kpi_wh_rm_unit') : ($kpis['wh_rm_unit_label'] ?? 'KG'))) ?></div>
        <div class="jfn-kpi-caption">
          <?= esc(lang('Warehouse.dashboard.kpi_wh_rm_sub', ['count' => (int) ($kpis['wh_rm_usable_batches'] ?? 0)])) ?><?php if (($kpis['wh_rm_unit_label'] ?? '') === 'Unit' && $whRmBreakdownText !== ''): ?> &bull; <?= esc($whRmBreakdownText) ?><?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.dashboard.kpi_wh_fg')) ?></div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_fg_total_qty'] ?? '0') . ' ' . lang('Warehouse.dashboard.kpi_wh_fg_unit')) ?></div>
        <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.dashboard.kpi_wh_fg_sub', ['count' => (int) ($kpis['wh_fg_allocated_so_count'] ?? 0)])) ?></div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.dashboard.kpi_near_expiry')) ?></div>
        <div class="jfn-kpi-value"><?= (int) ($kpis['near_expiry_batches'] ?? 0) ?> <?= esc(lang('Warehouse.dashboard.kpi_near_expiry_unit')) ?></div>
        <div class="jfn-kpi-caption">
          <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.dashboard.kpi_near_expiry_badge')) ?></span>
        </div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--red">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.dashboard.kpi_expired_reject')) ?></div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_defect_total_qty'] ?? '0') . ' ' . lang('Warehouse.dashboard.kpi_wh_fg_unit')) ?></div>
        <div class="jfn-kpi-caption">
          <?= esc(lang('Warehouse.dashboard.kpi_expired_reject_sub', ['expired' => (int) ($kpis['expired_blocked_batches'] ?? 0), 'sellable' => $fmtQty($kpis['wh_defect_siap_jual_qty'] ?? '0')])) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Antrean Operasional Harian (DI ATAS, tepat di bawah KPI) -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.dashboard.queue_title'), 'attr') ?>" data-jfn-realtime-queue="5000" data-jfn-realtime-section="op_queues" data-live-refresh-zone="d2-wh-dash-queues" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h2"><?= esc(lang('Warehouse.dashboard.queue_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Warehouse.dashboard.queue_subtitle')) ?></div>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.dashboard.queue_total_badge', ['count' => (int) ($queues['total_queue'] ?? 0)])) ?></span>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/spbb') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--amber"><?= (int) ($queues['pending_spbb'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label"><?= esc(lang('Warehouse.dashboard.queue_spbb_title')) ?></span>
            <span class="d-block jfn-caption"><?= esc(lang('Warehouse.dashboard.queue_spbb_desc')) ?></span>
          </span>
        </span>
        <span class="jfn-wh-queue-action"><?= esc(lang('Warehouse.dashboard.queue_action_btn')) ?></span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--blue"><?= (int) ($queues['pending_ir_receipt'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label"><?= esc(lang('Warehouse.dashboard.queue_ir_title')) ?></span>
            <span class="d-block jfn-caption"><?= esc(lang('Warehouse.dashboard.queue_ir_desc')) ?></span>
          </span>
        </span>
        <span class="jfn-wh-queue-action"><?= esc(lang('Warehouse.dashboard.queue_action_btn')) ?></span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/do-dispatch') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--green"><?= (int) ($queues['ready_dispatch'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label"><?= esc(lang('Warehouse.dashboard.queue_do_title')) ?></span>
            <span class="d-block jfn-caption"><?= esc(lang('Warehouse.dashboard.queue_do_desc')) ?></span>
          </span>
        </span>
        <span class="jfn-wh-queue-action"><?= esc(lang('Warehouse.dashboard.queue_action_btn')) ?></span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count"><?= (int) ($queues['pending_return_receipt'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label"><?= esc(lang('Warehouse.dashboard.queue_return_title')) ?></span>
            <span class="d-block jfn-caption"><?= esc(lang('Warehouse.dashboard.queue_return_desc')) ?></span>
          </span>
        </span>
        <span class="jfn-wh-queue-action"><?= esc(lang('Warehouse.dashboard.queue_action_btn')) ?></span>
      </a>
    </div>
  </div>
</section>

<!-- 4. Ringkasan Grafik (2 Kolom Sederhana) -->
<section aria-label="<?= esc(lang('Warehouse.dashboard.charts_aria'), 'attr') ?>">
  <div class="row g-3 align-items-stretch">
    <div class="col-12 col-xl-7">
      <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div class="min-w-0">
            <h2 class="jfn-h3"><?= esc(lang('Warehouse.dashboard.trend_title')) ?></h2>
            <p id="whMutationSubtitle" class="jfn-caption mt-1 mb-0">
              <?= esc(lang('Warehouse.dashboard.trend_subtitle', [
                  'prefix' => (string) ($mutationTrend['subtitle_prefix'] ?? ''),
                  'in'     => $fmtQty($mutationTrend['total_in'] ?? '0'),
                  'out'    => $fmtQty($mutationTrend['total_out'] ?? '0'),
                  'unit'   => (string) ($mutationTrend['unit_label'] ?? 'KG'),
              ])) ?>
            </p>
          </div>
          <div class="jfn-wh-tabs-box" role="tablist" aria-label="<?= esc(lang('Warehouse.dashboard.trend_tab_aria'), 'attr') ?>">
            <button type="button" class="jfn-wh-tab-btn is-active" data-wh-trend-btn="WH-RM" role="tab" aria-selected="true">
              <?= esc(lang('Warehouse.dashboard.trend_tab_rm', ['unit' => (string) ($mutationTrend['unit_label'] ?? 'KG')])) ?>
            </button>
            <button type="button" class="jfn-wh-tab-btn" data-wh-trend-btn="WH-FG" role="tab" aria-selected="false">
              <?= esc(lang('Warehouse.dashboard.trend_tab_fg')) ?>
            </button>
          </div>
        </div>

        <div class="d-flex align-items-center gap-4 ux-fs-14px fw-semibold ux-c-jfn-text-primary" >
          <span class="d-inline-flex align-items-center gap-2">
            <span class="jfn-wh-legend-sq ux-bg-chart-success" aria-hidden="true"></span>
            <span><?= esc(lang('Warehouse.dashboard.trend_legend_in')) ?></span>
          </span>
          <span class="d-inline-flex align-items-center gap-2">
            <span class="jfn-wh-legend-sq ux-bg-accent-primary" aria-hidden="true"></span>
            <span><?= esc(lang('Warehouse.dashboard.trend_legend_out')) ?></span>
          </span>
        </div>

        <div class="w-100 overflow-hidden">
          <svg id="whMutationSvg" viewBox="0 0 600 220" class="w-100 h-auto d-block" role="img" aria-label="<?= esc(lang('Warehouse.dashboard.trend_svg_aria'), 'attr') ?>"></svg>
        </div>
      </div>
    </div>

    <div class="col-12 col-xl-5">
      <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
        <h2 class="jfn-h3"><?= esc(lang('Warehouse.dashboard.age_card_title')) ?></h2>

        <div class="d-flex flex-column gap-2">
          <div class="fw-semibold ux-fs-15px ux-c-jfn-text-primary"><?= esc(lang('Warehouse.dashboard.age_rm_title')) ?></div>
          <div class="d-flex align-items-center gap-4">
            <svg id="whAgeDonutSvg" width="136" height="136" viewBox="0 0 136 136" class="flex-shrink-0" role="img" aria-label="<?= esc(lang('Warehouse.dashboard.age_donut_aria'), 'attr') ?>"></svg>

            <div class="flex-grow-1 min-w-0 d-flex flex-column gap-2 ux-fs-14px" >
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2 ux-c-jfn-text-secondary">
                  <span class="jfn-wh-legend-sq ux-bg-chart-success" aria-hidden="true"></span>
                  <span><?= esc(lang('Warehouse.dashboard.age_active_label')) ?></span>
                </span>
                <span class="fw-semibold jfn-nowrap ux-c-jfn-text-primary ux-num" >
                  <?= (int) ($ageProp['aktif_count'] ?? 0) ?> (<?= (int) ($ageProp['aktif_pct'] ?? 0) ?>%)
                </span>
              </div>
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2 ux-c-jfn-text-secondary">
                  <span class="jfn-wh-legend-sq ux-bg-jfn-amber-border" aria-hidden="true"></span>
                  <span><?= esc(lang('Warehouse.dashboard.age_near_label')) ?></span>
                </span>
                <span class="fw-semibold jfn-nowrap ux-c-jfn-amber-text ux-num" >
                  <?= (int) ($ageProp['near_expiry_count'] ?? 0) ?> (<?= (int) ($ageProp['near_expiry_pct'] ?? 0) ?>%)
                </span>
              </div>
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2 ux-c-jfn-text-secondary">
                  <span class="jfn-wh-legend-sq ux-bg-chart-danger" aria-hidden="true"></span>
                  <span><?= esc(lang('Warehouse.dashboard.age_expired_label')) ?></span>
                </span>
                <span class="fw-semibold jfn-nowrap ux-c-jfn-red-bar ux-num" >
                  <?= (int) ($ageProp['expired_count'] ?? 0) ?> (<?= (int) ($ageProp['expired_pct'] ?? 0) ?>%)
                </span>
              </div>
            </div>
          </div>
        </div>

        <hr class="my-1 ux-bdc-jfn-border ux-opacity-1" >

        <div class="d-flex flex-column gap-2">
          <div class="fw-semibold ux-fs-15px ux-c-jfn-text-primary">
            <?= esc(lang('Warehouse.dashboard.reject_title', ['qty' => $fmtQty($rejectComp['total_qty'] ?? '0')])) ?>
          </div>
          <div class="jfn-wh-stacked-bar" role="img" aria-label="<?= esc(lang('Warehouse.dashboard.reject_bar_aria'), 'attr') ?>">
            <div class="ux-dyn-width ux-bg-accent-primary" style="--u-width:<?= (int) ($rejectComp['siap_jual_pct'] ?? 0) ?>%"></div>
            <div class="ux-dyn-width ux-bg-text-muted" style="--u-width:<?= (int) ($rejectComp['pending_qc_pct'] ?? 0) ?>%"></div>
          </div>
          <div class="row g-2 ux-fs-14px" >
            <div class="col-6 d-flex align-items-center gap-2">
              <span class="jfn-wh-legend-sq ux-bg-accent-primary" aria-hidden="true"></span>
              <div>
                <div><?= esc(lang('Warehouse.dashboard.reject_sellable')) ?></div>
                <div class="fw-semibold jfn-nowrap ux-c-jfn-text-primary ux-num">
                  <?= esc($fmtQty($rejectComp['siap_jual_qty'] ?? '0')) ?> PCS (<?= (int) ($rejectComp['siap_jual_pct'] ?? 0) ?>%)
                </div>
              </div>
            </div>
            <div class="col-6 d-flex align-items-center gap-2">
              <span class="jfn-wh-legend-sq ux-bg-text-muted" aria-hidden="true"></span>
              <div>
                <div><?= esc(lang('Warehouse.dashboard.reject_pending_qc')) ?></div>
                <div class="fw-semibold jfn-nowrap ux-c-jfn-text-primary ux-num">
                  <?= esc($fmtQty($rejectComp['pending_qc_qty'] ?? '0')) ?> PCS (<?= (int) ($rejectComp['pending_qc_pct'] ?? 0) ?>%)
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 5. Monitoring Umur Bahan Baku (WH-RM) — Maks. 10 Batch Paling Mendesak (FEFO) -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.dashboard.monitor_title'), 'attr') ?>" data-live-refresh-zone="d2-wh-dash-expiry" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h2"><?= esc(lang('Warehouse.dashboard.monitor_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Warehouse.dashboard.monitor_subtitle')) ?></div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="d-flex flex-wrap align-items-center gap-1" role="tablist" aria-label="<?= esc(lang('Warehouse.dashboard.monitor_filter_aria'), 'attr') ?>">
        <button type="button"
                class="<?= $activeFilter === 'all' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="all">
          <?= esc(lang('Warehouse.dashboard.monitor_filter_all', ['count' => (int) ($monCounts['all'] ?? 0)])) ?>
        </button>
        <button type="button"
                class="<?= $activeFilter === 'NEAR_EXPIRY' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="NEAR_EXPIRY">
          <?= esc(lang('Warehouse.dashboard.monitor_filter_near', ['count' => (int) ($monCounts['NEAR_EXPIRY'] ?? 0)])) ?>
        </button>
        <button type="button"
                class="<?= $activeFilter === 'EXPIRED' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="EXPIRED">
          <?= esc(lang('Warehouse.dashboard.monitor_filter_expired', ['count' => (int) ($monCounts['EXPIRED'] ?? 0)])) ?>
        </button>
        <button type="button"
                class="<?= $activeFilter === 'AKTIF' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="AKTIF">
          <?= esc(lang('Warehouse.dashboard.monitor_filter_active', ['count' => (int) ($monCounts['AKTIF'] ?? 0)])) ?>
        </button>
      </div>

      <?php if (in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)): ?>
        <a id="btnExportExcel"
           href="<?= site_url('warehouse/dashboard/export/xlsx' . ($activeFilter !== 'all' ? '?age_filter=' . urlencode($activeFilter) : '')) ?>"
           class="btn-jfn-secondary btn-jfn-sm">
          <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
        </a>
        <a id="btnExportPdf"
           href="<?= site_url('warehouse/dashboard/export/pdf' . ($activeFilter !== 'all' ? '?age_filter=' . urlencode($activeFilter) : '')) ?>"
           class="btn-jfn-danger-outline btn-jfn-sm">
          <?= esc(lang('Common.actions.export_pdf')) ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_item_location')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.dashboard.col_balance')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_unit')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_expiry_days')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_age_status')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_note')) ?></th>
        </tr>
      </thead>
      <tbody id="whMonitoringTbody">
        <?php foreach ($monitoring as $row): ?>
          <?php
          $ageStatus = $row['age_status'];
          $isExpired = $ageStatus === 'EXPIRED';
          $isNear    = $ageStatus === 'NEAR_EXPIRY';
          $daysRem   = $row['days_remaining'];
          $daysText  = $daysRem !== null ? lang('Warehouse.dashboard.days_suffix', ['days' => $daysRem]) : '';
          $hidden    = ($activeFilter !== 'all' && $activeFilter !== $ageStatus);
          ?>
          <tr data-age-status="<?= esc($ageStatus) ?>"
              class="<?= $isExpired ? 'is-danger-row' : '' ?>"
              <?= $hidden ? 'class="d-none"' : '' ?>>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['batch_number']) ?></span></td>
            <td>
              <span class="fw-semibold"><?= esc($row['item_name']) ?></span>
              <span class="jfn-caption"> (<span class="jfn-mono"><?= esc($row['location_code']) ?></span>)</span>
            </td>
            <td class="jfn-num fw-semibold"><?= esc($fmtQtyTwo($row['qty_on_hand'])) ?></td>
            <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
            <td class="jfn-nowrap <?= $isExpired ? 'fw-semibold ux-c-danger' : 'ux-num' ?>">
              <?= esc($row['expired_date_formatted'] . ($isNear || $isExpired ? $daysText : '')) ?>
            </td>
            <td class="jfn-nowrap">
              <?php if ($isExpired): ?>
                <span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.dashboard.badge_expired_blocked')) ?></span>
              <?php elseif ($isNear): ?>
                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.dashboard.badge_near_expiry')) ?></span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.dashboard.badge_active')) ?></span>
              <?php endif; ?>
            </td>
            <td class="<?= $isExpired || $isNear ? 'fw-semibold' : '' ?><?= $isExpired ? ' ux-c-danger' : '' ?>">
              <?= esc($row['keterangan']) ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <tr id="whMonitoringEmptyRow" class="d-none">
          <td colspan="7" class="text-center py-4 jfn-caption">
            <?= esc(lang('Warehouse.dashboard.monitor_empty')) ?>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
    <span class="jfn-caption" id="whMonitoringLimitNote">
      <?= esc(lang('Warehouse.dashboard.monitor_note_default')) ?>
    </span>
    <a href="<?= site_url('warehouse/batch-balances?warehouse_code=WH-RM') ?>" class="btn-jfn-secondary btn-jfn-sm">
      <?= esc(lang('Warehouse.dashboard.view_all_balances')) ?>
    </a>
  </div>
</section>

<!-- 6. Alokasi Stok Barang Jadi (WH-FG) per Sales Order & Ringkasan 4 Gudang -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.dashboard.fg_alloc_title'), 'attr') ?>" data-live-refresh-zone="d2-wh-dash-fg-alloc" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Warehouse.dashboard.fg_alloc_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Warehouse.dashboard.fg_alloc_subtitle')) ?></div>
    </div>
    <span class="jfn-chip jfn-chip-bluegray jfn-nowrap">
      <?= esc(lang('Warehouse.dashboard.fg_alloc_badge', ['qty' => $fmtQty($fgAlloc['total_qty_locked'] ?? '0'), 'count' => (int) ($fgAlloc['so_count'] ?? 0)])) ?>
    </span>
  </div>

  <?php if (($fgAlloc['rows'] ?? []) === []): ?>
    <div class="jfn-empty-state py-4">
      <p class="fw-semibold mb-1 ux-fs-16px"><?= esc(lang('Warehouse.dashboard.fg_alloc_empty_title')) ?></p>
      <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.dashboard.fg_alloc_empty_desc')) ?></p>
    </div>
  <?php else: ?>
    <div class="row g-3 mb-3">
      <?php foreach ($fgAlloc['rows'] as $idx => $soRow): ?>
        <div class="col-12 col-md-6">
          <div class="d-flex flex-column gap-1">
            <div class="d-flex align-items-center justify-content-between gap-2 ux-fs-14-5px" >
              <span class="text-truncate">
                <span class="jfn-mono fw-semibold"><?= esc($soRow['so_number']) ?></span>
                <span class="jfn-caption"> &bull; <?= esc($soRow['customer_name']) ?></span>
              </span>
              <span class="fw-semibold jfn-nowrap ux-num" ><?= esc($fmtQty($soRow['qty_locked'])) ?> PCS</span>
            </div>
            <div class="jfn-progress">
              <div class="jfn-progress-bar ux-dyn-width<?= $idx < 2 ? ' ux-bg-chart-success' : '' ?>" style="--u-width:<?= (int) $soRow['width_pct'] ?>%"></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="jfn-wh-strip">
    <?php foreach ($whSummary as $whItem): ?>
      <span>
        <strong class="jfn-mono"><?= esc($whItem['warehouse_code']) ?>:</strong>
        <span class="ux-c-jfn-text-primary fw-semibold"><?= esc($fmtQty($whItem['total_qty']) . ' ' . $whItem['unit_label']) ?></span>
      </span>
    <?php endforeach; ?>
  </div>
</section>

<script type="application/json" id="jfnWarehouseDashboardJson"><?= json_encode($initialChartPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const I18N = <?= json_encode([
        'trendIn'            => lang('Warehouse.dashboard.trend_subtitle_in'),
        'trendOut'           => lang('Warehouse.dashboard.trend_subtitle_out'),
        'totalBatch'         => lang('Warehouse.dashboard.age_total_batch'),
        'monitorNoteEmpty'   => lang('Warehouse.dashboard.monitor_note_empty'),
        'monitorNotePartial' => lang('Warehouse.dashboard.monitor_note_partial'),
        'monitorNoteAll'     => lang('Warehouse.dashboard.monitor_note_all'),
        'pendingToast'       => lang('Warehouse.dashboard.pending_feature_toast'),
        'defaultPendingName' => lang('Warehouse.dashboard.default_pending_name'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

    const jsonEl = document.getElementById('jfnWarehouseDashboardJson');
    if (!jsonEl) return;

    let payload = {};
    try {
      payload = JSON.parse(jsonEl.textContent || '{}');
    } catch (_) {
      payload = {};
    }

    const svgNs = 'http://www.w3.org/2000/svg';

    function createSvgEl(tag, attrs = {}) {
      const el = document.createElementNS(svgNs, tag);
      Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, String(v)));
      return el;
    }

    function computeNiceCeiling(rawMax) {
      const n = Number(rawMax);
      if (!Number.isFinite(n) || n <= 0) return 100;
      const exp = Math.floor(Math.log10(n));
      const base = Math.pow(10, exp);
      const frac = n / base;
      let nice = 10;
      if (frac <= 1) nice = 1;
      else if (frac <= 1.5) nice = 1.5;
      else if (frac <= 2) nice = 2;
      else if (frac <= 3) nice = 3;
      else if (frac <= 5) nice = 5;
      else if (frac <= 8) nice = 8;
      return nice * base;
    }

    function renderMutationChart(trend) {
      const svg = document.getElementById('whMutationSvg');
      const subtitleEl = document.getElementById('whMutationSubtitle');
      if (!svg || !trend) return;

      const days = Array.isArray(trend.days) ? trend.days : [];
      const unitLabel = trend.unit_label || 'KG';
      const totalInStr = JfnERP.formatNumber(trend.total_in || 0, 2);
      const totalOutStr = JfnERP.formatNumber(trend.total_out || 0, 2);

      if (subtitleEl) {
        const prefix = JfnERP.escapeHtml(trend.subtitle_prefix || '');
        const safeUnit = JfnERP.escapeHtml(unitLabel);
        subtitleEl.innerHTML =
          `${prefix} — Total: ${JfnERP.escapeHtml(I18N.trendIn)} <strong>${JfnERP.escapeHtml(totalInStr)} ${safeUnit}</strong> • ${JfnERP.escapeHtml(I18N.trendOut)} <strong>${JfnERP.escapeHtml(totalOutStr)} ${safeUnit}</strong>`;
      }

      svg.replaceChildren();

      const yTop = 26;
      const yBottom = 186;
      const chartHeight = yBottom - yTop;
      const ceilVal = computeNiceCeiling(trend.max_value || 0);

      for (let i = 0; i <= 4; i++) {
        const y = yTop + (chartHeight / 4) * i;
        svg.appendChild(createSvgEl('line', {
          x1: 72, y1: y, x2: 588, y2: y, stroke: getComputedStyle(document.documentElement).getPropertyValue('--border-color').trim(), 'stroke-width': 1,
        }));

        const tickVal = ceilVal * (1 - i / 4);
        const tickLabel = i === 0
          ? `${JfnERP.formatNumber(tickVal, 0)} ${unitLabel}`
          : JfnERP.formatNumber(tickVal, 0);

        const textEl = createSvgEl('text', {
          x: 64,
          y: y + 5,
          'text-anchor': 'end',
          'font-size': 13,
          'font-weight': 600,
          fill: getComputedStyle(document.documentElement).getPropertyValue('--text-secondary').trim(),
          'font-family': 'Plus Jakarta Sans, sans-serif',
        });
        textEl.textContent = tickLabel;
        svg.appendChild(textEl);
      }

      const slotWidth = 516 / Math.max(days.length, 1);
      const barWidth = 18;

      days.forEach((day, idx) => {
        const centerX = 72 + slotWidth * idx + slotWidth / 2;
        const inVal = Math.max(0, Number(day.qty_in || 0));
        const outVal = Math.max(0, Number(day.qty_out || 0));

        const inHeight = ceilVal > 0 ? (inVal / ceilVal) * chartHeight : 0;
        const outHeight = ceilVal > 0 ? (outVal / ceilVal) * chartHeight : 0;

        if (inHeight > 0.5) {
          const xIn = centerX - barWidth - 2;
          const yIn = yBottom - inHeight;
          svg.appendChild(createSvgEl('rect', {
            x: xIn, y: yIn, width: barWidth, height: inHeight, fill: getComputedStyle(document.documentElement).getPropertyValue('--chart-success').trim(), rx: 2,
          }));

          if (inVal > 0 && inHeight >= 18) {
            const lbl = createSvgEl('text', {
              x: xIn + barWidth / 2,
              y: Math.max(14, yIn - 5),
              'text-anchor': 'middle',
              'font-size': 12,
              'font-weight': 600,
              fill: getComputedStyle(document.documentElement).getPropertyValue('--jfn-green-text').trim(),
              'font-family': 'Plus Jakarta Sans, sans-serif',
            });
            lbl.textContent = JfnERP.formatNumber(inVal, 0);
            svg.appendChild(lbl);
          }
        }

        if (outHeight > 0.5) {
          const xOut = centerX + 2;
          const yOut = yBottom - outHeight;
          svg.appendChild(createSvgEl('rect', {
            x: xOut, y: yOut, width: barWidth, height: outHeight, fill: getComputedStyle(document.documentElement).getPropertyValue('--accent-primary').trim(), rx: 2,
          }));

          if (outVal > 0 && outHeight >= 18) {
            const lbl = createSvgEl('text', {
              x: xOut + barWidth / 2,
              y: Math.max(14, yOut - 5),
              'text-anchor': 'middle',
              'font-size': 12,
              'font-weight': 600,
              fill: getComputedStyle(document.documentElement).getPropertyValue('--jfn-amber-text').trim(),
              'font-family': 'Plus Jakarta Sans, sans-serif',
            });
            lbl.textContent = JfnERP.formatNumber(outVal, 0);
            svg.appendChild(lbl);
          }
        }

        const xLbl = createSvgEl('text', {
          x: centerX,
          y: 208,
          'text-anchor': 'middle',
          'font-size': 13,
          'font-weight': 600,
          fill: getComputedStyle(document.documentElement).getPropertyValue('--text-primary').trim(),
          'font-family': 'Plus Jakarta Sans, sans-serif',
        });
        xLbl.textContent = day.label || '';
        svg.appendChild(xLbl);
      });
    }

    function renderAgeDonut(prop) {
      const svg = document.getElementById('whAgeDonutSvg');
      if (!svg || !prop) return;

      svg.replaceChildren();
      const radius = 50;
      const circumference = 2 * Math.PI * radius;

      svg.appendChild(createSvgEl('circle', {
        cx: 68, cy: 68, r: radius, fill: 'none', stroke: getComputedStyle(document.documentElement).getPropertyValue('--border-color').trim(), 'stroke-width': 20,
      }));

      const total = Number(prop.total_batches || 0);
      const segments = [
        { count: Number(prop.aktif_count || 0), color: getComputedStyle(document.documentElement).getPropertyValue('--chart-success').trim() },
        { count: Number(prop.near_expiry_count || 0), color: getComputedStyle(document.documentElement).getPropertyValue('--chart-warning').trim() },
        { count: Number(prop.expired_count || 0), color: getComputedStyle(document.documentElement).getPropertyValue('--chart-danger').trim() },
      ];

      if (total > 0) {
        let offset = 0;
        segments.forEach((seg) => {
          if (seg.count <= 0) return;
          const dashLen = (seg.count / total) * circumference;
          svg.appendChild(createSvgEl('circle', {
            cx: 68,
            cy: 68,
            r: radius,
            fill: 'none',
            stroke: seg.color,
            'stroke-width': 20,
            'stroke-dasharray': `${dashLen.toFixed(2)} ${circumference.toFixed(2)}`,
            'stroke-dashoffset': (-offset).toFixed(2),
            transform: 'rotate(-90 68 68)',
          }));
          offset += dashLen;
        });
      }

      const numText = createSvgEl('text', {
        x: 68,
        y: 66,
        'text-anchor': 'middle',
        'font-size': 22,
        'font-weight': 600,
        fill: getComputedStyle(document.documentElement).getPropertyValue('--text-primary').trim(),
        'font-family': 'Plus Jakarta Sans, sans-serif',
      });
      numText.textContent = JfnERP.formatNumber(total, 0);
      svg.appendChild(numText);

      const subText = createSvgEl('text', {
        x: 68,
        y: 84,
        'text-anchor': 'middle',
        'font-size': 12.5,
        'font-weight': 600,
        fill: getComputedStyle(document.documentElement).getPropertyValue('--text-secondary').trim(),
        'font-family': 'Plus Jakarta Sans, sans-serif',
      });
      subText.textContent = I18N.totalBatch;
      svg.appendChild(subText);
    }

    renderMutationChart(payload.mutation_trend);
    renderAgeDonut(payload.age_proportion);

    // Toggle WH-RM / WH-FG via AJAX
    const trendButtons = document.querySelectorAll('[data-wh-trend-btn]');
    const trendCache = {};
    if (payload.mutation_trend && payload.mutation_trend.warehouse_code) {
      trendCache[payload.mutation_trend.warehouse_code] = payload.mutation_trend;
    }

    trendButtons.forEach((btn) => {
      btn.addEventListener('click', async () => {
        const whCode = btn.dataset.whTrendBtn || 'WH-RM';
        trendButtons.forEach((b) => {
          const active = b === btn;
          b.classList.toggle('is-active', active);
          b.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        if (trendCache[whCode]) {
          renderMutationChart(trendCache[whCode]);
          return;
        }

        if (!payload.trend_endpoint) return;
        try {
          const res = await JfnERP.apiFetch(`${payload.trend_endpoint}?warehouse_code=${encodeURIComponent(whCode)}`);
          if (res && res.data) {
            trendCache[whCode] = res.data;
            renderMutationChart(res.data);
          }
        } catch (_) {
          // Handled safely by JfnERP.apiFetch
        }
      });
    });

    // Monitoring table tab filter (cap at 10 most urgent rows per FEFO)
    const MAX_URGENT_ROWS = 10;
    const ageFilterBtns = document.querySelectorAll('[data-age-filter-btn]');
    const tbody = document.getElementById('whMonitoringTbody');
    const emptyRow = document.getElementById('whMonitoringEmptyRow');
    const limitNote = document.getElementById('whMonitoringLimitNote');
    const excelLink = document.getElementById('btnExportExcel');
    const pdfLink = document.getElementById('btnExportPdf');

    function applyAgeFilter(filterVal) {
      ageFilterBtns.forEach((btn) => {
        const active = btn.dataset.ageFilterBtn === filterVal;
        btn.className = active ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm';
      });

      let matchedCount = 0;
      let shownCount = 0;
      if (tbody) {
        tbody.querySelectorAll('tr[data-age-status]').forEach((row) => {
          const matches = filterVal === 'all' || row.dataset.ageStatus === filterVal;
          if (matches) {
            matchedCount++;
            if (shownCount < MAX_URGENT_ROWS) {
              row.style.display = '';
              shownCount++;
            } else {
              row.style.display = 'none';
            }
          } else {
            row.style.display = 'none';
          }
        });
      }

      if (emptyRow) {
        emptyRow.style.display = matchedCount === 0 ? '' : 'none';
      }

      if (limitNote) {
        if (matchedCount === 0) {
          limitNote.textContent = I18N.monitorNoteEmpty;
        } else if (matchedCount > MAX_URGENT_ROWS) {
          limitNote.textContent = I18N.monitorNotePartial
            .replace('{shown}', String(shownCount))
            .replace('{total}', String(matchedCount));
        } else {
          limitNote.textContent = I18N.monitorNoteAll
            .replace('{shown}', String(shownCount));
        }
      }

      const qs = filterVal !== 'all' ? `?age_filter=${encodeURIComponent(filterVal)}` : '';
      if (excelLink) {
        excelLink.href = `${excelLink.href.split('?')[0]}${qs}`;
      }
      if (pdfLink) {
        pdfLink.href = `${pdfLink.href.split('?')[0]}${qs}`;
      }
    }

    ageFilterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        applyAgeFilter(btn.dataset.ageFilterBtn || 'all');
      });
    });
    applyAgeFilter(<?= json_encode($activeFilter, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    // Info toast for unbuilt warehouse transaction pages
    document.querySelectorAll('[data-pending-feature]').forEach((link) => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        const featureName = link.dataset.pendingFeature || I18N.defaultPendingName;
        JfnERP.toast(I18N.pendingToast.replace('{feature}', featureName), 'info');
      });
    });
  });
</script>
<?= $this->endSection() ?>
