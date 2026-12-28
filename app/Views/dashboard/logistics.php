<?php
/**
 * Dashboard Logistik & Pengiriman Surat Jalan (Domain D4)
 * Diselaraskan dengan layout app/Views/dashboard/qc.php
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, int> $kpis
 * @var list<array<string, mixed>> $openSalesOrders
 * @var list<array<string, mixed>> $inTransitDos
 * @var list<array<string, mixed>> $recentDos
 * @var list<array<string, mixed>> $allDos
 */

$kpis            = $kpis ?? [];
$openSalesOrders = $openSalesOrders ?? [];
$inTransitDos    = $inTransitDos ?? [];
$recentDos       = $recentDos ?? [];
$allDos          = $allDos ?? $recentDos;

$totalAll      = (int) ($kpis['total_all'] ?? count($allDos));
$readyCount    = (int) ($kpis['ready_count'] ?? 0);
$transitCount  = (int) ($kpis['transit_count'] ?? count($inTransitDos));
$receivedCount = (int) ($kpis['received_count'] ?? 0);
$openSoCount   = count($openSalesOrders);

$receiveRate = $totalAll > 0 ? round(($receivedCount / $totalAll) * 100, 1) : 0.0;
$readyPct    = $totalAll > 0 ? round(($readyCount / $totalAll) * 100) : 0;
$transitPct  = $totalAll > 0 ? round(($transitCount / $totalAll) * 100) : 0;
$recvPct     = $totalAll > 0 ? max(0, 100 - $readyPct - $transitPct) : 0;

$circumference = 2 * M_PI * 46; // ~289.03
$recvDash      = round(($recvPct / 100) * $circumference, 2);
$transitDash   = round(($transitPct / 100) * $circumference, 2);
$readyDash     = round(($readyPct / 100) * $circumference, 2);
$transitOffset = -$recvDash;
$readyOffset   = -($recvDash + $transitDash);

// Hitung komposisi tipe DO
$typeCounts = ['REGULER' => 0, 'REJECT' => 0, 'PENGGANTI' => 0];
$paidCount  = 0;
$billCount  = 0;
foreach ($allDos as $d) {
    $t = strtoupper((string) ($d['do_type'] ?? 'REGULER'));
    if (! isset($typeCounts[$t])) {
        $t = 'REGULER';
    }
    $typeCounts[$t]++;
    $isBill = in_array($d['is_billable'] ?? false, [true, 't', 1, '1'], true);
    if ($isBill) {
        $billCount++;
        if (strtoupper((string) ($d['payment_status'] ?? '')) === 'LUNAS') {
            $paidCount++;
        }
    }
}
$typeTotal = max(1, array_sum($typeCounts));
$typeItems = [
    ['label' => 'REGULER',   'count' => $typeCounts['REGULER'],   'pct' => (int) round(($typeCounts['REGULER'] / $typeTotal) * 100),   'color' => 'var(--chart-success)'],
    ['label' => 'REJECT',    'count' => $typeCounts['REJECT'],    'pct' => (int) round(($typeCounts['REJECT'] / $typeTotal) * 100),    'color' => 'var(--chart-danger)'],
    ['label' => 'PENGGANTI', 'count' => $typeCounts['PENGGANTI'], 'pct' => (int) round(($typeCounts['PENGGANTI'] / $typeTotal) * 100), 'color' => 'var(--chart-accent)'],
];

