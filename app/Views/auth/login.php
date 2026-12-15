<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Selamat Datang</h1>
<p class="auth-subtitle">Masuk untuk melanjutkan ke sistem SCM &amp; Production</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<form method="post" action="<?= site_url('login') ?>" autocomplete="on">
  <?= csrf_field() ?>
  <label for="identity">Username atau Email</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg>
    <input id="identity" name="identity" type="text" value="<?= esc($oldIdentity ?? '') ?>"
      placeholder="Masukkan username atau email Anda" autocomplete="username" required>
  </div>

  <label for="password">Kata Sandi</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    <input id="password" name="password" type="password" placeholder="Masukkan kata sandi Anda"
      autocomplete="current-password" required>
    <button type="button" class="auth-eye" data-toggle-password="password" aria-label="Tampilkan kata sandi">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <div class="auth-row">
    <label class="auth-check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <a href="<?= site_url('auth/forgot-password') ?>">Lupa kata sandi?</a>
  </div>

  <button class="auth-primary" type="submit">Masuk</button>
</form>

<div class="auth-divider"><span>atau</span></div>
<a class="auth-google" href="<?= site_url('auth/google') ?>">
  <span class="auth-google-g" aria-hidden="true">G</span> Masuk dengan Google
</a>

<p class="auth-note">Sesi otomatis berakhir setelah 30 menit tidak aktif.</p>
<p class="auth-footer">Belum punya akun atau akun terkunci? <strong>Hubungi Admin Master Data</strong></p>
<?= $this->endSection() ?>
