<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Atur Ulang Kata Sandi</h1>
<p class="auth-subtitle">Buat kata sandi baru minimal 10 karakter.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<?php if (empty($invalid)): ?>
<form method="post" action="<?= site_url('auth/reset-password/' . $token) ?>">
  <?= csrf_field() ?>
  <label for="password">Kata Sandi Baru</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password" name="password" type="password" placeholder="Masukkan kata sandi baru"
      autocomplete="new-password" minlength="10" required>
    <button type="button" class="auth-eye" data-toggle-password="password" aria-label="Tampilkan kata sandi">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <label for="password_confirm">Konfirmasi Kata Sandi Baru</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password_confirm" name="password_confirm" type="password" placeholder="Ulangi kata sandi baru"
      autocomplete="new-password" minlength="10" required>
  </div>

  <button class="auth-primary" type="submit">Simpan Kata Sandi Baru</button>
</form>
<?php endif ?>

<p class="auth-back"><a href="<?= site_url('login') ?>">Kembali ke halaman login</a></p>
<?= $this->endSection() ?>