// Tren 7 hari terakhir dari data DO riil
$nowWib   = \App\Libraries\AppClock::nowWib();
$dayOrder = [];
for ($i = 6; $i >= 0; $i--) {
    $dt = $nowWib->modify("-{$i} days");
    $key = $dt->format('Y-m-d');
    $dayOrder[$key] = [
        'label'    => $dt->format('d/m'),
        'sent'     => 0,
        'received' => 0,
    ];
}
foreach ($allDos as $d) {
    $dispRaw = (string) ($d['dispatched_at'] ?? ($d['created_at'] ?? ''));
    if ($dispRaw !== '') {
        $k = substr($dispRaw, 0, 10);
        if (isset($dayOrder[$k]) && in_array($d['status'] ?? '', ['Kirim', 'Diterima', 'Siap Kirim'], true)) {
            $dayOrder[$k]['sent']++;
        }
    }
    $rcvRaw = (string) ($d['received_at'] ?? '');
    if ($rcvRaw !== '') {
        $k = substr($rcvRaw, 0, 10);
        if (isset($dayOrder[$k])) {
            $dayOrder[$k]['received']++;
        }
    }
}
$trendMax = 1;
$trendSentSum = 0;
$trendRecvSum = 0;
foreach ($dayOrder as $row) {
    $trendMax = max($trendMax, $row['sent'], $row['received']);
    $trendSentSum += $row['sent'];
    $trendRecvSum += $row['received'];
}

$periodLabel = $nowWib->format('F Y');
$monthId = [
    'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April',
    'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus',
    'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember',
];
$periodLabel = strtr($periodLabel, $monthId);

