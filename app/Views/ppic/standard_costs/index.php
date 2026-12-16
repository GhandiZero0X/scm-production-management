<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $queryStr = http_build_query($filters); ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master Harga Standar Item <?php if (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">Harga standar bahan baku, jasa utilitas, dan bahan QC. Satu harga aktif per item, harga lama tetap jadi riwayat.</p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExportCsv ?? $canManage): ?>
      <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('master/standard-costs/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
        <span>Export CSV</span>
      </a>
    <?php endif; ?>
    <?php if ($canExportPdf ?? $canManage): ?>
      <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('master/standard-costs/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        <span>Unduh PDF</span>
      </a>
    <?php endif; ?>
    <?php if ($canManage): ?><a class="btn-jfn-primary" href="<?= site_url('master/standard-costs/create') ?>">+ Tambah Harga</a><?php endif; ?>
  </div>
</div>
<section class="jfn-info-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q">Cari item</label><input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama item"></div>
    <div><label class="form-label jfn-label" for="item_type">Jenis</label><select class="form-select" id="item_type" name="item_type"><option value="">Semua jenis</option><?php foreach (['RM' => 'Bahan Baku', 'JASA' => 'Jasa Utilitas', 'QC_CONSUMABLE' => 'Bahan QC'] as $value => $label): ?><option value="<?= $value ?>" <?= $filters['item_type'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label jfn-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">Semua status</option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Aktif</option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif atau riwayat</option></select></div>
    <div><label class="form-label jfn-label" for="date_from">Berlaku dari</label><input class="form-control" type="date" id="date_from" name="date_from" value="<?= esc($filters['date_from']) ?>"></div>
    <div><label class="form-label jfn-label" for="date_to">Sampai</label><input class="form-control" type="date" id="date_to" name="date_to" value="<?= esc($filters['date_to']) ?>"></div>
    <div class="ppic-filter-actions"><button class="btn-jfn-primary" type="submit">Filter</button><a class="btn-jfn-secondary" href="<?= site_url('master/standard-costs') ?>">Reset</a></div>
  </form>
</section>
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Daftar Harga Standar</h2><span class="jfn-chip jfn-chip-green"><?= esc((string) $result['total']) ?> data hasil filter</span></div>
  <div class="jfn-table-wrap ppic-table-wrap"><table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="asc">
    <thead><tr><th>Item</th><th>Jenis</th><th>Satuan</th><th class="jfn-num">Harga Standar</th><th>Tanggal Berlaku</th><th>Status</th><th class="no-sort">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($result['rows'] as $row): ?>
      <tr>
        <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
        <td><?= esc($row['item_type']) ?></td><td><?= esc($row['unit_code']) ?></td>
        <td class="jfn-num" data-order="<?= esc((string) $row['standard_cost']) ?>">Rp <?= esc(number_format($row['standard_cost'], 2, ',', '.')) ?></td>
        <td data-order="<?= esc($row['effective_date']) ?>"><?= esc(date('d-m-Y', strtotime($row['effective_date']))) ?></td>
        <td data-order="<?= esc((string) $row['status_label'], 'attr') ?>"><span class="jfn-chip <?= $row['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= esc($row['status_label']) ?></span></td>
        <td><div class="ppic-row-actions"><?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id']) ?>">Detail</a><?php endif; ?><?php if ($canManage): ?><a class="btn-jfn-ghost btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id'] . '/edit') ?>">Ubah</a><?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<?= $this->include('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
