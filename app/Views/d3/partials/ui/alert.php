<?php
/** @var string $message @var string|null $tone @var string|null $title */
$tone = in_array($tone ?? '', ['info', 'success', 'warning', 'danger'], true) ? $tone : 'info';
?>
<div class="jfn-alert jfn-alert-<?= esc($tone, 'attr') ?> mb-3" role="<?= $tone === 'danger' ? 'alert' : 'status' ?>">
  <span><?php if (! empty($title)): ?><strong><?= esc($title) ?></strong> <?php endif; ?><?= esc($message) ?></span>
</div>
