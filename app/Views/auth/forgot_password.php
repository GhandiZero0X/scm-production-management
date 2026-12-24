<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1><?= esc(lang('Auth.forgot_password.heading')) ?></h1>
<p class="auth-subtitle"><?= esc(lang('Auth.forgot_password.subtitle')) ?></p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<form method="post" action="<?= site_url('auth/forgot-password') ?>">
  <?= csrf_field() ?>
  <label for="identity"><?= esc(lang('Auth.login.identity_label')) ?></label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
    <input id="identity" name="identity" type="text" placeholder="<?= esc(lang('Auth.login.identity_placeholder'), 'attr') ?>"
      autocomplete="username" required>
  </div>
  <button class="auth-primary" type="submit"><?= esc(lang('Auth.forgot_password.submit_btn')) ?></button>
</form>

<p class="auth-back"><a href="<?= site_url('login') ?>"><?= esc(lang('Auth.forgot_password.back_to_login')) ?></a></p>
<p class="auth-footer"><?= esc(lang('Auth.forgot_password.footer_help')) ?> <strong><?= esc(lang('Auth.forgot_password.footer_contact')) ?></strong></p>
<?= $this->endSection() ?>
