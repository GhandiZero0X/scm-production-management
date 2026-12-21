<?php
$charts = is_array($charts ?? null) ? $charts : [];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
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

<div class="d3-chart-grid d3-chart-grid--7-5">
  <div class="col-12 col-xl-7">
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
            <a class="d3-hbar-row d3-hbar-row--link" href="<?= site_url('production/bom?q=' . rawurlencode((string) $row['item_code'])) ?>" title="Lihat Master BOM <?= esc($row['item_code'], 'attr') ?>">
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
        <div>
          <h2 class="jfn-h3" id="ppic-bom-status-title">Status Master BOM</h2>
          <div class="jfn-caption">Kondisi sekarang, klik status untuk daftar terfilter.</div>
        </div>
      </div>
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
    </section>
  </div>
</div>
