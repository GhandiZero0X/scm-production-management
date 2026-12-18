<?php
$charts = is_array($charts ?? null) ? $charts : [];
$queue = $charts['wo_queue'] ?? ['stages' => [], 'statuses' => [], 'max' => 0, 'total' => 0];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$queueTones = ['L1' => 'blue', 'L2' => 'green', 'L3' => 'amber', 'QC' => 'purple'];
$queueSegments = [];
foreach (($queue['stages'] ?? []) as $stage) {
    $detail = [];
    foreach (($stage['segments'] ?? []) as $segment) {
        if ((int) $segment['value'] > 0) {
            $detail[] = $segment['label'] . ' ' . $segment['value'];
        }
    }
    $queueSegments[] = [
        'label' => $stage['label'],
        'value' => (int) $stage['total'],
        'tone' => $queueTones[$stage['key']] ?? 'gray',
        'url' => 'production/work-orders?wo_type=' . rawurlencode((string) $stage['key']),
        'detail' => implode(', ', $detail),
    ];
}
$obstacles = $charts['obstacles'] ?? [];
$achievements = is_array($achievements ?? null) ? $achievements : [];
$period = $charts['period'] ?? ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$maxObstacle = 1;
foreach ($obstacles as $row) {
    $maxObstacle = max($maxObstacle, (int) ($row['value'] ?? 0));
}
$maxAchievement = 1.0;
foreach ($achievements as $row) {
    $maxAchievement = max($maxAchievement, (float) ($row['total_target'] ?? 0), (float) ($row['total_produced'] ?? 0));
}
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/production']) ?>
<?= view('dashboard/partials/trend_line_chart', ['trend' => $trend, 'period' => $period, 'idPrefix' => 'production-trend']) ?>
<div class="row g-3 mb-3">
  <div class="col-12 col-xl-7">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="production-queue-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3" id="production-queue-title">Komposisi Antrean WO Aktif (Snapshot Sekarang)</h2>
          <div class="jfn-caption">Proporsi WO aktif L1, L2, L3, dan WO-QC. Klik tahap untuk daftar terfilter, rincian status ada di legenda.</div>
        </div>
        <span class="jfn-chip jfn-chip-blue"><?= esc((string) ($queue['total'] ?? 0)) ?> WO aktif</span>
      </div>
      <?php if ((int) ($queue['total'] ?? 0) === 0): ?>
        <p class="jfn-caption mb-0">Tidak ada WO aktif saat ini.</p>
      <?php else: ?>
        <?= view('dashboard/partials/donut_chart', [
            'segments' => $queueSegments,
            'total' => (int) ($queue['total'] ?? 0),
            'unit' => 'WO',
            'centerLabel' => 'WO aktif',
            'ariaLabel' => 'Komposisi antrean WO aktif per tahap',
        ]) ?>
      <?php endif; ?>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <section class="jfn-card h-100 d3-chart-card" aria-labelledby="production-obstacle-title">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3" id="production-obstacle-title">Hambatan dan Kesiapan Produksi (Snapshot Sekarang)</h2>
          <div class="jfn-caption">Klik baris untuk membuka daftar terkait.</div>
        </div>
      </div>
      <div class="d3-hbar-chart">
        <?php foreach ($obstacles as $row): ?>
          <a class="d3-hbar-row d3-hbar-row--link" href="<?= site_url($row['url']) ?>">
            <span class="d3-hbar-label"><strong><?= esc($row['label']) ?></strong></span>
            <span class="d3-hbar-track"><span class="d3-hbar-fill d3-chart-fill--<?= esc($row['tone']) ?>" style="--d3-chart-width: <?= round(((int) $row['value'] / $maxObstacle) * 100, 2) ?>%"></span></span>
            <strong class="d3-chart-row-value"><?= esc((string) $row['value']) ?> <?= esc($row['unit']) ?></strong>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</div>

<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="production-achievement-title">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3" id="production-achievement-title">Target versus Hasil per Produk <?= esc($period['label']) ?></h2>
      <div class="jfn-caption">Target PRO dan hasil PRO Result dalam PCS pada <?= esc($period['range_label']) ?>, beserta persen capaian.</div>
    </div>
    <div class="d3-chart-legend">
      <span><i class="d3-chart-swatch d3-chart-swatch--blue"></i>Target</span>
      <span><i class="d3-chart-swatch d3-chart-swatch--green"></i>Hasil</span>
    </div>
  </div>
  <?php if ($achievements === []): ?>
    <p class="jfn-caption mb-0">Belum ada data target dan hasil produk.</p>
  <?php else: ?>
    <div class="d3-grouped-hbar-chart">
      <?php foreach ($achievements as $row): ?>
        <?php
        $target = (string) ($row['total_target'] ?? '0');
        $produced = (string) ($row['total_produced'] ?? '0');
        $pct = bccomp($target, '0', 4) > 0 ? bcdiv(bcmul($produced, '100', 4), $target, 1) : '0.0';
        ?>
        <div class="d3-grouped-hbar-row">
          <div class="d3-hbar-label"><strong><?= esc($row['item_code'] ?? '') ?></strong><span><?= esc($row['item_name'] ?? '') ?></span></div>
          <div class="d3-grouped-bars">
            <div class="d3-hbar-track"><span class="d3-hbar-fill d3-chart-fill--blue" style="--d3-chart-width: <?= round(((float) $target / $maxAchievement) * 100, 2) ?>%"></span></div>
            <div class="d3-hbar-track"><span class="d3-hbar-fill d3-chart-fill--green" style="--d3-chart-width: <?= round(((float) $produced / $maxAchievement) * 100, 2) ?>%"></span></div>
          </div>
          <div class="d3-chart-row-value"><?= esc($fmt($produced)) ?> / <?= esc($fmt($target)) ?> PCS<br><span><?= esc(str_replace('.', ',', $pct)) ?>%</span></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
