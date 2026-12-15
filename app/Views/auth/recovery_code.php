<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<span class="auth-pill">Login Pertama - Aktivasi Keamanan</span>
<h1>Simpan Kode Pemulihan</h1>
<p class="auth-subtitle">Kode ini hanya tampil sekali dan hanya bisa dipakai sekali bila OTP dan PIN tidak bisa dipakai.</p>

<div class="auth-recovery-code"><?= esc($recoveryCode) ?></div>
<div class="auth-info">Simpan kode di tempat aman. Jangan bagikan kode ini ke siapa pun.</div>

<a class="auth-primary auth-primary-link" href="<?= site_url('dashboard') ?>">Sudah Disimpan, Masuk Dashboard</a>
<?= $this->endSection() ?>
