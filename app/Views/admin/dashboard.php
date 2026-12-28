<?php
/**
 * Dashboard Admin Master Data (Domain SYS)
 * Lokasi: app/Views/admin/dashboard.php
 *
 * @var array<string, mixed> $dashboard
 */

$kpis             = $dashboard['kpis'] ?? [];
$userKpi          = $kpis['users'] ?? [];
$itemKpi          = $kpis['items'] ?? [];
$unitKpi          = $kpis['units'] ?? [];
$qcKpi            = $kpis['qc_parameters'] ?? [];
$donut            = $dashboard['security_donut'] ?? [];
$rolePerms        = $dashboard['role_permissions'] ?? ['total_permissions' => 0, 'roles' => []];
$pricing          = $dashboard['pricing_structure'] ?? ['items' => [], 'chart_max' => 12000, 'grid_step' => 3000];
$itemComp         = $dashboard['item_composition'] ?? [];
$whLocs           = $dashboard['warehouse_locations'] ?? ['warehouses' => [], 'total_warehouses' => 0, 'total_locations' => 0];
$actionData       = $dashboard['action_items'] ?? ['items' => [], 'total' => 0, 'master_count' => 0, 'security_count' => 0];
$masterSummary    = $dashboard['master_summary'] ?? [];
$roleDistribution = $dashboard['role_distribution'] ?? [];
$recentActivities = $dashboard['recent_activities'] ?? [];

$salesUnitsText = ! empty($unitKpi['sales_unit_names'])
    ? lang('Admin.dashboard.kpi_units_including', ['units' => implode(', ', array_slice($unitKpi['sales_unit_names'], 0, 4))])
    : lang('Admin.dashboard.kpi_units_conversions', ['count' => (int) ($unitKpi['conversion_active_count'] ?? 0)]);

