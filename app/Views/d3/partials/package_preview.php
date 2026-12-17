<?php
$packageName = (string) ($packageName ?? 'Produk');
$packageCode = (string) ($packageCode ?? '');
$packageWeight = $packageWeight ?? null;
$packageMeta = (string) ($packageMeta ?? '');
$packageStatus = (string) ($packageStatus ?? '');
?>
<div class="d3-package-scene" aria-label="Preview kemasan <?= esc($packageName, 'attr') ?>">
  <div class="d3-package">
    <div class="d3-package__side"></div>
    <div class="d3-package__front">
      <span class="d3-package__brand">JATIM FOOD</span>
      <strong><?= esc($packageName) ?></strong>
      <?php if ($packageCode !== ''): ?><span class="d3-package__code"><?= esc($packageCode) ?></span><?php endif; ?>
      <span class="d3-package__chips" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
      <span class="d3-package__weight"><?= $packageWeight === null || $packageWeight === '' ? 'Berat bersih belum diisi' : esc(rtrim(rtrim(number_format((float) $packageWeight, 2, ',', '.'), '0'), ',')) . ' g' ?></span>
    </div>
    <div class="d3-package__top"></div>
  </div>
  <div class="d3-package-caption">
    <?php if ($packageStatus !== ''): ?><span class="jfn-chip jfn-chip-green"><?= esc($packageStatus) ?></span><?php endif; ?>
    <?php if ($packageMeta !== ''): ?><span><?= esc($packageMeta) ?></span><?php endif; ?>
  </div>
</div>
