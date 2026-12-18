<?php
/**
 * Dashboard Production Staff (Domain D3)
 * Lokasi: app/Views/dashboard/production.php
 */

$kpis         = $dashboard['kpis'] ?? [];
$qcSummary    = $dashboard['qc_summary'] ?? ['PENDING' => 0, 'LULUS' => 0, 'TIDAK_LULUS' => 0];
$priorityWos  = $dashboard['priority_wos'] ?? [];
$achievements = $dashboard['achievements'] ?? [];
$activePros   = $dashboard['active_pros'] ?? [];
$nearExpiry   = $dashboard['near_expiry'] ?? [];
$spbbLanjutan = $dashboard['spbb_lanjutan'] ?? [];

$fmtNum = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div class="d3-header-main">
    <h1 class="jfn-h1">Dashboard Produksi</h1>
    <p class="jfn-caption mt-1 mb-0">
      Ringkasan PRO, Work Order L1-L3, pantau WO-QC, dan kesiapan PRO Result. Hasil QC ditentukan QC Inspector.
    </p>
  </div>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-secondary">Lihat Master BOM</a><?php endif; ?>
    <?php if (! empty($canViewStandardCosts)): ?><a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-ghost">Lihat Harga Standar</a><?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">PRO Berjalan</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['pro_active_count'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption"><?= esc((string) ($kpis['pro_draft_count'] ?? 0)) ?> PRO masih Draft</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">WO Berjalan / Dirilis</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_in_progress'] ?? 0)) ?> WO</div>
      <div class="jfn-kpi-caption"><?= esc((string) ($kpis['wo_pending_material'] ?? 0)) ?> WO Pending Material</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">WO Rework</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
      <div class="jfn-kpi-caption">L1-L3 diperbaiki Production, WO-QC diinspeksi ulang QC</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Siap Input PRO Result</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['ready_pro_result'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Semua WO L1-L3 &amp; WO-QC lulus oleh QC Inspector</div>
    </div>
  </div>
</div>

<?= view('dashboard/partials/production_charts', ['charts' => $dashboard['charts'] ?? [], 'achievements' => $achievements]) ?>

<!-- 2. Status QC In-Process -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Status QC In-Process (QCI)</h2>
    <span class="jfn-caption">Production hanya memantau hasil QC. Keputusan lulus atau tidak lulus diisi QC Inspector, WO berikutnya terkunci hingga tahap sebelumnya Completed &amp; Lulus QC.</span>
  </div>
  <div class="d3-qc-strip">
    <div class="d3-qc-box">
      <div><div class="jfn-caption">Menunggu QC</div><span class="jfn-chip jfn-chip-amber">PENDING</span></div>
      <div class="fs-4 fw-bold"><?= esc((string) ($qcSummary['PENDING'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div><div class="jfn-caption">Lulus QC</div><span class="jfn-chip jfn-chip-green">LULUS</span></div>
      <div class="fs-4 fw-bold text-success"><?= esc((string) ($qcSummary['LULUS'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div><div class="jfn-caption">Tidak Lulus QC</div><span class="jfn-chip jfn-chip-red">TIDAK_LULUS</span></div>
      <div class="fs-4 fw-bold text-danger"><?= esc((string) ($qcSummary['TIDAK_LULUS'] ?? 0)) ?> WO</div>
    </div>
    <div class="d3-qc-box">
      <div><div class="jfn-caption">Rework (Diperbaiki)</div><span class="jfn-chip jfn-chip-red">Rework</span></div>
      <div class="fs-4 fw-bold"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
    </div>
  </div>
</section>

<!-- 3. Antrean Prioritas Operasional & Capaian Produksi -->
<div class="row g-3 mb-3">
  <div class="col-12 col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Antrean Prioritas Operasional (WO &amp; Sisa Bahan)</h2>
        <span class="jfn-chip jfn-chip-amber"><?= count($priorityWos) ?> WO aktif</span>
      </div>

      <?php if ($priorityWos === [] && $nearExpiry === []): ?>
        <p class="jfn-caption mb-0">Belum ada Work Order aktif atau bahan sisa Near-Expiry di WH-PROD.</p>
      <?php else: ?>
        <?php foreach ($priorityWos as $wo): ?>
          <?php
          $woChip = match ($wo['status']) {
              'Rework'           => 'jfn-chip-red',
              'Pending Material' => 'jfn-chip-amber',
              'In Progress'      => 'jfn-chip-blue',
              'Released'         => 'jfn-chip-green',
              default            => 'jfn-chip-gray',
          };
          $isQcWo = ($wo['wo_type'] ?? '') === 'QC';
          $woStatusLabel = match ($wo['status']) {
              'Draft' => 'Belum Dirilis', 'Pending Material' => 'Menunggu Bahan Gudang', 'Released' => 'Siap Dikerjakan',
              'In Progress' => 'Sedang Dikerjakan', 'Rework' => 'Perbaikan (Rework)', 'Completed' => 'Selesai', default => (string) $wo['status'],
          };
          $qcStatusLabel = match ($wo['qc_status']) {
              'PENDING' => 'Menunggu QC', 'LULUS' => 'Lulus QC', 'TIDAK_LULUS' => 'Tidak Lulus QC', default => (string) $wo['qc_status'],
          };
          $woActionLabel = $isQcWo
              ? (in_array($wo['status'], ['Draft', 'Pending Material'], true) ? 'Rilis WO-QC' : 'Pantau WO-QC')
              : match ($wo['status']) {
                  'Draft', 'Pending Material' => 'Rilis WO',
                  'Released', 'In Progress' => 'Kerjakan',
                  'Rework' => 'Perbaiki',
                  default => 'Lihat WO',
              };
          ?>
          <div class="d3-queue-row">
            <div>
              <div class="fw-semibold">
                <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['pro_number']) ?></span>
                <span class="ms-1"><?= esc($wo['wo_number']) ?></span> - <?= esc(($wo['wo_type'] ?? '') . ' ' . $wo['level_name']) ?><?= $isQcWo ? ' <span class="jfn-chip jfn-chip-blue ms-1">QC Inspector</span>' : '' ?>
              </div>
              <div class="jfn-caption">
                <?= esc($wo['item_name']) ?> - Target <?= esc($fmtNum($wo['qty_target'])) ?> pcs - <?= esc($qcStatusLabel) ?>
              </div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <span class="jfn-chip <?= $woChip ?>"><?= esc($woStatusLabel) ?></span>
              <?php if (! empty($canProductionManage)): ?><a class="<?= $isQcWo && ! in_array($wo['status'], ['Draft', 'Pending Material'], true) ? 'btn-jfn-secondary' : 'btn-jfn-primary' ?> btn-jfn-sm" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($woActionLabel) ?></a><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>

        <?php foreach ($nearExpiry as $batch): ?>
          <div class="d3-queue-row">
            <div>
              <div class="fw-semibold">Sisa WH-PROD Near-Expiry: <?= esc($batch['item_name'] ?? $batch['item_code'] ?? '-') ?></div>
              <div class="jfn-caption">Batch <?= esc($batch['batch_number'] ?? '-') ?> - Exp <?= esc($batch['expired_date'] ?? '-') ?> (prioritas FEFO)</div>
            </div>
            <span class="jfn-chip jfn-chip-amber">Near-Expiry</span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-12 col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Capaian Produksi &amp; Rata-rata HPP</h2>
        <span class="jfn-caption"><?= esc((string) ($kpis['bom_active_count'] ?? 0)) ?> BOM aktif</span>
      </div>
      <?php if ($achievements === []): ?>
        <p class="jfn-caption mb-0">Belum ada data capaian PRO.</p>
      <?php else: ?>
        <?php foreach ($achievements as $ach): ?>
          <?php
          $target   = max(1.0, (float) ($ach['total_target'] ?? 0));
          $produced = (float) ($ach['total_produced'] ?? 0);
          $pct      = min(100, (int) round(($produced / $target) * 100));
          ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between align-items-baseline mb-1">
              <strong class="small"><?= esc($ach['item_name']) ?></strong>
              <span class="jfn-caption">HPP <?= esc($fmtRp($ach['avg_hpp'] ?? 0)) ?> / pcs</span>
            </div>
            <div class="d3-progress mb-1">
              <div class="d3-progress-bar" style="--d3-progress: <?= $pct ?>%" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Capaian <?= esc($ach['item_name'], 'attr') ?>"></div>
            </div>
            <div class="jfn-caption"><?= $pct ?>% (<?= esc($fmtNum($produced)) ?> / <?= esc($fmtNum($ach['total_target'])) ?> pcs)</div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- 4. Daftar PRO & Work Order -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Daftar Production Order (PRO) Terkini</h2>
      <div class="jfn-caption">Production membuat PRO, mengeksekusi WO L1-L3, merilis WO-QC, dan menginput PRO Result setelah QC Inspector meluluskan semua tahap.</div>
    </div>
    <?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>">Daftar PRO</a><?php endif; ?>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th scope="col">No. PRO</th>
          <th scope="col">Tipe</th>
          <th scope="col">Produk Jadi</th>
          <th scope="col" class="jfn-num">Target (PCS)</th>
          <th scope="col">Progres WO</th>
          <th scope="col">Status PRO</th>
          <th scope="col" class="jfn-num">Estimasi / HPP Unit</th>
          <th scope="col" class="no-sort">Aksi</th>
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
          </td>
          <td><span class="jfn-chip <?= $statusChip ?>"><?= esc($pro['status']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['hpp_per_unit']) ?>"><?= esc($fmtRp($pro['hpp_per_unit'])) ?></td>
          <td><?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>">Detail PRO</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 5. Antrean SPBB Lanjutan Terkini -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Antrean SPBB Lanjutan Terkini</h2>
      <div class="jfn-caption">Pengecualian bila bahan cadangan Master BOM habis di Gudang Produksi.</div>
    </div>
    <span class="jfn-chip <?= $spbbLanjutan !== [] ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= count($spbbLanjutan) ?> dokumen</span>
  </div>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Info SPBB:</strong> SPBB Awal sudah mencakup bahan cadangan dari Master BOM agar perbaikan Rework L1-L3 tidak perlu SPBB lanjutan. SPBB Lanjutan hanya pengecualian wajib alasan dan mengirim notifikasi ke PPIC Manager.</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th scope="col">No. SPBB</th>
          <th scope="col">Work Order</th>
          <th scope="col">Acuan SPBB Awal</th>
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
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? '-'))) ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? '#' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['notes'] ?? $spbb['reason'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $stChip ?>"><?= esc($st) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

