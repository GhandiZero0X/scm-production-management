<?php
/** @var string $message @var int|null $colspan */
if (! empty($colspan)):
?>
<tr><td colspan="<?= (int) $colspan ?>" class="d3-empty-state"><?= esc($message) ?></td></tr>
<?php else: ?>
<p class="d3-empty-state mb-0"><?= esc($message) ?></p>
<?php endif; ?>
