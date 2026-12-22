<?php
/**
 * Dashboard produksi (Domain D3)
 * Lokasi: app/Views/dashboard/production.php
 */

$kpis         = $dashboard['kpis'] ?? [];
$qcSummary    = $dashboard['qc_summary'] ?? ['PENDING' => 0, 'LULUS' => 0, 'TIDAK_LULUS' => 0];
$priorityWos  = $dashboard['priority_wos'] ?? [];
$achievements = $dashboard['achievements'] ?? [];
$activePros   = $dashboard['active_pros'] ?? [];
$nearExpiry   = $dashboard['near_expiry'] ?? [];
$spbbLanjutan = $dashboard['spbb_lanjutan'] ?? [];
$openSos      = $dashboard['open_sales_orders'] ?? [];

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
    <h1 class="jfn-h1">Dashboard Produksi</h1>
  </div>
  <div class="jfn-page-actions ms-auto flex-shrink-0">
    <?php if (! empty($canViewBom)): ?><a href="<?= site_url('production/bom') ?>" class="btn-jfn-secondary">Master BOM</a><?php endif; ?>
    <?php if (! empty($canViewStandardCosts)): ?><a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-ghost">Harga Standar</a><?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3"><?= esc($error) ?></div>
<?php endif; ?>

<!-- 1. KPI Summary Cards -->
<div class="d3-kpi-grid" data-live-refresh-zone="d3-prod-dash-kpi" data-live-domain="D3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">PRO Berjalan</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['pro_active_count'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption"><?= esc((string) ($kpis['pro_draft_count'] ?? 0)) ?> PRO belum dirilis</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">WO Berjalan / Dirilis</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_in_progress'] ?? 0)) ?> WO</div>
      <div class="jfn-kpi-caption"><?= esc((string) ($kpis['wo_pending_material'] ?? 0)) ?> WO menunggu bahan</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-title">WO Rework</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['wo_rework'] ?? 0)) ?> WO</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">PRO Result Siap Diisi</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['ready_pro_result'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Semua WO lulus QC</div>
    </div>
  </div>
</div>

<?= view('dashboard/partials/so_queue', ['openSos' => $openSos, 'soLimit' => $dashboard['so_limit'] ?? 5, 'period' => $dashboard['period'] ?? 'month', 'basePath' => 'dashboard/production', 'canCreatePro' => ! empty($canProductionManage)]) ?>

<?= view('dashboard/partials/production_charts', ['charts' => $dashboard['charts'] ?? [], 'achievements' => $achievements, 'soLimit' => $dashboard['so_limit'] ?? 5]) ?>

<!-- 3. WO Perlu Dikerjakan -->
<div class="row g-3 mb-3">
  <div class="col-12">
    <section class="jfn-card h-100" data-live-refresh-zone="d3-prod-dash-wo" data-live-domain="D3">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">WO Perlu Dikerjakan</h2>
        <span class="jfn-chip jfn-chip-amber"><?= count($priorityWos) ?> WO aktif</span>
      </div>

      <?php if ($priorityWos === [] && $nearExpiry === []): ?>
        <p class="jfn-caption mb-0">Tidak ada WO aktif dan tidak ada bahan mendekati kedaluwarsa di WH-PROD.</p>
      <?php else: ?>
        <div class="d3-queue-grid">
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
              'Draft' => 'Belum Dirilis', 'Pending Material' => 'Menunggu Bahan', 'Released' => $isQcWo ? (! empty($wo['l3_passed']) ? 'Menunggu QC Inspector' : 'Menunggu L3 Pengemasan') : 'Siap Dikerjakan',
              'In Progress' => 'Sedang Dikerjakan', 'Rework' => 'Perbaikan (Rework)', 'Completed' => 'Selesai', default => (string) $wo['status'],
          };
          $qcStatusLabel = match ($wo['qc_status']) {
              'PENDING' => 'Menunggu QC', 'LULUS' => 'Lulus QC', 'TIDAK_LULUS' => 'Tidak Lulus QC', default => (string) $wo['qc_status'],
          };
          $woActionLabel = $isQcWo
              ? (in_array($wo['status'], ['Draft', 'Pending Material'], true) ? 'Rilis WO-QC' : 'Lihat WO-QC')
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
                <a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) ($wo['pro_id'] ?? 0)) ?>"><?= esc($wo['pro_number']) ?></a>
                <a class="jfn-doc-pill jfn-doc-wo ms-1" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a><?php if (! empty($wo['batch_number'])): ?> <span class="jfn-doc-pill jfn-doc-batch"><?= esc($wo['batch_number']) ?></span><?php endif; ?> - <?= esc(($wo['wo_type'] ?? '') . ' ' . $wo['level_name']) ?>
              </div>
              <div class="jfn-caption">
                <?= esc($wo['item_name']) ?> - Target <?= esc($fmtNum($wo['qty_target'])) ?> <?= in_array($wo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs' ?> - <?= esc($qcStatusLabel) ?><?php if (! empty($wo['updated_at'])): ?> - Diperbarui <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['updated_at'])) ?><?php endif; ?>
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
              <div class="fw-semibold">Sisa WH-PROD mendekati kedaluwarsa: <?= esc($batch['item_name'] ?? $batch['item_code'] ?? '-') ?></div>
              <div class="jfn-caption">Batch <?= esc($batch['batch_number'] ?? '-') ?>, kedaluwarsa <?= esc($batch['expired_date'] ?? '-') ?>. Pakai lebih dulu.</div>
            </div>
            <span class="jfn-chip jfn-chip-amber">Mendekati Kedaluwarsa</span>
          </div>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>

</div>

<!-- 4. Daftar PRO & Work Order -->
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
          <th scope="col">No. PRO</th>
          <th scope="col">Dibuat</th>
          <th scope="col">Tipe</th>
          <th scope="col">Produk Jadi</th>
          <th scope="col" class="jfn-num">Target (PCS)</th>
          <th scope="col">Progres WO</th>
          <th scope="col">Status</th>
          <th scope="col" class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($activePros as $pro): ?>
        <?php $displayStatus = \App\Modules\D3\Support\D3Presenter::proDisplayStatus((string) $pro['status'], $pro['has_rework'] ?? 0, $pro['has_pending_material'] ?? 0); ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($pro['pro_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($pro['created_at'] ?? null)) ?></td>
          <td><?= esc(['TUNGGAL'=>'Tunggal','KONSOLIDASI'=>'Konsolidasi','TAMBAHAN_RETUR'=>'Tambahan Retur'][$pro['pro_type']] ?? $pro['pro_type']) ?></td>
          <td><strong><?= esc($pro['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($pro['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $pro['qty_target']) ?>"><?= esc($fmtNum($pro['qty_target'])) ?></td>
          <td><?= esc((string) $pro['wo_passed_count']) ?> / <?= esc((string) $pro['wo_total_count']) ?> WO lulus</td>
          <td><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></td>
          <td><?php if (! empty($canProductionManage)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>">Detail PRO</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($spbbLanjutan !== []): ?>
<!-- 5. SPBB Lanjutan Terbaru -->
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
          <th scope="col">No. SPBB</th>
          <th scope="col">Dibuat</th>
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
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'] ?? null)) ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption">Diserahkan <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])) ?></div><?php endif; ?></td>
          <td><?php if (! empty($spbb['work_order_id'] ?? $spbb['wo_id'] ?? null)): ?><a href="<?= site_url('production/work-orders/' . (int) ($spbb['work_order_id'] ?? $spbb['wo_id'])) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? $spbb['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?php if (! empty($spbb['pro_id'])): ?><a href="<?= site_url('production/orders/' . (int) $spbb['pro_id']) ?>"><?= esc($spbb['pro_number'] ?? ('PRO #' . $spbb['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? '#' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? $spbb['reason'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $stChip ?>"><?= esc($st === 'Posted' ? 'Sudah Diserahkan' : 'Menunggu Gudang') ?></span></td>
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
