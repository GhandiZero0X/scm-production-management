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
        'exportExcel'     => site_url('qc/inspection-reports/export/xlsx'),
        'exportCsv'       => site_url('qc/inspection-reports/export/xlsx'),
        'exportPdf'       => site_url('qc/inspection-reports/export/pdf'),
    ],
];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/qc-inspection-report.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.inspection_reports.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Inspeksi akhir hasil produksi (PRO Result), penetapan kuantitas Accepted / Hold / Rejected, serta penyelesaian stok Hold.
    </p>
  </div>
  <div class="jfn-page-actions">
    <a id="btnIrExportExcel" href="<?= site_url('qc/inspection-reports/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i> Export Excel
    </a>
    <a id="btnIrExportPdf" href="<?= site_url('qc/inspection-reports/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      Unduh PDF
    </a>
  </div>
</div>

<!-- 4 KPI Cards (selaras warehouse) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Total IR Bulan Ini</div>
      <div class="jfn-kpi-value" id="kpiTotalMonth"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption">Dokumen inspeksi final PRO</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Terposting (Lolos Penuh)</div>
      <div class="jfn-kpi-value" id="kpiPostedCount"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption">Siap masuk gudang Barang Jadi</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Hold Pending</div>
      <div class="jfn-kpi-value" id="kpiHoldPendingCount"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption">Menunggu verifikasi ulang QC</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Selesai (Hold Ditutup)</div>
      <div class="jfn-kpi-value" id="kpiClosedCount"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption">Seluruh qty hold terselesaikan</div>
    </div>
  </div>
</div>

