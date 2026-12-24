<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $role
 * @var array<int, int> $assignedIds
 * @var int $totalPerms
 * @var array<string, array<string, mixed>> $grouped
 * @var bool $isAdminMasterRole
 */
$role              = $role ?? ['id' => 0, 'name' => '', 'code' => '', 'description' => '-'];
$assignedIds       = $assignedIds ?? [];
$totalPerms        = (int) ($totalPerms ?? 0);
$grouped           = $grouped ?? [];
$isAdminMasterRole = (bool) ($isAdminMasterRole ?? ((string) ($role['code'] ?? '') === 'admin_master'));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <h1 class="jfn-h1">Atur Hak Akses — <?= esc((string) ($role['name'] ?? '')) ?></h1>
        <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($role['code'] ?? '')) ?></span>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/roles/' . (int) ($role['id'] ?? 0) . '/edit') ?>" class="btn-jfn-secondary">
            <i class="bi bi-pencil-square"></i> Ubah Identitas Role
        </a>
        <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke Daftar
        </a>
    </div>
</div>

<form method="post" action="<?= site_url('admin/roles/' . (int) ($role['id'] ?? 0) . '/permissions') ?>" data-jfn-lock-submit>
    <?= csrf_field() ?>

    <div class="jfn-card mb-3">
        <h2 class="jfn-h3 mb-3">Identitas Peran &amp; Kontrol Cepat</h2>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label jfn-label">Nama Role</label>
                <input type="text" class="form-control" value="<?= esc((string) ($role['name'] ?? '')) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label jfn-label">Kode Role</label>
                <input type="text" class="form-control jfn-mono" value="<?= esc((string) ($role['code'] ?? '')) ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label jfn-label">Deskripsi Role</label>
                <input type="text" class="form-control" value="<?= esc((string) ($role['description'] ?? '-')) ?>" readonly>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="permSearchInput" class="form-control form-control-sm" style="width: 260px;" placeholder="Cari nama atau kode hak akses...">
                <span class="jfn-chip jfn-chip-amber" id="selectedCountBadge">
                    <?= count($assignedIds) ?> dari <?= $totalPerms ?> Hak Akses Dipilih
                </span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnSelectAllPerms">Pilih Semua</button>
                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnClearAllPerms">Kosongkan Semua</button>
            </div>
        </div>
    </div>

    <?php foreach ($grouped as $domainCode => $group): ?>
        <div class="jfn-card mb-3 js-perm-group" data-domain="<?= esc((string) $domainCode) ?>">
            <div class="jfn-card-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="jfn-h3 mb-0"><?= esc((string) ($group['label'] ?? '')) ?></h3>
                    <span class="jfn-chip jfn-chip-green js-group-counter">0 / <?= count($group['items']) ?> dipilih</span>
                </div>
                <label class="form-check m-0 d-flex align-items-center gap-2" style="cursor: pointer;">
                    <input type="checkbox" class="form-check-input js-group-select-all">
                    <span class="fw-semibold small">Pilih Semua</span>
                </label>
            </div>

            <div class="row g-2">
                <?php foreach ($group['items'] as $perm): ?>
                    <?php
                    $permId         = (int) ($perm['id'] ?? 0);
                    $permCode       = (string) ($perm['code'] ?? '');
                    $permDesc       = (string) ($perm['description'] ?? '');
                    $isForbidden    = $isAdminMasterRole
                        && ($permCode === 'd3.ppic.manage' || preg_match('/^d3\.bom\.(create|update|write|manage|delete)$/', $permCode) === 1);
                    $isLockedActive = $isAdminMasterRole
                        && $permCode === \Modules\Core\Services\RolePermissionService::ADMIN_REQUIRED_PERMISSION;
                    $checked        = $isLockedActive || (! $isForbidden && in_array($permId, $assignedIds, true));
                    $cardStateClass = $isLockedActive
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
                                            <span class="jfn-chip jfn-chip-green ms-1">Wajib Admin</span>
                                        <?php elseif ($isForbidden): ?>
                                            <span class="jfn-chip jfn-chip-gray ms-1">Khusus PPIC Manager</span>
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
            <span class="jfn-caption">Perubahan hak akses langsung tersimpan dan berlaku pada sesi login berikutnya milik pengguna terkait.</span>
            <div class="d-flex gap-2">
                <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">Batal</a>
                <button type="submit" class="btn-jfn-primary">Simpan Pembagian Hak Akses</button>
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

        function refreshCounters() {
            let totalChecked = 0;
            document.querySelectorAll('.js-perm-group').forEach((group) => {
                const interactiveBoxes = group.querySelectorAll('.js-perm-checkbox:not(:disabled)');
                const lockedBoxes = group.querySelectorAll('.js-perm-checkbox.js-perm-locked');
                const checkedInteractive = group.querySelectorAll('.js-perm-checkbox:checked:not(:disabled)');
                const groupSelected = checkedInteractive.length + lockedBoxes.length;
                const groupSelectableTotal = interactiveBoxes.length + lockedBoxes.length;
                totalChecked += groupSelected;

                group.querySelector('.js-group-counter').textContent = `${groupSelected} / ${groupSelectableTotal} dipilih`;
                const groupToggle = group.querySelector('.js-group-select-all');
                groupToggle.checked = interactiveBoxes.length > 0 && checkedInteractive.length === interactiveBoxes.length;
                groupToggle.disabled = interactiveBoxes.length === 0;

                interactiveBoxes.forEach((cb) => {
                    const card = cb.closest('.js-perm-card');
                    card.classList.toggle('is-selected', cb.checked);
                });
            });
            globalBadge.textContent = `${totalChecked} dari ${totalPerms} Hak Akses Dipilih`;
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
                wrap.style.display = (wrap.dataset.search || '').includes(q) ? '' : 'none';
            });
        });

        refreshCounters();
    })();
</script>
<?php $this->endSection(); ?>
