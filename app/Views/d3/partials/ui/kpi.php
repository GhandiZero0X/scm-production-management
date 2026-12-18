<?php
/** @var string $title @var string $value @var string|null $caption @var string|null $tone */
$tone = in_array($tone ?? '', ['green', 'blue', 'amber', 'red', 'slate', 'gold'], true) ? $tone : 'gold';
?>
<div class="jfn-kpi-card jfn-kpi-card--<?= esc($tone, 'attr') ?>">
  <div class="jfn-kpi-title"><?= esc($title) ?></div>
  <div class="jfn-kpi-value"><?= esc($value) ?></div>
  <?php if (! empty($caption)): ?><div class="jfn-kpi-caption"><?= esc($caption) ?></div><?php endif; ?>
</div>
