<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/qc-line-inspection.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <a href="<?= site_url('qc/line-inspections') ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span><?= esc(lang('Common.actions.back')) ?></span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.line_inspections.inspect_title')) ?></h1>
      <span class="jfn-doc-pill jfn-doc-wo"><?= esc($selectedWo['wo_number']) ?></span>
      <span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWo['pro_number']) ?></span>
      <?php if (! empty($selectedWo['batch_number'])): ?><span class="jfn-doc-pill jfn-doc-code">Batch <?= esc($selectedWo['batch_number']) ?></span><?php endif; ?>
      <?php $isRecheck = (int) ($selectedWo['next_seq'] ?? 1) > 1; ?>
      <span class="jfn-chip <?= $isRecheck ? 'jfn-chip-red' : 'jfn-chip-amber' ?>">
        <?= esc($isRecheck ? lang('QualityLogistics.line_inspections.status_rework_recheck') : lang('QualityLogistics.line_inspections.status_waiting_qc')) ?>
      </span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('QualityLogistics.line_inspections.inspect_subtitle', ['stage' => $selectedWo['wo_type'] . ' - ' . $selectedWo['level_name']])) ?>
    </p>
  </div>
</div>

<?php
$inspectionReady = ! empty($selectedWo['inspection_ready']);
$formLocked = ! $canInspect || ! $inspectionReady;
$finishedQty = (float) ($selectedWo['qty_output'] ?? 0);
?>
<?php if (! $inspectionReady): ?>
  <div class="jfn-alert jfn-alert-warning">
    <span><strong><?= esc(lang('QualityLogistics.line_inspections.not_ready_title')) ?></strong> <?= esc(lang('QualityLogistics.line_inspections.not_ready_desc')) ?></span>
  </div>
