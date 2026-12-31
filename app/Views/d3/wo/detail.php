<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">

<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$wo            = $detail['wo'];
$siblings      = $detail['siblings'] ?? [];
$rmItems       = $detail['rm_items'] ?? [];
$qcItems       = $detail['qc_items'] ?? [];
$jasaItems     = $detail['jasa_items'] ?? [];
$spbbDocs      = $detail['spbb_documents'] ?? [];
$whProdBatches = $detail['wh_prod_batches'] ?? [];
$qcInspections = $detail['qc_inspections'] ?? [];
$canRelease    = ! empty($detail['can_release']);
$canExecuteSequence = array_key_exists('can_execute_sequence', $detail) ? ! empty($detail['can_execute_sequence']) : true;
$hasUnpostedSpbbAwal = ! empty($detail['has_unposted_spbb_awal']);
$canProductionManage = ! empty($canManage);
$canQcInspect  = ! empty($canQcInspect);
$canExecute    = $canProductionManage && in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true) && $canExecuteSequence && (! $hasUnpostedSpbbAwal || $wo['status'] === 'Rework');
$canDoRelease  = $canProductionManage && in_array($wo['status'], ['Draft', 'Pending Material'], true);
// Nama operator otomatis diambil dari akun staf produksi yang mengerjakan WO (selalu terkunci).
$canEditOperator = false;
$operatorLockReason = '';
$isWaitingQc   = $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING';
$lockedAttrs   = 'disabled aria-disabled="true" tabindex="-1"';
$inspectionReady = ! empty($detail['inspection_ready']);
$canInspectNow = $canQcInspect && $inspectionReady;
$displayStatus = (string) ($wo['display_status'] ?? '');
$batchNumber = trim((string) ($wo['batch_number'] ?? ''));
$canRequestSpbbLanjutan = ! empty($detail['can_request_spbb_lanjutan']);
$woStatusLabel = static fn (string $status): string => match ($status) {
    'Draft'            => lang('Production.wo.status_draft'),
    'Pending Material' => lang('Production.wo.status_pending_mat'),
    'Released'         => lang('Production.wo.status_released'),
    'In Progress'      => lang('Production.wo.status_in_progress'),
    'Rework'           => lang('Production.wo.status_rework'),
    'Completed'        => lang('Production.wo.status_completed'),
    default            => $status,
};
$qcStatusLabel = static function (string $status, string $woStatus = ''): string {
    if ($status === 'PENDING') {
        $readyForQc = $woStatus === 'Completed';
        return $readyForQc ? lang('Production.wo.qc_waiting') : lang('Production.wo.qc_unchecked');
    }
    return match ($status) {
        'LULUS'       => lang('Production.wo.qc_pass'),
        'TIDAK_LULUS' => lang('Production.wo.qc_fail'),
        default       => $status,
    };
};
$qcChipClass = static function (string $status, string $woStatus = ''): string {
    if ($status === 'LULUS') {
        return 'jfn-chip-green';
    }
    if ($status === 'TIDAK_LULUS') {
        return 'jfn-chip-red';
    }
    $readyForQc = $woStatus === 'Completed';
    return $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray';
};
$old           = is_array($old ?? null) ? $old : [];
// Error per field dari server: kunci adalah nama input persis, satu pesan
// per field, ditampilkan inline di field itu. Ringkasan di atas hanya
// untuk error umum dan error field yang tidak punya input di halaman ini.
$fieldErrors   = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError    = static fn (string $field): ?string => isset($fieldErrors[$field]) ? (string) $fieldErrors[$field] : null;
$renderFieldError = static function (string $field) use ($fieldError): string {
    $message = $fieldError($field);
    return $message === null ? '' : '<div class="invalid-feedback d-block" data-d3-field-error data-d3-field-error-for="' . esc($field, 'attr') . '">' . esc($message) . '</div>';
};
$woTabErrorCounts = \App\Modules\D3\Support\D3FieldErrors::woTabCounts($fieldErrors);
$orphanFieldErrors = [];
foreach ($fieldErrors as $errorField => $errorMessage) {
    $rendered = in_array($errorField, ['qty_output', 'started_at', 'completed_at', 'operator_name', 'execution_notes'], true)
        || preg_match('/^rm\[\d+\]\[(qty_consumed|variance_reason)\]$/', (string) $errorField) === 1
        || preg_match('/^jasa\[\d+\]\[(meter_start|meter_end|variance_reason)\]$/', (string) $errorField) === 1;
    if (! $rendered) {
        $orphanFieldErrors[] = (string) $errorMessage;
    }
}
$oldJasa       = is_array($old['jasa'] ?? null) ? $old['jasa'] : [];
$oldRm         = is_array($old['rm'] ?? null) ? $old['rm'] : [];
$woItemIds     = [];
$woItemCodes   = [];
foreach (array_merge($rmItems, $jasaItems) as $woItem) {
    if (! empty($woItem['item_id'])) $woItemIds[] = (int) $woItem['item_id'];
    if (! empty($woItem['item_code'])) $woItemCodes[] = (string) $woItem['item_code'];
}
$woBatches = array_values(array_filter($whProdBatches, static function (array $batch) use ($woItemIds, $woItemCodes): bool {
    return (! empty($batch['item_id']) && in_array((int) $batch['item_id'], $woItemIds, true))
        || (! empty($batch['item_code']) && in_array((string) $batch['item_code'], $woItemCodes, true));
}));

