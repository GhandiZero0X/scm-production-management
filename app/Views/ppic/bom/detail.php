<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$typeLabel = static fn (string $t): string => match ($t) {
    'RM'            => 'Bahan Baku',
    'JASA'          => 'Jasa Utilitas',
    'QC_CONSUMABLE' => 'Bahan QC',
    default         => $t,
};
$typeChip = static fn (string $t): string => match ($t) {
    'RM'            => 'jfn-chip-amber',
    'JASA'          => 'jfn-chip-blue',
    'QC_CONSUMABLE' => 'jfn-chip-green',
    default         => 'jfn-chip-gray',
};
$totalItemsCount = count($detail['requirements'] ?? []);
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/bom') ?>">Kembali ke Daftar Master BOM</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($detail['item_code']) ?> - <?= esc($detail['item_name']) ?></h1>
      <span class="jfn-chip jfn-chip-gold">Versi <?= esc((string) $detail['version']) ?></span>
      <span class="jfn-chip <?= $detail['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= $detail['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0"><?= esc((string) ($detail['notes'] ?: 'Resep terpadu per unit beserta cadangan perbaikan QC.')) ?></p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/' . $detail['id'] . '/edit') ?>">Ubah BOM</a>
      <form method="post" action="<?= site_url('production/bom/' . $detail['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="<?= $detail['is_active'] ? 'Nonaktifkan Master BOM?' : 'Aktifkan Master BOM?' ?>" data-confirm-msg="<?= $detail['is_active'] ? 'BOM nonaktif tidak dapat dipilih saat pembuatan PRO baru.' : 'Versi BOM aktif lain untuk produk ini akan otomatis dinonaktifkan.' ?>" data-confirm-ok="<?= $detail['is_active'] ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' ?>" data-confirm-variant="<?= $detail['is_active'] ? 'danger' : 'primary' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="is_active" value="<?= $detail['is_active'] ? '0' : '1' ?>">
        <button class="btn-jfn-secondary" type="submit"><?= $detail['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Estimasi HPP / PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_per_unit'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Berdasarkan harga standar aktif</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Estimasi <?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Hasil simulasi kebutuhan</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Komponen Resep</div>
      <div class="jfn-kpi-value"><?= esc((string) $totalItemsCount) ?> Item</div>
      <div class="jfn-kpi-caption">Tersebar di 4 tahap WO (L1-L4)</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Pemakaian di PRO</div>
      <div class="jfn-kpi-value"><?= esc((string) $detail['used_by_pro']) ?> PRO</div>
      <div class="jfn-kpi-caption">Ubah BOM akan membuat versi baru</div>
    </div>
  </div>
</div>

<!-- Simulasi Hitung Kebutuhan -->
<section class="jfn-info-card mb-3">
  <form method="get" class="ppic-estimate-form">
    <div>
      <label class="form-label jfn-label" for="qty">Simulasi Jumlah Produksi (PCS)</label>
      <input class="form-control" id="qty" name="qty" type="number" min="0.0001" step="0.0001" value="<?= esc((string) $detail['qty']) ?>">
    </div>
    <button class="btn-jfn-primary" type="submit">Hitung Kebutuhan</button>
    <div class="jfn-caption">Masukkan jumlah rencana produksi untuk melihat proyeksi kebutuhan bahan &amp; biaya per komponen di bawah.</div>
  </form>
</section>

<!-- Tab Interaktif: Ringkasan & Per Tahap L1-L4 -->
<section class="jfn-card">
  <ul class="nav nav-tabs mb-3" id="bomDetailTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active fw-semibold" id="tab-summary-btn" data-bs-toggle="tab" data-bs-target="#tab-summary" type="button" role="tab">Ringkasan Kebutuhan (<?= $totalItemsCount ?>)</button>
    </li>
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <?php if ($lno === 4 && empty($level['items']) && (float) ($level['overhead_utility_rate'] ?? 0) <= 0) continue; ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-lvl-<?= $lno ?>-btn" data-bs-toggle="tab" data-bs-target="#tab-lvl-<?= $lno ?>" type="button" role="tab">
          L<?= $lno ?> <?= esc($level['level_name']) ?><?= $lno === 4 ? ' (WO-QC)' : '' ?>
        </button>
      </li>
    <?php endforeach; ?>
  </ul>

  <div class="tab-content">
    <!-- Tab Ringkasan -->
    <div class="tab-pane fade show active" id="tab-summary" role="tabpanel">
      <div class="jfn-table-wrap ppic-table-wrap">
        <table class="jfn-table ppic-table">
          <thead>
            <tr>
              <th>Item</th>
              <th>Jenis</th>
              <th class="jfn-num">Kebutuhan Total (<?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS)</th>
              <th class="jfn-num">Subtotal Biaya</th>
              <th>Alur Gudang (SPBB)</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($detail['requirements'] as $row): ?>
            <tr>
              <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
              <td><span class="jfn-chip <?= $typeChip((string) $row['item_type']) ?>"><?= esc($typeLabel((string) $row['item_type'])) ?></span></td>
              <td class="jfn-num"><?= esc(number_format($row['qty_required'], 4, ',', '.')) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num fw-semibold">Rp <?= esc(number_format($row['subtotal'], 2, ',', '.')) ?></td>
              <td><?= $row['needs_spbb'] ? '<span class="jfn-chip jfn-chip-amber">Ya (SPBB)</span>' : '<span class="jfn-chip jfn-chip-gray">Non-Gudang (Utilitas)</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Tab Per Level L1-L4 -->
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <?php if ($lno === 4 && empty($level['items']) && (float) ($level['overhead_utility_rate'] ?? 0) <= 0) continue; ?>
      <div class="tab-pane fade" id="tab-lvl-<?= $lno ?>" role="tabpanel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div class="jfn-caption">Tarif overhead utilitas preset: <strong>Rp <?= esc(number_format($level['overhead_utility_rate'], 2, ',', '.')) ?></strong> / PCS</div>
          <span class="jfn-chip jfn-chip-green">Biaya Tahap: Rp <?= esc(number_format($level['estimated_cost_per_unit'], 2, ',', '.')) ?> / PCS</span>
        </div>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead>
              <tr>
                <th>Item</th>
                <th>Jenis</th>
                <th class="jfn-num">Takaran / PCS</th>
                <th class="jfn-num">Kebutuhan Total</th>
                <th class="jfn-num">Harga Standar</th>
                <th class="jfn-num">Subtotal / PCS</th>
                <th>Keterangan</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($level['items'] as $item): ?>
              <tr>
                <td><strong><?= esc($item['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($item['item_name']) ?></span></td>
                <td><span class="jfn-chip <?= $typeChip((string) $item['item_type']) ?>"><?= esc($typeLabel((string) $item['item_type'])) ?></span></td>
                <td class="jfn-num"><?= esc(number_format($item['qty_per_unit'], 4, ',', '.')) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= esc(number_format($item['qty_required'], 4, ',', '.')) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= $item['active_standard_cost'] === null ? '<span class="text-danger">Belum ada harga aktif</span>' : 'Rp ' . esc(number_format($item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= $item['subtotal_per_unit'] === null ? '-' : 'Rp ' . esc(number_format($item['subtotal_per_unit'], 2, ',', '.')) ?></td>
                <td><?= esc($item['spbb_note']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?= $this->endSection() ?>
