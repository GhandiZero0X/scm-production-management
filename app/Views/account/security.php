<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $user
 * @var bool $hasPin
 * @var bool $totpActive
 * @var array<string, mixed>|null $enrollment
 * @var bool $isOnboarding
 * @var bool $isAdminMaster
 * @var int $activeRecoveryCodeCount
 * @var bool $autoLogoutEnabled
 * @var int $idleTimeoutSeconds
 * @var array<string, int> $totpTiming
 * @var string $dashboardUrl
 */
$user                    = $user ?? [];
$hasPin                  = (bool) ($hasPin ?? false);
$totpActive              = (bool) ($totpActive ?? false);
$enrollment              = $enrollment ?? null;
$isOnboarding            = (bool) ($isOnboarding ?? false);
$isAdminMaster           = (bool) ($isAdminMaster ?? ((string) ($user['role_code'] ?? '') === 'admin_master'));
$activeRecoveryCodeCount = (int) ($activeRecoveryCodeCount ?? 0);
$autoLogoutEnabled       = (bool) ($autoLogoutEnabled ?? true);
$idleTimeoutSeconds      = max(5, (int) ($idleTimeoutSeconds ?? 30));
$totpTiming              = $totpTiming ?? [
    'server_now_unix'               => time(),
    'totp_period_seconds'           => 30,
    'totp_period_remaining_seconds' => 30 - (time() % 30),
    'totp_max_window_seconds'       => 60,
];
$dashboardUrl            = $dashboardUrl ?? site_url('dashboard');
$newRecoveryCodes        = session()->getFlashdata('new_recovery_codes');
$newRecoveryCodes        = is_array($newRecoveryCodes) ? $newRecoveryCodes : [];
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
                PIN 6 digit sudah aktif. Anda dapat mengaktifkan aplikasi Authenticator (QR Code) sekarang atau langsung melanjutkan ke Dashboard.
            </div>
            <a href="<?= esc($dashboardUrl) ?>" class="btn-jfn-secondary btn-jfn-sm">Lanjut ke Dashboard</a>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0">PIN (Offline)</h2>
                <?php if ($hasPin): ?>
                    <span class="jfn-chip jfn-chip-green">Sudah Diatur</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">Belum Diatur</span>
                <?php endif; ?>
            </div>
            <p class="jfn-caption mb-3">
                PIN 6 digit digunakan sebagai verifikasi masuk secara offline maupun cadangan apabila aplikasi Authenticator tidak tersedia.
            </p>
            <div class="p-3 rounded border mb-3" style="background: var(--jfn-surface-subtle);">
                <div class="jfn-kv-label">Waktu Pengaturan Terakhir</div>
                <div class="jfn-mono mt-1">
                    <?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?>
                </div>
            </div>
            <button type="button" class="btn-jfn-secondary" data-bs-toggle="modal" data-bs-target="#changePinModal">
                <i class="bi bi-key"></i> <?= $hasPin ? 'Ubah PIN' : 'Atur PIN' ?>
            </button>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-h3 mb-0">Authenticator (TOTP)</h2>
                    <div class="jfn-caption mt-1">Kode 6 digit berbasis waktu 30 detik (batas validasi maksimal 1 menit / 60 detik).</div>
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
                            Authenticator tidak dapat dinonaktifkan karena akun Anda belum memiliki PIN 6 digit.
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
                                <code id="totpManualSecret" class="p-2 rounded border bg-light jfn-mono flex-grow-1"><?= esc((string) $enrollment['secret_formatted']) ?></code>
                                <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnCopyTotpSecret">
                                    <i class="bi bi-clipboard"></i> Salin
                                </button>
                            </div>
                        </div>

                        <div
                            id="totpEnrollTimerBox"
                            class="p-2 px-3 rounded border mb-3"
                            style="background: #fff6e3; border-color: #f0dcb8 !important; font-size: 0.86rem; color: #7a4a12;"
                            data-server-now="<?= (int) ($enrollment['server_now_unix'] ?? $totpTiming['server_now_unix']) ?>"
                            data-period="<?= (int) ($enrollment['totp_period_seconds'] ?? 30) ?>"
                            data-period-remaining="<?= (int) ($enrollment['totp_period_remaining_seconds'] ?? $totpTiming['totp_period_remaining_seconds']) ?>"
                            data-enrollment-expires-at="<?= (int) ($enrollment['enrollment_expires_at_unix'] ?? (time() + 60)) ?>"
                        >
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span>Sisa waktu kode 30 dtk: <strong id="enrollPeriodRemaining" class="jfn-mono"><?= str_pad((string) (int) ($enrollment['totp_period_remaining_seconds'] ?? $totpTiming['totp_period_remaining_seconds']), 2, '0', STR_PAD_LEFT) ?> dtk</strong></span>
                                <span id="enrollWindowRemaining" class="jfn-chip jfn-chip-amber">Batas konfirmasi 01:00</span>
                            </div>
                            <div class="jfn-caption mt-1 mb-0">Batas validasi kode TOTP maksimal <strong>1 menit (60 detik)</strong>.</div>
                        </div>

                        <div id="totpEnrollFeedback" class="jfn-alert jfn-alert-danger d-none mb-2" role="alert" aria-live="polite"></div>
                        <div id="totpEnrollConnStatus" class="jfn-caption mb-2 d-none" style="color: #9a5a12;" aria-live="polite"></div>

                        <form id="formConfirmTotp" method="post" action="<?= site_url('account/security/totp/confirm') ?>">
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
                                <button id="btnConfirmTotp" type="submit" class="btn-jfn-primary">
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
                    Tambahkan lapisan verifikasi 30 detik melalui aplikasi Authenticator di ponsel Anda (validasi maksimal 1 menit). Setelah diaktifkan, Authenticator menjadi metode verifikasi utama saat login.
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

