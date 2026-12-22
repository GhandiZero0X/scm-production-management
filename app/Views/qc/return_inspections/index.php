<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var bool $canManageIrr
 * @var string $activeTab
 * @var int $selectedReturnId
 * @var array<string, int> $kpis
 * @var list<array<string, mixed>> $rows
 * @var list<array<string, mixed>> $finalIrParameters
 * @var array<string, mixed> $actor
 */
$canManageIrr      = $canManageIrr ?? false;
$activeTab         = $activeTab ?? 'list';
$selectedReturnId  = (int) ($selectedReturnId ?? 0);
$kpis              = $kpis ?? [];
$rows              = $rows ?? [];
$finalIrParameters = $finalIrParameters ?? [];
$actor             = $actor ?? [];

$bootData = [
    'activeTab'         => $activeTab,
    'canManageIrr'      => $canManageIrr,
    'selectedReturnId'  => $selectedReturnId,
    'kpis'              => $kpis,
    'rows'              => $rows,
    'finalIrParameters' => $finalIrParameters,
    'actorName'         => (string) ($actor['full_name'] ?? 'QC Inspector'),
    'urls'              => [
        'data'        => site_url('qc/return-inspections/data'),
        'verifyStage1'=> site_url('qc/return-inspections/stage-1/__ID__'),
        'storeIrr'    => site_url('qc/return-inspections'),
        'printBase'   => site_url('qc/return-inspections/__ID__/print'),
    ],
];
?>
<?php $this->extend('layouts/main'); ?>

<?php $this->section('styles'); ?>
<link rel="stylesheet" href="<?= base_url('assets/css/qc-return-inspection.css?v=' . time()) ?>">
<?php $this->endSection(); ?>

<?php $this->section('content'); ?>
<script id="irrBootData" type="application/json"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<!-- Page Title & Actions -->
<div class="jfn-page-header mb-3">
  <div>
    <h1 class="jfn-h1 mb-1">Daftar &amp; Status Inspeksi Retur (IRR)</h1>
    <p class="jfn-caption mb-0">
      Pemantauan dokumen retur pelanggan dari verifikasi IR historis (Tahap 1) hingga pemeriksaan fisik IRR &amp; disposisi gudang cacat (Tahap 2).
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('qc/return-inspections/export/csv') ?>" class="btn-jfn-secondary">
      <i class="bi bi-download"></i> Unduh CSV
    </a>
    <a href="<?= site_url('qc/return-inspections/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
    </a>
  </div>
</div>

