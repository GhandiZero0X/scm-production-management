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
    ? 'Termasuk ' . implode(', ', array_slice($unitKpi['sales_unit_names'], 0, 4))
    : (($unitKpi['conversion_active_count'] ?? 0) . ' konversi satuan aktif');

$fmtRp = static fn(mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Dashboard Admin Master Data</h1>
    <p class="jfn-caption mt-1 mb-0">
      Pemantauan kelengkapan data master, keamanan akun pengguna, dan pembaruan referensi perusahaan
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
      <i class="bi bi-shield-check"></i>
      <span>Atur Hak Akses</span>
    </a>
    <a href="<?= site_url('admin/users/create') ?>" class="btn-jfn-primary">
      <i class="bi bi-plus-lg"></i>
      <span>Tambah Pengguna</span>
    </a>
  </div>
</div>

<!-- 2. Row 1: 4 KPI Cards (Real-time DB) -->
<section aria-label="Ringkasan Master Data" class="row g-3">
  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--green h-100">
      <div class="jfn-kpi-title">Total Pengguna Aktif</div>
      <div class="jfn-kpi-value"><?= (int) ($userKpi['active_count'] ?? 0) ?> Akun</div>
      <div class="jfn-kpi-caption">
        <?= (int) ($userKpi['mfa_active_count'] ?? 0) ?> MFA Aktif &bull; <?= (int) ($userKpi['pending_pin_count'] ?? 0) ?> Belum Set PIN
      </div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--gold h-100">
      <div class="jfn-kpi-title">Master Item Terpadu</div>
      <div class="jfn-kpi-value"><?= (int) ($itemKpi['active_count'] ?? 0) ?> Item</div>
      <div class="jfn-kpi-caption">
        <?= (int) ($itemKpi['fg_count'] ?? 0) ?> FG &bull; <?= (int) ($itemKpi['rm_count'] ?? 0) ?> RM &bull; <?= (int) ($itemKpi['jasa_count'] ?? 0) ?> Jasa &bull; <?= (int) ($itemKpi['qc_consumable_count'] ?? 0) ?> QC
      </div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--blue h-100">
      <div class="jfn-kpi-title">Master Satuan</div>
      <div class="jfn-kpi-value"><?= (int) ($unitKpi['active_count'] ?? 0) ?> Satuan</div>
      <div class="jfn-kpi-caption"><?= esc($salesUnitsText) ?></div>
    </article>
  </div>

  <div class="col-12 col-md-6 col-xl-3">
    <article class="jfn-kpi-card jfn-kpi-card--amber h-100">
      <div class="jfn-kpi-title">Master Parameter QC</div>
      <div class="jfn-kpi-value"><?= (int) ($qcKpi['active_count'] ?? 0) ?> Parameter</div>
      <div class="jfn-kpi-caption">
        <?= (int) ($qcKpi['wo_line_count'] ?? 0) ?> Parameter Lini WO &bull; <?= (int) ($qcKpi['final_ir_count'] ?? 0) ?> QC Akhir
      </div>
    </article>
  </div>
</section>

<!-- 3. Pintasan Akses Cepat Pengelolaan Master -->
<section aria-label="Akses Cepat Pengelolaan Master" class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Akses Cepat Pengelolaan Master</h2>
      <p class="jfn-caption mb-0">Pintasan langsung ke seluruh modul master data terpadu dan jejak audit</p>
    </div>
  </div>

  <?php
  $quickLinks = [
      ['url' => 'admin/users/create',      'icon' => 'bi-person-plus',    'title' => '+ Tambah Pengguna',            'desc' => 'Buat akun & peran pengguna baru'],
      ['url' => 'admin/roles',             'icon' => 'bi-shield-lock',    'title' => 'Level & Hak Akses',            'desc' => 'Atur izin 9 peran internal'],
      ['url' => 'admin/units',             'icon' => 'bi-rulers',         'title' => 'Master Satuan (UoM)',          'desc' => 'Kelola satuan dasar & jual'],
      ['url' => 'admin/customers/create',  'icon' => 'bi-shop',           'title' => '+ Tambah Customer',            'desc' => 'Pelanggan & alamat kirim'],
      ['url' => 'admin/items/create',      'icon' => 'bi-box-seam',       'title' => '+ Tambah Item',                'desc' => 'FG, RM, Jasa Utilitas, & QC'],
      ['url' => 'admin/unit-conversions',  'icon' => 'bi-arrow-left-right','title' => 'Konversi Satuan Jual FG',     'desc' => 'Atur Pack, Dus, Karton, & Pallet'],
      ['url' => 'master/selling-prices',   'icon' => 'bi-graph-up-arrow', 'title' => 'Margin Jual Standar',          'desc' => 'Atur margin standar produk FG'],
      ['url' => 'master/reject-prices',    'icon' => 'bi-tag',            'title' => 'Harga Khusus Reject',          'desc' => 'Tarif jual barang reject per PCS'],
      ['url' => 'master/discount-schemes', 'icon' => 'bi-percent',        'title' => 'Skema Diskon Bertingkat',      'desc' => 'Tier diskon & margin minimum'],
      ['url' => 'master/warehouses',       'icon' => 'bi-building',       'title' => 'Gudang & Lokasi Rak',          'desc' => 'WH-RM, WH-PROD, WH-FG, WH-DEFECT'],
      ['url' => 'master/standard-costs',   'icon' => 'bi-cash-coin',      'title' => 'Harga Standar Item (RM & Jasa)','desc' => 'Tarif standar bahan & utilitas'],
      ['url' => 'qc/parameters',           'icon' => 'bi-clipboard-check','title' => 'Master Parameter QC',          'desc' => 'Standar uji L1–L3 & Final IR'],
      ['url' => 'admin/logs',              'icon' => 'bi-clock-history',  'title' => 'Buka Master Log Activity',     'desc' => 'Jejak audit & keamanan akun'],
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
<section aria-label="Grafik Keamanan Akun dan Sebaran Hak Akses" class="row g-3">
  <div class="col-12 col-xl-4">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3">Status Keamanan Akun</h2>
        <p class="jfn-caption mb-0">
          Proporsi aktivasi MFA Hybrid dari <?= (int) ($donut['total'] ?? 0) ?> pengguna terdaftar
        </p>
      </div>

      <div class="adm-donut-wrap">
        <svg viewBox="0 0 164 164" width="164" height="164" style="transform: rotate(-90deg);" role="img"
          aria-label="Donut status keamanan akun">
          <circle cx="82" cy="82" r="60" fill="none" stroke="#F6F4EF" stroke-width="22"></circle>
          <?php if (($donut['mfa_active_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" stroke="#15803D" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['mfa_active_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="0"></circle>
          <?php endif; ?>
          <?php if (($donut['first_login_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" stroke="#1D4ED8" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['first_login_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="<?= esc((string) ($donut['first_login_offset'] ?? 0)) ?>"></circle>
          <?php endif; ?>
          <?php if (($donut['inactive_locked_len'] ?? 0) > 0): ?>
            <circle cx="82" cy="82" r="60" fill="none" stroke="#B91C1C" stroke-width="22"
              stroke-dasharray="<?= esc((string) $donut['inactive_locked_len']) ?> <?= esc((string) ($donut['circumference'] ?? 376.99)) ?>"
              stroke-dashoffset="<?= esc((string) ($donut['inactive_locked_offset'] ?? 0)) ?>"></circle>
          <?php endif; ?>
        </svg>
        <div class="adm-donut-center">
          <span class="fs-3 fw-bold lh-1"><?= (int) ($donut['total'] ?? 0) ?></span>
          <span class="jfn-caption">Total Akun</span>
        </div>
      </div>

      <ul class="list-unstyled mb-0 pt-3 border-top d-flex flex-column gap-2">
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot" style="background-color:#15803D;"></span>
            <span>MFA Aktif</span>
          </span>
          <span class="fw-semibold jfn-num"><?= (int) ($donut['mfa_active'] ?? 0) ?> Akun (<?= esc((string) ($donut['mfa_active_pct'] ?? 0)) ?>%)</span>
        </li>
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot" style="background-color:#1D4ED8;"></span>
            <span>Login Pertama (Belum Set PIN)</span>
          </span>
          <span class="fw-semibold jfn-num"><?= (int) ($donut['first_login'] ?? 0) ?> Akun (<?= esc((string) ($donut['first_login_pct'] ?? 0)) ?>%)</span>
        </li>
        <li class="d-flex align-items-center justify-content-between gap-2 small">
          <span class="d-flex align-items-center gap-2">
            <span class="adm-dot" style="background-color:#B91C1C;"></span>
            <span>Nonaktif / Terkunci</span>
          </span>
          <span class="fw-semibold jfn-num"><?= (int) ($donut['inactive_locked'] ?? 0) ?> Akun (<?= esc((string) ($donut['inactive_locked_pct'] ?? 0)) ?>%)</span>
        </li>
      </ul>
    </article>
  </div>

  <div class="col-12 col-xl-8">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
        <div>
          <h2 class="jfn-h3">Sebaran Hak Akses per Peran</h2>
          <p class="jfn-caption mb-0">
            Jumlah izin aktif pada <?= count($rolePerms['roles'] ?? []) ?> level peran internal (dari <?= (int) ($rolePerms['total_permissions'] ?? 0) ?> total izin)
          </p>
        </div>
        <span class="jfn-chip jfn-chip-gray">Skala: 0–<?= (int) ($rolePerms['total_permissions'] ?? 0) ?> Izin</span>
      </div>

      <div class="d-flex flex-column gap-3 my-auto">
        <?php foreach (($rolePerms['roles'] ?? []) as $rp): ?>
          <?php
          $barColor = match ($rp['code']) {
              'admin_master' => '#E07A15',
              'manajemen'    => '#64748B',
              default        => '#F9B115',
          };
          ?>
          <div class="row g-2 align-items-center">
            <div class="col-5 col-sm-4 col-md-3 small fw-semibold text-truncate" title="<?= esc($rp['name']) ?>">
              <?= esc($rp['name']) ?>
            </div>
            <div class="col-5 col-sm-6 col-md-7">
              <div class="adm-progress-track">
                <div class="adm-progress-fill" style="width: <?= esc((string) $rp['width_pct']) ?>%; background-color: <?= $barColor ?>;"></div>
              </div>
            </div>
            <div class="col-2 text-end small fw-semibold jfn-num">
              <?= (int) $rp['perm_count'] ?> Izin
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
  </div>
</section>

<!-- 5. Row 3: Struktur Estimasi HPP vs Harga Jual FG & Komposisi Item + Lokasi Rak per 4 Gudang -->
<section aria-label="Grafik Struktur Harga, Komposisi Item, dan Gudang" class="row g-3">
  <div class="col-12 col-xl-7">
    <article class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3">Struktur Estimasi HPP vs Harga Jual (FG)</h2>
        <p class="jfn-caption mb-0">
          Perbandingan Material BOM, Overhead Utilitas, Floor Price, Harga Normal, &amp; Harga Reject per PCS
        </p>
      </div>

      <div class="d-flex flex-wrap align-items-center gap-3 jfn-caption">
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch" style="background-color:#E07A15;"></span> Material BOM</span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch" style="background-color:#F9B115;"></span> Overhead L1–L3</span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch" style="background-color:#15803D;"></span> Harga Jual Normal</span>
        <span class="d-inline-flex align-items-center gap-1"><span class="adm-swatch" style="background-color:#64748B;"></span> Harga Reject</span>
        <span class="d-inline-flex align-items-center gap-1">
          <span style="width:16px;border-top:2px dashed #E07A15;display:inline-block;"></span> Floor Price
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
        <div class="jfn-alert jfn-alert-info mb-0">Belum ada item Barang Jadi (FG) aktif untuk ditampilkan.</div>
      <?php else: ?>
        <div class="w-100 overflow-x-auto pb-2">
          <svg viewBox="0 0 <?= $svgWidth ?> <?= $svgHeight ?>" width="<?= $svgWidth ?>" height="<?= $svgHeight ?>" style="display: block; min-width: 100%; height: auto;" role="img" aria-label="Grafik perbandingan struktur HPP dan harga jual FG">
            <?php for ($g = 0; $g <= 4; $g++): ?>
              <?php
              $gy    = $baseY - ($g * 40);
              $gVal  = $g * $gridStep;
              $stroke = $g === 0 ? '#D9D5CE' : '#E9E6E0';
              ?>
              <line x1="<?= $plotLeft ?>" y1="<?= $gy ?>" x2="<?= $plotRight ?>" y2="<?= $gy ?>" stroke="<?= $stroke ?>" stroke-width="1"></line>
              <text x="<?= $plotLeft - 8 ?>" y="<?= $gy + 4 ?>" fill="#6B645C" font-family="Plus Jakarta Sans, sans-serif" font-size="11" text-anchor="end">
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
                  stroke="#E07A15" stroke-width="1.5" stroke-dasharray="4 3"></line>
              <?php endif; ?>

              <!-- Bar 1: Material BOM + Overhead -->
              <?php if ($matH > 0): ?>
                <rect x="<?= round($bar1X, 1) ?>" y="<?= round($baseY - $matH, 1) ?>" width="<?= $barW ?>" height="<?= round($matH, 1) ?>" fill="#E07A15" rx="2"></rect>
              <?php endif; ?>
              <?php if ($ovhH > 0): ?>
                <rect x="<?= round($bar1X, 1) ?>" y="<?= round($hppTop, 1) ?>" width="<?= $barW ?>" height="<?= round($ovhH, 1) ?>" fill="#F9B115" rx="2"></rect>
              <?php endif; ?>
              <text x="<?= round($bar1X + $barW / 2, 1) ?>" y="<?= round(max(14, $hppTop - 6), 1) ?>" fill="#2B2622"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="600" text-anchor="middle"
                paint-order="stroke" stroke="#FFFFFF" stroke-width="4" stroke-linejoin="round">
                <?= esc($fg['has_bom'] ? $fmtRp($hppVal) : 'No BOM') ?>
              </text>

              <!-- Bar 2: Harga Normal -->
              <?php if ($normH > 0): ?>
                <rect x="<?= round($bar2X, 1) ?>" y="<?= round($baseY - $normH, 1) ?>" width="<?= $barW ?>" height="<?= round($normH, 1) ?>" fill="#15803D" rx="3"></rect>
              <?php endif; ?>
              <text x="<?= round($bar2X + $barW / 2, 1) ?>" y="<?= round(max(24, $baseY - $normH - 6), 1) ?>" fill="#15803D"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="700" text-anchor="middle"
                paint-order="stroke" stroke="#FFFFFF" stroke-width="4" stroke-linejoin="round">
                <?= esc($fg['margin_pct'] !== null && $fg['has_bom'] ? $fmtRp($normVal) : '-') ?>
              </text>
              <?php if ($fg['margin_pct'] !== null): ?>
                <text x="<?= round($bar2X + $barW / 2, 1) ?>" y="<?= round(max(12, $baseY - $normH - 19), 1) ?>" fill="#6B645C"
                  font-family="Plus Jakarta Sans, sans-serif" font-size="9.5" text-anchor="middle">
                  (<?= esc(rtrim(rtrim((string) $fg['margin_pct'], '0'), '.')) ?>%)
                </text>
              <?php endif; ?>

              <!-- Bar 3: Harga Reject -->
              <?php if ($rejH > 0): ?>
                <rect x="<?= round($bar3X, 1) ?>" y="<?= round($baseY - $rejH, 1) ?>" width="<?= $barW ?>" height="<?= round($rejH, 1) ?>" fill="#64748B" rx="3"></rect>
              <?php endif; ?>
              <text x="<?= round($bar3X + $barW / 2, 1) ?>" y="<?= round(max(14, $baseY - $rejH - 6), 1) ?>" fill="#334155"
                font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" font-weight="600" text-anchor="middle"
                paint-order="stroke" stroke="#FFFFFF" stroke-width="4" stroke-linejoin="round">
                <?= esc($rejVal > 0 ? $fmtRp($rejVal) : '-') ?>
              </text>

              <!-- X-axis Labels -->
              <text x="<?= round($centerX, 1) ?>" y="226" fill="#2B2622" font-family="Plus Jakarta Sans, sans-serif" font-size="11.5" font-weight="600" text-anchor="middle">
                <?= esc($fg['item_code']) ?>
              </text>
              <text x="<?= round($centerX, 1) ?>" y="242" fill="#6B645C" font-family="Plus Jakarta Sans, sans-serif" font-size="10.5" text-anchor="middle">
                Floor: <?= esc($floorVal > 0 ? $fmtRp($floorVal) : '-') ?>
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
        <h2 class="jfn-h3">Komposisi Item &amp; Lokasi Gudang</h2>
        <p class="jfn-caption mb-0">
          Proporsi <?= (int) ($itemComp['total'] ?? 0) ?> item aktif dan sebaran <?= (int) ($whLocs['total_locations'] ?? 0) ?> lokasi rak pada <?= (int) ($whLocs['total_warehouses'] ?? 0) ?> gudang
        </p>
      </div>

      <div class="d-flex flex-column gap-2">
        <div class="d-flex align-items-center justify-content-between small">
          <span class="fw-semibold">Komposisi Master Item</span>
          <span class="jfn-caption jfn-num">Total: <?= (int) ($itemComp['total'] ?? 0) ?> Item</span>
        </div>
        <div class="adm-segmented-track">
          <div style="width: <?= esc((string) ($itemComp['fg_pct'] ?? 0)) ?>%; background-color:#E07A15;" title="Barang Jadi (FG): <?= (int) ($itemComp['fg'] ?? 0) ?>"></div>
          <div style="width: <?= esc((string) ($itemComp['rm_pct'] ?? 0)) ?>%; background-color:#F9B115;" title="Bahan Baku (RM): <?= (int) ($itemComp['rm'] ?? 0) ?>"></div>
          <div style="width: <?= esc((string) ($itemComp['jasa_pct'] ?? 0)) ?>%; background-color:#15803D;" title="Jasa Utilitas (JASA): <?= (int) ($itemComp['jasa'] ?? 0) ?>"></div>
          <div style="width: <?= esc((string) ($itemComp['qc_pct'] ?? 0)) ?>%; background-color:#1D4ED8;" title="Perlengkapan QC: <?= (int) ($itemComp['qc'] ?? 0) ?>"></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 small">
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot" style="background-color:#E07A15;"></span> FG: <strong><?= (int) ($itemComp['fg'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot" style="background-color:#F9B115;"></span> RM: <strong><?= (int) ($itemComp['rm'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot" style="background-color:#15803D;"></span> Jasa: <strong><?= (int) ($itemComp['jasa'] ?? 0) ?></strong></span>
          <span class="d-inline-flex align-items-center gap-1"><span class="adm-dot" style="background-color:#1D4ED8;"></span> QC: <strong><?= (int) ($itemComp['qc'] ?? 0) ?></strong></span>
        </div>
      </div>

      <hr class="my-1">

      <div class="d-flex flex-column gap-2 my-auto">
        <div class="d-flex align-items-center justify-content-between small">
          <span class="fw-semibold">Lokasi Rak per Gudang</span>
          <span class="jfn-caption jfn-num"><?= (int) ($whLocs['total_warehouses'] ?? 0) ?> Gudang &bull; <?= (int) ($whLocs['total_locations'] ?? 0) ?> Lokasi</span>
        </div>

        <?php foreach (($whLocs['warehouses'] ?? []) as $wh): ?>
          <div class="row g-2 align-items-center">
            <div class="col-5 small text-truncate" title="<?= esc($wh['code'] . ' — ' . $wh['name']) ?>">
              <strong><?= esc($wh['code']) ?></strong> &bull; <?= esc($wh['name']) ?>
            </div>
            <div class="col-5">
              <div class="adm-progress-track">
                <div class="adm-progress-fill" style="width: <?= esc((string) $wh['width_pct']) ?>%; background-color: <?= esc($wh['color']) ?>;"></div>
              </div>
            </div>
            <div class="col-2 text-end small fw-semibold jfn-num">
              <?= (int) $wh['location_count'] ?> Rak
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
  </div>
</section>

<!-- 6. Tabel "Perlu Tindakan Admin" -->
<section aria-label="Perlu Tindakan Admin" class="jfn-card">
  <div class="jfn-card-header">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h2 class="jfn-h3">Perlu Tindakan Admin</h2>
      <?php if (($actionData['total'] ?? 0) > 0): ?>
        <span class="jfn-chip jfn-chip-amber"><?= (int) $actionData['total'] ?> Perlu Ditindaklanjuti</span>
      <?php else: ?>
        <span class="jfn-chip jfn-chip-green">Semua Lengkap &amp; Aman</span>
      <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="Filter Tindakan Admin">
      <button type="button" data-action-filter="all" class="adm-filter-pill action-filter-btn is-active">
        Semua (<?= (int) ($actionData['total'] ?? 0) ?>)
      </button>
      <button type="button" data-action-filter="master" class="adm-filter-pill action-filter-btn">
        Kelengkapan Master (<?= (int) ($actionData['master_count'] ?? 0) ?>)
      </button>
      <button type="button" data-action-filter="security" class="adm-filter-pill action-filter-btn">
        Keamanan Akun (<?= (int) ($actionData['security_count'] ?? 0) ?>)
      </button>
    </div>
  </div>

  <?php if (($actionData['items'] ?? []) === []): ?>
    <div class="jfn-alert jfn-alert-success mb-0">
      Seluruh data master utama (Margin FG, Harga Standar RM/Jasa) sudah lengkap dan tidak ada akun terkunci atau tertunda.
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Kategori</th>
            <th>Data / Akun Terkait</th>
            <th>Keterangan Kendala</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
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
<section aria-label="Ringkasan dan Ekspor Data Master" class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Ringkasan &amp; Ekspor Data Master</h2>
      <p class="jfn-caption mb-0">
        Rekap jumlah data aktif/nonaktif seluruh kelompok master beserta pintasan kelola dan unduh Excel
      </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="Filter Kelompok Data Master">
      <button type="button" data-master-filter="all" class="adm-filter-pill master-filter-btn is-active">Semua</button>
      <button type="button" data-master-filter="akses" class="adm-filter-pill master-filter-btn">Akses</button>
      <button type="button" data-master-filter="inti" class="adm-filter-pill master-filter-btn">Data Inti</button>
      <button type="button" data-master-filter="harga" class="adm-filter-pill master-filter-btn">Harga &amp; Diskon</button>
      <button type="button" data-master-filter="operasional" class="adm-filter-pill master-filter-btn">Operasional</button>
    </div>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th>Jenis Data Master</th>
          <th>Kelompok</th>
          <th class="jfn-num">Aktif</th>
          <th class="jfn-num">Nonaktif</th>
          <th>Pembaruan Terakhir</th>
          <th class="text-end">Aksi</th>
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
                <a href="<?= esc($ms['manage_url']) ?>" class="btn-jfn-secondary btn-jfn-sm">Kelola</a>
                <a href="<?= esc($ms['export_url']) ?>" class="btn-jfn-secondary btn-jfn-sm" title="Export Excel <?= esc($ms['label']) ?>">
                  <i class="bi bi-file-earmark-excel"></i>
                  <span>Excel</span>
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
        <h2 class="jfn-h3">Distribusi Akun &amp; Keamanan (<?= count($roleDistribution) ?> Peran)</h2>
        <a href="<?= site_url('admin/roles') ?>" class="small fw-semibold text-decoration-none" style="color: #B45309;">Kelola Level &rarr;</a>
      </div>

      <div class="jfn-table-wrap flex-grow-1">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Peran</th>
              <th class="jfn-num">Akun</th>
              <th>Status MFA</th>
              <th class="text-end">Izin</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roleDistribution as $rd): ?>
              <tr>
                <td class="fw-semibold"><?= esc($rd['name']) ?></td>
                <td class="jfn-num"><?= (int) $rd['total_users'] ?></td>
                <td class="jfn-nowrap">
                  <span class="jfn-chip <?= esc($rd['status_chip']) ?>"><?= esc($rd['status_label']) ?></span>
                </td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= esc($rd['permissions_url']) ?>" class="small fw-semibold text-decoration-none" style="color: #B45309;">Atur</a>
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
          <h2 class="jfn-h3">Pembaruan Master Terbaru</h2>
          <p class="jfn-caption mb-0">5 aktivitas master &amp; ekspor terbaru dari Master Log Activity</p>
        </div>
        <a href="<?= site_url('admin/logs') ?>" class="small fw-semibold text-decoration-none" style="color: #B45309;">Lihat Log &rarr;</a>
      </div>

      <?php if ($recentActivities === []): ?>
        <div class="jfn-alert jfn-alert-info mb-0">Belum ada catatan aktivitas master yang terekam.</div>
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
                <span class="text-secondary"> &bull; oleh <?= esc($act['actor_name']) ?></span>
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
