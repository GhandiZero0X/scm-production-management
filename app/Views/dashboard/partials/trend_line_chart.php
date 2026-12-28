<?php
$trend = is_array($trend ?? null) ? $trend : ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$period = is_array($period ?? null) ? $period : ['key' => 'month', 'label' => lang('Production.dashboard.period_month'), 'range_label' => ''];
$idPrefix = (string) ($idPrefix ?? 'd3-trend');
$rows = is_array($trend['rows'] ?? null) ? $trend['rows'] : [];
$spacing = count($rows) > 14 ? 30 : 40;
// Ruang kanan untuk label nama garis dan nilai terakhir di ujung.
$width = max(700, 190 + (count($rows) * $spacing));
$max = max(1.0, (float) ($trend['max'] ?? 0));
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$points = ['target' => [], 'result' => []];
foreach ($rows as $i => $row) {
    $x = 72 + ($i * $spacing);
    $points['target'][] = [$x, 190 - (((float) $row['target_pcs'] / $max) * 164)];
    $points['result'][] = [$x, 190 - (((float) $row['result_pcs'] / $max) * 164)];
}
// Label nilai hanya untuk nilai tertinggi dan nilai akhir tiap garis,
// supaya tidak bertumpuk. Nilai titik lain ada di tooltip titik dan
// tabel angka di bawah chart. Tick tanggal maksimal sekitar delapan.
$rowCount = count($rows);
$tickStep = max(1, (int) ceil($rowCount / 8));
$tickIndexes = [];
for ($i = 0; $i < $rowCount; $i += $tickStep) {
    $tickIndexes[$i] = true;
}
if ($rowCount > 0) {
    $lastTick = max(array_keys($tickIndexes));
    if ($rowCount - 1 - $lastTick >= max(1, (int) floor($tickStep / 2))) {
        $tickIndexes[$rowCount - 1] = true;
    }
}
// Nama garis dan nilai terakhir ditulis di ujung kanan garis, bukan
// nilai di semua titik. Nilai titik lain ada di tooltip dan tabel.
$endLabels = [];
if ($rowCount > 0) {
    $last = $rowCount - 1;
    $endLabels = [
        'target' => ['x' => $points['target'][$last][0] + 10, 'y' => $points['target'][$last][1] + 4,
            'text' => lang('Production.dashboard.trend_target') . ' ' . $fmt($rows[$last]['target_pcs'])],
        'result' => ['x' => $points['result'][$last][0] + 10, 'y' => $points['result'][$last][1] + 4,
            'text' => lang('Production.dashboard.trend_result') . ' ' . $fmt($rows[$last]['result_pcs'])],
    ];
    if (abs($endLabels['target']['y'] - $endLabels['result']['y']) < 18) {
        $mid = ($endLabels['target']['y'] + $endLabels['result']['y']) / 2;
        $endLabels['target']['y'] = $mid - 9;
        $endLabels['result']['y'] = $mid + 9;
    }
    // Jepit pasangan label sebagai satu blok supaya jarak pisahnya tidak
    // hilang saat kedua nilai terakhir sama-sama di dasar atau puncak.
    $labelTop = min($endLabels['target']['y'], $endLabels['result']['y']);
    $labelBottom = max($endLabels['target']['y'], $endLabels['result']['y']);
    $shift = 0.0;
    if ($labelTop < 14) {
        $shift = 14 - $labelTop;
    } elseif ($labelBottom > 204) {
        $shift = 204 - $labelBottom;
    }
    foreach ($endLabels as $series => $label) {
        $endLabels[$series]['y'] = $label['y'] + $shift;
    }
}

