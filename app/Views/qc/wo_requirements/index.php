<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var bool $canManageWoReq
 * @var list<array<string, mixed>> $workOrders
 * @var list<array<string, mixed>> $consumables
 * @var array<string, int> $kpis
 */
$canManageWoReq = $canManageWoReq ?? false;
$workOrders     = $workOrders ?? [];
$consumables    = $consumables ?? [];
$kpis           = $kpis ?? [];

$bootData = [
    'canManageWoReq' => $canManageWoReq,
    'workOrders'     => $workOrders,
    'consumables'    => $consumables,
    'kpis'           => $kpis,
    'urls'           => [
        'store' => site_url('qc/wo-requirements'),
    ],
];
?>
<?php $this->extend('layouts/main'); ?>

<?php $this->section('styles'); ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/qc-wo-requirement.css?v=' . time()) ?>">
<?php $this->endSection(); ?>

<?php $this->section('content'); ?>
<script id="wqrBootData" type="application/json"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<!-- VIEW 1: DAFTAR KEBUTUHAN WO-QC (Selaras production/bom) -->
<div id="wqrListSection">
  <div class="jfn-page-header">
    <div>
      <h1 class="jfn-h1">Kebutuhan WO-QC <?php if (! $canManageWoReq): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
      <p class="jfn-caption mt-1 mb-0">Kelola kebutuhan consumable inspeksi mutu (<code>QC_CONSUMABLE</code>) per Work Order QC sebelum dirilis.</p>
    </div>
    <div class="jfn-page-actions ppic-actions">
      <span class="jfn-chip jfn-chip-blue">Khusus QC Inspector</span>
    </div>
  </div>

  <section class="jfn-card">
    <div class="ppic-filter-grid ppic-filter-grid--bom">
      <div>
        <label class="form-label jfn-label" for="wqrSearchInput">Cari WO-QC / PRO / Produk</label>
        <input class="form-control" id="wqrSearchInput" type="search" placeholder="Nomor WO-QC, PRO, atau nama produk">
      </div>
      <div>
        <label class="form-label jfn-label" for="wqrStatusFilter">Status WO</label>
        <select class="form-select" id="wqrStatusFilter">
          <option value="all">Semua status</option>
          <option value="draft">Draft (Bisa Diisi QC)</option>
          <option value="locked">Released / Terkunci (Read-Only)</option>
        </select>
      </div>
      <div>
        <label class="form-label jfn-label" for="wqrItemFilter">Kelengkapan Item</label>
        <select class="form-select" id="wqrItemFilter">
          <option value="all">Semua</option>
          <option value="filled">Sudah Terisi</option>
          <option value="empty">Kosong</option>
        </select>
      </div>
      <div class="ppic-filter-actions d3-filter-actions">
        <button class="btn-jfn-secondary" type="button" id="btnResetWqrFilter">Reset</button>
      </div>
    </div>
  </section>

  <section class="jfn-card mt-3" data-live-refresh-zone="d4-qc-wo-req" data-live-domain="D4">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Daftar Kebutuhan WO-QC</h2>
      <span class="jfn-chip jfn-chip-green" id="wqrTableCount"><?= count($workOrders) ?> data hasil filter</span>
    </div>
    <div class="jfn-table-wrap ppic-table-wrap">
      <table class="jfn-table ppic-table">
        <thead>
          <tr>
            <th>Work Order QC &amp; Produk</th>
            <th>Referensi PRO</th>
            <th>Status WO</th>
            <th>Item Consumable</th>
            <th class="jfn-num">Estimasi Biaya</th>
            <th class="no-sort">Aksi</th>
          </tr>
        </thead>
        <tbody id="wqrListTableBody"></tbody>
      </table>
    </div>
  </section>
</div>

