<?php
/** @var string $label @var string|null $chip */
$chip = preg_match('/^jfn-chip-(green|amber|red|blue|gray|bluegray|gold)$/', (string) ($chip ?? '')) ? $chip : 'jfn-chip-gray';
?>
<span class="jfn-chip <?= esc($chip, 'attr') ?>"><?= esc($label) ?></span>
