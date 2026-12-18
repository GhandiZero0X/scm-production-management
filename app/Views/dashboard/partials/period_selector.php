<?php
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$basePath = (string) ($basePath ?? 'dashboard/ppic');
$options = [
    'week' => 'Minggu Ini',
    'month' => 'Bulan Ini',
    'year' => 'Tahun Ini',
    'last14' => '14 Hari Terakhir',
];
?>
<div class="d3-period-bar mb-3">
  <div>
    <strong>Periode chart: <?= esc($period['label'] ?? 'Bulan Ini') ?></strong>
    <span class="jfn-caption"><?= esc($period['range_label'] ?? '') ?>, zona Asia/Jakarta. Antrean dan status tetap snapshot sekarang.</span>
  </div>
  <nav class="d3-period-options" aria-label="Pilih periode chart dashboard">
    <?php foreach ($options as $key => $label): ?>
      <a href="<?= site_url($basePath . '?period=' . $key) ?>" class="<?= ($period['key'] ?? 'month') === $key ? 'is-active' : '' ?>" <?= ($period['key'] ?? 'month') === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
  </nav>
</div>
