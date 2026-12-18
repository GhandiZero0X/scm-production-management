<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $queryStr = http_build_query($filters); ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master BOM <?php if (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">Kelola resep Master BOM per produk jadi (FG) dan versi aktifnya.</p>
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
<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div><label class="form-label jfn-label" for="q">Cari produk</label><input class="form-control" id="q" name="q" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama produk"></div>
    <div><label class="form-label jfn-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Default Aktif</option><option value="waiting_qc" <?= $filters['status'] === 'waiting_qc' ? 'selected' : '' ?>>Menunggu QC</option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option></select></div>
    <div><label class="form-label jfn-label" for="version">Versi</label><select class="form-select" id="version" name="version"><option value="">Semua versi</option><?php foreach (($versions ?? []) as $versionOption): ?><option value="<?= esc((string) $versionOption) ?>" <?= (string) $filters['version'] === (string) $versionOption ? 'selected' : '' ?>>v<?= esc((string) $versionOption) ?></option><?php endforeach; ?></select></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/bom'), 'submitLabel' => 'Terapkan']) ?>
  </form>
</section>
<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Daftar Master BOM</h2><span class="jfn-chip jfn-chip-green"><?= esc((string) $result['total']) ?> data hasil filter</span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th scope="col">Produk</th><th scope="col">Versi</th><th scope="col">Status</th><th scope="col">Level / Item</th><th scope="col" class="jfn-num">Estimasi HPP per PCS</th><th scope="col" class="no-sort d3-sticky-action">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($result['rows'] as $row): ?>
        <tr>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td data-order="<?= esc((string) $row['version'], 'attr') ?>">v<?= esc((string) $row['version']) ?></td>
          <td data-order="<?= $row['is_active'] ? '2' : (! empty($row['awaiting_qc']) ? '1' : '0') ?>">
            <span class="jfn-chip <?= ($row['status'] ?? '') === 'ACTIVE' ? 'jfn-chip-green' : (($row['status'] ?? '') === 'WAITING_QC' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
              <?= esc($row['status_label'] ?? 'Nonaktif') ?>
            </span>
          </td>
          <td data-order="<?= esc((string) $row['item_count'], 'attr') ?>"><?= esc((string) $row['level_count']) ?> level / <?= esc((string) $row['item_count']) ?> item</td>
          <td class="jfn-num" data-order="<?= esc((string) $row['estimated_hpp_per_unit']) ?>">Rp <?= esc(number_format($row['estimated_hpp_per_unit'], 2, ',', '.')) ?></td>
          <td class="d3-sticky-action">
            <div class="ppic-row-actions">
              <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id']) ?>">Detail</a><?php endif; ?>
              <?php if ($canManage): ?><a class="btn-jfn-ghost btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id'] . '/edit') ?>">Ubah</a><?php endif; ?>
              <?php if ($canManage && ! empty($row['eligible_for_default'])): ?>
                <?php $confirmDefault = ! empty($row['active_version'])
                    ? 'BOM v' . $row['active_version'] . ' yang sekarang Default Aktif akan menjadi Nonaktif. PRO lama tidak berubah. PRO baru akan memakai BOM v' . $row['version'] . '.'
                    : 'Belum ada BOM Default Aktif untuk produk ini. PRO lama tidak berubah. PRO baru akan memakai BOM v' . $row['version'] . '.'; ?>
                <form method="post" action="<?= site_url('production/bom/' . $row['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="Jadikan BOM v<?= esc((string) $row['version']) ?> Default Aktif?" data-confirm-msg="<?= esc($confirmDefault, 'attr') ?>" data-confirm-ok="Ya, Jadikan Default" data-confirm-variant="primary">
                  <?= csrf_field() ?>
                  <input type="hidden" name="is_active" value="1">
                  <button class="btn-jfn-secondary btn-jfn-sm" type="submit">Jadikan Default</button>
                </form>
              <?php endif; ?>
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
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<?= $this->endSection() ?>
