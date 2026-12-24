<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1><?= esc(lang('Auth.login.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.login.subtitle')) ?></p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<form method="post" action="<?= site_url('login') ?>" autocomplete="on">
  <?= csrf_field() ?>
  <?php if (! empty($redirectTarget)): ?>
    <input type="hidden" name="redirect" value="<?= esc($redirectTarget) ?>">
  <?php endif ?>
  <label for="identity"><?= esc(lang('Auth.login.identity_label')) ?></label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg>
    <input id="identity" name="identity" type="text" value="<?= esc($oldIdentity ?? '') ?>"
      placeholder="<?= esc(lang('Auth.login.identity_placeholder'), 'attr') ?>" autocomplete="username" required>
  </div>

  <label for="password"><?= esc(lang('Auth.login.password_label')) ?></label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password" name="password" type="password" placeholder="<?= esc(lang('Auth.login.password_placeholder'), 'attr') ?>"
      autocomplete="current-password" required>
    <button type="button" class="auth-eye" data-toggle-password="password" aria-label="<?= esc(lang('Auth.login.toggle_password_aria'), 'attr') ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <div class="auth-row">
    <label class="auth-check"><input type="checkbox" name="remember" value="1" <?= ! empty($rememberChecked) ? 'checked' : '' ?>> <?= esc(lang('Auth.login.remember_me')) ?></label>
    <a href="<?= site_url('auth/forgot-password') ?>"><?= esc(lang('Auth.login.forgot_password')) ?></a>
  </div>

  <button class="auth-primary" type="submit"><?= esc(lang('Auth.login.submit_btn')) ?></button>
</form>

<p class="auth-note"><?= esc(lang('Auth.login.idle_note')) ?></p>
<p class="auth-footer"><?= esc(lang('Auth.login.footer_help')) ?> <strong><?= esc(lang('Auth.login.footer_contact')) ?></strong></p>
<?= $this->endSection() ?>
