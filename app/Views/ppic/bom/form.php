<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$isEdit = $detail !== null;
$oldItems = $old['items'] ?? null;
$oldQcItems = $old['qc_items'] ?? null;
$oldLevels = $old['levels'] ?? null;
$rowsForLevel = static function (int $levelNo) use ($oldItems, $detail): array {
    if (is_array($oldItems) && isset($oldItems[$levelNo]) && is_array($oldItems[$levelNo])) {
        $rows = array_values($oldItems[$levelNo]);
        return $rows === [] ? [['item_id' => '', 'qty_per_unit' => '']] : $rows;
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                $rows = $level['component_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') !== 'QC_CONSUMABLE'));
                return $rows === [] ? [['item_id' => '', 'qty_per_unit' => '']] : $rows;
            }
        }
    }
    return [['item_id' => '', 'qty_per_unit' => '']];
};
$qcRowsForLevel = static function (int $levelNo) use ($oldQcItems, $detail): array {
    if (is_array($oldQcItems) && isset($oldQcItems[$levelNo]) && is_array($oldQcItems[$levelNo])) {
        $rows = array_values($oldQcItems[$levelNo]);
        return $rows === [] ? [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']] : $rows;
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                $rows = $level['qc_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE'));
                return $rows === [] ? [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']] : $rows;
            }
        }
    }
    return [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']];
};
$overheadForLevel = static function (int $levelNo) use ($oldLevels, $detail): mixed {
    if (is_array($oldLevels) && isset($oldLevels[$levelNo]['overhead_utility_rate'])) {
        return $oldLevels[$levelNo]['overhead_utility_rate'];
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                return $level['overhead_utility_rate'];
            }
        }
    }
    return '';
};
$componentOptions = static function (int $levelNo, mixed $selected) use ($components): string {
    $html = '<option value="">' . esc(lang('Production.bom.select_item')) . '</option>';
    $selectedFound = (int) $selected <= 0;
    foreach ($components as $component) {
        $allowed = in_array($component['item_type'], ['RM', 'JASA'], true);
        if (! $allowed) {
            continue;
        }
        if ((int) $selected === (int) $component['id']) {
            $selectedFound = true;
        }
        $cost = $component['active_standard_cost'] === null ? '' : (string) $component['active_standard_cost'];
        $typeText = match ($component['item_type']) { 'RM' => lang('Production.bom.type_rm'), 'JASA' => lang('Production.bom.type_jasa'), default => $component['item_type'] };
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="' . esc($component['item_type'], 'attr') . '"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $typeText . ', ' . $component['unit_code'] . ')')
            . '</option>';
    }
    if (! $selectedFound) {
        $html .= '<option value="' . esc((string) (int) $selected, 'attr') . '" data-cost="" data-unit="" data-type="" selected>' . esc(lang('Production.bom.item_unavailable', ['id' => (string) (int) $selected])) . '</option>';
    }
    return $html;
};
$qcOptions = static function (mixed $selected) use ($components): string {
    $html = '<option value="">' . esc(lang('Production.bom.select_qc_item')) . '</option>';
    $selectedFound = (int) $selected <= 0;
    foreach ($components as $component) {
        if (($component['item_type'] ?? '') !== 'QC_CONSUMABLE') {
            continue;
        }
        if ((int) $selected === (int) $component['id']) {
            $selectedFound = true;
        }
        $cost = ($component['active_standard_cost'] ?? null) === null ? '' : (string) $component['active_standard_cost'];
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="QC_CONSUMABLE"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $component['unit_code'] . ')')
            . '</option>';
    }
    if (! $selectedFound) {
        $html .= '<option value="' . esc((string) (int) $selected, 'attr') . '" data-cost="" data-unit="" data-type="QC_CONSUMABLE" selected>' . esc(lang('Production.bom.item_unavailable', ['id' => (string) (int) $selected])) . '</option>';
    }
    return $html;
};
// Error per field dari server: kunci adalah nama input persis, satu pesan
// per field, ditampilkan inline. Wizard dibuka di langkah error pertama.
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $field): ?string => isset($fieldErrors[$field]) ? (string) $fieldErrors[$field] : null;
$renderFieldError = static function (string $field) use ($fieldError): string {
    $message = $fieldError($field);
    return $message === null ? '' : '<div class="invalid-feedback d-block" data-d3-field-error data-d3-field-error-for="' . esc($field, 'attr') . '">' . esc($message) . '</div>';
};
$bomStepErrorCounts = \App\Modules\D3\Support\D3FieldErrors::bomStepCounts($fieldErrors);
$activeStep = $bomStepErrorCounts === [] ? 0 : min(array_keys($bomStepErrorCounts));
$stepErrorBadge = static fn (int $step): string => empty($bomStepErrorCounts[$step]) ? '' : ' <span class="badge bg-danger" data-step-error-count="' . $step . '">' . (int) $bomStepErrorCounts[$step] . '</span>';
$orphanFieldErrors = [];
foreach ($fieldErrors as $errorField => $errorMessage) {
    $rendered = in_array($errorField, ['item_fg_id', 'qty_input_mode', 'batch_qty', 'notes'], true)
        || preg_match('/^(items|qc_items)\[[123]\](\[\d+\]\[(item_id|qty_per_unit|reserve_pct|qty_standard|usage_basis|qty_reserve)\])?$/', (string) $errorField) === 1
        || preg_match('/^levels\[[123]\]\[overhead_utility_rate\]$/', (string) $errorField) === 1;
    if (! $rendered) {
        $orphanFieldErrors[] = (string) $errorMessage;
    }
}
$fmtInputQty = static function (mixed $value): string {
    $raw = trim((string) ($value ?? ''));
    return ($raw !== '' && is_numeric($raw) && str_contains($raw, '.')) ? rtrim(rtrim($raw, '0'), '.') : $raw;
};
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/bom') ?>"><?= esc(lang('Common.actions.back')) ?></a>
    <h1 class="jfn-h1"><?= esc($isEdit ? lang('Production.bom.new_ver_title') : lang('Production.bom.create_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Production.bom.form_subtitle')) ?></p>
  </div>
