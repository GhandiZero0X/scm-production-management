<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $role
 * @var array<int, int> $assignedIds
 * @var int $totalPerms
 * @var array<string, array<string, mixed>> $grouped
 */
$role        = $role ?? ['id' => 0, 'name' => '', 'code' => '', 'description' => '-'];
$assignedIds = $assignedIds ?? [];
$totalPerms  = $totalPerms ?? 0;
$grouped     = $grouped ?? [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <h1 class="jfn-h1"><?= esc(lang('Admin.roles.permissions_title', ['role' => ui_role_label((string) ($role['code'] ?? ''), (string) ($role['name'] ?? ''))])) ?></h1>
        <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($role['code'] ?? '')) ?></span>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Common.actions.back')) ?>
        </a>
    </div>
</div>

<form method="post" action="<?= site_url('admin/roles/' . ($role['id'] ?? 0) . '/permissions') ?>" data-jfn-lock-submit>
    <?= csrf_field() ?>

    <div class="jfn-card mb-3">
        <h2 class="jfn-h3 mb-3"><?= esc(lang('Admin.roles.title')) ?></h2>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label jfn-label"><?= esc(lang('Admin.roles.col_role_name')) ?></label>
                <input type="text" class="form-control" value="<?= esc((string) ($role['name'] ?? '')) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label jfn-label"><?= esc(lang('Admin.roles.col_role_code')) ?></label>
                <input type="text" class="form-control jfn-mono" value="<?= esc((string) ($role['code'] ?? '')) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label jfn-label"><?= esc(lang('Common.labels.description')) ?></label>
                <input type="text" class="form-control" value="<?= esc((string) ($role['description'] ?? '-')) ?>" readonly>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="permSearchInput" class="form-control form-control-sm" style="width: 260px;" placeholder="<?= esc(lang('Admin.roles.search_perm_ph'), 'attr') ?>">
                <span class="jfn-chip jfn-chip-amber" id="selectedCountBadge">
                    <?= count($assignedIds) ?> / <?= $totalPerms ?>
                </span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnSelectAllPerms"><?= esc(lang('Common.actions.select_all')) ?></button>
                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnClearAllPerms"><?= esc(lang('Common.actions.clear_all')) ?></button>
            </div>
        </div>
    </div>

    <?php foreach ($grouped as $domainCode => $group): ?>
        <div class="jfn-card mb-3 js-perm-group" data-domain="<?= esc((string) $domainCode) ?>">
            <div class="jfn-card-header">
                <div class="d-flex align-items-center gap-2">
                    <h3 class="jfn-h3"><?= esc((string) ($group['label'] ?? '')) ?></h3>
                    <span class="jfn-chip jfn-chip-green js-group-counter"><?= esc(lang('Admin.roles.group_selected_count', ['checked' => 0, 'total' => count($group['items'])])) ?></span>
                </div>
                <label class="form-check m-0 d-flex align-items-center gap-2" style="cursor:pointer;">
                    <input type="checkbox" class="form-check-input js-group-select-all">
                    <span class="fw-semibold small"><?= esc(lang('Common.actions.select_all')) ?></span>
                </label>
            </div>

            <div class="row g-2">
                <?php foreach ($group['items'] as $perm): ?>
                    <?php
                    $permId          = (int) ($perm['id'] ?? 0);
                    $permCode        = (string) ($perm['code'] ?? '');
                    $permDesc        = (string) ($perm['description'] ?? '');
                    $isAdminRole     = (bool) ($isAdminMasterRole ?? ((string) ($role['code'] ?? '') === 'admin_master'));
                    $isForbidden     = $isAdminRole
                        && ($permCode === 'd3.ppic.manage' || preg_match('/^d3\.bom\.(create|update|write|manage|delete)$/', $permCode) === 1);
                    $isLockedActive  = $isAdminRole
                        && $permCode === \Modules\Core\Services\RolePermissionService::ADMIN_REQUIRED_PERMISSION;
                    $checked         = $isLockedActive || (! $isForbidden && in_array($permId, $assignedIds, true));
                    $cardStateClass  = $isLockedActive
                        ? 'is-locked'
                        : ($isForbidden ? 'is-disabled' : ($checked ? 'is-selected' : ''));
                    ?>
                    <div class="col-md-4 js-perm-card-wrap" data-search="<?= esc(strtolower($permCode . ' ' . $permDesc), 'attr') ?>">
                        <label class="h-100 jfn-perm-card js-perm-card <?= esc($cardStateClass, 'attr') ?>">
                            <div class="d-flex align-items-start gap-2">
                                <?php if ($isLockedActive): ?>
                                    <input type="hidden" name="permission_ids[]" value="<?= esc((string) $permId, 'attr') ?>">
                                    <input type="checkbox" class="form-check-input mt-1 js-perm-checkbox js-perm-locked" checked disabled>
                                <?php else: ?>
                                    <input type="checkbox" class="form-check-input mt-1 js-perm-checkbox"
                                        name="permission_ids[]" value="<?= esc((string) $permId, 'attr') ?>"
                                        <?= $checked ? 'checked' : '' ?> <?= $isForbidden ? 'disabled' : '' ?>>
                                <?php endif; ?>
                                <div>
                                    <div class="fw-semibold">
                                        <?= esc($permDesc) ?>
                                        <?php if ($isLockedActive): ?>
                                            <span class="jfn-chip jfn-chip-green ms-1"><?= esc(lang('Admin.roles.admin_required_badge')) ?></span>
                                        <?php elseif ($isForbidden): ?>
                                            <span class="jfn-chip jfn-chip-gray ms-1"><?= esc(lang('Admin.roles.ppic_only_badge')) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="jfn-mono jfn-perm-code mt-1"><?= esc($permCode) ?></div>
                                </div>
                            </div>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="jfn-card">
        <div class="jfn-card-footer jfn-card-footer--between m-0 pt-0 border-0">
            <span class="jfn-caption"><?= esc(lang('Admin.roles.save_note')) ?></span>
            <div class="d-flex gap-2">
                <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
                <button type="submit" class="btn-jfn-primary"><?= esc(lang('Admin.roles.save_btn_full')) ?></button>
            </div>
        </div>
    </div>
