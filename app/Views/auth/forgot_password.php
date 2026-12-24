<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Lupa Kata Sandi</h1>
<p class="auth-subtitle">Masukkan username atau email terdaftar. Tautan atur ulang akan dikirim ke email akun.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<form method="post" action="<?= site_url('auth/forgot-password') ?>">
  <?= csrf_field() ?>
  <label for="identity">Username atau Email</label>
  <div class="auth-field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
    <input id="identity" name="identity" type="text" placeholder="Masukkan username atau email Anda"
      autocomplete="username" required>
  </div>
  <button class="auth-primary" type="submit">Kirim Tautan Atur Ulang</button>
</form>

<p class="auth-back"><a href="<?= site_url('login') ?>">Kembali ke halaman masuk</a></p>
<p class="auth-footer">Email tidak bisa diakses? <strong>Hubungi Admin Master Data</strong></p>
<?= $this->endSection() ?>
