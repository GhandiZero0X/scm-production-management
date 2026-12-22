<?php
/**
 * Dashboard produksi (Domain D3)
 * Lokasi: app/Views/dashboard/production.php
 */

$kpis         = $dashboard['kpis'] ?? [];
$yieldSummary = $dashboard['yield_summary'] ?? ['qty_good' => 0, 'qty_reject' => 0, 'qty_rework' => 0, 'yield_pct' => 0];
$achievements = $dashboard['achievements'] ?? [];
$activePros   = $dashboard['active_pros'] ?? [];
$spbbLanjutan = $dashboard['spbb_lanjutan'] ?? [];
$openSos      = $dashboard['open_sales_orders'] ?? [];

$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');

$yGood   = (float) ($yieldSummary['qty_good'] ?? 0);
$yRework = (float) ($yieldSummary['qty_rework'] ?? 0);
$yReject = (float) ($yieldSummary['qty_reject'] ?? 0);
$yTotal  = $yGood + $yRework + $yReject;
$yGoodPct   = $yTotal > 0 ? round(($yGood / $yTotal) * 100, 1) : 0.0;
$yReworkPct = $yTotal > 0 ? round(($yRework / $yTotal) * 100, 1) : 0.0;
$yRejectPct = $yTotal > 0 ? round(($yReject / $yTotal) * 100, 1) : 0.0;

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
    <h1 class="jfn-h1">Dashboard Produksi</h1>
  </div>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-secondary">Master BOM</a><?php endif; ?>
    <?php if (! empty($canProductionManage)): ?><a href="<?= site_url('production/work-orders') ?>" class="btn-jfn-primary">Daftar Work Order</a><?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards (tanpa harga / HPP, dapat diklik) -->
<div class="d3-kpi-grid" data-live-refresh-zone="d3-prod-dash-kpi" data-live-domain="D3">
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=In+Progress') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title">Siap Dikerjakan</div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_in_progress'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption"><?= esc((string) ($kpis['pro_active_count'] ?? 0)) ?> PRO berjalan</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Pending+Material') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">Menunggu Bahan</div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_pending_material'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption">Menunggu posting SPBB</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Rework') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--red">
        <div class="jfn-kpi-title">Perlu Perbaikan</div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
        <div class="jfn-kpi-caption">Segera diperbaiki</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/pro-results') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title">Siap Catat Hasil Produksi</div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['ready_pro_result'] ?? 0)) ?> PRO</div>
        <div class="jfn-kpi-caption">Semua WO lulus QC</div>
      </div>
    </a>
  </div>
</div>

