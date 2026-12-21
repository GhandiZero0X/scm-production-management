<?php
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$basePath = (string) ($basePath ?? 'dashboard/ppic');
$options = [
    'week' => 'Minggu Ini',
    'month' => 'Bulan Ini',
    'year' => 'Tahun Ini',
    'last14' => '14 Hari Terakhir',
];
$current = array_key_exists((string) ($period['key'] ?? ''), $options) ? (string) $period['key'] : 'month';
$selectId = 'd3-period-' . str_replace('/', '-', $basePath);
?>
<div class="d3-period-bar mb-3">
  <div>
    <strong>Periode chart</strong>
    <span class="jfn-caption"><?= esc($period['range_label'] ?? '') ?>, zona Asia/Jakarta. Antrean dan status tetap kondisi sekarang.</span>
  </div>
  <form method="get" action="<?= site_url($basePath) ?>" class="d3-period-form">
    <label class="visually-hidden" for="<?= esc($selectId, 'attr') ?>">Pilih periode chart dashboard</label>
    <select class="form-select d3-period-select" id="<?= esc($selectId, 'attr') ?>" name="period" onchange="this.form.submit()">
      <?php foreach ($options as $key => $label): ?>
        <option value="<?= esc($key, 'attr') ?>" <?= $current === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn-jfn-secondary btn-jfn-sm">Terapkan</button></noscript>
  </form>
</div>
