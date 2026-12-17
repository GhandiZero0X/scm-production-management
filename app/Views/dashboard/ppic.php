<?php
/**
 * Dashboard PPIC Manager (Domain D3)
 * Lokasi: app/Views/dashboard/ppic.php
 */

$kpis       = $dashboard['kpis'] ?? [];
$qcSummary  = $dashboard['qc_summary'] ?? ['PENDING' => 0, 'LULUS' => 0, 'TIDAK_LULUS' => 0];
$alerts     = $dashboard['alerts'] ?? [];
$recentBoms = $dashboard['recent_boms'] ?? [];
$activePros = $dashboard['active_pros'] ?? [];
$types      = $kpis['pro_type_breakdown'] ?? ['TUNGGAL' => 0, 'KONSOLIDASI' => 0, 'TAMBAHAN' => 0];

$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<style>
  .d3-alert-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--jfn-border);
    border-radius: var(--jfn-radius-control);
    background: #fff;
  }
  .d3-alert-row + .d3-alert-row {
    margin-top: 10px;
  }
  .d3-qc-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
  }
  @media (max-width: 991.98px) {
    .d3-qc-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  .d3-qc-box {
    border: 1px solid var(--jfn-border);
    border-radius: var(--jfn-radius-control);
    padding: 12px 14px;
    background: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div style="flex: 1 1 360px; min-width: 0;">
    <h1 class="jfn-h1">Dashboard Perencanaan &amp; Pengendalian Produksi (PPIC)</h1>
    <p class="jfn-caption mt-1 mb-0">
      Kelola Master BOM, Harga Standar Item, progres PRO/WO, serta status inspeksi QC.
    </p>
  </div>
  <?php if (! empty($canPpicManage)): ?>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <a href="<?= site_url('master/standard-costs/create') ?>" class="btn-jfn-secondary">+ Harga Standar</a>
    <a href="<?= site_url('production/bom/create') ?>" class="btn-jfn-primary">+ Buat Master BOM</a>
  </div>
  <?php endif; ?>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Master BOM Aktif</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['bom_active_count'] ?? 0)) ?> Produk</div>
      <div class="jfn-kpi-caption"><?= esc((string) ($kpis['std_cost_active'] ?? 0)) ?> harga standar aktif</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">PRO Berjalan</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['pro_active_count'] ?? 0)) ?> / <?= esc((string) ($kpis['pro_total_count'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">
        <?= (int) ($types['TUNGGAL'] ?? 0) ?> Tunggal - <?= (int) ($types['KONSOLIDASI'] ?? 0) ?> Konsolidasi - <?= (int) ($types['TAMBAHAN'] ?? 0) ?> Retur
      </div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">WO Pending Material &amp; Rework</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_pending_material'] ?? 0)) ?> Pending / <?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> Rework</div>
      <div class="jfn-kpi-caption">Memerlukan pemantauan stok &amp; QC</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Rata-rata HPP Aktual</div>
      <div class="jfn-kpi-value"><?= esc($fmtRp($kpis['avg_hpp_per_unit'] ?? 0)) ?></div>
      <div class="jfn-kpi-caption">Snapshot HPP bersih per PCS</div>
    </div>
  </div>
</div>