<!-- Top 4 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-label">Total Dokumen Retur</div>
      <div class="jfn-kpi-value" id="kpiTotalReturns"><?= number_format((int) ($kpis['total_returns'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Seluruh klaim retur tercatat</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-label">Menunggu Verifikasi (Tahap 1)</div>
      <div class="jfn-kpi-value" id="kpiPendingStage1"><?= number_format((int) ($kpis['pending_stage1'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Cek bukti IR produksi lama</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-label">Siap Inspeksi Fisik (Tahap 2)</div>
      <div class="jfn-kpi-value" id="kpiReadyStage2"><?= number_format((int) ($kpis['ready_stage2'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Barang sudah diterima WH-DEFECT</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-label">IRR Selesai &amp; Disposisi</div>
      <div class="jfn-kpi-value" id="kpiCompletedIrr"><?= number_format((int) ($kpis['completed_irr'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Tercatat di return_inspections</div>
    </div>
  </div>
</div>

<!-- Main Card -->
<div class="jfn-card" data-live-refresh-zone="d4-qc-irr-list" data-live-domain="D4">
  <div role="tablist" aria-label="Tahap Inspeksi Retur" class="jfn-tabs-bar">
    <button type="button"
            role="tab"
            class="jfn-tab-btn is-active"
            data-irr-tab="list"
            aria-selected="true">
      Daftar &amp; Status IRR
    </button>
  </div>

  <!-- TAB 1: DAFTAR & STATUS IRR -->
  <section data-irr-panel="list" <?= $activeTab === 'list' ? '' : 'hidden class="d-none"' ?>>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn-jfn-primary btn-sm" data-irr-stage-filter="all">Semua Retur</button>
        <button type="button" class="btn-jfn-secondary btn-sm" data-irr-stage-filter="tahap1">Tahap 1: Verifikasi IR Historis</button>
        <button type="button" class="btn-jfn-secondary btn-sm" data-irr-stage-filter="tahap2">Tahap 2: Inspeksi Fisik (IRR)</button>
      </div>
      <span class="text-muted small" id="irrTableCount">Menampilkan 0 retur</span>
    </div>

    <div class="irr-filter-bar mb-3">
      <div class="irr-filter-item--search">
        <input id="irrFilterSearch" type="search" class="form-control form-control-sm" placeholder="Cari No. Retur, No. IRR, Pelanggan, atau SKU..." aria-label="Cari IRR">
      </div>
      <div class="irr-filter-item--select">
        <select id="irrFilterStatus" class="form-select form-select-sm" aria-label="Filter Status">
          <option value="">Semua Status Retur</option>
          <option value="Pending QC">Pending QC (Tahap 1)</option>
          <option value="Verified Defect">Verified Defect</option>
          <option value="Approved">Approved</option>
          <option value="Replacement In Progress">Replacement In Progress</option>
          <option value="Completed">Completed</option>
          <option value="Cancelled">Cancelled</option>
        </select>
      </div>
      <div class="irr-filter-item--select">
        <select id="irrFilterDisposition" class="form-select form-select-sm" aria-label="Filter Disposisi">
          <option value="">Semua Disposisi</option>
          <option value="DIJUAL_KEMBALI">Layak Jual Reject (DO Reject)</option>
          <option value="TIDAK_LAYAK_JUAL">Tidak Layak Jual / Tanpa Disposisi</option>
          <option value="NONE">Belum Ada Disposisi</option>
        </select>
      </div>
      <div>
        <button type="button" id="btnResetIrrFilter" class="btn-jfn-secondary btn-sm">Reset</button>
      </div>
    </div>

    <div class="table-responsive">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>No. Retur / IRR</th>
            <th>Pelanggan &amp; Produk</th>
            <th>Tanda Terima / IR Lama</th>
            <th>Catatan / Parameter</th>
            <th>Rekomendasi Disposisi</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="irrTableBody">
          <tr><td colspan="7" class="text-center text-muted py-4">Memuat data inspeksi retur...</td></tr>
        </tbody>
      </table>
    </div>
    <div id="irrPagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </section>

  <!-- TAB 2: TAHAP 1 — VERIFIKASI IR HISTORIS -->
  <section data-irr-panel="stage1" <?= $activeTab === 'stage1' ? '' : 'hidden class="d-none"' ?>>
    <div class="jfn-alert-warning mb-4">
      <i class="bi bi-info-circle-fill me-2"></i>
      Saat retur berstatus <strong>Pending QC</strong> (sebelum barang tiba di gudang), QC memeriksa dokumen IR produksi historis sebelum menyetujui penarikan barang (<code>Verified Defect</code>) atau menolak klaim (<code>Cancelled</code>).
    </div>

    <div id="irrStage1Empty" class="text-center py-5" hidden>
      <div class="fw-bold text-dark mb-1">Tidak Ada Dokumen Retur Menunggu Verifikasi Tahap 1</div>
      <div class="text-muted small mb-3">Pilih baris dari Daftar &amp; Status IRR atau tunggu klaim retur baru berstatus Pending QC.</div>
      <button type="button" class="btn-jfn-secondary btn-sm" data-goto-list>Kembali ke Daftar IRR</button>
    </div>

    <div id="irrStage1FormContainer">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Data Utama</span>
          <h2 class="h6 fw-bold mb-0">Data Utama Verifikasi IR Historis</h2>
        </div>
        <button type="button" class="btn-jfn-ghost btn-sm" data-goto-list>
          <i class="bi bi-arrow-left"></i> Kembali ke Daftar
        </button>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label for="t1ReturnDisplay" class="form-label fw-semibold small">Dokumen Retur</label>
          <input id="t1ReturnDisplay" type="text" class="form-control fw-semibold" readonly>
        </div>
        <div class="col-md-3">
          <label for="t1IrNumber" class="form-label fw-semibold small">IR Produksi Lama</label>
          <input id="t1IrNumber" type="text" class="form-control font-monospace" readonly>
        </div>
        <div class="col-md-3">
          <label for="t1ReturnStatus" class="form-label fw-semibold small">Status Retur</label>
          <input id="t1ReturnStatus" type="text" class="form-control fw-semibold" readonly>
        </div>
      </div>

      <div class="irr-evidence-box mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-neutral">Rincian</span>
            <h3 class="h6 fw-bold mb-0">Ringkasan Bukti IR Produksi Historis</h3>
          </div>
          <span id="t1SkuBadge" class="jfn-chip-info">-</span>
        </div>

        <div id="t1ClaimNotesBox" class="text-muted small mb-3"></div>
        <div id="t1ParamsGrid" class="row g-3"></div>
      </div>

      <div class="mb-4">
        <label for="t1Notes" class="form-label fw-semibold small">Catatan Verifikasi QC <span class="text-danger">*</span></label>
        <textarea id="t1Notes" rows="2" class="form-control" placeholder="Tuliskan hasil verifikasi dokumen IR historis &amp; alasan persetujuan / penolakan klaim..."></textarea>
      </div>

      <div id="t1ReadOnlyNotice" class="jfn-alert-info mb-3" hidden>
        Dokumen retur ini sudah melewati Tahap 1. Form hanya ditampilkan sebagai arsip baca.
      </div>

      <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
        <button type="button" id="btnT1Reject" class="btn btn-danger fw-semibold">
          <i class="bi bi-x-circle"></i> Tolak Klaim Retur (Cancelled)
        </button>
        <button type="button" id="btnT1Approve" class="btn-jfn-primary">
          <i class="bi bi-check-circle"></i> Setujui Penarikan Barang (Verified Defect)
        </button>
      </div>
    </div>
  </section>

  <!-- TAB 3: TAHAP 2 — PEMERIKSAAN FISIK RETUR (IRR) -->
  <section data-irr-panel="stage2" <?= $activeTab === 'stage2' ? '' : 'hidden class="d-none"' ?>>
    <div id="irrStage2LockBanner" class="jfn-alert-danger mb-3" hidden></div>

    <div id="irrStage2Wrapper">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Data Utama</span>
          <h2 class="h6 fw-bold mb-0">Data Utama Pemeriksaan Fisik Retur (IRR)</h2>
        </div>
        <button type="button" class="btn-jfn-ghost btn-sm" data-goto-list>
          <i class="bi bi-arrow-left"></i> Kembali ke Daftar
        </button>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <label for="t2IrrNumber" class="form-label fw-semibold small">Nomor Dokumen IRR</label>
          <input id="t2IrrNumber" type="text" class="form-control font-monospace fw-semibold" value="Otomatis (IRR-YYYYMM-XXXX)" readonly>
        </div>
        <div class="col-md-4">
          <label for="t2ReturnDisplay" class="form-label fw-semibold small">Dokumen Retur</label>
          <input id="t2ReturnDisplay" type="text" class="form-control fw-semibold" readonly>
        </div>
        <div class="col-md-3">
          <label for="t2RrNumber" class="form-label fw-semibold small">Tanda Terima Retur (RR)</label>
          <input id="t2RrNumber" type="text" class="form-control font-monospace" readonly>
        </div>
        <div class="col-md-2">
          <label for="t2Inspector" class="form-label fw-semibold small">Petugas QC</label>
          <input id="t2Inspector" type="text" class="form-control" value="<?= esc((string) ($actor['full_name'] ?? 'QC Inspector')) ?>" readonly>
        </div>
      </div>

      <div class="irr-evidence-box d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
          <div class="small text-muted fw-semibold text-uppercase">Item Retur yang Diperiksa</div>
          <div class="fw-bold text-dark" id="t2SkuSummary">-</div>
        </div>
        <span id="t2RrStatusBadge" class="jfn-chip-warning">Menunggu Status</span>
      </div>

      <!-- Parameter FINAL_IR Dinamis -->
      <div class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-neutral">Rincian</span>
            <h3 class="h6 fw-bold mb-0">Parameter Pemeriksaan Mutu (FINAL_IR)</h3>
          </div>
          <span class="text-muted small">Hasil parameter otomatis diringkas ke catatan fisik IRR</span>
        </div>

        <div class="row g-3" id="t2FinalParamsGrid">
          <?php foreach ($finalIrParameters as $idx => $fp) : ?>
            <?php
              $code       = (string) ($fp['code'] ?? ('QCP-FIN-0' . ($idx + 1)));
              $name       = (string) ($fp['name'] ?? 'Parameter FINAL_IR');
              $desc       = (string) ($fp['description'] ?? '');
              $dataType   = (string) ($fp['data_type'] ?? 'BOOLEAN_STATUS');
              $passLabel  = (string) ($fp['pass_label'] ?? 'Lulus');
              $failLabel  = (string) ($fp['fail_label'] ?? 'Tidak Lulus');
              $minVal     = $fp['min_value'] !== null ? (float) $fp['min_value'] : null;
              $maxVal     = $fp['max_value'] !== null ? (float) $fp['max_value'] : null;
              $unitLabel  = (string) ($fp['unit_label'] ?? '');
              $defaultNum = $minVal !== null ? number_format($minVal, 2, '.', '') : '0.00';
            ?>
            <div class="col-md-4">
              <div class="irr-param-card">
                <div class="irr-param-header">
                  <div>
                    <span class="irr-param-code"><?= esc($code) ?></span>
                    <div class="irr-param-name"><?= ($idx + 1) . '. ' . esc($name) ?></div>
                    <?php if ($desc !== '') : ?>
                      <p class="irr-param-desc"><?= esc($desc) ?></p>
                    <?php endif; ?>
                  </div>
                  <span class="jfn-chip-warning">Wajib</span>
                </div>

                <?php if ($dataType === 'BOOLEAN_STATUS') : ?>
                  <div class="irr-toggle-group">
                    <button type="button"
                            class="irr-toggle-btn is-pass"
                            data-irr-toggle="<?= esc($code) ?>"
                            data-label="<?= esc($name) ?>"
                            data-value="<?= esc($passLabel) ?>"
                            data-is-pass="1"><?= esc($passLabel) ?></button>
                    <button type="button"
                            class="irr-toggle-btn"
                            data-irr-toggle="<?= esc($code) ?>"
                            data-label="<?= esc($name) ?>"
                            data-value="<?= esc($failLabel) ?>"
                            data-is-pass="0"><?= esc($failLabel) ?></button>
                  </div>
                <?php else : ?>
                  <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Status Otomatis:</span>
                    <span class="jfn-chip-success" data-irr-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                  </div>
                  <div class="input-group input-group-sm">
                    <input type="number"
                           step="0.01"
                           min="0.01"
                           value="<?= esc($defaultNum) ?>"
                           class="form-control fw-bold text-end"
                           data-irr-num="<?= esc($code) ?>"
                           data-label="<?= esc($name) ?>"
                           data-dtype="<?= esc($dataType) ?>"
                           data-min="<?= $minVal !== null ? esc((string) $minVal) : '' ?>"
                           data-max="<?= $maxVal !== null ? esc((string) $maxVal) : '' ?>"
                           data-unit="<?= esc($unitLabel) ?>"
                           data-pass-label="<?= esc($passLabel) ?>"
                           data-fail-label="<?= esc($failLabel) ?>">
                    <?php if ($unitLabel !== '') : ?>
                      <span class="input-group-text"><?= esc($unitLabel) ?></span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Klasifikasi Cacat & Catatan Kondisi Fisik -->
      <div class="row g-3 mb-4">
        <div class="col-md-5">
          <label for="t2DefectClass" class="form-label fw-semibold small">Klasifikasi Kerusakan <span class="text-danger">*</span></label>
          <select id="t2DefectClass" class="form-select">
            <option value="Kemasan Bocor & Kempis (Gas Hilang)">Kemasan Bocor &amp; Kempis (Gas Hilang)</option>
            <option value="Kode Batch / Tanggal Kedaluwarsa Tidak Sesuai">Kode Batch / Tanggal Kedaluwarsa Tidak Sesuai</option>
            <option value="Terdeteksi Kontaminan Logam (Metal Detector)">Terdeteksi Kontaminan Logam (Metal Detector)</option>
            <option value="Label Kemasan Rusak / Tidak Terbaca">Label Kemasan Rusak / Tidak Terbaca</option>
            <option value="Salah Kirim SKU / Kondisi Utuh">Salah Kirim SKU / Kondisi Utuh</option>
          </select>
        </div>
        <div class="col-md-7">
          <label for="t2PhysNotes" class="form-label jfn-label">Catatan Kondisi Fisik <span class="text-danger">*</span></label>
          <input id="t2PhysNotes" type="text" class="form-control" placeholder="Jelaskan kondisi fisik barang retur yang diterima di WH-DEFECT...">
        </div>
      </div>

      <!-- Dasar Disposisi Stok Retur (API-14) -->
      <div class="irr-evidence-box mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold">Disposisi Stok</span>
            <h3 class="h6 fw-bold mb-0">Dasar Disposisi Stok Retur (WH-DEFECT)</h3>
          </div>
          <span class="jfn-chip-warning">Rujukan Stok Retur</span>
        </div>

        <div class="row g-3">
          <div class="col-md-4">
            <label for="t2BatchNumber" class="form-label jfn-label">Batch Gudang Cacat (WH-DEFECT)</label>
            <input id="t2BatchNumber" type="text" class="form-control font-monospace" readonly>
          </div>
          <div class="col-md-5">
            <label for="t2DispositionAction" class="form-label jfn-label">Rekomendasi Tindak Lanjut</label>
            <select id="t2DispositionAction" class="form-select">
              <option value="DIJUAL_KEMBALI">Layak Jual Produk Reject (DIJUAL_KEMBALI / DO Reject)</option>
              <option value="NONE">Tidak Layak Jual / Tanpa Disposisi Jual</option>
            </select>
          </div>
          <div class="col-md-3">
            <label for="t2QtyDisposed" class="form-label fw-semibold small">Jumlah Disposisi</label>
            <div class="input-group">
              <input id="t2QtyDisposed" type="number" min="1" step="1" class="form-control font-monospace text-end fw-bold">
              <span class="input-group-text" id="t2QtyUnit">PCS</span>
            </div>
          </div>
          <div class="col-12" id="t2DispositionNotesGroup">
            <label for="t2DispositionNotes" class="form-label fw-semibold small">Catatan Disposisi Reject (Opsional)</label>
            <input id="t2DispositionNotes" type="text" class="form-control" placeholder="Contoh: Grade B / Pakan Ternak (siap jual reject)...">
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
        <button type="button" class="btn-jfn-secondary" data-goto-list>Kembali ke Daftar IRR</button>
        <button type="button" id="btnSubmitIrr" class="btn-jfn-primary">
          <i class="bi bi-save"></i> Simpan Inspeksi Retur (IRR)
        </button>
      </div>
    </div>
  </section>
</div>

<!-- Modal Detail IRR -->
<div class="modal fade jfn-modal" id="irrDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="irrDetailModalTitle">Detail Inspeksi Retur (IRR)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="irrDetailModalBody"></div>
      <div class="modal-footer">
        <a id="irrDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary">Cetak Inspeksi Retur</a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi -->
<div class="modal fade jfn-modal" id="irrConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="irrConfirmTitle">Konfirmasi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="irrConfirmBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn-jfn-primary" id="btnIrrConfirmProceed">Ya, Lanjutkan</button>
      </div>
    </div>
  </div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= base_url('assets/js/qc-return-inspection.js?v=' . time()) ?>"></script>
<?php $this->endSection(); ?>
