<?php
/**
 * Dashboard QC & Monitoring Mutu Produksi (Domain D4)
 * Lokasi: app/Views/dashboard/qc.php
 */

$isEn = ui_locale() === 'en';
$decSep = $isEn ? '.' : ',';
$thoSep = $isEn ? ',' : '.';
$defaultPeriod = lang('QualityLogistics.dashboard.qc_months.12') . ' 2026';

$kpis = array_merge([
    'wo_line_today'    => lang('QualityLogistics.dashboard.qc_kpi_wo_today_val', ['count' => '18']),
    'wo_line_sub'      => lang('QualityLogistics.dashboard.qc_kpi_wo_today_sub', ['count' => '3']),
    'fpy_rate'         => number_format(91.4, 1, $decSep, $thoSep) . '%',
    'fpy_sub'          => lang('QualityLogistics.dashboard.qc_kpi_fpy_sub_ir', [
        'acc'  => number_format(16450, 0, $decSep, $thoSep),
        'insp' => number_format(18000, 0, $decSep, $thoSep),
    ]),
    'hold_recheck'     => lang('QualityLogistics.dashboard.qc_kpi_hold_recheck_val', ['count' => '4']),
    'hold_recheck_sub' => lang('QualityLogistics.dashboard.qc_kpi_hold_recheck_sub', ['hold' => '2', 'recheck' => '2']),
    'reject_qty'       => number_format(840, 0, $decSep, $thoSep) . ' PCS',
    'reject_sub'       => lang('QualityLogistics.dashboard.qc_kpi_reject_sub', [
        'ready'   => number_format(600, 0, $decSep, $thoSep),
        'pending' => number_format(240, 0, $decSep, $thoSep),
    ]),
], is_array($kpis ?? null) ? $kpis : []);

$donut = array_merge([
    'period_label' => $defaultPeriod,
    'total_docs'   => 106,
    'passed_docs'  => 89,
    'passed_pct'   => 84,
    'hold_docs'    => 11,
    'hold_pct'     => 10,
    'failed_docs'  => 6,
    'failed_pct'   => 6,
], is_array($donut ?? null) ? $donut : []);

$defects = array_merge([
    'total_cases' => 17,
    'items'       => [
        ['label' => lang('QualityLogistics.dashboard.qc_defect_moisture'), 'pct' => 44, 'color' => 'var(--chart-danger)'],
        ['label' => lang('QualityLogistics.dashboard.qc_defect_weight'),   'pct' => 31, 'color' => 'var(--chart-accent)'],
        ['label' => lang('QualityLogistics.dashboard.qc_defect_seal'),     'pct' => 25, 'color' => 'var(--text-secondary)'],
    ],
], is_array($defects ?? null) ? $defects : []);

$queues = $queues ?? [
    ['label' => lang('QualityLogistics.dashboard.qc_queue_recheck', ['count' => '2']), 'url' => site_url('qc/line-inspections?tab=recheck-qci')],
    ['label' => lang('QualityLogistics.dashboard.qc_queue_hold_ir', ['count' => '2']), 'url' => site_url('qc/inspection-reports/hold')],
    ['label' => lang('QualityLogistics.dashboard.qc_queue_return_irr', ['count' => '3']), 'url' => site_url('qc/return-inspections')],
];

$linePassRates = $linePassRates ?? [
    ['code' => 'WO L1',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l1'),  'pct' => 88.0, 'color' => 'var(--chart-accent-soft)'],
    ['code' => 'WO L2',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l2'),  'pct' => 96.0, 'color' => 'var(--chart-success)'],
    ['code' => 'WO L3',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l3'),  'pct' => 92.5, 'color' => 'var(--chart-success)'],
    ['code' => 'IR PRO', 'desc' => lang('QualityLogistics.dashboard.qc_line_desc_ir'),  'pct' => 95.0, 'color' => 'var(--chart-success)'],
    ['code' => 'IRR',    'desc' => lang('QualityLogistics.dashboard.qc_line_desc_irr'), 'pct' => 78.0, 'color' => 'var(--chart-accent)'],
];

$summaryStrip = array_merge([
    'qci'  => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => '18']),
    'ir'   => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => '12']),
    'irr'  => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => '5']),
    'hold' => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => '4']),
], is_array($summaryStrip ?? null) ? $summaryStrip : []);

