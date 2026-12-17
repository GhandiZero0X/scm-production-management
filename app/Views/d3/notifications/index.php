<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$pendingWos   = $notifData['pending_material'] ?? [];
$spbbLanjutan = $notifData['spbb_lanjutan'] ?? [];
$nearExpiry   = $notifData['near_expiry'] ?? [];
$totalNotif   = count($pendingWos) + count($spbbLanjutan) + count($nearExpiry);
$canViewWo    = $canViewWo ?? false;
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Notifikasi Produksi (PPIC)</h1>
    <p class="jfn-caption mt-1 mb-0">
      Pemantauan peringatan Pending Material, pengecualian pengajuan SPBB Lanjutan, dan sisa bahan baku WH-PROD mendekati kedaluwarsa.
    </p>
  </div>
  <span class="jfn-chip jfn-chip-amber"><?= $totalNotif ?> Notifikasi Aktif</span>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--red"><div class="jfn-kpi-title">WO Pending Material</div><div class="jfn-kpi-value"><?= count($pendingWos) ?> WO</div><div class="jfn-kpi-caption">Tertahan karena stok kurang</div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">Pengajuan SPBB Lanjutan</div><div class="jfn-kpi-value"><?= count($spbbLanjutan) ?> Dokumen</div><div class="jfn-kpi-caption">Pengecualian bahan cadangan habis<?= count($spbbLanjutan) >= 100 ? ' (100 dokumen pertama)' : '' ?></div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">WH-PROD Near-Expiry</div><div class="jfn-kpi-value"><?= count($nearExpiry) ?> Batch</div><div class="jfn-kpi-caption">Prioritas pemakaian FEFO<?= count($nearExpiry) >= 25 ? ' (25 batch pertama)' : '' ?></div></div></div>
</div>

<!-- 1. Pending Material -->
<section class="jfn-info-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">1. Work Order Tertahan (Pending Material)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead><tr><th>No. WO</th><th>No. PRO</th><th>Tahap</th><th>Produk FG</th><th class="jfn-num">Target</th><th class="no-sort">Aksi</th></tr></thead>
      <tbody>
      <?php if ($pendingWos === []): ?>
        <tr><td colspan="6" class="text-center jfn-caption">Tidak ada WO berstatus Pending Material.</td></tr>
      <?php endif; ?>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></td>
          <td><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $wo['qty_target'], 'attr') ?>"><?= esc(number_format((float) $wo['qty_target'], 0, ',', '.')) ?> pcs</td>
          <td><?php if ($canViewWo): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders/' . $wo['id']) ?>"><?= ($wo['wo_type'] ?? '') === 'QC' ? 'Pantau WO-QC' : 'Pantau WO' ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 2. Pengajuan SPBB Lanjutan -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">2. Notifikasi Pengajuan SPBB Lanjutan (Evaluasi Takaran BOM)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead><tr><th>No. SPBB Lanjutan</th><th>Work Order</th><th>Acuan SPBB Awal</th><th>Alasan Bahan Habis</th><th>Status Gudang</th></tr></thead>
      <tbody>
      <?php if ($spbbLanjutan === []): ?>
        <tr><td colspan="5" class="text-center jfn-caption">Tidak ada pengajuan SPBB Lanjutan.</td></tr>
      <?php endif; ?>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php $st = (string) ($spbb['status'] ?? 'Requested'); ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? '-'))) ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? 'SPBB #' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($st === 'Posted' ? 'Sudah Diserahkan' : 'Menunggu Gudang') ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 3. Near-Expiry WH-PROD -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">3. Sisa Bahan WH-PROD Mendekati Kedaluwarsa (Near-Expiry)</h2>
    <span class="jfn-chip jfn-chip-gold"><?= count($nearExpiry) ?> batch</span>
  </div>
  <?php if (count($nearExpiry) >= 25): ?><p class="jfn-caption">Menampilkan 25 batch pertama dari service stok. Prioritaskan batch dengan tanggal kedaluwarsa paling awal.</p><?php endif; ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="2" data-dt-order-dir="asc">
      <thead><tr><th>Item</th><th>Batch</th><th>Tgl Kedaluwarsa</th><th>Status Umur</th><th class="jfn-num">Saldo WH-PROD</th></tr></thead>
      <tbody>
      <?php if ($nearExpiry === []): ?>
        <tr><td colspan="5" class="text-center jfn-caption">Tidak ada batch WH-PROD yang mendekati kedaluwarsa.</td></tr>
      <?php endif; ?>
      <?php foreach ($nearExpiry as $batch): ?>
        <?php
        $age = (string) ($batch['age_status'] ?? 'NEAR_EXPIRY');
        $ageLabel = match ($age) {
            'EXPIRED'     => 'Kedaluwarsa',
            'NEAR_EXPIRY' => 'Mendekati Kedaluwarsa',
            'AKTIF'       => 'Aktif',
            default       => $age,
        };
        $expiredDate = (string) ($batch['expired_date'] ?? '');
        $expiredLabel = $expiredDate !== '' && strtotime($expiredDate) !== false ? date('d/m/Y', strtotime($expiredDate)) : '-';
        $qtyFormatted = rtrim(rtrim(number_format((float) ($batch['qty_on_hand'] ?? 0), 4, ',', '.'), '0'), ',');
        ?>
        <tr>
          <td><strong><?= esc($batch['item_code'] ?? '-') ?></strong><br><span class="jfn-caption"><?= esc($batch['item_name'] ?? '-') ?></span></td>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($batch['batch_number'] ?? '-') ?></span></td>
          <td data-order="<?= esc($expiredDate, 'attr') ?>"><?= esc($expiredLabel) ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : 'jfn-chip-amber' ?>"><?= esc($ageLabel) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($batch['qty_on_hand'] ?? 0), 'attr') ?>"><?= esc($qtyFormatted) ?> <?= esc($batch['unit_code'] ?? '') ?></td>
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
