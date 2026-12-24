<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill"><?= esc(lang('Auth.recovery_code.pill')) ?></span>
<h1><?= esc(lang('Auth.recovery_code.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.recovery_code.subtitle')) ?></p>

<div class="auth-recovery-grid" id="recoveryCodesList">
  <?php foreach ($recoveryCodes as $idx => $code): ?>
    <div class="auth-recovery-item">
      <span class="auth-recovery-num"><?= $idx + 1 ?>.</span>
      <code><?= esc($code) ?></code>
    </div>
  <?php endforeach ?>
</div>

<button type="button" class="auth-secondary w-100 mb-3" data-copy-recovery-codes>
  <i class="bi bi-clipboard me-2"></i><span><?= esc(lang('Auth.recovery_code.copy_all_btn')) ?></span>
</button>

<div class="auth-info"><?= esc(lang('Auth.recovery_code.info')) ?></div>

<label class="auth-check mb-3" for="confirmSavedCodes">
  <input id="confirmSavedCodes" type="checkbox" data-confirm-recovery-checkbox>
  <span><?= esc(lang('Auth.recovery_code.confirm_check')) ?></span>
</label>

<div class="d-grid gap-2">
  <a class="auth-primary auth-primary-link is-disabled" href="<?= esc(site_url('account/security?onboarding=1')) ?>" data-recovery-continue aria-disabled="true" tabindex="-1">
    <i class="bi bi-qr-code-scan me-2"></i><span><?= esc(lang('Auth.recovery_code.enable_totp')) ?></span>
  </a>
  <a class="auth-secondary is-disabled" href="<?= esc($dashboardUrl) ?>" data-recovery-continue aria-disabled="true" tabindex="-1">
    <?= esc(lang('Auth.recovery_code.go_dashboard')) ?>
  </a>
</div>
<?= $this->endSection() ?>