<div class="jfn-info-card mt-3">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0">Logout Otomatis Saat Tidak Aktif</h2>
            <div class="jfn-caption mt-1">
                Jika aktif, akun otomatis keluar setelah <?= esc((string) $idleTimeoutSeconds) ?> detik tanpa aktivitas. Menonaktifkan fitur ini tidak mengubah batas sesi login maksimal 1 hari.
            </div>
        </div>
        <?php if ($autoLogoutEnabled): ?>
            <span class="jfn-chip jfn-chip-green">Aktif</span>
        <?php else: ?>
            <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
        <?php endif; ?>
    </div>

    <form method="post" action="<?= site_url('account/security/auto-logout') ?>" class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <?= csrf_field() ?>
        <input type="hidden" name="auto_logout_enabled" value="0">
        <div class="form-check form-switch m-0">
            <input
                class="form-check-input"
                type="checkbox"
                role="switch"
                id="autoLogoutSwitch"
                name="auto_logout_enabled"
                value="1"
                <?= $autoLogoutEnabled ? 'checked' : '' ?>
                onchange="this.form.submit()"
            >
            <label class="form-check-label fw-semibold" for="autoLogoutSwitch">
                <?= $autoLogoutEnabled ? 'Logout otomatis sedang aktif' : 'Logout otomatis sedang nonaktif' ?>
            </label>
        </div>
        <noscript>
            <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Simpan Pengaturan</button>
        </noscript>
    </form>
</div>

<?php if ($isAdminMaster): ?>
    <div class="jfn-info-card mt-3">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0">Kode Pemulihan (Khusus Admin Master Data)</h2>
                <div class="jfn-caption mt-1">Kode sekali pakai darurat apabila Anda tidak dapat mengakses Authenticator maupun PIN.</div>
            </div>
            <span class="jfn-chip <?= $activeRecoveryCodeCount > 0 ? 'jfn-chip-green' : 'jfn-chip-amber' ?>">
                <?= esc((string) $activeRecoveryCodeCount) ?> Kode Aktif
            </span>
        </div>

        <?php if ($newRecoveryCodes !== []): ?>
            <div class="jfn-alert jfn-alert-warning mb-3">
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

        <form method="post" action="<?= site_url('account/security/recovery-codes/regenerate') ?>" class="d-inline js-confirm-form"
            data-confirm-title="Buat Ulang Kode Pemulihan"
            data-confirm-msg="Semua kode pemulihan lama yang belum dipakai akan dinonaktifkan dan diganti dengan 8 kode baru. Lanjutkan?">
            <?= csrf_field() ?>
            <button type="submit" class="btn-jfn-secondary">
                <i class="bi bi-arrow-repeat"></i> Buat Ulang Kode Pemulihan
            </button>
        </form>
    </div>
