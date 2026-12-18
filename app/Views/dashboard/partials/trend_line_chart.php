<?php
$trend = is_array($trend ?? null) ? $trend : ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$idPrefix = (string) ($idPrefix ?? 'd3-trend');
$rows = $trend['rows'] ?? [];
$width = max(760, 110 + (count($rows) * 48));
$max = max(1.0, (float) ($trend['max'] ?? 0));
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$points = ['target' => [], 'result' => [], 'prev_target' => [], 'prev_result' => []];
$prevLabel = (string) ($trend['previous_label'] ?? 'Periode Sebelumnya');
$delta = static function (mixed $now, mixed $before): string {
    $before = (float) ($before ?? 0);
    if ($before <= 0) return '';
    $pct = (((float) $now - $before) / $before) * 100;
    return ' (' . ($pct >= 0 ? '+' : '') . str_replace('.', ',', number_format($pct, 1, '.', '')) . '% dari ' . 'periode sebelumnya)';
};
foreach ($rows as $i => $row) {
    $x = 82 + ($i * 48);
    $points['target'][] = [$x, 216 - (((float) $row['target_pcs'] / $max) * 192)];
    $points['result'][] = [$x, 216 - (((float) $row['result_pcs'] / $max) * 192)];
    $points['prev_target'][] = [$x, 216 - (((float) ($row['previous_target_pcs'] ?? 0) / $max) * 192)];
    $points['prev_result'][] = [$x, 216 - (((float) ($row['previous_result_pcs'] ?? 0) / $max) * 192)];
}
// Kurva halus Catmull-Rom ke Bezier. Titik kontrol dijepit di antara
// nilai dua titik tetangganya supaya garis tidak mengarang puncak atau
// lembah di luar data asli, dan semua titik data dilewati persis.
$smoothPath = static function (array $list): string {
    $n = count($list);
    if ($n === 0) {
        return '';
    }
    $fmtPt = static fn (array $pt): string => round($pt[0], 1) . ' ' . round($pt[1], 1);
    if ($n === 1) {
        return 'M ' . $fmtPt($list[0]);
    }
    $d = 'M ' . $fmtPt($list[0]);
    for ($i = 0; $i < $n - 1; $i++) {
        $p0 = $list[max(0, $i - 1)];
        $p1 = $list[$i];
        $p2 = $list[$i + 1];
        $p3 = $list[min($n - 1, $i + 2)];
        $lo = min($p1[1], $p2[1]);
        $hi = max($p1[1], $p2[1]);
        $c1 = [$p1[0] + (($p2[0] - $p0[0]) / 6), max($lo, min($hi, $p1[1] + (($p2[1] - $p0[1]) / 6)))];
        $c2 = [$p2[0] - (($p3[0] - $p1[0]) / 6), max($lo, min($hi, $p2[1] - (($p3[1] - $p1[1]) / 6)))];
        $d .= ' C ' . $fmtPt($c1) . ', ' . $fmtPt($c2) . ', ' . $fmtPt($p2);
    }

    return $d;
};
$areaPath = static function (array $list) use ($smoothPath): string {
    if (count($list) < 2) {
        return '';
    }
    $first = $list[0];
    $last = $list[count($list) - 1];

    return $smoothPath($list) . ' L ' . round($last[0], 1) . ' 216 L ' . round($first[0], 1) . ' 216 Z';
};
?>
<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="<?= esc($idPrefix, 'attr') ?>-title">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3" id="<?= esc($idPrefix, 'attr') ?>-title">Tren Target dan Hasil Produksi <?= esc($period['label']) ?></h2>
      <div class="jfn-caption">Garis putus-putus adalah <?= esc($prevLabel) ?>. Klik titik untuk daftar PRO tanggal itu. Target PRO dibuat dan hasil PRO Result <?= ($period['key'] ?? '') === 'year' ? 'per bulan' : 'per hari' ?>, satuan PCS, <?= esc($period['range_label']) ?>.</div>
    </div>
    <div class="d3-chart-legend" aria-label="Legenda tren produksi">
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--blue"></i>Target <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS</span>
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--green"></i>Hasil <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS<?= esc($delta($trend['total_result'] ?? 0, $trend['previous_total_result'] ?? 0)) ?></span>
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--prev"></i>Target <?= esc($prevLabel) ?> <?= esc($fmt($trend['previous_total_target'] ?? 0)) ?> PCS</span>
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--prev-green"></i>Hasil <?= esc($prevLabel) ?> <?= esc($fmt($trend['previous_total_result'] ?? 0)) ?> PCS</span>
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
        <defs>
          <linearGradient id="<?= esc($idPrefix, 'attr') ?>-area-blue" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#175cd3" stop-opacity="0.16"></stop>
            <stop offset="100%" stop-color="#175cd3" stop-opacity="0.01"></stop>
          </linearGradient>
          <linearGradient id="<?= esc($idPrefix, 'attr') ?>-area-green" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#067647" stop-opacity="0.18"></stop>
            <stop offset="100%" stop-color="#067647" stop-opacity="0.01"></stop>
          </linearGradient>
        </defs>
        <path d="<?= esc($areaPath($points['target']), 'attr') ?>" fill="url(#<?= esc($idPrefix, 'attr') ?>-area-blue)" stroke="none"></path>
        <path d="<?= esc($areaPath($points['result']), 'attr') ?>" fill="url(#<?= esc($idPrefix, 'attr') ?>-area-green)" stroke="none"></path>
        <path d="<?= esc($smoothPath($points['prev_target']), 'attr') ?>" class="d3-chart-line d3-chart-line--prev"></path>
        <path d="<?= esc($smoothPath($points['prev_result']), 'attr') ?>" class="d3-chart-line d3-chart-line--prev-green"></path>
        <path d="<?= esc($smoothPath($points['target']), 'attr') ?>" class="d3-chart-line d3-chart-line--blue"></path>
        <path d="<?= esc($smoothPath($points['result']), 'attr') ?>" class="d3-chart-line d3-chart-line--green"></path>
        <?php foreach ($rows as $i => $row): ?>
          <?php [$tx, $ty] = $points['target'][$i]; [$rx, $ry] = $points['result'][$i]; ?>
          <?php $bucketEnd = ($period['key'] ?? '') === 'year' ? date('Y-m-t', (int) strtotime($row['day'])) : $row['day']; $drillUrl = site_url('production/orders?date_from=' . $row['day'] . '&date_to=' . $bucketEnd); ?>
          <a href="<?= esc($drillUrl, 'attr') ?>" aria-label="Lihat PRO dibuat <?= esc($row['day'], 'attr') ?>"><circle cx="<?= round($tx, 1) ?>" cy="<?= round($ty, 1) ?>" r="5" class="d3-chart-point d3-chart-point--blue d3-chart-point--link"><title><?= esc($row['day']) ?> target <?= esc($fmt($row['target_pcs'])) ?> PCS, klik untuk daftar PRO</title></circle></a>
          <a href="<?= esc($drillUrl, 'attr') ?>" aria-label="Lihat PRO dibuat <?= esc($row['day'], 'attr') ?>"><circle cx="<?= round($rx, 1) ?>" cy="<?= round($ry, 1) ?>" r="5" class="d3-chart-point d3-chart-point--green d3-chart-point--link"><title><?= esc($row['day']) ?> hasil <?= esc($fmt($row['result_pcs'])) ?> PCS, klik untuk daftar PRO</title></circle></a>
          <?php if ((float) $row['target_pcs'] > 0): ?><text x="<?= round($tx, 1) ?>" y="<?= round($ty - 9, 1) ?>" text-anchor="middle" class="d3-chart-value d3-chart-value--blue"><?= esc($fmt($row['target_pcs'])) ?></text><?php endif; ?>
          <?php if ((float) $row['result_pcs'] > 0): ?><text x="<?= round($rx, 1) ?>" y="<?= round($ry + 16, 1) ?>" text-anchor="middle" class="d3-chart-value d3-chart-value--green"><?= esc($fmt($row['result_pcs'])) ?></text><?php endif; ?>
          <?php if (count($rows) <= 14 || $i % 2 === 0): ?><text x="<?= round($tx, 1) ?>" y="240" text-anchor="middle" class="d3-chart-axis"><?= esc($row['label']) ?></text><?php endif; ?>
        <?php endforeach; ?>
        <text x="62" y="262" class="d3-chart-axis">PCS</text>
      </svg>
    </figure>
  <?php endif; ?>
</section>