$fmtRp = static fn(mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Admin.dashboard.title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Admin.dashboard.subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
      <i class="bi bi-shield-check"></i>
      <span><?= esc(lang('Admin.roles.manage_permissions')) ?></span>
    </a>
    <a href="<?= site_url('admin/users/create') ?>" class="btn-jfn-primary">
      <i class="bi bi-plus-lg"></i>
      <span><?= esc(lang('Admin.users.add_btn')) ?></span>
    </a>
  </div>
</div>

<!-- 2. Row 1: 4 KPI Cards (Real-time DB) -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_summary'), 'attr') ?>" class="row g-3">
  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--green h-100">
      <div class="jfn-kpi-title"><?= esc(lang('Admin.dashboard.active_users')) ?></div>
      <div class="jfn-kpi-value"><?= (int) ($userKpi['active_count'] ?? 0) ?></div>
      <div class="jfn-kpi-caption">
        <?= esc(lang('Admin.dashboard.kpi_users_caption', [
            'mfa'     => (int) ($userKpi['mfa_active_count'] ?? 0),
            'pending' => (int) ($userKpi['pending_pin_count'] ?? 0),
        ])) ?>
      </div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--gold h-100">
      <div class="jfn-kpi-title"><?= esc(lang('Admin.items.title')) ?></div>
      <div class="jfn-kpi-value"><?= (int) ($itemKpi['active_count'] ?? 0) ?></div>
      <div class="jfn-kpi-caption">
        <?= esc(lang('Admin.dashboard.kpi_items_caption', [
            'fg'   => (int) ($itemKpi['fg_count'] ?? 0),
            'rm'   => (int) ($itemKpi['rm_count'] ?? 0),
            'jasa' => (int) ($itemKpi['jasa_count'] ?? 0),
            'qc'   => (int) ($itemKpi['qc_consumable_count'] ?? 0),
        ])) ?>
      </div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--blue h-100">
      <div class="jfn-kpi-title"><?= esc(lang('Admin.dashboard.total_units')) ?></div>
      <div class="jfn-kpi-value"><?= (int) ($unitKpi['active_count'] ?? 0) ?></div>
      <div class="jfn-kpi-caption"><?= esc($salesUnitsText) ?></div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--amber h-100">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.parameters.index_title')) ?></div>
      <div class="jfn-kpi-value"><?= (int) ($qcKpi['active_count'] ?? 0) ?></div>
      <div class="jfn-kpi-caption">
        <?= esc(lang('Admin.dashboard.kpi_qc_caption', [
            'wo' => (int) ($qcKpi['wo_line_count'] ?? 0),
            'ir' => (int) ($qcKpi['final_ir_count'] ?? 0),
        ])) ?>
      </div>
    </article>
  </div>
</section>

<!-- 3. Pintasan Akses Cepat Pengelolaan Master -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_quick_actions'), 'attr') ?>" class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.quick_actions')) ?></h2>
      <p class="jfn-caption mb-0"><?= esc(lang('Admin.dashboard.subtitle')) ?></p>
    </div>
  </div>

  <?php
  $quickLinks = [
      ['url' => 'admin/users/create',      'icon' => 'bi-person-plus',     'title' => '+ ' . lang('Admin.users.add_btn'),        'desc' => lang('Admin.users.subtitle')],
      ['url' => 'admin/roles',             'icon' => 'bi-shield-lock',     'title' => lang('Admin.roles.title'),                 'desc' => lang('Admin.roles.subtitle')],
      ['url' => 'admin/units',             'icon' => 'bi-rulers',          'title' => lang('Admin.units.title'),                 'desc' => lang('Admin.units.subtitle')],
      ['url' => 'admin/customers/create',  'icon' => 'bi-shop',            'title' => '+ ' . lang('Admin.customers.add_btn'),    'desc' => lang('Admin.customers.subtitle')],
      ['url' => 'admin/items/create',      'icon' => 'bi-box-seam',        'title' => '+ ' . lang('Admin.items.add_btn'),        'desc' => lang('Admin.items.subtitle')],
      ['url' => 'admin/unit-conversions',  'icon' => 'bi-arrow-left-right','title' => lang('Admin.unit_conversions.title'),      'desc' => lang('Admin.unit_conversions.subtitle')],
      ['url' => 'master/selling-prices',   'icon' => 'bi-graph-up-arrow',  'title' => lang('Admin.pricing.tab_selling'),         'desc' => lang('Admin.pricing.selling_subtitle')],
      ['url' => 'master/reject-prices',    'icon' => 'bi-tag',             'title' => lang('Admin.pricing.tab_reject'),          'desc' => lang('Admin.pricing.reject_subtitle')],
      ['url' => 'master/discount-schemes', 'icon' => 'bi-percent',         'title' => lang('Admin.pricing.tab_discount'),        'desc' => lang('Admin.pricing.discount_subtitle')],
      ['url' => 'master/warehouses',       'icon' => 'bi-building',        'title' => lang('Warehouse.warehouses.title'),        'desc' => lang('Warehouse.warehouses.subtitle')],
      ['url' => 'master/standard-costs',   'icon' => 'bi-cash-coin',       'title' => lang('Nav.items.admin_standard_cost'),     'desc' => lang('Production.standard_costs.index_title')],
      ['url' => 'qc/parameters',           'icon' => 'bi-clipboard-check', 'title' => lang('QualityLogistics.parameters.index_title'), 'desc' => lang('QualityLogistics.dashboard.qc_subtitle')],
      ['url' => 'admin/logs',              'icon' => 'bi-clock-history',   'title' => lang('Admin.logs.title'),                  'desc' => lang('Admin.logs.subtitle')],
  ];
  ?>

  <div class="row g-2">
    <?php foreach ($quickLinks as $ql): ?>
      <div class="col-12 col-md-6 col-xl-4">
        <a href="<?= site_url($ql['url']) ?>" class="adm-quick-link">
          <div class="d-flex align-items-center gap-3 min-w-0">
            <span class="adm-quick-icon" aria-hidden="true"><i class="bi <?= esc($ql['icon']) ?>"></i></span>
            <div class="min-w-0">
              <div class="fw-semibold text-truncate"><?= esc($ql['title']) ?></div>
              <div class="jfn-caption text-truncate"><?= esc($ql['desc']) ?></div>
            </div>
          </div>
          <span class="text-secondary fw-semibold flex-shrink-0">&rarr;</span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- 4. Row 2: Grafik Keamanan Akun (Donut) & Sebaran Hak Akses per 9 Peran -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_security_roles'), 'attr') ?>" class="row g-3">
  <div class="col-12 col-xl-4">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.security_status_title')) ?></h2>
        <p class="jfn-caption mb-0">
          <?= esc(lang('Admin.dashboard.security_status_subtitle', ['total' => (int) ($donut['total'] ?? 0)])) ?>
        </p>
      </div>

      <div class="adm-donut-wrap">
        <svg viewBox="0 0 164 164" width="164" height="164" class="ux-transform-rotate--90deg" role="img"
          aria-label="<?= esc(lang('Admin.dashboard.aria_donut'), 'attr') ?>">
          <circle cx="82" cy="82" r="60" fill="none" class="ux-stroke-track" stroke-width="22"></circle>
          <?php if (($donut['mfa_active_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" class="ux-stroke-success" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['mfa_active_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="0"></circle>
          <?php endif; ?>
          <?php if (($donut['first_login_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" class="ux-stroke-info" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['first_login_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="<?= esc((string) ($donut['first_login_offset'] ?? 0)) ?>"></circle>
          <?php endif; ?>
          <?php if (($donut['inactive_locked_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" class="ux-stroke-danger" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['inactive_locked_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="<?= esc((string) ($donut['inactive_locked_offset'] ?? 0)) ?>"></circle>
          <?php endif; ?>
        </svg>
        <div class="adm-donut-center">
          <span class="fs-3 fw-semibold lh-1"><?= (int) ($donut['total'] ?? 0) ?></span>
          <span class="jfn-caption"><?= esc(lang('Admin.dashboard.total_accounts')) ?></span>
        </div>
      </div>

      <ul class="list-unstyled mb-0 pt-3 border-top d-flex flex-column gap-2">
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot ux-bg-chart-success" ></span>
            <span><?= esc(lang('Admin.dashboard.mfa_active')) ?></span>
          </span>
          <span class="fw-semibold jfn-num"><?= esc(lang('Admin.dashboard.accounts_pct', ['count' => (int) ($donut['mfa_active'] ?? 0), 'pct' => (string) ($donut['mfa_active_pct'] ?? 0)])) ?></span>
        </li>
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot ux-bg-chart-info" ></span>
            <span><?= esc(lang('Admin.dashboard.first_login_no_pin')) ?></span>
          </span>
          <span class="fw-semibold jfn-num"><?= esc(lang('Admin.dashboard.accounts_pct', ['count' => (int) ($donut['first_login'] ?? 0), 'pct' => (string) ($donut['first_login_pct'] ?? 0)])) ?></span>
        </li>
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot ux-bg-chart-danger" ></span>
            <span><?= esc(lang('Admin.dashboard.inactive_locked')) ?></span>
          </span>
          <span class="fw-semibold jfn-num"><?= esc(lang('Admin.dashboard.accounts_pct', ['count' => (int) ($donut['inactive_locked'] ?? 0), 'pct' => (string) ($donut['inactive_locked_pct'] ?? 0)])) ?></span>
        </li>
      </ul>
    </article>
  </div>

  <div class="col-12 col-xl-8">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
        <div>
          <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.role_perm_title')) ?></h2>
          <p class="jfn-caption mb-0">
            <?= esc(lang('Admin.dashboard.role_perm_subtitle', ['roles' => count($rolePerms['roles'] ?? []), 'total' => (int) ($rolePerms['total_permissions'] ?? 0)])) ?>
          </p>
        </div>
        <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.dashboard.role_perm_scale', ['total' => (int) ($rolePerms['total_permissions'] ?? 0)])) ?></span>
      </div>

      <div class="d-flex flex-column gap-3 my-auto">
        <?php foreach (($rolePerms['roles'] ?? []) as $rp): ?>
          <?php
          $barColor = match ($rp['code']) {
              'admin_master' => 'var(--chart-accent)',
              'manajemen'    => 'var(--text-muted)',
              default        => 'var(--chart-accent-soft)',
          };
          ?>
          <div class="row g-2 align-items-center">
            <div class="col-5 col-sm-4 col-md-3 small fw-semibold text-truncate" title="<?= esc(ui_role_label((string) $rp['code'], (string) $rp['name']), 'attr') ?>">
              <?= esc(ui_role_label((string) $rp['code'], (string) $rp['name'])) ?>
            </div>
            <div class="col-5 col-sm-6 col-md-7">
              <div class="adm-progress-track">
                <div class="adm-progress-fill ux-dyn-width ux-dyn-background-color" style="--u-width:<?= esc((string) $rp['width_pct']) ?>%; --u-background-color:<?= $barColor ?>"></div>
              </div>
            </div>
            <div class="col-2 text-end small fw-semibold jfn-num">
              <?= esc(lang('Admin.dashboard.perm_unit', ['count' => (int) $rp['perm_count']])) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
  </div>
</section>

<!-- 5. Row 3: Struktur Estimasi HPP vs Harga Jual FG & Komposisi Item + Lokasi Rak per 4 Gudang -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_pricing_comp'), 'attr') ?>" class="row g-3">
  <div class="col-12 col-xl-7">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.hpp_chart_title')) ?></h2>
        <p class="jfn-caption mb-0">
          <?= esc(lang('Admin.dashboard.hpp_chart_subtitle')) ?>
        </p>
      </div>

      <div class="d-flex flex-wrap align-items-center gap-3 jfn-caption">
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch ux-bg-accent-primary" ></span> <?= esc(lang('Admin.dashboard.legend_material_bom')) ?></span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch ux-bg-accent-primary" ></span> <?= esc(lang('Admin.dashboard.legend_overhead')) ?></span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch ux-bg-chart-success" ></span> <?= esc(lang('Admin.dashboard.legend_normal_price')) ?></span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch ux-bg-text-muted" ></span> <?= esc(lang('Admin.dashboard.legend_reject_price')) ?></span>
        <span class="d-inline-flex align-items-center gap-1">
          <span class="ux-w-16px ux-bdt-2px-dashed-chart-accent d-inline-block"></span> <?= esc(lang('Admin.dashboard.legend_floor_price')) ?>
        </span>
      </div>

      <?php
      $fgSeries  = $pricing['items'] ?? [];
      $chartMax  = max(1, (int) ($pricing['chart_max'] ?? 12000));
      $gridStep  = (int) ($pricing['grid_step'] ?? 3000);
      $groupCnt  = max(1, count($fgSeries));
      $plotLeft  = 78;
      $slotW     = max(164, (int) floor(542 / $groupCnt));
      $plotWidth = $groupCnt * $slotW;
      $plotRight = $plotLeft + $plotWidth;
      $svgWidth  = $plotRight + 20;
      $svgHeight = 264;
      $baseY     = 208;
      $topY      = 46;
      $plotH     = $baseY - $topY; // 162px
      ?>

      <?php if ($fgSeries === []): ?>
        <div class="jfn-alert jfn-alert-info mb-0"><?= esc(lang('Admin.dashboard.no_active_fg')) ?></div>
      <?php else: ?>
        <div class="w-100 overflow-x-auto pb-2">
          <svg viewBox="0 0 <?= $svgWidth ?> <?= $svgHeight ?>" width="<?= $svgWidth ?>" height="<?= $svgHeight ?>" class="d-block ux-minw-100pct ux-h-auto" role="img" aria-label="<?= esc(lang('Admin.dashboard.aria_hpp_chart'), 'attr') ?>">
            <?php for ($g = 0; $g <= 4; $g++): ?>
              <?php
              $gy    = $baseY - ($g * 40);
              $gVal  = $g * $gridStep;
              $stroke = $g === 0 ? 'var(--border-color)' : 'var(--bg-surface-alt)';
              ?>
              <line x1="<?= $plotLeft ?>" y1="<?= $gy ?>" x2="<?= $plotRight ?>" y2="<?= $gy ?>" class="ux-stroke-dyn" style="--u-stroke:<?= $stroke ?>" stroke-width="1"></line>
              <text x="<?= $plotLeft - 8 ?>" y="<?= $gy + 4 ?>" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif" font-size="11" text-anchor="end">
                <?= esc($fmtRp($gVal)) ?>
              </text>
            <?php endfor; ?>

            <?php
            $barW  = min(36, max(26, (int) floor(($slotW - 56) / 3)));
            $gap   = 14;
            ?>
            <?php foreach ($fgSeries as $idx => $fg): ?>
              <?php
              $centerX   = $plotLeft + ($idx + 0.5) * $slotW;
              $totalGroupW = (3 * $barW) + (2 * $gap);
              $bar1X     = $centerX - ($totalGroupW / 2);
              $bar2X     = $bar1X + $barW + $gap;
              $bar3X     = $bar2X + $barW + $gap;

              $matVal    = (float) $fg['material_cost'];
              $ovhVal    = (float) $fg['overhead_cost'];
              $hppVal    = (float) $fg['hpp_unit'];
              $normVal   = (float) $fg['normal_price'];
              $rejVal    = (float) $fg['reject_price'];
              $floorVal  = (float) $fg['floor_price'];

              $toH = static fn(float $v) => $chartMax > 0 ? max(0.0, min($plotH, ($v / $chartMax) * $plotH)) : 0.0;

              $matH   = $toH($matVal);
              $ovhH   = $toH($ovhVal);
              $normH  = $toH($normVal);
              $rejH   = $toH($rejVal);
              $floorY = $baseY - $toH($floorVal);
              $hppTop = $baseY - ($matH + $ovhH);
              ?>

              <?php if ($floorVal > 0): ?>
                <line x1="<?= round($bar1X - 8, 1) ?>" y1="<?= round($floorY, 1) ?>" x2="<?= round($bar3X + $barW + 8, 1) ?>" y2="<?= round($floorY, 1) ?>"
                  class="ux-stroke-accent" stroke-width="1.5" stroke-dasharray="4 3"></line>
              <?php endif; ?>

              <!-- Bar 1: Material BOM + Overhead -->
              <?php if ($matH > 0): ?>
                <rect x="<?= round($bar1X, 1) ?>" y="<?= round($baseY - $matH, 1) ?>" width="<?= $barW ?>" height="<?= round($matH, 1) ?>" class="ux-fill-accent" rx="2"></rect>
              <?php endif; ?>
              <?php if ($ovhH > 0): ?>
                <rect x="<?= round($bar1X, 1) ?>" y="<?= round($hppTop, 1) ?>" width="<?= $barW ?>" height="<?= round($ovhH, 1) ?>" class="ux-fill-accent-soft" rx="2"></rect>
              <?php endif; ?>
              <text x="<?= round($bar1X + $barW / 2, 1) ?>" y="<?= round(max(14, $hppTop - 6), 1) ?>" class="ux-fill-text ux-stroke-surface"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="600" text-anchor="middle"
                paint-order="stroke"  stroke-width="4" stroke-linejoin="round">
                <?= esc($fg['has_bom'] ? $fmtRp($hppVal) : lang('Admin.dashboard.no_bom')) ?>
              </text>

              <!-- Bar 2: Harga Normal -->
              <?php if ($normH > 0): ?>
                <rect x="<?= round($bar2X, 1) ?>" y="<?= round($baseY - $normH, 1) ?>" width="<?= $barW ?>" height="<?= round($normH, 1) ?>" class="ux-fill-success" rx="3"></rect>
              <?php endif; ?>
              <text x="<?= round($bar2X + $barW / 2, 1) ?>" y="<?= round(max(24, $baseY - $normH - 6), 1) ?>" class="ux-fill-success ux-stroke-surface"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="700" text-anchor="middle"
                paint-order="stroke"  stroke-width="4" stroke-linejoin="round">
                <?= esc($fg['margin_pct'] !== null && $fg['has_bom'] ? $fmtRp($normVal) : '-') ?>
              </text>
              <?php if ($fg['margin_pct'] !== null): ?>
                <text x="<?= round($bar2X + $barW / 2, 1) ?>" y="<?= round(max(12, $baseY - $normH - 19), 1) ?>" class="ux-fill-muted"
                  font-family="Plus Jakarta Sans, sans-serif" font-size="9.5" text-anchor="middle">
                  (<?= esc(rtrim(rtrim((string) $fg['margin_pct'], '0'), '.')) ?>%)
                </text>
              <?php endif; ?>

              <!-- Bar 3: Harga Reject -->
              <?php if ($rejH > 0): ?>
                <rect x="<?= round($bar3X, 1) ?>" y="<?= round($baseY - $rejH, 1) ?>" width="<?= $barW ?>" height="<?= round($rejH, 1) ?>" class="ux-fill-muted" rx="3"></rect>
              <?php endif; ?>
              <text x="<?= round($bar3X + $barW / 2, 1) ?>" y="<?= round(max(14, $baseY - $rejH - 6), 1) ?>" class="ux-fill-secondary ux-stroke-surface"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="600" text-anchor="middle"
                paint-order="stroke"  stroke-width="4" stroke-linejoin="round">
                <?= esc($rejVal > 0 ? $fmtRp($rejVal) : '-') ?>
              </text>

              <!-- X-axis Labels -->
              <text x="<?= round($centerX, 1) ?>" y="226" class="ux-fill-text" font-family="Plus Jakarta Sans, sans-serif" font-size="11.5" font-weight="600" text-anchor="middle">
                <?= esc($fg['item_code']) ?>
              </text>
              <text x="<?= round($centerX, 1) ?>" y="242" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" text-anchor="middle">
                <?= esc(lang('Admin.dashboard.floor_prefix', ['price' => $floorVal > 0 ? $fmtRp($floorVal) : '-'])) ?>
              </text>
            <?php endforeach; ?>
          </svg>
        </div>
      <?php endif; ?>
    </article>
  </div>

  <div class="col-12 col-xl-5">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.item_wh_title')) ?></h2>
        <p class="jfn-caption mb-0">
          <?= esc(lang('Admin.dashboard.item_wh_subtitle', ['items' => (int) ($itemComp['total'] ?? 0), 'locs' => (int) ($whLocs['total_locations'] ?? 0), 'warehouses' => (int) ($whLocs['total_warehouses'] ?? 0)])) ?>
        </p>
      </div>

      <div class="d-flex flex-column gap-2">
        <div class="d-flex align-items-center justify-content-between small">
          <span class="fw-semibold"><?= esc(lang('Admin.dashboard.item_comp_label')) ?></span>
          <span class="jfn-caption jfn-num"><?= esc(lang('Admin.dashboard.item_comp_total', ['total' => (int) ($itemComp['total'] ?? 0)])) ?></span>
        </div>
        <div class="adm-segmented-track">
          <div class="ux-dyn-width ux-bg-accent-primary" style="--u-width:<?= esc((string) ($itemComp['fg_pct'] ?? 0)) ?>%" title="<?= esc(lang('Admin.dashboard.tip_fg', ['count' => (int) ($itemComp['fg'] ?? 0)]), 'attr') ?>"></div>
          <div class="ux-dyn-width ux-bg-accent-primary" style="--u-width:<?= esc((string) ($itemComp['rm_pct'] ?? 0)) ?>%" title="<?= esc(lang('Admin.dashboard.tip_rm', ['count' => (int) ($itemComp['rm'] ?? 0)]), 'attr') ?>"></div>
          <div class="ux-dyn-width ux-bg-chart-success" style="--u-width:<?= esc((string) ($itemComp['jasa_pct'] ?? 0)) ?>%" title="<?= esc(lang('Admin.dashboard.tip_jasa', ['count' => (int) ($itemComp['jasa'] ?? 0)]), 'attr') ?>"></div>
          <div class="ux-dyn-width ux-bg-chart-info" style="--u-width:<?= esc((string) ($itemComp['qc_pct'] ?? 0)) ?>%" title="<?= esc(lang('Admin.dashboard.tip_qc', ['count' => (int) ($itemComp['qc'] ?? 0)]), 'attr') ?>"></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 small">
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot ux-bg-accent-primary" ></span> <?= esc(lang('Admin.dashboard.short_fg')) ?> <strong><?= (int) ($itemComp['fg'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot ux-bg-accent-primary" ></span> <?= esc(lang('Admin.dashboard.short_rm')) ?> <strong><?= (int) ($itemComp['rm'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot ux-bg-chart-success" ></span> <?= esc(lang('Admin.dashboard.short_jasa')) ?> <strong><?= (int) ($itemComp['jasa'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot ux-bg-chart-info" ></span> <?= esc(lang('Admin.dashboard.short_qc')) ?> <strong><?= (int) ($itemComp['qc'] ?? 0) ?></strong></span>
        </div>
      </div>

      <hr class="my-1">

      <div class="d-flex flex-column gap-2 my-auto">
        <div class="d-flex align-items-center justify-content-between small">
          <span class="fw-semibold"><?= esc(lang('Admin.dashboard.wh_loc_title')) ?></span>
          <span class="jfn-caption jfn-num"><?= esc(lang('Admin.dashboard.wh_loc_total', ['warehouses' => (int) ($whLocs['total_warehouses'] ?? 0), 'locs' => (int) ($whLocs['total_locations'] ?? 0)])) ?></span>
        </div>

        <?php foreach (($whLocs['warehouses'] ?? []) as $wh): ?>
          <div class="row g-2 align-items-center">
            <div class="col-5 small text-truncate" title="<?= esc($wh['code'] . ' — ' . $wh['name']) ?>">
              <strong><?= esc($wh['code']) ?></strong> &bull; <?= esc($wh['name']) ?>
            </div>
            <div class="col-5">
              <div class="adm-progress-track">
                <div class="adm-progress-fill ux-dyn-width ux-dyn-background-color" style="--u-width:<?= esc((string) $wh['width_pct']) ?>%; --u-background-color:<?= esc($wh['color']) ?>"></div>
              </div>
            </div>
            <div class="col-2 text-end small fw-semibold jfn-num">
              <?= esc(lang('Admin.dashboard.rack_unit', ['count' => (int) $wh['location_count']])) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
  </div>
</section>

<!-- 6. Tabel "Perlu Tindakan Admin" -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_action_items'), 'attr') ?>" class="jfn-card">
  <div class="jfn-card-header">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.action_needed_title')) ?></h2>
      <?php if (($actionData['total'] ?? 0) > 0): ?>
        <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.dashboard.action_needed_badge', ['count' => (int) $actionData['total']])) ?></span>
      <?php else: ?>
        <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.dashboard.action_all_complete')) ?></span>
      <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="<?= esc(lang('Admin.dashboard.aria_action_filter'), 'attr') ?>">
      <button type="button" data-action-filter="all" class="adm-filter-pill action-filter-btn is-active">
        <?= esc(lang('Admin.dashboard.filter_all_count', ['count' => (int) ($actionData['total'] ?? 0)])) ?>
      </button>
      <button type="button" data-action-filter="master" class="adm-filter-pill action-filter-btn">
        <?= esc(lang('Admin.dashboard.filter_master_count', ['count' => (int) ($actionData['master_count'] ?? 0)])) ?>
      </button>
      <button type="button" data-action-filter="security" class="adm-filter-pill action-filter-btn">
        <?= esc(lang('Admin.dashboard.filter_security_count', ['count' => (int) ($actionData['security_count'] ?? 0)])) ?>
      </button>
    </div>
  </div>

  <?php if (($actionData['items'] ?? []) === []): ?>
    <div class="jfn-alert jfn-alert-success mb-0">
      <?= esc(lang('Admin.dashboard.action_empty')) ?>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Admin.dashboard.col_category')) ?></th>
            <th><?= esc(lang('Admin.dashboard.col_related')) ?></th>
            <th><?= esc(lang('Admin.dashboard.col_issue')) ?></th>
            <th><?= esc(lang('Admin.dashboard.col_status')) ?></th>
            <th class="text-end"><?= esc(lang('Admin.dashboard.col_action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($actionData['items'] as $act): ?>
            <tr data-action-cat="<?= esc($act['category']) ?>">
              <td class="fw-semibold jfn-nowrap"><?= esc($act['type_label']) ?></td>
              <td>
                <span class="jfn-doc-pill jfn-doc-code"><?= esc($act['code']) ?></span>
                <span class="ms-1"><?= esc($act['subject']) ?></span>
              </td>
              <td class="text-secondary"><?= esc($act['description']) ?></td>
              <td class="jfn-nowrap">
                <span class="jfn-chip <?= esc($act['status_chip']) ?>"><?= esc($act['status_label']) ?></span>
              </td>
              <td class="text-end jfn-nowrap">
                <?php if ($act['action_type'] === 'post'): ?>
                  <form method="post" action="<?= esc($act['action_url']) ?>" class="d-inline m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="<?= esc($act['btn_class']) ?>"><?= esc($act['action_label']) ?></button>
                  </form>
                <?php else: ?>
                  <a href="<?= esc($act['action_url']) ?>" class="<?= esc($act['btn_class']) ?>"><?= esc($act['action_label']) ?></a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 7. Tabel "Ringkasan & Ekspor Data Master" -->
<section aria-label="<?= esc(lang('Admin.dashboard.aria_master_summary'), 'attr') ?>" class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.master_summary_title')) ?></h2>
      <p class="jfn-caption mb-0">
        <?= esc(lang('Admin.dashboard.master_summary_subtitle')) ?>
      </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="<?= esc(lang('Admin.dashboard.aria_master_filter'), 'attr') ?>">
      <button type="button" data-master-filter="all" class="adm-filter-pill master-filter-btn is-active"><?= esc(lang('Admin.dashboard.filter_all')) ?></button>
      <button type="button" data-master-filter="akses" class="adm-filter-pill master-filter-btn"><?= esc(lang('Admin.dashboard.filter_access')) ?></button>
      <button type="button" data-master-filter="inti" class="adm-filter-pill master-filter-btn"><?= esc(lang('Admin.dashboard.filter_core')) ?></button>
      <button type="button" data-master-filter="harga" class="adm-filter-pill master-filter-btn"><?= esc(lang('Admin.dashboard.filter_pricing')) ?></button>
      <button type="button" data-master-filter="operasional" class="adm-filter-pill master-filter-btn"><?= esc(lang('Admin.dashboard.filter_operational')) ?></button>
    </div>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th><?= esc(lang('Admin.dashboard.col_master_type')) ?></th>
          <th><?= esc(lang('Admin.dashboard.col_group')) ?></th>
          <th class="jfn-num"><?= esc(lang('Admin.dashboard.col_active')) ?></th>
          <th class="jfn-num"><?= esc(lang('Admin.dashboard.col_inactive')) ?></th>
          <th><?= esc(lang('Admin.dashboard.col_last_updated')) ?></th>
          <th class="text-end"><?= esc(lang('Admin.dashboard.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($masterSummary as $ms): ?>
          <tr data-master-group="<?= esc($ms['group_key']) ?>">
            <td>
              <div class="fw-semibold"><?= esc($ms['label']) ?></div>
              <?php if (! empty($ms['subtitle'])): ?>
                <div class="jfn-caption"><?= esc($ms['subtitle']) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-secondary jfn-nowrap"><?= esc($ms['group_label']) ?></td>
            <td class="jfn-num fw-semibold text-success"><?= (int) $ms['active_count'] ?></td>
            <td class="jfn-num text-secondary"><?= (int) $ms['inactive_count'] ?></td>
            <td class="jfn-nowrap text-secondary"><?= esc($ms['last_updated']) ?></td>
            <td class="text-end jfn-nowrap">
              <div class="d-inline-flex align-items-center gap-2">
                <a href="<?= esc($ms['manage_url']) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.dashboard.btn_manage')) ?></a>
                <a href="<?= esc($ms['export_url']) ?>" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Admin.dashboard.export_excel_title', ['label' => $ms['label']]), 'attr') ?>">
                  <i class="bi bi-file-earmark-excel"></i>
                  <span><?= esc(lang('Admin.dashboard.btn_excel')) ?></span>
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 8. Row 4: 2 Kartu Bawah (Distribusi Akun & Keamanan per 9 Peran + 5 Pembaruan Master Terbaru) -->
<section class="row g-3">
  <div class="col-12 col-xl-6">
    <article class="jfn-card h-100 d-flex flex-column gap-3">
      <div class="jfn-card-header mb-0 pb-0 border-0">
        <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.role_dist_title', ['count' => count($roleDistribution)])) ?></h2>
        <a href="<?= site_url('admin/roles') ?>" class="small fw-semibold text-decoration-none ux-c-accent-primary" ><?= esc(lang('Admin.dashboard.manage_levels_link')) ?> &rarr;</a>
      </div>

      <div class="jfn-table-wrap flex-grow-1">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Admin.dashboard.col_role')) ?></th>
              <th class="jfn-num"><?= esc(lang('Admin.dashboard.col_accounts')) ?></th>
              <th><?= esc(lang('Admin.dashboard.col_mfa_status')) ?></th>
              <th class="text-end"><?= esc(lang('Admin.dashboard.col_perms')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roleDistribution as $rd): ?>
              <tr>
                <td class="fw-semibold"><?= esc(ui_role_label((string) $rd['code'], (string) $rd['name'])) ?></td>
                <td class="jfn-num"><?= (int) $rd['total_users'] ?></td>
                <td class="jfn-nowrap">
                  <span class="jfn-chip <?= esc($rd['status_chip']) ?>"><?= esc($rd['status_label']) ?></span>
                </td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= esc($rd['permissions_url']) ?>" class="small fw-semibold text-decoration-none ux-c-accent-primary" ><?= esc(lang('Admin.dashboard.btn_configure')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </article>
  </div>

  <div class="col-12 col-xl-6">
    <article class="jfn-card h-100 d-flex flex-column gap-3">
      <div class="jfn-card-header mb-0 pb-0 border-0">
        <div>
          <h2 class="jfn-h3"><?= esc(lang('Admin.dashboard.recent_activities')) ?></h2>
          <p class="jfn-caption mb-0"><?= esc(lang('Admin.logs.subtitle')) ?></p>
        </div>
        <a href="<?= site_url('admin/logs') ?>" class="small fw-semibold text-decoration-none ux-c-accent-primary" ><?= esc(lang('Admin.dashboard.view_all_logs')) ?> &rarr;</a>
      </div>

      <?php if ($recentActivities === []): ?>
        <div class="jfn-alert jfn-alert-info mb-0"><?= esc(lang('Admin.dashboard.recent_empty')) ?></div>
      <?php else: ?>
        <ul class="adm-activity-list flex-grow-1">
          <?php foreach ($recentActivities as $act): ?>
            <li class="adm-activity-item">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <span class="jfn-mono text-secondary"><?= esc($act['timestamp']) ?></span>
                <span class="jfn-chip <?= esc($act['badge_chip']) ?>"><?= esc($act['badge_label']) ?></span>
              </div>
              <div class="small">
                <strong><?= esc($act['entity_label']) ?></strong>
                <span class="text-secondary"> &bull; <?= esc(lang('Admin.dashboard.by_actor', ['actor' => $act['actor_name']])) ?></span>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </article>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  (function () {
    function bindPillFilter(btnSelector, rowSelector, attrName, filterAttr) {
      const buttons = document.querySelectorAll(btnSelector);
      const rows = document.querySelectorAll(rowSelector);
      buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
          buttons.forEach((b) => b.classList.toggle('is-active', b === btn));
          const target = btn.getAttribute(filterAttr);
          rows.forEach((row) => {
            row.style.display = (target === 'all' || row.getAttribute(attrName) === target) ? '' : 'none';
          });
        });
      });
    }

    bindPillFilter('.action-filter-btn', 'tr[data-action-cat]', 'data-action-cat', 'data-action-filter');
    bindPillFilter('.master-filter-btn', 'tr[data-master-group]', 'data-master-group', 'data-master-filter');
  })();
</script>
<?= $this->endSection() ?>
