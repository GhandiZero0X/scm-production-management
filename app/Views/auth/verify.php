<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<h1>Verifikasi Login</h1>
<p class="auth-subtitle">Akun: <?= esc($user['full_name']) ?> (<?= esc($user['username']) ?>)</p>

<?php if (! empty($error)): ?><div class="auth-alert auth-alert-error"><?= esc($error) ?></div><?php endif ?>
<?php if (! empty($success)): ?><div class="auth-alert auth-alert-success"><?= esc($success) ?></div><?php endif ?>

<?php
$totpEnabled     = ! empty($totpEnabled);
$hasPin          = ! empty($hasPin);
$emailOtpEnabled = ! empty($emailOtpEnabled);

$tabs = [];
if ($totpEnabled) {
    $tabs[] = ['key' => 'totp', 'label' => 'Authenticator'];
}
if ($emailOtpEnabled) {
    $tabs[] = ['key' => 'email_otp', 'label' => 'Email OTP'];
}
if ($hasPin) {
    $tabs[] = ['key' => 'pin', 'label' => 'PIN Sandi'];
}
if ($tabs === []) {
    $tabs[] = ['key' => 'recovery', 'label' => 'Recovery Code'];
}

$tabCountClass = match (count($tabs)) {
    1       => 'auth-tabs-1',
    2       => 'auth-tabs-2',
    default => '',
};
$defaultMethod = $tabs[0]['key'];
?>

<nav class="auth-tabs <?= esc($tabCountClass) ?>" aria-label="Metode verifikasi">
  <?php foreach ($tabs as $tab): ?>
    <a class="<?= $method === $tab['key'] ? 'active' : '' ?>" href="<?= site_url('auth/verify?method=' . $tab['key']) ?>">
      <?= esc($tab['label']) ?>
    </a>
  <?php endforeach ?>
</nav>

<?php if ($method === 'totp' && $totpEnabled): ?>
  <div class="auth-info">Buka aplikasi Authenticator di ponsel Anda dan masukkan kode 6 digit yang berubah setiap 30 detik.</div>
  <form method="post" action="<?= site_url('auth/verify-totp') ?>">
    <?= csrf_field() ?>
    <label for="totpCode">Kode Authenticator (6 Digit Angka)</label>
    <div class="mb-3">
      <input
        id="totpCode"
        name="code"
        type="text"
        class="auth-otp-input"
        inputmode="numeric"
        pattern="[0-9]{6}"
        maxlength="6"
        autocomplete="one-time-code"
        placeholder="000000"
        autofocus
        required
      >
    </div>
    <button class="auth-primary" type="submit">Verifikasi &amp; Masuk</button>
  </form>
<?php elseif ($method === 'pin' && $hasPin): ?>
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
    <button class="auth-primary" type="submit">Verifikasi &amp; Masuk</button>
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
    <button class="auth-primary" type="submit">Verifikasi &amp; Masuk</button>
  </form>
<?php else: ?>
  <?php if (! $emailOtpEnabled): ?>
    <div class="auth-info">
      <strong>Mode Email OTP Online Belum Diaktifkan.</strong><br>
      Silakan gunakan <strong><?= $totpEnabled ? 'Authenticator' : 'PIN Sandi (Offline)' ?></strong> atau <strong>Recovery Code</strong> untuk masuk ke dashboard.
    </div>
    <div class="auth-actions">
      <a class="auth-secondary" href="<?= site_url('auth/verify?method=recovery') ?>">Recovery Code</a>
      <a class="auth-primary auth-primary-link" href="<?= site_url('auth/verify?method=' . $defaultMethod) ?>">Kembali ke Verifikasi Utama</a>
    </div>
  <?php else: ?>
    <div class="auth-info">
      Kode OTP 6 digit akan dikirim ke email <strong><?= esc($maskedEmail) ?></strong> dan berlaku selama <strong><?= (int) ($otpTtlMinutes ?? 5) ?> menit</strong>.
    </div>

    <div id="otpFeedbackAlert" class="auth-alert d-none" role="alert" aria-live="polite"></div>

    <div class="d-grid mb-3">
      <button
        type="button"
        id="btnSendOtp"
        class="auth-otp-send-btn"
        data-send-otp-url="<?= esc(site_url('auth/otp/send'), 'attr') ?>"
        data-offline-url="<?= esc(site_url('auth/verify?method=' . ($hasPin ? 'pin' : $defaultMethod)), 'attr') ?>"
        data-login-url="<?= esc(site_url('login'), 'attr') ?>"
        data-csrf-name="<?= esc(csrf_token(), 'attr') ?>"
        data-csrf-hash="<?= esc(csrf_hash(), 'attr') ?>"
        data-initial-cooldown="<?= (int) ($initialCooldownRemaining ?? 0) ?>"
        data-default-cooldown="<?= (int) ($otpCooldownSeconds ?? 60) ?>"
      >
        Kirim Kode OTP
      </button>
    </div>

    <form method="post" action="<?= site_url('auth/verify-otp') ?>">
      <?= csrf_field() ?>
      <label for="otpCode">Kode OTP (6 Digit Angka)</label>
      <div class="mb-3">
        <input
          id="otpCode"
          name="code"
          type="text"
          class="auth-otp-input"
          inputmode="numeric"
          pattern="[0-9]{6}"
          maxlength="6"
          autocomplete="one-time-code"
          placeholder="000000"
          required
        >
      </div>
      <button class="auth-primary" type="submit">Verifikasi &amp; Masuk</button>
    </form>
  <?php endif ?>
<?php endif ?>

<div class="auth-recovery-link mt-3">
  <?php if ($method === 'recovery'): ?>
    <span>Sedang memakai Recovery Code.</span>
    <a href="<?= site_url('auth/verify?method=' . $defaultMethod) ?>">Kembali ke Verifikasi Utama</a>
  <?php else: ?>
    <span>Tidak bisa mengakses metode utama?</span>
    <a href="<?= site_url('auth/verify?method=recovery') ?>">Gunakan Recovery Code</a>
  <?php endif ?>
</div>

<form method="post" action="<?= site_url('auth/cancel') ?>" class="auth-back mt-3">
  <?= csrf_field() ?>
  <button type="submit" class="auth-link-btn">Kembali ke halaman login</button>
</form>
<?= $this->endSection() ?>
