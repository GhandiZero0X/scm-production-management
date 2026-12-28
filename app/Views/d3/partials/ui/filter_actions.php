<?php
/** @var string $resetUrl @var string|null $submitLabel @var string|null $resetLabel */
?>
<div class="ppic-filter-actions d3-filter-actions">
  <button class="btn-jfn-primary" type="submit"><?= esc($submitLabel ?? lang('Production.reports.filter_btn')) ?></button>
  <a class="btn-jfn-secondary" href="<?= esc($resetUrl, 'attr') ?>"><?= esc($resetLabel ?? lang('Production.reports.reset_btn')) ?></a>
</div>
