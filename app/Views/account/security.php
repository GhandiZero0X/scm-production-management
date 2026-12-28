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
$activeLocale            = \App\Filters\LocaleFilter::normalize($activeLocale ?? ui_locale());
$newRecoveryCodes        = session()->getFlashdata('new_recovery_codes');
$newRecoveryCodes        = is_array($newRecoveryCodes) ? $newRecoveryCodes : [];
$activeLocaleLabel       = lang('Common.language.option_' . $activeLocale . '_title');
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
  .jfn-settings-pane {
    display: none;
  }
  .jfn-settings-pane.is-active {
    display: block;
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
  .jfn-lang-card__badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    background: var(--bg-surface-alt, #f1f5f9);
    border: 1px solid var(--border-color, #cbd5e1);
    color: var(--text-primary, #0f172a);
    align-self: flex-start;
  }
  .jfn-theme-card.is-selected .jfn-lang-card__badge {
    background: var(--badge-warning-bg, #fef3c7);
    border-color: var(--accent-primary, #e07a15);
    color: var(--badge-warning-text, #92400e);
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
        <h1 class="jfn-h1"><?= esc(lang('Common.settings.page_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Common.settings.subtitle', ['name' => (string) ($user['full_name'] ?? ''), 'username' => (string) ($user['username'] ?? '')])) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= esc($dashboardUrl) ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc($isOnboarding ? lang('Common.actions.go_dashboard') : lang('Common.actions.back_dashboard')) ?>
        </a>
    </div>
</div>

<?php if ($isOnboarding): ?>
    <div class="jfn-alert jfn-alert-info">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100">
            <div>
                <strong><?= esc(lang('Common.settings.onboarding_title')) ?></strong>
                <?= esc(lang('Common.settings.onboarding_desc')) ?>
            </div>
            <a href="<?= esc($dashboardUrl) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.go_dashboard')) ?></a>
        </div>
    </div>
<?php endif; ?>

<?php
$userRoleCode    = strtolower(trim((string) ($user['role_code'] ?? session()->get('role_code') ?? '')));
$isFieldRole     = in_array($userRoleCode, ['production', 'warehouse', 'qc_inspector', 'logistics'], true);
?>

<div class="jfn-settings-shell">
    <!-- Tab Menu Halaman Pengaturan -->
    <nav class="jfn-settings-tabs" role="tablist" aria-label="<?= esc(lang('Common.settings.tab_aria'), 'attr') ?>">
        <a href="#tampilan-tema" class="jfn-settings-tab-item is-active" data-settings-tab="theme" role="tab" aria-selected="true">
            <i class="bi bi-palette"></i>
            <span><?= esc(lang('Common.settings.tab_theme')) ?></span>
        </a>
        <a href="#bahasa-antarmuka" class="jfn-settings-tab-item" data-settings-tab="language" role="tab" aria-selected="false">
            <i class="bi bi-translate"></i>
            <span><?= esc(lang('Common.settings.tab_language')) ?></span>
        </a>
        <a href="#keamanan-akun" class="jfn-settings-tab-item" data-settings-tab="security" role="tab" aria-selected="false">
            <i class="bi bi-shield-lock"></i>
            <span><?= esc(lang('Common.settings.tab_security')) ?></span>
        </a>
    </nav>

    <!-- Konten Utama Pengaturan -->
    <div class="jfn-settings-content">
        <!-- Tab Pane 1: Tampilan & Tema Antarmuka -->
        <div class="jfn-settings-pane is-active" data-settings-pane="theme" role="tabpanel">
        <section class="jfn-settings-section" id="tampilan-tema" aria-labelledby="themeSettingsHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="jfn-h2 mb-1" id="themeSettingsHeading"><?= ui_locale() === 'default' ? 'Tampilan &amp; Tema Antarmuka' : esc(lang('Common.settings.theme_heading')) ?></h2>
                    <p class="jfn-caption mb-0"><?= esc(lang('Common.settings.theme_subtitle')) ?></p>
                </div>
                <span id="activeThemeBadge" class="jfn-chip jfn-chip-amber"><?= esc(lang('Common.settings.theme_active_badge')) ?></span>
            </div>

            <?php if ($isFieldRole): ?>
                <div class="jfn-alert jfn-alert-info mb-3">
                    <div>
                        <i class="bi bi-brightness-high me-1" aria-hidden="true"></i>
                        <strong><?= esc(lang('Common.settings.field_role_rec_title')) ?></strong> <?= esc(lang('Common.settings.field_role_rec_desc')) ?>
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
                        <span class="jfn-theme-card__title"><?= ui_locale() === 'default' ? 'Terang Kontras Tinggi (Lapangan / Outdoor)' : esc(lang('Common.settings.theme_outdoor_title')) ?></span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        <?= esc(lang('Common.settings.theme_outdoor_desc')) ?>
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
                        <span class="jfn-theme-card__title"><?= ui_locale() === 'default' ? 'Gelap (Dark Mode Office)' : esc(lang('Common.settings.theme_dark_title')) ?></span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        <?= esc(lang('Common.settings.theme_dark_desc')) ?>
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
                        <span class="jfn-theme-card__title"><?= ui_locale() === 'default' ? 'Terang Standar' : esc(lang('Common.settings.theme_light_title')) ?></span>
                        <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                    </div>
                    <p class="jfn-theme-card__desc">
                        <?= esc(lang('Common.settings.theme_light_desc')) ?>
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
                    <?= esc(lang('Common.settings.theme_footer_hint')) ?>
                </div>
                <button type="button" id="btnSaveThemePreference" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> <?= ui_locale() === 'default' ? 'Simpan Preferensi Tema' : esc(lang('Common.settings.theme_save_btn')) ?>
                </button>
            </div>
        </section>
        </div>

        <!-- Tab Pane 2: Bahasa Antarmuka -->
        <div class="jfn-settings-pane" data-settings-pane="language" role="tabpanel">
        <section class="jfn-settings-section" id="bahasa-antarmuka" aria-labelledby="languageSettingsHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="jfn-h2 mb-1" id="languageSettingsHeading"><?= esc(lang('Common.language.heading')) ?></h2>
                    <p class="jfn-caption mb-0"><?= esc(lang('Common.language.subtitle')) ?></p>
                </div>
                <span id="activeLanguageBadge" class="jfn-chip jfn-chip-blue"><?= esc(lang('Common.language.active_badge', ['language' => $activeLocaleLabel])) ?></span>
            </div>

            <form method="post" action="<?= site_url('account/security/locale') ?>" id="languageSettingsForm" data-jfn-lock-submit>
                <?= csrf_field() ?>
                <div class="jfn-theme-grid" role="radiogroup" aria-labelledby="languageSettingsHeading" id="languageRadioGroup">
                    <!-- Pilihan 1: Default Sistem (Indonesia + Standar ERP) -->
                    <label class="jfn-theme-card <?= $activeLocale === 'default' ? 'is-selected' : '' ?>" data-locale-card="default" for="localeOptionDefault">
                        <input
                            class="jfn-theme-card__input"
                            type="radio"
                            name="ui_locale"
                            id="localeOptionDefault"
                            value="default"
                            <?= $activeLocale === 'default' ? 'checked' : '' ?>
                        >
                        <span class="jfn-lang-card__badge">
                            <i class="bi bi-globe2" aria-hidden="true"></i>
                            <span><?= esc(lang('Common.language.option_default_badge')) ?></span>
                        </span>
                        <div class="jfn-theme-card__head">
                            <span class="jfn-theme-card__title"><?= esc(lang('Common.language.option_default_title')) ?></span>
                            <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                        </div>
                        <p class="jfn-theme-card__desc mb-0">
                            <?= esc(lang('Common.language.option_default_desc')) ?>
                        </p>
                    </label>

                    <!-- Pilihan 2: Bahasa Indonesia -->
                    <label class="jfn-theme-card <?= $activeLocale === 'id' ? 'is-selected' : '' ?>" data-locale-card="id" for="localeOptionId">
                        <input
                            class="jfn-theme-card__input"
                            type="radio"
                            name="ui_locale"
                            id="localeOptionId"
                            value="id"
                            <?= $activeLocale === 'id' ? 'checked' : '' ?>
                        >
                        <span class="jfn-lang-card__badge">
                            <i class="bi bi-translate" aria-hidden="true"></i>
                            <span><?= esc(lang('Common.language.option_id_badge')) ?></span>
                        </span>
                        <div class="jfn-theme-card__head">
                            <span class="jfn-theme-card__title"><?= esc(lang('Common.language.option_id_title')) ?></span>
                            <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                        </div>
                        <p class="jfn-theme-card__desc mb-0">
                            <?= esc(lang('Common.language.option_id_desc')) ?>
                        </p>
                    </label>

                    <!-- Pilihan 3: English (Bahasa Inggris) -->
                    <label class="jfn-theme-card <?= $activeLocale === 'en' ? 'is-selected' : '' ?>" data-locale-card="en" for="localeOptionEn">
                        <input
                            class="jfn-theme-card__input"
                            type="radio"
                            name="ui_locale"
                            id="localeOptionEn"
                            value="en"
                            <?= $activeLocale === 'en' ? 'checked' : '' ?>
                        >
                        <span class="jfn-lang-card__badge">
                            <i class="bi bi-globe" aria-hidden="true"></i>
                            <span><?= esc(lang('Common.language.option_en_badge')) ?></span>
                        </span>
                        <div class="jfn-theme-card__head">
                            <span class="jfn-theme-card__title"><?= esc(lang('Common.language.option_en_title')) ?></span>
                            <span class="jfn-theme-card__radio" aria-hidden="true"></span>
                        </div>
                        <p class="jfn-theme-card__desc mb-0">
                            <?= esc(lang('Common.language.option_en_desc')) ?>
                        </p>
                    </label>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 pt-3 border-top">
                    <div class="jfn-caption mb-0">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        <?= esc(lang('Common.language.footer_hint')) ?>
                    </div>
                    <button type="submit" id="btnSaveLanguagePreference" class="btn-jfn-primary">
                        <i class="bi bi-check2-circle"></i> <?= esc(lang('Common.language.save_btn')) ?>
                    </button>
                </div>
            </form>
        </section>
        </div>

        <!-- Tab Pane 3: Keamanan Akun -->
        <div class="jfn-settings-pane" data-settings-pane="security" role="tabpanel">
        <div class="mb-4" id="keamanan-akun">
            <h2 class="jfn-h2 mb-1"><?= esc(lang('Common.settings.security_heading')) ?></h2>
            <p class="jfn-caption mb-0"><?= esc(lang('Common.settings.security_subtitle')) ?></p>
        </div>

        <!-- Section 1: PIN (Offline) -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0"><?= esc(lang('Common.settings.pin_heading')) ?></h3>
                    <div class="jfn-caption mt-1"><?= esc(lang('Common.settings.pin_desc')) ?></div>
                </div>
                <?php if ($hasPin): ?>
                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.settings.pin_status_set')) ?></span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Common.settings.pin_status_unset')) ?></span>
                <?php endif; ?>
            </div>

            <div class="jfn-settings-row">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="jfn-settings-icon-box" aria-hidden="true">
                        <i class="bi bi-key"></i>
                    </span>
                    <div>
                        <div class="fw-semibold" style="color: var(--text-primary);"><?= esc(lang('Common.settings.pin_status_label')) ?></div>
                        <div class="jfn-caption mt-1">
                            <?= esc(lang('Common.settings.pin_last_updated')) ?>
                            <span class="jfn-mono"><?= formatDisplayWib(! empty($user['pin_set_at']) ? (string) $user['pin_set_at'] : null, 'd/m/Y H:i', '—') ?></span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-jfn-primary" data-bs-toggle="modal" data-bs-target="#changePinModal">
                    <i class="bi bi-key"></i> <?= esc($hasPin ? lang('Common.settings.pin_change_btn') : lang('Common.settings.pin_setup_btn')) ?>
                </button>
            </div>
        </section>

        <!-- Section 2: Authenticator (TOTP) / 2FA -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0"><?= esc(lang('Common.settings.totp_heading')) ?></h3>
                    <div class="jfn-caption mt-1"><?= esc(lang('Common.settings.totp_desc')) ?></div>
                </div>
                <?php if ($totpActive): ?>
                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.settings.totp_active')) ?></span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.settings.totp_inactive')) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($totpActive): ?>
                <div class="jfn-settings-row" style="background: var(--jfn-green-bg); border-color: var(--jfn-green-border);">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="jfn-settings-icon-box" style="color: var(--jfn-green-text); border-color: var(--jfn-green-border);" aria-hidden="true">
                            <i class="bi bi-shield-check"></i>
                        </span>
                        <div>
                            <div class="fw-semibold" style="color: var(--jfn-green-text);"><?= esc(lang('Common.settings.totp_protecting')) ?></div>
                            <div class="jfn-caption mt-1">
                                <?= esc(lang('Common.settings.totp_enabled_at')) ?> <span class="jfn-mono"><?= formatDisplayWib((string) $user['totp_enabled_at'], 'd/m/Y H:i', '—') ?></span>
                            </div>
                        </div>
                    </div>
                    <?php if ($hasPin): ?>
                        <button type="button" class="btn-jfn-danger-outline" data-bs-toggle="modal" data-bs-target="#disableTotpModal">
                            <i class="bi bi-shield-x"></i> <?= esc(lang('Common.settings.totp_disable_btn')) ?>
                        </button>
                    <?php endif; ?>
                </div>
                <?php if (! $hasPin): ?>
                    <div class="jfn-alert jfn-alert-warning mt-3 mb-0">
                        <div><?= esc(lang('Common.settings.totp_cannot_disable_pin')) ?></div>
                    </div>
                <?php endif; ?>

            <?php elseif ($enrollment !== null): ?>
                <div class="jfn-settings-row d-block" style="background: var(--bg-surface);">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5 text-center">
                            <div class="p-3 rounded border jfn-qr-surface d-inline-block">
                                <?= $enrollment['qr_svg'] ?>
                            </div>
                            <div class="jfn-caption mt-2"><?= esc(lang('Common.settings.totp_scan_qr')) ?></div>
                        </div>
                        <div class="col-md-7">
                            <div class="mb-3">
                                <div class="jfn-kv-label mb-1"><?= esc(lang('Common.settings.totp_manual_key')) ?></div>
                                <div class="d-flex align-items-center gap-2">
                                    <code id="totpManualSecret" class="p-2 rounded border bg-light jfn-mono flex-grow-1"><?= esc((string) $enrollment['secret_formatted']) ?></code>
                                    <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnCopyTotpSecret">
                                        <i class="bi bi-clipboard"></i> <?= esc(lang('Common.actions.copy')) ?>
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
                                    <span><?= esc(lang('Common.settings.totp_remaining_30s')) ?> <strong id="enrollPeriodRemaining" class="jfn-mono"><?= str_pad((string) (int) ($enrollment['totp_period_remaining_seconds'] ?? $totpTiming['totp_period_remaining_seconds']), 2, '0', STR_PAD_LEFT) ?> <?= esc(lang('Common.time.sec_short')) ?></strong></span>
                                    <span id="enrollWindowRemaining" class="jfn-chip jfn-chip-amber"><?= esc(lang('Common.settings.totp_confirm_limit')) ?></span>
                                </div>
                                <div class="jfn-caption mt-1 mb-0"><?= esc(lang('Common.settings.totp_max_window_note')) ?></div>
                            </div>

                            <div id="totpEnrollFeedback" class="jfn-alert jfn-alert-danger d-none mb-2" role="alert" aria-live="polite"></div>
                            <div id="totpEnrollConnStatus" class="jfn-caption mb-2 d-none" style="color: var(--badge-warning-text);" aria-live="polite"></div>

                            <form id="formConfirmTotp" method="post" action="<?= site_url('account/security/totp/confirm') ?>">
                                <?= csrf_field() ?>
                                <?php if ($isOnboarding): ?>
                                    <input type="hidden" name="onboarding" value="1">
                                <?php endif; ?>
                                <label for="confirmTotpCode" class="form-label jfn-label jfn-required"><?= esc(lang('Common.settings.totp_code_label')) ?></label>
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
                                        <i class="bi bi-check-lg"></i> <?= esc(lang('Common.settings.totp_verify_enable_btn')) ?>
                                    </button>
                                    <button type="submit" form="cancelTotpEnrollForm" class="btn-jfn-secondary">
                                        <?= esc(lang('Common.actions.cancel')) ?>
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
                            <div class="fw-semibold" style="color: var(--text-primary);"><?= esc(lang('Common.settings.totp_enable_title')) ?></div>
                            <div class="jfn-caption mt-1"><?= esc(lang('Common.settings.totp_enable_desc')) ?></div>
                        </div>
                    </div>
                    <form method="post" action="<?= site_url('account/security/totp/start') ?>" data-jfn-lock-submit class="m-0">
                        <?= csrf_field() ?>
                        <?php if ($isOnboarding): ?>
                            <input type="hidden" name="onboarding" value="1">
                        <?php endif; ?>
                        <button type="submit" class="btn-jfn-primary">
                            <i class="bi bi-qr-code-scan"></i> <?= esc(lang('Common.settings.totp_enable_btn')) ?>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <!-- Section 3: Kunci Layar Otomatis (Lock Screen) -->
        <section class="jfn-settings-section">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="jfn-h3 mb-0"><?= esc(lang('Common.settings.lock_heading')) ?></h3>
                    <div class="jfn-caption mt-1">
                        <?= esc(lang('Common.settings.lock_desc', ['duration' => $idleLockLabel])) ?>
                    </div>
                </div>
                <?php if ($lockScreenEnabled): ?>
                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.status.active')) ?></span>
                <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.status.inactive')) ?></span>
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
                            <?= esc($lockScreenEnabled ? lang('Common.settings.lock_enabled_label') : lang('Common.settings.lock_disabled_label')) ?>
                        </label>
                        <div class="jfn-caption mt-1">
                            <?= esc($lockScreenEnabled
                                ? lang('Common.settings.lock_enabled_hint', ['duration' => $idleLockLabel])
                                : lang('Common.settings.lock_disabled_hint')) ?>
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
                    <button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.settings.lock_save_btn')) ?></button>
                </noscript>
            </form>
        </section>

        <!-- Section 4: Kode Pemulihan (Khusus Admin Master Data) -->
        <?php if ($isAdminMaster): ?>
            <section class="jfn-settings-section">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h3 class="jfn-h3 mb-0"><?= esc(lang('Common.settings.recovery_heading')) ?></h3>
                        <div class="jfn-caption mt-1"><?= esc(lang('Common.settings.recovery_desc')) ?></div>
                    </div>
                    <span class="jfn-chip <?= $activeRecoveryCodeCount > 0 ? 'jfn-chip-green' : 'jfn-chip-amber' ?>">
                        <?= esc(lang('Common.settings.recovery_active_count', ['count' => $activeRecoveryCodeCount])) ?>
                    </span>
                </div>

                <?php if ($newRecoveryCodes !== []): ?>
                    <div class="jfn-alert jfn-alert-warning mb-3">
                        <div>
                            <strong><i class="bi bi-key-fill me-1"></i> <?= esc(lang('Common.settings.recovery_new_banner')) ?></strong>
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
                            <div class="fw-semibold" style="color: var(--text-primary);"><?= esc(lang('Common.settings.recovery_update_title')) ?></div>
                            <div class="jfn-caption mt-1"><?= esc(lang('Common.settings.recovery_update_desc')) ?></div>
                        </div>
                    </div>
                    <form method="post" action="<?= site_url('account/security/recovery-codes/regenerate') ?>" class="d-inline js-confirm-form m-0"
                        data-confirm-title="<?= esc(lang('Common.settings.recovery_confirm_title'), 'attr') ?>"
                        data-confirm-msg="<?= esc(lang('Common.settings.recovery_confirm_msg'), 'attr') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-secondary">
                            <i class="bi bi-arrow-repeat"></i> <?= esc(lang('Common.settings.recovery_regen_btn')) ?>
                        </button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="changePinModal" tabindex="-1" aria-labelledby="changePinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content jfn-modal" style="border-radius: 18px;">
            <form id="changePinForm" method="post" action="<?= site_url('account/security/pin') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <div class="w-100 text-center position-relative">
                        <button type="button" class="btn-close position-absolute end-0 top-0" data-bs-dismiss="modal" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
                        <div class="d-inline-flex align-items-center gap-2 mb-2">
                            <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara" width="32" height="32" style="object-fit: contain; border: 0; box-shadow: none; background: transparent;">
                            <div class="text-start lh-sm">
                                <div class="fw-bold" style="font-size: 0.85rem; color: var(--text-primary);"><?= esc(lang('Common.app.company')) ?></div>
                                <div style="font-size: 0.72rem; color: var(--accent-primary); font-weight: 600;"><?= esc(lang('Common.settings.pin_modal_brand_sub')) ?></div>
                            </div>
                        </div>
                        <h2 class="modal-title fw-bold mb-1" id="changePinModalLabel" style="font-size: 1.35rem; color: var(--text-primary);"><?= esc($hasPin ? lang('Common.settings.pin_modal_change_title') : lang('Common.settings.pin_modal_setup_title')) ?></h2>
                        <div class="jfn-caption"><?= esc(lang('Common.labels.account')) ?>: <?= esc((string) ($user['full_name'] ?? '')) ?> (<?= esc((string) ($user['username'] ?? '')) ?>)</div>
                    </div>
                </div>
                <div class="modal-body px-4 pt-3 pb-4">
                    <div class="jfn-pin-info-box mb-3">
                        <?= esc($hasPin ? lang('Common.settings.pin_modal_change_info') : lang('Common.settings.pin_modal_setup_info')) ?>
                    </div>

                    <div id="changePinClientError" class="jfn-alert jfn-alert-danger d-none py-2 px-3 mb-3" role="alert"></div>

                    <?php if ($hasPin): ?>
                        <div class="mb-3" data-pin-group="currentPinInput">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label jfn-label jfn-required mb-0"><?= esc(lang('Common.settings.pin_current_label')) ?></label>
                                <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="currentPinBoxes"><?= esc(lang('Common.actions.show')) ?></button>
                            </div>
                            <input type="hidden" id="currentPinInput" name="current_pin">
                            <div class="jfn-pin-boxes" id="currentPinBoxes" aria-label="<?= esc(lang('Common.settings.pin_current_label'), 'attr') ?>">
                                <?php for ($i = 0; $i < 6; $i++): ?>
                                    <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="current-password" aria-label="<?= esc(lang('Auth.lock_screen.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>">
                                <?php endfor; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3" data-pin-group="newPinInput">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label jfn-label jfn-required mb-0"><?= esc(lang('Common.settings.pin_new_label')) ?></label>
                            <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="newPinBoxes"><?= esc(lang('Common.actions.show')) ?></button>
                        </div>
                        <input type="hidden" id="newPinInput" name="new_pin">
                        <div class="jfn-pin-boxes" id="newPinBoxes" aria-label="<?= esc(lang('Common.settings.pin_new_label'), 'attr') ?>">
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="new-password" aria-label="<?= esc(lang('Auth.lock_screen.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>">
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="mb-4" data-pin-group="confirmPinInput">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label jfn-label jfn-required mb-0"><?= esc(lang('Common.settings.pin_confirm_label')) ?></label>
                            <button type="button" class="jfn-pin-toggle-btn" data-toggle-pin-visibility="confirmPinBoxes"><?= esc(lang('Common.actions.show')) ?></button>
                        </div>
                        <input type="hidden" id="confirmPinInput" name="confirm_pin">
                        <div class="jfn-pin-boxes" id="confirmPinBoxes" aria-label="<?= esc(lang('Common.settings.pin_confirm_label'), 'attr') ?>">
                            <?php for ($i = 0; $i < 6; $i++): ?>
                                <input type="text" inputmode="numeric" maxlength="1" class="jfn-pin-box" autocomplete="new-password" aria-label="<?= esc(lang('Auth.lock_screen.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>">
                            <?php endfor; ?>
                        </div>
                    </div>

                    <button id="btnSubmitChangePin" type="submit" class="jfn-btn-auth-orange">
                        <?= esc(lang('Common.settings.pin_save_btn')) ?>
                    </button>
                    <div class="text-center mt-2">
                        <button type="button" class="btn-jfn-ghost btn-jfn-sm" style="color: var(--accent-primary);" data-bs-dismiss="modal"><?= esc(lang('Common.actions.cancel')) ?></button>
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
                    <h2 class="jfn-h3 modal-title" id="disableTotpModalLabel"><?= esc(lang('Common.settings.disable_totp_title')) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
                </div>
                <div class="modal-body">
                    <p class="jfn-caption mb-3">
                        <?= esc(lang('Common.settings.disable_totp_desc')) ?>
                    </p>
                    <label for="current_password" class="form-label jfn-label jfn-required"><?= esc(lang('Common.settings.current_password_label')) ?></label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('Common.actions.cancel')) ?></button>
                    <button type="submit" class="btn-jfn-danger"><?= esc(lang('Common.settings.totp_disable_btn')) ?></button>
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

    const i18nTheme = (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.theme) || {};
    const themeLabelMap = i18nTheme.labels || (window.JfnERP && window.JfnERP.THEME_LABELS) || {
        outdoor: 'Terang Kontras Tinggi (Lapangan / Outdoor)',
        dark: 'Gelap (Dark Mode Office)',
        light: 'Terang Standar',
    };
    const activePrefix = i18nTheme.active_prefix || 'Aktif: ';
    const themeChangedTpl = i18nTheme.changed_toast || 'Tema antarmuka diubah ke {label}.';
    const themeSavedTpl = i18nTheme.saved_toast || 'Preferensi tema "{label}" berhasil disimpan.';

    const syncThemeUi = function (theme) {
        const resolved = themeLabelMap[theme] ? theme : 'light';
        themeRadios.forEach(function (radio) {
            radio.checked = radio.value === resolved;
        });
        themeCards.forEach(function (card) {
            card.classList.toggle('is-selected', card.getAttribute('data-theme-card') === resolved);
        });
        if (activeThemeBadge) {
            activeThemeBadge.textContent = activePrefix + (themeLabelMap[resolved] || resolved);
            activeThemeBadge.className = 'jfn-chip ' + (resolved === 'dark' ? 'jfn-chip-blue' : (resolved === 'outdoor' ? 'jfn-chip-amber' : 'jfn-chip-gray'));
        }
    };

    // Language Switcher ("Bahasa Antarmuka") interactive card selection
    const localeRadios = Array.from(document.querySelectorAll('input[name="ui_locale"]'));
    const localeCards = Array.from(document.querySelectorAll('[data-locale-card]'));
    const syncLocaleCards = function (chosen) {
        localeCards.forEach(function (card) {
            card.classList.toggle('is-selected', card.getAttribute('data-locale-card') === chosen);
        });
    };
    localeRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (radio.checked) {
                syncLocaleCards(radio.value);
            }
        });
    });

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
                        notifyMessage: themeChangedTpl.replace('{label}', label),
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
                        notifyMessage: themeSavedTpl.replace('{label}', label),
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

    const settingsPanes = Array.from(document.querySelectorAll('[data-settings-pane]'));
    const tabHashMap = {
        '#tampilan-tema': 'theme',
        '#bahasa-antarmuka': 'language',
        '#keamanan-akun': 'security',
    };
    const keyToHash = {
        theme: '#tampilan-tema',
        language: '#bahasa-antarmuka',
        security: '#keamanan-akun',
    };
    const activateSettingsTab = function (tabKey, updateHash) {
        const resolved = keyToHash[tabKey] ? tabKey : 'theme';
        settingsTabLinks.forEach(function (item) {
            const isThis = item.getAttribute('data-settings-tab') === resolved;
            item.classList.toggle('is-active', isThis);
            item.setAttribute('aria-selected', isThis ? 'true' : 'false');
        });
        settingsPanes.forEach(function (pane) {
            const isThis = pane.getAttribute('data-settings-pane') === resolved;
            pane.classList.toggle('is-active', isThis);
        });
        if (updateHash && window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState(null, '', keyToHash[resolved]);
        }
    };

    const forceSecurityTab = <?= ($enrollment !== null || $newRecoveryCodes !== [] || $isOnboarding) ? 'true' : 'false' ?>;
    const initialTab = tabHashMap[window.location.hash] || (forceSecurityTab ? 'security' : 'theme');
    activateSettingsTab(initialTab, false);

    settingsTabLinks.forEach(function (tabLink) {
        tabLink.addEventListener('click', function (e) {
            e.preventDefault();
            const key = tabLink.getAttribute('data-settings-tab') || 'theme';
            activateSettingsTab(key, true);
        });
    });

    window.addEventListener('hashchange', function () {
        const nextTab = tabHashMap[window.location.hash];
        if (nextTab) {
            activateSettingsTab(nextTab, false);
        }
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
