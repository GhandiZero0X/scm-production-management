<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Daftar Work Order (L1-L3 &amp; WO-QC) <?php if (! empty($canQcInspect)): ?><span class="jfn-chip jfn-chip-blue ms-2">QC Inspector</span><?php elseif (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Hanya Pantau</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Production merilis semua WO dan mengeksekusi L1-L3. WO-QC serta keputusan lulus atau tidak lulus QC In-Process diisi QC Inspector. PPIC Manager hanya memantau. KPI dihitung dari semua WO, tabel mengikuti filter.
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExport ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/work-orders/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/work-orders/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">Total Work Order</div><div class="jfn-kpi-value"><?= esc((string) ($kpis['total'] ?? 0)) ?> WO</div><div class="jfn-kpi-caption">L1, L2, L3, dan WO-QC</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">Pending Material</div><div class="jfn-kpi-value"><?= esc((string) ($kpis['pending_material'] ?? 0)) ?> WO</div><div class="jfn-kpi-caption">Menunggu stok WH-PROD + WH-RM</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Berjalan / Rework</div><div class="jfn-kpi-value"><?= esc((string) ($kpis['in_progress'] ?? 0)) ?> / <?= esc((string) ($kpis['rework'] ?? 0)) ?></div><div class="jfn-kpi-caption">L1-L3 dikerjakan Production, WO-QC oleh QC Inspector</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">Completed</div><div class="jfn-kpi-value"><?= esc((string) ($kpis['completed'] ?? 0)) ?> WO</div><div class="jfn-kpi-caption">Selesai tahap, hasil QC terpisah</div></div></div>
</div>

<section class="jfn-info-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q">Cari WO / PRO / Produk</label><input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="No. WO, No. PRO, atau FG"></div>
    <div><label class="form-label jfn-label" for="wo_type">Tahap</label><select class="form-select" id="wo_type" name="wo_type"><option value="">Semua tahap</option><option value="L1" <?= $filters['wo_type'] === 'L1' ? 'selected' : '' ?>>L1 Penggorengan</option><option value="L2" <?= $filters['wo_type'] === 'L2' ? 'selected' : '' ?>>L2 Pembumbuan</option><option value="L3" <?= $filters['wo_type'] === 'L3' ? 'selected' : '' ?>>L3 Pengemasan</option><option value="QC" <?= $filters['wo_type'] === 'QC' ? 'selected' : '' ?>>WO-QC</option></select></div>
    <div><label class="form-label jfn-label" for="status">Status WO</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><?php foreach (['Draft' => 'Belum Dirilis', 'Pending Material' => 'Menunggu Bahan Gudang', 'Released' => 'Siap Dikerjakan', 'In Progress' => 'Sedang Dikerjakan', 'Rework' => 'Perbaikan (Rework)', 'Completed' => 'Selesai'] as $stVal => $stText): ?><option value="<?= $stVal ?>" <?= $filters['status'] === $stVal ? 'selected' : '' ?>><?= $stText ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label jfn-label" for="qc_status">Status QC</label><select class="form-select" id="qc_status" name="qc_status"><option value="">Semua QC</option><option value="PENDING" <?= $filters['qc_status'] === 'PENDING' ? 'selected' : '' ?>>Menunggu / Belum Diinspeksi</option><option value="LULUS" <?= $filters['qc_status'] === 'LULUS' ? 'selected' : '' ?>>Lulus QC</option><option value="TIDAK_LULUS" <?= $filters['qc_status'] === 'TIDAK_LULUS' ? 'selected' : '' ?>>Tidak Lulus (Rework)</option></select></div>
    <div class="ppic-filter-actions"><button class="btn-jfn-primary" type="submit">Filter</button><a class="btn-jfn-secondary" href="<?= site_url('production/work-orders') ?>">Reset</a></div>
  </form>
</section>

<section class="jfn-info-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Daftar Work Order</h2><span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data hasil filter</span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. WO &amp; PRO</th>
          <th>Tahap</th>
          <th>Produk Jadi (FG)</th>
          <th class="jfn-num">Target / Output</th>
          <th>Status WO</th>
          <th>Status QC</th>
          <th class="jfn-num">HPP Level</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <?php
        $stChip = match ($row['status']) {
            'Completed'        => 'jfn-chip-green',
            'Rework'           => 'jfn-chip-red',
            'Pending Material' => 'jfn-chip-amber',
            'In Progress', 'Released' => 'jfn-chip-blue',
            default            => 'jfn-chip-gray',
        };
        $isQcWo = ($row['wo_type'] ?? '') === 'QC';
        $stLabel = match ($row['status']) {
            'Draft'            => 'Belum Dirilis',
            'Pending Material' => 'Menunggu Bahan Gudang',
            'Released'         => $isQcWo ? 'Siap Diinspeksi QC' : 'Siap Dikerjakan',
            'In Progress'      => $isQcWo ? 'Sedang Diinspeksi QC' : 'Sedang Dikerjakan',
            'Rework'           => $isQcWo ? 'Inspeksi Ulang QC' : 'Perbaikan (Rework)',
            'Completed'        => 'Selesai',
            default            => (string) $row['status'],
        };
        $isQcWo = ($row['wo_type'] ?? '') === 'QC';
        $readyForQc = $isQcWo
            ? in_array($row['status'], ['Released', 'In Progress', 'Rework', 'Completed'], true)
            : $row['status'] === 'Completed';
        $qcChip = match ($row['qc_status']) {
            'LULUS'       => 'jfn-chip-green',
            'TIDAK_LULUS' => 'jfn-chip-red',
            default       => $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray',
        };
        $qcLabel = match ($row['qc_status']) {
            'PENDING'     => $readyForQc ? 'Menunggu QC' : 'Belum Diinspeksi',
            'LULUS'       => 'Lulus QC',
            'TIDAK_LULUS' => 'Tidak Lulus (Rework)',
            default       => (string) $row['qc_status'],
        };
        $btnLabel = $isQcWo ? 'Lihat WO-QC' : 'Detail';
        $btnClass = 'btn-jfn-secondary';
        $btnUrl = site_url('production/work-orders/' . $row['id']);
        $canInspectRow = ! empty($canQcInspect) && ($row['qc_status'] ?? '') !== 'LULUS' && (
            ($isQcWo && in_array($row['status'], ['Released', 'In Progress', 'Rework', 'Completed'], true))
            || (! $isQcWo && $row['status'] === 'Completed' && ($row['qc_status'] ?? '') === 'PENDING')
        );
        if ($canInspectRow) {
            $btnLabel = $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process';
            $btnClass = 'btn-jfn-primary';
            $btnUrl = site_url('qc/line-inspections/inspect/' . $row['id']);
        } elseif ($canManage) {
            if ($isQcWo) {
                [$btnLabel, $btnClass] = match ($row['status']) {
                    'Draft'                     => ['Rilis SPBB', 'btn-jfn-primary'],
                    'Pending Material'          => ['Pantau Bahan', 'btn-jfn-secondary'],
                    'Rework'                    => ['Pantau Rework QC', 'btn-jfn-danger-outline'],
                    'Released', 'In Progress'   => ['Pantau WO-QC', 'btn-jfn-secondary'],
                    default                     => ['Lihat WO-QC', 'btn-jfn-secondary'],
                };
            } else {
                [$btnLabel, $btnClass] = match ($row['status']) {
                    'Draft'                     => ['Rilis SPBB', 'btn-jfn-primary'],
                    'Pending Material'          => ['Pantau Bahan', 'btn-jfn-secondary'],
                    'Released', 'In Progress'   => ['Kerjakan', 'btn-jfn-primary'],
                    'Rework'                    => ['Perbaiki', 'btn-jfn-danger-outline'],
                    default                     => ['Lihat', 'btn-jfn-secondary'],
                };
            }
        }
        ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) $row['wo_number'], 'attr') ?>">
            <span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['wo_number']) ?></span>
            <div class="jfn-caption mt-1"><?php if ($canView ?? false): ?><a href="<?= site_url('production/orders/' . $row['pro_id']) ?>"><?= esc($row['pro_number']) ?></a><?php else: ?><?= esc($row['pro_number']) ?><?php endif; ?></div>
          </td>
          <td><strong><?= esc($row['wo_type']) ?></strong> - <?= esc($row['level_name']) ?></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ((float) ($row['qty_target'] ?? 0) > 0 ? round(((float) ($row['qty_output'] ?? 0) / (float) $row['qty_target']) * 100, 2) : 0), 'attr') ?>"><?= esc($fmtNum($row['qty_output'])) ?> / <?= esc($fmtNum($row['qty_target'])) ?></td>
          <td><span class="jfn-chip <?= $stChip ?>"><?= esc($stLabel) ?></span></td>
          <td><span class="jfn-chip <?= $qcChip ?>"><?= esc($qcLabel) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['hpp_level_total'], 'attr') ?>"><?= esc($fmtRp($row['hpp_level_total'])) ?></td>
          <td><?php if ($canView ?? false): ?><a class="<?= $btnClass ?> btn-jfn-sm" href="<?= esc($btnUrl, 'attr') ?>"><?= esc($btnLabel) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?= $this->include('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
