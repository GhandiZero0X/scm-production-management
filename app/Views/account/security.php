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
 * @var bool $lockScreenEnabled
 * @var string $idleLockLabel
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
$lockScreenEnabled       = (bool) ($lockScreenEnabled ?? true);
$idleLockLabel           = (string) ($idleLockLabel ?? '1 jam');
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
<?php $this->section('styles'); ?>
<style>
  .jfn-settings-shell {
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: none;
  }
  .jfn-settings-tabs {
    background: var(--bg-surface-alt, #f1f5f9);
    border-bottom: 1px solid var(--border-color, #cbd5e1);
    padding: 12px 24px 0;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }
  .jfn-settings-tab-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    border-radius: 10px 10px 0 0;
    border: 1px solid transparent;
    border-bottom: 0;
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--text-secondary, #334155);
    text-decoration: none;
    margin-bottom: -1px;
    transition: background-color 0.15s ease, color 0.15s ease;
  }
  .jfn-settings-tab-item:hover {
    color: var(--accent-primary, #e07a15);
    background: var(--bg-surface, #ffffff);
  }
  .jfn-settings-tab-item.is-active {
    background: var(--bg-surface, #ffffff);
    border-color: var(--border-color, #cbd5e1);
    color: var(--accent-primary, #e07a15);
    box-shadow: inset 0 3px 0 var(--accent-primary, #e07a15);
  }
  .jfn-settings-content {
    padding: 24px 28px;
    min-width: 0;
  }
  .jfn-settings-section {
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 14px;
    padding: 20px 22px;
    background: var(--bg-surface, #ffffff);
  }
  .jfn-settings-section + .jfn-settings-section {
    margin-top: 16px;
  }
  .jfn-settings-row {
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 12px;
    padding: 14px 16px;
    background: var(--bg-surface-alt, #f1f5f9);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
  }
  .jfn-settings-icon-box {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    border: 1px solid var(--border-color, #cbd5e1);
    background: var(--bg-surface, #ffffff);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--accent-primary, #e07a15);
    font-size: 1.15rem;
    flex-shrink: 0;
  }
  .jfn-settings-switch .form-check-input {
    width: 2.65rem;
    height: 1.45rem;
    cursor: pointer;
  }
  .jfn-settings-switch .form-check-input:checked {
    background-color: var(--accent-primary, #e07a15);
    border-color: var(--accent-primary, #e07a15);
  }
  .jfn-pin-info-box {
    background: var(--badge-warning-bg, #fef3c7);
    border: 1px solid var(--badge-warning-border, #d97706);
    border-radius: 10px;
    padding: 10px 14px;
    font-size: 0.86rem;
    color: var(--badge-warning-text, #92400e);
  }
  .jfn-pin-boxes {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 10px;
  }
  .jfn-pin-box {
    width: 100%;
    height: 48px;
    text-align: center;
    font-family: "Spline Sans Mono", monospace;
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--text-primary, #0f172a);
    background: var(--input-bg, #ffffff);
    border: 1.5px solid var(--input-border, #94a3b8);
    border-radius: 10px;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    -webkit-text-security: disc;
  }
  .jfn-pin-box:focus {
    border-color: var(--accent-primary, #e07a15);
    box-shadow: 0 0 0 3px rgba(224, 122, 21, 0.22);
  }
  .jfn-pin-box.is-invalid {
    border-color: var(--badge-danger-border, #dc2626);
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.16);
  }
  .jfn-pin-toggle-btn {
    border: 0;
    background: transparent;
    color: var(--accent-primary, #e07a15);
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
    padding: 0;
  }
  .jfn-pin-boxes.show-digits .jfn-pin-box {
    -webkit-text-security: none;
  }
  .jfn-btn-auth-orange {
    width: 100%;
    border: 0;
    border-radius: 10px;
    padding: 11px 16px;
    font-weight: 700;
    font-size: 0.95rem;
    color: #ffffff;
    background: var(--jfn-primary-gradient, linear-gradient(180deg, #f59e0b 0%, #e07a15 100%));
    box-shadow: none;
    transition: filter 0.15s ease, transform 0.1s ease;
  }
  .jfn-btn-auth-orange:hover {
    filter: brightness(0.96);
    color: #ffffff;
  }
  @media (max-width: 767.98px) {
    .jfn-settings-tabs {
      padding: 10px 16px 0;
    }
    .jfn-settings-content {
      padding: 18px 16px;
    }
  }
</style>
<?php $this->endSection(); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Pengaturan</h1>
        <p class="jfn-caption mt-1 mb-0">Kelola tampilan antarmuka, keamanan akun, dan perlindungan akses untuk <?= esc((string) ($user['full_name'] ?? '')) ?> (<?= esc((string) ($user['username'] ?? '')) ?>)</p>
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

<?php
$userRoleCode    = strtolower(trim((string) ($user['role_code'] ?? session()->get('role_code') ?? '')));
$isFieldRole     = in_array($userRoleCode, ['production', 'warehouse', 'qc_inspector', 'logistics'], true);
?>

<div class="jfn-settings-shell">
    <!-- Tab Menu Halaman Pengaturan -->
    <nav class="jfn-settings-tabs" role="tablist" aria-label="Menu Pengaturan">
        <a href="#tampilan-tema" class="jfn-settings-tab-item is-active" data-settings-tab="theme" role="tab" aria-selected="true">
            <i class="bi bi-palette"></i>
            <span>Tampilan &amp; Tema</span>
        </a>
        <a href="#keamanan-akun" class="jfn-settings-tab-item" data-settings-tab="security" role="tab" aria-selected="false">
            <i class="bi bi-shield-lock"></i>
            <span>Keamanan</span>
        </a>
    </nav>

    <!-- Konten Utama Pengaturan -->
    <div class="jfn-settings-content">
        <!-- Section 0: Tampilan & Tema Antarmuka -->
        <section class="jfn-settings-section mb-4" id="tampilan-tema" aria-labelledby="themeSettingsHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="jfn-h2 mb-1" id="themeSettingsHeading">Tampilan &amp; Tema Antarmuka</h2>
                    <p class="jfn-caption mb-0">Sesuaikan kontras dan warna antarmuka sesuai lingkungan kerja Anda (lapangan, gudang, atau ruang kantor).</p>
                </div>
                <span id="activeThemeBadge" class="jfn-chip jfn-chip-amber">Tema Aktif</span>
            </div>

            <?php if ($isFieldRole): ?>
                <div class="jfn-alert jfn-alert-info mb-3">
                    <div>
                        <i class="bi bi-brightness-high me-1" aria-hidden="true"></i>
                        <strong>Rekomendasi Peran Lapangan:</strong> Akun peran produksi, gudang, QC, dan logistik secara otomatis menggunakan mode <strong>Terang Kontras Tinggi (Lapangan / Outdoor)</strong> apabila belum memilih tema secara manual.
                    </div>
                </div>
            <?php endif; ?>

            <div class="jfn-theme-grid" role="radiogroup" aria-labelledby="themeSettingsHeading" id="themeRadioGroup">
                <!-- Pilihan 1: Outdoor / Terang Kontras Tinggi -->
                <label class="jfn-theme-card" data-theme-card="outdoor" for="themeOptionOutdoor">
                    <input
                        class="jfn-theme-card__input"
                        type="radio"
                        name="scm_ui_theme_choice"
                        id="themeOptionOutdoor"
                        value="outdoor"
                    >
                    <div class="jfn-theme-card__preview jfn-theme-card__preview--outdoor" aria-hidden="true">
                        <div class="jfn-theme-preview__sidebar">
                            <span class="jfn-theme-preview__bar" style="background:#C25E00; width:80%;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#0F172A;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#1E293B; width:65%;"></span>
                        </div>
                        <div class="jfn-theme-preview__main">
                            <span class="jfn-theme-preview__bar" style="background:#0F172A; width:60%;"></span>
                            <div class="jfn-theme-preview__surface">
                                <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#1E293B; width:75%;"></span>
                                <div class="jfn-theme-preview__badges">
                                    <span class="jfn-theme-preview__pill" style="background:#BBF7D0; border:1px solid #15803D;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#FDE68A; border:1px solid #B45309;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#FECACA; border:1px solid #B91C1C;"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="jfn-theme-card__head">
                        <span class="jfn-theme-card__title">Terang Kontras Tinggi (Lapangan / Outdoor)</span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        Teks pekat &amp; kontras tajam untuk area produksi, gudang, dan penggunaan di bawah cahaya terang.
                    </p>
                    <div class="jfn-theme-swatches" aria-hidden="true">
                        <span class="jfn-theme-swatch" style="background:#FFFFFF;" title="Permukaan #FFFFFF"></span>
                        <span class="jfn-theme-swatch" style="background:#F1F5F9;" title="Latar #F1F5F9"></span>
                        <span class="jfn-theme-swatch" style="background:#0F172A;" title="Teks #0F172A"></span>
                        <span class="jfn-theme-swatch" style="background:#64748B;" title="Border #64748B"></span>
                        <span class="jfn-theme-swatch" style="background:#C25E00;" title="Aksen #C25E00"></span>
                    </div>
                </label>

                <!-- Pilihan 2: Dark Mode Office -->
                <label class="jfn-theme-card" data-theme-card="dark" for="themeOptionDark">
                    <input
                        class="jfn-theme-card__input"
                        type="radio"
                        name="scm_ui_theme_choice"
                        id="themeOptionDark"
                        value="dark"
                    >
                    <div class="jfn-theme-card__preview jfn-theme-card__preview--dark" aria-hidden="true">
                        <div class="jfn-theme-preview__sidebar">
                            <span class="jfn-theme-preview__bar" style="background:#F59E0B; width:80%;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#F8FAFC;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#CBD5E1; width:65%;"></span>
                        </div>
                        <div class="jfn-theme-preview__main">
                            <span class="jfn-theme-preview__bar" style="background:#F8FAFC; width:60%;"></span>
                            <div class="jfn-theme-preview__surface">
                                <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#CBD5E1; width:75%;"></span>
                                <div class="jfn-theme-preview__badges">
                                    <span class="jfn-theme-preview__pill" style="background:#123224; border:1px solid #22C55E;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#36250E; border:1px solid #F59E0B;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#3A161A; border:1px solid #EF4444;"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="jfn-theme-card__head">
                        <span class="jfn-theme-card__title">Gelap (Dark Mode Office)</span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        Latar gelap nyaman di mata untuk penggunaan di ruang kantor.
                    </p>
                    <div class="jfn-theme-swatches" aria-hidden="true">
                        <span class="jfn-theme-swatch" style="background:#0B1120;" title="Latar #0B1120"></span>
                        <span class="jfn-theme-swatch" style="background:#1E293B;" title="Permukaan #1E293B"></span>
                        <span class="jfn-theme-swatch" style="background:#F8FAFC;" title="Teks #F8FAFC"></span>
                        <span class="jfn-theme-swatch" style="background:#334155;" title="Border #334155"></span>
                        <span class="jfn-theme-swatch" style="background:#F59E0B;" title="Aksen #F59E0B"></span>
                    </div>
                </label>

                <!-- Pilihan 3: Terang Standar -->
                <label class="jfn-theme-card" data-theme-card="light" for="themeOptionLight">
                    <input
                        class="jfn-theme-card__input"
                        type="radio"
                        name="scm_ui_theme_choice"
                        id="themeOptionLight"
                        value="light"
                    >
                    <div class="jfn-theme-card__preview jfn-theme-card__preview--light" aria-hidden="true">
                        <div class="jfn-theme-preview__sidebar">
                            <span class="jfn-theme-preview__bar" style="background:#E07A15; width:80%;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#0F172A;"></span>
                            <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#475569; width:65%;"></span>
                        </div>
                        <div class="jfn-theme-preview__main">
                            <span class="jfn-theme-preview__bar" style="background:#0F172A; width:60%;"></span>
                            <div class="jfn-theme-preview__surface">
                                <span class="jfn-theme-preview__bar jfn-theme-preview__bar--short" style="background:#334155; width:75%;"></span>
                                <div class="jfn-theme-preview__badges">
                                    <span class="jfn-theme-preview__pill" style="background:#DCFCE7; border:1px solid #15803D;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#FEF3C7; border:1px solid #D97706;"></span>
                                    <span class="jfn-theme-preview__pill" style="background:#FEF2F2; border:1px solid #DC2626;"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="jfn-theme-card__head">
                        <span class="jfn-theme-card__title">Terang Standar</span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        Tampilan terang bawaan sistem.
                    </p>
                    <div class="jfn-theme-swatches" aria-hidden="true">
                        <span class="jfn-theme-swatch" style="background:#F8FAFC;" title="Latar #F8FAFC"></span>
                        <span class="jfn-theme-swatch" style="background:#FFFFFF;" title="Permukaan #FFFFFF"></span>
                        <span class="jfn-theme-swatch" style="background:#0F172A;" title="Teks #0F172A"></span>
                        <span class="jfn-theme-swatch" style="background:#CBD5E1;" title="Border #CBD5E1"></span>
                        <span class="jfn-theme-swatch" style="background:#E07A15;" title="Aksen #E07A15"></span>
                    </div>
                </label>
            </div>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 pt-3 border-top">
                <div class="jfn-caption mb-0">
                    <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
                    Tema diterapkan seketika, sinkron antar tab, dan tersimpan otomatis di perangkat ini tanpa mengubah data akun di server.
                </div>
                <button type="button" id="btnSaveThemePreference" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> Simpan Preferensi Tema
                </button>
            </div>
        </section>

        <div class="mb-4 pt-2" id="keamanan-akun">
            <h2 class="jfn-h2 mb-1">Pengaturan Keamanan</h2>
            <p class="jfn-caption mb-0">Kelola metode verifikasi multi-faktor, PIN offline, dan keamanan sesi masuk akun Anda.</p>
        </div>

        <!-- Section 1: PIN (Offline) -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0">PIN (Offline)</h3>
                    <div class="jfn-caption mt-1">PIN 6 digit digunakan sebagai verifikasi masuk secara offline maupun cadangan apabila Authenticator tidak tersedia.</div>
                </div>
                <?php if ($hasPin): ?>
                    <span class="jfn-chip jfn-chip-green">Sudah Diatur</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">Belum Diatur</span>
                <?php endif; ?>
            </div>

            <div class="jfn-settings-row">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="jfn-settings-icon-box" aria-hidden="true">
                        <i class="bi bi-key"></i>
                    </span>
                    <div>
                        <div class="fw-semibold" style="color: var(--text-primary);">Status PIN 6 Digit</div>
                        <div class="jfn-caption mt-1">
                            Terakhir diperbarui:
                            <span class="jfn-mono"><?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?></span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-jfn-primary" data-bs-toggle="modal" data-bs-target="#changePinModal">
                    <i class="bi bi-key"></i> <?= $hasPin ? 'Ubah PIN' : 'Atur PIN' ?>
                </button>
            </div>
        </section>

        <!-- Section 2: Authenticator (TOTP) / 2FA -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0">Verifikasi Dua Langkah — Authenticator (TOTP)</h3>
                    <div class="jfn-caption mt-1">Kode 6 digit berbasis waktu 30 detik (batas validasi maksimal 1 menit / 60 detik).</div>
                </div>
                <?php if ($totpActive): ?>
                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Belum Aktif</span>
                <?php endif; ?>
            </div>

            <?php if ($totpActive): ?>
                <div class="jfn-settings-row" style="background: var(--jfn-green-bg); border-color: var(--jfn-green-border);">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="jfn-settings-icon-box" style="color: var(--jfn-green-text); border-color: var(--jfn-green-border);" aria-hidden="true">
                            <i class="bi bi-shield-check"></i>
                        </span>
                        <div>
                            <div class="fw-semibold" style="color: var(--jfn-green-text);">Authenticator aktif melindungi akun Anda</div>
                            <div class="jfn-caption mt-1">
                                Diaktifkan pada: <span class="jfn-mono"><?= formatDisplayWib((string) $user['totp_enabled_at'], 'd/m/Y H:i', '—') ?></span>
                            </div>
                        </div>
                    </div>
                    <?php if ($hasPin): ?>
                        <button type="button" class="btn-jfn-danger-outline" data-bs-toggle="modal" data-bs-target="#disableTotpModal">
                            <i class="bi bi-shield-x"></i> Nonaktifkan Authenticator
                        </button>
                    <?php endif; ?>
                </div>
                <?php if (! $hasPin): ?>
                    <div class="jfn-alert jfn-alert-warning mt-3 mb-0">
                        <div>Authenticator tidak dapat dinonaktifkan karena akun Anda belum memiliki PIN 6 digit.</div>
                    </div>
                <?php endif; ?>

            <?php elseif ($enrollment !== null): ?>
                <div class="jfn-settings-row d-block" style="background: var(--bg-surface);">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5 text-center">
                            <div class="p-3 rounded border jfn-qr-surface d-inline-block">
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
                                style="background: var(--badge-warning-bg); border-color: var(--badge-warning-border) !important; font-size: 0.86rem; color: var(--badge-warning-text);"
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
                            <div id="totpEnrollConnStatus" class="jfn-caption mb-2 d-none" style="color: var(--badge-warning-text);" aria-live="polite"></div>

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
                </div>

            <?php else: ?>
                <div class="jfn-settings-row">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="jfn-settings-icon-box" aria-hidden="true">
                            <i class="bi bi-shield"></i>
                        </span>
                        <div>
                            <div class="fw-semibold" style="color: var(--text-primary);">Aktifkan Authenticator (TOTP)</div>
                            <div class="jfn-caption mt-1">Tambahkan lapisan verifikasi tambahan melalui aplikasi Authenticator di ponsel Anda.</div>
                        </div>
                    </div>
                    <form method="post" action="<?= site_url('account/security/totp/start') ?>" data-jfn-lock-submit class="m-0">
                        <?= csrf_field() ?>
                        <?php if ($isOnboarding): ?>
                            <input type="hidden" name="onboarding" value="1">
                        <?php endif; ?>
                        <button type="submit" class="btn-jfn-primary">
                            <i class="bi bi-qr-code-scan"></i> Aktifkan Authenticator
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <!-- Section 3: Kunci Layar Otomatis (Lock Screen) -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0">Kunci Layar Otomatis (Lock Screen)</h3>
                    <div class="jfn-caption mt-1">
                        Jika aktif, layar otomatis terkunci setelah <?= esc($idleLockLabel) ?> tanpa aktivitas dan meminta PIN 6 digit untuk membuka kembali. Batas sesi masuk maksimal 1 hari dan Single Active Session tetap berlaku.
                    </div>
                </div>
                <?php if ($lockScreenEnabled): ?>
                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                <?php endif; ?>
            </div>

            <form method="post" action="<?= site_url('account/security/lock-screen') ?>" class="jfn-settings-row">
                <?= csrf_field() ?>
                <input type="hidden" name="lock_screen_enabled" value="0">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="jfn-settings-icon-box" aria-hidden="true">
                        <i class="bi bi-lock"></i>
                    </span>
                    <div>
                        <label class="fw-semibold mb-0" for="lockScreenSwitch" style="color: var(--text-primary); cursor: pointer;">
                            <?= $lockScreenEnabled ? 'Kunci layar otomatis sedang aktif' : 'Kunci layar otomatis sedang nonaktif' ?>
                        </label>
                        <div class="jfn-caption mt-1">
                            <?= $lockScreenEnabled
                                ? 'Layar akan terkunci setelah ' . esc($idleLockLabel) . ' tanpa aktivitas.'
                                : 'Layar tidak akan terkunci otomatis saat Anda tidak aktif.' ?>
                        </div>
                    </div>
                </div>
                <div class="form-check form-switch jfn-settings-switch m-0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="lockScreenSwitch"
                        name="lock_screen_enabled"
                        value="1"
                        <?= $lockScreenEnabled ? 'checked' : '' ?>
                        onchange="this.form.submit()"
                    >
                </div>
                <noscript>
                    <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Simpan Pengaturan</button>
                </noscript>
            </form>
        </section>

        <!-- Section 4: Kode Pemulihan (Khusus Admin Master Data) -->
        <?php if ($isAdminMaster): ?>
            <section class="jfn-settings-section">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h3 class="jfn-h3 mb-0">Kode Pemulihan (Admin Master Data)</h3>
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

                <div class="jfn-settings-row">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="jfn-settings-icon-box" aria-hidden="true">
                            <i class="bi bi-life-preserver"></i>
                        </span>
                        <div>
                            <div class="fw-semibold" style="color: var(--text-primary);">Perbarui Kode Darurat</div>
                            <div class="jfn-caption mt-1">Membuat ulang akan menonaktifkan kode lama dan menghasilkan 8 kode baru.</div>
                        </div>
                    </div>
                    <form method="post" action="<?= site_url('account/security/recovery-codes/regenerate') ?>" class="d-inline js-confirm-form m-0"
                        data-confirm-title="Buat Ulang Kode Pemulihan"
                        data-confirm-msg="Semua kode pemulihan lama yang belum dipakai akan dinonaktifkan dan diganti dengan 8 kode baru. Lanjutkan?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-secondary">
                            <i class="bi bi-arrow-repeat"></i> Buat Ulang Kode Pemulihan
                        </button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="changePinModal" tabindex="-1" aria-labelledby="changePinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content jfn-modal" style="border-radius: 18px;">
            <form id="changePinForm" method="post" action="<?= site_url('account/security/pin') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <div class="w-100 text-center position-relative">
                        <button type="button" class="btn-close position-absolute end-0 top-0" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        <div class="d-inline-flex align-items-center gap-2 mb-2">
                            <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara" width="32" height="32" style="object-fit: contain; border: 0; box-shadow: none; background: transparent;">
                            <div class="text-start lh-sm">
                                <div class="fw-bold" style="font-size: 0.85rem; color: var(--text-primary);">PT Jatim Food Nusantara</div>
                                <div style="font-size: 0.72rem; color: var(--accent-primary); font-weight: 600;">Keamanan Akun</div>
                            </div>
                        </div>
                        <h2 class="modal-title fw-bold mb-1" id="changePinModalLabel" style="font-size: 1.35rem; color: var(--text-primary);"><?= $hasPin ? 'Ubah PIN (6 Digit)' : 'Atur PIN (6 Digit)' ?></h2>
                        <div class="jfn-caption">Akun: <?= esc((string) ($user['full_name'] ?? '')) ?> (<?= esc((string) ($user['username'] ?? '')) ?>)</div>
                    </div>
                </div>
                <div class="modal-body px-4 pt-3 pb-4">
                    <div class="jfn-pin-info-box mb-3">
                        <?php if ($hasPin): ?>
                            Masukkan <strong>PIN saat ini</strong>, lalu isi <strong>PIN 6 digit</strong> baru untuk verifikasi masuk mode offline.
                        <?php else: ?>
                            Isi <strong>PIN 6 digit</strong> baru untuk verifikasi masuk mode offline.
                        <?php endif; ?>
                    </div>

                    <div id="changePinClientError" class="jfn-alert jfn-alert-danger d-none py-2 px-3 mb-3" role="alert"></div>

                    <?php if ($hasPin): ?>
                        <div class="mb-3" data-pin-group="currentPinInput">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label jfn-label jfn-required mb-0">PIN Saat Ini (6 Digit)</label>
                                <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="currentPinBoxes">Tampilkan</button>
                            </div>
                            <input type="hidden" id="currentPinInput" name="current_pin">
                            <div class="jfn-pin-boxes" id="currentPinBoxes" aria-label="PIN Saat Ini 6 Digit">
                                <?php for ($i = 0; $i < 6; $i++): ?>
                                    <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="current-password" aria-label="Digit PIN saat ini ke-<?= $i + 1 ?>">
                                <?php endfor; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3" data-pin-group="newPinInput">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label jfn-label jfn-required mb-0">PIN Baru (6 Digit)</label>
                            <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="newPinBoxes">Tampilkan</button>
                        </div>
                        <input type="hidden" id="newPinInput" name="new_pin">
                        <div class="jfn-pin-boxes" id="newPinBoxes" aria-label="PIN Baru 6 Digit">
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="new-password" aria-label="Digit PIN baru ke-<?= $i + 1 ?>">
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="mb-4" data-pin-group="confirmPinInput">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label jfn-label jfn-required mb-0">Konfirmasi PIN Baru</label>
                            <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="confirmPinBoxes">Tampilkan</button>
                        </div>
                        <input type="hidden" id="confirmPinInput" name="confirm_pin">
                        <div class="jfn-pin-boxes" id="confirmPinBoxes" aria-label="Konfirmasi PIN Baru 6 Digit">
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="new-password" aria-label="Digit konfirmasi PIN ke-<?= $i + 1 ?>">
                            <?php endfor; ?>
                        </div>
                    </div>

                    <button id="btnSubmitChangePin" type="submit" class="jfn-btn-auth-orange">
                        Simpan PIN
                    </button>
                    <div class="text-center mt-2">
                        <button type="button" class="btn-jfn-ghost btn-jfn-sm" style="color: var(--accent-primary);" data-bs-dismiss="modal">Batal</button>
                    </div>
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
                        Masukkan kata sandi akun Anda saat ini untuk menonaktifkan Authenticator. Setelah dinonaktifkan, masuk berikutnya akan memakai PIN atau Email OTP.
                    </p>
                    <label for="current_password" class="form-label jfn-label jfn-required">Kata Sandi Saat Ini</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-jfn-danger">Nonaktifkan Authenticator</button>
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
    // Theme Switcher ("Tampilan & Tema Antarmuka")
    const themeRadios = Array.from(document.querySelectorAll('input[name="scm_ui_theme_choice"]'));
    const themeCards = Array.from(document.querySelectorAll('[data-theme-card]'));
    const activeThemeBadge = document.getElementById('activeThemeBadge');
    const saveThemeBtn = document.getElementById('btnSaveThemePreference');
    const settingsTabLinks = Array.from(document.querySelectorAll('[data-settings-tab]'));

    const themeLabelMap = (window.JfnERP && window.JfnERP.THEME_LABELS) || {
        outdoor: 'Terang Kontras Tinggi (Lapangan / Outdoor)',
        dark: 'Gelap (Dark Mode Office)',
        light: 'Terang Standar',
    };

    const syncThemeUi = function (theme) {
        const resolved = themeLabelMap[theme] ? theme : 'light';
        themeRadios.forEach(function (radio) {
            radio.checked = radio.value === resolved;
        });
        themeCards.forEach(function (card) {
            card.classList.toggle('is-selected', card.getAttribute('data-theme-card') === resolved);
        });
        if (activeThemeBadge) {
            activeThemeBadge.textContent = 'Aktif: ' + (themeLabelMap[resolved] || resolved);
            activeThemeBadge.className = 'jfn-chip ' + (resolved === 'dark' ? 'jfn-chip-blue' : (resolved === 'outdoor' ? 'jfn-chip-amber' : 'jfn-chip-gray'));
        }
    };

    if (themeRadios.length > 0) {
        const currentTheme = (window.JfnERP && typeof window.JfnERP.getTheme === 'function')
            ? window.JfnERP.getTheme()
            : (document.documentElement.getAttribute('data-theme') || 'light');
        syncThemeUi(currentTheme);

        themeRadios.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (!radio.checked) return;
                const chosen = radio.value;
                const label = themeLabelMap[chosen] || chosen;
                if (window.JfnERP && typeof window.JfnERP.applyTheme === 'function') {
                    window.JfnERP.applyTheme(chosen, {
                        persist: true,
                        notify: true,
                        notifyMessage: 'Tema antarmuka diubah ke ' + label + '.',
                    });
                } else {
                    document.documentElement.setAttribute('data-theme', chosen);
                    document.documentElement.setAttribute('data-bs-theme', chosen === 'dark' ? 'dark' : 'light');
                }
                syncThemeUi(chosen);
            });
        });

        if (saveThemeBtn) {
            saveThemeBtn.addEventListener('click', function () {
                const checked = themeRadios.find(function (r) { return r.checked; });
                const chosen = checked ? checked.value : ((window.JfnERP && window.JfnERP.getTheme()) || 'light');
                const label = themeLabelMap[chosen] || chosen;
                if (window.JfnERP && typeof window.JfnERP.applyTheme === 'function') {
                    window.JfnERP.applyTheme(chosen, {
                        persist: true,
                        notify: true,
                        notifyMessage: 'Preferensi tema "' + label + '" berhasil disimpan.',
                    });
                }
                syncThemeUi(chosen);
            });
        }

        window.addEventListener('jfn:theme-change', function (evt) {
            if (evt && evt.detail && evt.detail.theme) {
                syncThemeUi(evt.detail.theme);
            }
        });
    }

    settingsTabLinks.forEach(function (tabLink) {
        tabLink.addEventListener('click', function () {
            settingsTabLinks.forEach(function (item) {
                const isThis = item === tabLink;
                item.classList.toggle('is-active', isThis);
                item.setAttribute('aria-selected', isThis ? 'true' : 'false');
            });
        });
    });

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

    // 6-digit auth-style PIN boxes inside #changePinModal
    const setupPinGroup = function (groupEl) {
        const hiddenId = groupEl.getAttribute('data-pin-group');
        const hiddenEl = hiddenId ? document.getElementById(hiddenId) : null;
        const boxes = Array.from(groupEl.querySelectorAll('.jfn-pin-box'));
        if (!hiddenEl || boxes.length !== 6) return;

        const sync = function () {
            hiddenEl.value = boxes.map(function (b) { return b.value; }).join('');
        };

        boxes.forEach(function (box, idx) {
            box.addEventListener('input', function () {
                const digit = box.value.replace(/\D/g, '').slice(-1);
                box.value = digit;
                box.classList.remove('is-invalid');
                sync();
                if (digit && idx < boxes.length - 1) {
                    boxes[idx + 1].focus();
                }
            });

            box.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !box.value && idx > 0) {
                    boxes[idx - 1].value = '';
                    boxes[idx - 1].focus();
                    sync();
                } else if (e.key === 'ArrowLeft' && idx > 0) {
                    boxes[idx - 1].focus();
                } else if (e.key === 'ArrowRight' && idx < boxes.length - 1) {
                    boxes[idx + 1].focus();
                }
            });

            box.addEventListener('paste', function (e) {
                e.preventDefault();
                const pasted = ((e.clipboardData || window.clipboardData).getData('text') || '').replace(/\D/g, '').slice(0, 6);
                if (!pasted) return;
                pasted.split('').forEach(function (ch, i) {
                    if (boxes[i]) {
                        boxes[i].value = ch;
                        boxes[i].classList.remove('is-invalid');
                    }
                });
                sync();
                const focusIdx = Math.min(pasted.length, boxes.length - 1);
                boxes[focusIdx].focus();
            });
        });
    };

    document.querySelectorAll('[data-pin-group]').forEach(setupPinGroup);

    document.querySelectorAll('[data-toggle-pin-visibility]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-toggle-pin-visibility');
            const target = targetId ? document.getElementById(targetId) : null;
            if (!target) return;
            const shown = target.classList.toggle('show-digits');
            btn.textContent = shown ? 'Sembunyikan' : 'Tampilkan';
        });
    });

    const changePinForm = document.getElementById('changePinForm');
    const changePinErr = document.getElementById('changePinClientError');
    if (changePinForm) {
        const submitPinBtn = document.getElementById('btnSubmitChangePin');
        changePinForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const currentPinEl = document.getElementById('currentPinInput');
            const currentPin = currentPinEl ? currentPinEl.value : '';
            const newPin = document.getElementById('newPinInput')?.value || '';
            const confirmPin = document.getElementById('confirmPinInput')?.value || '';
            const showErr = function (msg) {
                if (changePinErr) {
                    changePinErr.textContent = msg;
                    changePinErr.classList.remove('d-none');
                }
            };
            if (changePinErr) changePinErr.classList.add('d-none');

            if (currentPinEl && !/^\d{6}$/.test(currentPin)) {
                document.querySelectorAll('#currentPinBoxes .jfn-pin-box').forEach(function (b) {
                    if (!b.value) b.classList.add('is-invalid');
                });
                showErr('PIN Saat Ini harus terdiri dari 6 digit angka.');
                const firstEmpty = Array.from(document.querySelectorAll('#currentPinBoxes .jfn-pin-box')).find(function (b) { return !b.value; });
                if (firstEmpty) firstEmpty.focus();
                return;
            }
            if (!/^\d{6}$/.test(newPin)) {
                document.querySelectorAll('#newPinBoxes .jfn-pin-box').forEach(function (b) {
                    if (!b.value) b.classList.add('is-invalid');
                });
                showErr('PIN Baru harus terdiri dari 6 digit angka.');
                const firstEmpty = Array.from(document.querySelectorAll('#newPinBoxes .jfn-pin-box')).find(function (b) { return !b.value; });
                if (firstEmpty) firstEmpty.focus();
                return;
            }
            if (!/^\d{6}$/.test(confirmPin)) {
                document.querySelectorAll('#confirmPinBoxes .jfn-pin-box').forEach(function (b) {
                    if (!b.value) b.classList.add('is-invalid');
                });
                showErr('Konfirmasi PIN Baru harus terdiri dari 6 digit angka.');
                const firstEmpty = Array.from(document.querySelectorAll('#confirmPinBoxes .jfn-pin-box')).find(function (b) { return !b.value; });
                if (firstEmpty) firstEmpty.focus();
                return;
            }
            if (newPin !== confirmPin) {
                showErr('PIN Baru dan Konfirmasi PIN Baru tidak sama.');
                return;
            }

            const origText = submitPinBtn ? submitPinBtn.innerHTML : 'Simpan PIN';
            if (submitPinBtn) {
                submitPinBtn.disabled = true;
                submitPinBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menyimpan...';
            }

            const formData = new FormData(changePinForm);
            const csrfToken = (window.JfnERP && typeof window.JfnERP.getCsrfToken === 'function')
                ? window.JfnERP.getCsrfToken()
                : '';

            fetch(changePinForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: formData
            })
                .then(async function (res) {
                    if (res.redirected && res.url && res.url.includes('/login')) {
                        window.location.href = res.url;
                        return null;
                    }
                    let data = null;
                    try { data = await res.json(); } catch (_) { data = null; }
                    return { ok: res.ok, status: res.status, data: data };
                })
                .then(function (result) {
                    if (!result) return;
                    const payload = result.data || {};
                    if (window.JfnERP && typeof window.JfnERP.updateCsrfToken === 'function') {
                        if (payload.csrf && payload.csrf.hash) {
                            window.JfnERP.updateCsrfToken(payload.csrf.hash);
                        } else if (payload.csrf_hash) {
                            window.JfnERP.updateCsrfToken(payload.csrf_hash);
                        }
                    }

                    if (result.status === 401) {
                        showErr('Sesi Anda telah berakhir. Mengalihkan ke halaman masuk...');
                        setTimeout(function () { window.location.href = '<?= site_url('login') ?>'; }, 1000);
                        return;
                    }

                    if (result.ok && payload.status === 'success') {
                        if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
                            window.JfnERP.toast(payload.message || 'PIN berhasil diperbarui.', 'success');
                        }
                        window.location.reload();
                        return;
                    }

                    showErr(payload.message || 'Gagal memperbarui PIN. Silakan periksa kembali PIN Anda.');
                })
                .catch(function () {
                    showErr('Gagal terhubung ke server. Silakan coba kembali.');
                })
                .finally(function () {
                    if (submitPinBtn) {
                        submitPinBtn.disabled = false;
                        submitPinBtn.innerHTML = origText;
                    }
                });
        });
    }

    const changePinModal = document.getElementById('changePinModal');
    if (changePinModal) {
        changePinModal.addEventListener('hidden.bs.modal', function () {
            if (changePinErr) changePinErr.classList.add('d-none');
            changePinModal.querySelectorAll('.jfn-pin-box').forEach(function (b) {
                b.value = '';
                b.classList.remove('is-invalid');
            });
            const curHidden = document.getElementById('currentPinInput');
            const newHidden = document.getElementById('newPinInput');
            const confHidden = document.getElementById('confirmPinInput');
            if (curHidden) curHidden.value = '';
            if (newHidden) newHidden.value = '';
            if (confHidden) confHidden.value = '';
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
