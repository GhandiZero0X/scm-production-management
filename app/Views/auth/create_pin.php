<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill">Login Pertama - Aktivasi Keamanan</span>
<h1>Buat PIN Sandi 6 Digit</h1>
<p class="auth-subtitle">Halo <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>), buat PIN untuk verifikasi keamanan login berikutnya.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<div class="auth-info">PIN 6 digit digunakan untuk verifikasi masuk secara langsung (mode offline) maupun cadangan keamanan akun Anda. Setelah selesai, Anda juga dapat mengaktifkan aplikasi Authenticator (TOTP).</div>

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
    <input type="hidden" name="pin_confirmation" data-digits-value>
  </div>

  <div class="auth-actions">
    <button class="auth-secondary" type="submit" form="cancelPinSetupForm">Batal</button>
    <button class="auth-primary" type="submit">Simpan PIN &amp; Lanjutkan</button>
  </div>
</form>

<form id="cancelPinSetupForm" method="post" action="<?= site_url('auth/cancel') ?>" class="d-none">
  <?= csrf_field() ?>
</form>
<?= $this->endSection() ?>
