<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill">Masuk Pertama Kali - Aktivasi Keamanan</span>
<h1>Buat PIN 6 Digit</h1>
<p class="auth-subtitle">Halo <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>), buat PIN untuk verifikasi keamanan masuk berikutnya.</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>

<div class="auth-info">PIN 6 digit digunakan untuk verifikasi masuk secara langsung (mode offline) maupun cadangan keamanan akun Anda. Setelah selesai, Anda juga dapat mengaktifkan aplikasi Authenticator (TOTP).</div>

<form method="post" action="<?= site_url('auth/create-pin') ?>">
  <?= csrf_field() ?>
  <label>PIN Baru (6 Digit Angka)</label>
  <div class="auth-digits-wrap">
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit PIN baru <?= $i + 1 ?>">
      <?php endfor ?>
      <input type="hidden" name="pin" data-digits-value>
    </div>
    <button type="button" class="auth-digits-eye" data-toggle-digits aria-label="Tampilkan PIN" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <label>Konfirmasi PIN</label>
  <div class="auth-digits-wrap">
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit konfirmasi PIN <?= $i + 1 ?>">
      <?php endfor ?>
      <input type="hidden" name="pin_confirmation" data-digits-value>
    </div>
    <button type="button" class="auth-digits-eye" data-toggle-digits aria-label="Tampilkan PIN" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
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
