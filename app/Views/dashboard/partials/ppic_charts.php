<?php
$charts = is_array($charts ?? null) ? $charts : [];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$bottleneck = $charts['wo_bottleneck'] ?? ['stages' => [], 'statuses' => [], 'max' => 0, 'total' => 0];
$hppRows = $charts['hpp_by_product'] ?? [];
$bomStatus = $charts['bom_status'] ?? ['segments' => [], 'total' => 0];
$period = $charts['period'] ?? ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
$maxHpp = 1.0;
foreach ($hppRows as $row) {
    $maxHpp = max($maxHpp, (float) ($row['avg_hpp'] ?? 0));
}
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/ppic']) ?>
<?= view('dashboard/partials/trend_line_chart', ['trend' => $trend, 'period' => $period, 'idPrefix' => 'ppic-trend']) ?>

<div class="row g-3 mb-3">
  <div class="col-12 col-xl-7">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-bottleneck-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3" id="ppic-bottleneck-title">Bottleneck WO per Tahap (Snapshot Sekarang)</h2>
          <div class="jfn-caption">WO aktif L1, L2, L3, dan WO-QC berdasarkan status. Klik tahap untuk daftar terfilter.</div>
        </div>
        <span class="jfn-chip jfn-chip-blue"><?= esc((string) ($bottleneck['total'] ?? 0)) ?> WO aktif</span>
      </div>
      <?php if ((int) ($bottleneck['total'] ?? 0) === 0): ?>
        <p class="jfn-caption mb-0">Tidak ada WO aktif saat ini.</p>
      <?php else: ?>
        <div class="d3-stacked-chart">
          <?php foreach (($bottleneck['stages'] ?? []) as $stage): ?>
            <div class="d3-stacked-row">
              <a class="d3-chart-row-label" href="<?= site_url('production/work-orders?wo_type=' . rawurlencode((string) $stage['key'])) ?>"><?= esc($stage['label']) ?></a>
              <div class="d3-stacked-track" role="img" aria-label="<?= esc($stage['label'] . ' total ' . $stage['total'] . ' WO aktif', 'attr') ?>">
                <?php foreach (($stage['segments'] ?? []) as $segment): if ((int) $segment['value'] === 0) { continue; } ?>
                  <span class="d3-stacked-segment d3-chart-fill--<?= esc($segment['tone']) ?>" style="--d3-chart-width: <?= round(((int) $segment['value'] / max(1, (int) $bottleneck['max'])) * 100, 2) ?>%" title="<?= esc($stage['label'] . ' ' . $segment['label'] . ' ' . $segment['value'] . ' WO', 'attr') ?>"></span>
                <?php endforeach; ?>
              </div>
              <strong class="d3-chart-row-value"><?= esc((string) $stage['total']) ?> WO</strong>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="d3-chart-legend mt-3">
          <?php foreach (($bottleneck['statuses'] ?? []) as $status): ?>
            <span><i class="d3-chart-swatch d3-chart-swatch--<?= esc($status['tone']) ?>"></i><?= esc($status['label']) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="ppic-hpp-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3" id="ppic-hpp-title">HPP Rata-rata per Produk <?= esc($period['label']) ?></h2>
          <div class="jfn-caption">Rupiah per PCS dari snapshot hasil produksi, atau estimasi PRO bila hasil belum ada.</div>
        </div>
      </div>
      <?php if ($hppRows === []): ?>
        <p class="jfn-caption mb-0">Belum ada data HPP produk.</p>
      <?php else: ?>
        <div class="d3-hbar-chart">
          <?php foreach ($hppRows as $row): ?>
            <div class="d3-hbar-row">
              <div class="d3-hbar-label"><strong><?= esc($row['item_code']) ?></strong><span><?= esc($row['item_name']) ?></span></div>
              <div class="d3-hbar-track"><span class="d3-hbar-fill d3-chart-fill--gold" style="--d3-chart-width: <?= round(((float) $row['avg_hpp'] / $maxHpp) * 100, 2) ?>%"></span></div>
              <strong class="d3-chart-row-value"><?= esc($fmtRp($row['avg_hpp'])) ?>/PCS</strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="d3-bom-status mt-4">
        <h3 class="jfn-h3">Status Master BOM (Snapshot Sekarang)</h3>
        <?php if ((int) ($bomStatus['total'] ?? 0) === 0): ?>
          <p class="jfn-caption mb-0">Belum ada Master BOM.</p>
        <?php else: ?>
          <?= view('dashboard/partials/donut_chart', [
              'segments' => $bomStatus['segments'] ?? [],
              'total' => (int) ($bomStatus['total'] ?? 0),
              'unit' => 'versi',
              'centerLabel' => 'versi BOM',
              'ariaLabel' => 'Status Master BOM',
          ]) ?>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
