<?php
/** @var string $resetUrl @var string|null $submitLabel */
?>
<div class="ppic-filter-actions d3-filter-actions">
  <button class="btn-jfn-primary" type="submit"><?= esc($submitLabel ?? 'Terapkan Filter') ?></button>
  <a class="btn-jfn-secondary" href="<?= esc($resetUrl, 'attr') ?>">Reset Filter</a>
</div>