</div>

<?php $summaryErrors = array_merge(is_array($errors ?? null) ? $errors : [], $orphanFieldErrors); ?>
<?php if ($summaryErrors !== []): ?>
  <?= view('d3/partials/ui/error_summary', ['errors' => $summaryErrors]) ?>
<?php endif; ?>

<!-- Wizard Stepper 4 Tahap -->
<div class="ppic-wizard-steps ppic-wizard-steps--4" id="bomWizardNav" role="tablist">
  <button type="button" class="ppic-wizard-step<?= $activeStep === 0 ? ' is-active' : '' ?>" data-step-target="0">
    <span class="ppic-step-num">1</span>
    <span class="ppic-step-meta"><div class="ppic-step-title"><?= esc(lang('Production.bom.step_product')) ?><?= $stepErrorBadge(0) ?></div></span>
  </button>
  <?php foreach ($levelNames as $levelNo => $levelName): ?>
    <button type="button" class="ppic-wizard-step<?= $activeStep === (int) $levelNo ? ' is-active' : '' ?>" data-step-target="<?= (int) $levelNo ?>">
      <span class="ppic-step-num"><?= (int) $levelNo + 1 ?></span>
      <span class="ppic-step-meta">
        <div class="ppic-step-title">L<?= (int) $levelNo ?> <?= esc($levelName) ?><?= $stepErrorBadge((int) $levelNo) ?></div>
      </span>
    </button>
  <?php endforeach; ?>
</div>

