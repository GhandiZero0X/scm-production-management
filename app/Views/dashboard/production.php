<?php
/**
 * Dashboard produksi (Domain D3)
 * Lokasi: app/Views/dashboard/production.php
 */

$kpis         = $dashboard['kpis'] ?? [];
$yieldSummary = $dashboard['yield_summary'] ?? ['qty_good' => 0, 'yield_pct' => 0];
$achievements = $dashboard['achievements'] ?? [];
$activePros   = $dashboard['active_pros'] ?? [];
$spbbLanjutan = $dashboard['spbb_lanjutan'] ?? [];
$openSos      = $dashboard['open_sales_orders'] ?? [];

$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');

// QC per WO lulus/gagal untuk seluruh batch, jadi hasil PRO Result yang
// tercatat seluruhnya lolos QC (qty_good sama dengan hasil L3).
$yGood      = (float) ($yieldSummary['qty_good'] ?? 0);
$yTarget    = (float) ($yieldSummary['qty_target'] ?? 0);
$yTotal     = $yTarget;
$yGoodPct   = (float) ($yieldSummary['yield_pct'] ?? ($yTarget > 0 ? round(($yGood / $yTarget) * 100, 1) : 0.0));
$yBarPct    = max(0.0, min(100.0, $yGoodPct));

$stepClass = static function (array $step): string {
    $status = (string) ($step['status'] ?? 'Draft');
    $qc     = strtoupper((string) ($step['qc_status'] ?? 'PENDING'));
    if ($status === 'Rework' || $qc === 'TIDAK_LULUS') {
        return 'd3-mini-step--danger';
    }
    if ($status === 'Completed' && $qc === 'LULUS') {
        return 'd3-mini-step--done';
    }
    if ($status === 'Pending Material') {
        return 'd3-mini-step--warn';
    }
    if (in_array($status, ['In Progress', 'Released'], true)) {
        return 'd3-mini-step--active';
    }

    return '';
};
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<div class="jfn-page-header">
  <div class="d3-header-main">
    <h1 class="jfn-h1"><?= esc(lang('Production.dashboard.prod_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-secondary"><?= esc(lang('Production.dashboard.prod_bom_btn')) ?></a><?php endif; ?>
    <?php if (! empty($canProductionManage)): ?><a href="<?= site_url('production/work-orders') ?>" class="btn-jfn-primary"><?= esc(lang('Production.dashboard.prod_wo_list_btn')) ?></a><?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards (tanpa harga / HPP, dapat diklik) -->
<div class="d3-kpi-grid" data-live-refresh-zone="d3-prod-dash-kpi" data-live-domain="D3">
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Released,In+Progress') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title"><?= esc(lang('Production.dashboard.prod_kpi_ready')) ?></div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_in_progress'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption"><?= esc(lang('Production.dashboard.prod_kpi_pro_active', ['count' => (string) ($kpis['pro_active_count'] ?? 0)])) ?></div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Pending+Material') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title"><?= esc(lang('Production.dashboard.prod_kpi_pending_mat')) ?></div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_pending_material'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption"><?= esc(lang('Production.dashboard.prod_kpi_wait_spbb')) ?></div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Rework') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--red">
        <div class="jfn-kpi-title"><?= esc(lang('Production.dashboard.prod_kpi_rework')) ?></div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption"><?= esc(lang('Production.dashboard.prod_kpi_fix_now')) ?></div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/results') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title"><?= esc(lang('Production.dashboard.prod_kpi_ready_res')) ?></div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['ready_pro_result'] ?? 0)) ?> PRO</div>
        <div class="jfn-kpi-caption"><?= esc(lang('Production.dashboard.prod_kpi_all_passed')) ?></div>
      </div>
    </a>
  </div>
</div>

<!-- 2. Ringkasan Hasil Produksi (tanpa Rupiah) -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.dashboard.prod_yield_title')) ?></h2>
    <span class="jfn-chip <?= $yTotal > 0 && $yGoodPct >= 95 ? 'jfn-chip-green' : ($yTotal > 0 ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
      <?= esc($yTotal > 0 ? lang('Production.dashboard.prod_yield_pass_pct', ['pct' => (string) $yGoodPct]) : lang('Production.dashboard.prod_yield_empty')) ?>
    </span>
  </div>
  <div class="d3-yield-bar" role="img" aria-label="<?= esc(lang('Production.dashboard.prod_yield_aria'), 'attr') ?>">
    <?php if ($yTotal > 0): ?>
      <div class="d3-yield-seg--good ux-dyn-width" style="--u-width:<?= esc((string) $yBarPct, 'attr') ?>%"></div>
    <?php endif; ?>
  </div>
  <div class="d3-yield-metrics">
    <div class="d3-yield-metric"><span class="d3-yield-dot d3-yield-dot--good"></span> <?= esc(lang('Production.dashboard.prod_yield_label')) ?> <strong><?= esc($fmtNum($yGood)) ?></strong> <?= esc(lang('Production.dashboard.prod_yield_of_target')) ?> <strong><?= esc($fmtNum($yTarget)) ?></strong> <span class="jfn-caption">(<?= esc((string) $yGoodPct) ?>%)</span></div>
  </div>
