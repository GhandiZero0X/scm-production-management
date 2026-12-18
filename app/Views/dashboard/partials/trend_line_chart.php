<?php
$trend = is_array($trend ?? null) ? $trend : ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$idPrefix = (string) ($idPrefix ?? 'd3-trend');
$rows = $trend['rows'] ?? [];
$width = max(760, 110 + (count($rows) * 48));
$max = max(1.0, (float) ($trend['max'] ?? 0));
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$points = ['target' => [], 'result' => []];
foreach ($rows as $i => $row) {
    $x = 82 + ($i * 48);
    $points['target'][] = [$x, 216 - (((float) $row['target_pcs'] / $max) * 192)];
    $points['result'][] = [$x, 216 - (((float) $row['result_pcs'] / $max) * 192)];
}
$polyline = static fn (array $list): string => implode(' ', array_map(
    static fn (array $p): string => round($p[0], 1) . ',' . round($p[1], 1),
    $list
));
?>
<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="<?= esc($idPrefix, 'attr') ?>-title">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3" id="<?= esc($idPrefix, 'attr') ?>-title">Tren Target dan Hasil Produksi <?= esc($period['label']) ?></h2>
      <div class="jfn-caption">Target PRO dibuat dan hasil PRO Result <?= ($period['key'] ?? '') === 'year' ? 'per bulan' : 'per hari' ?>, satuan PCS, <?= esc($period['range_label']) ?>.</div>
    </div>
    <div class="d3-chart-legend" aria-label="Legenda tren produksi">
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--blue"></i>Target <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS</span>
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--green"></i>Hasil <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS</span>
    </div>
  </div>
  <?php if ($rows === [] || (float) ($trend['max'] ?? 0) <= 0): ?>
    <p class="jfn-caption mb-0">Belum ada target atau hasil produksi pada periode ini.</p>
  <?php else: ?>
    <figure class="d3-trend-figure" aria-label="Diagram garis target dan hasil produksi <?= esc($period['label'], 'attr') ?> dalam PCS">
      <svg class="d3-trend-svg" viewBox="0 0 <?= $width ?> 270" role="img" aria-labelledby="<?= esc($idPrefix, 'attr') ?>-svg-title <?= esc($idPrefix, 'attr') ?>-svg-desc">
        <title id="<?= esc($idPrefix, 'attr') ?>-svg-title">Tren target dan hasil produksi <?= esc($period['label']) ?></title>
        <desc id="<?= esc($idPrefix, 'attr') ?>-svg-desc">Diagram garis dua seri. Total target <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS dan total hasil <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS.</desc>
        <?php for ($g = 0; $g <= 4; $g++): $y = 24 + ($g * 48); $value = $max * (1 - ($g / 4)); ?>
          <line x1="62" y1="<?= $y ?>" x2="<?= $width - 24 ?>" y2="<?= $y ?>" class="d3-chart-gridline"></line>
          <text x="54" y="<?= $y + 4 ?>" text-anchor="end" class="d3-chart-axis"><?= esc($fmt($value)) ?></text>
        <?php endfor; ?>
        <polyline points="<?= esc($polyline($points['target']), 'attr') ?>" class="d3-chart-line d3-chart-line--blue"></polyline>
        <polyline points="<?= esc($polyline($points['result']), 'attr') ?>" class="d3-chart-line d3-chart-line--green"></polyline>
        <?php foreach ($rows as $i => $row): ?>
          <?php [$tx, $ty] = $points['target'][$i]; [$rx, $ry] = $points['result'][$i]; ?>
          <circle cx="<?= round($tx, 1) ?>" cy="<?= round($ty, 1) ?>" r="4" class="d3-chart-point d3-chart-point--blue"><title><?= esc($row['day']) ?> target <?= esc($fmt($row['target_pcs'])) ?> PCS</title></circle>
          <circle cx="<?= round($rx, 1) ?>" cy="<?= round($ry, 1) ?>" r="4" class="d3-chart-point d3-chart-point--green"><title><?= esc($row['day']) ?> hasil <?= esc($fmt($row['result_pcs'])) ?> PCS</title></circle>
          <?php if ((float) $row['target_pcs'] > 0): ?><text x="<?= round($tx, 1) ?>" y="<?= round($ty - 9, 1) ?>" text-anchor="middle" class="d3-chart-value d3-chart-value--blue"><?= esc($fmt($row['target_pcs'])) ?></text><?php endif; ?>
          <?php if ((float) $row['result_pcs'] > 0): ?><text x="<?= round($rx, 1) ?>" y="<?= round($ry + 16, 1) ?>" text-anchor="middle" class="d3-chart-value d3-chart-value--green"><?= esc($fmt($row['result_pcs'])) ?></text><?php endif; ?>
          <?php if (count($rows) <= 14 || $i % 2 === 0): ?><text x="<?= round($tx, 1) ?>" y="240" text-anchor="middle" class="d3-chart-axis"><?= esc($row['label']) ?></text><?php endif; ?>
        <?php endforeach; ?>
        <text x="62" y="262" class="d3-chart-axis">PCS</text>
      </svg>
    </figure>
  <?php endif; ?>
</section>
