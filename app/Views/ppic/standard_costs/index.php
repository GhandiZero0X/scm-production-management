<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master Harga Standar Item</h1>
    <p class="jfn-caption mt-1 mb-0">Harga standar bahan baku, jasa utilitas, dan bahan QC. Satu harga aktif per item, harga lama tetap jadi riwayat.</p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <a class="btn-jfn-secondary" href="<?= site_url('master/standard-costs/export.csv?' . http_build_query($filters)) ?>">Export CSV</a>
    <?php if ($canManage): ?><a class="btn-jfn-primary" href="<?= site_url('master/standard-costs/create') ?>">Tambah Harga</a><?php endif; ?>
  </div>
</div>
<?php if (! empty($success)): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
<?php if (! empty($error)): ?><div class="alert alert-warning"><?= esc($error) ?></div><?php endif; ?>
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
  <div class="jfn-card-header"><h2 class="jfn-h3">Daftar Harga Standar</h2><span class="jfn-chip jfn-chip-green"><?= esc((string) $result['total']) ?> data</span></div>
  <div class="jfn-table-wrap ppic-table-wrap"><table class="jfn-table ppic-table">
    <thead><tr><th>Item</th><th>Jenis</th><th>Satuan</th><th class="jfn-num">Harga Standar</th><th>Tanggal Berlaku</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php if ($result['rows'] === []): ?><tr><td colspan="7" class="text-center">Tidak ada harga standar yang cocok dengan filter.</td></tr><?php endif; ?>
    <?php foreach ($result['rows'] as $row): ?>
      <tr>
        <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
        <td><?= esc($row['item_type']) ?></td><td><?= esc($row['unit_code']) ?></td>
        <td class="jfn-num">Rp <?= esc(number_format($row['standard_cost'], 2, ',', '.')) ?></td>
        <td><?= esc(date('d-m-Y', strtotime($row['effective_date']))) ?></td>
        <td><span class="jfn-chip <?= $row['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= esc($row['status_label']) ?></span></td>
        <td><div class="ppic-row-actions"><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id']) ?>">Detail</a><?php if ($canManage): ?><a class="btn-jfn-ghost btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id'] . '/edit') ?>">Ubah</a><?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($result['pages'] > 1): ?><nav class="ppic-pagination" aria-label="Halaman harga standar"><?php for ($i = 1; $i <= $result['pages']; $i++): ?><a class="<?= $i === $result['page'] ? 'active' : '' ?>" href="<?= site_url('master/standard-costs?' . http_build_query($filters + ['page' => $i, 'per_page' => $result['per_page']])) ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
</section>
<?= $this->endSection() ?>
