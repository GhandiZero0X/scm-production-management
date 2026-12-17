<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Atur Ulang Kata Sandi</h1>
<p class="auth-subtitle">Buat kata sandi baru minimal 8 karakter dengan kombinasi huruf dan angka.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<?php if (empty($invalid)): ?>
<form method="post" action="<?= site_url('auth/reset-password/' . esc($token)) ?>">
  <?= csrf_field() ?>
  <label for="password">Kata Sandi Baru</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password" name="password" type="password" placeholder="Minimal 8 karakter (huruf &amp; angka)"
      autocomplete="new-password" minlength="8" required>
    <button type="button" class="auth-eye" data-toggle-password="password" aria-label="Tampilkan kata sandi">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <label for="password_confirmation">Konfirmasi Kata Sandi Baru</label>
  <div class="auth-field mb-3">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password_confirmation" name="password_confirmation" type="password" placeholder="Ulangi kata sandi baru"
      autocomplete="new-password" minlength="8" required>
    <button type="button" class="auth-eye" data-toggle-password="password_confirmation" aria-label="Tampilkan konfirmasi kata sandi">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <button class="auth-primary" type="submit">Simpan Kata Sandi Baru</button>
</form>
<?php endif ?>

<p class="auth-back mt-3"><a href="<?= site_url('login') ?>">Kembali ke halaman login</a></p>
<?= $this->endSection() ?>
