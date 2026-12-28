<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed>|null $detail
 * @var array<string, mixed> $old
 * @var list<string> $errors
 * @var bool $canDelete
 */
$mode      = $mode ?? 'create';
$items     = $items ?? [];
$detail    = $detail ?? null;
$old       = $old ?? [];
$errors    = $errors ?? [];
$canDelete = $canDelete ?? false;
$isEdit    = ($mode === 'edit' && is_array($detail));

$actionUrl = $isEdit
    ? site_url('master/standard-costs/' . ($detail['id'] ?? 0))
    : site_url('master/standard-costs');
$method    = $isEdit ? 'PUT' : 'POST';

$rmItems   = array_values(array_filter($items, static fn (array $i): bool => ($i['item_type'] ?? '') === 'RM'));
$jasaItems = array_values(array_filter($items, static fn (array $i): bool => ($i['item_type'] ?? '') === 'JASA'));
$qcItems   = array_values(array_filter($items, static fn (array $i): bool => ($i['item_type'] ?? '') === 'QC_CONSUMABLE'));

$selectedItemId = (string) ($old['item_id'] ?? ($detail['item_id'] ?? ($items[0]['id'] ?? '')));
$costValue      = (string) ($old['standard_cost'] ?? ($detail['standard_cost'] ?? '0.00'));
$effectiveDate  = (string) ($old['effective_date'] ?? ($detail['effective_date'] ?? todayWib()));
$isActive       = array_key_exists('is_active', $old)
    ? (bool) $old['is_active']
    : ($isEdit ? ! empty($detail['is_active']) : true);
