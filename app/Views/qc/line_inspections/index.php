<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/qc-line-inspection.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <a href="<?= site_url('dashboard') ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span>Kembali ke Dashboard</span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1">Inspeksi QC Lini Work Order</h1>
      <span class="jfn-doc-pill jfn-doc-qc">D4 · QCI</span>
      <span class="jfn-chip <?= count($recheckQueue) > 0 ? 'jfn-chip-amber' : 'jfn-chip-green' ?>">
        <?= count($recheckQueue) > 0 ? count($recheckQueue) . ' Perlu Rework' : 'Semua Lini Aman' ?>
      </span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      Pilih Work Order pada daftar di bawah untuk memulai pemeriksaan mutu in-process lini WO L1, WO L2, atau WO L3.
    </p>
  </div>

  <div class="jfn-page-actions">
    <a id="btn-export-csv" href="<?= site_url('qc/line-inspections/export/csv') ?>" class="btn-jfn-secondary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
        <polyline points="7 10 12 15 17 10"/>
        <line x1="12" y1="15" x2="12" y2="3"/>
      </svg>
      <span>Unduh CSV</span>
    </a>
    <a id="btn-export-pdf" href="<?= site_url('qc/line-inspections/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
        <polyline points="14 2 14 8 20 8"/>
        <line x1="16" y1="13" x2="8" y2="13"/>
        <line x1="16" y1="17" x2="8" y2="17"/>
      </svg>
      <span>Unduh PDF</span>
    </a>
  </div>
</div>

<?php if (session()->getFlashdata('error')): ?>
  <div class="jfn-alert jfn-alert-danger">
    <span><?= esc((string) session()->getFlashdata('error')) ?></span>
  </div>
<?php endif; ?>

