<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $role
 * @var bool $isCoreRole
 * @var bool $isAdminMasterRole
 * @var array<string, array{label: string, items: list<array<string, mixed>>}> $grouped
 * @var list<int> $assignedIds
 * @var int $totalPerms
 */
$mode              = $mode ?? 'create';
$role              = $role ?? null;
$isEdit            = ($mode === 'edit' && is_array($role));
$isCoreRole        = (bool) ($isCoreRole ?? false);
$isAdminMasterRole = (bool) ($isAdminMasterRole ?? false);
$grouped           = $grouped ?? [];
$assignedIds       = $assignedIds ?? [];
$totalPerms        = (int) ($totalPerms ?? 0);

$errors = session()->getFlashdata('errors');
$errors = is_array($errors) ? $errors : [];

$actionUrl = $isEdit
    ? site_url('admin/roles/' . (int) ($role['id'] ?? 0))
    : site_url('admin/roles');

$oldCode = $isCoreRole
    ? (string) ($role['code'] ?? '')
    : (string) old('code', (string) ($role['code'] ?? ''));
$oldName = (string) old('name', (string) ($role['name'] ?? ''));
$oldDesc = (string) old('description', (string) ($role['description'] ?? ''));

$oldPermInput = old('permission_ids');
$selectedIds  = is_array($oldPermInput)
    ? array_values(array_unique(array_map('intval', $oldPermInput)))
    : array_values(array_unique(array_map('intval', $assignedIds)));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="jfn-h1"><?= esc($isEdit ? lang('Admin.roles.edit_title') : lang('Admin.roles.create_title')) ?></h1>
            <?php if ($isEdit && ! empty($role['code'])): ?>
                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $role['code']) ?></span>
            <?php endif; ?>
            <?php if ($isCoreRole): ?>
                <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Admin.roles.badge_core_full')) ?></span>
            <?php elseif ($isEdit): ?>
                <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Admin.roles.badge_custom_full')) ?></span>
            <?php endif; ?>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc($isEdit ? lang('Admin.roles.edit_subtitle') : lang('Admin.roles.create_subtitle')) ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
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