</section>

<!-- 3. Antrean Sales Order (SO Menunggu PRO) -->
<?= view('dashboard/partials/so_queue', ['openSos' => $openSos, 'soLimit' => $dashboard['so_limit'] ?? 5, 'period' => $dashboard['period'] ?? 'month', 'basePath' => 'dashboard/production', 'canCreatePro' => ! empty($canProductionManage)]) ?>

<!-- 4. Grafik Produksi -->
<?= view('dashboard/partials/production_charts', ['charts' => $dashboard['charts'] ?? [], 'achievements' => $achievements, 'soLimit' => $dashboard['so_limit'] ?? 5]) ?>

<!-- 5. PRO Terbaru dengan Mini-Stepper L1 -> L2 -> L3 -> QC -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Production.dashboard.prod_latest_pros')) ?></h2>
    </div>
    <?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>"><?= esc(lang('Production.dashboard.prod_view_all_pros')) ?></a><?php endif; ?>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_type')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_fg')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_target_pcs')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_wo_progress')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_status')) ?></th>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.pro.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($activePros as $pro): ?>
        <?php
        $displayStatus = \App\Modules\D3\Support\D3Presenter::proDisplayStatus((string) $pro['status'], $pro['has_rework'] ?? 0, $pro['has_pending_material'] ?? 0);
        $woSteps = is_array($pro['wo_steps'] ?? null) ? $pro['wo_steps'] : [];
        ?>
        <tr>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($pro['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($pro['pro_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc(['TUNGGAL'=>lang('Production.pro.type_single_short'),'KONSOLIDASI'=>lang('Production.pro.type_cons_short'),'TAMBAHAN_RETUR'=>lang('Production.pro.type_return')][$pro['pro_type']] ?? $pro['pro_type']) ?></td>
          <td><strong><?= esc($pro['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($pro['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['qty_target']) ?>"><?= esc($fmtNum($pro['qty_target'])) ?></td>
          <td class="jfn-nowrap">
            <div class="d3-mini-stepper" aria-label="<?= esc(lang('Production.dashboard.prod_mini_step_aria'), 'attr') ?>">
              <?php foreach (['L1', 'L2', 'L3'] as $idx => $lvl): ?>
                <?php if ($idx > 0): ?><span class="d3-mini-arrow" aria-hidden="true">&rarr;</span><?php endif; ?>
                <?php $st = $woSteps[$lvl] ?? ['status' => 'Draft', 'qc_status' => 'PENDING']; ?>
                <span class="d3-mini-step <?= esc($stepClass($st), 'attr') ?>" title="<?= esc($lvl . ': ' . ($st['status'] ?? 'Draft') . ' / ' . ($st['qc_status'] ?? 'PENDING')) ?>"><?= esc($lvl) ?></span>
              <?php endforeach; ?>
            </div>
            <div class="jfn-caption mt-1"><?= esc(lang('Production.dashboard.prod_wo_passed_short', ['passed' => (string) $pro['wo_passed_count'], 'total' => (string) $pro['wo_total_count']])) ?></div>
          </td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></td>
          <td class="d3-sticky-action"><?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>"><?= esc(lang('Production.dashboard.prod_detail_pro')) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($spbbLanjutan !== []): ?>
<!-- 6. SPBB Lanjutan Terbaru -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Production.dashboard.prod_spbb_latest')) ?></h2>
    </div>
    <span class="jfn-chip <?= $spbbLanjutan !== [] ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= esc(lang('Production.dashboard.prod_docs_badge', ['count' => count($spbbLanjutan)])) ?></span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.dashboard.prod_col_spbb_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_wo_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_parent')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_reason')) ?></th>
          <th scope="col"><?= esc(lang('Production.dashboard.prod_col_wh_status')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php
        $st = (string) ($spbb['status'] ?? 'Requested');
        $stChip = $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber';
        ?>
        <tr>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'] ?? null)) ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.spbb_requests.posted_at', ['time' => \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])])) ?></div><?php endif; ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap"><?php if (! empty($spbb['work_order_id'] ?? $spbb['wo_id'] ?? null)): ?><a href="<?= site_url('production/work-orders/' . (int) ($spbb['work_order_id'] ?? $spbb['wo_id'])) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? $spbb['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($spbb['pro_id'])): ?><a href="<?= site_url('production/orders/' . (int) $spbb['pro_id']) ?>"><?= esc($spbb['pro_number'] ?? ('PRO #' . $spbb['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? '#' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? $spbb['reason'] ?? '-') ?></td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= $stChip ?>"><?= esc($st === 'Posted' ? lang('Production.spbb_requests.status_posted') : lang('Production.spbb_requests.status_waiting')) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
