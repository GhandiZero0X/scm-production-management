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
      <?= esc(lang('QualityLogistics.inspection_reports.subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a id="btnIrExportExcel" href="<?= site_url('qc/inspection-reports/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('QualityLogistics.inspection_reports.export_excel')) ?>
    </a>
    <a id="btnIrExportPdf" href="<?= site_url('qc/inspection-reports/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <?= esc(lang('QualityLogistics.inspection_reports.export_pdf')) ?>
    </a>
  </div>
</div>

<!-- 4 KPI Cards (selaras warehouse) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.inspection_reports.kpi_total_month')) ?></div>
      <div class="jfn-kpi-value" id="kpiTotalMonth"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.inspection_reports.kpi_total_month_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.inspection_reports.kpi_posted')) ?></div>
      <div class="jfn-kpi-value" id="kpiPostedCount"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.inspection_reports.kpi_posted_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.inspection_reports.kpi_hold_pending')) ?></div>
      <div class="jfn-kpi-value" id="kpiHoldPendingCount"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.inspection_reports.kpi_hold_pending_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.inspection_reports.kpi_closed')) ?></div>
      <div class="jfn-kpi-value" id="kpiClosedCount"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.inspection_reports.kpi_closed_cap')) ?></div>
    </div>
  </div>
</div>

<!-- Main Workspace Card (selaras pola warehouse/do_dispatch/index.php) -->
<div class="jfn-card">
  <div class="jfn-do-tabs" role="tablist" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.tablist_aria'), 'attr') ?>">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button"
              class="jfn-do-tab <?= in_array($activeTab, ['list', 'create'], true) ? 'is-active' : '' ?>"
              data-ir-tab="list"
              role="tab"
              aria-selected="<?= in_array($activeTab, ['list', 'create'], true) ? 'true' : 'false' ?>">
        <span><?= esc(lang('QualityLogistics.inspection_reports.tab_list')) ?></span>
        <span id="tabPendingProBadge" class="jfn-do-tab-count" <?= empty($pendingProResults) ? 'hidden' : '' ?>><?= count($pendingProResults) ?></span>
      </button>

      <button type="button"
              class="jfn-do-tab <?= $activeTab === 'hold' ? 'is-active' : '' ?>"
              data-ir-tab="hold"
              role="tab"
              aria-selected="<?= $activeTab === 'hold' ? 'true' : 'false' ?>">
        <span><?= esc(lang('QualityLogistics.inspection_reports.tab_hold')) ?></span>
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
          <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.inspection_reports.badge_ready_inspect')) ?></span>
          <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.inspection_reports.pending_pro_title')) ?></h2>
        </div>
        <span class="text-muted small"><?= esc(lang('QualityLogistics.inspection_reports.pending_pro_hint')) ?></span>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('QualityLogistics.inspection_reports.col_pro_number')) ?></th>
              <th><?= esc(lang('QualityLogistics.inspection_reports.col_wo_l3_ref')) ?></th>
              <th><?= esc(lang('QualityLogistics.inspection_reports.col_fg_product')) ?></th>
              <th><?= esc(lang('QualityLogistics.inspection_reports.col_batch_expiry')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.inspection_reports.col_qty_produced')) ?></th>
              <th><?= esc(lang('QualityLogistics.inspection_reports.col_status_short')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.inspection_reports.col_action')) ?></th>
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
        <h2 class="h6 fw-semibold mb-1"><?= esc(lang('QualityLogistics.inspection_reports.list_section_title')) ?></h2>
        <div class="text-muted small" id="irTableCount"><?= esc(lang('QualityLogistics.inspection_reports.list_count_init', ['count' => count($irList)])) ?></div>
      </div>

      <!-- Horizontal Filter Bar -->
      <div class="ir-filter-bar">
        <div class="ir-filter-item--status">
          <select id="irFilterStatus" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.filter_status_aria'), 'attr') ?>">
            <option value=""><?= esc(lang('QualityLogistics.inspection_reports.filter_all_status')) ?></option>
            <option value="Posted"><?= esc(lang('QualityLogistics.inspection_reports.status_posted')) ?></option>
            <option value="Hold Pending"><?= esc(lang('QualityLogistics.inspection_reports.status_hold_pending')) ?></option>
            <option value="Closed"><?= esc(lang('QualityLogistics.inspection_reports.status_closed')) ?></option>
          </select>
        </div>
        <div class="ir-filter-item--date">
          <input id="irFilterDateFrom" type="date" class="form-control form-control-sm" title="<?= esc(lang('QualityLogistics.inspection_reports.filter_date_from'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.filter_date_from'), 'attr') ?>">
        </div>
        <div class="ir-filter-item--date">
          <input id="irFilterDateTo" type="date" class="form-control form-control-sm" title="<?= esc(lang('QualityLogistics.inspection_reports.filter_date_to'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.filter_date_to'), 'attr') ?>">
        </div>
        <div class="ir-filter-item--search">
          <input id="irFilterSearch" type="search" class="form-control form-control-sm" placeholder="<?= esc(lang('QualityLogistics.inspection_reports.filter_search_placeholder'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.filter_search_aria'), 'attr') ?>">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_ir_number')) ?></th>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_pro_short')) ?></th>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_product')) ?></th>
            <th class="text-end"><?= esc(lang('QualityLogistics.inspection_reports.col_qty_pro')) ?></th>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_inspector')) ?></th>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_time')) ?></th>
            <th><?= esc(lang('QualityLogistics.inspection_reports.col_status_short')) ?></th>
            <th class="text-end"><?= esc(lang('QualityLogistics.inspection_reports.col_action')) ?></th>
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
        <?= esc(lang('QualityLogistics.inspection_reports.readonly_notice')) ?>
      </div>
    <?php endif; ?>

    <!-- Section 1: Referensi PRO Result (Read-only dari pilihan Daftar & Status IR) -->
    <div class="mb-4">
      <div class="jfn-card-header mb-2">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">1</span>
          <span><?= esc(lang('QualityLogistics.inspection_reports.section_1_title')) ?></span>
        </h2>
        <button type="button" id="btnBackToIrList" class="btn-jfn-secondary btn-sm">&larr; <?= esc(lang('QualityLogistics.inspection_reports.back_to_list')) ?></button>
      </div>

      <div id="irProSummaryCard" class="p-3 rounded border bg-light" hidden>
        <div class="row g-3 align-items-center">
          <div class="col-md-3">
            <div class="text-muted ux-fs-11px" ><?= esc(lang('QualityLogistics.inspection_reports.col_pro_number')) ?></div>
            <div class="fw-semibold text-dark" id="irProSummaryNumber">-</div>
          </div>
          <div class="col-md-3">
            <div class="text-muted ux-fs-11px" ><?= esc(lang('QualityLogistics.inspection_reports.col_fg_product')) ?></div>
            <div class="fw-semibold text-dark" id="irProSummaryItem">-</div>
          </div>
          <div class="col-md-4">
            <div class="text-muted ux-fs-11px"><?= esc(lang('QualityLogistics.inspection_reports.js_detail_batch_exp')) ?></div>
            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
              <span class="jfn-doc-pill jfn-doc-batch" id="irProSummaryBatch">-</span>
              <span class="jfn-chip jfn-chip-blue jfn-mono" id="irProSummaryExpiry">-</span>
            </div>
            <div class="jfn-caption mt-1" id="irProSummaryExpirySource"></div>
          </div>
          <div class="col-md-2 text-md-end">
            <div class="text-muted ux-fs-11px" ><?= esc(lang('QualityLogistics.inspection_reports.col_qty_produced')) ?></div>
            <div class="fw-semibold text-primary" id="irProSummaryQty">0 <?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Section 2: Parameter QC FINAL_IR (Interaktif dari Master Parameter QC) -->
    <div class="mb-4">
      <div class="jfn-card-header mb-2">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc(lang('QualityLogistics.inspection_reports.section_2_title')) ?></span>
        </h2>
        <span class="jfn-caption"><?= esc(lang('QualityLogistics.inspection_reports.section_2_hint')) ?></span>
      </div>

      <div id="irLabelVerifyCallout" class="jfn-alert jfn-alert-info mb-3" hidden>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100">
          <div>
            <strong><i class="bi bi-upc-scan me-1"></i><?= esc(lang('QualityLogistics.inspection_reports.label_verify_callout_title')) ?></strong>
            <span class="ms-1"><?= esc(lang('QualityLogistics.inspection_reports.label_verify_callout_hint')) ?></span>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="jfn-doc-pill jfn-doc-batch" id="irVerifyBatch">-</span>
            <span class="jfn-chip jfn-chip-blue jfn-mono fw-semibold"><i class="bi bi-lock-fill me-1"></i><span id="irVerifyExpiry">-</span></span>
          </div>
        </div>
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
                <span class="jfn-chip-warning"><?= esc(lang('QualityLogistics.inspection_reports.badge_required')) ?></span>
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
                  <span class="text-muted small"><?= esc(lang('QualityLogistics.inspection_reports.auto_status_label')) ?></span>
                  <span class="jfn-chip-success" data-ir-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                </div>
                <div class="input-group input-group-sm">
                  <input type="number"
                         step="0.01"
                         min="0.01"
                         value="<?= esc($defaultNum) ?>"
                         class="form-control fw-semibold text-end"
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

              <input type="text" class="form-control form-control-sm" data-ir-param-note="<?= esc($code) ?>" placeholder="<?= esc(lang('QualityLogistics.inspection_reports.param_note_placeholder'), 'attr') ?>">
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
          <span><?= esc(lang('QualityLogistics.inspection_reports.section_3_title')) ?></span>
        </h2>
      </div>

      <div id="irQtyFailLockAlert" class="jfn-alert-danger mb-3" hidden>
        <?= esc(lang('QualityLogistics.inspection_reports.fail_lock_alert')) ?>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--accepted">
            <label for="irQtyAccepted" class="ir-qty-label ir-qty-label--accepted"><?= esc(lang('QualityLogistics.inspection_reports.qty_accepted_label')) ?></label>
            <div class="input-group input-group-sm">
              <input id="irQtyAccepted" type="number" step="1" min="0" value="0" class="form-control fw-semibold">
              <span class="input-group-text"><?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span>
            </div>
            <div class="text-muted mt-1 ux-fs-11-5px" ><?= esc(lang('QualityLogistics.inspection_reports.qty_accepted_hint')) ?></div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--hold">
            <label for="irQtyHold" class="ir-qty-label ir-qty-label--hold"><?= esc(lang('QualityLogistics.inspection_reports.qty_hold_label')) ?></label>
            <div class="input-group input-group-sm">
              <input id="irQtyHold" type="number" step="1" min="0" value="0" class="form-control fw-semibold">
              <span class="input-group-text"><?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span>
            </div>
            <div class="text-muted mt-1 ux-fs-11-5px" ><?= esc(lang('QualityLogistics.inspection_reports.qty_hold_hint')) ?></div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="ir-qty-box ir-qty-box--rejected">
            <label for="irQtyRejected" class="ir-qty-label ir-qty-label--rejected"><?= esc(lang('QualityLogistics.inspection_reports.qty_rejected_label')) ?></label>
            <div class="input-group input-group-sm">
              <input id="irQtyRejected" type="number" step="1" min="0" value="0" class="form-control fw-semibold">
              <span class="input-group-text"><?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span>
            </div>
            <div class="text-muted mt-1 ux-fs-11-5px" ><?= esc(lang('QualityLogistics.inspection_reports.qty_rejected_hint')) ?></div>
          </div>
        </div>
      </div>

      <div id="irQtyBalanceBar" class="ir-balance-bar mb-3">
        <span id="irQtyBalanceText"><?= esc(lang('QualityLogistics.inspection_reports.balance_select_first')) ?></span>
      </div>

      <div id="irHoldNotesGroup" class="mb-3" hidden>
        <label for="irHoldNotes" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.inspection_reports.hold_notes_label')) ?> <span class="text-danger">*</span></label>
        <textarea id="irHoldNotes" rows="2" class="form-control" placeholder="<?= esc(lang('QualityLogistics.inspection_reports.hold_notes_placeholder'), 'attr') ?>"></textarea>
      </div>
    </div>

    <div class="jfn-card-footer d-flex justify-content-end gap-2 pt-3 border-top">
      <button type="button" id="btnResetIrCreate" class="btn-jfn-ghost"><?= esc(lang('QualityLogistics.inspection_reports.btn_reset_input')) ?></button>
      <button type="button" id="btnSubmitIrCreate" class="btn-jfn-primary" disabled><?= esc(lang('QualityLogistics.inspection_reports.btn_submit_create')) ?></button>
    </div>
  </section>

  <!-- ====================================================================== -->
  <!-- TAB 3: PENYELESAIAN HOLD                                               -->
  <!-- ====================================================================== -->
  <section data-ir-panel="hold" <?= $activeTab === 'hold' ? '' : 'hidden class="d-none"' ?>>
    <div id="irHoldEmptyState" class="text-center py-5" hidden>
      <div class="fw-semibold text-dark mb-1"><?= esc(lang('QualityLogistics.inspection_reports.hold_empty_title')) ?></div>
      <div class="text-muted small"><?= esc(lang('QualityLogistics.inspection_reports.hold_empty_desc')) ?></div>
    </div>

    <div id="irHoldFormContainer" class="row g-4">
      <!-- Left: Antrean IR Hold Pending -->
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.inspection_reports.hold_queue_badge')) ?></span>
          <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.inspection_reports.hold_queue_title')) ?></h2>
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
              <div class="fw-semibold text-dark mt-1" id="irHoldTargetProText">-</div>
              <div class="d-flex flex-wrap align-items-center gap-1 mt-1" id="irHoldTargetBatchExp"></div>
            </div>
            <div class="text-end">
              <div class="small text-muted"><?= esc(lang('QualityLogistics.inspection_reports.hold_initial_label')) ?> <strong id="irHoldQtyInitial">0 <?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></strong></div>
              <div class="small text-warning fw-semibold"><?= esc(lang('QualityLogistics.inspection_reports.hold_remaining_label')) ?> <span id="irHoldQtyRemaining">0 <?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span></div>
            </div>
          </div>
          <div class="small text-muted">
            <strong><?= esc(lang('QualityLogistics.inspection_reports.hold_reason_initial')) ?></strong> <span id="irHoldTargetReason">-</span>
          </div>
        </div>

        <!-- Verifikasi Ulang Parameter FINAL_IR -->
        <div class="mb-3">
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
              <span class="jfn-tag-neutral"><?= esc(lang('QualityLogistics.inspection_reports.hold_recheck_badge')) ?></span>
              <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.inspection_reports.hold_recheck_title')) ?></h3>
            </div>
            <span class="text-muted small"><?= esc(lang('QualityLogistics.inspection_reports.hold_recheck_hint')) ?></span>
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
                    <span class="jfn-chip-warning"><?= esc(lang('QualityLogistics.inspection_reports.badge_required')) ?></span>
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
                      <span class="text-muted small"><?= esc(lang('QualityLogistics.inspection_reports.auto_status_label')) ?></span>
                      <span class="jfn-chip-success" data-hold-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                    </div>
                    <div class="input-group input-group-sm">
                      <input type="number"
                             step="0.01"
                             min="0.01"
                             value="<?= esc($defaultNum) ?>"
                             class="form-control fw-semibold text-end"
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
          <?= esc(lang('QualityLogistics.inspection_reports.hold_fail_lock_alert')) ?>
        </div>

        <!-- Keputusan Kuantitas -->
        <div class="row g-3 mb-2">
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--accepted">
              <label for="irHoldQtyRelease" class="ir-qty-label ir-qty-label--accepted"><?= esc(lang('QualityLogistics.inspection_reports.hold_qty_release_label')) ?></label>
              <div class="input-group input-group-sm">
                <input id="irHoldQtyRelease" type="number" step="1" min="0" value="0" class="form-control fw-semibold">
                <span class="input-group-text"><?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="ir-qty-box ir-qty-box--rejected">
              <label for="irHoldQtyReject" class="ir-qty-label ir-qty-label--rejected"><?= esc(lang('QualityLogistics.inspection_reports.hold_qty_reject_label')) ?></label>
              <div class="input-group input-group-sm">
                <input id="irHoldQtyReject" type="number" step="1" min="0" value="0" class="form-control fw-semibold">
                <span class="input-group-text"><?= esc(lang('QualityLogistics.inspection_reports.unit_pack')) ?></span>
              </div>
            </div>
          </div>
        </div>

        <div id="irHoldPreviewRemaining" class="mb-3 small fw-semibold">-</div>

        <div class="mb-3">
          <label for="irHoldResolutionNotes" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.inspection_reports.hold_res_notes_label')) ?> <span class="text-danger">*</span></label>
          <textarea id="irHoldResolutionNotes" rows="2" class="form-control" placeholder="<?= esc(lang('QualityLogistics.inspection_reports.hold_res_notes_placeholder'), 'attr') ?>"></textarea>
        </div>

        <div class="mb-3">
          <div class="small fw-semibold text-muted mb-2"><?= esc(lang('QualityLogistics.inspection_reports.hold_timeline_title')) ?></div>
          <div id="irHoldPastTimeline" class="ir-timeline"></div>
        </div>

        <div class="d-flex justify-content-end gap-2 pt-3 border-top">
          <button type="button" id="btnResetIrHold" class="btn-jfn-ghost"><?= esc(lang('QualityLogistics.inspection_reports.btn_reset')) ?></button>
          <button type="button" id="btnSubmitIrHold" class="btn-jfn-primary"><?= esc(lang('QualityLogistics.inspection_reports.btn_submit_hold')) ?></button>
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
        <h5 class="modal-title fw-semibold" id="irDetailModalTitle"><?= esc(lang('QualityLogistics.inspection_reports.modal_detail_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body" id="irDetailModalBody"></div>
      <div class="modal-footer">
        <a id="irDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.inspection_reports.modal_print_btn')) ?></a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.inspection_reports.btn_close')) ?></button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi -->
<div class="modal fade jfn-modal" id="irConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold" id="irConfirmModalTitle"><?= esc(lang('QualityLogistics.inspection_reports.modal_confirm_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.inspection_reports.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body" id="irConfirmModalBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.inspection_reports.btn_cancel')) ?></button>
        <button type="button" class="btn-jfn-primary" id="btnIrConfirmProceed"><?= esc(lang('QualityLogistics.inspection_reports.btn_confirm_proceed')) ?></button>
      </div>
    </div>
  </div>
</div>

<?php
$irI18n = [
    'unitPack'            => lang('QualityLogistics.inspection_reports.unit_pack'),
    'passDefault'         => lang('QualityLogistics.inspection_reports.js_pass_default'),
    'stdPass'             => lang('QualityLogistics.inspection_reports.js_std_pass'),
    'stdFail'             => lang('QualityLogistics.inspection_reports.js_std_fail'),
    'pendingProEmpty'     => lang('QualityLogistics.inspection_reports.js_pending_pro_empty'),
    'btnInputIr'          => lang('QualityLogistics.inspection_reports.js_btn_input_ir'),
    'balanceSelectFirst'  => lang('QualityLogistics.inspection_reports.balance_select_first'),
    'balanceOk'           => lang('QualityLogistics.inspection_reports.js_balance_ok'),
    'balanceDiff'         => lang('QualityLogistics.inspection_reports.js_balance_diff'),
    'toastHoldNoteReq'    => lang('QualityLogistics.inspection_reports.js_toast_hold_note_req'),
    'confirmCreateTitle'  => lang('QualityLogistics.inspection_reports.js_confirm_create_title'),
    'confirmCreateIntro'  => lang('QualityLogistics.inspection_reports.js_confirm_create_intro'),
    'confirmQtyAccepted'  => lang('QualityLogistics.inspection_reports.js_confirm_qty_accepted'),
    'confirmQtyHold'      => lang('QualityLogistics.inspection_reports.js_confirm_qty_hold'),
    'confirmQtyRejected'  => lang('QualityLogistics.inspection_reports.js_confirm_qty_rejected'),
    'confirmInitStatus'   => lang('QualityLogistics.inspection_reports.js_confirm_init_status'),
    'confirmProNote'      => lang('QualityLogistics.inspection_reports.js_confirm_pro_note'),
    'saving'              => lang('QualityLogistics.inspection_reports.js_saving'),
    'toastCreated'        => lang('QualityLogistics.inspection_reports.js_toast_created'),
    'toastCreateFail'     => lang('QualityLogistics.inspection_reports.js_toast_create_fail'),
    'holdRemainingChip'   => lang('QualityLogistics.inspection_reports.js_hold_remaining_chip'),
    'holdWaitingNote'     => lang('QualityLogistics.inspection_reports.js_hold_waiting_note'),
    'holdTimelineEmpty'   => lang('QualityLogistics.inspection_reports.js_hold_timeline_empty'),
    'resRelease'          => lang('QualityLogistics.inspection_reports.js_res_release'),
    'resReject'           => lang('QualityLogistics.inspection_reports.js_res_reject'),
    'holdExceed'          => lang('QualityLogistics.inspection_reports.js_hold_exceed'),
    'holdWillClose'       => lang('QualityLogistics.inspection_reports.js_hold_will_close'),
    'holdWillStay'        => lang('QualityLogistics.inspection_reports.js_hold_will_stay'),
    'toastHoldResNoteReq' => lang('QualityLogistics.inspection_reports.js_toast_hold_res_note_req'),
    'confirmHoldTitle'    => lang('QualityLogistics.inspection_reports.js_confirm_hold_title'),
    'confirmHoldIntro'    => lang('QualityLogistics.inspection_reports.js_confirm_hold_intro'),
    'confirmAfterRem'     => lang('QualityLogistics.inspection_reports.js_confirm_after_rem'),
    'confirmNextStatus'   => lang('QualityLogistics.inspection_reports.js_confirm_next_status'),
    'toastHoldSaved'      => lang('QualityLogistics.inspection_reports.js_toast_hold_saved'),
    'toastHoldFail'       => lang('QualityLogistics.inspection_reports.js_toast_hold_fail'),
    'statusPosted'        => lang('QualityLogistics.inspection_reports.status_posted'),
    'statusHoldPending'   => lang('QualityLogistics.inspection_reports.status_hold_pending'),
    'statusClosed'        => lang('QualityLogistics.inspection_reports.status_closed'),
    'listCount'           => lang('QualityLogistics.inspection_reports.js_list_count'),
    'itemLabel'           => lang('QualityLogistics.inspection_reports.js_item_label'),
    'listEmpty'           => lang('QualityLogistics.inspection_reports.js_list_empty'),
    'btnHold'             => lang('QualityLogistics.inspection_reports.js_btn_hold'),
    'btnDetail'           => lang('QualityLogistics.inspection_reports.js_btn_detail'),
    'detailTitle'         => lang('QualityLogistics.inspection_reports.js_detail_title'),
    'detailPass'          => lang('QualityLogistics.inspection_reports.js_detail_pass'),
    'detailFail'          => lang('QualityLogistics.inspection_reports.js_detail_fail'),
    'detailParamsEmpty'   => lang('QualityLogistics.inspection_reports.js_detail_params_empty'),
    'detailResEmpty'      => lang('QualityLogistics.inspection_reports.js_detail_res_empty'),
    'detailProItem'       => lang('QualityLogistics.inspection_reports.js_detail_pro_item'),
    'detailInspTime'      => lang('QualityLogistics.inspection_reports.js_detail_insp_time'),
    'detailQtyInsp'       => lang('QualityLogistics.inspection_reports.js_detail_qty_insp'),
    'detailQtyAcc'        => lang('QualityLogistics.inspection_reports.js_detail_qty_acc'),
    'detailQtyHoldRem'    => lang('QualityLogistics.inspection_reports.js_detail_qty_hold_rem'),
    'detailQtyRej'        => lang('QualityLogistics.inspection_reports.js_detail_qty_rej'),
    'detailHoldNotes'     => lang('QualityLogistics.inspection_reports.js_detail_hold_notes'),
    'detailParamsHeading' => lang('QualityLogistics.inspection_reports.js_detail_params_heading'),
    'detailColParam'      => lang('QualityLogistics.inspection_reports.js_detail_col_param'),
    'detailColValue'      => lang('QualityLogistics.inspection_reports.js_detail_col_value'),
    'detailColStatus'     => lang('QualityLogistics.inspection_reports.js_detail_col_status'),
    'detailColNote'       => lang('QualityLogistics.inspection_reports.js_detail_col_note'),
    'detailResHeading'    => lang('QualityLogistics.inspection_reports.js_detail_res_heading'),
    'lblProdBatch'        => lang('QualityLogistics.inspection_reports.lbl_prod_batch'),
    'lblOfficialExpiry'   => lang('QualityLogistics.inspection_reports.lbl_official_expiry'),
    'expiryLockedBadge'   => lang('QualityLogistics.inspection_reports.expiry_locked_badge'),
    'expirySourceMeta'    => lang('QualityLogistics.inspection_reports.expiry_source_meta'),
    'detailBatchExp'      => lang('QualityLogistics.inspection_reports.js_detail_batch_exp'),
];
?>
<script>window.IR_I18N = <?= json_encode($irI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<script type="application/json" id="irBootData"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/qc-inspection-report.js') ?>"></script>
<?= $this->endSection() ?>