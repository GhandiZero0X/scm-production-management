<?php
$charts = is_array($charts ?? null) ? $charts : [];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$hppRows = $charts['hpp_by_product'] ?? [];
$bomStatus = $charts['bom_status'] ?? ['segments' => [], 'total' => 0];
$period = $charts['period'] ?? ['key' => 'month', 'label' => lang('Production.dashboard.period_month'), 'range_label' => ''];
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
$maxHpp = 1.0;
foreach ($hppRows as $row) {
    $maxHpp = max($maxHpp, (float) ($row['avg_hpp'] ?? 0));
}
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/ppic', 'soLimit' => $soLimit ?? 5]) ?>
<?= view('dashboard/partials/trend_line_chart', ['trend' => $trend, 'period' => $period, 'idPrefix' => 'ppic-trend']) ?>

<div class="d3-chart-grid d3-chart-grid--7-5">
  <div class="col-12 col-xl-7">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-hpp-title">
      <div class="jfn-card-header">
        <h2 class="jfn-h3" id="ppic-hpp-title"><?= esc(lang('Production.dashboard.hpp_chart_title')) ?></h2>
        <span class="jfn-caption"><?= esc(lang('Production.dashboard.hpp_chart_sub', ['label' => $period['label']])) ?></span>
      </div>
      <?php if ($hppRows === []): ?>
        <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.hpp_chart_empty')) ?></p>
      <?php else: ?>
        <div class="d3-hbar-chart">
          <?php foreach ($hppRows as $row): ?>
            <a class="d3-hbar-row d3-hbar-row--link" href="<?= site_url('production/bom?q=' . rawurlencode((string) $row['item_code'])) ?>">
              <span class="d3-hbar-label"><strong><?= esc($row['item_code']) ?></strong><span><?= esc($row['item_name']) ?></span></span>
              <span class="d3-hbar-track"><span class="d3-hbar-fill d3-chart-fill--gold" style="--d3-chart-width: <?= round(((float) $row['avg_hpp'] / $maxHpp) * 100, 2) ?>%"></span></span>
              <strong class="d3-chart-row-value"><?= esc($fmtRp($row['avg_hpp'])) ?>/PCS</strong>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-bom-status-title">
      <div class="jfn-card-header">
        <h2 class="jfn-h3" id="ppic-bom-status-title"><?= esc(lang('Production.dashboard.bom_chart_title')) ?></h2>
        <span class="jfn-caption"><?= (int) ($bomStatus['total'] ?? 0) ?> <?= esc(lang('Production.dashboard.bom_chart_unit')) ?></span>
      </div>
      <?= view('dashboard/partials/status_bars', [
          'segments' => $bomStatus['segments'] ?? [],
          'total' => (int) ($bomStatus['total'] ?? 0),
          'unit' => lang('Production.dashboard.bom_chart_unit'),
          'emptyText' => lang('Production.dashboard.bom_chart_empty'),
      ]) ?>
    </section>
  </div>
</div>
