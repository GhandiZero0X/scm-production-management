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
    <h1 class="jfn-h1 mb-1"><?= esc(lang('QualityLogistics.return_inspections.index_title')) ?></h1>
    <p class="jfn-caption mb-0">
      <?= esc(lang('QualityLogistics.return_inspections.subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('qc/return-inspections/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
    </a>
    <a href="<?= site_url('qc/return-inspections/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
    </a>
  </div>
</div>

<!-- Top 4 KPI Cards (selaras warehouse) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.return_inspections.kpi_total')) ?></div>
      <div class="jfn-kpi-value" id="kpiTotalReturns"><?= number_format((int) ($kpis['total_returns'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.return_inspections.kpi_total_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.return_inspections.kpi_stage1')) ?></div>
      <div class="jfn-kpi-value" id="kpiPendingStage1"><?= number_format((int) ($kpis['pending_stage1'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.return_inspections.kpi_stage1_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.return_inspections.kpi_stage2')) ?></div>
      <div class="jfn-kpi-value" id="kpiReadyStage2"><?= number_format((int) ($kpis['ready_stage2'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.return_inspections.kpi_stage2_cap')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.return_inspections.kpi_completed')) ?></div>
      <div class="jfn-kpi-value" id="kpiCompletedIrr"><?= number_format((int) ($kpis['completed_irr'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.return_inspections.kpi_completed_cap')) ?></div>
    </div>
  </div>
</div>

<!-- Main Card -->
<div class="jfn-card">
  <!-- PANEL 1: DAFTAR & STATUS IRR -->
  <section data-irr-panel="list" <?= $activeTab === 'list' ? '' : 'hidden class="d-none"' ?>>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn-jfn-primary btn-sm" data-irr-stage-filter="all"><?= esc(lang('QualityLogistics.return_inspections.filter_stage_all')) ?></button>
        <button type="button" class="btn-jfn-secondary btn-sm" data-irr-stage-filter="tahap1"><?= esc(lang('QualityLogistics.return_inspections.filter_stage_1')) ?></button>
        <button type="button" class="btn-jfn-secondary btn-sm" data-irr-stage-filter="tahap2"><?= esc(lang('QualityLogistics.return_inspections.filter_stage_2')) ?></button>
      </div>
      <span class="text-muted small" id="irrTableCount"><?= esc(lang('QualityLogistics.return_inspections.count_init')) ?></span>
    </div>

    <div class="irr-filter-bar mb-3">
      <div class="irr-filter-item--search">
        <input id="irrFilterSearch" type="search" maxlength="100" class="form-control form-control-sm" placeholder="<?= esc(lang('QualityLogistics.return_inspections.search_placeholder'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.return_inspections.search_aria'), 'attr') ?>">
      </div>
      <div class="irr-filter-item--select">
        <select id="irrFilterStatus" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.return_inspections.filter_status_aria'), 'attr') ?>">
          <option value=""><?= esc(lang('QualityLogistics.return_inspections.filter_all_status')) ?></option>
          <option value="Pending QC"><?= esc(lang('QualityLogistics.return_inspections.status_pending_qc')) ?></option>
          <option value="Verified Defect"><?= esc(lang('QualityLogistics.return_inspections.status_verified_defect')) ?></option>
          <option value="Approved"><?= esc(lang('QualityLogistics.return_inspections.status_approved')) ?></option>
          <option value="Replacement In Progress"><?= esc(lang('QualityLogistics.return_inspections.status_replacement')) ?></option>
          <option value="Completed"><?= esc(lang('QualityLogistics.return_inspections.status_completed')) ?></option>
          <option value="Cancelled"><?= esc(lang('QualityLogistics.return_inspections.status_cancelled')) ?></option>
        </select>
      </div>
      <div class="irr-filter-item--select">
        <select id="irrFilterDisposition" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.return_inspections.filter_disp_aria'), 'attr') ?>">
          <option value=""><?= esc(lang('QualityLogistics.return_inspections.filter_all_disp')) ?></option>
          <option value="DIJUAL_KEMBALI"><?= esc(lang('QualityLogistics.return_inspections.disp_resell_opt')) ?></option>
          <option value="TIDAK_LAYAK_JUAL"><?= esc(lang('QualityLogistics.return_inspections.disp_not_sellable_opt')) ?></option>
          <option value="NONE"><?= esc(lang('QualityLogistics.return_inspections.disp_none_opt')) ?></option>
        </select>
      </div>
      <div>
        <button type="button" id="btnResetIrrFilter" class="btn-jfn-secondary btn-sm"><?= esc(lang('QualityLogistics.return_inspections.btn_reset')) ?></button>
      </div>
    </div>

    <div class="table-responsive">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_ret_no')) ?></th>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_irr_no')) ?></th>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_customer')) ?></th>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_product')) ?></th>
            <th class="text-end"><?= esc(lang('QualityLogistics.return_inspections.col_qty')) ?></th>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_disposition')) ?></th>
            <th><?= esc(lang('QualityLogistics.return_inspections.col_status')) ?></th>
            <th class="text-end"><?= esc(lang('QualityLogistics.return_inspections.col_action')) ?></th>
          </tr>
        </thead>
        <tbody id="irrTableBody">
          <tr><td colspan="8" class="text-center text-muted py-4"><?= esc(lang('QualityLogistics.return_inspections.loading_rows')) ?></td></tr>
        </tbody>
      </table>
    </div>
    <div id="irrPagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </section>

  <!-- TAB 2: TAHAP 1 — VERIFIKASI IR HISTORIS -->
  <section data-irr-panel="stage1" <?= $activeTab === 'stage1' ? '' : 'hidden class="d-none"' ?>>
    <div class="jfn-alert-warning mb-4">
      <i class="bi bi-info-circle-fill me-2"></i>
      <?= esc(lang('QualityLogistics.return_inspections.s1_alert_html')) ?>
    </div>

    <div id="irrStage1Empty" class="text-center py-5" hidden>
      <div class="fw-semibold text-dark mb-1"><?= esc(lang('QualityLogistics.return_inspections.s1_empty_title')) ?></div>
      <div class="text-muted small mb-3"><?= esc(lang('QualityLogistics.return_inspections.s1_empty_desc')) ?></div>
      <button type="button" class="btn-jfn-secondary btn-sm" data-goto-list><?= esc(lang('QualityLogistics.return_inspections.back_to_list')) ?></button>
    </div>

    <div id="irrStage1FormContainer">
      <div class="jfn-card-header pb-2 mb-3 border-bottom">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">1</span>
          <span><?= esc(lang('QualityLogistics.return_inspections.s1_section_title')) ?></span>
        </h2>
        <button type="button" class="btn-jfn-secondary btn-sm" data-goto-list>
          &larr; <?= esc(lang('QualityLogistics.return_inspections.back_to_list')) ?>
        </button>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label for="t1ReturnDisplay" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s1_doc_label')) ?></label>
          <input id="t1ReturnDisplay" type="text" class="form-control fw-semibold" readonly>
        </div>
        <div class="col-md-3">
          <label for="t1IrNumber" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s1_old_ir_label')) ?></label>
          <input id="t1IrNumber" type="text" class="form-control font-monospace" readonly>
        </div>
        <div class="col-md-3">
          <label for="t1ReturnStatus" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s1_status_label')) ?></label>
          <input id="t1ReturnStatus" type="text" class="form-control fw-semibold" readonly>
        </div>
      </div>

      <div class="irr-evidence-box mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-neutral"><?= esc(lang('QualityLogistics.return_inspections.badge_detail')) ?></span>
            <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.return_inspections.s1_evidence_title')) ?></h3>
          </div>
          <span id="t1SkuBadge" class="jfn-chip-info">-</span>
        </div>

        <div id="t1ClaimNotesBox" class="text-muted small mb-3"></div>
        <div id="t1ParamsGrid" class="row g-3"></div>
      </div>

      <div class="mb-4">
        <label for="t1Notes" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s1_notes_label')) ?> <span class="text-danger">*</span></label>
        <textarea id="t1Notes" rows="2" maxlength="1000" class="form-control" placeholder="<?= esc(lang('QualityLogistics.return_inspections.s1_notes_placeholder'), 'attr') ?>"></textarea>
      </div>

      <div id="t1ReadOnlyNotice" class="jfn-alert-info mb-3" hidden>
        <?= esc(lang('QualityLogistics.return_inspections.s1_readonly_notice')) ?>
      </div>

      <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
        <button type="button" id="btnT1Reject" class="btn btn-danger fw-semibold">
          <i class="bi bi-x-circle"></i> <?= esc(lang('QualityLogistics.return_inspections.btn_s1_reject')) ?>
        </button>
        <button type="button" id="btnT1Approve" class="btn-jfn-primary">
          <i class="bi bi-check-circle"></i> <?= esc(lang('QualityLogistics.return_inspections.btn_s1_approve')) ?>
        </button>
      </div>
    </div>
  </section>

  <!-- TAB 3: TAHAP 2 — PEMERIKSAAN FISIK RETUR (IRR) -->
  <section data-irr-panel="stage2" <?= $activeTab === 'stage2' ? '' : 'hidden class="d-none"' ?>>
    <div id="irrStage2LockBanner" class="jfn-alert-danger mb-3" hidden></div>

    <div id="irrStage2Wrapper">
      <div class="jfn-card-header pb-2 mb-3 border-bottom">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">1</span>
          <span><?= esc(lang('QualityLogistics.return_inspections.s2_section_title')) ?></span>
        </h2>
        <button type="button" class="btn-jfn-secondary btn-sm" data-goto-list>
          &larr; <?= esc(lang('QualityLogistics.return_inspections.back_to_list')) ?>
        </button>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <label for="t2IrrNumber" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_irr_no_label')) ?></label>
          <input id="t2IrrNumber" type="text" class="form-control font-monospace fw-semibold" value="<?= esc(lang('QualityLogistics.return_inspections.s2_irr_no_auto'), 'attr') ?>" readonly>
        </div>
        <div class="col-md-4">
          <label for="t2ReturnDisplay" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_doc_label')) ?></label>
          <input id="t2ReturnDisplay" type="text" class="form-control fw-semibold" readonly>
        </div>
        <div class="col-md-3">
          <label for="t2RrNumber" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_rr_label')) ?></label>
          <input id="t2RrNumber" type="text" class="form-control font-monospace" readonly>
        </div>
        <div class="col-md-2">
          <label for="t2Inspector" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_inspector_label')) ?></label>
          <input id="t2Inspector" type="text" class="form-control" value="<?= esc((string) ($actor['full_name'] ?? 'QC Inspector'), 'attr') ?>" readonly>
        </div>
      </div>

      <div class="irr-evidence-box d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
          <div class="small text-muted fw-semibold "><?= esc(lang('QualityLogistics.return_inspections.s2_sku_heading')) ?></div>
          <div class="fw-semibold text-dark" id="t2SkuSummary">-</div>
        </div>
        <span id="t2RrStatusBadge" class="jfn-chip-warning"><?= esc(lang('QualityLogistics.return_inspections.s2_rr_waiting')) ?></span>
      </div>

      <!-- Parameter FINAL_IR Dinamis -->
      <div class="mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-neutral"><?= esc(lang('QualityLogistics.return_inspections.badge_detail')) ?></span>
            <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.return_inspections.s2_params_title')) ?></h3>
          </div>
          <span class="text-muted small"><?= esc(lang('QualityLogistics.return_inspections.s2_params_hint')) ?></span>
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
                  <span class="jfn-chip-warning"><?= esc(lang('QualityLogistics.return_inspections.badge_required')) ?></span>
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
                    <span class="text-muted small"><?= esc(lang('QualityLogistics.return_inspections.auto_status_label')) ?></span>
                    <span class="jfn-chip-success" data-irr-num-badge="<?= esc($code) ?>"><?= esc($passLabel) ?></span>
                  </div>
                  <div class="input-group input-group-sm">
                    <input type="number"
                           step="0.01"
                           min="0.01"
                           value="<?= esc($defaultNum) ?>"
                           class="form-control fw-semibold text-end"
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
          <label for="t2DefectClass" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_defect_class_label')) ?> <span class="text-danger">*</span></label>
          <select id="t2DefectClass" class="form-select">
            <option value="Kemasan Bocor & Kempis (Gas Hilang)"><?= esc(lang('QualityLogistics.return_inspections.defect_opt_leak')) ?></option>
            <option value="Kode Batch / Tanggal Kedaluwarsa Tidak Sesuai"><?= esc(lang('QualityLogistics.return_inspections.defect_opt_batch')) ?></option>
            <option value="Terdeteksi Kontaminan Logam (Metal Detector)"><?= esc(lang('QualityLogistics.return_inspections.defect_opt_metal')) ?></option>
            <option value="Label Kemasan Rusak / Tidak Terbaca"><?= esc(lang('QualityLogistics.return_inspections.defect_opt_label')) ?></option>
            <option value="Salah Kirim SKU / Kondisi Utuh"><?= esc(lang('QualityLogistics.return_inspections.defect_opt_wrong_sku')) ?></option>
          </select>
        </div>
        <div class="col-md-7">
          <label for="t2PhysNotes" class="form-label jfn-label"><?= esc(lang('QualityLogistics.return_inspections.s2_phys_notes_label')) ?> <span class="text-danger">*</span></label>
          <input id="t2PhysNotes" type="text" maxlength="1000" class="form-control" placeholder="<?= esc(lang('QualityLogistics.return_inspections.s2_phys_notes_placeholder'), 'attr') ?>">
        </div>
      </div>

      <!-- Dasar Disposisi Stok Retur (API-14) -->
      <div class="irr-evidence-box mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_badge')) ?></span>
            <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_title')) ?></h3>
          </div>
          <span class="jfn-chip-warning"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_ref_chip')) ?></span>
        </div>

        <div class="row g-3">
          <div class="col-md-4">
            <label for="t2BatchNumber" class="form-label jfn-label"><?= esc(lang('QualityLogistics.return_inspections.s2_batch_label')) ?></label>
            <input id="t2BatchNumber" type="text" class="form-control font-monospace" readonly>
          </div>
          <div class="col-md-5">
            <label for="t2DispositionAction" class="form-label jfn-label"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_action_label')) ?></label>
            <select id="t2DispositionAction" class="form-select">
              <option value="DIJUAL_KEMBALI"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_opt_resell')) ?></option>
              <option value="NONE"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_opt_none')) ?></option>
            </select>
          </div>
          <div class="col-md-3">
            <label for="t2QtyDisposed" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_qty_disposed_label')) ?></label>
            <div class="input-group">
              <input id="t2QtyDisposed" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" class="form-control font-monospace text-end fw-semibold">
              <span class="input-group-text" id="t2QtyUnit">PCS</span>
            </div>
          </div>
          <div class="col-12" id="t2DispositionNotesGroup">
            <label for="t2DispositionNotes" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.return_inspections.s2_disp_notes_label')) ?></label>
            <input id="t2DispositionNotes" type="text" maxlength="255" class="form-control" placeholder="<?= esc(lang('QualityLogistics.return_inspections.s2_disp_notes_placeholder'), 'attr') ?>">
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap justify-content-end gap-2 pt-3 border-top">
        <button type="button" class="btn-jfn-secondary" data-goto-list><?= esc(lang('QualityLogistics.return_inspections.back_to_list')) ?></button>
        <button type="button" id="btnSubmitIrr" class="btn-jfn-primary">
          <i class="bi bi-save"></i> <?= esc(lang('QualityLogistics.return_inspections.btn_submit_irr')) ?>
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
        <h5 class="modal-title fw-semibold" id="irrDetailModalTitle"><?= esc(lang('QualityLogistics.return_inspections.modal_detail_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.return_inspections.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body" id="irrDetailModalBody"></div>
      <div class="modal-footer">
        <a id="irrDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.return_inspections.modal_print_btn')) ?></a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.return_inspections.btn_close')) ?></button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi -->
<div class="modal fade jfn-modal" id="irrConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold" id="irrConfirmTitle"><?= esc(lang('QualityLogistics.return_inspections.modal_confirm_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.return_inspections.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body" id="irrConfirmBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.return_inspections.btn_cancel')) ?></button>
        <button type="button" class="btn-jfn-primary" id="btnIrrConfirmProceed"><?= esc(lang('QualityLogistics.return_inspections.btn_confirm_proceed')) ?></button>
      </div>
    </div>
  </div>
</div>
<?php
$irrI18n = [
    'passDefault'          => lang('QualityLogistics.return_inspections.js_pass_default'),
    'stdPass'              => lang('QualityLogistics.return_inspections.js_std_pass'),
    'stdFail'              => lang('QualityLogistics.return_inspections.js_std_fail'),
    'statusPendingQcShort' => lang('QualityLogistics.return_inspections.status_pending_qc_short'),
    'statusVerifiedDefect' => lang('QualityLogistics.return_inspections.status_verified_defect'),
    'statusApproved'       => lang('QualityLogistics.return_inspections.status_approved'),
    'statusReplacement'    => lang('QualityLogistics.return_inspections.status_replacement'),
    'statusCompleted'      => lang('QualityLogistics.return_inspections.status_completed'),
    'statusCancelled'      => lang('QualityLogistics.return_inspections.status_cancelled'),
    'countFormat'          => lang('QualityLogistics.return_inspections.js_count_format'),
    'listEmpty'            => lang('QualityLogistics.return_inspections.js_list_empty'),
    'chipReadyInput'       => lang('QualityLogistics.return_inspections.js_chip_ready_input'),
    'chipSellable'         => lang('QualityLogistics.return_inspections.js_chip_sellable'),
    'chipNotSellable'      => lang('QualityLogistics.return_inspections.js_chip_not_sellable'),
    'btnVerify'            => lang('QualityLogistics.return_inspections.js_btn_verify'),
    'btnInputIrr'          => lang('QualityLogistics.return_inspections.js_btn_input_irr'),
    'btnDetail'            => lang('QualityLogistics.return_inspections.js_btn_detail'),
    'btnView'              => lang('QualityLogistics.return_inspections.js_btn_view'),
    'pageInfo'             => lang('QualityLogistics.return_inspections.js_page_info'),
    'noIrRef'              => lang('QualityLogistics.return_inspections.js_no_ir_ref'),
    'claimPrefix'          => lang('QualityLogistics.return_inspections.js_claim_prefix'),
    'originDo'             => lang('QualityLogistics.return_inspections.js_origin_do'),
    'noHistParams'         => lang('QualityLogistics.return_inspections.js_no_hist_params'),
    'paramFallback'        => lang('QualityLogistics.return_inspections.js_param_fallback'),
    'toastS1NoteReq'       => lang('QualityLogistics.return_inspections.js_toast_s1_note_req'),
    's1ApproveLabel'       => lang('QualityLogistics.return_inspections.js_s1_approve_label'),
    's1RejectLabel'        => lang('QualityLogistics.return_inspections.js_s1_reject_label'),
    's1ConfirmTitle'       => lang('QualityLogistics.return_inspections.js_s1_confirm_title'),
    's1ConfirmIntro'       => lang('QualityLogistics.return_inspections.js_s1_confirm_intro'),
    'notePrefix'           => lang('QualityLogistics.return_inspections.js_note_prefix'),
    's1Saved'              => lang('QualityLogistics.return_inspections.js_s1_saved'),
    's1Failed'             => lang('QualityLogistics.return_inspections.js_s1_failed'),
    's2EmptyLock'          => lang('QualityLogistics.return_inspections.js_s2_empty_lock'),
    'irrNoAuto'            => lang('QualityLogistics.return_inspections.s2_irr_no_auto'),
    'noRr'                 => lang('QualityLogistics.return_inspections.js_no_rr'),
    'rrChipIssued'         => lang('QualityLogistics.return_inspections.js_rr_chip_issued'),
    'rrChipReceived'       => lang('QualityLogistics.return_inspections.js_rr_chip_received'),
    'rrChipWaiting'        => lang('QualityLogistics.return_inspections.js_rr_chip_waiting'),
    's2LockNoS1'           => lang('QualityLogistics.return_inspections.js_s2_lock_no_s1'),
    's2LockCancelled'      => lang('QualityLogistics.return_inspections.js_s2_lock_cancelled'),
    's2LockIssued'         => lang('QualityLogistics.return_inspections.js_s2_lock_issued'),
    's2LockNoRr'           => lang('QualityLogistics.return_inspections.js_s2_lock_no_rr'),
    'toastS2Req'           => lang('QualityLogistics.return_inspections.js_toast_s2_req'),
    'dispResellSummary'    => lang('QualityLogistics.return_inspections.js_disp_resell_summary'),
    'dispNoneSummary'      => lang('QualityLogistics.return_inspections.js_disp_none_summary'),
    's2ConfirmTitle'       => lang('QualityLogistics.return_inspections.js_s2_confirm_title'),
    's2ConfirmIntro'       => lang('QualityLogistics.return_inspections.js_s2_confirm_intro'),
    's2ConfirmClass'       => lang('QualityLogistics.return_inspections.js_s2_confirm_class'),
    's2ConfirmDisp'        => lang('QualityLogistics.return_inspections.js_s2_confirm_disp'),
    's2Saved'              => lang('QualityLogistics.return_inspections.js_s2_saved'),
    's2Failed'             => lang('QualityLogistics.return_inspections.js_s2_failed'),
    'detailTitle'          => lang('QualityLogistics.return_inspections.js_detail_title'),
    'detailReturnDoc'      => lang('QualityLogistics.return_inspections.js_detail_return_doc'),
    'detailRrStatus'       => lang('QualityLogistics.return_inspections.js_detail_rr_status'),
    'detailDefectClass'    => lang('QualityLogistics.return_inspections.js_detail_defect_class'),
    'detailPhysNotes'      => lang('QualityLogistics.return_inspections.js_detail_phys_notes'),
    'detailInspector'      => lang('QualityLogistics.return_inspections.js_detail_inspector'),
    'detailDisposition'    => lang('QualityLogistics.return_inspections.js_detail_disposition'),
    'detailBatch'          => lang('QualityLogistics.return_inspections.js_detail_batch'),
    'detailQty'            => lang('QualityLogistics.return_inspections.js_detail_qty'),
];
?>
<script>window.IRR_I18N = <?= json_encode($irrI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= base_url('assets/js/qc-return-inspection.js?v=' . time()) ?>"></script>
<?php $this->endSection(); ?>
