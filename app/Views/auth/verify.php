<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Verifikasi Login</h1>
<p class="auth-subtitle">Akun: <?= esc($user['full_name']) ?> (<?= esc($user['email']) ?>)</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<nav class="auth-tabs" aria-label="Metode verifikasi">
  <a class="<?= $method === 'otp' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=otp') ?>">Email OTP</a>
  <a class="<?= $method === 'pin' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=pin') ?>">PIN Sandi</a>
  <a class="<?= $method === 'recovery' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=recovery') ?>">Recovery Code</a>
</nav>

<?php if ($method === 'otp'): ?>
  <div class="auth-info">Kode OTP 6 digit sudah dikirim ke <?= esc($maskedEmail) ?>. Kode berlaku 5 menit.</div>
<?php elseif ($method === 'pin'): ?>
  <div class="auth-info">Masukkan PIN sandi 6 digit yang dibuat saat login pertama.</div>
<?php else: ?>
  <div class="auth-info">Masukkan kode pemulihan yang disimpan saat login pertama. Kode hanya bisa dipakai sekali.</div>
<?php endif ?>

<form method="post" action="<?= site_url('auth/verify') ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="method" value="<?= esc($method) ?>">
  <?php if ($method === 'recovery'): ?>
    <label for="code">Kode Pemulihan</label>
    <div class="auth-field">
      <input id="code" name="code" type="text" placeholder="JFN-XXXXXX-XXXXXX" autocomplete="one-time-code" required>
    </div>
  <?php else: ?>
    <label><?= $method === 'otp' ? 'Kode OTP' : 'PIN Sandi' ?></label>
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit <?= $i + 1 ?>"
          <?= $i === 0 ? 'autocomplete="one-time-code"' : '' ?>>
      <?php endfor ?>
      <input type="hidden" name="code" data-digits-value>
    </div>
  <?php endif ?>
  <button class="auth-primary" type="submit">Verifikasi &amp; Masuk Dashboard</button>
</form>

<?php if ($method === 'otp'): ?>
  <form method="post" action="<?= site_url('auth/resend-otp') ?>" class="auth-resend">
    <?= csrf_field() ?>
    <span>Belum menerima kode?</span>
    <button type="submit">Kirim Ulang</button>
  </form>
<?php endif ?>

<p class="auth-back"><a href="<?= site_url('login') ?>">Kembali ke halaman login</a></p>
<?= $this->endSection() ?>
