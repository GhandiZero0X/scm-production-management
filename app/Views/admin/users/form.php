<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $user
 * @var array<int, array<string, mixed>> $roles
 */
$mode   = $mode ?? 'create';
$user   = $user ?? null;
$roles  = $roles ?? [];
$isEdit = ($mode === 'edit' && is_array($user));
$errors = session()->getFlashdata('errors');
$errors = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/users/' . ($user['id'] ?? 0))
    : site_url('admin/users');

$oldFullName = (string) old('full_name', $user['full_name'] ?? '');
$oldUsername = (string) old('username', $user['username'] ?? '');
$oldEmail    = (string) old('email', $user['email'] ?? '');
$oldRoleId   = (string) old('role_id', (string) ($user['role_id'] ?? ''));
$oldIsActive = old('is_active') !== null
    ? in_array(strtolower(trim((string) old('is_active'))), ['1', 't', 'true', 'y', 'yes', 'on'], true)
    : (is_bool($user['is_active'] ?? null)
        ? (bool) $user['is_active']
        : in_array(strtolower(trim((string) ($user['is_active'] ?? '1'))), ['1', 't', 'true', 'y', 'yes', 'on'], true));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.users.edit_title') : lang('Admin.users.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc($isEdit ? lang('Admin.users.edit_subtitle') : lang('Admin.users.create_subtitle')) ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/users') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Admin.common.back_to_list')) ?>
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><i class="bi bi-exclamation-triangle-fill me-1"></i> <?= esc(lang('Admin.common.check_form_errors')) ?></strong>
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
                <label for="full_name" class="form-label jfn-label"><?= esc(lang('Admin.users.label_full_name')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="full_name" name="full_name"
                    class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldFullName) ?>" maxlength="100" required
                    placeholder="<?= esc(lang('Admin.users.ph_full_name'), 'attr') ?>">
                <?php if (isset($errors['full_name'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['full_name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="username" class="form-label jfn-label"><?= esc(lang('Admin.users.label_username')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="username" name="username"
                    class="form-control jfn-mono <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldUsername) ?>" minlength="4" maxlength="50"
                    <?= $isEdit ? 'readonly' : 'required' ?>
                    placeholder="<?= esc(lang('Admin.users.ph_username'), 'attr') ?>">
                <?php if ($isEdit): ?>
                    <div class="form-text"><?= esc(lang('Admin.users.username_readonly_hint')) ?></div>
                <?php endif; ?>
                <?php if (isset($errors['username'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['username']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label jfn-label"><?= esc(lang('Admin.users.label_email')) ?> <span class="text-danger">*</span></label>
                <input type="email" id="email" name="email"
                    class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldEmail) ?>" maxlength="120" required
                    placeholder="<?= esc(lang('Admin.users.ph_email'), 'attr') ?>">
                <?php if (isset($errors['email'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="role_id" class="form-label jfn-label"><?= esc(lang('Admin.users.label_role')) ?> <span class="text-danger">*</span></label>
                <select id="role_id" name="role_id"
                    class="form-select <?= isset($errors['role_id']) ? 'is-invalid' : '' ?>" required>
                    <option value=""><?= esc(lang('Admin.users.ph_select_role')) ?></option>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= esc((string) ($role['id'] ?? '')) ?>" <?= (string) ($role['id'] ?? '') === $oldRoleId ? 'selected' : '' ?>>
                            <?= esc(ui_role_label((string) ($role['code'] ?? ''), (string) ($role['name'] ?? ''))) ?> (<?= esc((string) ($role['code'] ?? '')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['role_id'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['role_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="password" class="form-label jfn-label">
                    <?= esc(lang('Admin.users.label_password')) ?> <?= $isEdit ? '<span class="text-muted fw-normal">' . esc(lang('Admin.users.password_optional_note')) . '</span>' : '<span class="text-danger">*</span>' ?>
                </label>
                <input type="password" id="password" name="password"
                    class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                    minlength="8" <?= $isEdit ? '' : 'required' ?>
                    placeholder="<?= esc(lang('Admin.users.ph_password'), 'attr') ?>">
                <?php if (isset($errors['password'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['password']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="password_confirm" class="form-label jfn-label">
                    <?= esc(lang('Admin.users.label_password_confirm')) ?> <?= $isEdit ? '' : '<span class="text-danger">*</span>' ?>
                </label>
                <input type="password" id="password_confirm" name="password_confirm"
                    class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>"
                    minlength="8" <?= $isEdit ? '' : 'required' ?>
                    placeholder="<?= esc(lang('Admin.users.ph_password_confirm'), 'attr') ?>">
                <?php if (isset($errors['password_confirm'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['password_confirm']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                        <?= $oldIsActive ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="is_active"><?= esc(lang('Admin.users.label_is_active')) ?></label>
                </div>
            </div>

            <?php if (! $isEdit): ?>
                <div class="col-12">
                    <div class="jfn-alert jfn-alert-info mb-0">
                        <div>
                            <strong><i class="bi bi-shield-lock me-1"></i> <?= esc(lang('Admin.users.first_login_info_title')) ?></strong>
                            <?= esc(lang('Admin.users.first_login_info_desc')) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="jfn-card-footer jfn-card-footer--end mt-4 pt-3 border-top d-flex justify-content-end gap-2">
            <a href="<?= site_url('admin/users') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
            <button type="submit" class="btn-jfn-primary">
                <i class="bi bi-check-lg"></i> <?= esc($isEdit ? lang('Admin.users.save_edit_btn') : lang('Admin.users.save_create_btn')) ?>
            </button>
        </div>
    </form>
</div>

<?php if ($isEdit): ?>
    <?php
    $hasPin              = ! empty($user['has_pin']);
    $totpActive          = ! empty($user['totp_enabled_at']);
    $isLocked            = ! empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time();
    $failedCount         = (int) ($user['failed_login_count'] ?? 0);
    $targetIsAdminMaster = ((string) ($user['role_code'] ?? '')) === 'admin_master';
    $activeRecoveryCodes = (int) ($activeRecoveryCodes ?? 0);
    $newRecoveryCodes    = session()->getFlashdata('new_recovery_codes');
    $newRecoveryCodes    = is_array($newRecoveryCodes) ? $newRecoveryCodes : [];
    ?>
    <div class="jfn-info-card mt-3">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><?= esc($targetIsAdminMaster ? lang('Admin.users.sec_heading_admin') : lang('Admin.users.sec_heading')) ?></h2>
            <?php if ($isLocked): ?>
                <span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.users.badge_temp_locked')) ?></span>
            <?php elseif (! empty($user['mfa_enabled'])): ?>
                <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.users.filter_mfa_active')) ?></span>
            <?php else: ?>
                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.users.badge_waiting_onboarding')) ?></span>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label"><?= esc(lang('Common.settings.pin_heading')) ?></span>
                        <?php if ($hasPin): ?>
                            <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.settings.pin_status_set')) ?></span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Common.settings.pin_status_unset')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption">
                        <?= esc(lang('Admin.users.pin_set_time')) ?> <span class="jfn-mono"><?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?></span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label">Authenticator (TOTP)</span>
                        <?php if ($totpActive): ?>
                            <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.settings.totp_active')) ?></span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.settings.totp_inactive')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption mb-2">
                        <?= esc(lang('Admin.users.totp_activated_at')) ?> <span class="jfn-mono"><?= $totpActive ? formatDisplayWib((string) $user['totp_enabled_at'], 'd/m/Y H:i', '—') : '—' ?></span>
                    </div>
                    <?php if ($totpActive): ?>
                        <form method="post" action="<?= site_url('master/users/' . ($user['id'] ?? 0) . '/reset-totp') ?>" class="d-inline js-confirm-form"
                            data-confirm-title="<?= esc(lang('Admin.users.reset_totp_title'), 'attr') ?>"
                            data-confirm-msg="<?= esc(lang('Admin.users.reset_totp_msg', ['username' => (string) ($user['username'] ?? '')]), 'attr') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">
                                <i class="bi bi-arrow-counterclockwise"></i> <?= esc(lang('Admin.users.reset_totp_btn')) ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Admin.users.reset_totp_btn')) ?></button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label"><?= esc(lang('Admin.users.lockout_label')) ?></span>
                        <?php if ($isLocked): ?>
                            <span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.users.badge_locked')) ?></span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.users.status_normal')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption mb-2">
                        <?= esc(lang('Admin.users.failed_login_recorded')) ?> <span class="jfn-mono"><?= esc((string) $failedCount) ?>x</span>
                        <?php if ($isLocked): ?>
                            &bull; <?= esc(lang('Admin.users.until_prefix')) ?> <span class="jfn-mono"><?= formatDisplayWib((string) $user['locked_until'], 'H:i', '—') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isLocked || $failedCount > 0): ?>
                        <form method="post" action="<?= site_url('admin/users/' . ($user['id'] ?? 0) . '/unlock') ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                                <i class="bi bi-unlock"></i> <?= esc(lang('Admin.users.unlock_reset_btn')) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($targetIsAdminMaster): ?>
            <div class="p-3 rounded border mt-3" style="background: var(--jfn-surface-subtle);">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <span class="jfn-kv-label"><?= esc(lang('Admin.users.recovery_admin_label')) ?></span>
                        <div class="jfn-caption"><?= esc(lang('Admin.users.recovery_remaining', ['count' => $activeRecoveryCodes])) ?></div>
                    </div>
                    <form method="post" action="<?= site_url('admin/users/' . ($user['id'] ?? 0) . '/regenerate-recovery-codes') ?>" class="d-inline js-confirm-form"
                        data-confirm-title="<?= esc(lang('Admin.users.regen_recovery_title'), 'attr') ?>"
                        data-confirm-msg="<?= esc(lang('Admin.users.regen_recovery_msg', ['username' => (string) ($user['username'] ?? '')]), 'attr') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                            <i class="bi bi-arrow-repeat"></i> <?= esc(lang('Admin.users.regen_recovery_btn')) ?>
                        </button>
                    </form>
                </div>

                <?php if ($newRecoveryCodes !== []): ?>
                    <div class="jfn-alert jfn-alert-warning mb-0 mt-2">
                        <div>
                            <strong><i class="bi bi-key-fill me-1"></i> <?= esc(lang('Admin.users.new_recovery_banner')) ?></strong>
                            <div class="mt-2 d-flex flex-wrap gap-2">
                                <?php foreach ($newRecoveryCodes as $rc): ?>
                                    <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $rc) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php if ($isEdit): ?>
<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const ok = await JfnERP.confirm({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirmMsg,
                confirmText: <?= json_encode(lang('Admin.users.reset_totp_confirm')) ?>,
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
<?php endif; ?>
