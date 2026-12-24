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
            <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Role &amp; Hak Akses' : 'Tambah Role Baru' ?></h1>
            <?php if ($isEdit && ! empty($role['code'])): ?>
                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $role['code']) ?></span>
            <?php endif; ?>
            <?php if ($isCoreRole): ?>
                <span class="jfn-chip jfn-chip-bluegray">Role Inti Sistem</span>
            <?php elseif ($isEdit): ?>
                <span class="jfn-chip jfn-chip-blue">Role Kustom</span>
            <?php endif; ?>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= $isEdit
                ? 'Perbarui informasi identitas role serta pembagian hak aksesnya pada matriks di bawah'
                : 'Daftarkan role kustom baru sekaligus tetapkan hak aksesnya per domain' ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke Daftar
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><i class="bi bi-exclamation-triangle-fill me-1"></i> Periksa kembali isian formulir:</strong>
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
        <h2 class="jfn-h3 mb-3">Identitas Role</h2>

        <?php if ($isCoreRole): ?>
            <div class="jfn-alert jfn-alert-info mb-3">
                <div>
                    <strong>Proteksi Role Inti Sistem:</strong>
                    Kode role ini dikunci agar alur otorisasi internal aplikasi tetap berjalan normal. Anda tetap dapat memperbarui nama tampilan, deskripsi, dan hak aksesnya.
                    <?php if ($isAdminMasterRole): ?>
                        Khusus peran Admin Master Data, hak akses inti <span class="jfn-mono fw-semibold">sys.master.manage</span> dikunci aktif agar Admin tidak terkunci keluar.
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="code" class="form-label jfn-label">Kode Role <span class="text-danger">*</span></label>
                <input
                    type="text"
                    id="code"
                    name="code"
                    class="form-control jfn-mono <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldCode) ?>"
                    maxlength="30"
                    pattern="[a-z0-9_]+"
                    <?= $isCoreRole ? 'readonly' : 'required' ?>
                    placeholder="Contoh: supervisor_gudang">
                <?php if ($isCoreRole): ?>
                    <div class="form-text">Kode role bawaan sistem tidak dapat diubah.</div>
                <?php else: ?>
                    <div class="form-text">Huruf kecil, angka, dan underscore (_) tanpa spasi, maksimal 30 karakter, unik.</div>
                <?php endif; ?>
                <?php if (isset($errors['code'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['code']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="name" class="form-label jfn-label">Nama Role <span class="text-danger">*</span></label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>"
                    maxlength="60"
                    required
                    placeholder="Contoh: Supervisor Gudang">
                <div class="form-text">Maksimal 60 karakter.</div>
                <?php if (isset($errors['name'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-4">
                <label for="description" class="form-label jfn-label">Deskripsi (Opsional)</label>
                <input
                    type="text"
                    id="description"
                    name="description"
                    class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldDesc) ?>"
                    maxlength="255"
                    placeholder="Ringkasan tugas atau cakupan wewenang role">
                <div class="form-text">Maksimal 255 karakter.</div>
                <?php if (isset($errors['description'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['description']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-3 border-top">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="permSearchInput" class="form-control form-control-sm" style="width: 260px;" placeholder="Cari nama atau kode hak akses...">
                <span class="jfn-chip jfn-chip-amber" id="selectedCountBadge">
                    <?= count($selectedIds) ?> dari <?= $totalPerms ?> Hak Akses Dipilih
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
            <span class="jfn-caption">
                <?= $isEdit
                    ? 'Perubahan data role dan hak akses tersimpan secara atomik serta tercatat di log aktivitas.'
                    : 'Role baru beserta hak akses terpilih langsung tersedia di Master Pengguna.' ?>
            </span>
            <div class="d-flex gap-2">
                <a href="<?= site_url('admin/roles') ?>" class="btn-jfn-secondary">Batal</a>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-check-lg"></i> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Role' ?>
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
                    counter.textContent = `${groupSelected} / ${groupSelectableTotal} dipilih`;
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
                globalBadge.textContent = `${totalChecked} dari ${totalPerms} Hak Akses Dipilih`;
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
