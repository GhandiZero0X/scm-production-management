<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill">Login Pertama - Kode Pemulihan</span>
<h1>Simpan Kode Pemulihan</h1>
<p class="auth-subtitle">Delapan kode di bawah ini hanya ditampilkan satu kali. Setiap kode hanya dapat digunakan satu kali apabila Anda tidak dapat memakai PIN Sandi atau Email OTP.</p>

<div class="auth-recovery-grid" id="recoveryCodesList">
  <?php foreach ($recoveryCodes as $idx => $code): ?>
    <div class="auth-recovery-item">
      <span class="auth-recovery-num"><?= $idx + 1 ?>.</span>
      <code><?= esc($code) ?></code>
    </div>
  <?php endforeach ?>
</div>

<button type="button" class="auth-secondary w-100 mb-3" data-copy-recovery-codes>
  <i class="bi bi-clipboard me-2"></i><span>Salin Semua Kode</span>
</button>

<div class="auth-info">Simpan seluruh kode pemulihan di tempat yang aman dan jangan bagikan kepada siapa pun.</div>

<label class="auth-check mb-3" for="confirmSavedCodes">
  <input id="confirmSavedCodes" type="checkbox" data-confirm-recovery-checkbox>
  <span>Saya sudah mencatat dan menyimpan seluruh kode pemulihan ini.</span>
</label>

<div class="d-grid gap-2">
  <a class="auth-primary auth-primary-link is-disabled" href="<?= esc(site_url('account/security?onboarding=1')) ?>" data-recovery-continue aria-disabled="true" tabindex="-1">
    <i class="bi bi-qr-code-scan me-2"></i><span>Aktifkan Authenticator (QR Code)</span>
  </a>
  <a class="auth-secondary is-disabled" href="<?= esc($dashboardUrl) ?>" data-recovery-continue aria-disabled="true" tabindex="-1">
    Lanjut ke Dashboard
  </a>
</div>
<?= $this->endSection() ?>