// Garis halus monotone, setara cubicInterpolationMode monotone di
// Chart.js. Kemiringan di puncak dan lembah dibuat datar dan dibatasi
// supaya lengkungan tidak melewati nilai data dan tidak mengarang
// puncak di antara dua titik.
$linePath = static function (array $list): string {
    $count = count($list);
    if ($count === 0) {
        return '';
    }
    $fmtPt = static fn (array $pt): string => round($pt[0], 1) . ' ' . round($pt[1], 1);
    if ($count < 3) {
        $parts = [];
        foreach ($list as $i => $pt) {
            $parts[] = ($i === 0 ? 'M ' : 'L ') . $fmtPt($pt);
        }

        return implode(' ', $parts);
    }

    $slopes = [];
    for ($i = 0; $i < $count - 1; $i++) {
        $dx = $list[$i + 1][0] - $list[$i][0];
        $slopes[] = $dx === 0.0 ? 0.0 : ($list[$i + 1][1] - $list[$i][1]) / $dx;
    }

    $tangents = [$slopes[0]];
    for ($i = 1; $i < $count - 1; $i++) {
        $tangents[] = $slopes[$i - 1] * $slopes[$i] <= 0 ? 0.0 : ($slopes[$i - 1] + $slopes[$i]) / 2;
    }
    $tangents[] = $slopes[$count - 2];

    for ($i = 0; $i < $count - 1; $i++) {
        if ($slopes[$i] === 0.0) {
            $tangents[$i] = 0.0;
            $tangents[$i + 1] = 0.0;
            continue;
        }
        $alpha = $tangents[$i] / $slopes[$i];
        $beta = $tangents[$i + 1] / $slopes[$i];
        $square = ($alpha * $alpha) + ($beta * $beta);
        if ($square > 9) {
            $tau = 3 / sqrt($square);
            $tangents[$i] = $tau * $alpha * $slopes[$i];
            $tangents[$i + 1] = $tau * $beta * $slopes[$i];
        }
    }

    $parts = ['M ' . $fmtPt($list[0])];
    for ($i = 0; $i < $count - 1; $i++) {
        $dx = $list[$i + 1][0] - $list[$i][0];
        $control1 = [$list[$i][0] + ($dx / 3), $list[$i][1] + ($tangents[$i] * $dx / 3)];
        $control2 = [$list[$i + 1][0] - ($dx / 3), $list[$i + 1][1] - ($tangents[$i + 1] * $dx / 3)];
        $parts[] = 'C ' . $fmtPt($control1) . ', ' . $fmtPt($control2) . ', ' . $fmtPt($list[$i + 1]);
    }

    return implode(' ', $parts);
};
?>
<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="<?= esc($idPrefix, 'attr') ?>-title">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3" id="<?= esc($idPrefix, 'attr') ?>-title"><?= esc(lang('Production.dashboard.trend_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Production.dashboard.trend_sub', ['label' => $period['label'], 'range' => $period['range_label'], 'unit' => lang(($period['key'] ?? '') === 'year' ? 'Production.dashboard.trend_per_month' : 'Production.dashboard.trend_per_day')])) ?></div>
    </div>
    <div class="d3-chart-legend" aria-label="<?= esc(lang('Production.dashboard.trend_legend_aria'), 'attr') ?>">
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--target"></i><?= esc(lang('Production.dashboard.trend_target')) ?> <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS</span>
      <span><i class="d3-chart-line-swatch d3-chart-line-swatch--result"></i><?= esc(lang('Production.dashboard.trend_result')) ?> <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS</span>
    </div>
  </div>
  <?php if ($rows === [] || (float) ($trend['max'] ?? 0) <= 0): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.dashboard.trend_empty')) ?></p>
  <?php else: ?>
    <figure class="d3-trend-figure">
      <svg class="d3-trend-svg ux-dyn-min-width" style="--u-min-width:<?= $width ?>px" viewBox="0 0 <?= $width ?> 232" role="img" aria-labelledby="<?= esc($idPrefix, 'attr') ?>-svg-title <?= esc($idPrefix, 'attr') ?>-svg-desc">
        <title id="<?= esc($idPrefix, 'attr') ?>-svg-title"><?= esc(lang('Production.dashboard.trend_svg_title', ['label' => $period['label']])) ?></title>
        <desc id="<?= esc($idPrefix, 'attr') ?>-svg-desc"><?= esc(lang('Production.dashboard.trend_svg_desc', ['target' => $fmt($trend['total_target'] ?? 0), 'result' => $fmt($trend['total_result'] ?? 0)])) ?></desc>
        <?php for ($g = 0; $g <= 4; $g++): $y = 26 + ($g * 41); $value = $max * (1 - ($g / 4)); ?>
          <line x1="56" y1="<?= $y ?>" x2="<?= $width - 20 ?>" y2="<?= $y ?>" class="d3-chart-gridline"></line>
          <text x="48" y="<?= $y + 4 ?>" text-anchor="end" class="d3-chart-axis"><?= esc($fmt($value)) ?></text>
        <?php endfor; ?>
        <path d="<?= esc($linePath($points['target']), 'attr') ?>" class="d3-chart-line d3-chart-line--target"></path>
        <path d="<?= esc($linePath($points['result']), 'attr') ?>" class="d3-chart-line d3-chart-line--result"></path>
        <?php foreach ($rows as $i => $row): ?>
          <?php [$tx, $ty] = $points['target'][$i]; [$rx, $ry] = $points['result'][$i]; ?>
          <?php $bucketEnd = ($period['key'] ?? '') === 'year' ? date('Y-m-t', (int) strtotime($row['day'])) : $row['day']; ?>
          <a href="<?= esc(site_url('production/orders?date_from=' . $row['day'] . '&date_to=' . $bucketEnd), 'attr') ?>" aria-label="<?= esc(lang('Production.dashboard.trend_aria_pro', ['day' => $row['day'], 'qty' => $fmt($row['target_pcs'])]), 'attr') ?>">
            <circle cx="<?= round($tx, 1) ?>" cy="<?= round($ty, 1) ?>" r="4" class="d3-chart-point d3-chart-point--target"><title><?= esc(lang('Production.dashboard.trend_tip_target', ['day' => $row['day'], 'qty' => $fmt($row['target_pcs'])])) ?></title></circle>
          </a>
          <a href="<?= esc(site_url('production/results?date_from=' . $row['day'] . '&date_to=' . $bucketEnd), 'attr') ?>" aria-label="<?= esc(lang('Production.dashboard.trend_aria_res', ['day' => $row['day'], 'qty' => $fmt($row['result_pcs'])]), 'attr') ?>">
            <circle cx="<?= round($rx, 1) ?>" cy="<?= round($ry, 1) ?>" r="4" class="d3-chart-point d3-chart-point--result"><title><?= esc(lang('Production.dashboard.trend_tip_result', ['day' => $row['day'], 'qty' => $fmt($row['result_pcs'])])) ?></title></circle>
          </a>
          <?php if (isset($tickIndexes[$i])): ?><text x="<?= round($tx, 1) ?>" y="212" text-anchor="middle" class="d3-chart-axis"><?= esc($row['label']) ?></text><?php endif; ?>
        <?php endforeach; ?>
        <?php foreach ($endLabels as $series => $label): ?>
          <text x="<?= round($label['x'], 1) ?>" y="<?= round($label['y'], 1) ?>" class="d3-chart-value d3-chart-value--<?= $series ?>"><?= esc($label['text']) ?></text>
        <?php endforeach; ?>
        <text x="56" y="228" class="d3-chart-axis">PCS</text>
      </svg>
    </figure>
    <details class="d3-chart-data">
      <summary><?= esc(lang('Production.dashboard.trend_view_table')) ?></summary>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead><tr><th scope="col"><?= esc(lang('Production.dashboard.trend_col_date')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.dashboard.trend_col_target')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.dashboard.trend_col_result')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr><td><?= esc($row['day']) ?></td><td class="jfn-num"><?= esc($fmt($row['target_pcs'])) ?></td><td class="jfn-num"><?= esc($fmt($row['result_pcs'])) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </details>
  <?php endif; ?>
</section>