<!-- 2. Ringkasan Hasil Produksi (tanpa Rupiah) -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Ringkasan Hasil Produksi</h2>
    <span class="jfn-chip <?= $yTotal > 0 && $yGoodPct >= 95 ? 'jfn-chip-green' : ($yTotal > 0 ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
      <?= $yTotal > 0 ? esc((string) $yGoodPct) . '% Lolos' : 'Belum ada data periode ini' ?>
    </span>
  </div>
  <div class="d3-yield-bar" role="img" aria-label="Proporsi hasil produksi lolos, perlu diperbaiki, dan rusak">
    <?php if ($yTotal > 0): ?>
      <div class="d3-yield-seg--good" style="width: <?= esc((string) $yGoodPct, 'attr') ?>%"></div>
      <div class="d3-yield-seg--rework" style="width: <?= esc((string) $yReworkPct, 'attr') ?>%"></div>
      <div class="d3-yield-seg--reject" style="width: <?= esc((string) $yRejectPct, 'attr') ?>%"></div>
    <?php endif; ?>
  </div>
  <div class="d3-yield-metrics">
    <div class="d3-yield-metric"><span class="d3-yield-dot d3-yield-dot--good"></span> Lolos QC: <strong><?= esc($fmtNum($yGood)) ?></strong> <span class="jfn-caption">(<?= esc((string) $yGoodPct) ?>%)</span></div>
    <div class="d3-yield-metric"><span class="d3-yield-dot d3-yield-dot--rework"></span> Perlu Diperbaiki: <strong><?= esc($fmtNum($yRework)) ?></strong> <span class="jfn-caption">(<?= esc((string) $yReworkPct) ?>%)</span></div>
    <div class="d3-yield-metric"><span class="d3-yield-dot d3-yield-dot--reject"></span> Rusak: <strong><?= esc($fmtNum($yReject)) ?></strong> <span class="jfn-caption">(<?= esc((string) $yRejectPct) ?>%)</span></div>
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
      <h2 class="jfn-h3">PRO Terbaru</h2>
    </div>
    <?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>">Lihat Semua PRO</a><?php endif; ?>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards">
      <thead>
        <tr>
          <th scope="col">Dibuat</th>
          <th scope="col">No. PRO</th>
          <th scope="col">Tipe</th>
          <th scope="col">Produk Jadi</th>
          <th scope="col" class="jfn-num">Target (PCS)</th>
          <th scope="col">Progres WO</th>
          <th scope="col">Status</th>
          <th scope="col" class="no-sort d3-sticky-action">Aksi</th>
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
          <td class="jfn-nowrap"><?= esc(['TUNGGAL'=>'Tunggal','KONSOLIDASI'=>'Konsolidasi','TAMBAHAN_RETUR'=>'Tambahan Retur'][$pro['pro_type']] ?? $pro['pro_type']) ?></td>
          <td><strong><?= esc($pro['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($pro['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['qty_target']) ?>"><?= esc($fmtNum($pro['qty_target'])) ?></td>
          <td class="jfn-nowrap">
            <div class="d3-mini-stepper" aria-label="Tahap WO L1 sampai QC">
              <?php foreach (['L1', 'L2', 'L3', 'QC'] as $idx => $lvl): ?>
                <?php if ($idx > 0): ?><span class="d3-mini-arrow" aria-hidden="true">&rarr;</span><?php endif; ?>
                <?php $st = $woSteps[$lvl] ?? ['status' => 'Draft', 'qc_status' => 'PENDING']; ?>
                <span class="d3-mini-step <?= esc($stepClass($st), 'attr') ?>" title="<?= esc($lvl . ': ' . ($st['status'] ?? 'Draft') . ' / ' . ($st['qc_status'] ?? 'PENDING')) ?>"><?= esc($lvl) ?></span>
              <?php endforeach; ?>
            </div>
            <div class="jfn-caption mt-1"><?= esc((string) $pro['wo_passed_count']) ?> / <?= esc((string) $pro['wo_total_count']) ?> lulus</div>
          </td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></td>
          <td class="d3-sticky-action"><?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>">Detail PRO</a><?php endif; ?></td>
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
      <h2 class="jfn-h3">SPBB Lanjutan Terbaru</h2>
    </div>
    <span class="jfn-chip <?= $spbbLanjutan !== [] ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= count($spbbLanjutan) ?> dokumen</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th scope="col">Dibuat</th>
          <th scope="col">No. SPBB</th>
          <th scope="col">No. WO</th>
          <th scope="col">No. PRO</th>
          <th scope="col">SPBB Awal</th>
          <th scope="col">Alasan</th>
          <th scope="col">Status Gudang</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php
        $st = (string) ($spbb['status'] ?? 'Requested');
        $stChip = $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber';
        ?>
        <tr>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'] ?? null)) ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption">Diserahkan <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])) ?></div><?php endif; ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap"><?php if (! empty($spbb['work_order_id'] ?? $spbb['wo_id'] ?? null)): ?><a href="<?= site_url('production/work-orders/' . (int) ($spbb['work_order_id'] ?? $spbb['wo_id'])) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? $spbb['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($spbb['pro_id'])): ?><a href="<?= site_url('production/orders/' . (int) $spbb['pro_id']) ?>"><?= esc($spbb['pro_number'] ?? ('PRO #' . $spbb['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? '#' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? $spbb['reason'] ?? '-') ?></td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= $stChip ?>"><?= esc($st === 'Posted' ? 'Sudah Diserahkan' : 'Menunggu Gudang') ?></span></td>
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
