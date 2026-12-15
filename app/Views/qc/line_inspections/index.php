<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
  /* Pastikan atribut hidden tidak ditimpa utility display Bootstrap (.d-flex / .d-block) */
  [hidden] {
    display: none !important;
  }

  /* Tabs Bar (selaras desain jfn-card) */
  .jfn-tabs-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 24px;
    border-bottom: 1px solid var(--jfn-border);
    margin-bottom: 16px;
  }

  .jfn-tab-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 0 0 12px;
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    color: var(--jfn-text-secondary);
    font-family: var(--jfn-font-sans);
    font-size: 13.5px;
    font-weight: 500;
    cursor: pointer;
    white-space: nowrap;
    transition: color 0.15s ease, border-color 0.15s ease;
  }

  .jfn-tab-btn:hover {
    color: var(--jfn-text-primary);
  }

  .jfn-tab-btn.is-active {
    color: var(--jfn-text-primary);
    font-weight: 700;
    border-bottom-color: var(--jfn-gold-solid);
  }

  /* Section Tag */
  .jfn-tag-gold {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 5px;
    background: var(--jfn-gold-gradient);
    color: var(--jfn-gold-text);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
  }

  .jfn-tag-neutral {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 5px;
    background-color: var(--jfn-table-header);
    border: 1px solid var(--jfn-border);
    color: var(--jfn-text-primary);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
  }

  /* Stage Pills */
  .jfn-stage-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    border: 1px solid var(--jfn-border);
    background-color: var(--jfn-surface);
    color: var(--jfn-text-secondary);
    font-size: 12.5px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.15s ease;
  }

  .jfn-stage-pill:hover {
    background-color: var(--jfn-row-hover);
    color: var(--jfn-text-primary);
  }

  .jfn-stage-pill.is-active {
    border-color: var(--jfn-gold-solid);
    background-color: var(--jfn-row-selected);
    color: var(--jfn-gold-text);
    font-weight: 700;
  }

  /* Parameter Inspection Card */
  .qci-param-card {
    background-color: var(--jfn-surface);
    border: 1px solid var(--jfn-border);
    border-radius: var(--jfn-radius-card);
    padding: 16px;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 12px;
    box-shadow: var(--jfn-shadow-card);
  }

  .qci-bool-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 12px;
    border-radius: var(--jfn-radius-control);
    border: 1px solid var(--jfn-border);
    background-color: var(--jfn-surface);
    color: var(--jfn-text-secondary);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
  }

  .qci-bool-btn:hover:not(:disabled) {
    background-color: var(--jfn-row-hover);
    color: var(--jfn-text-primary);
  }

  .qci-bool-btn.is-pass-selected {
    border-color: var(--jfn-green-border);
    background-color: var(--jfn-green-bg);
    color: var(--jfn-green-text);
  }

  .qci-bool-btn.is-fail-selected {
    border-color: var(--jfn-red-border);
    background-color: var(--jfn-red-bg);
    color: var(--jfn-red-soft-text);
  }

  .qci-eval-box {
    border: 1px solid var(--jfn-border);
    border-radius: var(--jfn-radius-card);
    background-color: var(--jfn-surface);
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  .qci-confirm-block {
    padding: 12px 14px;
    border-radius: var(--jfn-radius-control);
    background-color: var(--jfn-surface-subtle);
    border: 1px solid var(--jfn-border);
  }
</style>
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
<script>
(function () {
  'use strict';

  const STAGE_LABELS = {
    L1: { full: 'WO L1 – Penggorengan', short: 'L1 • Penggorengan' },
    L2: { full: 'WO L2 – Pembumbuan', short: 'L2 • Pembumbuan' },
    L3: { full: 'WO L3 – Pengemasan', short: 'L3 • Pengemasan' },
  };

  const API_POST_URL = <?= json_encode(site_url('qc/line-inspections')) ?>;
  const EXPORT_CSV_BASE = <?= json_encode(site_url('qc/line-inspections/export/csv')) ?>;
  const EXPORT_PDF_BASE = <?= json_encode(site_url('qc/line-inspections/export/pdf')) ?>;
  const CAN_INSPECT = <?= $canInspect ? 'true' : 'false' ?>;

  let stageParams = <?= json_encode($stageParams, JSON_UNESCAPED_UNICODE) ?>;
  let workOrders = <?= json_encode($workOrders, JSON_UNESCAPED_UNICODE) ?>;
  let recheckQueue = <?= json_encode($recheckQueue, JSON_UNESCAPED_UNICODE) ?>;
  let historyList = <?= json_encode($historyList, JSON_UNESCAPED_UNICODE) ?>;
  let nextQciNumber = <?= json_encode($nextQciNumber, JSON_UNESCAPED_UNICODE) ?>;
  let currentTimeFmt = <?= json_encode($currentTimeFmt, JSON_UNESCAPED_UNICODE) ?>;

  let selectedWo = workOrders.length > 0 ? workOrders[0] : null;
  let paramDrafts = {}; // { [paramId]: { value: string, notes: string } }

  const woSelectEl = document.getElementById('wo-select');
  const seqTimeEl = document.getElementById('input-seq-time');
  const qciNumEl = document.getElementById('input-qci-number');
  const gridEl = document.getElementById('parameter-cards-grid');
  const notesEl = document.getElementById('input-qc-notes');
  const postBtnEl = document.getElementById('btn-post-qci');

  function getDefaultParamValue(param) {
    if (param.data_type === 'BOOLEAN_STATUS') {
      return param.pass_label;
    }
    if (param.data_type === 'NUMERIC_RANGE' && param.min_value !== null && param.max_value !== null) {
      return ((Number(param.min_value) + Number(param.max_value)) / 2).toFixed(2);
    }
    if (param.data_type === 'NUMERIC_MAX' && param.max_value !== null) {
      return Number(param.max_value).toFixed(2);
    }
    if (param.data_type === 'NUMERIC_MIN' && param.min_value !== null) {
      return Number(param.min_value).toFixed(2);
    }
    return '';
  }

  function initParamDraftsForWo(wo) {
    paramDrafts = {};
    if (!wo) return;
    const params = stageParams[wo.wo_type] || [];
    const lastDetails = (wo.qc_status === 'TIDAK_LULUS' && wo.last_details) ? wo.last_details : {};

    params.forEach((p) => {
      const prev = lastDetails[p.id] || lastDetails[String(p.id)] || null;
      if (prev) {
        paramDrafts[p.id] = {
          value: p.data_type === 'BOOLEAN_STATUS'
            ? prev.result_label
            : (prev.measured_value !== null ? String(prev.measured_value) : getDefaultParamValue(p)),
          notes: prev.notes || '',
        };
      } else {
        paramDrafts[p.id] = {
          value: getDefaultParamValue(p),
          notes: '',
        };
      }
    });
  }

  function checkParamPass(param, rawVal) {
    if (param.data_type === 'BOOLEAN_STATUS') {
      const ok = rawVal === param.pass_label;
      return { pass: ok, label: ok ? param.pass_label : param.fail_label };
    }

    if (rawVal === '' || rawVal === null || rawVal === undefined) {
      return { pass: false, label: 'Belum Diisi' };
    }

    const num = Number(rawVal);
    if (!Number.isFinite(num) || num < 0) {
      return { pass: false, label: 'Tidak Valid' };
    }

    let ok = true;
    if (param.data_type === 'NUMERIC_RANGE') {
      ok = num >= Number(param.min_value) && num <= Number(param.max_value);
    } else if (param.data_type === 'NUMERIC_MAX') {
      ok = num <= Number(param.max_value);
    } else if (param.data_type === 'NUMERIC_MIN') {
      ok = num >= Number(param.min_value);
    }

    return {
      pass: ok,
      label: ok ? param.pass_label : param.fail_label,
    };
  }

  function switchTab(tabKey) {
    document.querySelectorAll('.jfn-tab-btn').forEach((btn) => {
      const active = btn.dataset.tabTarget === tabKey;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
      btn.setAttribute('tabindex', active ? '0' : '-1');
    });

    ['input-qci', 'recheck-qci', 'history-qci'].forEach((key) => {
      const panel = document.getElementById('panel-' + key);
      if (!panel) return;
      if (key === tabKey) {
        panel.removeAttribute('hidden');
        panel.classList.remove('d-none');
        panel.classList.add('d-flex');
      } else {
        panel.setAttribute('hidden', '');
        panel.classList.remove('d-flex');
        panel.classList.add('d-none');
      }
    });
  }

  function updateHeaderFields() {
    if (!selectedWo) {
      seqTimeEl.value = '—';
      qciNumEl.value = nextQciNumber;
      document.getElementById('consumables-strip-text').textContent = 'Consumables WO-QC (Terkunci): Belum ada Work Order aktif';
      return;
    }

    seqTimeEl.value = `Cek ke-${selectedWo.next_seq} • ${currentTimeFmt}`;
    qciNumEl.value = nextQciNumber;

    const consumables = selectedWo.qc_consumables || [];
    if (consumables.length > 0) {
      const listStr = consumables
        .map((c) => `${c.item_name} ${JfnERP.formatNumber(c.qty, 2)} ${c.unit_code}`)
        .join(' • ');
      document.getElementById('consumables-strip-text').textContent = `Consumables WO-QC (Terkunci): ${listStr}`;
    } else {
      document.getElementById('consumables-strip-text').textContent = 'Consumables WO-QC (Terkunci): Belum ada alokasi consumable pada PRO ini';
    }

    ['L1', 'L2', 'L3'].forEach((st) => {
      const pill = document.getElementById('stage-pill-' + st);
      if (pill) {
        pill.classList.toggle('is-active', selectedWo.wo_type === st);
      }
    });
  }

  function renderParameterCards() {
    gridEl.innerHTML = '';
    if (!selectedWo) {
      gridEl.innerHTML = '<div class="col-12"><div class="jfn-empty-state">Tidak ada Work Order lini (L1/L2/L3) yang tersedia untuk diinspeksi.</div></div>';
      return;
    }

    const params = stageParams[selectedWo.wo_type] || [];
    if (params.length === 0) {
      gridEl.innerHTML = '<div class="col-12"><div class="jfn-empty-state">Master Parameter QC aktif untuk tahap ini belum dikonfigurasi.</div></div>';
      return;
    }

    params.forEach((p, idx) => {
      const draft = paramDrafts[p.id] || { value: getDefaultParamValue(p), notes: '' };
      const col = document.createElement('div');
      col.className = 'col-12 col-md-6';

      const reqChip = p.is_mandatory
        ? '<span class="jfn-chip jfn-chip-amber">Wajib</span>'
        : '<span class="jfn-chip jfn-chip-gray">Opsional</span>';

      let controlHtml = '';
      if (p.data_type === 'BOOLEAN_STATUS') {
        const isPass = draft.value === p.pass_label;
        const passCls = 'qci-bool-btn' + (isPass ? ' is-pass-selected' : '');
        const failCls = 'qci-bool-btn' + (!isPass ? ' is-fail-selected' : '');

        controlHtml = `
          <div class="row g-2" role="group" aria-label="${JfnERP.escapeHtml(p.name)}">
            <div class="col-6 d-grid">
              <button type="button" class="${passCls}" data-bool-param="${p.id}" data-bool-val="${JfnERP.escapeHtml(p.pass_label)}" ${!CAN_INSPECT ? 'disabled' : ''}>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span>${JfnERP.escapeHtml(p.pass_label)}</span>
              </button>
            </div>
            <div class="col-6 d-grid">
              <button type="button" class="${failCls}" data-bool-param="${p.id}" data-bool-val="${JfnERP.escapeHtml(p.fail_label)}" ${!CAN_INSPECT ? 'disabled' : ''}>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                <span>${JfnERP.escapeHtml(p.fail_label)}</span>
              </button>
            </div>
          </div>`;
      } else {
        const evalRes = checkParamPass(p, draft.value);
        const badgeCls = evalRes.pass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';

        controlHtml = `
          <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="jfn-chip jfn-chip-gray jfn-mono">${JfnERP.escapeHtml(p.rule_label)}</span>
              <span id="param-badge-${p.id}" class="${badgeCls}">${JfnERP.escapeHtml(evalRes.label)}</span>
            </div>
            <div class="d-flex align-items-center gap-2">
              <input type="number" step="0.01" min="0" class="form-control jfn-mono jfn-num fw-semibold"
                value="${JfnERP.escapeHtml(draft.value)}"
                data-num-param="${p.id}"
                aria-label="${JfnERP.escapeHtml(p.name)}"
                ${!CAN_INSPECT ? 'readonly' : ''}>
              <span class="jfn-caption fw-semibold flex-shrink-0">${JfnERP.escapeHtml(p.unit_label)}</span>
            </div>
          </div>`;
      }

      col.innerHTML = `
        <div class="qci-param-card">
          <div>
            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
              <span class="jfn-doc-pill jfn-doc-code">${JfnERP.escapeHtml(p.code)}</span>
              ${reqChip}
            </div>
            <div class="fw-semibold">${idx + 1}. ${JfnERP.escapeHtml(p.name)}</div>
            <div class="jfn-caption mt-1">${JfnERP.escapeHtml(p.description)}</div>
          </div>
          <div class="d-flex flex-column gap-2">
            ${controlHtml}
            <input type="text" class="form-control form-control-sm"
              value="${JfnERP.escapeHtml(draft.notes)}"
              data-note-param="${p.id}"
              placeholder="Catatan parameter (opsional)..."
              ${!CAN_INSPECT ? 'readonly' : ''}>
          </div>
        </div>`;

      gridEl.appendChild(col);
    });
  }

  function evaluateInspection() {
    const failBanner = document.getElementById('fail-alert-banner');
    const star = document.getElementById('notes-required-star');
    const hint = document.getElementById('notes-validation-hint');
    const summaryText = document.getElementById('evaluation-summary-text');
    const statusChip = document.getElementById('evaluation-status-chip');

    if (!selectedWo) {
      summaryText.textContent = 'Ringkasan Evaluasi: 0 dari 0 Parameter Wajib Lulus';
      statusChip.className = 'jfn-chip jfn-chip-gray';
      statusChip.textContent = 'Status Otomatis: —';
      postBtnEl.disabled = true;
      return { allPass: false, passCount: 0, totalMandatory: 0 };
    }

    const params = stageParams[selectedWo.wo_type] || [];
    let mandatoryTotal = 0;
    let mandatoryPass = 0;
    let allFilled = true;

    params.forEach((p) => {
      const draft = paramDrafts[p.id] || { value: '' };
      const res = checkParamPass(p, draft.value);
      if (p.data_type !== 'BOOLEAN_STATUS' && (draft.value === '' || !Number.isFinite(Number(draft.value)) || Number(draft.value) < 0)) {
        allFilled = false;
      }
      if (p.is_mandatory) {
        mandatoryTotal++;
        if (res.pass) mandatoryPass++;
      }
    });

    const allPass = params.length > 0 && mandatoryPass === mandatoryTotal && allFilled;
    const notesVal = notesEl.value.trim();

    summaryText.textContent = `Ringkasan Evaluasi: ${mandatoryPass} dari ${mandatoryTotal} Parameter Wajib Lulus`;

    if (allPass) {
      failBanner.setAttribute('hidden', '');
      star.setAttribute('hidden', '');
      hint.setAttribute('hidden', '');
      notesEl.classList.remove('is-invalid');
      statusChip.className = 'jfn-chip jfn-chip-green';
      statusChip.textContent = 'Status Otomatis: LULUS';
      postBtnEl.disabled = !CAN_INSPECT || !allFilled;
    } else {
      failBanner.removeAttribute('hidden');
      star.removeAttribute('hidden');
      statusChip.className = 'jfn-chip jfn-chip-red';
      statusChip.textContent = 'Status Otomatis: TIDAK LULUS';

      const needsNotes = notesVal.length === 0;
      if (needsNotes) {
        hint.removeAttribute('hidden');
        hint.classList.remove('d-none');
        hint.classList.add('d-block');
      } else {
        hint.setAttribute('hidden', '');
        hint.classList.remove('d-block');
        hint.classList.add('d-none');
        notesEl.classList.remove('is-invalid');
      }
      postBtnEl.disabled = !CAN_INSPECT || !allFilled || needsNotes;
    }

    return { allPass, passCount: mandatoryPass, totalMandatory: mandatoryTotal };
  }

  function renderRecheckTable() {
    const tbody = document.getElementById('recheck-table-body');
    const counterEl = document.getElementById('recheck-counter');
    counterEl.textContent = String(recheckQueue.length);

    if (recheckQueue.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" class="text-center jfn-caption py-4">Tidak ada Work Order yang menunggu inspeksi ulang saat ini.</td></tr>';
      return;
    }

    tbody.innerHTML = recheckQueue.map((row) => {
      const stageInfo = STAGE_LABELS[row.wo_type] || { full: row.wo_type };
      return `
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.last_qci_number)}</span></td>
          <td>
            <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)} • ${JfnERP.escapeHtml(row.level_name)}</div>
            <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.pro_number)} • ${JfnERP.escapeHtml(row.fg_name)}</div>
          </td>
          <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.full)}</td>
          <td class="jfn-mono jfn-nowrap">Cek ke-${row.last_check_sequence}</td>
          <td>${JfnERP.escapeHtml(row.last_notes)}</td>
          <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-red">TIDAK LULUS</span></td>
          <td class="text-end jfn-nowrap">
            <button type="button" class="btn-jfn-primary btn-jfn-sm" data-recheck-wo="${row.work_order_id}" ${!CAN_INSPECT ? 'disabled' : ''}>
              Inspeksi Ulang (Cek ke-${row.next_check_sequence})
            </button>
          </td>
        </tr>`;
    }).join('');
  }

  function getFilteredHistory() {
    const stageF = document.getElementById('filter-stage').value;
    const statusF = document.getElementById('filter-status').value;
    const searchF = document.getElementById('filter-search').value.trim().toLowerCase();

    return historyList.filter((row) => {
      if (stageF && row.wo_type !== stageF) return false;
      if (statusF && row.result_status !== statusF) return false;
      if (searchF) {
        const hay = `${row.inspection_number} ${row.wo_number} ${row.pro_number} ${row.fg_name} ${row.inspector_name}`.toLowerCase();
        if (!hay.includes(searchF)) return false;
      }
      return true;
    });
  }

  function syncExportLinks() {
    const params = new URLSearchParams();
    const stageF = document.getElementById('filter-stage').value;
    const statusF = document.getElementById('filter-status').value;
    const searchF = document.getElementById('filter-search').value.trim();

    if (stageF) params.set('wo_type', stageF);
    if (statusF) params.set('result_status', statusF);
    if (searchF) params.set('search', searchF);

    const qs = params.toString();
    document.getElementById('btn-export-csv').href = qs ? `${EXPORT_CSV_BASE}?${qs}` : EXPORT_CSV_BASE;
    document.getElementById('btn-export-pdf').href = qs ? `${EXPORT_PDF_BASE}?${qs}` : EXPORT_PDF_BASE;
  }

  function renderHistoryTable() {
    syncExportLinks();
    const tbody = document.getElementById('history-table-body');
    const rows = getFilteredHistory();

    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center jfn-caption py-4">Belum ada data riwayat inspeksi QCI yang sesuai filter.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map((row) => {
      const stageInfo = STAGE_LABELS[row.wo_type] || { short: row.wo_type };
      const statusChip = row.result_status === 'LULUS'
        ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
        : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

      return `
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.inspection_number)}</span></td>
          <td>
            <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)}</div>
            <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.pro_number)}</div>
          </td>
          <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.short)}</td>
          <td class="jfn-mono jfn-nowrap">Cek ke-${row.check_sequence}</td>
          <td>${JfnERP.escapeHtml(row.param_summary)}</td>
          <td class="jfn-nowrap">
            <div class="fw-medium">${JfnERP.escapeHtml(row.inspector_name)}</div>
            <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.inspected_at_fmt)}</div>
          </td>
          <td class="jfn-nowrap">${statusChip}</td>
          <td class="text-end jfn-nowrap">
            <button type="button" class="btn-jfn-ghost btn-jfn-sm" data-detail-qci="${row.id}">Detail</button>
          </td>
        </tr>`;
    }).join('');
  }

  function rebuildWoDropdown(preferWoId = null) {
    if (workOrders.length === 0) {
      woSelectEl.innerHTML = '<option value="">Belum ada Work Order lini (L1/L2/L3)</option>';
      woSelectEl.disabled = true;
      selectedWo = null;
      return;
    }

    woSelectEl.disabled = false;
    woSelectEl.innerHTML = workOrders.map((wo) => {
      const label = `${wo.wo_number} • ${wo.level_name} — ${wo.pro_number} (${wo.fg_name}) [${wo.qc_status}]`;
      return `<option value="${wo.id}">${JfnERP.escapeHtml(label)}</option>`;
    }).join('');

    const target = workOrders.find((w) => w.id === Number(preferWoId)) || workOrders[0];
    selectedWo = target;
    woSelectEl.value = String(target.id);
    woSelectEl.dispatchEvent(new Event('change'));
  }

  function selectWorkOrderById(woId) {
    const found = workOrders.find((w) => w.id === Number(woId));
    if (!found) return;
    selectedWo = found;
    initParamDraftsForWo(found);
    notesEl.value = '';
    updateHeaderFields();
    renderParameterCards();
    evaluateInspection();
  }

  function updateSidebarBadge(count) {
    const sidebarLink = document.querySelector('.jfn-sidebar a[href*="qc/line-inspections"]');
    if (!sidebarLink) return;
    let badge = sidebarLink.querySelector('.jfn-nav-badge');
    if (count > 0) {
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'jfn-nav-badge';
        sidebarLink.appendChild(badge);
      }
      badge.textContent = String(count);
    } else if (badge) {
      badge.remove();
    }
  }

  // Event Listeners: Tabs
  document.querySelectorAll('.jfn-tab-btn').forEach((btn) => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tabTarget));
  });

  // Event Listener: WO Select
  woSelectEl.addEventListener('change', () => {
    const id = Number(woSelectEl.value);
    if (!id) return;
    if (!selectedWo || selectedWo.id !== id) {
      selectWorkOrderById(id);
    }
  });

  // Event Listeners: Stage Pills
  document.querySelectorAll('[data-stage-pill]').forEach((pill) => {
    pill.addEventListener('click', () => {
      const targetStage = pill.dataset.stagePill;
      const currentProId = selectedWo ? selectedWo.pro_id : null;

      // Prioritaskan WO dari PRO yang sedang dipilih, jika tidak ada ambil WO teratas untuk tahap tsb
      const match =
        workOrders.find((w) => w.wo_type === targetStage && w.pro_id === currentProId) ||
        workOrders.find((w) => w.wo_type === targetStage);

      if (!match) {
        JfnERP.toast(`Belum ada Work Order untuk tahap ${targetStage}.`, 'warning');
        return;
      }

      woSelectEl.value = String(match.id);
      selectWorkOrderById(match.id);
      woSelectEl.dispatchEvent(new Event('change'));
    });
  });

  // Event Delegation: Parameter Inputs
  gridEl.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-bool-param]');
    if (!btn || !selectedWo) return;
    const paramId = Number(btn.dataset.boolParam);
    const val = btn.dataset.boolVal;
    paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
    paramDrafts[paramId].value = val;
    renderParameterCards();
    evaluateInspection();
  });

  gridEl.addEventListener('input', (e) => {
    if (!selectedWo) return;
    const numInput = e.target.closest('[data-num-param]');
    if (numInput) {
      const paramId = Number(numInput.dataset.numParam);
      paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
      paramDrafts[paramId].value = numInput.value;

      const param = (stageParams[selectedWo.wo_type] || []).find((p) => p.id === paramId);
      const bdg = document.getElementById('param-badge-' + paramId);
      if (param && bdg) {
        const res = checkParamPass(param, numInput.value);
        bdg.className = res.pass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';
        bdg.textContent = res.label;
      }
      evaluateInspection();
      return;
    }

    const noteInput = e.target.closest('[data-note-param]');
    if (noteInput) {
      const paramId = Number(noteInput.dataset.noteParam);
      paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
      paramDrafts[paramId].notes = noteInput.value;
    }
  });

  notesEl.addEventListener('input', evaluateInspection);

  document.getElementById('btn-reset-form').addEventListener('click', () => {
    if (!selectedWo) return;
    initParamDraftsForWo(selectedWo);
    notesEl.value = '';
    renderParameterCards();
    evaluateInspection();
  });

  // Event Delegation: Recheck Queue
  document.getElementById('recheck-table-body').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-recheck-wo]');
    if (!btn) return;
    const woId = Number(btn.dataset.recheckWo);
    woSelectEl.value = String(woId);
    selectWorkOrderById(woId);
    woSelectEl.dispatchEvent(new Event('change'));
    switchTab('input-qci');
  });

  // Event Listeners: History Filters & Detail Modal
  ['filter-stage', 'filter-status'].forEach((id) => {
    document.getElementById(id).addEventListener('change', renderHistoryTable);
  });
  document.getElementById('filter-search').addEventListener('input', renderHistoryTable);

  document.getElementById('history-table-body').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-detail-qci]');
    if (!btn) return;
    const qciId = Number(btn.dataset.detailQci);
    const record = historyList.find((r) => r.id === qciId);
    if (!record) return;

    document.getElementById('modal-detail-title').textContent = `Detail ${record.inspection_number}`;
    document.getElementById('detail-subtitle').textContent = `${record.wo_number} (${record.level_name}) • ${record.pro_number} • Cek ke-${record.check_sequence}`;

    const detailRowsHtml = (record.details || []).map((d, idx) => {
      const valText = d.measured_value !== null
        ? `${JfnERP.formatNumber(d.measured_value, 2)} ${d.unit_label}`.trim()
        : d.result_label;
      const chip = d.is_passed
        ? '<span class="jfn-chip jfn-chip-green">Lulus</span>'
        : '<span class="jfn-chip jfn-chip-red">Gagal</span>';
      return `
        <tr>
          <td>${idx + 1}. ${JfnERP.escapeHtml(d.param_name)}<div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(d.param_code)}</div></td>
          <td class="jfn-mono fw-semibold">${JfnERP.escapeHtml(valText)}</td>
          <td>${chip}</td>
          <td>${JfnERP.escapeHtml(d.notes || '—')}</td>
        </tr>`;
    }).join('');

    const statusBadge = record.result_status === 'LULUS'
      ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
      : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

    document.getElementById('detail-modal-body').innerHTML = `
      <div class="qci-confirm-block d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <div class="jfn-kv-label">Inspektur &amp; Waktu</div>
          <div class="fw-semibold">${JfnERP.escapeHtml(record.inspector_name)} <span class="jfn-mono jfn-caption">(${JfnERP.escapeHtml(record.inspected_at_fmt)})</span></div>
        </div>
        <div>${statusBadge}</div>
      </div>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Parameter</th>
              <th>Hasil Ukur</th>
              <th>Status</th>
              <th>Catatan Parameter</th>
            </tr>
          </thead>
          <tbody>${detailRowsHtml}</tbody>
        </table>
      </div>
      <div class="qci-confirm-block">
        <div class="jfn-kv-label">Catatan Temuan QC</div>
        <div>${JfnERP.escapeHtml(record.notes || 'Tidak ada catatan temuan.')}</div>
      </div>`;

    window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-qci-detail')).show();
  });

  // Confirmation Modal & Submit
  const confirmModalEl = document.getElementById('modal-confirm-post');
  const confirmSubmitBtn = document.getElementById('btn-confirm-submit');

  postBtnEl.addEventListener('click', () => {
    if (!selectedWo || !CAN_INSPECT) return;
    const ev = evaluateInspection();
    const params = stageParams[selectedWo.wo_type] || [];
    const notesVal = notesEl.value.trim();

    if (!ev.allPass && notesVal === '') {
      notesEl.classList.add('is-invalid');
      JfnERP.toast('Catatan temuan QC wajib diisi apabila status TIDAK LULUS.', 'warning');
      return;
    }

    const stageFull = (STAGE_LABELS[selectedWo.wo_type] || {}).full || selectedWo.level_name;
    document.getElementById('confirm-doc-info').textContent = `${nextQciNumber} • ${selectedWo.wo_number} / ${selectedWo.pro_number}`;
    document.getElementById('confirm-seq-info').textContent = `Urutan Pemeriksaan: Cek ke-${selectedWo.next_seq} (${stageFull})`;

    const listEl = document.getElementById('confirm-params-list');
    listEl.innerHTML = params.map((p) => {
      const draft = paramDrafts[p.id] || { value: '' };
      const res = checkParamPass(p, draft.value);
      const valDisplay = p.data_type === 'BOOLEAN_STATUS'
        ? draft.value
        : `${JfnERP.formatNumber(draft.value, 2)} ${p.unit_label}`.trim();
      const colorCls = res.pass ? 'text-success' : 'text-danger';
      return `
        <div class="d-flex align-items-center justify-content-between gap-2 small">
          <span>${p.order}. ${JfnERP.escapeHtml(p.name)}</span>
          <span class="jfn-mono fw-semibold ${colorCls}">${JfnERP.escapeHtml(valDisplay)} (${res.pass ? 'Lulus' : 'Gagal'})</span>
        </div>`;
    }).join('');

    const statusChip = document.getElementById('confirm-status-chip');
    statusChip.className = ev.allPass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';
    statusChip.textContent = ev.allPass ? 'LULUS' : 'TIDAK LULUS';
    document.getElementById('confirm-notes-text').textContent = 'Catatan Temuan: ' + (notesVal || 'Tidak ada catatan temuan');

    window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
  });

  confirmSubmitBtn.addEventListener('click', async () => {
    if (!selectedWo) return;
    const params = stageParams[selectedWo.wo_type] || [];
    const payload = {
      work_order_id: selectedWo.id,
      notes: notesEl.value.trim(),
      parameters: params.map((p) => ({
        qc_parameter_id: p.id,
        value: (paramDrafts[p.id] || {}).value ?? '',
        notes: (paramDrafts[p.id] || {}).notes ?? '',
      })),
    };

    JfnERP.setButtonLoading(confirmSubmitBtn, true, 'Memposting...');
    try {
      const res = await JfnERP.apiFetch(API_POST_URL, {
        method: 'POST',
        domain: 'D4',
        body: payload,
      });

      workOrders = res.work_orders || workOrders;
      recheckQueue = res.recheck_queue || [];
      historyList = res.history_list || [];
      nextQciNumber = res.next_qci_number || nextQciNumber;
      if (res.data && res.data.inspected_at_fmt) {
        currentTimeFmt = res.data.inspected_at_fmt;
      }

      updateSidebarBadge(Number(res.pending_badge_count || 0));
      rebuildWoDropdown(selectedWo.id);
      selectWorkOrderById(selectedWo ? selectedWo.id : 0);
      renderRecheckTable();
      renderHistoryTable();

      window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
      JfnERP.toast(res.message || 'Hasil inspeksi QC berhasil diposting.', 'success');
      switchTab('history-qci');
    } catch (err) {
      if (err && err.errors && err.errors.notes) {
        notesEl.classList.add('is-invalid');
      }
    } finally {
      JfnERP.setButtonLoading(confirmSubmitBtn, false);
    }
  });

  // Initial render
  if (selectedWo) {
    initParamDraftsForWo(selectedWo);
  }
  updateHeaderFields();
  renderParameterCards();
  evaluateInspection();
  renderRecheckTable();
  renderHistoryTable();
})();
</script>
<?= $this->endSection() ?>
