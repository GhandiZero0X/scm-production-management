<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $user
 * @var bool $hasPin
 * @var bool $totpActive
 * @var array{otpauth_uri: string, secret_formatted: string, qr_svg: string}|null $enrollment
 * @var bool $isOnboarding
 * @var string $dashboardUrl
 */
$user         = $user ?? [];
$hasPin       = (bool) ($hasPin ?? false);
$totpActive   = (bool) ($totpActive ?? false);
$enrollment   = $enrollment ?? null;
$isOnboarding = (bool) ($isOnboarding ?? false);
$dashboardUrl = $dashboardUrl ?? site_url('dashboard');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Keamanan Akun</h1>
        <p class="jfn-caption mt-1 mb-0">Kelola metode verifikasi multi-faktor untuk akun <?= esc((string) ($user['full_name'] ?? '')) ?> (<?= esc((string) ($user['username'] ?? '')) ?>)</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= esc($dashboardUrl) ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= $isOnboarding ? 'Lanjut ke Dashboard' : 'Kembali ke Dashboard' ?>
        </a>
    </div>
</div>

<?php if ($isOnboarding): ?>
    <div class="jfn-alert jfn-alert-info">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100">
            <div>
                <strong>Langkah Opsional — Aktifkan Authenticator:</strong>
                PIN Sandi 6 digit sudah aktif. Anda dapat mengaktifkan aplikasi Authenticator (QR Code) sekarang atau langsung melanjutkan ke Dashboard.
            </div>
            <a href="<?= esc($dashboardUrl) ?>" class="btn-jfn-secondary btn-jfn-sm">Lanjut ke Dashboard</a>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0">PIN Sandi (Offline)</h2>
                <?php if ($hasPin): ?>
                    <span class="jfn-chip jfn-chip-green">Sudah Diatur</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">Belum Diatur</span>
                <?php endif; ?>
            </div>
            <p class="jfn-caption mb-3">
                PIN Sandi 6 digit digunakan sebagai verifikasi masuk secara offline maupun cadangan apabila aplikasi Authenticator tidak tersedia.
            </p>
            <div class="p-3 rounded border" style="background: var(--jfn-surface-subtle);">
                <div class="jfn-kv-label">Waktu Pengaturan Terakhir</div>
                <div class="jfn-mono mt-1">
                    <?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3 mb-0">Authenticator (TOTP)</h2>
                    <div class="jfn-caption mt-1">Kode 6 digit berbasis waktu 30 detik (Google Authenticator, Microsoft Authenticator, Authy, atau aplikasi TOTP lainnya).</div>
                </div>
                <?php if ($totpActive): ?>
                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Belum Aktif</span>
                <?php endif; ?>
            </div>

            <?php if ($totpActive): ?>
                <div class="p-3 rounded border mb-3" style="background: var(--jfn-green-bg); border-color: var(--jfn-green-border) !important;">
                    <div class="fw-semibold" style="color: var(--jfn-green-text);">
                        <i class="bi bi-shield-check me-1"></i> Authenticator aktif melindungi akun Anda.
                    </div>
                    <div class="jfn-caption mt-1">
                        Diaktifkan pada: <span class="jfn-mono"><?= formatDisplayWib((string) $user['totp_enabled_at'], 'd/m/Y H:i', '—') ?></span>
                    </div>
                </div>

                <?php if (! $hasPin): ?>
                    <div class="jfn-alert jfn-alert-warning mb-0">
                        <div>
                            Authenticator tidak dapat dinonaktifkan karena akun Anda belum memiliki PIN Sandi 6 digit.
                        </div>
                    </div>
                <?php else: ?>
                    <button type="button" class="btn-jfn-danger-outline" data-bs-toggle="modal" data-bs-target="#disableTotpModal">
                        <i class="bi bi-shield-x"></i> Nonaktifkan TOTP
                    </button>
                <?php endif; ?>

            <?php elseif ($enrollment !== null): ?>
                <div class="row g-3 align-items-center">
                    <div class="col-md-5 text-center">
                        <div class="p-3 rounded border bg-white d-inline-block">
                            <?= $enrollment['qr_svg'] ?>
                        </div>
                        <div class="jfn-caption mt-2">Pindai QR Code dengan aplikasi Authenticator Anda</div>
                    </div>
                    <div class="col-md-7">
                        <div class="mb-3">
                            <div class="jfn-kv-label mb-1">Atau masukkan kunci manual (Base32)</div>
                            <div class="d-flex align-items-center gap-2">
                                <code id="totpManualSecret" class="p-2 rounded border bg-light jfn-mono flex-grow-1"><?= esc($enrollment['secret_formatted']) ?></code>
                                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnCopyTotpSecret">
                                    <i class="bi bi-clipboard"></i> Salin
                                </button>
                            </div>
                        </div>

                        <form method="post" action="<?= site_url('account/security/totp/confirm') ?>" data-jfn-lock-submit>
                            <?= csrf_field() ?>
                            <?php if ($isOnboarding): ?>
                                <input type="hidden" name="onboarding" value="1">
                            <?php endif; ?>
                            <label for="confirmTotpCode" class="form-label jfn-label jfn-required">Kode Konfirmasi 6 Digit</label>
                            <div class="input-group mb-3">
                                <input
                                    id="confirmTotpCode"
                                    name="code"
                                    type="text"
                                    class="form-control jfn-mono"
                                    inputmode="numeric"
                                    pattern="[0-9]{6}"
                                    maxlength="6"
                                    autocomplete="one-time-code"
                                    placeholder="000000"
                                    required
                                >
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn-jfn-primary">
                                    <i class="bi bi-check-lg"></i> Verifikasi &amp; Aktifkan
                                </button>
                                <button type="submit" form="cancelTotpEnrollForm" class="btn-jfn-secondary">
                                    Batal
                                </button>
                            </div>
                        </form>

                        <form id="cancelTotpEnrollForm" method="post" action="<?= site_url('account/security/totp/cancel') ?>" class="d-none">
                            <?= csrf_field() ?>
                            <?php if ($isOnboarding): ?>
                                <input type="hidden" name="onboarding" value="1">
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

            <?php else: ?>
                <p class="jfn-caption mb-3">
                    Tambahkan lapisan verifikasi 30 detik melalui aplikasi Authenticator di ponsel Anda. Setelah diaktifkan, Authenticator menjadi metode verifikasi utama saat login.
                </p>
                <form method="post" action="<?= site_url('account/security/totp/start') ?>" data-jfn-lock-submit>
                    <?= csrf_field() ?>
                    <?php if ($isOnboarding): ?>
                        <input type="hidden" name="onboarding" value="1">
                    <?php endif; ?>
                    <button type="submit" class="btn-jfn-primary">
                        <i class="bi bi-qr-code-scan"></i> Aktifkan Authenticator
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($totpActive && $hasPin): ?>
<div class="modal fade" id="disableTotpModal" tabindex="-1" aria-labelledby="disableTotpModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content jfn-modal">
            <form method="post" action="<?= site_url('account/security/totp/disable') ?>" data-jfn-lock-submit>
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h2 class="jfn-h3 modal-title" id="disableTotpModalLabel">Nonaktifkan Authenticator (TOTP)</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="jfn-caption mb-3">
                        Masukkan kata sandi akun Anda saat ini untuk menonaktifkan Authenticator. Setelah dinonaktifkan, login berikutnya akan memakai PIN Sandi atau Email OTP.
                    </p>
                    <label for="current_password" class="form-label jfn-label jfn-required">Kata Sandi Saat Ini</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-jfn-danger">Nonaktifkan TOTP</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const codeInput = document.getElementById('confirmTotpCode');
    if (codeInput) {
        codeInput.addEventListener('input', function () {
            codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
        });
    }

    const copyBtn = document.getElementById('btnCopyTotpSecret');
    const secretEl = document.getElementById('totpManualSecret');
    if (copyBtn && secretEl) {
        copyBtn.addEventListener('click', function () {
            const raw = secretEl.textContent.replace(/\s+/g, '');
            if (!raw) return;
            const onCopied = function () {
                JfnERP.toast('Kunci Authenticator berhasil disalin.', 'success');
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(raw).then(onCopied).catch(function () {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = raw;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); onCopied(); } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    }
});
</script>
<?php $this->endSection(); ?>
