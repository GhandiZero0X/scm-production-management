<?php
$activeTab         = $activeTab ?? 'list';
$selectedHoldIrId  = (int) ($selectedHoldIrId ?? 0);
$selectedProId     = (int) ($selectedProId ?? 0);
$canManageIr       = (bool) ($canManageIr ?? true);
$kpis              = $kpis ?? [];
$irList            = $irList ?? [];
$holdPendingIrs    = $holdPendingIrs ?? [];
$pendingProResults = $pendingProResults ?? [];
$finalIrParameters = $finalIrParameters ?? [];
$holdCheckParams   = $holdCheckParams ?? [];

$bootData = [
    'activeTab'         => $activeTab,
    'canManageIr'       => $canManageIr,
    'selectedHoldIrId'  => $selectedHoldIrId,
    'selectedProId'     => $selectedProId,
    'kpis'              => $kpis,
    'irList'            => $irList,
    'holdPendingIrs'    => $holdPendingIrs,
    'pendingProResults' => $pendingProResults,
    'finalIrParameters' => $finalIrParameters,
    'urls'              => [
        'store'           => site_url('qc/inspection-reports'),
        'resolveHoldBase' => site_url('qc/inspection-reports/__ID__/resolve-hold'),
        'printBase'       => site_url('qc/inspection-reports/__ID__/print'),
        'exportCsv'       => site_url('qc/inspection-reports/export/csv'),
        'exportPdf'       => site_url('qc/inspection-reports/export/pdf'),
    ],
];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/qc-inspection-report.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div class="jfn-page-title-wrap">
    <h1 class="jfn-page-title">Laporan Inspeksi (IR)</h1>
    <p class="jfn-page-subtitle">
      Inspeksi akhir hasil produksi (PRO Result), penetapan kuantitas Accepted / Hold / Rejected, serta penyelesaian stok Hold.
    </p>
  </div>
  <div class="jfn-page-actions">
    <a id="btnIrExportCsv" href="<?= site_url('qc/inspection-reports/export/csv') ?>" class="btn-jfn-secondary">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
        <polyline points="7 10 12 15 17 10"/>
        <line x1="12" y1="15" x2="12" y2="3"/>
      </svg>
      Unduh CSV
    </a>
    <a id="btnIrExportPdf" href="<?= site_url('qc/inspection-reports/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="6 9 6 2 18 2 18 9"/>
        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
        <rect x="6" y="14" width="12" height="8"/>
      </svg>
      Unduh PDF
    </a>
  </div>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-label">Total IR Bulan Ini</div>
      <div class="jfn-kpi-value" id="kpiTotalMonth"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Dokumen inspeksi final PRO</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-label">Posted (Lolos Penuh)</div>
      <div class="jfn-kpi-value" id="kpiPostedCount"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Siap masuk gudang FG</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-label">Hold Pending</div>
      <div class="jfn-kpi-value" id="kpiHoldPendingCount"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Menunggu verifikasi ulang QC</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-label">Closed (Hold Selesai)</div>
      <div class="jfn-kpi-value" id="kpiClosedCount"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Seluruh qty hold terselesaikan</div>
    </div>
  </div>
</div>