</form>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    (function() {
        const totalPerms = <?= (int) $totalPerms ?>;
        const globalBadge = document.getElementById('selectedCountBadge');
        const groupCounterTpl = <?= json_encode(lang('Admin.roles.group_selected_count')) ?>;
        const globalCounterTpl = <?= json_encode(lang('Admin.roles.global_selected_count')) ?>;

        function refreshCounters() {
            let totalChecked = 0;
            document.querySelectorAll('.js-perm-group').forEach((group) => {
                const interactiveBoxes = group.querySelectorAll('.js-perm-checkbox:not(:disabled)');
                const lockedBoxes = group.querySelectorAll('.js-perm-checkbox.js-perm-locked');
                const checkedInteractive = group.querySelectorAll('.js-perm-checkbox:checked:not(:disabled)');
                const groupSelected = checkedInteractive.length + lockedBoxes.length;
                const groupSelectableTotal = interactiveBoxes.length + lockedBoxes.length;
                totalChecked += groupSelected;

                group.querySelector('.js-group-counter').textContent = groupCounterTpl
                    .replace('{checked}', String(groupSelected))
                    .replace('{total}', String(groupSelectableTotal));
                const groupToggle = group.querySelector('.js-group-select-all');
                groupToggle.checked = interactiveBoxes.length > 0 && checkedInteractive.length === interactiveBoxes.length;
                groupToggle.disabled = interactiveBoxes.length === 0;

                interactiveBoxes.forEach((cb) => {
                    const card = cb.closest('.js-perm-card');
                    card.classList.toggle('is-selected', cb.checked);
                });
            });
            globalBadge.textContent = globalCounterTpl
                .replace('{checked}', String(totalChecked))
                .replace('{total}', String(totalPerms));
        }

        document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => cb.addEventListener('change', refreshCounters));

        document.querySelectorAll('.js-group-select-all').forEach((toggle) => {
            toggle.addEventListener('change', function() {
                const group = this.closest('.js-perm-group');
                group.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => {
                    cb.checked = this.checked;
                });
                refreshCounters();
            });
        });

        document.getElementById('btnSelectAllPerms').addEventListener('click', () => {
            document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => (cb.checked = true));
            refreshCounters();
        });

        document.getElementById('btnClearAllPerms').addEventListener('click', () => {
            document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => (cb.checked = false));
            refreshCounters();
        });

        document.getElementById('permSearchInput').addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.js-perm-card-wrap').forEach((wrap) => {
                wrap.style.display = wrap.dataset.search.includes(q) ? '' : 'none';
            });
        });

        refreshCounters();
    })();
</script>
<?php $this->endSection(); ?>