<!-- 2. Status QC In-Process -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Status QC In-Process (WO L1-L3 &amp; WO-QC)</h2>
    <span class="jfn-caption">PPIC hanya memantau. Keputusan lulus atau tidak lulus diisi QC Inspector.</span>
  </div>
  <div class="d3-qc-strip">
    <div class="d3-qc-box">
      <div>
        <div class="jfn-caption">Menunggu QC</div>
        <span class="jfn-chip jfn-chip-amber">PENDING</span>
      </div>
      <div class="fs-4 fw-bold"><?= esc((string) ($qcSummary['PENDING'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div>
        <div class="jfn-caption">Lulus QC</div>
        <span class="jfn-chip jfn-chip-green">LULUS</span>
      </div>
      <div class="fs-4 fw-bold text-success"><?= esc((string) ($qcSummary['LULUS'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div>
        <div class="jfn-caption">Tidak Lulus QC</div>
        <span class="jfn-chip jfn-chip-red">TIDAK_LULUS</span>
      </div>
      <div class="fs-4 fw-bold text-danger"><?= esc((string) ($qcSummary['TIDAK_LULUS'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div>
        <div class="jfn-caption">Sedang Diperbaiki</div>
        <span class="jfn-chip jfn-chip-red">Rework</span>
      </div>
      <div class="fs-4 fw-bold"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
    </div>
  </div>
</section>

<div class="jfn-alert jfn-alert-info mb-3">
  <span><strong>Info PPIC:</strong> Takaran bahan di Master BOM sudah dilebihkan sebagai cadangan perbaikan QC agar Rework L1-L3 tidak perlu SPBB baru. PPIC hanya memantau PRO, WO, WO-QC, hasil QC, dan HPP. Production merilis WO, QC Inspector mengisi hasil QC.</span>
</div>

<!-- 3. Peringatan Prioritas PPIC & Ringkasan Master BOM -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Peringatan Prioritas PPIC (Stok &amp; Material)</h2>
        <span class="jfn-chip <?= $alerts !== [] ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= count($alerts) ?> item</span>
      </div>
      <?php if ($alerts === []): ?>
        <p class="jfn-caption mb-0">Tidak ada peringatan Pending Material, SPBB Lanjutan, atau Near-Expiry saat ini.</p>
      <?php else: ?>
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
      <?php endif; ?>
    </section>
  </div>

  <div class="col-12 col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Ringkasan Master BOM</h2>
        <?php if (! empty($canPpicManage)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-ghost btn-jfn-sm">Kelola BOM</a><?php elseif (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-ghost btn-jfn-sm">Lihat BOM</a><?php endif; ?>
      </div>
      <?php if ($recentBoms === []): ?>
        <p class="jfn-caption mb-0">Belum ada data Master BOM.</p>
      <?php else: ?>
        <?php foreach ($recentBoms as $bom): ?>
          <div class="d3-alert-row">
            <div>
              <div class="fw-semibold"><span class="jfn-doc-pill jfn-doc-code"><?= esc($bom['item_code']) ?></span> v<?= esc((string) $bom['version']) ?></div>
              <div class="jfn-caption"><?= esc($bom['item_name']) ?></div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <span class="jfn-chip <?= $bom['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>">
                <?= $bom['is_active'] ? 'Aktif' : 'Nonaktif' ?>
              </span>
              <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom/' . $bom['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">Detail</a><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
      <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center">
        <?php if (! empty($canViewStandardCosts)): ?><a href="<?= site_url('master/standard-costs') ?>" class="jfn-back-link mb-0"><?= ! empty($canPpicManage) ? 'Kelola Harga Standar Item' : 'Lihat Harga Standar Item' ?></a><?php endif; ?>
        <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="jfn-back-link mb-0">Lihat Semua BOM</a><?php endif; ?>
      </div>
    </section>
  </div>
</div>

<!-- 4. Monitoring PRO & WO Aktif (Read-Only PPIC) -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Monitoring Progres PRO &amp; Work Order (Read-Only)</h2>
      <div class="jfn-caption">Pemantauan status produksi dan HPP. Production membuat PRO, mengeksekusi L1-L3, dan merilis WO-QC. QC Inspector mengisi WO-QC dan hasil QC In-Process.</div>
    </div>
    <span class="jfn-chip jfn-chip-gray">Hanya Pantau</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. PRO</th>
          <th>Tipe</th>
          <th>Produk Jadi</th>
          <th class="jfn-num">Target (PCS)</th>
          <th>Progres WO</th>
          <th>Status PRO</th>
          <th class="jfn-num">HPP / Unit</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($activePros as $pro): ?>
        <?php
        $statusChip = match ($pro['status']) {
            'Completed'   => 'jfn-chip-green',
            'In Progress' => 'jfn-chip-blue',
            default       => 'jfn-chip-gray',
        };
        ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($pro['pro_number']) ?></span></td>
          <td><?= esc($pro['pro_type']) ?></td>
          <td><strong><?= esc($pro['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($pro['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['qty_target']) ?>"><?= esc($fmtNum($pro['qty_target'])) ?></td>
          <td>
            <?= esc((string) $pro['wo_passed_count']) ?> / <?= esc((string) $pro['wo_total_count']) ?> WO Lulus
            <?php if ((int) ($pro['has_rework'] ?? 0) > 0): ?>
              <span class="jfn-chip jfn-chip-red ms-1">Rework</span>
            <?php endif; ?>
            <?php if ((int) ($pro['has_pending_material'] ?? 0) > 0): ?>
              <span class="jfn-chip jfn-chip-amber ms-1">Pending Material</span>
            <?php endif; ?>
          </td>
          <td><span class="jfn-chip <?= $statusChip ?>"><?= esc($pro['status']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['hpp_per_unit']) ?>"><?= esc($fmtRp($pro['hpp_per_unit'])) ?></td>
          <td><?php if (! empty($canPpicManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>">Pantau PRO</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<?= $this->include('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
