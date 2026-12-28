<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1><?= esc(lang('Auth.verify.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.verify.account_label')) ?> <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>)</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<?php
$totpEnabled            = ! empty($totpEnabled);
$hasPin                 = ! empty($hasPin);
$emailOtpEnabled        = ! empty($emailOtpEnabled);
$canUseRecovery         = ! empty($canUseRecovery);
$otpTtlSeconds          = min(60, max(1, (int) ($otpTtlSeconds ?? 60)));
$activeOtpMeta          = is_array($activeOtpMeta ?? null) ? $activeOtpMeta : null;
$totpTiming             = is_array($totpTiming ?? null) ? $totpTiming : [
    'server_now_unix'               => time(),
    'totp_period_seconds'           => 30,
    'totp_period_remaining_seconds' => 30 - (time() % 30),
    'totp_max_window_seconds'       => 60,
];
$totpChallengeExpiresAt = (int) ($totpChallengeExpiresAt ?? (time() + 60));

$tabs = [];
if ($totpEnabled) {
    $tabs[] = ['key' => 'totp', 'label' => lang('Auth.verify.tab_totp')];
}
if ($emailOtpEnabled) {
    $tabs[] = ['key' => 'email_otp', 'label' => lang('Auth.verify.tab_email_otp')];
}
if ($hasPin) {
    $tabs[] = ['key' => 'pin', 'label' => lang('Auth.verify.tab_pin')];
}
if ($tabs === [] && $canUseRecovery) {
    $tabs[] = ['key' => 'recovery', 'label' => lang('Auth.verify.tab_recovery')];
}

$tabCountClass = match (count($tabs)) {
    1       => 'auth-tabs-1',
    2       => 'auth-tabs-2',
    default => '',
};
$defaultMethod = $tabs[0]['key'] ?? 'pin';
?>

<nav class="auth-tabs <?= esc($tabCountClass) ?>" aria-label="<?= esc(lang('Auth.verify.methods_aria'), 'attr') ?>">
  <?php foreach ($tabs as $tab): ?>
    <a class="<?= $method === $tab['key'] ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=' . $tab['key']) ?>">
      <?= esc($tab['label']) ?>
    </a>
  <?php endforeach ?>
</nav>

<?php if ($method === 'totp' && $totpEnabled): ?>
  <div class="auth-info">
    <?= esc(lang('Auth.verify.totp_info')) ?>
  </div>

  <div
    id="totpPeriodBox"
    class="auth-otp-timer mb-3"
    data-server-now="<?= (int) $totpTiming['server_now_unix'] ?>"
    data-period="<?= (int) $totpTiming['totp_period_seconds'] ?>"
    data-period-remaining="<?= (int) $totpTiming['totp_period_remaining_seconds'] ?>"
    data-cycle-expires-at="<?= $totpChallengeExpiresAt ?>"
  >
    <div class="d-flex justify-content-between align-items-center">
      <span><?= esc(lang('Auth.verify.totp_remaining_label')) ?> <strong id="totpPeriodRemaining"><?= str_pad((string) (int) $totpTiming['totp_period_remaining_seconds'], 2, '0', STR_PAD_LEFT) ?> <?= esc(lang('Common.time.sec_short')) ?></strong></span>
      <span class="auth-timer-badge" id="totpCycleRemaining"><?= esc(lang('Auth.verify.totp_cycle_label')) ?></span>
    </div>
    <div class="auth-totp-meter mt-2" aria-hidden="true">
      <div class="auth-totp-bar ux-dyn-width" id="totpPeriodBar" style="--u-width:<?= (int) round(((int) $totpTiming['totp_period_remaining_seconds'] / max(1, (int) $totpTiming['totp_period_seconds'])) * 100) ?>%"></div>
    </div>
  </div>

  <div id="totpFeedbackAlert" class="auth-alert d-none" role="alert" aria-live="polite"></div>
  <div id="totpConnStatus" class="auth-conn-status d-none" aria-live="polite"></div>

  <form id="formVerifyTotp" method="post" action="<?= site_url('auth/verify-totp') ?>" data-login-url="<?= esc(site_url('login'), 'attr') ?>">
    <?= csrf_field() ?>
    <label for="totpCode"><?= esc(lang('Auth.verify.totp_code_label')) ?></label>
    <div class="mb-3">
      <input
        id="totpCode"
        name="code"
        type="text"
        class="auth-otp-input"
        inputmode="numeric"
        pattern="[0-9]{6}"
        maxlength="6"
        autocomplete="one-time-code"
        placeholder="000000"
        autofocus
        required
      >
    </div>
    <button id="btnVerifyTotp" class="auth-primary" type="submit"><?= esc(lang('Auth.verify.verify_login_btn')) ?></button>
  </form>
<?php elseif ($method === 'pin' && $hasPin): ?>
  <div class="auth-info"><?= esc(lang('Auth.verify.pin_info')) ?></div>
  <form method="post" action="<?= site_url('auth/verify') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="method" value="pin">
    <label><?= esc(lang('Auth.verify.pin_label')) ?></label>
    <div class="auth-digits-wrap">
      <div class="auth-digits" data-digits>
        <?php for ($i = 0; $i < 6; $i++): ?>
          <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="<?= esc(lang('Auth.verify.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>"
            <?= $i === 0 ? 'autocomplete="one-time-code"' : '' ?>>
        <?php endfor ?>
        <input type="hidden" name="code" data-digits-value>
      </div>
      <button type="button" class="auth-digits-eye" data-toggle-digits aria-label="<?= esc(lang('Auth.verify.toggle_pin_aria'), 'attr') ?>" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
      </button>
    </div>
    <button class="auth-primary" type="submit"><?= esc(lang('Auth.verify.verify_login_btn')) ?></button>
  </form>
