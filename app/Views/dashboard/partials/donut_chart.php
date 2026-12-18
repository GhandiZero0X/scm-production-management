<?php
$segments = is_array($segments ?? null) ? $segments : [];
$total = (int) ($total ?? 0);
$unit = (string) ($unit ?? '');
$centerLabel = (string) ($centerLabel ?? 'Total');
$ariaLabel = (string) ($ariaLabel ?? 'Diagram donut');
$radius = 70.0;
$circumference = 2 * M_PI * $radius;
$offset = 0.0;
$pct = static fn (int $value): string => $total > 0
    ? str_replace('.', ',', number_format(($value / $total) * 100, 1, '.', ''))
    : '0';
?>
<div class="d3-donut-layout">
  <svg class="d3-donut-svg" viewBox="0 0 180 180" role="img" aria-label="<?= esc($ariaLabel . ' total ' . $total . ' ' . $unit, 'attr') ?>">
    <circle cx="90" cy="90" r="<?= $radius ?>" class="d3-donut-track"></circle>
    <?php foreach ($segments as $segment): ?>
      <?php
      $value = (int) ($segment['value'] ?? 0);
      if ($value <= 0 || $total <= 0) {
          continue;
      }
      $length = ($value / $total) * $circumference;
      $dash = max(0.0, $length - 2);
      ?>
      <?php if (! empty($segment['url'])): ?><a href="<?= site_url($segment['url']) ?>" aria-label="Lihat daftar <?= esc($segment['label'], 'attr') ?>"><?php endif; ?>
      <circle cx="90" cy="90" r="<?= $radius ?>"
        class="d3-donut-segment d3-donut-segment--<?= esc($segment['tone'] ?? 'gray', 'attr') ?><?= ! empty($segment['url']) ? ' d3-donut-segment--link' : '' ?>"
        stroke-dasharray="<?= round($dash, 2) ?> <?= round($circumference - $dash, 2) ?>"
        stroke-dashoffset="<?= round(-$offset, 2) ?>"
        transform="rotate(-90 90 90)">
        <title><?= esc($segment['label']) ?> <?= esc((string) $value) ?> <?= esc($unit) ?> (<?= esc($pct($value)) ?>%)<?= ! empty($segment['url']) ? ', klik untuk daftar terfilter' : '' ?></title>
      </circle>
      <?php if (! empty($segment['url'])): ?></a><?php endif; ?>
      <?php $offset += $length; ?>
    <?php endforeach; ?>
    <text x="90" y="88" text-anchor="middle" class="d3-donut-total"><?= esc((string) $total) ?></text>
    <text x="90" y="108" text-anchor="middle" class="d3-donut-center-label"><?= esc($centerLabel) ?></text>
  </svg>
  <ul class="d3-donut-legend">
    <?php foreach ($segments as $segment): ?>
      <?php $value = (int) ($segment['value'] ?? 0); ?>
      <li>
        <i class="d3-chart-swatch d3-chart-swatch--<?= esc($segment['tone'] ?? 'gray', 'attr') ?>"></i>
        <?php if (! empty($segment['url'])): ?>
          <a href="<?= site_url($segment['url']) ?>"><?= esc($segment['label']) ?></a>
        <?php else: ?>
          <span><?= esc($segment['label']) ?></span>
        <?php endif; ?>
        <strong><?= esc((string) $value) ?> <?= esc($unit) ?></strong>
        <span class="d3-donut-pct"><?= esc($pct($value)) ?>%</span>
        <?php if (! empty($segment['detail'])): ?><small><?= esc($segment['detail']) ?></small><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
