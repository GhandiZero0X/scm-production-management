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
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.standard_costs.edit_title') : lang('Admin.standard_costs.create_title')) ?></h1>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Admin.standard_costs.back_to_list')) ?>
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><?= esc(lang('Admin.standard_costs.errors_heading')) ?></strong>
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
                <label for="sc_item_id" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.standard_costs.label_item')) ?></label>
                <select id="sc_item_id" name="item_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                    <?php
                    $typeMap = [
                        'JASA'          => lang('Admin.standard_costs.type_jasa'),
                        'QC_CONSUMABLE' => lang('Admin.standard_costs.type_qc'),
                        'RM'            => lang('Admin.standard_costs.type_rm'),
                    ];
                    $renderOption = static function (array $item) use ($selectedItemId, $typeMap): void {
                        $id        = (string) $item['id'];
                        $type      = (string) ($item['item_type'] ?? '');
                        $unitCode  = (string) ($item['unit_code'] ?? '');
                        $unitName  = (string) ($item['unit_name'] ?? '');
                        $actCost   = $item['active_standard_cost'] ?? null;
                        $actDate   = (string) ($item['active_effective_date'] ?? '');
                        $typeText  = $typeMap[$type] ?? $typeMap['RM'];
                        ?>
                        <option value="<?= esc($id) ?>"
                                data-type="<?= esc($type, 'attr') ?>"
                                data-unit-code="<?= esc($unitCode, 'attr') ?>"
                                data-unit-name="<?= esc($unitName, 'attr') ?>"
                                data-active-cost="<?= esc($actCost !== null ? (string) $actCost : '', 'attr') ?>"
                                data-active-date="<?= esc($actDate, 'attr') ?>"
                                <?= $id === $selectedItemId ? 'selected' : '' ?>>
                            <?= esc((string) $item['code'] . ' - ' . (string) $item['name'] . ' (' . $typeText . ', ' . $unitCode . ')') ?>
                        </option>
                        <?php
                    };
                    ?>
                    <?php if ($rmItems !== []): ?>
                        <optgroup label="<?= esc(lang('Admin.standard_costs.type_rm'), 'attr') ?>">
                            <?php foreach ($rmItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($jasaItems !== []): ?>
                        <optgroup label="<?= esc(lang('Admin.standard_costs.type_jasa'), 'attr') ?>">
                            <?php foreach ($jasaItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if ($qcItems !== []): ?>
                        <optgroup label="<?= esc(lang('Admin.standard_costs.type_qc'), 'attr') ?>">
                            <?php foreach ($qcItems as $item): $renderOption($item); endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="item_id" value="<?= esc($selectedItemId) ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="sc_type_unit_display" class="form-label jfn-label"><?= esc(lang('Admin.standard_costs.label_type_unit')) ?></label>
                <input type="text" id="sc_type_unit_display" class="form-control" readonly value="">
            </div>

            <div class="col-md-6">
                <label for="sc_standard_cost" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.standard_costs.label_cost_per_unit')) ?></label>
                <div class="input-group">
                    <span class="input-group-text fw-semibold">Rp</span>
                    <input type="number"
                           step="0.01" data-d3-decimals="2"
                           min="0.01" max="9999999999999.99"
                           data-d3-message="<?= esc(lang('Admin.standard_costs.val_cost_nonzero'), 'attr') ?>"
                           id="sc_standard_cost"
                           name="standard_cost"
                           class="form-control jfn-num fw-semibold"
                           value="<?= esc($costValue) ?>"
                           required>
                    <span class="input-group-text jfn-mono" id="sc_unit_suffix">/ -</span>
                </div>
            </div>

            <div class="col-md-6">
                <label for="sc_effective_date" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.standard_costs.label_effective_date')) ?></label>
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
                    <span class="text-muted"><?= esc(lang('Admin.standard_costs.cmp_active_cost')) ?> <strong class="text-dark jfn-num" id="cmpActiveCost">-</strong></span>
                    <span class="text-muted d-none d-sm-inline">|</span>
                    <span class="text-muted"><?= esc(lang('Admin.standard_costs.cmp_effective')) ?> <strong class="text-dark jfn-num" id="cmpActiveDate">-</strong></span>
                </div>
                <div class="small text-muted"><?= esc(lang('Admin.standard_costs.footer_note')) ?></div>
            </div>
        </div>

        <!-- Active Toggle Box -->
        <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-semibold"><?= esc(lang('Admin.standard_costs.switch_active_title')) ?></div>
                <div class="jfn-caption">
                    <?= esc($lockToggleOn ? lang('Admin.standard_costs.switch_active_locked') : lang('Admin.standard_costs.switch_active_desc')) ?>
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
                    <?= esc($isActive ? lang('Admin.standard_costs.status_active') : lang('Admin.standard_costs.status_inactive')) ?>
                </span>
            </div>
        </div>

        <div class="jfn-card-footer">
            <a href="<?= site_url('master/standard-costs') ?>" class="btn-jfn-secondary"><?= esc(lang('Admin.standard_costs.btn_cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary" id="btnSaveStandardCost">
                <i class="bi bi-check2-circle"></i> <?= esc($isEdit ? lang('Admin.standard_costs.btn_save_edit') : lang('Admin.standard_costs.btn_save_create')) ?>
            </button>
        </div>
    </section>
</form>

<!-- Riwayat harga -->
<section class="jfn-card mt-3">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.standard_costs.modal_history_title')) ?></h2>
            <div class="jfn-caption" id="historyItemCaption"><?= esc(lang('Admin.standard_costs.history_selected_item')) ?></div>
        </div>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_effective')) ?></th>
                    <th scope="col" class="jfn-num"><?= esc(lang('Admin.standard_costs.col_cost_short')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_updated')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_status')) ?></th>
                </tr>
            </thead>
            <tbody id="itemHistoryBody">
                <tr><td colspan="4"><div class="d3-skeleton" role="status" aria-label="<?= esc(lang('Admin.standard_costs.loading_history'), 'attr') ?>"><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div></div></td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
window.SC_I18N = <?= json_encode([
    'status_active'   => lang('Admin.standard_costs.status_active'),
    'status_inactive' => lang('Admin.standard_costs.status_inactive'),
    'empty_history'   => lang('Admin.standard_costs.empty_history_item'),
    'load_error'      => lang('Admin.standard_costs.history_load_error'),
    'by_actor'        => lang('Admin.standard_costs.by_actor', ['actor' => '__ACTOR__']),
    'type_rm'         => lang('Admin.standard_costs.type_rm'),
    'type_jasa'       => lang('Admin.standard_costs.type_jasa'),
    'type_qc'         => lang('Admin.standard_costs.type_qc'),
    'no_active_rate'  => lang('Admin.standard_costs.no_active_rate'),
    'history_for'     => lang('Admin.standard_costs.history_caption_for', ['item' => '__ITEM__']),
    'saved'           => lang('Admin.standard_costs.flash_created'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-form.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?php $this->endSection(); ?>
