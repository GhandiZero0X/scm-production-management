<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill"><?= esc(lang('Auth.create_pin.pill')) ?></span>
<h1><?= esc(lang('Auth.create_pin.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.create_pin.subtitle', ['name' => (string) ($user['full_name'] ?? ''), 'username' => (string) ($user['username'] ?? '')])) ?></p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<div class="auth-info"><?= esc(lang('Auth.create_pin.info')) ?></div>

<form method="post" action="<?= site_url('auth/create-pin') ?>">
  <?= csrf_field() ?>
  <label><?= esc(lang('Auth.create_pin.new_pin_label')) ?></label>
  <div class="auth-digits-wrap">
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="<?= esc(lang('Auth.verify.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>">
      <?php endfor ?>
      <input type="hidden" name="pin" data-digits-value>
    </div>
    <button type="button" class="auth-digits-eye" data-toggle-digits aria-label="<?= esc(lang('Auth.verify.toggle_pin_aria'), 'attr') ?>" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <label><?= esc(lang('Auth.create_pin.confirm_label')) ?></label>
  <div class="auth-digits-wrap">
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="<?= esc(lang('Auth.verify.pin_digit_aria', ['num' => $i + 1]), 'attr') ?>">
      <?php endfor ?>
      <input type="hidden" name="pin_confirmation" data-digits-value>
    </div>
    <button type="button" class="auth-digits-eye" data-toggle-digits aria-label="<?= esc(lang('Auth.verify.toggle_pin_aria'), 'attr') ?>" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <div class="auth-actions">
    <button class="auth-secondary" type="submit" form="cancelPinSetupForm"><?= esc(lang('Common.actions.cancel')) ?></button>
    <button class="auth-primary" type="submit"><?= esc(lang('Auth.create_pin.save_continue')) ?></button>
  </div>
</form>

<form id="cancelPinSetupForm" method="post" action="<?= site_url('auth/cancel') ?>" class="d-none">
  <?= csrf_field() ?>
</form>
<?= $this->endSection() ?>
