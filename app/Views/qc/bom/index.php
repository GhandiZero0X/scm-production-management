<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$filters  = $filters ?? ['q' => '', 'status' => '', 'version' => ''];
$result   = $result ?? ['rows' => [], 'total' => 0];
$canQcBom = $canQcBom ?? false;
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Master BOM (Isi Level 4 QC) <span class="jfn-chip jfn-chip-blue ms-2">Khusus QC Inspector</span></h1>
    <p class="jfn-caption mt-1 mb-0">Pilih Master BOM untuk melihat resep PPIC (L1–L3) dan mengisi kebutuhan consumable Level 4 (WO-QC).</p>
  </div>
</div>

<?php if (session()->getFlashdata('success')): ?>
  <div class="jfn-alert jfn-alert-success mb-3"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div>
      <label class="form-label jfn-label" for="q">Cari produk</label>
      <input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="Kode atau nama produk">
    </div>
    <div>
      <label class="form-label jfn-label" for="status">Status</label>
      <select class="form-select" id="status" name="status">
        <option value="">Semua status</option>
        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Default Aktif</option>
        <option value="waiting_qc" <?= $filters['status'] === 'waiting_qc' ? 'selected' : '' ?>>Menunggu QC</option>
        <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>
    <div>
      <label class="form-label jfn-label" for="version">Versi</label>
      <select class="form-select" id="version" name="version"><option value="">Semua versi</option><?php foreach (($versions ?? []) as $versionOption): ?><option value="<?= esc((string) $versionOption) ?>" <?= (string) $filters['version'] === (string) $versionOption ? 'selected' : '' ?>>v<?= esc((string) $versionOption) ?></option><?php endforeach; ?></select>
    </div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('qc/bom'), 'submitLabel' => 'Filter']) ?>
  </form>
</section>

<section class="jfn-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Daftar Master BOM</h2>
    <span class="jfn-chip jfn-chip-green"><?= esc((string) ($result['total'] ?? count($result['rows'] ?? []))) ?> data hasil filter</span>
  </div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead>
        <tr>
          <th>Produk</th>
          <th>Versi</th>
          <th>Status</th>
          <th>Level / Item</th>
          <th>Dibuat</th>
          <th>Diperbarui</th>
          <th class="jfn-num">Estimasi HPP per PCS</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach (($result['rows'] ?? []) as $row): ?>
        <?php $awaitingQc = ! empty($row['awaiting_qc']); ?>
        <tr>
          <td>
            <strong><?= esc($row['item_code']) ?></strong><br>
            <span class="jfn-caption"><?= esc($row['item_name']) ?></span>
          </td>
          <td data-order="<?= esc((string) $row['version'], 'attr') ?>">v<?= esc((string) $row['version']) ?></td>
          <td data-order="<?= $row['is_active'] ? '2' : ($awaitingQc ? '1' : '0') ?>">
            <span class="jfn-chip <?= $row['is_active'] ? 'jfn-chip-green' : ($awaitingQc ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
              <?= esc($row['status_label'] ?? ($row['is_active'] ? 'Default Aktif' : ($awaitingQc ? 'Menunggu QC' : 'Nonaktif'))) ?>
            </span>
          </td>
          <td data-order="<?= esc((string) $row['item_count'], 'attr') ?>"><?= esc((string) $row['level_count']) ?> level / <?= esc((string) $row['item_count']) ?> item</td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['updated_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['updated_at'] ?? null)) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['estimated_hpp_per_unit']) ?>">Rp <?= esc(number_format((float) $row['estimated_hpp_per_unit'], 2, ',', '.')) ?></td>
          <td>
            <div class="ppic-row-actions">
              <a class="<?= $awaitingQc ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm" href="<?= site_url('qc/bom/' . (int) $row['id']) ?>">
                <?= $awaitingQc ? 'Isi Kebutuhan QC (L4)' : 'Detail &amp; Ubah L4' ?>
              </a>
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
<?= $this->endSection() ?>