<!-- VIEW 2: DETAIL & FORM QC WO-QC (Selaras production/bom/{id}) -->
<div id="wqrDetailSection" hidden>
  <div class="jfn-page-header">
    <div>
      <a class="jfn-back-link" href="javascript:void(0)" id="btnBackToWqrList">Kembali ke Daftar Kebutuhan WO-QC</a>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="jfn-h1 mb-0" id="wqrDetailTitle">-</h1>
        <span class="jfn-chip jfn-chip-gold" id="wqrDetailProChip">-</span>
        <span class="jfn-chip jfn-chip-amber" id="wqrDetailStatusChip">-</span>
      </div>
      <p class="jfn-caption mt-1 mb-0" id="wqrDetailSubtitle">-</p>
    </div>
  </div>

  <div id="wqrBannerDraft" class="jfn-alert jfn-alert-warning mb-3" hidden>
    <span>
      <strong>Menunggu QC Inspector:</strong>
      Lengkapi kebutuhan consumable Level 4 (WO-QC) pada form di bagian bawah halaman ini sebelum WO-QC dirilis oleh Production.
    </span>
  </div>
  <div id="wqrBannerLocked" class="jfn-alert jfn-alert-info mb-3" hidden>
    <span>
      <strong>Mode Baca Saja:</strong>
      Work Order QC sudah berstatus <strong id="wqrLockedStatusLabel">Released</strong> sehingga kebutuhan consumable tidak dapat diubah lagi.
    </span>
  </div>

  <!-- KPI Summary Cards (4 Kolom selaras ppic/bom/detail.php) -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">Biaya QC / PCS</div>
        <div class="jfn-kpi-value" id="wqrLivePerPcs">Rp 0,00</div>
        <div class="jfn-kpi-caption">Berdasarkan harga standar aktif</div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title" id="wqrLiveTargetTitle">Estimasi Batch</div>
        <div class="jfn-kpi-value" id="wqrLiveTotal">Rp 0,00</div>
        <div class="jfn-kpi-caption">Total biaya consumable WO-QC</div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title">Item Consumable QC</div>
        <div class="jfn-kpi-value" id="wqrLiveCount">0 Item</div>
        <div class="jfn-kpi-caption">Tahap L4 Inspeksi Mutu (WO-QC)</div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title">Status QC</div>
        <div class="jfn-kpi-value" id="wqrLiveQcStatus">PENDING</div>
        <div class="jfn-kpi-caption">Status inspeksi WO-QC</div>
      </div>
    </div>
  </div>

  <!-- Ringkasan Kebutuhan Saat Ini (Read-Only Table) -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Rincian Kebutuhan Consumable WO-QC</h2>
      <span class="jfn-chip jfn-chip-green">Tahap 4 · WO-QC</span>
    </div>
    <div class="jfn-table-wrap ppic-table-wrap">
      <table class="jfn-table ppic-table">
        <thead>
          <tr>
            <th>Item</th>
            <th>Jenis</th>
            <th class="jfn-num">Kebutuhan Total</th>
            <th class="jfn-num">Harga Standar</th>
            <th class="jfn-num">Subtotal</th>
          </tr>
        </thead>
        <tbody id="wqrReadonlySummaryBody"></tbody>
      </table>
    </div>
  </section>

  <!-- Form Khusus QC Inspector (selaras #qcBomL4Card di ppic/bom/detail.php) -->
  <section class="jfn-card mt-3" id="wqrQcFormCard">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3">Pengisian QC Inspector: Kebutuhan Consumable L4 (WO-QC)</h2>
        <p class="jfn-caption mb-0">Hanya bagian QC Inspector yang dapat diisi/diubah saat Work Order QC masih berstatus Draft.</p>
      </div>
      <span class="jfn-chip jfn-chip-blue">Khusus QC Inspector</span>
    </div>

    <div class="jfn-table-wrap mb-3">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Item Consumable QC</th>
            <th style="width:200px;">Kebutuhan Total</th>
            <th style="width:90px;" class="text-end" id="wqrActionColHeader">Aksi</th>
          </tr>
        </thead>
        <tbody id="wqrItemsTableBody"></tbody>
      </table>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnWqrAddRow">+ Tambah Baris Item QC</button>
      <div class="d-flex gap-2">
        <button type="button" class="btn-jfn-secondary" id="btnBackToWqrListBottom">Kembali</button>
        <button type="button" class="btn-jfn-primary" id="btnSaveWqr">Simpan Kebutuhan WO-QC</button>
      </div>
    </div>
  </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= base_url('assets/js/qc-wo-requirement.js?v=' . time()) ?>"></script>
<?php $this->endSection(); ?>