<?php endif; ?>

<div class="modal fade" id="changePinModal" tabindex="-1" aria-labelledby="changePinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content jfn-modal">
            <form method="post" action="<?= site_url('account/security/pin') ?>" data-jfn-lock-submit>
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h2 class="jfn-h3 modal-title" id="changePinModalLabel"><?= $hasPin ? 'Ubah PIN' : 'Atur PIN' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="pinCurrentPassword" class="form-label jfn-label jfn-required">Kata Sandi Saat Ini</label>
                        <input
                            type="password"
                            id="pinCurrentPassword"
                            name="current_password"
                            class="form-control"
                            required
                            autocomplete="current-password"
                        >
                    </div>
                    <div class="mb-3">
                        <label for="newPinInput" class="form-label jfn-label jfn-required">PIN Baru (6 Digit)</label>
                        <input
                            type="password"
                            id="newPinInput"
                            name="new_pin"
                            class="form-control jfn-mono"
                            inputmode="numeric"
                            pattern="\d{6}"
                            maxlength="6"
                            required
                            autocomplete="new-password"
                            data-pin-digits
                        >
                    </div>
                    <div>
                        <label for="confirmPinInput" class="form-label jfn-label jfn-required">Konfirmasi PIN Baru</label>
                        <input
                            type="password"
                            id="confirmPinInput"
                            name="confirm_pin"
                            class="form-control jfn-mono"
                            inputmode="numeric"
                            pattern="\d{6}"
                            maxlength="6"
                            required
                            autocomplete="new-password"
                            data-pin-digits
                        >
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-jfn-primary" data-jfn-loading-text="Menyimpan...">Simpan PIN</button>
                </div>
            </form>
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
                        Masukkan kata sandi akun Anda saat ini untuk menonaktifkan Authenticator. Setelah dinonaktifkan, login berikutnya akan memakai PIN atau Email OTP.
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

    document.querySelectorAll('[data-pin-digits]').forEach(function (inp) {
        inp.addEventListener('input', function () {
            inp.value = inp.value.replace(/\D/g, '').slice(0, 6);
        });
    });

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

    const timerBox = document.getElementById('totpEnrollTimerBox');
    const periodEl = document.getElementById('enrollPeriodRemaining');
    const windowEl = document.getElementById('enrollWindowRemaining');
    const confirmBtn = document.getElementById('btnConfirmTotp');
    const feedbackEl = document.getElementById('totpEnrollFeedback');
    const connStatusEl = document.getElementById('totpEnrollConnStatus');
    const confirmForm = document.getElementById('formConfirmTotp');

    const fmtSec = function (sec) {
        const s = Math.max(0, Math.floor(sec));
        const m = String(Math.floor(s / 60)).padStart(2, '0');
        const r = String(s % 60).padStart(2, '0');
        return m + ':' + r;
    };

    if (timerBox && periodEl && windowEl) {
        const serverNowUnix = parseInt(timerBox.dataset.serverNow || '0', 10) || Math.floor(Date.now() / 1000);
        const period = Math.max(1, parseInt(timerBox.dataset.period || '30', 10) || 30);
        const enrollExpUnix = parseInt(timerBox.dataset.enrollmentExpiresAt || '0', 10) || 0;
        const offsetMs = serverNowUnix * 1000 - Date.now();

        const tick = function () {
            const nowSec = Math.floor((Date.now() + offsetMs) / 1000);
            const remPeriod = period - (nowSec % period);
            periodEl.textContent = String(remPeriod).padStart(2, '0') + ' dtk';

            if (enrollExpUnix > 0) {
                const remWin = enrollExpUnix - nowSec;
                if (remWin <= 0) {
                    windowEl.textContent = 'Kedaluwarsa (00:00)';
                    windowEl.className = 'jfn-chip jfn-chip-red';
                    if (confirmBtn) confirmBtn.disabled = true;
                    if (feedbackEl) {
                        feedbackEl.className = 'jfn-alert jfn-alert-danger mb-2';
                        feedbackEl.textContent = 'Batas waktu konfirmasi aktivasi Authenticator (60 detik) telah habis. Klik Batal lalu mulai ulang.';
                    }
                    return;
                }
                windowEl.textContent = 'Batas konfirmasi ' + fmtSec(remWin);
            }
        };

        tick();
        setInterval(tick, 1000);
    }

    if (confirmForm && confirmBtn) {
        confirmForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (confirmBtn.disabled) return;

            const startMs = Date.now();
            const originalHtml = confirmBtn.innerHTML;
            confirmBtn.disabled = true;
            confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Memverifikasi...';

            if (feedbackEl) feedbackEl.classList.add('d-none');
            if (connStatusEl) {
                connStatusEl.classList.remove('d-none');
                connStatusEl.textContent = 'Menyambungkan ke server... 0,0 dtk';
            }

            const progressId = setInterval(function () {
                if (!connStatusEl) return;
                const elapsed = ((Date.now() - startMs) / 1000).toFixed(1).replace('.', ',');
                connStatusEl.textContent = 'Menyambungkan ke server... ' + elapsed + ' dtk';
            }, 100);

            const controller = new AbortController();
            const timeoutId = setTimeout(function () {
                controller.abort();
            }, 15000);

            const formData = new FormData(confirmForm);
            const csrfToken = JfnERP.getCsrfToken();

            fetch(confirmForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: formData,
                signal: controller.signal
            })
                .then(async function (res) {
                    const ct = res.headers.get('content-type') || '';
                    let data = null;
                    if (ct.includes('application/json')) {
                        try { data = await res.json(); } catch (_) { data = null; }
                    }
                    return { ok: res.ok, status: res.status, data: data };
                })
                .then(function (result) {
                    const payload = result.data || {};
                    if (payload.csrf && payload.csrf.hash) {
                        JfnERP.updateCsrfToken(payload.csrf.hash);
                    } else if (payload.csrf_hash) {
                        JfnERP.updateCsrfToken(payload.csrf_hash);
                    }

                    const elapsed = ((Date.now() - startMs) / 1000).toFixed(1).replace('.', ',');
                    if (result.ok && payload.status === 'success') {
                        if (connStatusEl) {
                            connStatusEl.textContent = 'Berhasil terhubung (' + elapsed + ' dtk). Mengalihkan...';
                        }
                        window.location.href = payload.redirect_url || window.location.href;
                        return;
                    }

                    if (feedbackEl) {
                        feedbackEl.className = 'jfn-alert jfn-alert-danger mb-2';
                        feedbackEl.textContent = payload.message || 'Gagal memverifikasi kode Authenticator. Silakan coba kembali.';
                    }
                    if (connStatusEl) {
                        connStatusEl.textContent = 'Selesai dalam ' + elapsed + ' dtk.';
                    }
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = originalHtml;
                })
                .catch(function (err) {
                    const isTimeout = err && err.name === 'AbortError';
                    if (feedbackEl) {
                        feedbackEl.className = 'jfn-alert jfn-alert-danger mb-2';
                        feedbackEl.textContent = isTimeout
                            ? 'Koneksi ke server melebihi batas waktu (15 detik). Silakan periksa jaringan Anda dan coba kembali.'
                            : 'Gagal terhubung ke server. Silakan periksa koneksi internet Anda dan coba kembali.';
                    }
                    if (connStatusEl) {
                        connStatusEl.classList.add('d-none');
                    }
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = originalHtml;
                })
                .finally(function () {
                    clearTimeout(timeoutId);
                    clearInterval(progressId);
                });
        });
    }
});
</script>
<?php $this->endSection(); ?>