<form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit>
    <?= csrf_field() ?>

    <div class="jfn-card mb-3">
        <h2 class="jfn-h3 mb-3"><?= esc(lang('Admin.roles.identity_title')) ?></h2>

        <?php if ($isCoreRole): ?>
            <div class="jfn-alert jfn-alert-info mb-3">
                <div>
                    <strong><?= esc(lang('Admin.roles.core_protection_title')) ?></strong>
                    <?= esc(lang('Admin.roles.core_protection_desc')) ?>
                    <?php if ($isAdminMasterRole): ?>
                        <?= esc(lang('Admin.roles.admin_lock_note')) ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="code" class="form-label jfn-label"><?= esc(lang('Admin.roles.col_role_code')) ?> <span class="text-danger">*</span></label>
                <input
                    type="text"
                    id="code"
                    name="code"
                    class="form-control jfn-mono <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldCode) ?>"
                    maxlength="30"
                    pattern="[a-z0-9_]+"
                    <?= $isCoreRole ? 'readonly' : 'required' ?>
                    placeholder="<?= esc(lang('Admin.roles.code_ph'), 'attr') ?>">
                <?php if ($isCoreRole): ?>
                    <div class="form-text"><?= esc(lang('Admin.roles.code_hint_core')) ?></div>
                <?php else: ?>
                    <div class="form-text"><?= esc(lang('Admin.roles.code_hint_custom')) ?></div>
                <?php endif; ?>
                <?php if (isset($errors['code'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['code']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="name" class="form-label jfn-label"><?= esc(lang('Admin.roles.col_role_name')) ?> <span class="text-danger">*</span></label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>"
                    maxlength="60"
                    required
                    placeholder="<?= esc(lang('Admin.roles.name_ph'), 'attr') ?>">
                <div class="form-text"><?= esc(lang('Admin.roles.name_hint')) ?></div>
                <?php if (isset($errors['name'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="description" class="form-label jfn-label"><?= esc(lang('Admin.roles.desc_label')) ?></label>
                <input
                    type="text"
                    id="description"
                    name="description"
                    class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldDesc) ?>"
                    maxlength="255"
                    placeholder="<?= esc(lang('Admin.roles.desc_ph'), 'attr') ?>">
                <div class="form-text"><?= esc(lang('Admin.roles.desc_hint')) ?></div>
                <?php if (isset($errors['description'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['description']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="permSearchInput" class="form-control form-control-sm" style="width: 260px;" placeholder="<?= esc(lang('Admin.roles.search_perm_ph'), 'attr') ?>">
                <span class="jfn-chip jfn-chip-amber" id="selectedCountBadge">
                    <?= esc(lang('Admin.roles.global_selected_count', ['checked' => count($selectedIds), 'total' => $totalPerms])) ?>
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
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="jfn-h3 mb-0"><?= esc((string) ($group['label'] ?? '')) ?></h3>
                    <span class="jfn-chip jfn-chip-green js-group-counter"><?= esc(lang('Admin.roles.group_selected_count', ['checked' => 0, 'total' => count($group['items'])])) ?></span>
                </div>
                <label class="form-check m-0 d-flex align-items-center gap-2" style="cursor: pointer;">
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
                    $isForbidden     = $isAdminMasterRole
                        && ($permCode === 'd3.ppic.manage' || preg_match('/^d3\.bom\.(create|update|write|manage|delete)$/', $permCode) === 1);
                    $isLockedActive  = $isAdminMasterRole
                        && $permCode === \Modules\Core\Services\RolePermissionService::ADMIN_REQUIRED_PERMISSION;
                    $checked         = $isLockedActive || (! $isForbidden && in_array($permId, $selectedIds, true));
                    $cardStateClass  = $isLockedActive
                        ? 'is-locked'
                        : ($isForbidden ? 'is-disabled' : ($checked ? 'is-selected' : ''));
                    ?>
                    <div class="col-md-4 js-perm-card-wrap" data-search="<?= esc(strtolower($permCode . ' ' . $permDesc), 'attr') ?>">
                        <label class="h-100 jfn-perm-card js-perm-card <?= esc($cardStateClass, 'attr') ?>">
                            <div class="d-flex align-items-start gap-2">
                                <?php if ($isLockedActive): ?>
                                    <input type="hidden" name="permission_ids[]" value="<?= esc((string) $permId, 'attr') ?>">
                                    <input
                                        type="checkbox"
                                        class="form-check-input mt-1 js-perm-checkbox js-perm-locked"
                                        checked
                                        disabled
                                        aria-label="<?= esc($permDesc, 'attr') ?>">
                                <?php else: ?>
                                    <input
                                        type="checkbox"
                                        class="form-check-input mt-1 js-perm-checkbox"
                                        name="permission_ids[]"
                                        value="<?= esc((string) $permId, 'attr') ?>"
                                        <?= $checked ? 'checked' : '' ?>
                                        <?= $isForbidden ? 'disabled' : '' ?>>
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
            <span class="jfn-caption">
                <?= esc($isEdit ? lang('Admin.roles.form_save_note_edit') : lang('Admin.roles.form_save_note_create')) ?>
            </span>
            <div class="d-flex gap-2">
                <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-check-lg"></i> <?= esc($isEdit ? lang('Common.actions.save_changes') : lang('Admin.roles.save_create_btn')) ?>
                </button>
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

                const counter = group.querySelector('.js-group-counter');
                if (counter) {
                    counter.textContent = groupCounterTpl
                        .replace('{checked}', String(groupSelected))
                        .replace('{total}', String(groupSelectableTotal));
                }

                const groupToggle = group.querySelector('.js-group-select-all');
                if (groupToggle) {
                    groupToggle.checked = interactiveBoxes.length > 0 && checkedInteractive.length === interactiveBoxes.length;
                    groupToggle.disabled = interactiveBoxes.length === 0;
                }

                interactiveBoxes.forEach((cb) => {
                    const card = cb.closest('.js-perm-card');
                    if (card) {
                        card.classList.toggle('is-selected', cb.checked);
                    }
                });
            });

            if (globalBadge) {
                globalBadge.textContent = globalCounterTpl
                    .replace('{checked}', String(totalChecked))
                    .replace('{total}', String(totalPerms));
            }
        }

        document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => {
            cb.addEventListener('change', refreshCounters);
        });

        document.querySelectorAll('.js-group-select-all').forEach((toggle) => {
            toggle.addEventListener('change', function() {
                const group = this.closest('.js-perm-group');
                group.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => {
                    cb.checked = this.checked;
                });
                refreshCounters();
            });
        });

        document.getElementById('btnSelectAllPerms')?.addEventListener('click', () => {
            document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => (cb.checked = true));
            refreshCounters();
        });

        document.getElementById('btnClearAllPerms')?.addEventListener('click', () => {
            document.querySelectorAll('.js-perm-checkbox:not(:disabled)').forEach((cb) => (cb.checked = false));
            refreshCounters();
        });

        document.getElementById('permSearchInput')?.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.js-perm-card-wrap').forEach((wrap) => {
                wrap.style.display = (wrap.dataset.search || '').includes(q) ? '' : 'none';
            });
        });

        refreshCounters();
    })();
</script>
<?php $this->endSection(); ?>