$bootPayload = [
    'trend' => $trend ?? null,
];

$circumference = 2 * M_PI * 46; // ~289.03
$passDash      = round(($donut['passed_pct'] / 100) * $circumference, 2);
$holdDash      = round(($donut['hold_pct'] / 100) * $circumference, 2);
$failDash      = round(($donut['failed_pct'] / 100) * $circumference, 2);
$holdOffset    = -$passDash;
$failOffset    = -($passDash + $holdDash);
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/qc-dashboard.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Action Header Bar -->
<div class="jfn-page-header">
  <div class="jfn-page-title-wrap">
    <h1 class="jfn-page-title"><?= esc(lang('QualityLogistics.dashboard.qc_title')) ?></h1>
    <p class="jfn-page-subtitle">
      <?= esc(lang('QualityLogistics.dashboard.qc_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('qc/inspection-reports') ?>" class="btn-jfn-secondary">
      <?= esc(lang('QualityLogistics.dashboard.qc_btn_recap')) ?>
    </a>
    <a href="<?= site_url('qc/line-inspections') ?>" class="btn-jfn-primary">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
        <path d="M12 5v14M5 12h14"/>
      </svg>
      <?= esc(lang('QualityLogistics.dashboard.qc_btn_input_wo')) ?>
    </a>
  </div>
</div>

<!-- 2. Row 1 — 4 KPI Cards -->
<div class="row g-3 mb-4" data-live-refresh-zone="d4-qc-dash-kpi" data-live-domain="D4">
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.qc_kpi_wo_today')) ?></div>
      <div class="jfn-kpi-value"><?= esc($kpis['wo_line_today']) ?></div>
      <div class="jfn-kpi-sub"><?= esc($kpis['wo_line_sub']) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.qc_kpi_fpy')) ?></div>
      <div class="jfn-kpi-value text-success"><?= esc($kpis['fpy_rate']) ?></div>
      <div class="jfn-kpi-sub"><?= esc($kpis['fpy_sub']) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.qc_kpi_hold_recheck')) ?></div>
      <div class="jfn-kpi-value"><?= esc($kpis['hold_recheck']) ?></div>
      <div class="mt-1">
        <span class="jfn-chip-warning"><?= esc($kpis['hold_recheck_sub']) ?></span>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.qc_kpi_reject_retur')) ?></div>
      <div class="jfn-kpi-value"><?= esc($kpis['reject_qty']) ?></div>
      <div class="jfn-kpi-sub"><?= esc($kpis['reject_sub']) ?></div>
    </div>
  </div>
</div>

<!-- 3. Row 2 — Analytical Charts -->
<div class="row g-3 mb-4">
  <!-- Left Card: Grouped Vertical Bar Chart -->
  <div class="col-xl-7">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <h2 class="h6 fw-semibold mb-1"><?= esc(lang('QualityLogistics.dashboard.qc_trend_title')) ?></h2>
          <p id="qcTrendSubtitle" class="text-muted small mb-0">
            <?= esc(lang('QualityLogistics.dashboard.qc_trend_subtitle_default')) ?>
          </p>
        </div>
        <div class="qcd-tabs-pill" role="tablist" aria-label="<?= esc(lang('QualityLogistics.dashboard.qc_trend_tab_aria'), 'attr') ?>">
          <button type="button" id="btnTrendWo" class="qcd-tab-pill-btn is-active" role="tab" aria-selected="true"><?= esc(lang('QualityLogistics.dashboard.qc_trend_tab_wo')) ?></button>
          <button type="button" id="btnTrendIr" class="qcd-tab-pill-btn" role="tab" aria-selected="false"><?= esc(lang('QualityLogistics.dashboard.qc_trend_tab_ir')) ?></button>
        </div>
      </div>

      <div class="d-flex align-items-center gap-4 small text-muted">
        <span class="d-inline-flex align-items-center gap-2">
          <span class="qcd-legend-dot ux-bg-chart-success-5712f" ></span>
          <span><?= esc(lang('QualityLogistics.dashboard.qc_legend_pass')) ?></span>
        </span>
        <span class="d-inline-flex align-items-center gap-2">
          <span class="qcd-legend-dot ux-bg-accent-primary-4f6e0" ></span>
          <span><?= esc(lang('QualityLogistics.dashboard.qc_legend_fail')) ?></span>
        </span>
      </div>

      <div class="w-100 overflow-hidden">
        <svg id="qcTrendSvg" viewBox="0 0 600 214" class="w-100 h-auto d-block" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.qc_trend_svg_aria'), 'attr') ?>"></svg>
      </div>
    </div>
  </div>

  <!-- Right Card: Dual Visual Card -->
  <div class="col-xl-5">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.qc_proportion_title')) ?></h2>

      <!-- Top Section: QC Status Donut + Legend -->
      <div>
        <div class="fw-semibold small text-dark mb-2"><?= esc(lang('QualityLogistics.dashboard.qc_status_period_title', ['period' => (string) $donut['period_label']])) ?></div>
        <div class="d-flex align-items-center gap-4">
          <svg width="128" height="128" viewBox="0 0 128 128" class="flex-shrink-0" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.qc_donut_aria'), 'attr') ?>">
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-track" stroke-width="18"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-success" stroke-width="18"
                    stroke-dasharray="<?= $passDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="0" transform="rotate(-90 64 64)"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-accent-soft" stroke-width="18"
                    stroke-dasharray="<?= $holdDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="<?= $holdOffset ?>" transform="rotate(-90 64 64)"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-danger" stroke-width="18"
                    stroke-dasharray="<?= $failDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="<?= $failOffset ?>" transform="rotate(-90 64 64)"></circle>
            <text x="64" y="62" text-anchor="middle" font-size="20" font-weight="700" class="ux-fill-text" font-family="Plus Jakarta Sans, sans-serif"><?= (int) $donut['total_docs'] ?></text>
            <text x="64" y="77" text-anchor="middle" font-size="11" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif"><?= esc(lang('QualityLogistics.dashboard.qc_total_docs_label')) ?></text>
          </svg>

          <div class="flex-grow-1 d-flex flex-column gap-2 small">
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-chart-success-5712f" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.qc_legend_posted')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= (int) $donut['passed_docs'] ?> <?= esc(lang('QualityLogistics.dashboard.qc_doc_short')) ?> (<?= (int) $donut['passed_pct'] ?>%)</span>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-accent-primary-4f6e0" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.qc_legend_hold_recheck')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= (int) $donut['hold_docs'] ?> <?= esc(lang('QualityLogistics.dashboard.qc_doc_short')) ?> (<?= (int) $donut['hold_pct'] ?>%)</span>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-chart-danger-743b7" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.qc_legend_rejected')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= (int) $donut['failed_docs'] ?> <?= esc(lang('QualityLogistics.dashboard.qc_doc_short')) ?> (<?= (int) $donut['failed_pct'] ?>%)</span>
            </div>
          </div>
        </div>
      </div>

      <hr class="my-1">

      <!-- Bottom Section: Defect Causes Stacked Bar -->
      <div>
        <div class="fw-semibold small text-dark mb-2"><?= esc(lang('QualityLogistics.dashboard.qc_defects_title', ['count' => (string) (int) $defects['total_cases']])) ?></div>
        <?php if (empty($defects['items'])) : ?>
          <div class="small text-muted py-2"><?= esc(lang('QualityLogistics.dashboard.qc_defects_empty')) ?></div>
        <?php else : ?>
          <div class="qcd-stacked-bar mb-2" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.qc_defects_bar_aria'), 'attr') ?>">
            <?php foreach ($defects['items'] as $dItem) : ?>
              <div class="ux-dyn-width ux-dyn-background" style="--u-width:<?= (float) $dItem['pct'] ?>%; --u-background:<?= esc($dItem['color']) ?>"></div>
            <?php endforeach; ?>
          </div>
          <div class="row g-2 small">
            <?php foreach ($defects['items'] as $dItem) : ?>
              <div class="col-4 d-flex align-items-center gap-2">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-dyn-background" style="--u-background:<?= esc($dItem['color']) ?>"></span>
                <div class="text-truncate">
                  <div class="text-muted text-truncate ux-fs-11-5px" ><?= esc($dItem['label']) ?></div>
                  <div class="fw-semibold text-dark"><?= (int) $dItem['pct'] ?>%</div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- 4. Row 3 — 2 Equal Cards -->
<div class="row g-3">
  <!-- Left Card: Antrean Operasional QC -->
  <div class="col-xl-6">
    <div class="jfn-card h-100 d-flex flex-column gap-3">
      <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.qc_queues_title')) ?></h2>
      <div class="d-flex flex-column gap-2">
        <?php foreach ($queues as $q) : ?>
          <a href="<?= esc($q['url']) ?>" class="qcd-queue-link">
            <span><?= esc($q['label']) ?></span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <polyline points="9 18 15 12 9 6"/>
            </svg>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Right Card: Kepatuhan Parameter Mutu per Lini & Tahap -->
  <div class="col-xl-6">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.qc_line_pass_title')) ?></h2>
        <span class="jfn-chip-info"><?= esc(lang('QualityLogistics.dashboard.qc_line_pass_badge', ['rate' => (string) $kpis['fpy_rate']])) ?></span>
      </div>

      <div class="d-flex flex-column gap-2">
        <?php foreach ($linePassRates as $lp) : ?>
          <div>
            <div class="d-flex justify-content-between align-items-center gap-2 small mb-1">
              <span class="text-truncate">
                <strong class="font-monospace text-dark"><?= esc($lp['code']) ?></strong>
                <span class="text-muted">• <?= esc($lp['desc']) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= number_format((float) $lp['pct'], 1, $decSep, $thoSep) ?>%</span>
            </div>
            <div class="qcd-progress-track">
              <div class="qcd-progress-fill ux-dyn-width ux-dyn-background" style="--u-width:<?= (float) $lp['pct'] ?>%; --u-background:<?= esc($lp['color']) ?>"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="qcd-summary-strip">
        <span><strong class="font-monospace"><?= esc(lang('QualityLogistics.dashboard.qc_strip_qci')) ?></strong> <span class="text-muted"><?= esc($summaryStrip['qci']) ?></span></span>
        <span><strong class="font-monospace"><?= esc(lang('QualityLogistics.dashboard.qc_strip_ir')) ?></strong> <span class="text-muted"><?= esc($summaryStrip['ir']) ?></span></span>
        <span><strong class="font-monospace"><?= esc(lang('QualityLogistics.dashboard.qc_strip_irr')) ?></strong> <span class="text-muted"><?= esc($summaryStrip['irr']) ?></span></span>
        <span><strong class="font-monospace"><?= esc(lang('QualityLogistics.dashboard.qc_strip_hold')) ?></strong> <span class="text-muted"><?= esc($summaryStrip['hold']) ?></span></span>
      </div>
    </div>
  </div>
</div>

<?php if ($bootPayload['trend'] !== null) : ?>
  <script type="application/json" id="qcDashboardBoot"><?= json_encode($bootPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.QC_DASH_I18N = <?= json_encode([
    'doc_short'         => lang('QualityLogistics.dashboard.qc_doc_short'),
    'trend_wo_subtitle' => lang('QualityLogistics.dashboard.qc_trend_wo_subtitle'),
    'trend_ir_subtitle' => lang('QualityLogistics.dashboard.qc_trend_ir_subtitle'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= base_url('assets/js/qc-dashboard.js') ?>"></script>
<?= $this->endSection() ?>
