<?php
/** @var list<string>|null $errors @var string|null $id */
$errors = array_values(array_filter((array) ($errors ?? []), static fn (mixed $e): bool => trim((string) $e) !== ''));
if ($errors !== []):
?>
<div class="jfn-alert jfn-alert-danger d3-error-summary mb-3" id="<?= esc($id ?? 'd3ErrorSummary', 'attr') ?>" role="alert" tabindex="-1" data-d3-error-summary>
  <div>
    <strong>Periksa lagi:</strong>
    <ul class="mb-0">
      <?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?>
    </ul>
  </div>
</div>
<?php endif; ?>
