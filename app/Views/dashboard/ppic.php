<?php
/**
 * Dashboard perencanaan (Domain D3)
 * Lokasi: app/Views/dashboard/ppic.php
 */

$kpis       = $dashboard['kpis'] ?? [];
$alerts     = $dashboard['alerts'] ?? [];
$activePros = $dashboard['active_pros'] ?? [];
$types      = $kpis['pro_type_breakdown'] ?? ['TUNGGAL' => 0, 'KONSOLIDASI' => 0, 'TAMBAHAN' => 0];
$belumDefault  = (int) ($kpis['bom_belum_default_count'] ?? 0);
$pendingMat = (int) ($kpis['wo_pending_material'] ?? 0);
$reworkCnt  = (int) ($kpis['wo_rework'] ?? 0);

$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<div class="jfn-page-header">
  <div class="d3-header-main">
    <h1 class="jfn-h1"><?= esc(lang('Production.dashboard.ppic_title')) ?></h1>
  </div>
  <?php if (! empty($canPpicManage)): ?>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <a href="<?= site_url('master/standard-costs/create') ?>" class="btn-jfn-secondary">Tambah Harga Standar</a>
    <a href="<?= site_url('production/bom/create') ?>" class="btn-jfn-primary">Tambah Master BOM</a>
  </div>
  <?php endif; ?>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards (clickable) -->
<div class="d3-kpi-grid" data-live-refresh-zone="d3-ppic-dash-kpi" data-live-domain="D3">
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/bom?status=belum_default') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">BOM Belum Jadi Default</div>
        <div class="jfn-kpi-value"><?= esc((string) $belumDefault) ?> BOM</div>
        <div class="jfn-kpi-caption"><?= esc((string) ($kpis['bom_active_count'] ?? 0)) ?> BOM aktif · <?= esc((string) ($kpis['std_cost_active'] ?? 0)) ?> harga standar</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/orders?status=In+Progress') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title">PRO Berjalan</div>
        <div class="jfn-kpi-value"><?= esc((string) ($kpis['pro_active_count'] ?? 0)) ?> / <?= esc((string) ($kpis['pro_total_count'] ?? 0)) ?> PRO</div>
        <div class="jfn-kpi-caption">
          <?= (int) ($types['TUNGGAL'] ?? 0) ?> Tunggal · <?= (int) ($types['KONSOLIDASI'] ?? 0) ?> Konsolidasi · <?= (int) ($types['TAMBAHAN'] ?? 0) ?> Retur
        </div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('production/work-orders?status=Pending+Material,Rework') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--red">
        <div class="jfn-kpi-title">WO Menunggu Bahan / Rework</div>
        <div class="jfn-kpi-value"><?= esc((string) ($pendingMat + $reworkCnt)) ?> WO</div>
        <div class="jfn-kpi-caption"><?= esc((string) $pendingMat) ?> menunggu bahan · <?= esc((string) $reworkCnt) ?> rework</div>
      </div>
    </a>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="d3-kpi-link" href="<?= site_url('reports/production-hpp') ?>">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title">Rata-rata HPP / PCS</div>
        <div class="jfn-kpi-value"><?= esc($fmtRp($kpis['avg_hpp_per_unit'] ?? 0)) ?></div>
        <div class="jfn-kpi-caption">Lihat laporan produksi &amp; HPP</div>
      </div>
    </a>
  </div>
</div>

<!-- 2. Peringatan Prioritas -->
<div class="row g-3 mb-3">
  <div class="col-12">
    <section class="jfn-card h-100" data-live-refresh-zone="d3-ppic-dash-alerts" data-live-domain="D3">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Peringatan</h2>
        <span class="jfn-chip <?= $alerts !== [] ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= count($alerts) ?> peringatan</span>
      </div>
      <?php if ($alerts === []): ?>
        <p class="jfn-caption mb-0">Tidak ada peringatan.</p>
      <?php else: ?>
        <div class="d3-scroll-list">
        <?php foreach ($alerts as $alert): ?>
          <div class="d3-alert-row">
            <div>
              <div class="fw-semibold"><?= esc($alert['title']) ?></div>
              <div class="jfn-caption"><?= esc($alert['desc']) ?></div>
            </div>
            <span class="jfn-chip <?= $alert['tone'] === 'danger' ? 'jfn-chip-red' : ($alert['tone'] === 'info' ? 'jfn-chip-blue' : 'jfn-chip-amber') ?>">
              <?= esc($alert['tag']) ?>
            </span>
          </div>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- 3. Grafik Perencanaan & Biaya -->
<?= view('dashboard/partials/ppic_charts', ['charts' => $dashboard['charts'] ?? [], 'soLimit' => $dashboard['so_limit'] ?? 5]) ?>

<!-- 4. Antrean Sales Order (Pantauan) -->
<?= view('dashboard/partials/so_queue', ['openSos' => $dashboard['open_sales_orders'] ?? [], 'soLimit' => $dashboard['so_limit'] ?? 5, 'period' => $dashboard['period'] ?? 'month', 'basePath' => 'dashboard/ppic', 'canCreatePro' => false]) ?>

<!-- 5. PRO Berjalan -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">PRO Berjalan</h2>
    <?php if (! empty($canPpicManage)): ?>
      <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>">Lihat Semua PRO</a>
    <?php endif; ?>
  </div>
  <?php if ($activePros === []): ?>
    <p class="jfn-caption mb-0">Belum ada PRO berjalan.</p>
  <?php else: ?>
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
          <th scope="col" class="jfn-num">HPP per Unit</th>
          <th scope="col" class="no-sort d3-sticky-action">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($activePros as $pro): ?>
        <?php $displayStatus = \App\Modules\D3\Support\D3Presenter::proDisplayStatus((string) $pro['status'], $pro['has_rework'] ?? 0, $pro['has_pending_material'] ?? 0); ?>
        <tr>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($pro['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($pro['pro_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc(['TUNGGAL'=>'Tunggal','KONSOLIDASI'=>'Konsolidasi','TAMBAHAN_RETUR'=>'Tambahan Retur'][$pro['pro_type']] ?? $pro['pro_type']) ?></td>
          <td><strong><?= esc($pro['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($pro['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['qty_target']) ?>"><?= esc($fmtNum($pro['qty_target'])) ?></td>
          <td class="jfn-nowrap"><?= esc((string) $pro['wo_passed_count']) ?> / <?= esc((string) $pro['wo_total_count']) ?> WO lulus</td>
          <td class="jfn-nowrap"><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></td>
          <td class="jfn-num d3-money" data-order="<?= esc((string) $pro['hpp_per_unit']) ?>"><?= esc($fmtRp($pro['hpp_per_unit'])) ?></td>
          <td class="d3-sticky-action"><?php if (! empty($canPpicManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>">Lihat PRO</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
