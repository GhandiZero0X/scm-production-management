<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php $queryStr = http_build_query($filters); ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master BOM</h1>
  </div>
  <div class="jfn-page-actions ppic-actions">

    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/create') ?>">+ Tambah Master BOM</a>
    <?php endif; ?>
  </div>
</div>
<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div><label class="form-label jfn-label" for="q">Cari produk</label><input class="form-control" id="q" name="q" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama produk"></div>
    <div><label class="form-label jfn-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Default Aktif</option><option value="waiting_activation" <?= $filters['status'] === 'waiting_activation' ? 'selected' : '' ?>>Menunggu Aktivasi</option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option></select></div>
    <div><label class="form-label jfn-label" for="version">Versi</label><select class="form-select" id="version" name="version"><option value="">Semua versi</option><?php foreach (($versions ?? []) as $versionOption): ?><option value="<?= esc((string) $versionOption) ?>" <?= (string) $filters['version'] === (string) $versionOption ? 'selected' : '' ?>>v<?= esc((string) $versionOption) ?></option><?php endforeach; ?></select></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/bom'), 'submitLabel' => 'Terapkan']) ?>
  </form>
</section>
<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Master BOM</h2><span class="jfn-chip jfn-chip-green"><?= esc((string) $result['total']) ?> baris</span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th scope="col">Produk</th><th scope="col">Versi</th><th scope="col">Status</th><th scope="col">Level / Item</th><th scope="col">Dibuat</th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">HPP / PCS</th><?php endif; ?><th scope="col" class="no-sort d3-sticky-action">Aksi</th></tr></thead>
      <tbody>
      <?php if ($result['rows'] === []): ?>
        <tr><td colspan="<?= ! empty($canViewFinancials) ? 7 : 6 ?>" class="jfn-empty-state">Belum ada Master BOM sesuai filter.</td></tr>
      <?php endif; ?>
      <?php foreach ($result['rows'] as $row): ?>
        <tr>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td data-order="<?= esc((string) $row['version'], 'attr') ?>">v<?= esc((string) $row['version']) ?></td>
          <td data-order="<?= $row['is_active'] ? '2' : (! empty($row['awaiting_activation']) ? '1' : '0') ?>">
            <span class="jfn-chip <?= ($row['status'] ?? '') === 'ACTIVE' ? 'jfn-chip-green' : (($row['status'] ?? '') === 'WAITING_QC' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
              <?= esc($row['status_label'] ?? 'Nonaktif') ?>
            </span>
          </td>
          <td data-order="<?= esc((string) $row['item_count'], 'attr') ?>"><?= esc((string) $row['level_count']) ?> level / <?= esc((string) $row['item_count']) ?> item</td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['estimated_hpp_per_unit']) ?>">Rp <?= esc(number_format($row['estimated_hpp_per_unit'], 2, ',', '.')) ?></td><?php endif; ?>
          <td class="d3-sticky-action">
            <div class="ppic-row-actions">
              <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id']) ?>">Detail</a><?php endif; ?>
              <?php if ($canManage): ?><a class="btn-jfn-ghost btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id'] . '/edit') ?>">Buat Versi Baru</a><?php endif; ?>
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
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
