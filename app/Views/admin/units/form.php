<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $unit
 */
$mode   = $mode ?? 'create';
$unit   = $unit ?? null;
$isEdit = ($mode === 'edit' && is_array($unit));
$errors = session()->getFlashdata('errors');
$errors = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/units/' . ($unit['id'] ?? 0))
    : site_url('admin/units');

$oldCode = (string) old('code', $unit['code'] ?? '');
$oldName = (string) old('name', $unit['name'] ?? '');
$oldDesc = (string) old('description', $unit['description'] ?? '');
$oldActRaw = old('is_active') !== null ? old('is_active') : ($unit['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.units.edit_title') : lang('Admin.units.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.units.form_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/units') ?>" class="btn-jfn-secondary">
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
                <label for="code" class="form-label jfn-label"><?= esc(lang('Admin.units.label_code')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="code" name="code" class="form-control jfn-mono text-uppercase <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldCode) ?>" maxlength="20" required placeholder="<?= esc(lang('Admin.units.ph_code'), 'attr') ?>">
                <div class="form-text"><?= esc(lang('Admin.units.code_hint')) ?></div>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label"><?= esc(lang('Admin.units.label_name')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="60" required placeholder="<?= esc(lang('Admin.units.ph_name'), 'attr') ?>">
            </div>
            <div class="col-12">
                <label for="description" class="form-label jfn-label"><?= esc(lang('Admin.units.label_desc')) ?></label>
                <textarea id="description" name="description" rows="2" class="form-control" maxlength="255"
                    placeholder="<?= esc(lang('Admin.units.ph_desc'), 'attr') ?>"><?= esc($oldDesc) ?></textarea>
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fw-semibold"><?= esc(lang('Admin.units.status_title')) ?></div>
                        <div class="jfn-caption"><?= esc(lang('Admin.units.status_hint')) ?></div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?>>
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= site_url('admin/units') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary"><?= esc($isEdit ? lang('Common.actions.save_changes') : lang('Admin.units.save_create_btn')) ?></button>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
