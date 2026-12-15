<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/qc-line-inspection.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Inspeksi QC Lini Work Order</h1>
    <p class="jfn-caption mt-1 mb-0">
      Pemeriksaan mutu in-process pada lini WO L1 Penggorengan, WO L2 Pembumbuan, dan WO L3 Pengemasan berdasarkan master parameter QC.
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

<?php if (! $canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong>Mode Tinjau (Read-Only):</strong> Peran aktif Anda hanya memiliki akses melihat riwayat inspeksi. Posting hasil inspeksi dilakukan oleh QC Inspector.</span>
  </div>
<?php endif; ?>

<!-- Primary Card -->
<section class="jfn-card">
  <!-- Tabs Bar -->
  <div role="tablist" aria-label="Alur Inspeksi QC Lini Work Order" class="jfn-tabs-bar">
    <button type="button" role="tab" id="tab-input-qci" aria-selected="true" aria-controls="panel-input-qci" tabindex="0" class="jfn-tab-btn is-active" data-tab-target="input-qci">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="9 11 12 14 22 4"/>
        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
      </svg>
      <span>Input Inspeksi WO</span>
    </button>

    <button type="button" role="tab" id="tab-recheck-qci" aria-selected="false" aria-controls="panel-recheck-qci" tabindex="-1" class="jfn-tab-btn" data-tab-target="recheck-qci">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="1 4 1 10 7 10"/>
        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
      </svg>
      <span>Perlu Inspeksi Ulang</span>
      <span id="recheck-counter" class="jfn-nav-badge"><?= count($recheckQueue) ?></span>
    </button>

    <button type="button" role="tab" id="tab-history-qci" aria-selected="false" aria-controls="panel-history-qci" tabindex="-1" class="jfn-tab-btn" data-tab-target="history-qci">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
        <polyline points="14 2 14 8 20 8"/>
        <line x1="16" y1="13" x2="8" y2="13"/>
        <line x1="16" y1="17" x2="8" y2="17"/>
      </svg>
      <span>Daftar &amp; Riwayat QCI</span>
    </button>
  </div>

  <!-- TAB PANEL 1: Input Inspeksi WO -->
  <div role="tabpanel" id="panel-input-qci" aria-labelledby="tab-input-qci" class="d-flex flex-column gap-3">
    <!-- Section Header: DATA UTAMA -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 border-bottom">
      <div class="d-flex align-items-center gap-2">
        <span class="jfn-tag-gold">DATA UTAMA</span>
        <h2 class="jfn-h3">Data Utama Inspeksi Work Order</h2>
      </div>
      <span class="jfn-caption">Referensi Work Order, Urutan Cek &amp; Nomor Dokumen QCI</span>
    </div>

    <!-- Metadata Grid -->
    <div class="row g-3 pb-3 border-bottom">
      <div class="col-12 col-md-6">
        <label for="wo-select" class="form-label jfn-label jfn-required">Work Order (WO) &amp; Referensi PRO</label>
        <select id="wo-select" class="form-select" data-jfn-searchable <?= $workOrders === [] ? 'disabled' : '' ?>>
          <?php if ($workOrders === []): ?>
            <option value="">Belum ada Work Order lini (L1/L2/L3)</option>
          <?php else: ?>
            <?php foreach ($workOrders as $wo): ?>
              <option value="<?= (int) $wo['id'] ?>">
                <?= esc($wo['wo_number'] . ' • ' . $wo['level_name'] . ' — ' . $wo['pro_number'] . ' (' . $wo['fg_name'] . ') [' . $wo['qc_status'] . ']') ?>
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
        <div class="jfn-caption mt-1">Memilih WO otomatis memuat parameter mutu aktif sesuai lini (WO_L1 / WO_L2 / WO_L3).</div>
      </div>

      <div class="col-12 col-md-3">
        <label for="input-seq-time" class="form-label jfn-label">Urutan &amp; Waktu Cek</label>
        <input id="input-seq-time" type="text" readonly class="form-control jfn-mono" value="Cek ke-1 • <?= esc($currentTimeFmt) ?>">
      </div>

      <div class="col-12 col-md-3">
        <label for="input-qci-number" class="form-label jfn-label">Nomor Inspeksi</label>
        <input id="input-qci-number" type="text" readonly class="form-control jfn-mono fw-semibold" value="<?= esc($nextQciNumber) ?>">
      </div>
    </div>

    <!-- Stage Pills & Consumables Strip -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex flex-wrap align-items-center gap-2" role="group" aria-label="Pilih Tahap Lini WO">
        <button type="button" id="stage-pill-L1" class="jfn-stage-pill is-active" data-stage-pill="L1">WO L1 – Penggorengan</button>
        <button type="button" id="stage-pill-L2" class="jfn-stage-pill" data-stage-pill="L2">WO L2 – Pembumbuan</button>
        <button type="button" id="stage-pill-L3" class="jfn-stage-pill" data-stage-pill="L3">WO L3 – Pengemasan</button>
      </div>

      <div class="jfn-chip jfn-chip-gray" id="consumables-strip">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
          <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
        <span id="consumables-strip-text">Consumables WO-QC (Terkunci): —</span>
      </div>
    </div>

    <!-- DETAILS: Parameter Pemeriksaan Mutu -->
    <div class="d-flex flex-column gap-3 mt-1">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-neutral">RINCIAN</span>
          <h2 class="jfn-h3">Parameter Pemeriksaan Mutu</h2>
        </div>
        <span class="jfn-caption">Semua parameter bertanda Wajib harus lulus agar status WO otomatis LULUS.</span>
      </div>

      <div id="parameter-cards-grid" class="row g-3"></div>
    </div>

    <!-- Evaluation & Findings Section -->
    <div class="qci-eval-box">
      <div id="fail-alert-banner" class="jfn-alert jfn-alert-danger" hidden>
        <div class="d-flex align-items-start gap-2">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1" aria-hidden="true">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
          <div>
            <div class="fw-semibold">Parameter Wajib Tidak Memenuhi Standar — Status Otomatis TIDAK LULUS</div>
            <div class="small">Lanjut ke WO berikutnya / PRO Result ditahan hingga perbaikan selesai dan inspeksi ulang dinyatakan LULUS. Catatan temuan wajib diisi.</div>
          </div>
        </div>
      </div>

      <div>
        <label for="input-qc-notes" class="form-label jfn-label">
          Catatan Temuan QC <span id="notes-required-star" class="text-danger fw-bold" hidden>*</span>
        </label>
        <textarea id="input-qc-notes" rows="2" class="form-control" placeholder="Jelaskan temuan ketidaksesuaian dan instruksi perbaikan pada lini WO..."></textarea>
        <div id="notes-validation-hint" class="invalid-feedback d-none" hidden>
          Wajib diisi apabila status otomatis TIDAK LULUS sebelum melakukan posting.
        </div>
      </div>

      <div class="border-top pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span id="evaluation-summary-text" class="fw-semibold">Ringkasan Evaluasi: 0 dari 0 Parameter Wajib Lulus</span>
        <span id="evaluation-status-chip" class="jfn-chip jfn-chip-gray">Status Otomatis: —</span>
      </div>
    </div>

    <!-- Form Footer -->
    <div class="jfn-card-footer">
      <button type="button" id="btn-reset-form" class="btn-jfn-ghost">Reset Input</button>
      <button type="button" id="btn-post-qci" class="btn-jfn-primary" <?= (! $canInspect || $workOrders === []) ? 'disabled' : '' ?>>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="22" y1="2" x2="11" y2="13"/>
          <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
        <span>Posting Hasil Inspeksi WO</span>
      </button>
    </div>
  </div>

  <!-- TAB PANEL 2: Perlu Inspeksi Ulang -->
  <div role="tabpanel" id="panel-recheck-qci" aria-labelledby="tab-recheck-qci" hidden class="d-none flex-column gap-3">
    <div>
      <h2 class="jfn-h3">Antrean Perlu Inspeksi Ulang</h2>
      <p class="jfn-caption mb-0 mt-1">
        Work Order yang sebelumnya berstatus TIDAK LULUS dan menunggu verifikasi ulang (urutan cek berikutnya).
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
  <div role="tabpanel" id="panel-history-qci" aria-labelledby="tab-history-qci" hidden class="d-none flex-column gap-3">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3">Daftar &amp; Riwayat Inspeksi QC Lini WO</h2>
        <p class="jfn-caption mb-0 mt-1">
          Seluruh riwayat pemeriksaan mutu in-process lintas lini WO L1, WO L2, dan WO L3.
        </p>
      </div>

      <!-- Filter Bar -->
      <div class="d-flex flex-wrap align-items-center gap-2">
        <select id="filter-stage" class="form-select form-select-sm" style="width: 150px;" aria-label="Filter Tahap">
          <option value="">Semua Tahap</option>
          <option value="L1">L1 • Penggorengan</option>
          <option value="L2">L2 • Pembumbuan</option>
          <option value="L3">L3 • Pengemasan</option>
        </select>

        <select id="filter-status" class="form-select form-select-sm" style="width: 160px;" aria-label="Filter Status">
          <option value="">Semua Status</option>
          <option value="LULUS">LULUS</option>
          <option value="TIDAK_LULUS">TIDAK LULUS</option>
        </select>

        <input id="filter-search" type="search" class="form-control form-control-sm" style="width: 220px;" placeholder="Cari QCI / WO / PRO / Inspektur..." aria-label="Cari Riwayat QCI">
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
  </div>
</section>

<!-- Confirmation Modal (Bootstrap 5.3.9 + JFN Modal Style) -->
<div class="modal fade" id="modal-confirm-post" tabindex="-1" aria-labelledby="modal-confirm-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content jfn-modal">
      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-chip jfn-chip-amber">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="9 11 12 14 22 4"/>
              <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
            </svg>
          </span>
          <div>
            <h3 id="modal-confirm-title" class="jfn-h3 mb-0">Konfirmasi Posting Inspeksi QC WO</h3>
            <div class="jfn-caption">Status QC pada Work Order akan diperbarui secara otomatis dan dicatat di Master Log Activity.</div>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup dialog"></button>
      </div>

      <div class="modal-body d-flex flex-column gap-3">
        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase">Dokumen &amp; Work Order</div>
          <div id="confirm-doc-info" class="jfn-mono fw-semibold">—</div>
          <div id="confirm-seq-info" class="jfn-caption mt-1">—</div>
        </div>

        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase mb-2">Hasil Parameter Pemeriksaan Mutu</div>
          <div id="confirm-params-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <span class="jfn-kv-label text-uppercase mb-0">Status Otomatis</span>
            <span id="confirm-status-chip" class="jfn-chip jfn-chip-red">TIDAK LULUS</span>
          </div>
          <div id="confirm-notes-text" class="jfn-caption mt-2 pt-2 border-top">Catatan Temuan: —</div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Periksa Kembali</button>
        <button type="button" id="btn-confirm-submit" class="btn-jfn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12"/>
          </svg>
          <span>Ya, Posting Sekarang</span>
        </button>
      </div>
    </div>
  </div>
</div>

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
<script type="application/json" id="qci-initial-state">
<?= json_encode([
    'apiPostUrl'     => site_url('qc/line-inspections'),
    'exportCsvBase'  => site_url('qc/line-inspections/export/csv'),
    'exportPdfBase'  => site_url('qc/line-inspections/export/pdf'),
    'canInspect'     => $canInspect,
    'stageParams'    => $stageParams,
    'workOrders'     => $workOrders,
    'recheckQueue'   => $recheckQueue,
    'historyList'    => $historyList,
    'nextQciNumber'  => $nextQciNumber,
    'currentTimeFmt' => $currentTimeFmt,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection.js') ?>"></script>
<?= $this->endSection() ?>
