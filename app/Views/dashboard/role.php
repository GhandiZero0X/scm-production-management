<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Dashboard <?= esc($definition['label']) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Selamat datang, <?= esc($userName ?? '') ?>. <?= esc($definition['description']) ?>
    </p>
  </div>
  <span class="jfn-chip jfn-chip-green"><?= esc($definition['domain']) ?></span>
</div>

<?php if (! empty($error)): ?>
  <div class="alert alert-warning" role="alert"><?= esc($error) ?></div>
<?php endif; ?>

<?php if ($metrics !== []): ?>
  <div class="row g-3 mb-3">
    <?php foreach ($metrics as $metric): ?>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--<?= esc($metric['tone']) ?>">
          <div class="jfn-kpi-title"><?= esc($metric['label']) ?></div>
          <div class="jfn-kpi-value"><?= esc((string) $metric['value']) ?></div>
          <div class="jfn-kpi-caption"><?= esc($metric['caption']) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Menu dan Tanggung Jawab <?= esc($definition['label']) ?></h2>
  </div>
  <p class="jfn-caption">
    Hak akses halaman mengikuti SRS. Menu modul yang halamannya belum dibuat ditandai menyusul dan belum bisa dibuka.
  </p>
  <div class="row g-3">
    <?php foreach ($definition['menus'] as $menu): ?>
      <div class="col-12 col-md-6 col-xl-4">
        <article class="h-100 border rounded-3 p-3 bg-white">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <h3 class="h6 mb-2"><?= esc($menu[0]) ?></h3>
            <?php if (! empty($menu[3])): ?><span class="jfn-chip jfn-chip-green">Tersedia</span><?php else: ?><span class="jfn-chip jfn-chip-amber">Menyusul</span><?php endif; ?>
          </div>
          <p class="jfn-caption mb-2"><?= esc($menu[1]) ?></p>
          <span class="jfn-chip jfn-chip-green-outline"><?= esc($menu[2]) ?></span>
          <?php if (! empty($menu[3])): ?><div class="mt-3"><a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url($menu[3]) ?>">Buka Halaman</a></div><?php endif; ?>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Ringkasan Akun</h2>
  </div>
  <p class="mb-1">Nama: <strong><?= esc($userName ?? '') ?></strong></p>
  <p class="mb-1">Peran: <strong><?= esc($userRole ?? '') ?></strong></p>
  <p class="mb-3">Domain: <strong><?= esc($domainCode ?? 'SYS') ?></strong></p>
  <form method="post" action="<?= site_url('logout') ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn-jfn-secondary">Keluar</button>
  </form>
</section>
<?= $this->endSection() ?>
