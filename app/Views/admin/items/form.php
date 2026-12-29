<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $item
 * @var list<array<string, mixed>> $units
 * @var array<string, string> $nextCodes
 */
$mode      = $mode ?? 'create';
$item      = $item ?? null;
$units     = $units ?? [];
$nextCodes = $nextCodes ?? ['FG' => 'FG-0001', 'RM' => 'RM-0001', 'JASA' => 'JSA-0001', 'QC_CONSUMABLE' => 'QC-0001'];
$isEdit    = ($mode === 'edit' && is_array($item));
$errors    = session()->getFlashdata('errors');
$errors    = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/items/' . ($item['id'] ?? 0))
    : site_url('admin/items');

$oldType = (string) old('item_type', $item['item_type'] ?? 'FG');
$oldCode = (string) old('code', $item['code'] ?? ($nextCodes[$oldType] ?? 'FG-0001'));
$oldName = (string) old('name', $item['name'] ?? '');
$oldUnit = (string) old('unit_id', (string) ($item['unit_id'] ?? ''));
$oldShelfLife = (string) old('shelf_life_months', isset($item['shelf_life_months']) && $item['shelf_life_months'] !== null ? (string) $item['shelf_life_months'] : ($oldType === 'FG' ? '6' : ''));
$oldActRaw = old('is_active') !== null ? old('is_active') : ($item['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.items.edit_title') : lang('Admin.items.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.items.form_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/items') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Admin.common.back_to_list')) ?>
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><?= esc(lang('Admin.common.check_form_errors')) ?></strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= esc((string) $err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="jfn-card">
    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="item_type" class="form-label jfn-label"><?= esc(lang('Admin.items.label_type')) ?> <span class="text-danger">*</span></label>
                <select id="item_type" name="item_type" class="form-select" required>
                    <option value="FG" <?= $oldType === 'FG' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_fg_full')) ?></option>
                    <option value="RM" <?= $oldType === 'RM' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_rm_full')) ?></option>
                    <option value="QC_CONSUMABLE" <?= $oldType === 'QC_CONSUMABLE' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_qc_full')) ?></option>
                    <option value="JASA" <?= $oldType === 'JASA' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_jasa')) ?></option>
                </select>
                <div class="form-text"><?= esc(lang('Admin.items.type_hint')) ?></div>
            </div>
            <div class="col-md-6">
                <div class="d-flex justify-content-between align-items-center">
                    <label for="code" class="form-label jfn-label"><?= esc(lang('Admin.items.label_code')) ?></label>
                    <?php if (! $isEdit): ?><span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.common.auto_badge')) ?></span><?php endif; ?>
                </div>
                <input type="text" id="code" name="code" class="form-control jfn-mono" value="<?= esc($oldCode) ?>"
                    <?= $isEdit ? 'readonly' : '' ?> maxlength="30" placeholder="<?= esc(lang('Admin.items.ph_code_auto'), 'attr') ?>">
                <div class="form-text"><?= esc(lang('Admin.items.code_auto_hint')) ?></div>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label"><?= esc(lang('Admin.items.label_name')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="150" required placeholder="<?= esc(lang('Admin.items.ph_name'), 'attr') ?>">
            </div>
            <div class="col-md-6">
                <label for="unit_id" class="form-label jfn-label"><?= esc(lang('Admin.items.label_base_unit')) ?> <span class="text-danger">*</span></label>
                <select id="unit_id" name="unit_id" class="form-select <?= isset($errors['unit_id']) ? 'is-invalid' : '' ?>" required>
                    <option value=""><?= esc(lang('Admin.items.ph_select_base_unit')) ?></option>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= esc((string) $u['id']) ?>" <?= (string) $u['id'] === $oldUnit ? 'selected' : '' ?>>
                            <?= esc((string) $u['code']) ?> &mdash; <?= esc((string) $u['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text"><?= esc(lang('Admin.items.base_unit_hint')) ?></div>
            </div>
            <div class="col-md-6 <?= $oldType === 'FG' ? '' : 'd-none' ?>" id="fgShelfLifeGroup">
                <label for="shelf_life_months" class="form-label jfn-label"><?= esc(lang('Admin.items.label_shelf_life')) ?> <span class="text-danger">*</span></label>
                <div class="input-group">
                    <input type="number" id="shelf_life_months" name="shelf_life_months"
                        class="form-control <?= isset($errors['shelf_life_months']) ? 'is-invalid' : '' ?>"
                        value="<?= esc($oldType === 'FG' ? ($oldShelfLife !== '' ? $oldShelfLife : '6') : '') ?>"
                        min="1" max="120" step="1"
                        <?= $oldType === 'FG' ? 'required' : 'disabled' ?>>
                    <span class="input-group-text"><?= esc(lang('Admin.items.shelf_life_unit_suffix')) ?></span>
                </div>
                <div class="form-text"><?= esc(lang('Admin.items.shelf_life_hint')) ?></div>
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-semibold"><?= esc(lang('Admin.items.status_title')) ?></div>
                        <div class="jfn-caption"><?= esc(lang('Admin.items.status_hint')) ?></div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="jfn-alert jfn-alert-info mb-0">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <?= esc(lang('Admin.items.form_info_banner')) ?>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= site_url('admin/items') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary"><?= esc($isEdit ? lang('Common.actions.save_changes') : lang('Admin.items.save_create_btn')) ?></button>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function() {
        const isEdit = <?= json_encode($isEdit) ?>;
        const nextCodes = <?= json_encode($nextCodes) ?>;
        const typeSelect = document.getElementById('item_type');
        const codeInput = document.getElementById('code');
        const shelfGroup = document.getElementById('fgShelfLifeGroup');
        const shelfInput = document.getElementById('shelf_life_months');
        let userEditedCode = false;

        if (!isEdit && codeInput) {
            codeInput.addEventListener('input', () => {
                userEditedCode = codeInput.value.trim() !== '';
            });
        }

        function syncFgFields() {
            const isFg = typeSelect && typeSelect.value === 'FG';
            if (shelfGroup) {
                shelfGroup.classList.toggle('d-none', !isFg);
            }
            if (shelfInput) {
                shelfInput.disabled = !isFg;
                shelfInput.required = isFg;
                if (isFg && shelfInput.value.trim() === '') {
                    shelfInput.value = '6';
                }
            }
            if (!isEdit && !userEditedCode && codeInput && typeSelect && nextCodes[typeSelect.value]) {
                codeInput.value = nextCodes[typeSelect.value];
            }
        }

        if (typeSelect) {
            typeSelect.addEventListener('change', syncFgFields);
        }
        syncFgFields();
    })();
</script>
<?php $this->endSection(); ?>
