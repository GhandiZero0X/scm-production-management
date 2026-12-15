<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill">Login Pertama - Aktivasi Keamanan</span>
<h1>Buat PIN Sandi 6 Digit</h1>
<p class="auth-subtitle">Halo <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>), buat PIN untuk verifikasi login berikutnya.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<div class="auth-info">PIN dipakai sebagai verifikasi cadangan. Login berikutnya tetap bisa memakai OTP email.</div>

<form method="post" action="<?= site_url('auth/create-pin') ?>">
  <?= csrf_field() ?>
  <label>PIN Sandi Baru (6 Digit Angka)</label>
  <div class="auth-digits" data-digits>
    <?php for ($i = 0; $i < 6; $i++): ?>
      <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit PIN baru <?= $i + 1 ?>">
    <?php endfor ?>
    <input type="hidden" name="pin" data-digits-value>
  </div>

  <label>Konfirmasi PIN Sandi</label>
  <div class="auth-digits" data-digits>
    <?php for ($i = 0; $i < 6; $i++): ?>
      <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit konfirmasi PIN <?= $i + 1 ?>">
    <?php endfor ?>
    <input type="hidden" name="pin_confirm" data-digits-value>
  </div>

  <div class="auth-actions">
    <a class="auth-secondary" href="<?= site_url('login') ?>">Keluar</a>
    <button class="auth-primary" type="submit">Simpan PIN &amp; Masuk</button>
  </div>
</form>
<?= $this->endSection() ?>
