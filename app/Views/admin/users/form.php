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
        <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna Baru' ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            <?= $isEdit
                ? 'Perbarui data profil, peran akses, atau kata sandi pengguna internal'
                : 'Daftarkan akun pengguna internal baru beserta peran dan kata sandi awal' ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('admin/users') ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke Daftar Pengguna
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

<div class="jfn-card">
    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit>
        <?= csrf_field() ?>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="full_name" class="form-label jfn-label">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" id="full_name" name="full_name"
                    class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldFullName) ?>" maxlength="100" required
                    placeholder="Contoh: Budi Santoso">
                <?php if (isset($errors['full_name'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['full_name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="username" class="form-label jfn-label">Username <span class="text-danger">*</span></label>
                <input type="text" id="username" name="username"
                    class="form-control jfn-mono <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldUsername) ?>" minlength="4" maxlength="50"
                    <?= $isEdit ? 'readonly' : 'required' ?>
                    placeholder="Minimal 4 karakter (huruf, angka, _ atau -)">
                <?php if ($isEdit): ?>
                    <div class="form-text">Username tidak dapat diubah setelah akun dibuat.</div>
                <?php endif; ?>
                <?php if (isset($errors['username'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['username']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label jfn-label">Alamat Email Aktif <span class="text-danger">*</span></label>
                <input type="email" id="email" name="email"
                    class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldEmail) ?>" maxlength="120" required
                    placeholder="nama@jatimfood.co.id">
                <?php if (isset($errors['email'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="role_id" class="form-label jfn-label">Peran / Level <span class="text-danger">*</span></label>
                <select id="role_id" name="role_id"
                    class="form-select <?= isset($errors['role_id']) ? 'is-invalid' : '' ?>" required>
                    <option value="">-- Pilih Peran --</option>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= esc((string) ($role['id'] ?? '')) ?>" <?= (string) ($role['id'] ?? '') === $oldRoleId ? 'selected' : '' ?>>
                            <?= esc((string) ($role['name'] ?? '')) ?> (<?= esc((string) ($role['code'] ?? '')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['role_id'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['role_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="password" class="form-label jfn-label">
                    Kata Sandi <?= $isEdit ? '<span class="text-muted fw-normal">(kosongkan jika tidak diubah)</span>' : '<span class="text-danger">*</span>' ?>
                </label>
                <input type="password" id="password" name="password"
                    class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                    minlength="8" <?= $isEdit ? '' : 'required' ?>
                    placeholder="Minimal 8 karakter">
                <?php if (isset($errors['password'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['password']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="password_confirm" class="form-label jfn-label">
                    Konfirmasi Kata Sandi <?= $isEdit ? '' : '<span class="text-danger">*</span>' ?>
                </label>
                <input type="password" id="password_confirm" name="password_confirm"
                    class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>"
                    minlength="8" <?= $isEdit ? '' : 'required' ?>
                    placeholder="Ulangi kata sandi">
                <?php if (isset($errors['password_confirm'])): ?>
                    <div class="invalid-feedback"><?= esc((string) $errors['password_confirm']) ?></div>
                <?php endif; ?>
            </div>

            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                        <?= $oldIsActive ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="is_active">Akun Aktif</label>
                </div>
            </div>

            <?php if (! $isEdit): ?>
                <div class="col-12">
                    <div class="jfn-alert jfn-alert-info mb-0">
                        <div>
                            <strong><i class="bi bi-shield-lock me-1"></i> Keamanan Login Pertama:</strong>
                            Pengguna baru akan diminta mengatur PIN 6 digit saat login pertama dan dapat mengaktifkan aplikasi Authenticator (TOTP) secara mandiri di halaman Keamanan Akun. Kode pemulihan darurat hanya dibuat untuk peran Admin Master Data.
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="jfn-card-footer jfn-card-footer--end mt-4 pt-3 border-top d-flex justify-content-end gap-2">
            <a href="<?= site_url('admin/users') ?>" class="btn-jfn-secondary">Batal</a>
            <button type="submit" class="btn-jfn-primary">
                <i class="bi bi-check-lg"></i> <?= $isEdit ? 'Simpan Perubahan' : 'Simpan Pengguna' ?>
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
            <h2 class="jfn-h3 mb-0"><?= $targetIsAdminMaster ? 'Keamanan Akun &amp; Pemulihan' : 'Keamanan Akun' ?></h2>
            <?php if ($isLocked): ?>
                <span class="jfn-chip jfn-chip-red">Terkunci Sementara</span>
            <?php elseif (! empty($user['mfa_enabled'])): ?>
                <span class="jfn-chip jfn-chip-green">MFA Aktif</span>
            <?php else: ?>
                <span class="jfn-chip jfn-chip-amber">Menunggu Onboarding</span>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label">PIN (Offline)</span>
                        <?php if ($hasPin): ?>
                            <span class="jfn-chip jfn-chip-green">Sudah Diatur</span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-amber">Belum Diatur</span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption">
                        Waktu diatur: <span class="jfn-mono"><?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?></span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label">Authenticator (TOTP)</span>
                        <?php if ($totpActive): ?>
                            <span class="jfn-chip jfn-chip-green">Aktif</span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-gray">Belum Aktif</span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption mb-2">
                        Diaktifkan: <span class="jfn-mono"><?= $totpActive ? formatDisplayWib((string) $user['totp_enabled_at'], 'd/m/Y H:i', '—') : '—' ?></span>
                    </div>
                    <?php if ($totpActive): ?>
                        <form method="post" action="<?= site_url('master/users/' . ($user['id'] ?? 0) . '/reset-totp') ?>" class="d-inline js-confirm-form"
                            data-confirm-title="Reset Authenticator (TOTP)"
                            data-confirm-msg="Yakin ingin mereset Authenticator (TOTP) untuk <?= esc((string) ($user['username'] ?? '')) ?>? Pengguna harus memindai QR Code ulang jika ingin mengaktifkannya kembali.">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">
                                <i class="bi bi-arrow-counterclockwise"></i> Reset TOTP
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Reset TOTP</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-md-4">
                <div class="p-3 rounded border h-100" style="background: var(--jfn-surface-subtle);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="jfn-kv-label">Penguncian Akun</span>
                        <?php if ($isLocked): ?>
                            <span class="jfn-chip jfn-chip-red">Terkunci</span>
                        <?php else: ?>
                            <span class="jfn-chip jfn-chip-green">Normal</span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-caption mb-2">
                        Gagal login tercatat: <span class="jfn-mono"><?= esc((string) $failedCount) ?>x</span>
                        <?php if ($isLocked): ?>
                            &bull; s.d. <span class="jfn-mono"><?= formatDisplayWib((string) $user['locked_until'], 'H:i', '—') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isLocked || $failedCount > 0): ?>
                        <form method="post" action="<?= site_url('admin/users/' . ($user['id'] ?? 0) . '/unlock') ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                                <i class="bi bi-unlock"></i> Buka Kunci &amp; Reset Gagal Login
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
                        <span class="jfn-kv-label">Kode Pemulihan (Khusus Admin Master Data)</span>
                        <div class="jfn-caption">Kode aktif tersisa: <span class="jfn-mono"><?= esc((string) $activeRecoveryCodes) ?></span> kode</div>
                    </div>
                    <form method="post" action="<?= site_url('admin/users/' . ($user['id'] ?? 0) . '/regenerate-recovery-codes') ?>" class="d-inline js-confirm-form"
                        data-confirm-title="Buat Ulang Kode Pemulihan"
                        data-confirm-msg="Yakin ingin membuat ulang Kode Pemulihan untuk <?= esc((string) ($user['username'] ?? '')) ?>? Kode lama yang belum digunakan akan dinonaktifkan.">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-secondary btn-jfn-sm">
                            <i class="bi bi-arrow-repeat"></i> Buat Ulang Kode Pemulihan
                        </button>
                    </form>
                </div>

                <?php if ($newRecoveryCodes !== []): ?>
                    <div class="jfn-alert jfn-alert-warning mb-0 mt-2">
                        <div>
                            <strong><i class="bi bi-key-fill me-1"></i> Kode Pemulihan Baru (Hanya Ditampilkan Sekali):</strong>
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
                confirmText: 'Ya, Reset TOTP',
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
<?php endif; ?>