<?php elseif ($method === 'recovery' && $canUseRecovery): ?>
  <div class="auth-info"><?= esc(lang('Auth.verify.recovery_info')) ?></div>
  <form method="post" action="<?= site_url('auth/verify-recovery') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="method" value="recovery">
    <label for="code"><?= esc(lang('Auth.verify.recovery_label')) ?></label>
    <div class="auth-field mb-3">
      <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input id="code" name="code" type="text" placeholder="JFN-XXXX-XXXX" autocomplete="one-time-code" required>
    </div>
    <button class="auth-primary" type="submit"><?= esc(lang('Auth.verify.verify_login_btn')) ?></button>
  </form>
<?php else: ?>
  <?php if (! $emailOtpEnabled): ?>
    <div class="auth-info">
      <strong><?= esc(lang('Auth.verify.email_otp_disabled_title')) ?></strong><br>
      <?= esc(lang('Auth.verify.email_otp_disabled_desc', [
          'primary'  => $totpEnabled ? lang('Auth.verify.tab_totp') : lang('Common.settings.pin_heading'),
          'recovery' => $canUseRecovery ? lang('Auth.verify.or_recovery') : '',
      ])) ?>
    </div>
    <div class="auth-actions">
      <?php if ($canUseRecovery): ?>
        <a class="auth-secondary" href="<?= site_url('auth/verify?method=recovery') ?>"><?= esc(lang('Auth.verify.tab_recovery')) ?></a>
      <?php endif ?>
      <a class="auth-primary auth-primary-link" href="<?= site_url('auth/verify?method=' . $defaultMethod) ?>"><?= esc(lang('Auth.verify.back_to_primary')) ?></a>
    </div>
  <?php else: ?>
    <div class="auth-info">
      <?= esc(lang('Auth.verify.email_otp_info', ['email' => (string) ($maskedEmail ?? ''), 'ttl' => $otpTtlSeconds])) ?>
    </div>

    <div
      id="otpValidityBox"
      class="auth-otp-timer mb-3 <?= $activeOtpMeta !== null ? '' : 'd-none' ?>"
      data-server-now="<?= (int) ($activeOtpMeta['server_now_unix'] ?? time()) ?>"
      data-expires-at="<?= esc((string) ($activeOtpMeta['expires_at'] ?? ''), 'attr') ?>"
      data-ttl-seconds="<?= $otpTtlSeconds ?>"
    >
      <div class="d-flex justify-content-between align-items-center gap-2">
        <span id="otpValidityLabel"><?= esc(lang('Auth.verify.otp_validity_label')) ?></span>
        <strong id="otpValidityTimer">01:00</strong>
      </div>
    </div>

    <div id="otpFeedbackAlert" class="auth-alert d-none" role="alert" aria-live="polite"></div>
    <div id="otpConnStatus" class="auth-conn-status d-none" aria-live="polite"></div>

    <div class="d-grid mb-3">
      <button
        type="button"
        id="btnSendOtp"
        class="auth-otp-send-btn"
        data-send-otp-url="<?= esc(site_url('auth/otp/send'), 'attr') ?>"
        data-offline-url="<?= esc(site_url('auth/verify?method=' . ($hasPin ? 'pin' : $defaultMethod)), 'attr') ?>"
        data-login-url="<?= esc(site_url('login'), 'attr') ?>"
        data-csrf-name="<?= esc(csrf_token(), 'attr') ?>"
        data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>"
        data-initial-cooldown="<?= (int) ($initialCooldownRemaining ?? 0) ?>"
        data-default-cooldown="<?= (int) ($otpCooldownSeconds ?? 60) ?>"
      >
        <?= esc(lang('Auth.verify.send_otp_btn')) ?>
      </button>
    </div>

    <form id="formVerifyEmailOtp" method="post" action="<?= site_url('auth/verify-otp') ?>" data-login-url="<?= esc(site_url('login'), 'attr') ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>">
      <?= csrf_field() ?>
      <label for="otpCode"><?= esc(lang('Auth.verify.otp_code_label')) ?></label>
      <div class="mb-3">
        <input
          id="otpCode"
          name="code"
          type="text"
          class="auth-otp-input"
          inputmode="numeric"
          pattern="[0-9]{6}"
          maxlength="6"
          autocomplete="one-time-code"
          placeholder="000000"
          required
        >
      </div>
      <button id="btnVerifyOtp" class="auth-primary" type="submit"><?= esc(lang('Auth.verify.verify_login_btn')) ?></button>
    </form>
  <?php endif ?>
<?php endif ?>

<?php if ($canUseRecovery): ?>
  <div class="auth-recovery-link mt-3">
    <?php if ($method === 'recovery'): ?>
      <span><?= esc(lang('Auth.verify.using_recovery')) ?></span>
      <a href="<?= site_url('auth/verify?method=' . $defaultMethod) ?>"><?= esc(lang('Auth.verify.back_to_primary')) ?></a>
    <?php else: ?>
      <span><?= esc(lang('Auth.verify.cannot_access_primary')) ?></span>
      <a href="<?= site_url('auth/verify?method=recovery') ?>"><?= esc(lang('Auth.verify.use_recovery_link')) ?></a>
    <?php endif ?>
  </div>
<?php endif ?>

<form method="post" action="<?= site_url('auth/cancel') ?>" class="auth-back mt-3">
  <?= csrf_field() ?>
  <button type="submit" class="auth-link-btn"><?= esc(lang('Auth.verify.back_to_login')) ?></button>
</form>
<?= $this->endSection() ?>
