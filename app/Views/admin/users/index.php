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
        <h1 class="jfn-h1">Master Pengguna</h1>
        <p class="jfn-caption mt-1 mb-0">Kelola akun pengguna internal, penetapan peran, dan status aktivasi keamanan akun</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('admin/export/users') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> Export Excel
        </a>
        <a href="<?= site_url('admin/users/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg"></i> Tambah Pengguna
        </a>
    </div>
</div>

<?php if ($codes = session()->getFlashdata('new_recovery_codes')): ?>
    <div class="jfn-alert jfn-alert-warning">
        <div>
            <strong><i class="bi bi-key-fill me-1"></i> Recovery Code Sekali Pakai (Simpan &amp; Serahkan ke Pengguna):</strong>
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
            <div class="jfn-kpi-title">Total Pengguna</div>
            <div class="jfn-kpi-value"><?= esc((string) ($stats['total'] ?? 0)) ?> Akun</div>
            <div class="jfn-kpi-caption">Seluruh peran internal</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title">MFA Hybrid Aktif</div>
            <div class="jfn-kpi-value"><?= esc((string) ($stats['mfa_active'] ?? 0)) ?> Aktif &bull; <?= esc((string) ($stats['totp_active'] ?? 0)) ?> TOTP</div>
            <div class="jfn-kpi-caption"><?= esc((string) ($stats['pending_pin'] ?? 0)) ?> menunggu login pertama</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--red">
            <div class="jfn-kpi-title">Akun Terkunci Sementara</div>
            <div class="jfn-kpi-value"><?= esc((string) ($stats['locked'] ?? 0)) ?> Akun</div>
            <div><span class="jfn-chip jfn-chip-red">Batas gagal login / OTP / PIN</span></div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/users') ?>" class="row g-2 mb-3">
        <div class="col-lg-5">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari nama, username, atau email...">
        </div>
        <div class="col-lg-3">
            <select name="role_id" class="form-select">
                <option value="">Semua Peran</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= esc((string) $role['id']) ?>" <?= (string) $role['id'] === ($filters['role_id'] ?? '') ? 'selected' : '' ?>>
                        <?= esc((string) $role['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3">
            <select name="status" class="form-select">
                <option value="">Status MFA / Akun: Semua</option>
                <option value="mfa_active" <?= $filters['status'] === 'mfa_active' ? 'selected' : '' ?>>MFA Aktif</option>
                <option value="totp_active" <?= $filters['status'] === 'totp_active' ? 'selected' : '' ?>>TOTP Aktif</option>
                <option value="totp_inactive" <?= $filters['status'] === 'totp_inactive' ? 'selected' : '' ?>>TOTP Belum Aktif</option>
                <option value="pending_pin" <?= $filters['status'] === 'pending_pin' ? 'selected' : '' ?>>Belum Set PIN</option>
                <option value="locked" <?= $filters['status'] === 'locked' ? 'selected' : '' ?>>Terkunci</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Akun Aktif</option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Nama Lengkap</th>
                    <th>Username</th>
                    <th>Email Aktif</th>
                    <th>Peran / Level</th>
                    <th>Status MFA</th>
                    <th>Login Terakhir</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="8" class="jfn-empty-state">Belum ada data pengguna sesuai filter.</td>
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
                            <td><?= esc((string) $u['role_name']) ?></td>
                            <td>
                                <?php if ($isLocked): ?>
                                    <span class="jfn-chip jfn-chip-red">Terkunci</span>
                                <?php elseif (! $u['mfa_enabled']): ?>
                                    <span class="jfn-chip jfn-chip-amber">Belum Set PIN</span>
                                <?php elseif ($hasPin && $hasTotp): ?>
                                    <span class="jfn-chip jfn-chip-green">PIN + TOTP</span>
                                <?php elseif ($hasTotp): ?>
                                    <span class="jfn-chip jfn-chip-green">TOTP Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-blue">PIN Aktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-mono jfn-nowrap">
                                <?= formatDisplayWib(! empty($u['last_login_at']) ? (string) $u['last_login_at'] : null, 'd/m/Y H:i', '—') ?>
                            </td>
                            <td>
                                <?php if ($isLocked): ?>
                                    <span class="jfn-chip jfn-chip-red">Terkunci</span>
                                    <div class="jfn-caption text-danger mt-1"><?= esc((string) ($u['failed_login_count'] ?? 0)) ?>x gagal &bull; s.d. <?= formatDisplayWib((string) $u['locked_until'], 'H:i', '—') ?></div>
                                <?php elseif ($u['is_active']): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <?php if ($isLocked): ?>
                                        <form method="post" action="<?= site_url('admin/users/' . $u['id'] . '/unlock') ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                                                <i class="bi bi-unlock"></i> Buka Kunci
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <a href="<?= site_url('admin/users/' . $u['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>

                                    <form method="post" action="<?= site_url('admin/users/' . $u['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                        data-confirm-title="<?= $u['is_active'] ? 'Nonaktifkan Pengguna' : 'Aktifkan Pengguna' ?>"
                                        data-confirm-msg="Yakin ingin <?= $u['is_active'] ? 'menonaktifkan' : 'mengaktifkan' ?> akun <?= esc((string) $u['username']) ?>? Riwayat transaksi dan audit log tetap utuh.">
                                        <?= csrf_field() ?>
                                        <?php if ($u['is_active']): ?>
                                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">Nonaktifkan</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Aktifkan</button>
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
                confirmText: 'Ya, Lanjutkan',
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>