<?php endif; ?>
<?php if (! $canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong><?= esc(lang('QualityLogistics.line_inspections.readonly_banner_title')) ?></strong> <?= esc(lang('QualityLogistics.line_inspections.readonly_banner_inspect')) ?></span>
  </div>
<?php endif; ?>

<?php if ($isRecheck): ?>
  <div class="jfn-alert jfn-alert-warning">
    <span>
      <strong><?= esc(lang('QualityLogistics.line_inspections.recheck_banner_title', ['seq' => (string) (int) $selectedWo['next_seq'], 'status' => (string) $selectedWo['status']])) ?></strong>
      <?= esc(lang('QualityLogistics.line_inspections.recheck_banner_desc')) ?>
    </span>
  </div>
<?php endif; ?>

<!-- Info Card: DATA UTAMA (selaras pola warehouse form bernomor) -->
<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">1</span>
      <span><?= esc(lang('QualityLogistics.line_inspections.sec1_title')) ?></span>
    </h2>
    <span class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.sec1_lock_note')) ?></span>
  </div>

  <!-- Metadata Grid (Read-Only sesuai baris yang diklik) -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-md-3">
      <label for="input-wo-number" class="form-label jfn-label"><?= esc(lang('QualityLogistics.line_inspections.label_wo_number')) ?></label>
      <input
        id="input-wo-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($selectedWo['wo_number']) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-pro-number" class="form-label jfn-label"><?= esc(lang('QualityLogistics.line_inspections.label_pro_number')) ?></label>
      <input
        id="input-pro-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($selectedWo['pro_number']) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-seq-time" class="form-label jfn-label"><?= esc(lang('QualityLogistics.line_inspections.label_seq_time')) ?></label>
      <input
        id="input-seq-time"
        type="text"
        readonly
        class="form-control jfn-mono"
        value="<?= esc(lang('QualityLogistics.line_inspections.seq_label', ['seq' => (string) $selectedWo['next_seq']]) . ' • ' . $currentTimeFmt) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-qci-number" class="form-label jfn-label"><?= esc(lang('QualityLogistics.line_inspections.label_qci_number')) ?></label>
      <input
        id="input-qci-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($nextQciNumber) ?>"
      >
    </div>

    <div class="col-12">
      <div class="jfn-caption">
        <?= esc(lang('QualityLogistics.line_inspections.sec1_meta_line', ['level' => (string) $selectedWo['level_name'], 'product' => (string) $selectedWo['fg_name']])) ?>
      </div>
    </div>
  </div>

  <!-- Stage Indicator -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php
      $stages = [
          'L1' => lang('QualityLogistics.line_inspections.stage_l1_full'),
          'L2' => lang('QualityLogistics.line_inspections.stage_l2_full'),
          'L3' => lang('QualityLogistics.line_inspections.stage_l3_full'),
      ];
      foreach ($stages as $code => $label):
          $isCurrent = ($selectedWo['wo_type'] === $code);
      ?>
        <span class="jfn-stage-pill <?= $isCurrent ? 'is-active' : '' ?>" style="cursor: default;">
          <?= esc($label) ?>
        </span>
      <?php endforeach; ?>
    </div>
    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('QualityLogistics.line_inspections.production_output_chip', [
        'qty'  => rtrim(rtrim(number_format($finishedQty, 2, ',', '.'), '0'), ','),
        'unit' => in_array($selectedWo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs',
    ])) ?></span>
  </div>
</section>

<!-- Primary Card: RINCIAN Parameter & Evaluasi -->
<section class="jfn-card d-flex flex-column gap-3">
  <div class="jfn-card-header mb-0">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">2</span>
      <span><?= esc(lang('QualityLogistics.line_inspections.sec2_title')) ?></span>
    </h2>
    <span class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.sec2_note')) ?></span>
  </div>

  <!-- DETAILS: Parameter Pemeriksaan Mutu -->
  <div id="parameter-cards-grid" class="row g-3"></div>

  <?php $qcConsumables = $qcConsumables ?? []; ?>
  <?php if ($qcConsumables !== []): ?>
  <?php
  $hasExhaustedQc = false;
  foreach ($qcConsumables as $qcCheck) {
      if ((float) ($qcCheck['qty_allocation_remaining'] ?? 0) <= 0) {
          $hasExhaustedQc = true;
          break;
      }
  }
  ?>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
      <h3 class="jfn-h3 mb-0"><?= esc(lang('QualityLogistics.line_inspections.qc_consumables_title')) ?></h3>
      <span class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.qc_consumables_note')) ?></span>
    </div>
    <?php if ($hasExhaustedQc): ?>
      <div class="jfn-alert jfn-alert-warning mb-2">
        <span><?= esc(lang('QualityLogistics.line_inspections.qc_exhausted_note')) ?></span>
      </div>
    <?php endif; ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('QualityLogistics.line_inspections.col_item')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_standard')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_reserve')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_used_already')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_remaining')) ?></th>
            <th scope="col" class="jfn-num"><?= esc(lang('QualityLogistics.line_inspections.col_qty_used')) ?></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($qcConsumables as $qcItem): ?>
          <?php
          $fmtQcQty = static fn (mixed $v): string => rtrim(rtrim(number_format((float) ($v ?? 0), 4, ',', '.'), '0'), ',');
          $fmtQcInput = static function (mixed $v): string {
              $raw = trim((string) ($v ?? '0'));
              return str_contains($raw, '.') ? rtrim(rtrim($raw, '0'), '.') : $raw;
          };
          $qcUnit = strtoupper(trim((string) $qcItem['unit_code']));
          $qcIsInt = in_array($qcUnit, ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true);
          ?>
          <tr>
            <td><strong><?= esc($qcItem['item_code']) ?></strong> - <?= esc($qcItem['item_name']) ?> (<?= esc($qcItem['unit_code']) ?>)<div class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.basis_label', ['basis' => (string) $qcItem['usage_basis_label']])) ?></div></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtQcQty($qcItem['qty_standard'])) ?></td>
            <td class="jfn-num"><?= esc($fmtQcQty($qcItem['qty_reserve'])) ?><div class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.reserve_remaining', ['qty' => $fmtQcQty($qcItem['qty_reserve_remaining'])])) ?></div></td>
            <td class="jfn-num"><?= esc($fmtQcQty($qcItem['qty_consumed'])) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtQcQty($qcItem['qty_allocation_remaining'])) ?></td>
            <td>
              <input class="form-control form-control-sm text-end" type="number" name="qc_consumables[<?= (int) $qcItem['snapshot_id'] ?>]" data-qc-consumable-input data-snapshot-id="<?= (int) $qcItem['snapshot_id'] ?>" data-item-id="<?= (int) $qcItem['item_id'] ?>" data-item-label="<?= esc($qcItem['item_code'] . ' - ' . $qcItem['item_name'], 'attr') ?>" data-unit="<?= esc($qcItem['unit_code'], 'attr') ?>" data-max-remaining="<?= esc((string) $qcItem['qty_allocation_remaining'], 'attr') ?>" data-default-value="<?= esc($fmtQcInput($qcItem['qty_used_default']), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.line_inspections.col_qty_used') . ' ' . $qcItem['item_name'], 'attr') ?>" min="0" max="<?= esc($fmtQcInput($qcItem['qty_allocation_remaining']), 'attr') ?>" step="<?= $qcIsInt ? '1' : '0.0001' ?>" <?= $qcIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> value="<?= esc($fmtQcInput($qcItem['qty_used_default']), 'attr') ?>" required <?= $formLocked ? 'disabled aria-disabled="true"' : '' ?>>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- Evaluation & Findings Section -->
  <div class="qci-eval-box">
    <div id="fail-alert-banner" class="jfn-alert jfn-alert-danger" hidden>
      <div class="d-flex align-items-start gap-2">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1" aria-hidden="true">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
          <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
        <div>
          <div class="fw-semibold"><?= esc(lang('QualityLogistics.line_inspections.fail_banner_title')) ?></div>
          <div class="small"><?= esc(lang('QualityLogistics.line_inspections.fail_banner_desc')) ?></div>
        </div>
      </div>
    </div>

    <?php if (($selectedWo['wo_type'] ?? '') === 'L3'): ?>
    <fieldset <?= $formLocked ? 'disabled' : '' ?>>
    <div class="row g-3 mb-2">
      <div class="col-6 col-md-3">
        <label class="form-label jfn-label" for="input-sample-min"><?= esc(lang('QualityLogistics.line_inspections.label_sample_min')) ?> <span class="text-danger fw-bold">*</span></label>
        <input id="input-sample-min" type="number" min="0.1" step="0.1" required class="form-control" data-net-weight="<?= esc((string) ((float) ($selectedWo['net_weight_grams'] ?? 100) > 0 ? (float) ($selectedWo['net_weight_grams'] ?? 100) : 100), 'attr') ?>" placeholder="<?= esc(lang('QualityLogistics.line_inspections.ph_sample_min', ['weight' => number_format((float) ($selectedWo['net_weight_grams'] ?? 100), 0, ',', '.')]), 'attr') ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label jfn-label" for="input-sample-avg"><?= esc(lang('QualityLogistics.line_inspections.label_sample_avg')) ?> <span class="text-danger fw-bold">*</span></label>
        <input id="input-sample-avg" type="number" min="0.1" step="0.1" required class="form-control">
      </div>
    </div>
    <div id="sample-weight-hint" class="jfn-caption mb-3"><?= esc(lang('QualityLogistics.line_inspections.sample_weight_req_hint')) ?></div>
    </fieldset>
    <?php endif; ?>
    <div>
      <label for="input-qc-notes" class="form-label jfn-label">
        <?= esc(lang('QualityLogistics.line_inspections.label_qc_notes')) ?> <span id="notes-required-star" class="text-danger fw-bold" hidden>*</span>
      </label>
      <textarea id="input-qc-notes" rows="2" class="form-control" placeholder="<?= esc(lang('QualityLogistics.line_inspections.ph_qc_notes'), 'attr') ?>"></textarea>
      <div id="notes-validation-hint" class="invalid-feedback d-none" hidden>
        <?= esc(lang('QualityLogistics.line_inspections.notes_required_hint')) ?>
      </div>
    </div>

    <div class="border-top pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span id="evaluation-summary-text" class="fw-semibold"><?= esc(lang('QualityLogistics.line_inspections.eval_summary', ['pass' => '0', 'total' => '0'])) ?></span>
      <span id="evaluation-status-chip" class="jfn-chip jfn-chip-gray"><?= esc(lang('QualityLogistics.line_inspections.eval_status_auto', ['status' => '-'])) ?></span>
    </div>
  </div>

  <!-- Form Footer -->
  <div class="jfn-card-footer jfn-card-footer--between">
    <a href="<?= site_url('qc/line-inspections' . ($isRecheck ? '?tab=recheck-qci' : '')) ?>" class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.line_inspections.btn_cancel_back')) ?></a>
    <div class="d-flex align-items-center gap-2">
      <button type="button" id="btn-reset-form" class="btn-jfn-ghost"><?= esc(lang('QualityLogistics.line_inspections.btn_reset_input')) ?></button>
      <button type="button" id="btn-post-qci" class="btn-jfn-primary" <?= $formLocked ? 'disabled aria-disabled="true"' : '' ?>>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="22" y1="2" x2="11" y2="13"/>
          <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
        <span><?= esc(lang('QualityLogistics.line_inspections.btn_save_post')) ?></span>
      </button>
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
            <h3 id="modal-confirm-title" class="jfn-h3 mb-0"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_title')) ?></h3>
            <div class="jfn-caption"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_sub')) ?></div>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.line_inspections.btn_close'), 'attr') ?>"></button>
      </div>

      <div class="modal-body d-flex flex-column gap-3">
        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_doc')) ?></div>
          <div id="confirm-doc-info" class="jfn-mono fw-semibold">-</div>
          <div id="confirm-seq-info" class="jfn-caption mt-1">-</div>
        </div>

        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase mb-2"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_params')) ?></div>
          <div id="confirm-params-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block" id="confirm-sample-block" hidden>
          <div class="jfn-kv-label text-uppercase mb-1"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_sample_weight')) ?></div>
          <div id="confirm-sample-text" class="jfn-mono small fw-semibold">-</div>
        </div>

        <div class="qci-confirm-block" id="confirm-qc-block" hidden>
          <div class="jfn-kv-label text-uppercase mb-2"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_qc_used')) ?></div>
          <div id="confirm-qc-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <span class="jfn-kv-label text-uppercase mb-0"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_auto_status')) ?></span>
            <span id="confirm-status-chip" class="jfn-chip jfn-chip-red"><?= esc(lang('QualityLogistics.line_inspections.status_fail')) ?></span>
          </div>
          <div id="confirm-notes-text" class="jfn-caption mt-2 pt-2 border-top"><?= esc(lang('QualityLogistics.line_inspections.modal_confirm_notes', ['notes' => '-'])) ?></div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.line_inspections.btn_review_again')) ?></button>
        <button type="button" id="btn-confirm-submit" class="btn-jfn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12"/>
          </svg>
          <span><?= esc(lang('QualityLogistics.line_inspections.btn_confirm_post')) ?></span>
        </button>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.QCI_FORM_I18N = <?= json_encode([
    'stage_l1_full'       => lang('QualityLogistics.line_inspections.stage_l1_full'),
    'stage_l2_full'       => lang('QualityLogistics.line_inspections.stage_l2_full'),
    'stage_l3_full'       => lang('QualityLogistics.line_inspections.stage_l3_full'),
    'unfilled'            => lang('QualityLogistics.line_inspections.status_unfilled'),
    'invalid'             => lang('QualityLogistics.line_inspections.status_invalid'),
    'empty_params'        => lang('QualityLogistics.line_inspections.empty_params_stage'),
    'badge_mandatory'     => lang('QualityLogistics.line_inspections.badge_mandatory'),
    'badge_optional'      => lang('QualityLogistics.line_inspections.badge_optional'),
    'ph_param_note'       => lang('QualityLogistics.line_inspections.ph_param_note'),
    'eval_summary_tpl'    => lang('QualityLogistics.line_inspections.eval_summary', ['pass' => '__PASS__', 'total' => '__TOTAL__']),
    'eval_status_tpl'     => lang('QualityLogistics.line_inspections.eval_status_auto', ['status' => '__STATUS__']),
    'status_pass'         => lang('QualityLogistics.line_inspections.status_pass'),
    'status_fail'         => lang('QualityLogistics.line_inspections.status_fail'),
    'status_pass_short'   => lang('QualityLogistics.line_inspections.status_pass_short'),
    'status_fail_short'   => lang('QualityLogistics.line_inspections.status_fail_short'),
    'confirm_seq_tpl'     => lang('QualityLogistics.line_inspections.modal_confirm_seq', ['seq' => '__SEQ__', 'stage' => '__STAGE__']),
    'confirm_notes_tpl'   => lang('QualityLogistics.line_inspections.modal_confirm_notes', ['notes' => '__NOTES__']),
    'empty_notes'         => lang('QualityLogistics.line_inspections.empty_notes'),
    'toast_notes_req'     => lang('QualityLogistics.line_inspections.toast_notes_required'),
    'toast_qc_range_tpl'  => lang('QualityLogistics.line_inspections.toast_qc_qty_range', ['label' => '__LABEL__', 'max' => '__MAX__', 'unit' => '__UNIT__', 'intSuffix' => '__INT__']),
    'toast_qc_int_suffix' => lang('QualityLogistics.line_inspections.toast_qc_qty_int_suffix'),
    'toast_posted'        => lang('QualityLogistics.line_inspections.toast_posted_fallback'),
    'toast_rework_sent'   => lang('QualityLogistics.line_inspections.toast_rework_sent'),
    'sample_min_short'    => lang('QualityLogistics.line_inspections.sample_weight_min_short'),
    'sample_avg_short'    => lang('QualityLogistics.line_inspections.sample_weight_avg_short'),
    'sample_req_hint'     => lang('QualityLogistics.line_inspections.sample_weight_req_hint'),
    'sample_below_tpl'    => lang('QualityLogistics.line_inspections.sample_weight_below_std', ['min' => '__MIN__', 'std' => '__STD__']),
    'posting'             => lang('QualityLogistics.line_inspections.btn_posting'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script type="application/json" id="qci-inspect-state">
<?= json_encode([
    'apiPostUrl'       => site_url('qc/line-inspections'),
    'recheckReturnUrl' => site_url('qc/line-inspections?tab=recheck-qci'),
    'historyReturnUrl' => site_url('qc/line-inspections?tab=history-qci'),
    'canInspect'       => $canInspect,
    'selectedWo'       => $selectedWo,
    'qcConsumables'    => $qcConsumables ?? [],
    'params'           => $stageParams,
    'nextQciNumber'    => $nextQciNumber,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection-form.js') ?>"></script>
<?= $this->endSection() ?>