$progressBars = [
    ['code' => 'REGULER',   'desc' => lang('QualityLogistics.dashboard.log_pb_reguler'),   'pct' => $totalAll > 0 ? round(($typeCounts['REGULER'] / $totalAll) * 100, 1) : 0,   'color' => 'var(--chart-success)'],
    ['code' => 'REJECT',    'desc' => lang('QualityLogistics.dashboard.log_pb_reject'),    'pct' => $totalAll > 0 ? round(($typeCounts['REJECT'] / $totalAll) * 100, 1) : 0,    'color' => 'var(--chart-danger)'],
    ['code' => 'PENGGANTI', 'desc' => lang('QualityLogistics.dashboard.log_pb_pengganti'), 'pct' => $totalAll > 0 ? round(($typeCounts['PENGGANTI'] / $totalAll) * 100, 1) : 0, 'color' => 'var(--chart-accent)'],
    ['code' => 'DITERIMA',  'desc' => lang('QualityLogistics.dashboard.log_pb_diterima'),  'pct' => $receiveRate,                                                                    'color' => 'var(--chart-success)'],
    ['code' => 'LUNAS',     'desc' => lang('QualityLogistics.dashboard.log_pb_lunas'),     'pct' => $billCount > 0 ? round(($paidCount / $billCount) * 100, 1) : 0,              'color' => 'var(--chart-info)'],
];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/qc-dashboard.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Action Header Bar -->
<div class="jfn-page-header">
  <div class="jfn-page-title-wrap">
    <h1 class="jfn-page-title"><?= esc(lang('QualityLogistics.dashboard.log_title')) ?></h1>
    <p class="jfn-page-subtitle">
      <?= esc(lang('QualityLogistics.dashboard.log_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('delivery-orders?tab=history') ?>" class="btn-jfn-secondary">
      <?= esc(lang('QualityLogistics.dashboard.log_btn_history')) ?>
    </a>
    <a href="<?= site_url('delivery-orders?tab=list') ?>" class="btn-jfn-primary">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
        <path d="M12 5v14M5 12h14"/>
      </svg>
      <?= esc(lang('QualityLogistics.dashboard.log_btn_create')) ?>
    </a>
  </div>
</div>

<!-- 2. Row 1 — 4 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.log_kpi_total')) ?></div>
      <div class="jfn-kpi-value"><?= esc(lang('QualityLogistics.dashboard.log_kpi_total_val', ['count' => number_format($totalAll, 0, ',', '.')])) ?></div>
      <div class="jfn-kpi-sub"><?= esc(lang('QualityLogistics.dashboard.log_kpi_total_sub')) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.log_kpi_rate')) ?></div>
      <div class="jfn-kpi-value text-success"><?= number_format($receiveRate, 1, ',', '.') ?>%</div>
      <div class="jfn-kpi-sub"><?= esc(lang('QualityLogistics.dashboard.log_kpi_rate_sub', ['received' => number_format($receivedCount, 0, ',', '.'), 'total' => number_format($totalAll, 0, ',', '.')])) ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.log_kpi_active')) ?></div>
      <div class="jfn-kpi-value"><?= esc(lang('QualityLogistics.dashboard.log_kpi_total_val', ['count' => number_format($readyCount + $transitCount, 0, ',', '.')])) ?></div>
      <div class="mt-1">
        <span class="jfn-chip-warning"><?= esc(lang('QualityLogistics.dashboard.log_kpi_active_sub', ['ready' => $readyCount, 'transit' => $transitCount])) ?></span>
      </div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-label"><?= esc(lang('QualityLogistics.dashboard.log_kpi_open_so')) ?></div>
      <div class="jfn-kpi-value"><?= esc(lang('QualityLogistics.dashboard.log_kpi_open_so_val', ['count' => number_format($openSoCount, 0, ',', '.')])) ?></div>
      <div class="jfn-kpi-sub"><?= esc(lang('QualityLogistics.dashboard.log_kpi_open_so_sub')) ?></div>
    </div>
  </div>
</div>

<!-- 3. Row 2 — Analytical Charts -->
<div class="row g-3 mb-4">
  <!-- Left Card: Grouped Vertical Bar Chart -->
  <div class="col-xl-7">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div>
        <h2 class="h6 fw-semibold mb-1"><?= esc(lang('QualityLogistics.dashboard.log_trend_title')) ?></h2>
        <p class="text-muted small mb-0">
          <?= esc(lang('QualityLogistics.dashboard.log_trend_subtitle', ['sent' => $trendSentSum, 'received' => $trendRecvSum])) ?>
        </p>
      </div>

      <div class="d-flex align-items-center gap-4 small text-muted">
        <span class="d-inline-flex align-items-center gap-2">
          <span class="qcd-legend-dot ux-bg-jfn-blue-border" ></span>
          <span><?= esc(lang('QualityLogistics.dashboard.log_legend_sent')) ?></span>
        </span>
        <span class="d-inline-flex align-items-center gap-2">
          <span class="qcd-legend-dot ux-bg-chart-success-5712f" ></span>
          <span><?= esc(lang('QualityLogistics.dashboard.log_legend_received')) ?></span>
        </span>
      </div>

      <div class="w-100 overflow-hidden">
        <svg viewBox="0 0 600 214" class="w-100 h-auto d-block" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.log_trend_svg_aria'), 'attr') ?>">
          <?php
          $chartTop    = 18;
          $chartBottom = 178;
          $chartHeight = $chartBottom - $chartTop;
          $gridSteps   = 4;
          for ($g = 0; $g <= $gridSteps; $g++) {
              $y = $chartBottom - ($chartHeight * ($g / $gridSteps));
              $labelVal = (int) round($trendMax * ($g / $gridSteps));
              echo '<line x1="36" y1="' . round($y, 1) . '" x2="584" y2="' . round($y, 1) . '" class="ux-stroke-track" stroke-width="1" />';
              echo '<text x="28" y="' . round($y + 4, 1) . '" text-anchor="end" font-size="10.5" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif">' . $labelVal . '</text>';
          }
          $slotW = (584 - 46) / 7;
          $idx = 0;
          foreach ($dayOrder as $dRow) {
              $cx = 46 + ($idx * $slotW) + ($slotW / 2);
              $hSent = $trendMax > 0 ? ($dRow['sent'] / $trendMax) * $chartHeight : 0;
              $hRecv = $trendMax > 0 ? ($dRow['received'] / $trendMax) * $chartHeight : 0;
              $ySent = $chartBottom - $hSent;
              $yRecv = $chartBottom - $hRecv;
              echo '<rect x="' . round($cx - 16, 1) . '" y="' . round($ySent, 1) . '" width="14" height="' . round(max(2, $hSent), 1) . '" rx="3" class="ux-fill-info" />';
              echo '<rect x="' . round($cx + 2, 1) . '" y="' . round($yRecv, 1) . '" width="14" height="' . round(max(2, $hRecv), 1) . '" rx="3" class="ux-fill-success" />';
              echo '<text x="' . round($cx, 1) . '" y="198" text-anchor="middle" font-size="11" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif">' . esc($dRow['label']) . '</text>';
              $idx++;
          }
          ?>
        </svg>
      </div>
    </div>
  </div>

  <!-- Right Card: Dual Visual Card -->
  <div class="col-xl-5">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.log_proportion_title')) ?></h2>

      <!-- Top Section: DO Status Donut + Legend -->
      <div>
        <div class="fw-semibold small text-dark mb-2"><?= esc(lang('QualityLogistics.dashboard.log_status_period_title', ['period' => $periodLabel])) ?></div>
        <div class="d-flex align-items-center gap-4">
          <svg width="128" height="128" viewBox="0 0 128 128" class="flex-shrink-0" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.log_donut_aria'), 'attr') ?>">
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-track" stroke-width="18"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-success" stroke-width="18"
                    stroke-dasharray="<?= $recvDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="0" transform="rotate(-90 64 64)"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-info" stroke-width="18"
                    stroke-dasharray="<?= $transitDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="<?= $transitOffset ?>" transform="rotate(-90 64 64)"></circle>
            <circle cx="64" cy="64" r="46" fill="none" class="ux-stroke-accent-soft" stroke-width="18"
                    stroke-dasharray="<?= $readyDash ?> <?= round($circumference, 2) ?>"
                    stroke-dashoffset="<?= $readyOffset ?>" transform="rotate(-90 64 64)"></circle>
            <text x="64" y="62" text-anchor="middle" font-size="20" font-weight="700" class="ux-fill-text" font-family="Plus Jakarta Sans, sans-serif"><?= $totalAll ?></text>
            <text x="64" y="77" text-anchor="middle" font-size="11" class="ux-fill-muted" font-family="Plus Jakarta Sans, sans-serif"><?= esc(lang('QualityLogistics.dashboard.log_total_do_label')) ?></text>
          </svg>

          <div class="flex-grow-1 d-flex flex-column gap-2 small">
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-chart-success-5712f" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.log_status_received')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= esc(lang('QualityLogistics.dashboard.log_do_pct', ['count' => $receivedCount, 'pct' => $recvPct])) ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-jfn-blue-border" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.log_status_transit')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= esc(lang('QualityLogistics.dashboard.log_do_pct', ['count' => $transitCount, 'pct' => $transitPct])) ?></span>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="d-inline-flex align-items-center gap-2 text-muted">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-bg-accent-primary-4f6e0" ></span>
                <span><?= esc(lang('QualityLogistics.dashboard.log_status_ready')) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= esc(lang('QualityLogistics.dashboard.log_do_pct', ['count' => $readyCount, 'pct' => $readyPct])) ?></span>
            </div>
          </div>
        </div>
      </div>

      <hr class="my-1">

      <!-- Bottom Section: DO Types Stacked Bar -->
      <div>
        <div class="fw-semibold small text-dark mb-2"><?= esc(lang('QualityLogistics.dashboard.log_type_comp_title', ['count' => $totalAll])) ?></div>
        <?php if ($totalAll === 0): ?>
          <div class="small text-muted py-2"><?= esc(lang('QualityLogistics.dashboard.log_type_empty')) ?></div>
        <?php else: ?>
          <div class="qcd-stacked-bar mb-2" role="img" aria-label="<?= esc(lang('QualityLogistics.dashboard.log_type_bar_aria'), 'attr') ?>">
            <?php foreach ($typeItems as $tItem): ?>
              <?php if ($tItem['pct'] > 0): ?>
                <div class="ux-dyn-width ux-dyn-background" style="--u-width:<?= (float) $tItem['pct'] ?>%; --u-background:<?= esc($tItem['color']) ?>"></div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
          <div class="row g-2 small">
            <?php foreach ($typeItems as $tItem): ?>
              <div class="col-4 d-flex align-items-center gap-2">
                <span class="qcd-legend-dot qcd-legend-dot--circle ux-dyn-background" style="--u-background:<?= esc($tItem['color']) ?>"></span>
                <div class="text-truncate">
                  <div class="text-muted text-truncate ux-fs-11-5px" ><?= esc($tItem['label']) ?></div>
                  <div class="fw-semibold text-dark"><?= (int) $tItem['pct'] ?>%</div>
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
  <!-- Left Card: Antrean Operasional Logistik -->
  <div class="col-xl-6">
    <div class="jfn-card h-100 d-flex flex-column gap-3">
      <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.log_queues_title')) ?></h2>
      <div class="d-flex flex-column gap-2">
        <a href="<?= site_url('delivery-orders?tab=list') ?>" class="qcd-queue-link">
          <span><?= esc(lang('QualityLogistics.dashboard.log_queue_open_so', ['count' => $openSoCount])) ?></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </a>
        <a href="<?= site_url('delivery-orders?tab=history') ?>" class="qcd-queue-link">
          <span><?= esc(lang('QualityLogistics.dashboard.log_queue_ready', ['count' => $readyCount])) ?></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </a>
        <a href="<?= site_url('delivery-orders?tab=confirm') ?>" class="qcd-queue-link">
          <span><?= esc(lang('QualityLogistics.dashboard.log_queue_transit', ['count' => $transitCount])) ?></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </a>
      </div>
    </div>
  </div>

  <!-- Right Card: Distribusi Pengiriman & Pembayaran -->
  <div class="col-xl-6">
    <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.dashboard.log_dist_title')) ?></h2>
        <span class="jfn-chip-info"><?= esc(lang('QualityLogistics.dashboard.log_dist_badge', ['rate' => number_format($receiveRate, 1, ',', '.')])) ?></span>
      </div>

      <div class="d-flex flex-column gap-2">
        <?php foreach ($progressBars as $pb): ?>
          <div>
            <div class="d-flex justify-content-between align-items-center gap-2 small mb-1">
              <span class="text-truncate">
                <strong class="font-monospace text-dark"><?= esc($pb['code']) ?></strong>
                <span class="text-muted">&bull; <?= esc($pb['desc']) ?></span>
              </span>
              <span class="fw-semibold text-dark text-nowrap"><?= number_format((float) $pb['pct'], 1, ',', '.') ?>%</span>
            </div>
            <div class="qcd-progress-track">
              <div class="qcd-progress-fill ux-dyn-width ux-dyn-background" style="--u-width:<?= (float) $pb['pct'] ?>%; --u-background:<?= esc($pb['color']) ?>"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="qcd-summary-strip">
        <span><strong class="font-monospace">REGULER:</strong> <span class="text-muted"><?= esc(lang('QualityLogistics.dashboard.log_strip_unit', ['count' => $typeCounts['REGULER']])) ?></span></span>
        <span><strong class="font-monospace">REJECT:</strong> <span class="text-muted"><?= esc(lang('QualityLogistics.dashboard.log_strip_unit', ['count' => $typeCounts['REJECT']])) ?></span></span>
        <span><strong class="font-monospace">PENGGANTI:</strong> <span class="text-muted"><?= esc(lang('QualityLogistics.dashboard.log_strip_unit', ['count' => $typeCounts['PENGGANTI']])) ?></span></span>
        <span><strong class="font-monospace">LUNAS:</strong> <span class="text-muted"><?= $paidCount ?>/<?= $billCount ?></span></span>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