<!-- Main Workspace Card (selaras pola warehouse/do_dispatch/index.php) -->
<div class="jfn-card">
  <div class="jfn-do-tabs" role="tablist" aria-label="Menu Inspeksi Barang Jadi">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button"
              class="jfn-do-tab <?= in_array($activeTab, ['list', 'create'], true) ? 'is-active' : '' ?>"
              data-ir-tab="list"
              role="tab"
              aria-selected="<?= in_array($activeTab, ['list', 'create'], true) ? 'true' : 'false' ?>">
        <span>Daftar &amp; Status IR</span>
        <span id="tabPendingProBadge" class="jfn-do-tab-count" <?= empty($pendingProResults) ? 'hidden' : '' ?>><?= count($pendingProResults) ?></span>
      </button>

      <button type="button"
              class="jfn-do-tab <?= $activeTab === 'hold' ? 'is-active' : '' ?>"
              data-ir-tab="hold"
              role="tab"
              aria-selected="<?= $activeTab === 'hold' ? 'true' : 'false' ?>">
        <span>Penyelesaian Hold</span>
        <span id="tabHoldBadge" class="jfn-do-tab-count" <?= empty($holdPendingIrs) ? 'hidden' : '' ?>><?= count($holdPendingIrs) ?></span>
      </button>
    </div>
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
          <h2 class="h6 fw-bold mb-0">Antrean Hasil Produksi (PRO Result · Menunggu QC)</h2>
        </div>
        <span class="text-muted small">Klik baris atau tombol <strong>Input IR</strong> untuk langsung mengisi form inspeksi</span>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor PRO</th>
              <th>Referensi WO L3</th>
              <th>Produk Barang Jadi</th>
              <th class="text-end">Kuantitas Produksi</th>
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
        <h2 class="h6 fw-bold mb-1">Daftar &amp; Status Inspeksi Barang Jadi</h2>
        <div class="text-muted small" id="irTableCount">Menampilkan <?= count($irList) ?> Inspeksi Barang Jadi</div>
      </div>

      <!-- Horizontal Filter Bar -->
      <div class="ir-filter-bar">
        <div class="ir-filter-item--status">
          <select id="irFilterStatus" class="form-select form-select-sm" aria-label="Filter Status IR">
            <option value="">Semua Status</option>
            <option value="Posted">Terposting</option>
            <option value="Hold Pending">Hold Menunggu</option>
            <option value="Closed">Selesai</option>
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
            <th>PRO</th>
            <th>Produk</th>
            <th class="text-end">Kuantitas PRO</th>
            <th>Inspektur</th>
            <th>Waktu</th>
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
        Anda masuk dalam mode lihat saja. Hanya peran <strong>Inspektor QC</strong> yang dapat memposting Inspeksi Barang Jadi baru.
      </div>
    <?php endif; ?>

    <!-- Section 1: Referensi PRO Result (Read-only dari pilihan Daftar & Status IR) -->
    <div class="mb-4">
      <div class="jfn-card-header mb-2">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">1</span>
          <span>Data Utama Inspeksi Barang Jadi</span>
        </h2>
        <button type="button" id="btnBackToIrList" class="btn-jfn-secondary btn-sm">&larr; Kembali ke Daftar</button>
      </div>

      <div id="irProSummaryCard" class="p-3 rounded border bg-light" hidden>
        <div class="row g-3 align-items-center">
          <div class="col-md-4">
            <div class="text-muted" style="font-size:11px;">Nomor PRO</div>
            <div class="fw-bold text-dark" id="irProSummaryNumber">-</div>
          </div>
          <div class="col-md-5">
            <div class="text-muted" style="font-size:11px;">Produk Barang Jadi</div>
            <div class="fw-semibold text-dark" id="irProSummaryItem">-</div>
          </div>
          <div class="col-md-3 text-md-end">
            <div class="text-muted" style="font-size:11px;">Kuantitas Produksi</div>
            <div class="fw-bold text-primary" id="irProSummaryQty">0 pack</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Section 2: Parameter QC FINAL_IR (Interaktif dari Master Parameter QC) -->
    <div class="mb-4">
      <div class="jfn-card-header mb-2">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span>Parameter Inspeksi Akhir (FINAL_IR)</span>
        </h2>
        <span class="jfn-caption">Seluruh parameter wajib memenuhi standar agar stok dapat masuk ke <strong>Accepted</strong></span>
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
      <div class="jfn-card-header mb-2">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span>Alokasi Kuantitas Hasil Inspeksi</span>
        </h2>
      </div>

      <div id="irQtyFailLockAlert" class="jfn-alert-danger mb-3" hidden>
        <strong>Parameter Mutu Tidak Memenuhi Standar:</strong> Kuantitas Accepted dikunci ke <strong>0</strong>. Alokasikan seluruh kuantitas ke <strong>Kuantitas Hold</strong> atau <strong>Kuantitas Rejected</strong>.
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--accepted">
            <label for="irQtyAccepted" class="ir-qty-label ir-qty-label--accepted">Kuantitas Accepted (Lolos)</label>
            <div class="input-group input-group-sm">
              <input id="irQtyAccepted" type="number" step="1" min="0" value="0" class="form-control fw-bold">
              <span class="input-group-text">pack</span>
            </div>
            <div class="text-muted mt-1" style="font-size:11.5px;">Masuk ke stok Gudang Barang Jadi</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--hold">
            <label for="irQtyHold" class="ir-qty-label ir-qty-label--hold">Kuantitas Hold (Karantina)</label>
            <div class="input-group input-group-sm">
              <input id="irQtyHold" type="number" step="1" min="0" value="0" class="form-control fw-bold">
              <span class="input-group-text">pack</span>
            </div>
            <div class="text-muted mt-1" style="font-size:11.5px;">Menunggu verifikasi ulang QC</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--rejected">
            <label for="irQtyRejected" class="ir-qty-label ir-qty-label--rejected">Kuantitas Rejected (Afval)</label>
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
      <button type="button" id="btnSubmitIrCreate" class="btn-jfn-primary" disabled>Posting Inspeksi Barang Jadi</button>
    </div>
  </section>

  <!-- ====================================================================== -->
  <!-- TAB 3: PENYELESAIAN HOLD                                               -->
  <!-- ====================================================================== -->
  <section data-ir-panel="hold" <?= $activeTab === 'hold' ? '' : 'hidden class="d-none"' ?>>
    <div id="irHoldEmptyState" class="text-center py-5" hidden>
      <div class="fw-bold text-dark mb-1">Belum Ada Data Antrean Hold Pending</div>
      <div class="text-muted small">Seluruh data Inspeksi Barang Jadi dengan kuantitas Hold telah diselesaikan.</div>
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
            <span class="text-muted small">Semua parameter wajib lulus agar stok dapat di-<strong>Lepas (Diterima)</strong></span>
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
          <strong>Parameter FINAL_IR Tidak Memenuhi Standar:</strong> <strong>Lepas (Diterima)</strong> dikunci ke <strong>0</strong>. Alokasikan kuantitas ke <strong>Konfirmasi (Ditolak)</strong>.
        </div>

        <!-- Keputusan Kuantitas -->
        <div class="row g-3 mb-2">
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--accepted">
              <label for="irHoldQtyRelease" class="ir-qty-label ir-qty-label--accepted">Lepas / Diterima (Loloskan)</label>
              <div class="input-group input-group-sm">
                <input id="irHoldQtyRelease" type="number" step="1" min="0" value="0" class="form-control fw-bold">
                <span class="input-group-text">pack</span>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--rejected">
              <label for="irHoldQtyReject" class="ir-qty-label ir-qty-label--rejected">Konfirmasi / Ditolak (Tolak)</label>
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
        <h5 class="modal-title fw-bold" id="irDetailModalTitle">Detail Inspeksi Barang Jadi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="irDetailModalBody"></div>
      <div class="modal-footer">
        <a id="irDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary">Cetak Inspeksi Barang Jadi</a>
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