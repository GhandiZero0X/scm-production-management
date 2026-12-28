<?php
$segments = is_array($segments ?? null) ? $segments : [];
$total = (int) ($total ?? array_sum(array_map(static fn (array $s): int => (int) ($s['value'] ?? 0), $segments)));
$unit = (string) ($unit ?? '');
?>
<?php if ($total <= 0): ?>
  <p class="jfn-caption mb-0"><?= esc((string) ($emptyText ?? lang('Production.dashboard.no_data'))) ?></p>
<?php else: ?>
  <div class="d3-stacked-track" role="img" aria-label="<?= esc(implode(', ', array_map(static fn (array $s): string => $s['label'] . ' ' . (int) $s['value'], $segments)), 'attr') ?>">
    <?php foreach ($segments as $segment): ?>
      <?php $value = (int) ($segment['value'] ?? 0); ?>
      <?php if ($value > 0): ?>
        <span class="d3-stacked-segment d3-chart-fill--<?= esc($segment['tone'] ?? 'gray', 'attr') ?>" style="--d3-chart-width: <?= round(($value / $total) * 100, 2) ?>%"></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <ul class="d3-status-list">
    <?php foreach ($segments as $segment): ?>
      <li>
        <span><i class="d3-chart-swatch d3-chart-swatch--<?= esc($segment['tone'] ?? 'gray', 'attr') ?>"></i>
        <?php if (! empty($segment['url'])): ?>
          <a href="<?= site_url($segment['url']) ?>"><?= esc($segment['label']) ?></a>
        <?php else: ?>
          <?= esc($segment['label']) ?>
        <?php endif; ?>
        </span>
        <strong><?= esc((string) (int) ($segment['value'] ?? 0)) ?> <?= esc($unit) ?></strong>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