$fmtNum = static function (mixed $v, int $dec = 0): string {
    $formatted = number_format((float) ($v ?? 0), $dec, ',', '.');
    return $dec > 0 ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
};
$fmtInput = static function (mixed $v): string {
    if ($v === null || $v === '') {
        return '';
    }
    $s = trim((string) $v);
    if (! is_numeric($s)) {
        return $s;
    }
    return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
};
$woUom      = strtoupper(trim((string) ($wo['output_uom'] ?? 'PCS')));
$woUomLower = strtolower($woUom);
$woUomDec   = $woUom === 'KG' ? 2 : 0;
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<?php
$woBadgeText = $displayStatus !== '' ? $displayStatus : $woStatusLabel((string) $wo['status']);
$qcBadgeText = $qcStatusLabel((string) $wo['qc_status'], (string) $wo['status']);
$metaOperator = (string) ($wo['operator_name'] ?: '-');
if ($canProductionManage && ! empty($userName) && ($metaOperator === '-' || $metaOperator === (string) session()->get('username'))) {
    $metaOperator = (string) $userName;
}
?>
<!-- Header Bar (selaras pola detail Retur & PRO) -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="d-inline-flex align-items-center gap-1 text-decoration-none text-muted small fw-medium mb-2" href="<?= site_url('production/work-orders') ?>">
      &larr; <?= esc(lang('Production.wo.back_to_list')) ?>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-mono fw-semibold px-3 py-1 rounded ux-bg-badge-warning-bg ux-c-badge-warning-text ux-fs-1-15rem ux-bd-1px-solid-badge-warning-border" >
        <?= esc($wo['wo_number']) ?>
      </span>
      <span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woBadgeText) ?></span>
      <?php if (! $isWaitingQc && $woBadgeText !== $qcBadgeText): ?>
        <span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status']) ?>"><?= esc($qcBadgeText) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($canDoRelease || $canInspectNow): ?>
    <div class="jfn-page-actions">
      <?php if ($canDoRelease): ?>
        <form method="post" action="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '/release-all') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="<?= esc(lang('Production.pro.release_confirm_t'), 'attr') ?>" data-confirm-msg="<?= esc(lang('Production.pro.release_confirm_m'), 'attr') ?>" data-confirm-ok="<?= esc(lang('Production.pro.release_confirm_ok'), 'attr') ?>" data-confirm-variant="primary">
          <?= csrf_field() ?>
          <button type="submit" class="btn-jfn-primary"><?= esc(lang('Production.pro.release_spbb')) ?></button>
        </form>
      <?php endif; ?>
      <?php if ($canInspectNow): ?>
        <a class="<?= $canDoRelease ? 'btn-jfn-secondary' : 'btn-jfn-primary' ?>" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= esc(lang('Production.wo.fill_qc')) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<!-- 2-Card Header Grid -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.wo.hdr_info')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_pro_ref')) ?></div>
          <div class="jfn-kv-value">
            <?php if ($canView ?? false): ?>
              <a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a>
            <?php else: ?>
              <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['pro_number']) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_batch')) ?></div>
          <div class="jfn-kv-value">
            <?php if ($batchNumber !== ''): ?>
              <span class="jfn-doc-pill jfn-doc-batch"><?= esc($batchNumber) ?></span>
            <?php else: ?>
              <span class="text-muted"><?= esc(lang('Production.wo.lbl_not_started')) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_product')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_operator')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($metaOperator) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_target')) ?></div>
          <div class="jfn-kv-value fw-semibold">
            <?= esc($fmtNum($wo['qty_target'], $woUomDec) . ' ' . $woUomLower) ?>
            <?php if (! empty($wo['output_item_name']) && $woUom === 'KG'): ?>
              <span class="text-muted fw-normal small">(<?= esc($wo['output_item_name']) ?>)</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_output')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec) . ' ' . $woUomLower) ?></div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.wo.hdr_status_time')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_stage')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-blue"><?= esc(\App\Modules\D3\Support\D3Presenter::stageLabel((string) $wo['wo_type'], (string) $wo['level_name'])) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_status_qc')) ?></div>
          <div class="jfn-kv-value d-flex flex-wrap gap-1">
            <span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woBadgeText) ?></span>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_created_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_started_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($wo['started_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['started_at'])) : '-' ?></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_completed_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($wo['completed_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) : '-' ?></div>
        </div>
        <?php if (($wo['wo_type'] ?? '') === 'L3'): ?>
          <?php
          $woShelfLife = (int) ($wo['shelf_life_months'] ?? 6);
          $woCalcExp   = (string) ($wo['calculated_expired_date'] ?? '');
          $woPackDate  = (string) ($wo['packaging_date'] ?? '');
          $woCalcExpFmt = $woCalcExp !== '' ? date('d/m/Y', strtotime($woCalcExp)) : '';
          $woPackFmt    = $woPackDate !== '' ? date('d/m/Y', strtotime($woPackDate)) : '';
          ?>
          <div class="col-12">
            <div class="jfn-kv-label"><?= esc(lang('Production.wo.lbl_calc_expiry')) ?></div>
            <div class="jfn-kv-value">
              <?php if ($woCalcExp !== ''): ?>
                <span class="jfn-mono fw-semibold d-inline-flex align-items-center gap-1"><i class="bi bi-calendar3 text-secondary" aria-hidden="true"></i><?= esc($woCalcExpFmt) ?></span>
                <div class="jfn-caption mt-1"><?= esc(lang('Production.wo.calc_expiry_source', ['date' => $woPackFmt, 'months' => $woShelfLife])) ?></div>
              <?php else: ?>
                <span class="text-muted small"><?= esc(lang('Production.wo.calc_expiry_pending', ['months' => $woShelfLife])) ?></span>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php if (($wo['wo_type'] ?? '') === 'L3' && ! empty($wo['calculated_expired_date'])): ?>
  <?php
  $woBannerShelf = (int) ($wo['shelf_life_months'] ?? 6);
  $woBannerExp   = date('d/m/Y', strtotime((string) $wo['calculated_expired_date']));
  $woBannerPack  = ! empty($wo['packaging_date']) ? date('d/m/Y', strtotime((string) $wo['packaging_date'])) : '-';
  ?>
  <div class="jfn-alert jfn-alert-info mb-3 d-flex align-items-start gap-2">
    <i class="bi bi-calendar-check-fill mt-1 flex-shrink-0" aria-hidden="true"></i>
    <div>
      <strong><?= esc(lang('Production.wo.calc_expiry_banner_title')) ?></strong>
      <?= esc(lang('Production.wo.calc_expiry_banner_body', ['exp' => $woBannerExp, 'date' => $woBannerPack, 'months' => $woBannerShelf])) ?>
    </div>
  </div>
<?php endif; ?>

<?php $summaryErrors = array_merge(is_array($errors ?? null) ? $errors : [], $orphanFieldErrors); ?>
<?php if ($summaryErrors !== []): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><ul class="mb-0"><?php foreach ($summaryErrors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

<!-- Tahap WO -->
<?php
$siblingByType = [];
foreach ($siblings as $s) {
    $siblingByType[(string) ($s['wo_type'] ?? '')] = $s;
}
?>
<div class="wo-stepper mb-3">
  <?php
  $visibleSiblings = $siblings;
  foreach ($visibleSiblings as $sibIdx => $sib):
    $sibType = (string) ($sib['wo_type'] ?? '');
    $prevType = match ($sibType) {
        'L2' => 'L1',
        'L3' => 'L2',
        default => null,
    };
    $prevSib = $prevType !== null ? ($siblingByType[$prevType] ?? null) : null;
    $isLocked = $prevSib !== null
        && ! (($prevSib['status'] ?? '') === 'Completed' && ($prevSib['qc_status'] ?? '') === 'LULUS');
    $isCurrent = (int) $sib['id'] === (int) $wo['id'];
    $sibDone = ($sib['status'] ?? '') === 'Completed' && ($sib['qc_status'] ?? '') === 'LULUS';
    $sibFail = ($sib['status'] ?? '') === 'Rework' || ($sib['qc_status'] ?? '') === 'TIDAK_LULUS';
    $sibState = $sibDone ? 'is-done border-success' : ($sibFail ? 'is-fail border-danger' : (in_array($sib['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : ''));
    ?>
    <?php if (! $isLocked && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . $sib['id']) ?>" class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $sibState ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $isLocked ? 'is-locked' : $sibState ?>" <?= $isLocked ? 'title="' . esc(lang('Production.pro.locked_title', ['stage' => $prevType]), 'attr') . '"' : '' ?>>
    <?php endif; ?>
      <div class="fw-semibold small"><?= esc(\App\Modules\D3\Support\D3Presenter::stageLabel((string) $sib['wo_type'], (string) $sib['level_name'])) ?></div>
      <?php
      $sibStatusText = (string) ($sib['display_status'] ?? $woStatusLabel((string) $sib['status']));
      $sibQcText = (string) $qcStatusLabel((string) $sib['qc_status'], (string) $sib['status']);
      $sibCaption = $isLocked
          ? esc(lang('Production.pro.locked_wait', ['stage' => $prevType]))
          : ($sib['status'] === 'Completed' && ($sib['qc_status'] ?? '') === 'PENDING'
              ? esc($sibStatusText)
              : esc($sibStatusText) . ' | ' . esc($sibQcText));
      ?>
      <div class="jfn-caption"><?= $sibCaption ?></div>
    <?php if (! $isLocked && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
    <?php if ($sibIdx < count($visibleSiblings) - 1): ?>
      <div class="wo-step-arrow <?= $sibDone ? 'is-done' : '' ?>" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
</div>



<?php if ($wo['status'] === 'Rework'): ?>
  <?php
  $lastFail = null;
  foreach ($qcInspections as $qciItem) {
      if ((string) ($qciItem['result_status'] ?? '') === 'TIDAK_LULUS') {
          $lastFail = $qciItem;
          break;
      }
  }
  $lastFailNote = trim((string) ($lastFail['notes'] ?? $lastFail['findings'] ?? ''));
  $lastFailParams = [];
  foreach (($lastFail['details'] ?? []) as $qcd) {
      $dPass = $qcd['is_passed'] ?? null;
      $dNote = trim((string) ($qcd['notes'] ?? ''));
      $isFailParam = ($dPass === false || $dPass === 'f' || $dPass === 0 || $dPass === '0');
      if ($isFailParam || $dNote !== '') {
          $lastFailParams[] = [
              'name'   => trim((string) ($qcd['parameter_name'] ?? $qcd['parameter_code'] ?? 'Parameter')),
              'label'  => trim((string) ($qcd['result_label'] ?? '')),
              'failed' => $isFailParam,
              'note'   => $dNote,
          ];
      }
  }
  ?>
  <section class="d3-rework-card mb-3" role="alert">
    <div class="d3-rework-card__header">
      <div class="d3-rework-card__title-wrap">
        <span class="d3-rework-card__icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </span>
        <div>
          <h2 class="d3-rework-card__title"><?= esc(lang('Production.wo.rework_title')) ?></h2>
          <p class="d3-rework-card__subtitle"><?= esc(lang('Production.wo.rework_subtitle')) ?></p>
        </div>
      </div>
      <?php if ($lastFail !== null && ! empty($lastFail['inspection_number'])): ?>
        <div class="d3-rework-card__ref">
          <span class="jfn-caption"><?= esc(lang('Production.wo.rework_check_seq', ['seq' => (string) ($lastFail['check_sequence'] ?? 1)])) ?></span>
          <span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $lastFail['inspection_number']) ?></span>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($lastFailNote !== '' || $lastFailParams !== []): ?>
      <div class="d3-rework-card__body">
        <?php if ($lastFailNote !== ''): ?>
          <div class="d3-rework-section">
            <div class="d3-rework-section__label"><?= esc(lang('Production.wo.rework_notes')) ?></div>
            <div class="d3-rework-quote"><?= esc($lastFailNote) ?></div>
          </div>
        <?php endif; ?>
        <?php if ($lastFailParams !== []): ?>
          <div class="d3-rework-section">
            <div class="d3-rework-section__label"><?= esc(lang('Production.wo.rework_params')) ?></div>
            <div class="d3-rework-params">
              <?php foreach ($lastFailParams as $fp): ?>
                <div class="d3-rework-param-row">
                  <div class="d3-rework-param-row__name">
                    <strong><?= esc($fp['name']) ?></strong>
                    <?php if ($fp['label'] !== ''): ?>
                      <span class="jfn-chip <?= $fp['failed'] ? 'jfn-chip-red' : 'jfn-chip-green' ?>"><?= esc($fp['label']) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if ($fp['note'] !== ''): ?>
                    <div class="d3-rework-param-row__note"><?= esc($fp['note']) ?></div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($canDoRelease && ! $canRelease): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. WO ini belum bisa dirilis.</span>
  </div>
<?php elseif ($canDoRelease && ($wo['wo_type'] ?? '') === 'L1'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>L1 bisa langsung dirilis.</strong> L1 yang lulus QC membuka L2.</span>
  </div>
<?php elseif (! $canExecuteSequence && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. Bahan sudah bisa disiapkan gudang, pengerjaan belum bisa dimulai.</span>
  </div>
<?php elseif ($hasUnpostedSpbbAwal && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <?php
  $unpostedSpbbLabels = [];
  foreach ($spbbDocs as $sd) {
      if (strtoupper((string) ($sd['spbb_type'] ?? '')) === 'AWAL' && strtoupper((string) ($sd['status'] ?? '')) !== 'POSTED') {
          $unpostedSpbbLabels[] = ($sd['spbb_number'] ?? 'SPBB') . ' (' . match ((string) ($sd['status'] ?? 'Draft')) { 'Draft' => 'Belum Dirilis', 'Requested' => 'Menunggu Gudang', 'Posted' => 'Sudah Diserahkan', default => (string) ($sd['status'] ?? 'Draft') } . ')';
      }
  }
  ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu gudang menyerahkan SPBB: <?= $unpostedSpbbLabels !== [] ? esc(implode(', ', $unpostedSpbbLabels)) : 'SPBB awal' ?>. WO belum bisa dikerjakan.</span>
  </div>
<?php elseif ($wo['status'] === 'Pending Material'): ?>
  <?php $shortageItems = $detail['shortage_items'] ?? []; ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <div>
      <div><strong>Langkah berikutnya:</strong> menunggu bahan. SPBB belum terbit karena stok gudang belum cukup. Setelah stok ditambah, klik <strong>Rilis SPBB</strong> lagi.</div>
      <?php if ($shortageItems !== []): ?>
        <ul class="mb-0 mt-1 small">
          <?php foreach ($shortageItems as $sh): ?>
            <?php
            $availTotal = bcadd((string) ($sh['wh_prod_active_qty'] ?? '0'), (string) ($sh['wh_rm_active_qty'] ?? '0'), 4);
            $unitLbl    = (string) ($sh['unit_base'] ?? '');
            ?>
            <li>
              <strong><?= esc(($sh['item_code'] ?? '') . ' - ' . ($sh['item_name'] ?? '')) ?></strong>:
              butuh <?= esc($fmtNum($sh['qty_required'] ?? 0, 4)) ?> <?= esc($unitLbl) ?>,
              tersedia <?= esc($fmtNum($availTotal, 4)) ?> <?= esc($unitLbl) ?>,
              <span class="text-danger fw-semibold">kurang <?= esc($fmtNum($sh['shortage_qty'] ?? 0, 4)) ?> <?= esc($unitLbl) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu QC Inspector memeriksa WO ini. Hasilnya tampil di tab Status QC.<?= $canQcInspect ? ' Isi QC untuk menentukan lulus atau tidak lulus.' : '' ?></span>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS'): ?>
  <?php
  $nextType = match ((string) ($wo['wo_type'] ?? '')) {
      'L1' => 'L2',
      'L2' => 'L3',
      default => null,
  };
  $nextWo = null;
  $allSiblingsPassed = $siblings !== [];
  foreach ($siblings as $sItem) {
      if ((string) ($sItem['wo_type'] ?? '') === $nextType) {
          $nextWo = $sItem;
      }
      if (! ((string) ($sItem['status'] ?? '') === 'Completed' && (string) ($sItem['qc_status'] ?? '') === 'LULUS')) {
          $allSiblingsPassed = false;
      }
  }
  ?>
  <div class="jfn-alert jfn-alert-success mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Langkah berikutnya:</strong> WO selesai dan lulus QC.</span>
    <?php if ($allSiblingsPassed && $canProductionManage): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/results/create?pro_id=' . (int) $wo['pro_id']) ?>">Buat PRO Result</a>
    <?php elseif ($nextWo !== null && ($canView ?? false)): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/work-orders/' . (int) $nextWo['id']) ?>">Buka WO Berikutnya: <?= esc($nextWo['wo_type'] . ' - ' . $nextWo['level_name']) ?></a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
$defaultTab = ($wo['status'] ?? '') === 'Completed' ? 'qc' : 'bahan';
foreach (array_keys($fieldErrors) as $errorField) {
    $errorTab = \App\Modules\D3\Support\D3FieldErrors::woTabForField((string) $errorField);
    if ($errorTab !== null) {
        $defaultTab = $errorTab;
        break;
    }
}
$tabErrorBadge = static fn (string $tab): string => empty($woTabErrorCounts[$tab]) ? '' : ' <span class="badge bg-danger" data-tab-error-count="' . esc($tab, 'attr') . '">' . (int) $woTabErrorCounts[$tab] . '</span>';
?>
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.wo.sec_detail_wo')) ?></h2></div>
  <ul class="nav nav-tabs" id="woDetailTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'bahan' ? ' active' : '' ?> fw-semibold" id="wo-tab-bahan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-bahan" type="button" role="tab" aria-controls="wo-tab-bahan" aria-selected="<?= $defaultTab === 'bahan' ? 'true' : 'false' ?>"><?= esc(lang('Production.wo.tab_material')) ?><?= $tabErrorBadge('bahan') ?></button></li>
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'utilitas' ? ' active' : '' ?> fw-semibold" id="wo-tab-utilitas-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-utilitas" type="button" role="tab" aria-controls="wo-tab-utilitas" aria-selected="<?= $defaultTab === 'utilitas' ? 'true' : 'false' ?>"><?= esc(lang('Production.wo.tab_utility')) ?><?= $tabErrorBadge('utilitas') ?></button></li>
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'pelaksanaan' ? ' active' : '' ?> fw-semibold" id="wo-tab-pelaksanaan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-pelaksanaan" type="button" role="tab" aria-controls="wo-tab-pelaksanaan" aria-selected="<?= $defaultTab === 'pelaksanaan' ? 'true' : 'false' ?>"><?= esc(lang('Production.wo.tab_exec')) ?><?= $tabErrorBadge('pelaksanaan') ?></button></li>
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'qc' ? ' active' : '' ?> fw-semibold" id="wo-tab-qc-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-qc" type="button" role="tab" aria-controls="wo-tab-qc" aria-selected="<?= $defaultTab === 'qc' ? 'true' : 'false' ?>"><?= esc(lang('Production.wo.tab_qc')) ?><?= $tabErrorBadge('qc') ?></button></li>
    <?php if (! empty($canViewFinancials)): ?><li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-hpp-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-hpp" type="button" role="tab" aria-controls="wo-tab-hpp" aria-selected="false"><?= esc(lang('Production.wo.tab_hpp')) ?></button></li><?php endif; ?>
    <?php if ($canView ?? false): ?><li class="nav-item ms-auto"><a class="nav-link fw-semibold" href="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '#riwayat-pro') ?>"><?= esc(lang('Production.wo.tab_pro_history')) ?></a></li><?php endif; ?>
  </ul>
</section>
<form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/execute') ?>" id="woExecuteForm" class="<?= $canExecute ? '' : 'ppic-readonly-mode' ?>" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-wo-id="<?= (int) $wo['id'] ?>" data-can-execute="<?= $canExecute ? 'true' : 'false' ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-has-old="<?= $old === [] ? '0' : '1' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="submit_action" id="woSubmitAction" value="<?= esc((string) ($old['submit_action'] ?? 'save_progress'), 'attr') ?>">

<div class="tab-content" id="woDetailTabContent">
<div class="tab-pane fade<?= $defaultTab === 'bahan' ? ' show active' : '' ?>" id="wo-tab-bahan" role="tabpanel" aria-labelledby="wo-tab-bahan-btn">
  <!-- Bahan dan sisa -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Production.wo.mat_title')) ?></h2>
        <span class="jfn-caption"><?= esc(lang('Production.wo.mat_subtitle')) ?></span>
      </div>
      <?php if ($canExecute && $rmItems !== [] && $wo['status'] === 'Rework'): ?>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" id="btnUseAllReserve"><?= esc(lang('Production.wo.btn_use_all_alloc')) ?></button>
        </div>
      <?php endif; ?>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table d3-wo-material-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('Production.wo.col_rm')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_recipe')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_res_init')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_res_used')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_res_left')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_total_alloc')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_used')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_leftover')) ?></th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_subtotal_cost')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="<?= ! empty($canViewFinancials) ? 9 : 8 ?>" class="text-center jfn-caption"><?= esc(lang('Production.wo.mat_empty')) ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <?php
          $rmRecipe  = (float) ($rm['qty_recipe'] ?? 0) > 0 ? $rm['qty_recipe'] : $rm['qty_required'];
          $rmReserve = (float) ($rm['qty_reserve'] ?? 0);
          $rmMaxAlloc = (string) ($rm['qty_allocation'] ?? $rm['qty_required'] ?? '0.00');
          ?>
          <tr data-rm-row data-qty-req="<?= esc($rmMaxAlloc, 'attr') ?>" data-qty-recipe="<?= esc((string) (float) $rmRecipe, 'attr') ?>" data-qty-consumed="<?= esc((string) ($rm['qty_consumed'] ?? '0'), 'attr') ?>" data-qty-reserve="<?= esc((string) $rmReserve, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($rm['standard_cost_snapshot'] ?? '0')) ?>"<?php endif; ?>>
            <?php
            $rmRecorded = (float) ($rm['qty_consumed'] ?? 0) > 0 || (float) ($rm['qty_leftover'] ?? 0) > 0 || (float) ($rm['qty_reserve_used'] ?? 0) > 0 || ($wo['status'] ?? '') === 'Completed';
            $rmCurVal = isset($oldRm[$rm['id']]['qty_consumed']) ? (float) $oldRm[$rm['id']]['qty_consumed'] : ($rmRecorded ? (float) $rm['qty_consumed'] : (float) $rmRecipe);
            $rmDiff = $rmRecorded ? ($rmCurVal - (float) $rmRecipe) : 0.0;
            $rmReasonVal = (string) ($oldRm[$rm['id']]['variance_reason'] ?? ($rm['variance_reason'] ?? ''));
            $rmReasonError = $fieldError('rm[' . (int) $rm['id'] . '][variance_reason]');
            $rmShowReason = ($rmRecorded && abs($rmDiff) > 0.0001) || $rmReasonVal !== '' || $rmReasonError !== null;
            $rmReasonBadge = $rmDiff > 0.0001 ? lang('Production.wo.var_over') : ($rmDiff < -0.0001 ? lang('Production.wo.var_under') : lang('Production.wo.var_note'));
            ?>
            <td>
              <strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)
              <div class="mt-1 rm-variance-wrap<?= $rmShowReason ? '' : ' d-none' ?>">
                <label class="d-block small fw-semibold rm-variance-label <?= $rmDiff > 0.0001 ? 'text-danger' : 'text-warning' ?>" for="rm-reason-<?= (int) $rm['id'] ?>"><?= esc($rmReasonBadge) ?></label>
                <input id="rm-reason-<?= (int) $rm['id'] ?>" class="form-control form-control-sm mt-1 rm-variance-input<?= $rmReasonError !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" name="rm[<?= (int) $rm['id'] ?>][variance_reason]" type="text" maxlength="500" placeholder="<?= esc(lang('Production.wo.ph_var_rm'), 'attr') ?>" value="<?= esc($rmReasonVal, 'attr') ?>" <?= $rmReasonError !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>>
                <?= $renderFieldError('rm[' . (int) $rm['id'] . '][variance_reason]') ?>
              </div>
            </td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmRecipe, 2)) ?></td>
            <?php $rmReserveUsed = (float) ($rm['qty_reserve_used'] ?? 0); $rmReserveLeft = max(0.0, $rmReserve - $rmReserveUsed); ?>
            <td class="jfn-num"><?= $rmReserve > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($rmReserve, 2)) . '</span>' : '-' ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rmReserveUsed, 2)) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmReserveLeft, 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rmMaxAlloc, 2)) ?></td>
            <td class="jfn-num d3-col-150">
              <?php $rmIsInt = in_array(strtoupper(trim((string) ($rm['unit_code'] ?? ''))), ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true); ?>
              <?php $rmConsumedError = $fieldError('rm[' . (int) $rm['id'] . '][qty_consumed]'); ?>
              <input class="form-control form-control-sm text-end wo-consumed-input<?= $rmConsumedError !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="<?= esc(lang('Production.wo.col_used') . ' ' . $rm['item_name'], 'attr') ?>" name="rm[<?= (int) $rm['id'] ?>][qty_consumed]" <?= $rmConsumedError !== null ? 'aria-invalid="true"' : '' ?> type="number" min="0" max="99999999999.9999" step="<?= $rmIsInt ? '1' : '0.0001' ?>" data-d3-decimals="<?= $rmIsInt ? '0' : '4' ?>" <?= $rmIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> data-d3-skip-validate data-max-consumed="<?= esc($rmMaxAlloc, 'attr') ?>" placeholder="<?= esc(lang('Production.wo.ph_not_filled'), 'attr') ?>" value="<?= esc(isset($oldRm[$rm['id']]['qty_consumed']) ? $fmtInput($oldRm[$rm['id']]['qty_consumed']) : ($rmRecorded ? $fmtInput($rm['qty_consumed']) : ''), 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
              <div class="invalid-feedback d-block<?= $rmConsumedError === null ? ' d-none' : '' ?> rm-consumed-err" data-d3-field-error data-d3-field-error-for="rm[<?= (int) $rm['id'] ?>][qty_consumed]"><?= esc($rmConsumedError ?? '') ?></div>
            </td>
            <td class="jfn-num fw-semibold rm-leftover"><?= esc($fmtNum($rm['qty_leftover'] ?? 0, 4)) ?></td>
            <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold rm-sub"><?= esc($fmtRp($rm['subtotal_cost'] ?? 0)) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  </section>
<?php if ($qcItems !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Production.wo.qc_mat_title')) ?></h2>
        <span class="jfn-caption"><?= esc(lang('Production.wo.qc_mat_subtitle')) ?></span>
      </div>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table d3-wo-material-table">
        <thead>
          <tr>
            <th scope="col"><?= esc(lang('Production.wo.qc_mat_title')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_basis')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_standard')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_res_init')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_res_left')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_used')) ?></th>
            <th scope="col" class="d3-col-center"><?= esc(lang('Production.wo.col_alloc_left')) ?></th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_subtotal_cost')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($qcItems as $qcItem): ?>
          <tr>
            <td><strong><?= esc($qcItem['item_code']) ?></strong> - <?= esc($qcItem['item_name']) ?> (<?= esc($qcItem['unit_code']) ?>)</td>
            <td class="d3-col-center"><?= esc($qcItem['usage_basis_label'] ?? '-') ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_standard'] ?? $qcItem['qty_recipe'] ?? 0, 4)) ?></td>
            <td class="d3-col-center"><?= (float) ($qcItem['qty_reserve_initial'] ?? $qcItem['qty_reserve'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($qcItem['qty_reserve_initial'] ?? $qcItem['qty_reserve'], 4)) . '</span>' : '-' ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_reserve_remaining'] ?? 0, 4)) ?></td>
            <td class="d3-col-center"><?= esc($fmtNum($qcItem['qty_consumed'] ?? 0, 4)) ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_allocation_remaining'] ?? $qcItem['qty_leftover'] ?? 0, 4)) ?></td>
            <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold"><?= esc($fmtRp($qcItem['subtotal_cost'] ?? 0)) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>
<?php if ($woBatches !== []): ?>
<!-- Sisa WH-PROD -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.wo.batch_title')) ?></h2>
    <span class="jfn-caption"><?= esc(lang('Production.wo.batch_subtitle')) ?></span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.wo.col_material')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_batch')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_expired')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_status')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_balance')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($woBatches as $b): ?>
        <?php $age = (string) ($b['age_status'] ?? 'AKTIF'); ?>
        <tr>
          <td><?= esc(($b['item_code'] ?? '') . ' - ' . ($b['item_name'] ?? '')) ?></td>
          <td><span class="jfn-doc-pill jfn-doc-batch"><?= esc($b['batch_number'] ?? '-') ?></span></td>
          <td data-order="<?= esc((string) ($b['expired_date'] ?? ''), 'attr') ?>"><?= esc($b['expired_date'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : ($age === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>"><?= esc(match ($age) { 'EXPIRED' => 'Kedaluwarsa', 'NEAR_EXPIRY' => 'Hampir Kedaluwarsa', 'AKTIF' => 'Aktif', default => $age }) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($b['qty_on_hand'] ?? 0), 'attr') ?>"><?= esc($fmtNum($b['qty_on_hand'] ?? 0, 4)) ?> <?= esc($b['unit_code'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

  <div class="d3-action-bar">
    <?php if ($canRequestSpbbLanjutan && $canProductionManage): ?>
      <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Production.wo.btn_req_spbb_extra')) ?></a>
    <?php elseif (in_array($wo['status'], ['In Progress', 'Rework'], true) && $canProductionManage): ?>
      <span class="jfn-caption"><?= esc(lang('Production.wo.spbb_extra_hint')) ?></span>
    <?php else: ?>
      <span></span>
    <?php endif; ?>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-utilitas-btn"><?= esc(lang('Production.wo.btn_next_util')) ?></button>
    </div>
  </div>
</div>
<div class="tab-pane fade<?= $defaultTab === 'utilitas' ? ' show active' : '' ?>" id="wo-tab-utilitas" role="tabpanel" aria-labelledby="wo-tab-utilitas-btn">
    <!-- Utilitas -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3"><?= esc(lang('Production.wo.util_title')) ?></h2>
          <span class="jfn-caption"><?= esc(lang('Production.wo.util_subtitle')) ?></span>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table d3-meter-table">
            <thead>
              <tr>
                <th scope="col"><?= esc(lang('Production.wo.col_utility')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_bom_std')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_meter_start')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_meter_end')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_usage')) ?></th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_std_price')) ?></th>
                <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_subtotal')) ?></th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="<?= ! empty($canViewFinancials) ? 7 : 5 ?>" class="text-center jfn-caption"><?= esc(lang('Production.wo.util_empty')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($jasaItems as $j): ?>
              <?php
              $mStart = $fmtInput($oldJasa[$j['id']]['meter_start'] ?? ($j['meter_start'] ?? ($j['suggested_meter_start'] ?? '')));
              $mEnd   = $fmtInput($oldJasa[$j['id']]['meter_end'] ?? ($j['meter_end'] ?? ''));
              $hasMeters = $mStart !== '' && $mStart !== null && $mEnd !== '' && $mEnd !== null;
              $initUsed  = $hasMeters ? max(0, (float) $mEnd - (float) $mStart) : 0.0;
              $jExpected = max(0.0, (float) ($j['qty_required'] ?? 0));
              $jReasonVal = (string) ($oldJasa[$j['id']]['variance_reason'] ?? ($j['variance_reason'] ?? ''));
              $jReasonError = $fieldError('jasa[' . (int) $j['id'] . '][variance_reason]');
              $jMeterStartError = $fieldError('jasa[' . (int) $j['id'] . '][meter_start]');
              $jMeterEndError = $fieldError('jasa[' . (int) $j['id'] . '][meter_end]');
              $jOver = $hasMeters && $jExpected > 0 && $initUsed > ($jExpected + 0.0001);
              $initSub   = $hasMeters ? $initUsed * (float) ($j['standard_cost_snapshot'] ?? 0) : 0.0;
              ?>
              <tr data-jasa-row data-snapshot-id="<?= (int) $j['id'] ?>" data-expected="<?= esc((string) $jExpected, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($j['standard_cost_snapshot'] ?? 0)) ?>"<?php endif; ?> data-unit="<?= esc((string) $j['unit_code']) ?>">
                <td>
                  <strong><?= esc($j['item_name']) ?></strong><br><span class="jfn-caption"><?= esc($j['item_code']) ?> (<?= esc($j['unit_code']) ?>)</span>
                  <div class="mt-1 jasa-variance-wrap<?= ($jOver || $jReasonVal !== '' || $jReasonError !== null) ? '' : ' d-none' ?>">
                    <label class="d-block small fw-semibold text-danger" for="jasa-reason-<?= (int) $j['id'] ?>"><?= esc(lang('Production.wo.var_over')) ?></label>
                    <input id="jasa-reason-<?= (int) $j['id'] ?>" class="form-control form-control-sm mt-1 jasa-variance-input<?= $jReasonError !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" name="jasa[<?= (int) $j['id'] ?>][variance_reason]" type="text" maxlength="500" placeholder="<?= esc(lang('Production.wo.ph_var_util'), 'attr') ?>" value="<?= esc($jReasonVal, 'attr') ?>" <?= $jReasonError !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>>
                    <?= $renderFieldError('jasa[' . (int) $j['id'] . '][variance_reason]') ?>
                  </div>
                </td>
                <td class="jfn-num fw-semibold"><?= esc($fmtNum($jExpected, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <td class="d3-col-110"><input class="form-control form-control-sm text-end meter-start<?= $jMeterStartError !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter awal <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.0001" data-d3-decimals="4" value="<?= esc((string) $mStart, 'attr') ?>" <?= $jMeterStartError !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>><?= $renderFieldError('jasa[' . (int) $j['id'] . '][meter_start]') ?></td>
                <td class="d3-col-110"><input class="form-control form-control-sm text-end meter-end<?= $jMeterEndError !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter akhir <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.0001" data-d3-decimals="4" value="<?= esc((string) $mEnd, 'attr') ?>" <?= $jMeterEndError !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>><?= $renderFieldError('jasa[' . (int) $j['id'] . '][meter_end]') ?></td>
                <td class="jfn-num jasa-used<?= $jOver ? ' text-danger fw-semibold' : '' ?>"><?= esc($fmtNum($initUsed, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money"><?= esc($fmtRp($j['standard_cost_snapshot'] ?? 0)) ?></td>
                <td class="jfn-num d3-money fw-semibold jasa-sub"><?= esc($fmtRp($initSub)) ?></td><?php endif; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-bahan-btn"><?= esc(lang('Production.wo.btn_back_mat')) ?></button>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-pelaksanaan-btn"><?= esc(lang('Production.wo.btn_next_exec')) ?></button>
    </div>
  </div>
</div>
<div class="tab-pane fade<?= $defaultTab === 'pelaksanaan' ? ' show active' : '' ?>" id="wo-tab-pelaksanaan" role="tabpanel" aria-labelledby="wo-tab-pelaksanaan-btn">
    <!-- Pelaksanaan -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.wo.exec_title')) ?></h2></div>
        <div class="d3-wo-form-grid">
          <div class="d3-wo-field">
            <label class="form-label jfn-label"><?= esc(lang('Production.pro.col_target')) ?></label>
            <div class="input-group">
              <input class="form-control text-end d3-locked-control" value="<?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?>" disabled aria-disabled="true" tabindex="-1" aria-label="Target <?= esc($fmtNum($wo['qty_target'], $woUomDec), 'attr') ?> <?= esc($woUomLower, 'attr') ?>">
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="qty_output"><?= esc(lang('Production.wo.lbl_output')) ?><?php if ($isWaitingQc): ?> <span class="jfn-chip jfn-chip-gray ms-1"><?= esc(lang('Production.wo.lbl_qc_checking')) ?></span><?php endif; ?></label>
            <div class="input-group">
              <?php
              $defOutVal = $old['qty_output'] ?? ($wo['qty_output'] ?: 0); // Hasil jadi aktual diisi Production, bukan diisi target.
              $dispOutVal = $woUom === 'KG' ? $fmtInput((float) $defOutVal) : (string) (int) (float) $defOutVal;
              $woTargetFloat = (float) ($wo['qty_target'] ?? 0);
              $maxQtyOut = $woTargetFloat > 0
                  ? ($woUom === 'KG' ? round($woTargetFloat * 2, 2) : (int) ceil($woTargetFloat * 2))
                  : ($woUom === 'KG' ? 10000 : 100000);
              ?>
              <input class="form-control text-end<?= $fieldError('qty_output') !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" id="qty_output" name="qty_output" type="number" min="0" data-d3-skip-validate step="<?= $woUom === 'KG' ? '0.0001' : '1' ?>" data-d3-decimals="<?= $woUom === 'KG' ? '4' : '0' ?>" <?= $woUom === 'KG' ? 'inputmode="decimal"' : 'inputmode="numeric" data-jfn-int="1"' ?> data-wip-gauge-input data-qty-target="<?= esc((string) $woTargetFloat, 'attr') ?>" data-qty-max="<?= esc((string) $maxQtyOut, 'attr') ?>" data-uom="<?= esc($woUomLower, 'attr') ?>" value="<?= esc($dispOutVal, 'attr') ?>" <?= $fieldError('qty_output') !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs . ($isWaitingQc ? ' aria-describedby="qtyOutputLockNote"' : '') ?>>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
            <?php if ($isWaitingQc): ?><div class="jfn-caption mt-1" id="qtyOutputLockNote"><?= esc(lang('Production.wo.qc_lock_note')) ?></div><?php endif; ?>
            <div class="invalid-feedback d-block<?= $fieldError('qty_output') === null ? ' d-none' : '' ?>" id="qtyOutputErr" data-d3-field-error data-d3-field-error-for="qty_output"><?= esc($fieldError('qty_output') ?? '') ?></div>
            <div class="form-text text-warning fw-semibold d-none" id="qtyOutputWarn"></div>
          </div>
          <?php if ($woUom === 'KG'): ?>
          <div class="d3-wo-field d3-wo-field--full">
            <?php $gaugePct = (float) $wo['qty_target'] > 0 ? min(100, max(0, (float) ($wo['qty_output'] ?: 0) / (float) $wo['qty_target'] * 100)) : 0; ?>
            <div class="d3-progress" role="progressbar" data-wip-gauge aria-valuenow="<?= esc((string) round($gaugePct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Output terhadap target"><div class="d3-progress-bar" data-wip-gauge-fill style="--d3-progress: <?= esc((string) round($gaugePct, 2), 'attr') ?>%"></div></div>
            <div class="d-flex justify-content-between small mt-1"><span>Output WIP <?= esc($wo['output_item_name'] ?? $wo['level_name']) ?></span><strong data-wip-gauge-label><?= esc($fmtNum($gaugePct, 1)) ?>% dari target</strong></div>
          </div>
          <?php endif; ?>
          <?php $nowWib = nowWib()->format('Y-m-d\TH:i'); ?>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="started_at"><?= esc(lang('Production.wo.lbl_start_time')) ?></label>
            <input class="form-control<?= $fieldError('started_at') !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" id="started_at" name="started_at" type="datetime-local" value="<?= esc((string) ($old['started_at'] ?? ($wo['started_at'] ? formatDisplayWib((string) $wo['started_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $fieldError('started_at') !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>>
            <div class="invalid-feedback d-block<?= $fieldError('started_at') === null ? ' d-none' : '' ?>" id="startedAtErr" data-d3-field-error data-d3-field-error-for="started_at"><?= esc($fieldError('started_at') ?? '') ?></div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="completed_at"><?= esc(lang('Production.wo.lbl_end_time')) ?></label>
            <input class="form-control<?= $fieldError('completed_at') !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" id="completed_at" name="completed_at" type="datetime-local" value="<?= esc((string) ($old['completed_at'] ?? ($wo['completed_at'] ? formatDisplayWib((string) $wo['completed_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $fieldError('completed_at') !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>>
            <div class="invalid-feedback d-block<?= $fieldError('completed_at') === null ? ' d-none' : '' ?>" id="completedAtErr" data-d3-field-error data-d3-field-error-for="completed_at"><?= esc($fieldError('completed_at') ?? '') ?></div>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="operator_name"><?= esc(lang('Production.wo.lbl_operator')) ?></label>
            <?php
            $dispOperator = (string) ($wo['operator_name'] ?: '');
            if ($dispOperator === '' && $canProductionManage) {
                $dispOperator = (string) ($userName ?? '');
            } elseif ($canProductionManage && ! empty($userName) && $dispOperator === (string) session()->get('username')) {
                $dispOperator = (string) $userName;
            }
            ?>
            <input class="form-control d3-locked-control<?= $fieldError('operator_name') !== null ? ' is-invalid' : '' ?>" id="operator_name" name="operator_name" maxlength="100" value="<?= esc($dispOperator, 'attr') ?>" <?= $fieldError('operator_name') !== null ? 'aria-invalid="true"' : '' ?> <?= $lockedAttrs ?>>
            <?= $renderFieldError('operator_name') ?>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="execution_notes"><?= esc(lang('Production.wo.lbl_notes')) ?></label>
            <textarea class="form-control<?= $fieldError('execution_notes') !== null ? ' is-invalid' : '' ?><?= $canExecute ? '' : ' d3-locked-control' ?>" id="execution_notes" name="execution_notes" rows="2" maxlength="500" placeholder="<?= esc(lang('Production.wo.ph_exec_notes'), 'attr') ?>" <?= $fieldError('execution_notes') !== null ? 'aria-invalid="true"' : '' ?> <?= $canExecute ? '' : $lockedAttrs ?>><?= esc((string) ($old['execution_notes'] ?? ($wo['execution_notes'] ?? ''))) ?></textarea>
            <?= $renderFieldError('execution_notes') ?>
          </div>
        </div>
      </section>
    </div>

  <p class="d3-draft-status mb-2" data-d3-draft-status aria-live="polite"></p>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-utilitas-btn"><?= esc(lang('Production.wo.btn_back_util')) ?></button>
    <div class="d3-action-bar__group">
      <?php if ($canExecute): ?>
        <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" data-set-submit-action="save_progress"><?= esc(lang('Production.wo.btn_save_progress')) ?></button>
        <button type="submit" name="submit_action" value="complete" id="btnCompleteWo" class="btn-jfn-primary" data-set-submit-action="complete"><?= esc(lang('Production.wo.btn_complete_wo')) ?></button>
      <?php elseif ($canEditOperator): ?>
        <button type="submit" name="submit_action" value="save_operator" class="btn-jfn-primary" data-set-submit-action="save_operator"><?= esc(lang('Production.wo.btn_save_operator')) ?></button>
      <?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
        <button type="button" class="btn-jfn-secondary" disabled aria-disabled="true"><?= esc(lang('Production.wo.qc_waiting_insp')) ?></button>
      <?php endif; ?>
    </div>
  </div>
</div>
<div class="tab-pane fade<?= $defaultTab === 'qc' ? ' show active' : '' ?>" id="wo-tab-qc" role="tabpanel" aria-labelledby="wo-tab-qc-btn">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.wo.tab_qc')) ?></h2></div>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.filter_status')) ?></div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'])) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.qc_result_lbl')) ?></div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'])) ?></div></div></div>
    </div>
    <?php if ($qcInspections === [] && ($wo['qc_status'] ?? '') === 'PENDING' && $wo['status'] === 'Completed'): ?>
      <p class="jfn-caption mt-3 mb-0"><?= esc(lang('Production.wo.qc_waiting_note')) ?></p>
    <?php endif; ?>
    <?php if ($canInspectNow): ?><a class="btn-jfn-primary btn-jfn-sm mt-3" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= esc(lang('Production.wo.fill_qc')) ?></a><?php endif; ?>
  </section>
<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.wo.qc_inspections_title')) ?></h2></div>
    <div class="jfn-table-wrap"><table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.wo.col_time')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_inspection')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_result')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_sample_weight')) ?></th><th scope="col"><?= esc(lang('Production.wo.col_qc_notes')) ?></th></tr></thead>
      <tbody><?php foreach ($qcInspections as $qci): ?><tr>
        <td><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($qci['inspected_at'] ?? null)) ?></td>
        <td>#<?= esc((string) ($qci['check_sequence'] ?? 1)) ?> <span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
        <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc(($qci['result_status'] ?? '') === 'LULUS' ? lang('Production.wo.qc_pass') : lang('Production.wo.qc_fail')) ?></span></td>
        <td class="jfn-num"><?= isset($qci['sample_weight_min_g']) && $qci['sample_weight_min_g'] !== null ? esc($fmtNum($qci['sample_weight_min_g'], 1)) . ' g / ' . esc($fmtNum($qci['sample_weight_avg_g'] ?? 0, 1)) . ' g' : '-' ?></td>
        <td><?php
          $qciNote = trim((string) ($qci['notes'] ?? $qci['findings'] ?? ''));
          $paramNotes = [];
          foreach (($qci['details'] ?? []) as $qcd) {
              $dPass = $qcd['is_passed'] ?? null;
              $dNote = trim((string) ($qcd['notes'] ?? ''));
              $isFailParam = ($dPass === false || $dPass === 'f' || $dPass === 0 || $dPass === '0');
              if ($isFailParam || $dNote !== '') {
                  $pName = trim((string) ($qcd['parameter_name'] ?? $qcd['parameter_code'] ?? ''));
                  $pLabel = trim((string) ($qcd['result_label'] ?? ''));
                  if ($pName !== '') {
                      $line = $pName . ($pLabel !== '' ? ' (' . $pLabel . ')' : '') . ($dNote !== '' ? ': ' . $dNote : '');
                      $paramNotes[] = ['text' => $line, 'failed' => $isFailParam];
                  }
              }
          }
          echo esc($qciNote !== '' ? $qciNote : '-');
          foreach ($paramNotes as $pn): ?><div class="jfn-caption <?= $pn['failed'] ? 'text-danger' : '' ?> mt-1">&bull; <?= esc($pn['text']) ?></div><?php endforeach; ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>
