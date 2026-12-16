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
$history = $detail['history'] ?? [];
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('master/standard-costs') ?>">Kembali ke Daftar Harga Standar</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($detail['item_code']) ?> - <?= esc($detail['item_name']) ?></h1>
      <span class="jfn-chip <?= $detail['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= esc($detail['status_label']) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0"><?= esc($typeLabel((string) $detail['item_type'])) ?> | Satuan dasar: <?= esc($detail['unit_code']) ?> (<?= esc($detail['unit_name']) ?>)</p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('master/standard-costs/' . $detail['id'] . '/edit') ?>">Ubah Harga</a>
    <?php endif; ?>
  </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Harga Standar</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['standard_cost'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Per <?= esc($detail['unit_code']) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Tanggal Berlaku</div>
      <div class="jfn-kpi-value"><?= esc(date('d/m/Y', strtotime($detail['effective_date']))) ?></div>
      <div class="jfn-kpi-caption">Acuan snapshot HPP saat PRO dibuat</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Status Item Master</div>
      <div class="jfn-kpi-value"><?= $detail['item_is_active'] ? 'Aktif' : 'Nonaktif' ?></div>
      <div class="jfn-kpi-caption">Jenis: <?= esc($typeLabel((string) $detail['item_type'])) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Riwayat Perubahan</div>
      <div class="jfn-kpi-value"><?= esc((string) count($history)) ?> Versi</div>
      <div class="jfn-kpi-caption">Data harga lama tetap tersimpan</div>
    </div>
  </div>
</div>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Riwayat Harga Standar Item</h2>
    <span class="jfn-caption">Baris tersorot adalah versi harga yang sedang dibuka</span>
  </div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table">
      <thead>
        <tr>
          <th>Tanggal Berlaku</th>
          <th class="jfn-num">Harga Standar</th>
          <th class="jfn-num">Selisih vs Sebelumnya</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($history as $idx => $row): ?>
        <?php
        $prevRow = $history[$idx + 1] ?? null;
        $deltaHtml = '<span class="jfn-caption">-</span>';
        if ($prevRow !== null && (float) $prevRow['standard_cost'] > 0) {
            $diff = (float) $row['standard_cost'] - (float) $prevRow['standard_cost'];
            $pct  = ($diff / (float) $prevRow['standard_cost']) * 100;
            $sign = $diff > 0 ? '+' : '';
            $cls  = $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : 'text-muted');
            $deltaHtml = '<span class="' . $cls . ' fw-semibold">' . $sign . 'Rp ' . esc(number_format($diff, 2, ',', '.')) . ' (' . $sign . number_format($pct, 1, ',', '.') . '%)</span>';
        }
        ?>
        <tr class="<?= $row['id'] === $detail['id'] ? 'is-selected' : '' ?>">
          <td><?= esc(date('d/m/Y', strtotime($row['effective_date']))) ?></td>
          <td class="jfn-num fw-semibold">Rp <?= esc(number_format($row['standard_cost'], 2, ',', '.')) ?></td>
          <td class="jfn-num"><?= $deltaHtml ?></td>
          <td><span class="jfn-chip <?= $row['is_active'] ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= esc($row['status_label']) ?></span></td>
          <td><?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id']) ?>">Lihat</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>
