<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= ! empty($canViewFinancials) ? 'PRO Result &amp; Rekap HPP' : 'PRO Result' ?> <?php if (! empty($canQcInspect)): ?><span class="jfn-chip jfn-chip-blue ms-2">QC Inspector</span><?php elseif (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Hanya Pantau</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">PRO Result adalah hasil akhir produksi. Pencatatan dilakukan setelah seluruh WO (perintah kerja) L1 sampai L3 dan WO-QC (pemeriksaan mutu) lulus QC.</p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExport ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/results/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/results/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
    <?php if ($canManage): ?>
      <?php if (count($readyPros) > 0): ?>
        <a class="btn-jfn-primary" href="<?= site_url('production/results/create') ?>">+ Input PRO Result (<?= count($readyPros) ?> Siap)</a>
      <?php else: ?>
        <button type="button" class="btn-jfn-secondary" disabled title="Belum ada PRO yang keempat WO-nya selesai &amp; lulus QC">Input PRO Result (0 Siap)</button>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<section class="jfn-card mb-3">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--fields-4">
    <div><label class="form-label jfn-label" for="q">Cari PRO / Produk</label><input class="form-control" id="q" name="q" data-d3-search value="<?= esc($filters['q'] ?? '') ?>" placeholder="No. PRO, kode, atau nama FG"></div>
    <div><label class="form-label jfn-label" for="status">Status QC (IR)</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><option value="Pending QC" <?= ($filters['status'] ?? '') === 'Pending QC' ? 'selected' : '' ?>>Menunggu QC Akhir</option><option value="Inspected" <?= ($filters['status'] ?? '') === 'Inspected' ? 'selected' : '' ?>>Sudah Diinspeksi QC</option></select></div>
    <div><label class="form-label jfn-label" for="date_from">Hasil Dicatat Dari</label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from'] ?? '', 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="date_to">Sampai</label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to'] ?? '', 'attr') ?>"></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/results'), 'submitLabel' => 'Terapkan Filter']) ?>
  </form>
</section>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= ! empty($canViewFinancials) ? 'Daftar PRO Result &amp; Snapshot HPP' : 'Daftar PRO Result' ?></h2>
    <span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data hasil filter</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col">No. PRO</th>
          <th scope="col">Produk Jadi (FG)</th>
          <th scope="col" class="jfn-num">Target</th>
          <th scope="col" class="jfn-num">Hasil Aktual</th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Total HPP Snapshot</th>
          <th scope="col" class="jfn-num">HPP / Unit Final</th><?php endif; ?>
          <th scope="col">Status QC (IR)</th>
          <th scope="col" class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['qty_target'], 'attr') ?>"><?= esc($fmtNum($row['qty_target'])) ?> pcs</td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $row['qty_produced'], 'attr') ?>"><?= esc($fmtNum($row['qty_produced'])) ?> pcs</td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['total_hpp_snapshot'], 'attr') ?>"><?= esc($fmtRp($row['total_hpp_snapshot'])) ?></td>
          <td class="jfn-num d3-money fw-semibold" data-order="<?= esc((string) $row['hpp_per_unit_snapshot'], 'attr') ?>"><?= esc($fmtRp($row['hpp_per_unit_snapshot'])) ?></td><?php endif; ?>
          <td data-order="<?= esc((string) $row['status'], 'attr') ?>"><span class="jfn-chip <?= $row['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($row['status'] === 'Inspected' ? 'Sudah Diinspeksi QC' : 'Menunggu QC Akhir') ?></span></td>
          <td>
            <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/results/' . $row['id']) ?>">Detail</a><?php endif; ?>
            <?php if (! empty($canQcInspect) && ($row['status'] ?? '') === 'Pending QC'): ?><a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('qc/inspection-reports/create?pro_result_id=' . (int) $row['id']) ?>">Isi IR QC</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