<?php endif; ?>
</div>
<?php if (! empty($canViewFinancials)): ?>
<div class="tab-pane fade" id="wo-tab-hpp" role="tabpanel" aria-labelledby="wo-tab-hpp-btn">
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.wo.hpp_title')) ?></h2></div>
    <?php
    $hppBahan = 0.0;
    foreach ($rmItems as $hppRm) { $hppBahan += (float) ($hppRm['subtotal_cost'] ?? 0); }
    $hppUtilitas = 0.0;
    foreach ($jasaItems as $hppJasa) {
        $hppUsed = max(0.0, (float) ($hppJasa['meter_end'] ?? 0) - (float) ($hppJasa['meter_start'] ?? 0));
        $hppUtilitas += $hppUsed * (float) ($hppJasa['standard_cost_snapshot'] ?? 0);
    }
    $hppQc = 0.0;
    foreach ($qcItems as $hppQcItem) { $hppQc += (float) ($hppQcItem['subtotal_cost'] ?? 0); }
    $hppTotal = (float) ($wo['hpp_level_total'] ?? ($hppBahan + $hppQc + $hppUtilitas));
    ?>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.hpp_mat')) ?></div><div class="fw-semibold"><?= esc($fmtRp($hppBahan)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.hpp_qc')) ?></div><div class="fw-semibold"><?= esc($fmtRp($hppQc)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.hpp_util')) ?></div><div class="fw-semibold"><?= esc($fmtRp($hppUtilitas)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption"><?= esc(lang('Production.wo.hpp_level')) ?></div><div class="fw-semibold"><?= esc($fmtRp($hppTotal)) ?></div></div></div>
    </div>
  </section>
</div>
<?php endif; ?>
</div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.D3_WO_I18N = <?= json_encode([
    'check_output_t'   => lang('Production.wo.js_check_output_t'),
    'complete_t'       => lang('Production.wo.js_complete_t'),
    'over_soft_msg'    => lang('Production.wo.js_over_soft_msg'),
    'complete_msg'     => lang('Production.wo.js_complete_msg'),
    'over_confirm_ok'  => lang('Production.wo.js_over_confirm_ok'),
    'complete_ok'      => lang('Production.wo.js_complete_ok'),
    'review_cancel'    => lang('Production.wo.js_review_cancel'),
    'over_plain'       => lang('Production.wo.js_over_plain'),
    'complete_plain'   => lang('Production.wo.js_complete_plain'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-draft.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-wo-detail.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>