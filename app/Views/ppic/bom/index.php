<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $queryStr = http_build_query($filters); ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master BOM <?php if (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">Takaran bahan fisik sudah dilebihkan sebagai cadangan perbaikan QC. Jasa utilitas masuk HPP dan tidak memicu SPBB. KPI dihitung dari semua BOM, tabel mengikuti filter.</p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExport ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/bom/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/bom/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/create') ?>">+ Tambah BOM</a>
    <?php endif; ?>
  </div>
</div>
<?php
$bomRows     = $result['rows'] ?? [];
$activeCount = (int) ($kpis['active'] ?? count(array_filter($bomRows, static fn (array $r): bool => ! empty($r['is_active']))));
$inactiveCnt = (int) ($kpis['inactive'] ?? (count($bomRows) - $activeCount));
$fgCount     = (int) ($kpis['products'] ?? count(array_unique(array_map(static fn (array $r): int => (int) ($r['item_fg_id'] ?? 0), $bomRows))));
?>
<div class="row g-3 mb-3">
  <div class="col-12 col-md-4">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">BOM Aktif (Siap PRO)</div>
      <div class="jfn-kpi-value"><?= esc((string) $activeCount) ?> BOM</div>
      <div class="jfn-kpi-caption">1 BOM aktif per produk jadi</div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Total Produk FG</div>
      <div class="jfn-kpi-value"><?= esc((string) $fgCount) ?> Produk</div>
      <div class="jfn-kpi-caption">Memiliki resep Master BOM</div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Riwayat / Nonaktif</div>
      <div class="jfn-kpi-value"><?= esc((string) $inactiveCnt) ?> Versi</div>
      <div class="jfn-kpi-caption">Tetap tersimpan untuk snapshot PRO lama</div>
    </div>
  </div>
</div>
<section class="jfn-info-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div><label class="form-label jfn-label" for="q">Cari produk</label><input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama produk"></div>
    <div><label class="form-label jfn-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Aktif</option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option></select></div>
    <div><label class="form-label jfn-label" for="version">Versi</label><input class="form-control" id="version" name="version" type="number" min="1" value="<?= esc($filters['version']) ?>"></div>
    <div class="ppic-filter-actions"><button class="btn-jfn-primary" type="submit">Filter</button><a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>">Reset</a></div>
  </form>
</section>
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Daftar Master BOM</h2><span class="jfn-chip jfn-chip-green"><?= esc((string) $result['total']) ?> data hasil filter</span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th>Produk</th><th>Versi</th><th>Status</th><th>Level / Item</th><th class="jfn-num">Estimasi HPP per PCS</th><th class="no-sort">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($result['rows'] as $row): ?>
        <tr>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td data-order="<?= esc((string) $row['version'], 'attr') ?>">v<?= esc((string) $row['version']) ?></td>
          <td data-order="<?= $row['is_active'] ? '2' : (! empty($row['awaiting_qc']) ? '1' : '0') ?>">
            <span class="jfn-chip <?= $row['is_active'] ? 'jfn-chip-green' : (! empty($row['awaiting_qc']) ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
              <?= $row['is_active'] ? 'Aktif' : (! empty($row['awaiting_qc']) ? 'Menunggu QC' : 'Nonaktif') ?>
            </span>
          </td>
          <td data-order="<?= esc((string) $row['item_count'], 'attr') ?>"><?= esc((string) $row['level_count']) ?> level / <?= esc((string) $row['item_count']) ?> item</td>
          <td class="jfn-num" data-order="<?= esc((string) $row['estimated_hpp_per_unit']) ?>">Rp <?= esc(number_format($row['estimated_hpp_per_unit'], 2, ',', '.')) ?></td>
          <td>
            <div class="ppic-row-actions">
              <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id']) ?>">Detail</a><?php endif; ?>
              <?php if ($canManage): ?><a class="btn-jfn-ghost btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id'] . '/edit') ?>">Ubah</a><?php endif; ?>
            </div>
          </td>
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
