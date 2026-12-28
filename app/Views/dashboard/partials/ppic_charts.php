<?php
$charts = is_array($charts ?? null) ? $charts : [];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$hppRows = $charts['hpp_by_product'] ?? [];
$costComp = $charts['cost_composition'] ?? ['segments' => [], 'total' => '0.00'];
$overused = is_array($charts['top_overused'] ?? null) ? $charts['top_overused'] : [];
$period = $charts['period'] ?? ['key' => 'month', 'label' => lang('Production.dashboard.period_month'), 'range_label' => ''];
$spbbLanjutan = is_array($spbbLanjutan ?? null) ? $spbbLanjutan : [];
$spbbLanjutanTotal = (int) ($spbbLanjutanTotal ?? count($spbbLanjutan));
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
$fmtQty = static fn (mixed $v): string => rtrim(rtrim(number_format((float) ($v ?? 0), 2, ',', '.'), '0'), ',');
$maxOverPct = 1.0;
foreach ($overused as $row) {
    $maxOverPct = max($maxOverPct, (float) ($row['over_pct'] ?? 0));
}
$maxHpp = 1.0;
foreach ($hppRows as $row) {
    $maxHpp = max($maxHpp, (float) ($row['avg_hpp'] ?? 0));
}
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/ppic', 'soLimit' => $soLimit ?? 5]) ?>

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
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-spbb-queue-title">
      <div class="jfn-card-header">
        <div class="d-flex align-items-center gap-2">
          <h2 class="jfn-h3 mb-0" id="ppic-spbb-queue-title"><?= esc(lang('Production.spbb_requests.index_title')) ?></h2>
          <span class="jfn-chip <?= $spbbLanjutanTotal > 0 ? 'jfn-chip-amber' : 'jfn-chip-green' ?>"><?= esc(lang('Production.dashboard.prod_docs_badge', ['count' => $spbbLanjutanTotal])) ?></span>
        </div>
        <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/spbb-requests') ?>"><?= esc(lang('Production.notifications.view_btn')) ?></a>
      </div>
      <?php if ($spbbLanjutan === []): ?>
        <p class="jfn-caption mb-0"><?= esc(lang('Production.spbb_requests.empty')) ?></p>
      <?php else: ?>
        <div class="d3-scroll-list">
          <?php foreach ($spbbLanjutan as $spbb): ?>
            <?php
            $st = (string) ($spbb['status'] ?? 'Requested');
            $stChip = $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber';
            $woId = (int) ($spbb['work_order_id'] ?? $spbb['wo_id'] ?? 0);
            $docNo = (string) ($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-');
            $reason = (string) ($spbb['request_notes'] ?? $spbb['notes'] ?? $spbb['reason'] ?? '');
            ?>
            <div class="d3-alert-row">
              <div>
                <div class="fw-semibold">
                  <span class="jfn-doc-pill jfn-doc-code"><?= esc($docNo) ?></span>
                  <?php if ($woId > 0): ?>
                    <a class="ms-1 text-decoration-none" href="<?= site_url('production/work-orders/' . $woId) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . $woId)) ?></a>
                  <?php endif; ?>
                </div>
                <?php if ($reason !== ''): ?>
                  <div class="jfn-caption mt-1"><?= esc($reason) ?></div>
                <?php endif; ?>
              </div>
              <span class="jfn-chip <?= $stChip ?> jfn-nowrap">
                <?= esc($st === 'Posted' ? lang('Production.spbb_requests.status_posted') : lang('Production.spbb_requests.status_waiting')) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- 4. Analitik PPIC (6 : 6): Komposisi Biaya Produksi & Top 5 Bahan Melebihi Standar BOM -->
<div class="row g-3 mt-0">
  <div class="col-12 col-xl-6">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-cost-comp-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3 mb-0" id="ppic-cost-comp-title"><?= esc(lang('Production.dashboard.cost_comp_title')) ?></h2>
          <div class="jfn-caption"><?= esc(lang('Production.dashboard.cost_comp_sub', ['label' => $period['label'], 'total' => $fmtRp($costComp['total'] ?? 0)])) ?></div>
        </div>
        <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('reports/production-hpp') ?>"><?= esc(lang('Production.dashboard.overuse_report_btn')) ?></a>
      </div>
      <?php $costTotal = (float) ($costComp['total'] ?? 0); ?>
      <?php if ($costTotal <= 0): ?>
        <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.cost_comp_empty')) ?></p>
      <?php else: ?>
        <div class="d3-stacked-track mb-3" role="img" aria-label="<?= esc(lang('Production.dashboard.cost_comp_title'), 'attr') ?>">
          <?php foreach (($costComp['segments'] ?? []) as $seg): ?>
            <?php if ((float) ($seg['pct'] ?? 0) > 0): ?>
              <span class="d3-stacked-segment d3-chart-fill--<?= esc($seg['tone'], 'attr') ?>" style="--d3-chart-width: <?= round((float) $seg['pct'], 2) ?>%" title="<?= esc($seg['label'] . ': ' . $fmtRp($seg['value']) . ' (' . number_format((float) $seg['pct'], 1, ',', '.') . '%)', 'attr') ?>"></span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
        <ul class="d3-status-list mb-0">
          <?php foreach (($costComp['segments'] ?? []) as $seg): ?>
            <li>
              <span>
                <i class="d3-chart-swatch d3-chart-swatch--<?= esc($seg['tone'], 'attr') ?>"></i>
                <a href="<?= site_url($seg['url']) ?>"><?= esc($seg['label']) ?></a>
              </span>
              <strong><?= esc($fmtRp($seg['value'])) ?> <span class="jfn-caption">(<?= esc(number_format((float) $seg['pct'], 1, ',', '.')) ?>%)</span></strong>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-12 col-xl-6">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-overuse-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3 mb-0" id="ppic-overuse-title"><?= esc(lang('Production.dashboard.overuse_title')) ?></h2>
          <div class="jfn-caption"><?= esc(lang('Production.dashboard.overuse_sub', ['label' => $period['label']])) ?></div>
        </div>
        <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('reports/material-usage') ?>"><?= esc(lang('Production.dashboard.overuse_report_btn')) ?></a>
      </div>
      <?php if ($overused === []): ?>
        <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.overuse_empty')) ?></p>
      <?php else: ?>
        <div class="d3-hbar-chart">
          <?php foreach ($overused as $row): ?>
            <div class="d3-hbar-row">
              <span class="d3-hbar-label">
                <strong><?= esc($row['item_code']) ?> - <?= esc($row['item_name']) ?></strong>
                <span><?= esc(lang('Production.dashboard.overuse_detail', [
                    'actual' => $fmtQty($row['total_consumed']),
                    'recipe' => $fmtQty($row['total_recipe']),
                    'over'   => $fmtQty($row['total_over']),
                    'unit'   => $row['unit_code'],
                ])) ?></span>
              </span>
              <span class="d3-hbar-track">
                <span class="d3-hbar-fill d3-chart-fill--red" style="--d3-chart-width: <?= round(((float) $row['over_pct'] / $maxOverPct) * 100, 2) ?>%"></span>
              </span>
              <strong class="d3-chart-row-value">+<?= esc(number_format((float) $row['over_pct'], 1, ',', '.')) ?>%</strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>
