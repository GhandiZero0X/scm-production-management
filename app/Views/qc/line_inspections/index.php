<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>" rel="stylesheet">
<link href="<?= base_url('assets/css/qc-line-inspection.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <a href="<?= site_url('dashboard') ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span><?= esc(lang('Common.actions.back_dashboard')) ?></span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.line_inspections.index_title')) ?></h1>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('QualityLogistics.line_inspections.index_subtitle')) ?>
    </p>
  </div>

  <div class="jfn-page-actions">
    <a id="btn-export-excel" href="<?= site_url('qc/line-inspections/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i>
      <span><?= esc(lang('Common.actions.export_excel')) ?></span>
    </a>
    <a id="btn-export-pdf" href="<?= site_url('qc/line-inspections/export/pdf') ?>" target="_blank" rel="noopener"
      class="btn-jfn-danger-outline">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
        <polyline points="14 2 14 8 20 8" />
        <line x1="16" y1="13" x2="8" y2="13" />
        <line x1="16" y1="17" x2="8" y2="17" />
      </svg>
      <span><?= esc(lang('Common.actions.export_pdf')) ?></span>
    </a>
  </div>
</div>

<?php if (session()->getFlashdata('error')): ?>
  <div class="jfn-alert jfn-alert-danger">
    <span><?= esc((string) session()->getFlashdata('error')) ?></span>
  </div>
<?php endif; ?>

