<?php
$charts = is_array($charts ?? null) ? $charts : [];
$trend = $charts['production_trend'] ?? ['rows' => [], 'max' => '0', 'total_target' => '0', 'total_result' => '0'];
$bottleneck = $charts['wo_bottleneck'] ?? ['stages' => [], 'statuses' => [], 'max' => 0, 'total' => 0];
$hppRows = $charts['hpp_by_product'] ?? [];
$bomStatus = $charts['bom_status'] ?? ['segments' => [], 'total' => 0];
$period = $charts['period'] ?? ['key' => 'month', 'label' => 'Bulan Ini', 'range_label' => ''];
$trendRows = $trend['rows'] ?? [];
$trendWidth = max(760, 90 + (count($trendRows) * 48));
$fmt = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.');
$maxTrend = max(1.0, (float) ($trend['max'] ?? 0));
$maxHpp = 1.0;
foreach ($hppRows as $row) {
    $maxHpp = max($maxHpp, (float) ($row['avg_hpp'] ?? 0));
}
?>
<?= view('dashboard/partials/period_selector', ['period' => $period, 'basePath' => 'dashboard/ppic']) ?>
<section class="jfn-card mb-3 d3-chart-card" aria-labelledby="ppic-trend-title">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3" id="ppic-trend-title">Tren Target dan Hasil Produksi <?= esc($period['label']) ?></h2>
      <div class="jfn-caption">Target PRO dibuat dan hasil PRO Result <?= ($period['key'] ?? '') === 'year' ? 'per bulan' : 'per hari' ?>, satuan PCS, <?= esc($period['range_label']) ?>.</div>
    </div>
    <div class="d3-chart-legend" aria-label="Legenda tren produksi">
      <span><i class="d3-chart-swatch d3-chart-swatch--blue"></i>Target <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS</span>
      <span><i class="d3-chart-swatch d3-chart-swatch--green"></i>Hasil <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS</span>
    </div>
  </div>
  <?php if (($trend['rows'] ?? []) === [] || (float) ($trend['max'] ?? 0) <= 0): ?>
    <p class="jfn-caption mb-0">Belum ada target atau hasil produksi pada periode ini.</p>
  <?php else: ?>
    <figure class="d3-trend-figure" aria-label="Diagram batang target dan hasil produksi <?= esc($period['label'], 'attr') ?> dalam PCS">
      <svg class="d3-trend-svg" viewBox="0 0 <?= $trendWidth ?> 270" role="img" aria-labelledby="ppic-trend-svg-title ppic-trend-svg-desc">
        <title id="ppic-trend-svg-title">Tren target dan hasil produksi <?= esc($period['label']) ?></title>
        <desc id="ppic-trend-svg-desc">Total target <?= esc($fmt($trend['total_target'] ?? 0)) ?> PCS dan total hasil <?= esc($fmt($trend['total_result'] ?? 0)) ?> PCS.</desc>
        <?php for ($g = 0; $g <= 4; $g++): $y = 24 + ($g * 48); $value = $maxTrend * (1 - ($g / 4)); ?>
          <line x1="58" y1="<?= $y ?>" x2="<?= $trendWidth - 16 ?>" y2="<?= $y ?>" class="d3-chart-gridline"></line>
          <text x="50" y="<?= $y + 4 ?>" text-anchor="end" class="d3-chart-axis"><?= esc($fmt($value)) ?></text>
        <?php endfor; ?>
        <?php foreach (($trend['rows'] ?? []) as $i => $row): ?>
          <?php
          $x = 66 + ($i * 48);
          $targetH = ((float) $row['target_pcs'] / $maxTrend) * 192;
          $resultH = ((float) $row['result_pcs'] / $maxTrend) * 192;
          ?>
          <rect x="<?= $x ?>" y="<?= 216 - $targetH ?>" width="16" height="<?= max(0, $targetH) ?>" rx="3" class="d3-chart-bar d3-chart-bar--blue"><title><?= esc($row['day']) ?> target <?= esc($fmt($row['target_pcs'])) ?> PCS</title></rect>
          <rect x="<?= $x + 18 ?>" y="<?= 216 - $resultH ?>" width="16" height="<?= max(0, $resultH) ?>" rx="3" class="d3-chart-bar d3-chart-bar--green"><title><?= esc($row['day']) ?> hasil <?= esc($fmt($row['result_pcs'])) ?> PCS</title></rect>
          <?php if ((float) $row['target_pcs'] > 0): ?><text x="<?= $x + 8 ?>" y="<?= 210 - $targetH ?>" text-anchor="middle" class="d3-chart-value"><?= esc($fmt($row['target_pcs'])) ?></text><?php endif; ?>
          <?php if ((float) $row['result_pcs'] > 0): ?><text x="<?= $x + 26 ?>" y="<?= 210 - $resultH - (abs($targetH - $resultH) < 18 && (float) $row['target_pcs'] > 0 ? 12 : 0) ?>" text-anchor="middle" class="d3-chart-value"><?= esc($fmt($row['result_pcs'])) ?></text><?php endif; ?>
          <?php if (count($trendRows) <= 14 || $i % 2 === 0): ?><text x="<?= $x + 17 ?>" y="240" text-anchor="middle" class="d3-chart-axis"><?= esc($row['label']) ?></text><?php endif; ?>
        <?php endforeach; ?>
        <text x="58" y="262" class="d3-chart-axis">PCS</text>
      </svg>
    </figure>
  <?php endif; ?>
</section>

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
          <div class="d3-stacked-track d3-stacked-track--wide" role="img" aria-label="Status Master BOM total <?= esc((string) $bomStatus['total'], 'attr') ?> versi">
            <?php foreach (($bomStatus['segments'] ?? []) as $segment): if ((int) $segment['value'] === 0) { continue; } ?>
              <span class="d3-stacked-segment d3-chart-fill--<?= esc($segment['tone']) ?>" style="--d3-chart-width: <?= round(((int) $segment['value'] / max(1, (int) $bomStatus['total'])) * 100, 2) ?>%" title="<?= esc($segment['label'] . ' ' . $segment['value'] . ' versi', 'attr') ?>"></span>
            <?php endforeach; ?>
          </div>
          <div class="d3-chart-legend mt-2">
            <?php foreach (($bomStatus['segments'] ?? []) as $segment): ?>
              <a href="<?= site_url($segment['url']) ?>"><i class="d3-chart-swatch d3-chart-swatch--<?= esc($segment['tone']) ?>"></i><?= esc($segment['label']) ?> <?= esc((string) $segment['value']) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
