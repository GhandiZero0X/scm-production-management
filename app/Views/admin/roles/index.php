<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, string> $filters
 * @var array<int, array<string, mixed>> $roles
 * @var int $totalPermissions
 * @var list<string> $coreRoleCodes
 */
$filters          = $filters ?? ['q' => ''];
$roles            = $roles ?? [];
$totalPermissions = $totalPermissions ?? 0;
$coreRoleCodes    = $coreRoleCodes ?? \Modules\Core\Services\RolePermissionService::SYSTEM_CORE_ROLE_CODES;
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.roles.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.roles.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/roles') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('admin/roles/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.roles.add_btn')) ?>
        </a>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/roles') ?>" class="row g-2 mb-3">
        <div class="col-lg-11">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Admin.roles.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Common.actions.search')) ?></button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Admin.roles.col_role_code')) ?></th>
                    <th><?= esc(lang('Admin.roles.col_role_name')) ?></th>
                    <th><?= esc(lang('Common.labels.description')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Admin.roles.col_user_count')) ?></th>
                    <th><?= esc(lang('Admin.roles.col_perm_count')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($roles === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state"><?= esc(lang('Admin.roles.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($roles as $r): ?>
                        <?php
                        $roleId     = (int) ($r['id'] ?? 0);
                        $roleCode   = (string) ($r['code'] ?? '');
                        $roleName   = ui_role_label($roleCode, (string) ($r['name'] ?? ''));
                        $roleDesc   = trim((string) ($r['description'] ?? ''));
                        $userCount  = (int) ($r['user_count'] ?? 0);
                        $permCount  = (int) ($r['perm_count'] ?? 0);
                        $isCoreRole = in_array(strtolower($roleCode), $coreRoleCodes, true);
                        $canDelete  = ! $isCoreRole && $userCount === 0;
                        $deleteTip  = $isCoreRole
                            ? lang('Admin.roles.delete_tip_core')
                            : ($userCount > 0 ? lang('Admin.roles.delete_tip_used', ['count' => $userCount]) : lang('Admin.roles.delete_tip_custom'));
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc($roleCode) ?></span>
                                <?php if ($isCoreRole): ?>
                                    <span class="jfn-chip jfn-chip-bluegray ms-1"><?= esc(lang('Admin.roles.badge_core')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-blue ms-1"><?= esc(lang('Admin.roles.badge_custom')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= esc($roleName) ?></td>
                            <td><?= esc($roleDesc !== '' ? $roleDesc : '—') ?></td>
                            <td class="jfn-num"><?= esc((string) $userCount) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.roles.perm_count_unit', ['count' => $permCount, 'total' => $totalPermissions])) ?></span>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= site_url('admin/roles/' . $roleId . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                        <?= esc(lang('Common.actions.edit')) ?>
                                    </a>
                                    <?php if ($canDelete): ?>
                                        <form method="post" action="<?= site_url('admin/roles/' . $roleId . '/delete') ?>" class="d-inline js-confirm-delete-role"
                                            data-confirm-title="<?= esc(lang('Admin.roles.confirm_delete_title'), 'attr') ?>"
                                            data-confirm-msg="<?= esc(lang('Admin.roles.confirm_delete_msg', ['name' => $roleName, 'code' => $roleCode]), 'attr') ?>">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Common.actions.delete')) ?></button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" disabled title="<?= esc($deleteTip, 'attr') ?>">
                                            <?= esc(lang('Common.actions.delete')) ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="jfn-caption mt-3"><?= esc(lang('Admin.roles.showing_count', ['count' => count($roles)])) ?></div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-delete-role').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (window.JfnERP && typeof window.JfnERP.confirm === 'function') {
                const ok = await window.JfnERP.confirm({
                    title: form.dataset.confirmTitle || <?= json_encode(lang('Admin.roles.confirm_delete_title')) ?>,
                    message: form.dataset.confirmMsg || <?= json_encode(lang('Common.confirm.default_message')) ?>,
                    confirmText: <?= json_encode(lang('Admin.roles.confirm_delete_ok')) ?>,
                    variant: 'danger'
                });
                if (ok) form.submit();
            } else if (window.confirm(form.dataset.confirmMsg || <?= json_encode(lang('Common.confirm.default_message')) ?>)) {
                form.submit();
            }
        });
    });
</script>
<?php $this->endSection(); ?>
