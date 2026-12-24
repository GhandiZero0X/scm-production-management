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
        <h1 class="jfn-h1">Master Role &amp; Hak Akses</h1>
        <p class="jfn-caption mt-1 mb-0">Kelola peran pengguna perusahaan, peran kustom, serta cakupan hak akses masing-masing peran</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/roles') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> Export Excel
        </a>
        <a href="<?= site_url('admin/roles/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> Tambah Role
        </a>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/roles') ?>" class="row g-2 mb-3">
        <div class="col-lg-11">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari kode role, nama role, atau deskripsi...">
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Cari</button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode Role</th>
                    <th>Nama Role</th>
                    <th>Deskripsi</th>
                    <th class="jfn-num">Jumlah Pengguna</th>
                    <th>Jumlah Hak Akses</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($roles === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state">Belum ada data role sesuai kata kunci pencarian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($roles as $r): ?>
                        <?php
                        $roleId     = (int) ($r['id'] ?? 0);
                        $roleCode   = (string) ($r['code'] ?? '');
                        $roleName   = (string) ($r['name'] ?? '');
                        $roleDesc   = trim((string) ($r['description'] ?? ''));
                        $userCount  = (int) ($r['user_count'] ?? 0);
                        $permCount  = (int) ($r['perm_count'] ?? 0);
                        $isCoreRole = in_array(strtolower($roleCode), $coreRoleCodes, true);
                        $canDelete  = ! $isCoreRole && $userCount === 0;
                        $deleteTip  = $isCoreRole
                            ? 'Role bawaan sistem tidak dapat dihapus'
                            : ($userCount > 0 ? "Role masih digunakan oleh {$userCount} pengguna" : 'Hapus role kustom');
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc($roleCode) ?></span>
                                <?php if ($isCoreRole): ?>
                                    <span class="jfn-chip jfn-chip-bluegray ms-1">Inti</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-blue ms-1">Kustom</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= esc($roleName) ?></td>
                            <td><?= esc($roleDesc !== '' ? $roleDesc : '—') ?></td>
                            <td class="jfn-num"><?= esc((string) $userCount) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip jfn-chip-amber"><?= esc((string) $permCount) ?> / <?= esc((string) $totalPermissions) ?> Izin</span>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= site_url('admin/roles/' . $roleId . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                        Ubah
                                    </a>
                                    <?php if ($canDelete): ?>
                                        <form method="post" action="<?= site_url('admin/roles/' . $roleId . '/delete') ?>" class="d-inline js-confirm-delete-role"
                                            data-confirm-title="Hapus Role Kustom"
                                            data-confirm-msg="Yakin ingin menghapus role &quot;<?= esc($roleName, 'attr') ?>&quot; (<?= esc($roleCode, 'attr') ?>)? Tindakan ini tidak dapat dibatalkan.">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">Hapus</button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" disabled title="<?= esc($deleteTip, 'attr') ?>">
                                            Hapus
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
    <div class="jfn-caption mt-3">Menampilkan <?= count($roles) ?> role terdaftar</div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-delete-role').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (window.JfnERP && typeof window.JfnERP.confirm === 'function') {
                const ok = await window.JfnERP.confirm({
                    title: form.dataset.confirmTitle || 'Hapus Role',
                    message: form.dataset.confirmMsg || 'Yakin ingin menghapus role ini?',
                    confirmText: 'Ya, Hapus',
                    variant: 'danger'
                });
                if (ok) form.submit();
            } else if (window.confirm(form.dataset.confirmMsg || 'Yakin ingin menghapus role ini?')) {
                form.submit();
            }
        });
    });
</script>
<?php $this->endSection(); ?>
