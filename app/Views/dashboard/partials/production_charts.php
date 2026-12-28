<?php
$charts = is_array($charts ?? null) ? $charts : [];
$queue = $charts['wo_queue'] ?? ['stages' => [], 'statuses' => [], 'max' => 0, 'total' => 0];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$obstacles = is_array($charts['obstacles'] ?? null) ? $charts['obstacles'] : [];
usort($obstacles, static fn (array $a, array $b): int => (int) ($b['value'] ?? 0) <=> (int) ($a['value'] ?? 0));
$achievements = is_array($achievements ?? null) ? $achievements : [];
$period = $charts['period'] ?? ['key' => 'month', 'label' => lang('Production.dashboard.period_month'), 'range_label' => ''];
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$maxStage = max(1, (int) ($queue['max'] ?? 0));
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/production', 'soLimit' => $soLimit ?? 5]) ?>
<?= view('dashboard/partials/trend_line_chart', ['trend' => $trend, 'period' => $period, 'idPrefix' => 'production-trend']) ?>

<div class="d3-chart-grid d3-chart-grid--7-5">
  <div class="col-12 col-xl-7">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="production-queue-title">
      <div class="jfn-card-header">
        <h2 class="jfn-h3" id="production-queue-title"><?= esc(lang('Production.dashboard.queue_title')) ?></h2>
        <span class="jfn-caption"><?= esc(lang('Production.dashboard.queue_active_count', ['count' => (int) ($queue['total'] ?? 0)])) ?></span>
      </div>
      <?php if ((int) ($queue['total'] ?? 0) === 0): ?>
        <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.queue_empty')) ?></p>
      <?php else: ?>
        <div class="d3-chart-legend">
          <?php foreach (($queue['statuses'] ?? []) as $status): ?>
            <span><i class="d3-chart-swatch d3-chart-swatch--<?= esc($status['tone'], 'attr') ?>"></i><?= esc($status['label']) ?></span>
          <?php endforeach; ?>
        </div>
        <div class="d3-stage-bars">
          <?php foreach (($queue['stages'] ?? []) as $stage): ?>
            <div class="d3-stage-row">
              <a class="d3-stage-label" href="<?= site_url('production/work-orders?wo_type=' . rawurlencode((string) $stage['key'])) ?>"><?= esc($stage['label']) ?></a>
              <span class="d3-stacked-track d3-stage-track" role="img" aria-label="<?= esc($stage['label'] . ' ' . (int) $stage['total'] . ' WO', 'attr') ?>">
                <?php foreach (($stage['segments'] ?? []) as $segment): ?>
                  <?php if ((int) $segment['value'] > 0): ?>
                    <span class="d3-stacked-segment d3-chart-fill--<?= esc($segment['tone'], 'attr') ?>" style="--d3-chart-width: <?= round(((int) $segment['value'] / $maxStage) * 100, 2) ?>%" title="<?= esc($segment['label'] . ' ' . (int) $segment['value'] . ' WO', 'attr') ?>"></span>
                  <?php endif; ?>
                <?php endforeach; ?>
              </span>
              <strong class="d3-chart-row-value"><?= (int) $stage['total'] ?> WO</strong>
              <span class="d3-stage-detail">
                <?php
                $detail = [];
                foreach (($stage['segments'] ?? []) as $segment) {
                    if ((int) $segment['value'] > 0) {
                        $detail[] = $segment['label'] . ' ' . (int) $segment['value'];
                    }
                }
                echo esc($detail === [] ? lang('Production.dashboard.queue_no_wo') : implode(', ', $detail));
                ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="production-obstacle-title">
      <div class="jfn-card-header">
        <h2 class="jfn-h3" id="production-obstacle-title"><?= esc(lang('Production.dashboard.obstacle_title')) ?></h2>
      </div>
      <div class="d3-priority-list">
        <?php foreach ($obstacles as $row): ?>
          <a class="d3-priority-row" href="<?= site_url($row['url']) ?>">
            <span><?= esc($row['label']) ?></span>
            <strong><?= esc((string) $row['value']) ?> <?= esc($row['unit']) ?></strong>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</div>

<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="production-achievement-title">
  <div class="jfn-card-header">
    <h2 class="jfn-h3" id="production-achievement-title"><?= esc(lang('Production.dashboard.achieve_title')) ?></h2>
    <span class="jfn-caption"><?= esc($period['label']) ?>, PCS</span>
  </div>
  <?php if ($achievements === []): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.achieve_empty')) ?></p>
  <?php else: ?>
    <div class="d3-bullet-chart">
      <?php foreach ($achievements as $row): ?>
        <?php
        $target = (string) ($row['total_target'] ?? '0');
        $produced = (string) ($row['total_produced'] ?? '0');
        $pct = bccomp($target, '0', 4) > 0 ? bcdiv(bcmul($produced, '100', 4), $target, 1) : '0.0';
        $width = max(0.0, min(100.0, (float) $pct));
        ?>
        <div class="d3-bullet-row">
          <div class="d3-hbar-label"><strong><?= esc($row['item_code'] ?? '') ?></strong><span><?= esc($row['item_name'] ?? '') ?></span></div>
          <div>
            <div class="d3-bullet-track" role="img" aria-label="<?= esc(lang('Production.dashboard.achieve_aria', ['produced' => $fmt($produced), 'target' => $fmt($target)]), 'attr') ?>">
              <span class="d3-bullet-fill" style="--d3-chart-width: <?= round($width, 2) ?>%"></span>
            </div>
            <div class="d3-bullet-scale"><span><?= esc(lang('Production.dashboard.achieve_result', ['qty' => $fmt($produced)])) ?></span><span><?= esc(lang('Production.dashboard.achieve_target', ['qty' => $fmt($target)])) ?></span></div>
          </div>
          <strong class="d3-chart-row-value"><?= esc(str_replace('.', ',', $pct)) ?>%</strong>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