<?php if (! $canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong>Mode Tinjau (Read-Only):</strong> Peran aktif Anda hanya memiliki akses melihat daftar &amp; riwayat inspeksi. Posting hasil inspeksi dilakukan oleh QC Inspector.</span>
  </div>
<?php endif; ?>

<?php
$lulusHistoryCount = count(array_filter(
    $historyList,
    static fn (array $r): bool => ($r['result_status'] ?? '') === 'LULUS'
));
?>

<!-- KPI Summary Cards (selaras layouts/main.php) -->
<div class="row g-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">WO Siap Inspeksi</div>
      <div class="jfn-kpi-value"><?= count($workOrders) ?> WO</div>
      <div class="jfn-kpi-caption">Menunggu pemeriksaan mutu awal (PENDING)</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-title">Perlu Inspeksi Ulang</div>
      <div class="jfn-kpi-value"><?= count($recheckQueue) ?> WO</div>
      <div class="jfn-kpi-caption">Status Rework / Tidak Lulus QC</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Inspeksi QCI Lulus</div>
      <div class="jfn-kpi-value"><?= $lulusHistoryCount ?> QCI</div>
      <div class="jfn-kpi-caption">Lulus seluruh parameter wajib L1–L3</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Total Riwayat QCI</div>
      <div class="jfn-kpi-value"><?= count($historyList) ?> Dokumen</div>
      <div class="jfn-kpi-caption">Akumulasi pemeriksaan lini WO</div>
    </div>
  </div>
</div>

<!-- Primary Card -->
<section class="jfn-card">
  <!-- Tabs Bar -->
  <div role="tablist" aria-label="Daftar Inspeksi QC Lini Work Order" class="jfn-tabs-bar">
    <button type="button" role="tab" id="tab-list-wo" aria-selected="<?= $activeTab === 'list-wo' ? 'true' : 'false' ?>" aria-controls="panel-list-wo" tabindex="<?= $activeTab === 'list-wo' ? '0' : '-1' ?>" class="jfn-tab-btn <?= $activeTab === 'list-wo' ? 'is-active' : '' ?>" data-tab-target="list-wo">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="8" y1="6" x2="21" y2="6"/>
        <line x1="8" y1="12" x2="21" y2="12"/>
        <line x1="8" y1="18" x2="21" y2="18"/>
        <line x1="3" y1="6" x2="3.01" y2="6"/>
        <line x1="3" y1="12" x2="3.01" y2="12"/>
        <line x1="3" y1="18" x2="3.01" y2="18"/>
      </svg>
      <span>Daftar Work Order Lini</span>
      <span class="jfn-nav-badge"><?= count($workOrders) ?></span>
    </button>

    <button type="button" role="tab" id="tab-recheck-qci" aria-selected="<?= $activeTab === 'recheck-qci' ? 'true' : 'false' ?>" aria-controls="panel-recheck-qci" tabindex="<?= $activeTab === 'recheck-qci' ? '0' : '-1' ?>" class="jfn-tab-btn <?= $activeTab === 'recheck-qci' ? 'is-active' : '' ?>" data-tab-target="recheck-qci">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="1 4 1 10 7 10"/>
        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
      </svg>
      <span>Perlu Inspeksi Ulang</span>
      <span id="recheck-counter" class="jfn-nav-badge"><?= count($recheckQueue) ?></span>
    </button>

    <button type="button" role="tab" id="tab-history-qci" aria-selected="<?= $activeTab === 'history-qci' ? 'true' : 'false' ?>" aria-controls="panel-history-qci" tabindex="<?= $activeTab === 'history-qci' ? '0' : '-1' ?>" class="jfn-tab-btn <?= $activeTab === 'history-qci' ? 'is-active' : '' ?>" data-tab-target="history-qci">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
        <polyline points="14 2 14 8 20 8"/>
        <line x1="16" y1="13" x2="8" y2="13"/>
        <line x1="16" y1="17" x2="8" y2="17"/>
      </svg>
      <span>Daftar &amp; Riwayat QCI</span>
    </button>
  </div>

  <!-- TAB PANEL 1: Daftar Work Order Lini -->
  <div role="tabpanel" id="panel-list-wo" aria-labelledby="tab-list-wo" <?= $activeTab === 'list-wo' ? '' : 'hidden' ?> class="<?= $activeTab === 'list-wo' ? 'd-flex' : 'd-none' ?> flex-column gap-3">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3">Daftar Work Order Siap Inspeksi (L1 / L2 / L3)</h2>
        <p class="jfn-caption mb-0 mt-1">
          Menampilkan Work Order yang belum lulus QC. Klik salah satu baris untuk membuka form inspeksi; WO yang sudah LULUS bersifat final dan tercatat di Riwayat QCI.
        </p>
      </div>

      <div class="qci-filter-bar">
        <div class="qci-filter-item">
          <select id="wo-filter-stage" class="form-select form-select-sm" aria-label="Filter Tahap WO">
            <option value="">Semua Tahap</option>
            <option value="L1">L1 • Penggorengan</option>
            <option value="L2">L2 • Pembumbuan</option>
            <option value="L3">L3 • Pengemasan</option>
            <option value="QC">QC • Inspeksi Mutu</option>
          </select>
        </div>

        <div class="qci-filter-item--search">
          <input id="wo-filter-search" type="search" class="form-control form-control-sm" placeholder="Cari WO / PRO / Produk..." aria-label="Cari Work Order">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col">Work Order</th>
            <th scope="col">Referensi PRO &amp; Produk</th>
            <th scope="col">Tahap Lini</th>
            <th scope="col" class="jfn-num">Target</th>
            <th scope="col">Status WO</th>
            <th scope="col">Status QC</th>
            <th scope="col">Urutan Cek</th>
            <th scope="col" class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="wo-list-table-body"></tbody>
      </table>
    </div>
    <div id="wo-list-pagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </div>

  <!-- TAB PANEL 2: Perlu Inspeksi Ulang -->
  <div role="tabpanel" id="panel-recheck-qci" aria-labelledby="tab-recheck-qci" <?= $activeTab === 'recheck-qci' ? '' : 'hidden' ?> class="<?= $activeTab === 'recheck-qci' ? 'd-flex' : 'd-none' ?> flex-column gap-3">
    <div>
      <h2 class="jfn-h3">Antrean Perlu Inspeksi Ulang</h2>
      <p class="jfn-caption mb-0 mt-1">
        Work Order yang sebelumnya berstatus TIDAK LULUS dan menunggu verifikasi ulang (klik baris atau tombol untuk membuka form).
      </p>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col">Nomor QCI Terakhir</th>
            <th scope="col">Work Order &amp; PRO</th>
            <th scope="col">Tahap WO</th>
            <th scope="col">Urutan Cek</th>
            <th scope="col">Catatan Temuan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="recheck-table-body"></tbody>
      </table>
    </div>
  </div>

  <!-- TAB PANEL 3: Daftar & Riwayat QCI -->
  <div role="tabpanel" id="panel-history-qci" aria-labelledby="tab-history-qci" <?= $activeTab === 'history-qci' ? '' : 'hidden' ?> class="<?= $activeTab === 'history-qci' ? 'd-flex' : 'd-none' ?> flex-column gap-3">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3">Daftar &amp; Riwayat Inspeksi QC Lini WO</h2>
        <p class="jfn-caption mb-0 mt-1">
          Seluruh riwayat pemeriksaan mutu in-process lintas lini WO L1, WO L2, dan WO L3.
        </p>
      </div>

      <!-- Filter Bar -->
      <div class="qci-filter-bar">
        <div class="qci-filter-item">
          <select id="filter-stage" class="form-select form-select-sm" aria-label="Filter Tahap">
            <option value="">Semua Tahap</option>
            <option value="L1">L1 • Penggorengan</option>
            <option value="L2">L2 • Pembumbuan</option>
            <option value="L3">L3 • Pengemasan</option>
            <option value="QC">QC • Inspeksi Mutu</option>
          </select>
        </div>

        <div class="qci-filter-item">
          <select id="filter-status" class="form-select form-select-sm" aria-label="Filter Status">
            <option value="">Semua Status</option>
            <option value="LULUS">LULUS</option>
            <option value="TIDAK_LULUS">TIDAK LULUS</option>
          </select>
        </div>

        <div class="qci-filter-item--search">
          <input id="filter-search" type="search" class="form-control form-control-sm" placeholder="Cari QCI / WO / PRO / Inspektur..." aria-label="Cari Riwayat QCI">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col">Nomor QCI</th>
            <th scope="col">Work Order &amp; PRO</th>
            <th scope="col">Tahap</th>
            <th scope="col">Cek Ke-</th>
            <th scope="col">Ringkasan Parameter</th>
            <th scope="col">Inspektur &amp; Waktu</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Detail</th>
          </tr>
        </thead>
        <tbody id="history-table-body"></tbody>
      </table>
    </div>
    <div id="history-pagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </div>
</section>

<!-- Detail History Modal -->
<div class="modal fade" id="modal-qci-detail" tabindex="-1" aria-labelledby="modal-detail-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content jfn-modal">
      <div class="modal-header">
        <div>
          <h3 id="modal-detail-title" class="jfn-h3 mb-0">Detail Dokumen Inspeksi QCI</h3>
          <div id="detail-subtitle" class="jfn-caption">—</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body d-flex flex-column gap-3" id="detail-modal-body"></div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script type="application/json" id="qci-list-state">
<?= json_encode([
    'inspectBaseUrl' => site_url('qc/line-inspections/inspect'),
    'exportCsvBase'  => site_url('qc/line-inspections/export/csv'),
    'exportPdfBase'  => site_url('qc/line-inspections/export/pdf'),
    'canInspect'     => $canInspect,
    'workOrders'     => $workOrders,
    'recheckQueue'   => $recheckQueue,
    'historyList'    => $historyList,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection.js') ?>"></script>
<?= $this->endSection() ?>