<!-- Main Workspace Card with 3 Tabs -->
<div class="jfn-card" data-live-refresh-zone="d4-qc-ir-list" data-live-domain="D4">
  <div class="jfn-tabs-bar" role="tablist" aria-label="Menu Laporan Inspeksi">
    <button type="button"
            class="jfn-tab-btn <?= in_array($activeTab, ['list', 'create'], true) ? 'is-active' : '' ?>"
            data-ir-tab="list"
            role="tab"
            aria-selected="<?= in_array($activeTab, ['list', 'create'], true) ? 'true' : 'false' ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
        <polyline points="14 2 14 8 20 8"/>
        <line x1="16" y1="13" x2="8" y2="13"/>
        <line x1="16" y1="17" x2="8" y2="17"/>
      </svg>
      Daftar &amp; Status IR
      <span id="tabPendingProBadge" class="jfn-chip-info" <?= empty($pendingProResults) ? 'hidden' : '' ?>><?= count($pendingProResults) ?></span>
    </button>

    <button type="button"
            class="jfn-tab-btn <?= $activeTab === 'hold' ? 'is-active' : '' ?>"
            data-ir-tab="hold"
            role="tab"
            aria-selected="<?= $activeTab === 'hold' ? 'true' : 'false' ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/>
        <polyline points="12 6 12 12 16 14"/>
      </svg>
      Penyelesaian Hold
      <span id="tabHoldBadge" class="jfn-chip-warning" <?= empty($holdPendingIrs) ? 'hidden' : '' ?>><?= count($holdPendingIrs) ?></span>
    </button>
  </div>

  <!-- ====================================================================== -->
  <!-- TAB 1: DAFTAR & STATUS IR                                              -->
  <!-- ====================================================================== -->
  <section data-ir-panel="list" <?= $activeTab === 'list' ? '' : 'hidden class="d-none"' ?>>
    <!-- Antrean Hasil PRO Siap Inspeksi (Pending QC) -->
    <div class="mb-4" id="irPendingProSection">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Siap Inspeksi</span>
          <h2 class="h6 fw-bold mb-0">Antrean Hasil Produksi (PRO Result · Pending QC)</h2>
        </div>
        <span class="text-muted small">Klik baris atau tombol <strong>Input IR</strong> untuk langsung mengisi form inspeksi</span>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor PRO</th>
              <th>Referensi WO L3</th>
              <th>Produk Finish Good</th>
              <th class="text-end">Qty Produksi</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody id="irPendingProTableBody">
            <!-- Di-render oleh qc-inspection-report.js -->
          </tbody>
        </table>
      </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
      <div>
        <h2 class="h6 fw-bold mb-1">Daftar &amp; Status Laporan Inspeksi (IR)</h2>
        <div class="text-muted small" id="irTableCount">Menampilkan <?= count($irList) ?> Laporan Inspeksi</div>
      </div>

      <!-- Horizontal Filter Bar -->
      <div class="ir-filter-bar">
        <div class="ir-filter-item--status">
          <select id="irFilterStatus" class="form-select form-select-sm" aria-label="Filter Status IR">
            <option value="">Semua Status</option>
            <option value="Posted">Posted</option>
            <option value="Hold Pending">Hold Pending</option>
            <option value="Closed">Closed</option>
          </select>
        </div>
        <div class="ir-filter-item--date">
          <input id="irFilterDateFrom" type="date" class="form-control form-control-sm" title="Tanggal Mulai" aria-label="Tanggal Mulai">
        </div>
        <div class="ir-filter-item--date">
          <input id="irFilterDateTo" type="date" class="form-control form-control-sm" title="Tanggal Akhir" aria-label="Tanggal Akhir">
        </div>
        <div class="ir-filter-item--search">
          <input id="irFilterSearch" type="search" class="form-control form-control-sm" placeholder="Cari IR / PRO / Produk / Inspektur..." aria-label="Cari IR">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Nomor IR</th>
            <th>Referensi PRO &amp; Produk</th>
            <th>Ringkasan Parameter</th>
            <th>Alokasi Kuantitas</th>
            <th>Inspektur &amp; Waktu</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="irTableBody">
          <!-- Di-render oleh qc-inspection-report.js -->
        </tbody>
      </table>
    </div>
    <div id="irTablePagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </section>

  <!-- ====================================================================== -->
  <!-- TAB 2: INPUT IR BARU                                                   -->
  <!-- ====================================================================== -->
  <section data-ir-panel="create" <?= $activeTab === 'create' ? '' : 'hidden class="d-none"' ?>>
    <?php if (! $canManageIr) : ?>
      <div class="jfn-alert-warning mb-3">
        Anda masuk dalam mode lihat saja. Hanya peran <strong>QC Inspector</strong> yang dapat memposting Laporan Inspeksi baru.
      </div>
    <?php endif; ?>

    <!-- Section 1: Referensi PRO Result (Read-only dari pilihan Daftar & Status IR) -->
    <div class="mb-4">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Data Utama</span>
          <h2 class="h6 fw-bold mb-0">Form Input Laporan Inspeksi (IR)</h2>
        </div>
        <button type="button" id="btnBackToIrList" class="btn-jfn-ghost btn-sm">&larr; Kembali ke Daftar &amp; Status IR</button>
      </div>

      <div id="irProSummaryCard" class="p-3 rounded border bg-light" hidden>
        <div class="row g-3 align-items-center">
          <div class="col-md-4">
            <div class="text-muted" style="font-size:11px;">Nomor PRO</div>
            <div class="fw-bold text-dark" id="irProSummaryNumber">-</div>
          </div>
          <div class="col-md-5">
            <div class="text-muted" style="font-size:11px;">Produk Finish Good</div>
            <div class="fw-semibold text-dark" id="irProSummaryItem">-</div>
          </div>
          <div class="col-md-3 text-md-end">
            <div class="text-muted" style="font-size:11px;">Qty Produksi</div>
            <div class="fw-bold text-primary" id="irProSummaryQty">0 pack</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Section 2: Parameter QC FINAL_IR (Interaktif dari Master Parameter QC) -->
    <div class="mb-4">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-neutral">Rincian</span>
          <h2 class="h6 fw-bold mb-0">Parameter Inspeksi Akhir (FINAL_IR)</h2>
        </div>
        <span class="text-muted small">Seluruh parameter wajib memenuhi standar agar stok dapat masuk ke <strong>Accepted</strong></span>
      </div>

      <div class="row g-3" id="irFinalParamsGrid">
        <?php foreach ($finalIrParameters as $idx => $fp) : ?>
          <?php
            $code      = (string) ($fp['code'] ?? ('QCP-FIN-0' . ($idx + 1)));
            $name      = (string) ($fp['name'] ?? 'Parameter FINAL_IR');
            $desc      = (string) ($fp['description'] ?? '');
            $dataType  = (string) ($fp['data_type'] ?? 'BOOLEAN_STATUS');
            $passLabel = (string) ($fp['pass_label'] ?? 'Lulus');
            $failLabel = (string) ($fp['fail_label'] ?? 'Tidak Lulus');
            $minVal    = $fp['min_value'] !== null ? (float) $fp['min_value'] : null;
            $maxVal    = $fp['max_value'] !== null ? (float) $fp['max_value'] : null;
            $unitLabel = (string) ($fp['unit_label'] ?? '');
            $defaultNum = $minVal !== null ? number_format($minVal, 2, '.', '') : '0.00';
          ?>
          <div class="col-md-4">
            <div class="ir-param-card" data-final-param-card="<?= esc($code) ?>">
              <div class="ir-param-header">
                <div>
                  <span class="ir-param-code"><?= esc($code) ?></span>
                  <h3 class="ir-param-name"><?= ($idx + 1) . '. ' . esc($name) ?></h3>
                  <?php if ($desc !== '') : ?>
                    <p class="ir-param-desc"><?= esc($desc) ?></p>
                  <?php endif; ?>
                </div>
                <span class="jfn-chip-warning">Wajib</span>
              </div>

              <?php if ($dataType === 'BOOLEAN_STATUS') : ?>
                <div class="ir-toggle-group">
                  <button type="button"
                          class="ir-toggle-btn is-pass"
                          data-ir-final-toggle="<?= esc($code) ?>"
                          data-value="<?= esc($passLabel) ?>"
                          data-is-pass="1"><?= esc($passLabel) ?></button>
                  <button type="button"
                          class="ir-toggle-btn"
                          data-ir-final-toggle="<?= esc($code) ?>"
                          data-value="<?= esc($failLabel) ?>"
                          data-is-pass="0"><?= esc($failLabel) ?></button>
                </div>
              <?php else : ?>
                <div class="d-flex justify-content-between align-items-center">
                  <span class="text-muted small">Status Otomatis:</span>
                  <span class="jfn-chip-success" data-ir-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                </div>
                <div class="input-group input-group-sm">
                  <input type="number"
                         step="0.01"
                         min="0.01"
                         value="<?= esc($defaultNum) ?>"
                         class="form-control fw-bold text-end"
                         data-ir-final-num="<?= esc($code) ?>"
                         data-dtype="<?= esc($dataType) ?>"
                         data-min="<?= $minVal !== null ? esc((string) $minVal) : '' ?>"
                         data-max="<?= $maxVal !== null ? esc((string) $maxVal) : '' ?>"
                         data-pass-label="<?= esc($passLabel) ?>"
                         data-fail-label="<?= esc($failLabel) ?>">
                  <?php if ($unitLabel !== '') : ?>
                    <span class="input-group-text"><?= esc($unitLabel) ?></span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>

              <input type="text" class="form-control form-control-sm" data-ir-param-note="<?= esc($code) ?>" placeholder="Catatan parameter (opsional)...">
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Section 3: Alokasi Kuantitas -->
    <div class="mb-3">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Keputusan Stok</span>
          <h2 class="h6 fw-bold mb-0">Alokasi Kuantitas Hasil Inspeksi</h2>
        </div>
      </div>

      <div id="irQtyFailLockAlert" class="jfn-alert-danger mb-3" hidden>
        <strong>Parameter Mutu Tidak Memenuhi Standar:</strong> Qty Accepted dikunci ke <strong>0</strong>. Alokasikan seluruh kuantitas ke <strong>Qty Hold</strong> atau <strong>Qty Rejected</strong>.
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--accepted">
            <label for="irQtyAccepted" class="ir-qty-label ir-qty-label--accepted">Qty Accepted (Lolos)</label>
            <div class="input-group input-group-sm">
              <input id="irQtyAccepted" type="number" step="1" min="0" value="0" class="form-control fw-bold">
              <span class="input-group-text">pack</span>
            </div>
            <div class="text-muted mt-1" style="font-size:11.5px;">Masuk ke stok Good Warehouse</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--hold">
            <label for="irQtyHold" class="ir-qty-label ir-qty-label--hold">Qty Hold (Karantina)</label>
            <div class="input-group input-group-sm">
              <input id="irQtyHold" type="number" step="1" min="0" value="0" class="form-control fw-bold">
              <span class="input-group-text">pack</span>
            </div>
            <div class="text-muted mt-1" style="font-size:11.5px;">Menunggu verifikasi ulang QC</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--rejected">
            <label for="irQtyRejected" class="ir-qty-label ir-qty-label--rejected">Qty Rejected (Afval)</label>
            <div class="input-group input-group-sm">
              <input id="irQtyRejected" type="number" step="1" min="0" value="0" class="form-control fw-bold">
              <span class="input-group-text">pack</span>
            </div>
            <div class="text-muted mt-1" style="font-size:11.5px;">Ditolak / masuk proses afval</div>
          </div>
        </div>
      </div>

      <div id="irQtyBalanceBar" class="ir-balance-bar mb-3">
        <span id="irQtyBalanceText">Pilih Hasil PRO terlebih dahulu.</span>
      </div>

      <div id="irHoldNotesGroup" class="mb-3" hidden>
        <label for="irHoldNotes" class="form-label fw-semibold small">Catatan Alasan Hold <span class="text-danger">*</span></label>
        <textarea id="irHoldNotes" rows="2" class="form-control" placeholder="Jelaskan alasan karantina / temuan yang perlu dicek ulang pada batch Hold ini..."></textarea>
      </div>
    </div>

    <div class="jfn-card-footer d-flex justify-content-end gap-2 pt-3 border-top">
      <button type="button" id="btnResetIrCreate" class="btn-jfn-ghost">Reset Input</button>
      <button type="button" id="btnSubmitIrCreate" class="btn-jfn-primary" disabled>Posting Laporan Inspeksi (IR)</button>
    </div>
  </section>

  <!-- ====================================================================== -->
  <!-- TAB 3: PENYELESAIAN HOLD                                               -->
  <!-- ====================================================================== -->
  <section data-ir-panel="hold" <?= $activeTab === 'hold' ? '' : 'hidden class="d-none"' ?>>
    <div id="irHoldEmptyState" class="text-center py-5" hidden>
      <div class="fw-bold text-dark mb-1">Tidak Ada Antrean Hold Pending</div>
      <div class="text-muted small">Seluruh Laporan Inspeksi dengan kuantitas Hold telah diselesaikan.</div>
    </div>

    <div id="irHoldFormContainer" class="row g-4">
      <!-- Left: Antrean IR Hold Pending -->
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="jfn-tag-gold">Antrean Hold</span>
          <h2 class="h6 fw-bold mb-0">Pilih IR Hold Pending</h2>
        </div>
        <div id="irHoldQueueContainer" class="d-flex flex-column gap-2">
          <!-- Di-render oleh qc-inspection-report.js -->
        </div>
      </div>

      <!-- Right: Form Penyelesaian Hold -->
      <div class="col-lg-8">
        <div class="p-3 rounded border bg-light mb-3">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
              <span id="irHoldTargetBadge" class="jfn-doc-pill jfn-doc-ir">IR-</span>
              <div class="fw-bold text-dark mt-1" id="irHoldTargetProText">-</div>
            </div>
            <div class="text-end">
              <div class="small text-muted">Hold Awal: <strong id="irHoldQtyInitial">0 pack</strong></div>
              <div class="small text-warning fw-bold">Sisa Hold: <span id="irHoldQtyRemaining">0 pack</span></div>
            </div>
          </div>
          <div class="small text-muted">
            <strong>Alasan Hold Awal:</strong> <span id="irHoldTargetReason">-</span>
          </div>
        </div>

        <!-- Verifikasi Ulang Parameter FINAL_IR -->
        <div class="mb-3">
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
              <span class="jfn-tag-neutral">Verifikasi Ulang</span>
              <h3 class="h6 fw-bold mb-0">Pemeriksaan Parameter Akhir Ulang (FINAL_IR)</h3>
            </div>
            <span class="text-muted small">Semua parameter wajib lulus agar stok dapat di-<strong>Release Accepted</strong></span>
          </div>
          <div class="row g-3" id="irHoldParamsGrid">
            <?php foreach ($holdCheckParams as $idx => $hp) : ?>
              <?php
                $code       = (string) ($hp['code'] ?? ('HOLD-' . ($idx + 1)));
                $name       = (string) ($hp['name'] ?? 'Parameter Verifikasi');
                $desc       = (string) ($hp['description'] ?? 'Pastikan kondisi kemasan dan mutu sesuai standar.');
                $dataType   = (string) ($hp['data_type'] ?? 'BOOLEAN_STATUS');
                $passLabel  = (string) ($hp['pass_label'] ?? 'Lulus');
                $failLabel  = (string) ($hp['fail_label'] ?? 'Tidak Lulus');
                $minVal     = $hp['min_value'] !== null ? (float) $hp['min_value'] : null;
                $maxVal     = $hp['max_value'] !== null ? (float) $hp['max_value'] : null;
                $unitLabel  = (string) ($hp['unit_label'] ?? '');
                $defaultNum = $minVal !== null ? number_format($minVal, 2, '.', '') : '0.00';
              ?>
              <div class="col-md-6">
                <div class="ir-param-card">
                  <div class="ir-param-header">
                    <div>
                      <span class="ir-param-code"><?= esc($code) ?></span>
                      <div class="ir-param-name"><?= ($idx + 1) . '. ' . esc($name) ?></div>
                      <?php if ($desc !== '') : ?>
                        <div class="ir-param-desc"><?= esc($desc) ?></div>
                      <?php endif; ?>
                    </div>
                    <span class="jfn-chip-warning">Wajib</span>
                  </div>

                  <?php if ($dataType === 'BOOLEAN_STATUS') : ?>
                    <div class="ir-toggle-group">
                      <button type="button"
                              class="ir-toggle-btn is-pass"
                              data-hold-recheck="<?= esc($code) ?>"
                              data-label="<?= esc($name) ?>"
                              data-value="<?= esc($passLabel) ?>"
                              data-is-pass="1"><?= esc($passLabel) ?></button>
                      <button type="button"
                              class="ir-toggle-btn"
                              data-hold-recheck="<?= esc($code) ?>"
                              data-label="<?= esc($name) ?>"
                              data-value="<?= esc($failLabel) ?>"
                              data-is-pass="0"><?= esc($failLabel) ?></button>
                    </div>
                  <?php else : ?>
                    <div class="d-flex justify-content-between align-items-center">
                      <span class="text-muted small">Status Otomatis:</span>
                      <span class="jfn-chip-success" data-hold-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                    </div>
                    <div class="input-group input-group-sm">
                      <input type="number"
                             step="0.01"
                             min="0.01"
                             value="<?= esc($defaultNum) ?>"
                             class="form-control fw-bold text-end"
                             data-hold-final-num="<?= esc($code) ?>"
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

        <div id="irHoldFailLockAlert" class="jfn-alert-danger mb-3" hidden>
          <strong>Parameter FINAL_IR Tidak Memenuhi Standar:</strong> <strong>Release Accepted</strong> dikunci ke <strong>0</strong>. Alokasikan kuantitas ke <strong>Confirm Rejected</strong>.
        </div>

        <!-- Keputusan Kuantitas -->
        <div class="row g-3 mb-2">
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--accepted">
              <label for="irHoldQtyRelease" class="ir-qty-label ir-qty-label--accepted">Release Accepted (Loloskan)</label>
              <div class="input-group input-group-sm">
                <input id="irHoldQtyRelease" type="number" step="1" min="0" value="0" class="form-control fw-bold">
                <span class="input-group-text">pack</span>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--rejected">
              <label for="irHoldQtyReject" class="ir-qty-label ir-qty-label--rejected">Confirm Rejected (Tolak)</label>
              <div class="input-group input-group-sm">
                <input id="irHoldQtyReject" type="number" step="1" min="0" value="0" class="form-control fw-bold">
                <span class="input-group-text">pack</span>
              </div>
            </div>
          </div>
        </div>

        <div id="irHoldPreviewRemaining" class="mb-3 small fw-semibold">-</div>

        <div class="mb-3">
          <label for="irHoldResolutionNotes" class="form-label fw-semibold small">Catatan Hasil Verifikasi Hold <span class="text-danger">*</span></label>
          <textarea id="irHoldResolutionNotes" rows="2" class="form-control" placeholder="Tuliskan hasil inspeksi ulang dan alasan keputusan Release / Reject..."></textarea>
        </div>

        <div class="mb-3">
          <div class="small fw-bold text-muted mb-2">Riwayat Penyelesaian Sebelumnya</div>
          <div id="irHoldPastTimeline" class="ir-timeline"></div>
        </div>

        <div class="d-flex justify-content-end gap-2 pt-3 border-top">
          <button type="button" id="btnResetIrHold" class="btn-jfn-ghost">Reset</button>
          <button type="button" id="btnSubmitIrHold" class="btn-jfn-primary">Simpan Penyelesaian Hold</button>
        </div>
      </div>
    </div>
  </section>
</div>

<!-- Modal Detail IR -->
<div class="modal fade jfn-modal" id="irDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="irDetailModalTitle">Detail Laporan Inspeksi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="irDetailModalBody"></div>
      <div class="modal-footer">
        <a id="irDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary">Cetak Laporan Inspeksi</a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi -->
<div class="modal fade jfn-modal" id="irConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="irConfirmModalTitle">Konfirmasi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="irConfirmModalBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn-jfn-primary" id="btnIrConfirmProceed">Ya, Lanjutkan</button>
      </div>
    </div>
  </div>
</div>

<script type="application/json" id="irBootData"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/qc-inspection-report.js') ?>"></script>
<?= $this->endSection() ?>