<?php if (!$canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong><?= esc(lang('QualityLogistics.line_inspections.readonly_banner_title')) ?></strong>
      <?= esc(lang('QualityLogistics.line_inspections.readonly_banner_index')) ?></span>
  </div>
<?php endif; ?>

<?php
$lulusHistoryCount = count(array_filter(
  $historyList,
  static fn(array $r): bool => ($r['result_status'] ?? '') === 'LULUS'
));
?>

<!-- KPI Summary Cards (selaras layouts/main.php) -->
<div class="row g-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.line_inspections.kpi_ready_title')) ?></div>
      <div class="jfn-kpi-value">
        <?= esc(lang('QualityLogistics.line_inspections.unit_wo', ['count' => (string) count($workOrders)])) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.line_inspections.kpi_ready_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.line_inspections.kpi_recheck_title')) ?></div>
      <div class="jfn-kpi-value">
        <?= esc(lang('QualityLogistics.line_inspections.unit_wo', ['count' => (string) count($recheckQueue)])) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.line_inspections.kpi_recheck_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.line_inspections.kpi_passed_title')) ?></div>
      <div class="jfn-kpi-value">
        <?= esc(lang('QualityLogistics.line_inspections.unit_qci', ['count' => (string) $lulusHistoryCount])) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.line_inspections.kpi_passed_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.line_inspections.kpi_total_title')) ?></div>
      <div class="jfn-kpi-value">
        <?= esc(lang('QualityLogistics.line_inspections.unit_docs', ['count' => (string) count($historyList)])) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.line_inspections.kpi_total_sub')) ?></div>
    </div>
  </div>
</div>

<!-- Primary Card (2 Tab: Antrean & Riwayat, selaras warehouse/do_dispatch/index.php) -->
<section class="jfn-card">
  <!-- Pill Navigation -->
  <div role="tablist" aria-label="<?= esc(lang('QualityLogistics.line_inspections.index_title'), 'attr') ?>"
    class="jfn-do-tabs">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button" role="tab" id="tab-list-wo"
        aria-selected="<?= $activeTab !== 'history-qci' ? 'true' : 'false' ?>" aria-controls="panel-list-wo"
        tabindex="<?= $activeTab !== 'history-qci' ? '0' : '-1' ?>"
        class="jfn-do-tab <?= $activeTab !== 'history-qci' ? 'is-active' : '' ?>" data-tab-target="list-wo">
        <span><?= esc(lang('QualityLogistics.line_inspections.tab_queue')) ?></span>
        <span class="jfn-do-tab-count"><?= count($workOrders) + count($recheckQueue) ?></span>
      </button>

      <button type="button" role="tab" id="tab-history-qci"
        aria-selected="<?= $activeTab === 'history-qci' ? 'true' : 'false' ?>" aria-controls="panel-history-qci"
        tabindex="<?= $activeTab === 'history-qci' ? '0' : '-1' ?>"
        class="jfn-do-tab <?= $activeTab === 'history-qci' ? 'is-active' : '' ?>" data-tab-target="history-qci">
        <span><?= esc(lang('QualityLogistics.line_inspections.tab_history')) ?></span>
        <span class="jfn-do-tab-count"><?= count($historyList) ?></span>
      </button>
    </div>
  </div>

  <!-- TAB PANEL 1: Daftar Work Order Lini -->
  <div role="tabpanel" id="panel-list-wo" aria-labelledby="tab-list-wo" <?= $activeTab === 'list-wo' ? '' : 'hidden' ?>
    class="<?= $activeTab === 'list-wo' ? 'd-flex' : 'd-none' ?> flex-column gap-3">
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('QualityLogistics.line_inspections.wo_list_title')) ?></h2>
        <p class="jfn-caption mb-0 mt-1">
          <?= esc(lang('QualityLogistics.line_inspections.wo_list_subtitle')) ?>
        </p>
      </div>

      <div class="qci-filter-bar">
        <div class="qci-filter-item">
          <select id="wo-filter-stage" class="form-select form-select-sm"
            aria-label="<?= esc(lang('QualityLogistics.line_inspections.filter_stage_aria'), 'attr') ?>">
            <option value=""><?= esc(lang('QualityLogistics.line_inspections.filter_all_stages')) ?></option>
            <option value="L1"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l1')) ?></option>
            <option value="L2"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l2')) ?></option>
            <option value="L3"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l3')) ?></option>
          </select>
        </div>

        <div class="qci-filter-item--search">
          <input id="wo-filter-search" type="search" maxlength="100" class="form-control form-control-sm"
            placeholder="<?= esc(lang('QualityLogistics.line_inspections.search_wo_ph'), 'attr') ?>"
            aria-label="<?= esc(lang('QualityLogistics.line_inspections.search_wo_aria'), 'attr') ?>">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_wo_full')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_pro_product')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_stage_line')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_target')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_wo_status')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_qc_status')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_seq')) ?></th>
            <th scope="col" class="text-end"><?= esc(lang('QualityLogistics.line_inspections.col_action')) ?></th>
          </tr>
        </thead>
        <tbody id="wo-list-table-body"></tbody>
      </table>
    </div>
    <div id="wo-list-pagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </div>

  <!-- SECTION 2 DI DALAM ANTREAN: Perlu Inspeksi Ulang -->
  <div role="tabpanel" id="panel-recheck-qci" aria-labelledby="tab-list-wo" <?= $activeTab !== 'history-qci' ? '' : 'hidden' ?>
    class="<?= $activeTab !== 'history-qci' ? 'd-flex' : 'd-none' ?> flex-column gap-3 mt-4 pt-3 border-top">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div>
        <h2 class="jfn-h3 mb-0"><?= esc(lang('QualityLogistics.line_inspections.recheck_title')) ?> <span
            id="recheck-counter" class="jfn-chip jfn-chip-red ms-1"><?= count($recheckQueue) ?></span></h2>
        <p class="jfn-caption mb-0 mt-1">
          <?= esc(lang('QualityLogistics.line_inspections.recheck_subtitle')) ?>
        </p>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_qci_last')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_wo_pro')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_stage_wo')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_seq')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_findings')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_status')) ?></th>
            <th scope="col" class="text-end"><?= esc(lang('QualityLogistics.line_inspections.col_action')) ?></th>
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
        <h2 class="jfn-h3"><?= esc(lang('QualityLogistics.line_inspections.history_title')) ?></h2>
        <p class="jfn-caption mb-0 mt-1">
          <?= esc(lang('QualityLogistics.line_inspections.history_subtitle')) ?>
        </p>
      </div>

      <!-- Filter Bar -->
      <div class="qci-filter-bar">
        <div class="qci-filter-item">
          <select id="filter-stage" class="form-select form-select-sm"
            aria-label="<?= esc(lang('QualityLogistics.line_inspections.filter_stage_hist_aria'), 'attr') ?>">
            <option value=""><?= esc(lang('QualityLogistics.line_inspections.filter_all_stages')) ?></option>
            <option value="L1"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l1')) ?></option>
            <option value="L2"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l2')) ?></option>
            <option value="L3"><?= esc(lang('QualityLogistics.line_inspections.filter_stage_l3')) ?></option>
          </select>
        </div>

        <div class="qci-filter-item">
          <select id="filter-status" class="form-select form-select-sm"
            aria-label="<?= esc(lang('QualityLogistics.line_inspections.filter_status_aria'), 'attr') ?>">
            <option value=""><?= esc(lang('QualityLogistics.line_inspections.filter_all_status')) ?></option>
            <option value="LULUS"><?= esc(lang('QualityLogistics.line_inspections.status_pass')) ?></option>
            <option value="TIDAK_LULUS"><?= esc(lang('QualityLogistics.line_inspections.status_fail')) ?></option>
          </select>
        </div>

        <div class="qci-filter-item--search">
          <input id="filter-search" type="search" maxlength="100" class="form-control form-control-sm"
            placeholder="<?= esc(lang('QualityLogistics.line_inspections.search_hist_ph'), 'attr') ?>"
            aria-label="<?= esc(lang('QualityLogistics.line_inspections.search_hist_aria'), 'attr') ?>">
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_qci_full')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_wo_full')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_pro_short')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_stage')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_inspector')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_time')) ?></th>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_status')) ?></th>
            <th scope="col" class="text-end"><?= esc(lang('QualityLogistics.line_inspections.col_action')) ?></th>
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
          <h3 id="modal-detail-title" class="jfn-h3 mb-0">
            <?= esc(lang('QualityLogistics.line_inspections.modal_detail_title')) ?></h3>
          <div id="detail-subtitle" class="jfn-caption">—</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"
          aria-label="<?= esc(lang('QualityLogistics.line_inspections.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body d-flex flex-column gap-3" id="detail-modal-body"></div>
      <div class="modal-footer">
        <a id="qciDetailPrintBtn" href="#" target="_blank" rel="noopener"
          class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.line_inspections.btn_print_result')) ?></a>
        <button type="button" class="btn-jfn-secondary"
          data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.line_inspections.btn_close')) ?></button>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  window.QCI_LIST_I18N = <?= json_encode([
    'stage_l1_full' => lang('QualityLogistics.line_inspections.stage_l1_full'),
    'stage_l1_short' => lang('QualityLogistics.line_inspections.filter_stage_l1'),
    'stage_l2_full' => lang('QualityLogistics.line_inspections.stage_l2_full'),
    'stage_l2_short' => lang('QualityLogistics.line_inspections.filter_stage_l2'),
    'stage_l3_full' => lang('QualityLogistics.line_inspections.stage_l3_full'),
    'stage_l3_short' => lang('QualityLogistics.line_inspections.filter_stage_l3'),
    'status_pass' => lang('QualityLogistics.line_inspections.status_pass'),
    'status_fail' => lang('QualityLogistics.line_inspections.status_fail'),
    'status_pending' => lang('QualityLogistics.line_inspections.status_pending'),
    'status_waiting_recheck' => lang('QualityLogistics.line_inspections.status_waiting_recheck'),
    'status_pass_short' => lang('QualityLogistics.line_inspections.status_pass_short'),
    'status_fail_short' => lang('QualityLogistics.line_inspections.status_fail_short'),
    'modal_batch' => lang('QualityLogistics.line_inspections.modal_detail_batch'),
    'modal_qc_used' => lang('QualityLogistics.line_inspections.modal_detail_qc_used'),
    'modal_no_qc_used' => lang('QualityLogistics.line_inspections.modal_detail_no_qc_used'),
    'sample_weight_title' => lang('QualityLogistics.line_inspections.sample_weight_title'),
    'sample_min_short' => lang('QualityLogistics.line_inspections.sample_weight_min_short'),
    'sample_avg_short' => lang('QualityLogistics.line_inspections.sample_weight_avg_short'),
    'empty_wo' => lang('QualityLogistics.line_inspections.empty_wo_filtered'),
    'empty_recheck' => lang('QualityLogistics.line_inspections.empty_recheck'),
    'empty_hist' => lang('QualityLogistics.line_inspections.empty_hist_filtered'),
    'empty_notes' => lang('QualityLogistics.line_inspections.empty_notes'),
    'btn_view' => lang('QualityLogistics.line_inspections.btn_view'),
    'btn_detail' => lang('QualityLogistics.line_inspections.btn_detail'),
    'btn_inspect_tpl' => lang('QualityLogistics.line_inspections.btn_inspect_seq', ['seq' => '__SEQ__']),
    'btn_reinspect_tpl' => lang('QualityLogistics.line_inspections.btn_reinspect_seq', ['seq' => '__SEQ__']),
    'btn_recheck_tpl' => lang('QualityLogistics.line_inspections.btn_recheck_seq', ['seq' => '__SEQ__']),
    'btn_reinspect_chk' => lang('QualityLogistics.line_inspections.btn_reinspect_check_seq', ['seq' => '__SEQ__']),
    'seq_tpl' => lang('QualityLogistics.line_inspections.seq_label', ['seq' => '__SEQ__']),
    'pagination_wo' => lang('QualityLogistics.line_inspections.pagination_wo'),
    'pagination_qci' => lang('QualityLogistics.line_inspections.pagination_qci'),
    'modal_title_tpl' => lang('QualityLogistics.line_inspections.modal_detail_title_no', ['qci' => '__QCI__']),
    'modal_sub_tpl' => lang('QualityLogistics.line_inspections.modal_detail_sub', ['wo' => '__WO__', 'level' => '__LEVEL__', 'pro' => '__PRO__', 'seq' => '__SEQ__']),
    'modal_insp_time' => lang('QualityLogistics.line_inspections.modal_detail_inspector_time'),
    'modal_col_param' => lang('QualityLogistics.line_inspections.modal_detail_col_param'),
    'modal_col_measured' => lang('QualityLogistics.line_inspections.modal_detail_col_measured'),
    'modal_col_status' => lang('QualityLogistics.line_inspections.col_status'),
    'modal_col_notes' => lang('QualityLogistics.line_inspections.modal_detail_col_notes'),
    'modal_findings' => lang('QualityLogistics.line_inspections.modal_detail_findings'),
  ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script type="application/json" id="qci-list-state">
<?= json_encode([
  'inspectBaseUrl' => site_url('qc/line-inspections/inspect'),
  'exportExcelBase' => site_url('qc/line-inspections/export/xlsx'),
  'exportCsvBase' => site_url('qc/line-inspections/export/xlsx'),
  'exportPdfBase' => site_url('qc/line-inspections/export/pdf'),
  'printBaseUrl' => site_url('qc/line-inspections/__ID__/print'),
  'canInspect' => $canInspect,
  'workOrders' => $workOrders,
  'recheckQueue' => $recheckQueue,
  'historyList' => $historyList,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection.js') ?>"></script>
<?= $this->endSection() ?>