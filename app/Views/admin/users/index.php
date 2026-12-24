<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, int> $stats
 * @var array<string, string> $filters
 * @var array<int, array<string, mixed>> $roles
 * @var array<int, array<string, mixed>> $users
 */
$stats   = $stats ?? ['total' => 0, 'mfa_active' => 0, 'totp_active' => 0, 'pending_pin' => 0, 'locked' => 0];
$filters = $filters ?? ['q' => '', 'role_id' => '', 'status' => ''];
$roles   = $roles ?? [];
$users   = $users ?? [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.users.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.users.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/users') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('admin/users/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.users.add_btn')) ?>
        </a>
    </div>
</div>

<?php if ($codes = session()->getFlashdata('new_recovery_codes')): ?>
    <div class="jfn-alert jfn-alert-warning">
        <div>
            <strong><i class="bi bi-key-fill me-1"></i> <?= esc(lang('Admin.users.recovery_codes_banner')) ?></strong>
            <div class="mt-2 d-flex flex-wrap gap-2">
                <?php foreach ($codes as $code): ?>
                    <span class="jfn-doc-pill jfn-doc-code"><?= esc($code) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.users.kpi_total_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.users.kpi_accounts_unit', ['count' => (int) ($stats['total'] ?? 0)])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.users.kpi_total_caption')) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.users.kpi_mfa_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.users.kpi_mfa_value', ['mfa' => (int) ($stats['mfa_active'] ?? 0), 'totp' => (int) ($stats['totp_active'] ?? 0)])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.users.kpi_mfa_caption', ['count' => (int) ($stats['pending_pin'] ?? 0)])) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--red">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.users.kpi_locked_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.users.kpi_accounts_unit', ['count' => (int) ($stats['locked'] ?? 0)])) ?></div>
            <div><span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.users.kpi_locked_chip')) ?></span></div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/users') ?>" class="row g-2 mb-3">
        <div class="col-lg-5">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Admin.users.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-3">
            <select name="role_id" class="form-select">
                <option value=""><?= esc(lang('Admin.users.all_roles')) ?></option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= esc((string) $role['id']) ?>" <?= (string) $role['id'] === ($filters['role_id'] ?? '') ? 'selected' : '' ?>>
                        <?= esc(ui_role_label((string) ($role['code'] ?? ''), (string) $role['name'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3">
            <select name="status" class="form-select">
                <option value=""><?= esc(lang('Admin.users.filter_status_all')) ?></option>
                <option value="mfa_active" <?= $filters['status'] === 'mfa_active' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_mfa_active')) ?></option>
                <option value="totp_active" <?= $filters['status'] === 'totp_active' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_totp_active')) ?></option>
                <option value="totp_inactive" <?= $filters['status'] === 'totp_inactive' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_totp_inactive')) ?></option>
                <option value="pending_pin" <?= $filters['status'] === 'pending_pin' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_pending_pin')) ?></option>
                <option value="locked" <?= $filters['status'] === 'locked' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_locked')) ?></option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_active')) ?></option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Admin.users.filter_inactive')) ?></option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Common.actions.filter')) ?></button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Admin.users.col_name')) ?></th>
                    <th><?= esc(lang('Admin.users.col_username')) ?></th>
                    <th><?= esc(lang('Admin.users.col_email')) ?></th>
                    <th><?= esc(lang('Admin.users.col_role')) ?></th>
                    <th><?= esc(lang('Admin.users.col_mfa')) ?></th>
                    <th><?= esc(lang('Admin.users.col_login')) ?></th>
                    <th><?= esc(lang('Admin.users.col_status')) ?></th>
                    <th class="text-end"><?= esc(lang('Admin.users.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="8" class="jfn-empty-state"><?= esc(lang('Admin.users.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <?php
                        $isLocked = ! empty($u['locked_until']) && strtotime($u['locked_until']) > time();
                        $hasPin   = ! empty($u['has_pin']);
                        $hasTotp  = ! empty($u['totp_enabled_at']);
                        ?>
                        <tr class="<?= $isLocked ? 'is-danger-row' : '' ?>">
                            <td class="fw-semibold"><?= esc((string) $u['full_name']) ?></td>
                            <td><span class="jfn-mono"><?= esc((string) $u['username']) ?></span></td>
                            <td><?= esc((string) $u['email']) ?></td>
                            <td><?= esc(ui_role_label((string) ($u['role_code'] ?? ''), (string) $u['role_name'])) ?></td>
                            <td>
                                <?php if ($isLocked): ?>
                                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.users.badge_locked')) ?></span>
                                <?php elseif (! $u['mfa_enabled']): ?>
                                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.users.badge_pending_pin')) ?></span>
                                <?php elseif ($hasPin && $hasTotp): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.users.badge_pin_totp')) ?></span>
                                <?php elseif ($hasTotp): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.users.badge_totp_active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Admin.users.badge_pin_active')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-mono jfn-nowrap">
                                <?= formatDisplayWib(! empty($u['last_login_at']) ? (string) $u['last_login_at'] : null, 'd/m/Y H:i', '—') ?>
                            </td>
                            <td>
                                <?php if ($isLocked): ?>
                                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.users.badge_locked')) ?></span>
                                    <div class="jfn-caption text-danger mt-1"><?= esc(lang('Admin.users.failed_until', ['count' => (int) ($u['failed_login_count'] ?? 0), 'time' => formatDisplayWib((string) $u['locked_until'], 'H:i', '—')])) ?></div>
                                <?php elseif ($u['is_active']): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.status.active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.status.inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <?php if ($isLocked): ?>
                                        <form method="post" action="<?= site_url('admin/users/' . $u['id'] . '/unlock') ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                                                <i class="bi bi-unlock"></i> <?= esc(lang('Auth.lock_screen.unlock_btn')) ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="<?= site_url('admin/users/' . $u['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.edit')) ?></a>

                                    <form method="post" action="<?= site_url('admin/users/' . $u['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                        data-confirm-title="<?= esc($u['is_active'] ? lang('Common.actions.deactivate') : lang('Common.actions.activate'), 'attr') ?>"
                                        data-confirm-msg="<?= esc($u['is_active'] ? lang('Admin.users.confirm_deactivate') : lang('Admin.users.confirm_activate'), 'attr') ?>">
                                        <?= csrf_field() ?>
                                        <?php if ($u['is_active']): ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Common.actions.deactivate')) ?></button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.activate')) ?></button>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const ok = await JfnERP.confirm({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirmMsg,
                confirmText: <?= json_encode(lang('Admin.common.confirm_continue')) ?>,
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>