$lockToggleOn   = $isEdit && ! empty($detail['is_active']) && ! $canDelete;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>
<?= view('d3/partials/toast_link') ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Production.standard_costs.edit_title') : lang('Production.standard_costs.create_title')) ?></h1>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Production.standard_costs.btn_back_list_short')) ?>
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><?= esc(lang('Production.standard_costs.check_again')) ?></strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $error): ?>
                    <li><?= esc((string) $error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form id="standardCostForm" method="post" action="<?= esc($actionUrl, 'attr') ?>" class="d-flex flex-column gap-3" data-d3-validate data-action-url="<?= esc($actionUrl, 'attr') ?>" data-method="<?= esc($method, 'attr') ?>" data-item-history-url="<?= esc(site_url('master/standard-costs/item/'), 'attr') ?>" data-index-url="<?= esc(site_url('master/standard-costs'), 'attr') ?>">
    <?= csrf_field() ?>

    <section class="jfn-card">
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="sc_item_id" class="form-label jfn-label jfn-required"><?= esc(lang('Production.standard_costs.field_item')) ?></label>
                <select id="sc_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php
                    $renderOption = static function (array $item) use ($selectedItemId): void {
                        $id        = (string) $item['id'];
                        $type      = (string) ($item['item_type'] ?? '');
                        $unitCode  = (string) ($item['unit_code'] ?? '');
                        $unitName  = (string) ($item['unit_name'] ?? '');
                        $actCost   = $item['active_standard_cost'] ?? null;
                        $actDate   = (string) ($item['active_effective_date'] ?? '');
                        ?>
                        <option value="<?= esc($id) ?>"
                                data-type="<?= esc($type, 'attr') ?>"
                                data-unit-code="<?= esc($unitCode, 'attr') ?>"
                                data-unit-name="<?= esc($unitName, 'attr') ?>"
                                data-active-cost="<?= esc($actCost !== null ? (string) $actCost : '', 'attr') ?>"
                                data-active-date="<?= esc($actDate, 'attr') ?>"
                                <?= $id === $selectedItemId ? 'selected' : '' ?>>
                            <?= esc((string) $item['code'] . ' - ' . (string) $item['name'] . ' (' . match ($type) { 'JASA' => lang('Production.bom.type_jasa'), 'QC_CONSUMABLE' => lang('Production.bom.type_qc'), default => lang('Production.bom.type_rm') } . ', ' . $unitCode . ')') ?>
                        </option>
                        <?php
                    };
                    ?>
                    <?php if ($rmItems !== []): ?>
                        <optgroup label="<?= esc(lang('Production.bom.type_rm'), 'attr') ?>">
                            <?php foreach ($rmItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($jasaItems !== []): ?>
                        <optgroup label="<?= esc(lang('Production.bom.type_jasa'), 'attr') ?>">
                            <?php foreach ($jasaItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($qcItems !== []): ?>
                        <optgroup label="<?= esc(lang('Production.bom.type_qc'), 'attr') ?>">
                            <?php foreach ($qcItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="sc_type_unit_display" class="form-label jfn-label"><?= esc(lang('Production.standard_costs.field_type_unit')) ?></label>
                <input type="text" id="sc_type_unit_display" class="form-control" readonly value="">
            </div>

            <div class="col-md-6">
                <label for="sc_standard_cost" class="form-label jfn-label jfn-required"><?= esc(lang('Production.standard_costs.field_cost')) ?></label>
                <div class="input-group">
                    <span class="input-group-text fw-semibold">Rp</span>
                    <input type="number"
                           step="0.01" data-d3-decimals="2"
                           min="0.01"
                           data-d3-message="<?= esc(lang('Production.standard_costs.zero_cost_msg'), 'attr') ?>"
                           id="sc_standard_cost"
                           name="standard_cost"
                           class="form-control jfn-num fw-semibold"
                           value="<?= esc($costValue) ?>"
                           required>
                    <span class="input-group-text jfn-mono" id="sc_unit_suffix">/ -</span>
                </div>
            </div>

            <div class="col-md-6">
                <label for="sc_effective_date" class="form-label jfn-label jfn-required"><?= esc(lang('Production.standard_costs.field_effective_date')) ?></label>
                <input type="date"
                       id="sc_effective_date"
                       name="effective_date"
                       class="form-control jfn-num"
                       value="<?= esc($effectiveDate) ?>"
                       required>
            </div>
        </div>

        <!-- Read-Only Comparison Strip -->
        <div class="p-3 jfn-detail-box mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex flex-wrap align-items-center gap-3 small">
                    <span class="text-muted"><?= esc(lang('Production.standard_costs.active_cost_label')) ?> <strong class="text-dark jfn-num" id="cmpActiveCost">-</strong></span>
                    <span class="text-muted d-none d-sm-inline">|</span>
                    <span class="text-muted"><?= esc(lang('Production.standard_costs.effective_label')) ?> <strong class="text-dark jfn-num" id="cmpActiveDate">-</strong></span>
                </div>
                <div class="small text-muted"><?= esc(lang('Production.standard_costs.new_cost_note')) ?></div>
            </div>
        </div>

        <!-- Active Toggle Box -->
        <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold"><?= esc(lang('Production.standard_costs.switch_title')) ?></div>
                <div class="jfn-caption">
                    <?= esc($lockToggleOn
                        ? lang('Production.standard_costs.switch_locked_desc')
                        : lang('Production.standard_costs.switch_normal_desc')) ?>
                </div>
            </div>
            <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                    <input class="form-check-input"
                           type="checkbox"
                           role="switch"
                           id="sc_is_active"
                           name="is_active"
                           value="1"
                           <?= $isActive ? 'checked' : '' ?>
                           <?= $lockToggleOn ? 'disabled' : '' ?>>
                    <?php if ($lockToggleOn): ?>
                        <input type="hidden" name="is_active" value="1">
                    <?php endif; ?>
                </div>
                <span id="sc_status_label" class="jfn-toggle-status <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                    <?= esc($isActive ? lang('Production.standard_costs.status_active') : lang('Production.standard_costs.status_inactive')) ?>
                </span>
            </div>
        </div>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary"><?= esc(lang('Production.standard_costs.btn_cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveStandardCost">
                <i class="bi bi-check2-circle"></i> <?= esc($isEdit ? lang('Production.standard_costs.btn_save_edit') : lang('Production.standard_costs.btn_save_new')) ?>
            </button>
        </div>
    </section>
</form>

<!-- Riwayat harga -->
<section class="jfn-card mt-3">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.standard_costs.modal_history_title')) ?></h2>
            <div class="jfn-caption" id="historyItemCaption"><?= esc(lang('Production.standard_costs.history_selected_item')) ?></div>
        </div>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col"><?= esc(lang('Production.standard_costs.col_effective')) ?></th>
                    <th scope="col" class="jfn-num"><?= esc(lang('Production.standard_costs.col_cost')) ?></th>
                    <th scope="col"><?= esc(lang('Production.standard_costs.col_updated')) ?></th>
                    <th scope="col"><?= esc(lang('Production.standard_costs.col_status')) ?></th>
                </tr>
            </thead>
            <tbody id="itemHistoryBody">
                <tr><td colspan="4"><div class="d3-skeleton" role="status" aria-label="<?= esc(lang('Production.standard_costs.loading_history'), 'attr') ?>"><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div></div></td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
window.D3_SC_I18N = <?= json_encode([
    'active' => lang('Production.standard_costs.status_active'),
    'inactive' => lang('Production.standard_costs.status_inactive'),
    'noHistory' => lang('Production.standard_costs.js_no_history'),
    'loadHistoryError' => lang('Production.standard_costs.js_load_history_error'),
    'noActiveCost' => lang('Production.standard_costs.js_no_active_cost'),
    'typeRm' => lang('Production.bom.type_rm'),
    'typeJasa' => lang('Production.bom.type_jasa'),
    'typeQc' => lang('Production.bom.type_qc'),
    'byActor' => lang('Production.standard_costs.by_actor'),
    'historyCaption' => lang('Production.standard_costs.js_history_caption'),
    'savedOk' => lang('Production.standard_costs.flash_created'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-form.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?php $this->endSection(); ?>
