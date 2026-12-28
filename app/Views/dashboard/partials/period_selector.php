<?php
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => lang('Production.dashboard.period_month'), 'range_label' => ''];
$basePath = (string) ($basePath ?? 'dashboard/ppic');
$options = [
    'week' => lang('Production.dashboard.period_week'),
    'month' => lang('Production.dashboard.period_month'),
    'year' => lang('Production.dashboard.period_year'),
    'last14' => lang('Production.dashboard.period_14d'),
];
$current = array_key_exists((string) ($period['key'] ?? ''), $options) ? (string) $period['key'] : 'month';
$selectId = 'd3-period-' . str_replace('/', '-', $basePath);
$soLimit = \App\Modules\D3\Services\D3DashboardService::normalizeSoLimit($soLimit ?? 5);
?>
<div class="d3-period-bar mb-3">
  <div>
    <strong><?= esc(lang('Production.dashboard.period')) ?></strong>
    <span class="jfn-caption"><?= esc($period['range_label'] ?? '') ?> WIB</span>
  </div>
  <form method="get" action="<?= site_url($basePath) ?>" class="d3-period-form">
    <input type="hidden" name="so_limit" value="<?= $soLimit ?>">
    <label class="visually-hidden" for="<?= esc($selectId, 'attr') ?>"><?= esc(lang('Production.dashboard.period_aria')) ?></label>
    <select class="form-select d3-period-select" id="<?= esc($selectId, 'attr') ?>" name="period" onchange="this.form.submit()">
      <?php foreach ($options as $key => $label): ?>
        <option value="<?= esc($key, 'attr') ?>" <?= $current === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Production.dashboard.apply')) ?></button></noscript>
  </form>
</div>