<form method="post" action="<?= $isEdit ? site_url('production/bom/' . $detail['id'] . '/update') : site_url('production/bom') ?>" id="bomForm" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-draft-key="<?= $isEdit ? 'bom-edit-' . (int) $detail['id'] : 'bom-create' ?>" data-has-old="<?= ! empty($old) ? '1' : '0' ?>" data-is-edit="<?= $isEdit ? 'true' : 'false' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <div class="row g-3">
    <!-- Kolom Kiri: Panel Tahapan -->
    <div class="col-12 col-xl-8">
      <!-- Tahap 1: Info Produk & Batch -->
      <section class="jfn-card ppic-wizard-panel<?= $activeStep === 0 ? '' : ' d-none' ?>" data-step-panel="0">
        <div class="jfn-card-header">
          <div>
            <h2 class="jfn-h3"><?= esc(lang('Production.bom.section_product')) ?></h2>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-12 col-md-5">
            <label class="form-label jfn-label" for="item_fg_id"><?= esc(lang('Production.bom.fg_label')) ?> <span class="jfn-required">*</span></label>
            <?php if ($isEdit): ?><input type="hidden" name="item_fg_id" value="<?= (int) $detail['item_fg_id'] ?>"><?php endif; ?>
            <select class="form-select<?= $fieldError('item_fg_id') !== null ? ' is-invalid' : '' ?>" id="item_fg_id" <?= $fieldError('item_fg_id') !== null ? 'aria-invalid="true"' : '' ?> <?= $isEdit ? 'disabled' : 'name="item_fg_id" required' ?>>
              <option value=""><?= esc(lang('Production.bom.fg_placeholder')) ?></option>
              <?php $selectedFgId = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)); if ($selectedFgId > 0 && ! in_array($selectedFgId, array_map(static fn (array $product): int => (int) $product['id'], $products), true)): ?><option value="<?= $selectedFgId ?>" selected><?= esc(lang('Production.bom.product_unavailable', ['id' => (string) $selectedFgId])) ?></option><?php endif; ?>
              <?php foreach ($products as $product): $selected = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)) === (int) $product['id']; ?>
                <option value="<?= esc((string) $product['id']) ?>" <?= $selected ? 'selected' : '' ?>><?= esc($product['code'] . ' - ' . $product['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= $renderFieldError('item_fg_id') ?>
          </div>
          <div class="col-12 col-md-4">
            <span class="form-label jfn-label" id="qtyInputModeLabel"><?= esc(lang('Production.bom.mode_label')) ?></span>
            <?php $curMode = (string) ($old['qty_input_mode'] ?? 'pcs'); ?>
            <div class="d3-segmented <?= $curMode === 'batch' ? 'is-batch' : '' ?>" data-d3-segmented role="group" aria-label="<?= esc(lang('Production.bom.mode_label'), 'attr') ?>">
              <button type="button" data-mode="pcs" class="<?= $curMode === 'pcs' ? 'is-active' : '' ?>"><?= esc(lang('Production.bom.mode_pcs')) ?></button>
              <button type="button" data-mode="batch" class="<?= $curMode === 'batch' ? 'is-active' : '' ?>"><?= esc(lang('Production.bom.mode_batch')) ?></button>
            </div>
            <input type="hidden" id="qty_input_mode" name="qty_input_mode" value="<?= esc($curMode, 'attr') ?>">
            <?= $renderFieldError('qty_input_mode') ?>
          </div>
          <div class="col-12 col-md-3" id="batchQtyWrap" <?= $curMode === 'batch' ? '' : 'hidden' ?>>
            <label class="form-label jfn-label" for="simBatchQty"><?= esc(lang('Production.bom.batch_qty_label')) ?></label>
            <input class="form-control<?= $fieldError('batch_qty') !== null ? ' is-invalid' : '' ?>" id="simBatchQty" name="batch_qty" type="number" min="1" max="1000000" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($old['batch_qty'] ?? '1000')) ?>" <?= $fieldError('batch_qty') !== null ? 'aria-invalid="true"' : '' ?>>
            <?= $renderFieldError('batch_qty') ?>
          </div>
          <div class="col-12">
            <input type="hidden" name="is_active" value="0">
            <div class="jfn-alert jfn-alert-info mb-0">
              <span><?= lang('Production.bom.default_info_html') ?></span>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="notes"><?= esc(lang('Production.bom.notes_label')) ?></label>
            <textarea class="form-control<?= $fieldError('notes') !== null ? ' is-invalid' : '' ?>" id="notes" name="notes" rows="3" maxlength="1000" placeholder="<?= esc(lang('Production.bom.notes_ph'), 'attr') ?>" <?= $fieldError('notes') !== null ? 'aria-invalid="true"' : '' ?>><?= esc((string) ($old['notes'] ?? ($detail['notes'] ?? ''))) ?></textarea>
            <?= $renderFieldError('notes') ?>
          </div>
        </div>

        <div class="d3-action-bar">
          <a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>"><?= esc(lang('Production.bom.cancel_btn')) ?></a>
          <button type="button" class="btn-jfn-primary" data-step-next><?= esc(lang('Production.bom.next_l1_btn')) ?> &rarr;</button>
        </div>
      </section>

      <!-- Tahap 2-4: L1 sampai L3 -->
      <?php foreach ($levelNames as $levelNo => $levelName): ?>
        <?php $stepIdx = (int) $levelNo; $isLast = $stepIdx === 3; ?>
        <section class="jfn-card ppic-bom-level ppic-wizard-panel<?= $activeStep === $stepIdx ? '' : ' d-none' ?>" data-level="<?= $levelNo ?>" data-step-panel="<?= $stepIdx ?>">
          <div class="jfn-card-header">
            <div>
              <h2 class="jfn-h3"><?= esc(lang('Production.bom.step_stage_fmt', ['step' => $stepIdx + 1, 'no' => $levelNo, 'name' => $levelName])) ?></h2>
            </div>
            <span class="jfn-chip jfn-chip-green" data-level-total>Rp 0 / PCS</span>
          </div>

          <input type="hidden" name="levels[<?= $levelNo ?>][overhead_utility_rate]" data-overhead-rate value="0">
          <?php foreach (['items[' . $levelNo . ']', 'qc_items[' . $levelNo . ']', 'levels[' . $levelNo . '][overhead_utility_rate]'] as $levelErrorField): ?>
            <?php if ($fieldError($levelErrorField) !== null): ?><div class="jfn-alert jfn-alert-danger mb-3" data-d3-field-error data-d3-field-error-for="<?= esc($levelErrorField, 'attr') ?>"><?= esc($fieldError($levelErrorField)) ?></div><?php endif; ?>
          <?php endforeach; ?>
          <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap mb-3">
            <div class="input-group input-group-sm d3-reserve-helper" title="<?= esc(lang('Production.bom.reserve_helper_title'), 'attr') ?>">
              <span class="input-group-text"><?= esc(lang('Production.bom.reserve_label')) ?></span>
              <input type="number" class="form-control text-end" min="1" max="100" step="1" value="10" data-reserve-pct data-d3-skip-validate>
              <span class="input-group-text">%</span>
              <button type="button" class="btn btn-outline-warning fw-semibold text-nowrap" data-apply-reserve><?= esc(lang('Production.bom.apply_reserve_btn')) ?></button>
            </div>
            <button class="btn-jfn-secondary btn-jfn-sm text-nowrap" type="button" data-add-row><?= esc(lang('Production.bom.add_row_btn')) ?></button>
          </div>

          <div class="jfn-table-wrap">
            <table class="jfn-table">
              <thead>
                <tr>
                  <th scope="col" class="d3-col-min-190"><?= esc(lang('Production.bom.col_item')) ?></th>
                  <th scope="col" class="d3-col-125" data-qty-col-header><?= esc(lang('Production.bom.col_qty_pcs')) ?></th>
                  <th scope="col" class="d3-col-92"><?= esc(lang('Production.bom.col_reserve_pct')) ?></th>
                  <th scope="col" class="d3-col-72"><?= esc(lang('Production.bom.col_unit')) ?></th>
                  <th scope="col" class="d3-col-125"><?= esc(lang('Production.bom.col_subtotal_pcs')) ?></th>
                  <th scope="col" class="d3-col-68 text-end"><?= esc(lang('Production.bom.col_action')) ?></th>
                </tr>
              </thead>
              <tbody data-rows>
                <?php foreach ($rowsForLevel($levelNo) as $index => $row): ?>
                  <tr data-row>
                    <td>
                      <?php $rowItemError = $fieldError('items[' . $levelNo . '][' . $index . '][item_id]'); ?>
                      <select class="form-select form-select-sm<?= $rowItemError !== null ? ' is-invalid' : '' ?>" name="items[<?= $levelNo ?>][<?= $index ?>][item_id]" data-item-select required aria-label="Item komponen" <?= $rowItemError !== null ? 'aria-invalid="true"' : '' ?>>
                        <?= $componentOptions($levelNo, $row['item_id'] ?? '') ?>
                      </select>
                      <?= $renderFieldError('items[' . $levelNo . '][' . $index . '][item_id]') ?>
                    </td>
                    <td>
                      <?php $qtyRaw = (string) ($row['qty_per_unit'] ?? ''); $qtyDisp = ($qtyRaw !== '' && is_numeric($qtyRaw) && str_contains($qtyRaw, '.')) ? rtrim(rtrim($qtyRaw, '0'), '.') : $qtyRaw; ?>
                      <?php $rowQtyError = $fieldError('items[' . $levelNo . '][' . $index . '][qty_per_unit]'); ?>
                      <input class="form-control form-control-sm text-end<?= $rowQtyError !== null ? ' is-invalid' : '' ?>" name="items[<?= $levelNo ?>][<?= $index ?>][qty_per_unit]" data-qty type="number" aria-label="Takaran resep" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" required value="<?= esc($qtyDisp) ?>" placeholder="0" <?= $rowQtyError !== null ? 'aria-invalid="true"' : '' ?>>
                      <?= $renderFieldError('items[' . $levelNo . '][' . $index . '][qty_per_unit]') ?>
                    </td>
                    <td>
                      <?php $resRaw = (string) ($row['reserve_pct'] ?? '0'); $resDisp = ($resRaw !== '' && is_numeric($resRaw) && str_contains($resRaw, '.')) ? rtrim(rtrim($resRaw, '0'), '.') : $resRaw; ?>
                      <?php $rowReserveError = $fieldError('items[' . $levelNo . '][' . $index . '][reserve_pct]'); ?>
                      <input class="form-control form-control-sm text-end<?= $rowReserveError !== null ? ' is-invalid' : '' ?>" name="items[<?= $levelNo ?>][<?= $index ?>][reserve_pct]" data-reserve type="number" aria-label="Cadangan persen" min="0" max="100" step="0.01" data-d3-decimals="2" inputmode="decimal" value="<?= esc($resDisp ?: '0') ?>" placeholder="0" <?= $rowReserveError !== null ? 'aria-invalid="true"' : '' ?>>
                      <?= $renderFieldError('items[' . $levelNo . '][' . $index . '][reserve_pct]') ?>
                    </td>
                    <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly aria-label="Satuan" value=""></td>
                    <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly aria-label="Subtotal per PCS" value="Rp 0"></td>
                    <td class="text-end">
                      <button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-row title="<?= esc(lang('Production.bom.remove_row_title'), 'attr') ?>"><?= esc(lang('Production.bom.remove_row')) ?></button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <template data-row-template>
            <tr data-row>
              <td><select class="form-select form-select-sm" data-item-select required aria-label="Item komponen"><?= $componentOptions($levelNo, '') ?></select></td>
              <td><input class="form-control form-control-sm text-end" data-qty type="number" aria-label="Takaran resep" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" required value="" placeholder="0.00"></td>
              <td><input class="form-control form-control-sm text-end" data-reserve type="number" aria-label="Cadangan persen" min="0" max="100" step="0.01" data-d3-decimals="2" inputmode="decimal" value="0" placeholder="0"></td>
              <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly aria-label="Satuan" value=""></td>
              <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly aria-label="Subtotal per PCS" value="Rp 0"></td>
              <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-row title="Hapus Baris">Hapus</button></td>
            </tr>
          </template>

          <div class="mt-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
              <div>
                <h3 class="jfn-h3 mb-0"><?= esc(lang('Production.bom.qc_title')) ?></h3>
                <span class="jfn-caption"><?= esc(lang('Production.bom.qc_subtitle')) ?></span>
              </div>
              <button class="btn-jfn-primary btn-jfn-sm" type="button" data-add-qc-row><?= esc(lang('Production.bom.add_qc_row_btn')) ?></button>
            </div>
            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <th scope="col" class="d3-col-min-190"><?= esc(lang('Production.bom.col_item')) ?></th>
                    <th scope="col" class="d3-col-92"><?= esc(lang('Production.bom.col_qty_std')) ?></th>
                    <th scope="col" class="d3-col-125"><?= esc(lang('Production.bom.col_basis')) ?></th>
                    <th scope="col" class="d3-col-92"><?= esc(lang('Production.bom.col_reserve_fixed')) ?></th>
                    <th scope="col" class="d3-col-72"><?= esc(lang('Production.bom.col_unit')) ?></th>
                    <?php if (! empty($canViewFinancials)): ?><th scope="col" class="d3-col-125"><?= esc(lang('Production.bom.col_subtotal')) ?></th><?php endif; ?>
                    <th scope="col" class="d3-col-68 text-end"><?= esc(lang('Production.bom.col_action')) ?></th>
                  </tr>
                </thead>
                <tbody data-qc-rows>
                  <?php foreach ($qcRowsForLevel($levelNo) as $qcIndex => $qcRow): ?>
                    <?php $qcBasis = strtoupper((string) ($qcRow['usage_basis'] ?? 'PER_INSPECTION')); ?>
                    <tr data-qc-row>
                      <td>
                        <?php $qcItemError = $fieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][item_id]'); ?>
                        <select class="form-select form-select-sm<?= $qcItemError !== null ? ' is-invalid' : '' ?>" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][item_id]" data-qc-item-select aria-label="Item Perlengkapan QC" <?= $qcItemError !== null ? 'aria-invalid="true"' : '' ?>>
                          <?= $qcOptions($qcRow['item_id'] ?? '') ?>
                        </select>
                        <?= $renderFieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][item_id]') ?>
                      </td>
                      <td><?php $qcQtyError = $fieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][qty_standard]'); ?><input class="form-control form-control-sm text-end<?= $qcQtyError !== null ? ' is-invalid' : '' ?>" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][qty_standard]" data-qc-qty type="number" aria-label="Takaran standar Perlengkapan QC" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="<?= esc($fmtInputQty($qcRow['qty_standard'] ?? $qcRow['qty_per_unit'] ?? '')) ?>" placeholder="0" <?= $qcQtyError !== null ? 'aria-invalid="true"' : '' ?>><?= $renderFieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][qty_standard]') ?></td>
                      <td>
                        <?php $qcBasisError = $fieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][usage_basis]'); ?>
                        <select class="form-select form-select-sm<?= $qcBasisError !== null ? ' is-invalid' : '' ?>" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][usage_basis]" data-qc-basis aria-label="Dasar takaran Perlengkapan QC" <?= $qcBasisError !== null ? 'aria-invalid="true"' : '' ?>>
                          <option value="PER_INSPECTION" <?= $qcBasis === 'PER_INSPECTION' ? 'selected' : '' ?>><?= esc(lang('Production.bom.basis_inspection')) ?></option>
                          <option value="PER_BATCH" <?= $qcBasis === 'PER_BATCH' ? 'selected' : '' ?>><?= esc(lang('Production.bom.basis_batch')) ?></option>
                        </select>
                        <?= $renderFieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][usage_basis]') ?>
                      </td>
                      <td><?php $qcReserveError = $fieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][qty_reserve]'); ?><input class="form-control form-control-sm text-end<?= $qcReserveError !== null ? ' is-invalid' : '' ?>" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][qty_reserve]" data-qc-reserve type="number" aria-label="Cadangan qty tetap Perlengkapan QC" min="0" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="<?= esc($fmtInputQty($qcRow['qty_reserve'] ?? $qcRow['qty_reserve_per_unit'] ?? '0') ?: '0') ?>" placeholder="0" <?= $qcReserveError !== null ? 'aria-invalid="true"' : '' ?>><?= $renderFieldError('qc_items[' . $levelNo . '][' . $qcIndex . '][qty_reserve]') ?></td>
                      <td><input class="form-control form-control-sm text-center px-1" data-qc-unit-display readonly aria-label="Satuan Perlengkapan QC" value=""></td>
                      <?php if (! empty($canViewFinancials)): ?><td><input class="form-control form-control-sm text-end fw-semibold" data-qc-subtotal readonly aria-label="Subtotal Perlengkapan QC" value="Rp 0"></td><?php endif; ?>
                      <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-qc-row title="Hapus Perlengkapan QC">Hapus</button></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <template data-qc-row-template>
              <tr data-qc-row>
                <td><select class="form-select form-select-sm" data-qc-item-select aria-label="Item Perlengkapan QC"><?= $qcOptions('') ?></select></td>
                <td><input class="form-control form-control-sm text-end" data-qc-qty type="number" aria-label="Takaran standar Perlengkapan QC" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="" placeholder="0"></td>
                <td><select class="form-select form-select-sm" data-qc-basis aria-label="Dasar takaran Perlengkapan QC"><option value="PER_INSPECTION" selected><?= esc(lang('Production.bom.basis_inspection')) ?></option><option value="PER_BATCH"><?= esc(lang('Production.bom.basis_batch')) ?></option></select></td>
                <td><input class="form-control form-control-sm text-end" data-qc-reserve type="number" aria-label="Cadangan qty tetap Perlengkapan QC" min="0" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="0" placeholder="0"></td>
                <td><input class="form-control form-control-sm text-center px-1" data-qc-unit-display readonly aria-label="Satuan Perlengkapan QC" value=""></td>
                <?php if (! empty($canViewFinancials)): ?><td><input class="form-control form-control-sm text-end fw-semibold" data-qc-subtotal readonly aria-label="Subtotal Perlengkapan QC" value="Rp 0"></td><?php endif; ?>
                <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-qc-row title="Hapus Perlengkapan QC">Hapus</button></td>
              </tr>
            </template>
          </div>

          <?php if ($isLast): ?>
            <div class="p-3 rounded-3 border bg-light mt-3" id="bomPreSubmitSummary">
              <div class="fw-semibold small mb-2"><?= esc(lang('Production.bom.presubmit_title')) ?></div>
              <div class="row g-2 small">
                <div class="col-12 col-md-5"><span class="jfn-caption"><?= esc(lang('Production.bom.presubmit_product')) ?></span><div class="fw-semibold" id="preSubFg"><?= esc(lang('Production.bom.not_selected')) ?></div></div>
                <div class="col-12 col-md-4"><span class="jfn-caption"><?= esc(lang('Production.bom.presubmit_components')) ?></span><div class="fw-semibold" id="preSubCounts">L1: 0 | L2: 0 | L3: 0</div></div>
                <div class="col-12 col-md-3"><span class="jfn-caption"><?= esc(lang('Production.bom.presubmit_hpp')) ?></span><div class="fw-semibold text-dark" id="preSubHpp">Rp 0,00</div></div>
              </div>
            </div>
          <?php endif; ?>

          <div class="d3-action-bar">
            <button type="button" class="btn-jfn-secondary" data-step-prev>&larr; <?= esc(lang('Production.bom.prev_btn')) ?></button>
            <?php if ($isLast): ?>
              <button class="btn-jfn-primary" type="submit"><?= esc($isEdit ? lang('Production.bom.save_new_ver') : lang('Production.bom.save_bom')) ?></button>
            <?php else: ?>
              <button type="button" class="btn-jfn-primary" data-step-next><?= esc(lang('Production.bom.next_stage_btn')) ?> &rarr;</button>
            <?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>

    </div>

    <!-- Kolom Kanan: Ringkasan HPP Live Sticky -->
    <div class="col-12 col-xl-4">
      <?= view('ppic/bom/_hpp_summary') ?>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.D3_BOM_I18N = <?= json_encode([
    'step_pick_fg'     => lang('Production.bom.js_step_pick_fg'),
    'step_min_item'    => lang('Production.bom.js_step_min_item'),
    'step_pick_item'   => lang('Production.bom.js_step_pick_item'),
    'step_qty_gt0'     => lang('Production.bom.js_step_qty_gt0'),
    'step_qc_dup'      => lang('Production.bom.js_step_qc_dup'),
    'step_qc_qty_gt0'  => lang('Production.bom.js_step_qc_qty_gt0'),
    'step_qc_res_neg'  => lang('Production.bom.js_step_qc_res_neg'),
    'step_finish_prev' => lang('Production.bom.js_step_finish_prev'),
    'not_selected'     => lang('Production.bom.js_not_selected'),
    'qty_hdr_batch'    => lang('Production.bom.js_qty_hdr_batch'),
    'qty_hdr_pcs'      => lang('Production.bom.js_qty_hdr_pcs'),
    'res_pct_invalid'  => lang('Production.bom.js_res_pct_invalid'),
    'res_no_rm'        => lang('Production.bom.js_res_no_rm'),
    'res_applied'      => lang('Production.bom.js_res_applied'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-draft.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-bom-form.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
