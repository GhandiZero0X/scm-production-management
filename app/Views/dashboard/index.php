<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Dashboard</h1>
    <p class="jfn-caption mt-1 mb-0">
      Selamat datang, <?= esc($userName ?? '') ?>. Anda masuk sebagai <?= esc($userRole ?? '') ?>.
    </p>
  </div>
</div>

<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Ringkasan Akun</h2>
  </div>
  <p class="mb-1">Nama: <strong><?= esc($userName ?? '') ?></strong></p>
  <p class="mb-1">Peran: <strong><?= esc($userRole ?? '') ?></strong></p>
  <p class="mb-1">Domain: <strong><?= esc($domainCode ?? 'SYS') ?></strong></p>
</section>
<?= $this->endSection() ?>
