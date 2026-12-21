<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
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

<div class="d3-kpi-grid d3-kpi-grid--3">
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--red"><div class="jfn-kpi-title">WO Pending Material</div><div class="jfn-kpi-value"><?= count($pendingWos) ?> WO</div><div class="jfn-kpi-caption">Tertahan karena stok kurang</div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">Pengajuan SPBB Lanjutan</div><div class="jfn-kpi-value"><?= count($spbbLanjutan) ?> Dokumen</div><div class="jfn-kpi-caption">Pengecualian bahan cadangan habis<?= count($spbbLanjutan) >= 100 ? ' (100 dokumen pertama)' : '' ?></div></div></div>
  <div class="col-md-4"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">WH-PROD Near-Expiry</div><div class="jfn-kpi-value"><?= count($nearExpiry) ?> Batch</div><div class="jfn-kpi-caption">Prioritas pemakaian FEFO<?= count($nearExpiry) >= 25 ? ' (25 batch pertama)' : '' ?></div></div></div>
</div>

<!-- 1. Pending Material -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">1. Work Order Tertahan (Pending Material)</h2></div>
  <?php if ($pendingWos === []): ?><p class="jfn-caption mb-0">Tidak ada WO (perintah kerja) yang menunggu bahan. Semua bahan yang dibutuhkan sudah tersedia.</p><?php else: ?>
  <?php if ($spbbLanjutan === []): ?><p class="jfn-caption mb-0">Tidak ada pengajuan SPBB Lanjutan (permintaan bahan tambahan). Belum ada yang perlu ditindaklanjuti.</p><?php else: ?>
  <?php if ($nearExpiry === []): ?><p class="jfn-caption mb-0">Tidak ada batch WH-PROD (gudang produksi) yang mendekati kedaluwarsa. Kondisi stok aman.</p><?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead><tr><th scope="col">No. WO</th><th scope="col">No. PRO</th><th scope="col">Tahap</th><th scope="col">Produk FG</th><th scope="col" class="jfn-num">Target</th><th scope="col" class="no-sort">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></td>
          <td><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $wo['qty_target'], 'attr') ?>"><?= esc(number_format((float) $wo['qty_target'], 0, ',', '.')) ?> <?= in_array($wo['wo_type'] ?? '', ['L1','L2'], true) ? 'kg' : 'pcs' ?></td>
          <td><?php if ($canViewWo): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders/' . $wo['id']) ?>"><?= ($wo['wo_type'] ?? '') === 'QC' ? 'Pantau WO-QC' : 'Pantau WO' ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<!-- 2. Pengajuan SPBB Lanjutan -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">2. Notifikasi Pengajuan SPBB Lanjutan (Evaluasi Takaran BOM)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead><tr><th scope="col">No. SPBB Lanjutan</th><th scope="col">Work Order</th><th scope="col">Acuan SPBB Awal</th><th scope="col">Alasan Bahan Habis</th><th scope="col">Status Gudang</th></tr></thead>
      <tbody>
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
  <?php endif; ?>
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
      <thead><tr><th scope="col">Item</th><th scope="col">Batch</th><th scope="col">Tgl Kedaluwarsa</th><th scope="col">Status Umur</th><th scope="col" class="jfn-num">Saldo WH-PROD</th></tr></thead>
      <tbody>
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
        $expiredLabel = formatDisplayWib($expiredDate !== '' ? $expiredDate : null, 'd/m/Y', '-');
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
  <?php endif; ?>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
