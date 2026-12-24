<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1><?= esc(lang('Auth.reset_password.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.reset_password.subtitle')) ?></p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<?php if (empty($invalid)): ?>
<form method="post" action="<?= site_url('auth/reset-password/' . esc($token)) ?>">
  <?= csrf_field() ?>
  <label for="password"><?= esc(lang('Auth.reset_password.new_password_label')) ?></label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password" name="password" type="password" placeholder="<?= esc(lang('Auth.reset_password.new_password_ph'), 'attr') ?>"
      autocomplete="new-password" minlength="8" required>
    <button type="button" class="auth-eye" data-toggle-password="password" aria-label="<?= esc(lang('Auth.login.toggle_password_aria'), 'attr') ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <label for="password_confirmation"><?= esc(lang('Auth.reset_password.confirm_label')) ?></label>
  <div class="auth-field mb-3">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password_confirmation" name="password_confirmation" type="password" placeholder="<?= esc(lang('Auth.reset_password.confirm_ph'), 'attr') ?>"
      autocomplete="new-password" minlength="8" required>
    <button type="button" class="auth-eye" data-toggle-password="password_confirmation" aria-label="<?= esc(lang('Auth.login.toggle_password_aria'), 'attr') ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <button class="auth-primary" type="submit"><?= esc(lang('Auth.reset_password.submit_btn')) ?></button>
</form>
<?php endif ?>

<p class="auth-back mt-3"><a href="<?= site_url('login') ?>"><?= esc(lang('Auth.reset_password.back_to_login')) ?></a></p>
<?= $this->endSection() ?>
