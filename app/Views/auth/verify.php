<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Verifikasi Login</h1>
<p class="auth-subtitle">Akun: <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>)</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<nav class="auth-tabs" aria-label="Metode verifikasi">
  <a class="<?= $method === 'pin' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=pin') ?>">PIN Sandi</a>
  <a class="<?= $method === 'recovery' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=recovery') ?>">Recovery Code</a>
  <a class="<?= $method === 'otp' ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=otp') ?>">Email OTP</a>
</nav>

<?php if ($method === 'pin'): ?>
  <div class="auth-info">Masukkan PIN Sandi 6 digit yang dibuat saat login pertama (verifikasi mode offline).</div>
  <form method="post" action="<?= site_url('auth/verify') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="method" value="pin">
    <label>PIN Sandi (6 Digit)</label>
    <div class="auth-digits" data-digits>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <input type="password" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit PIN <?= $i + 1 ?>"
          <?= $i === 0 ? 'autocomplete="one-time-code"' : '' ?>>
      <?php endfor ?>
      <input type="hidden" name="code" data-digits-value>
    </div>
    <button class="auth-primary" type="submit">Verifikasi &amp; Masuk Dashboard</button>
  </form>
<?php elseif ($method === 'recovery'): ?>
  <div class="auth-info">Masukkan salah satu kode pemulihan yang Anda simpan saat login pertama. Kode hanya berlaku satu kali.</div>
  <form method="post" action="<?= site_url('auth/verify') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="method" value="recovery">
    <label for="code">Kode Pemulihan</label>
    <div class="auth-field mb-3">
      <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <input id="code" name="code" type="text" placeholder="JFN-XXXX-XXXX" autocomplete="one-time-code" required>
    </div>
    <button class="auth-primary" type="submit">Verifikasi &amp; Masuk Dashboard</button>
  </form>
<?php else: ?>
  <?php if (empty($emailOtpEnabled)): ?>
    <div class="auth-info">
      <strong>Mode Email OTP Online Belum Aktif.</strong><br>
      Fitur pengiriman kode OTP melalui email sedang dalam tahap integrasi layanan SMTP. Silakan gunakan <strong>PIN Sandi 6 digit</strong> atau <strong>Recovery Code</strong> untuk masuk ke dashboard.
    </div>
    <div class="auth-actions">
      <a class="auth-secondary" href="<?= site_url('auth/verify?method=recovery') ?>">Recovery Code</a>
      <a class="auth-primary auth-primary-link" href="<?= site_url('auth/verify?method=pin') ?>">Gunakan PIN Sandi</a>
    </div>
  <?php else: ?>
    <div class="auth-info">Kode OTP 6 digit dikirim ke <?= esc($maskedEmail) ?> dan berlaku selama 5 menit.</div>
    <form method="post" action="<?= site_url('auth/verify') ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="method" value="otp">
      <label>Kode OTP Email</label>
      <div class="auth-digits" data-digits>
        <?php for ($i = 0; $i < 6; $i++): ?>
          <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit OTP <?= $i + 1 ?>"
            <?= $i === 0 ? 'autocomplete="one-time-code"' : '' ?>>
        <?php endfor ?>
        <input type="hidden" name="code" data-digits-value>
      </div>
      <button class="auth-primary" type="submit">Verifikasi &amp; Masuk Dashboard</button>
    </form>
    <form method="post" action="<?= site_url('auth/resend-otp') ?>" class="auth-resend">
      <?= csrf_field() ?>
      <span>Belum menerima kode?</span>
      <button type="submit">Kirim Ulang</button>
    </form>
  <?php endif ?>
<?php endif ?>

<form method="post" action="<?= site_url('auth/cancel') ?>" class="auth-back mt-3">
  <?= csrf_field() ?>
  <button type="submit" class="auth-link-btn">Kembali ke halaman login</button>
</form>
<?= $this->endSection() ?>
