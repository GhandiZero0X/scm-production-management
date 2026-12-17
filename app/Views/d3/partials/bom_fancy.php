<?php
$treemapRows = array_values(array_filter($detail['requirements'] ?? [], static fn (array $row): bool => (float) ($row['subtotal'] ?? 0) > 0));
usort($treemapRows, static fn (array $a, array $b): int => (float) $b['subtotal'] <=> (float) $a['subtotal']);
$treemapTotal = array_sum(array_map(static fn (array $row): float => max(0.0, (float) ($row['subtotal'] ?? 0)), $treemapRows));
$treemapTones = ['is-gold', 'is-green', 'is-blue', 'is-orange', 'is-slate', 'is-red'];

$currentBomItems = [];
foreach (($detail['levels'] ?? []) as $level) {
    foreach (($level['items'] ?? []) as $item) {
        $key = (int) $level['level_no'] . ':' . (int) $item['item_id'];
        $currentBomItems[$key] = $item + ['level_no' => (int) $level['level_no'], 'level_name' => $level['level_name'] ?? ''];
    }
}
$previousBomItems = [];
if (! empty($previousDetail)) {
    foreach (($previousDetail['levels'] ?? []) as $level) {
        foreach (($level['items'] ?? []) as $item) {
            $key = (int) $level['level_no'] . ':' . (int) $item['item_id'];
            $previousBomItems[$key] = $item + ['level_no' => (int) $level['level_no'], 'level_name' => $level['level_name'] ?? ''];
        }
    }
}
$diffRows = [];
if (! empty($previousDetail)) {
    foreach (array_unique(array_merge(array_keys($currentBomItems), array_keys($previousBomItems))) as $key) {
        $current = $currentBomItems[$key] ?? null;
        $previous = $previousBomItems[$key] ?? null;
        $currentQty = $current === null ? 0.0 : (float) $current['qty_per_unit'];
        $previousQty = $previous === null ? 0.0 : (float) $previous['qty_per_unit'];
        $currentReserve = $current === null ? 0.0 : (float) ($current['reserve_pct'] ?? 0);
        $previousReserve = $previous === null ? 0.0 : (float) ($previous['reserve_pct'] ?? 0);
        $currentCost = $current === null || $current['active_standard_cost'] === null ? null : (float) $current['active_standard_cost'];
        $previousCost = $previous === null || $previous['active_standard_cost'] === null ? null : (float) $previous['active_standard_cost'];
        if ($current !== null && $previous !== null
            && abs($currentQty - $previousQty) < 0.00005
            && abs($currentReserve - $previousReserve) < 0.005
            && $currentCost === $previousCost) {
            continue;
        }
        $base = $current ?? $previous;
        $diffRows[] = [
            'level' => 'L' . $base['level_no'] . ' ' . $base['level_name'],
            'item' => ($base['item_code'] ?? '') . ' - ' . ($base['item_name'] ?? ''),
            'unit' => $base['unit_code'] ?? '',
            'state' => $previous === null ? 'Ditambah' : ($current === null ? 'Dihapus' : ($currentQty > $previousQty ? 'Naik' : ($currentQty < $previousQty ? 'Turun' : 'Berubah'))),
            'previous_qty' => $previousQty, 'current_qty' => $currentQty,
            'previous_reserve' => $previousReserve, 'current_reserve' => $currentReserve,
            'previous_cost' => $previousCost, 'current_cost' => $currentCost,
        ];
    }
}
?>
<div class="d3-bom-visual-grid">
    <section class="jfn-card d3-bom-visual-card d3-bom-treemap-card">
      <div class="jfn-card-header">
        <div><h2 class="jfn-h3">Treemap Biaya Komponen</h2><span class="jfn-caption">Luas blok mengikuti subtotal simulasi <?= esc(number_format((float) $detail['qty'], 0, ',', '.')) ?> PCS.</span></div>
        <span class="jfn-chip jfn-chip-gold">Total Rp <?= esc(number_format($treemapTotal, 2, ',', '.')) ?></span>
      </div>
      <?php if ($treemapRows === []): ?>
        <p class="jfn-caption mb-0">Belum ada subtotal komponen dari harga standar aktif.</p>
      <?php else: ?>
        <div class="d3-treemap">
          <?php foreach ($treemapRows as $index => $row): ?>
            <?php $share = $treemapTotal > 0 ? (float) $row['subtotal'] / $treemapTotal * 100 : 0; $span = max(3, min(6, (int) round($share / 100 * 12))); ?>
            <div class="d3-treemap__cell <?= esc($treemapTones[$index % count($treemapTones)], 'attr') ?>" style="--span: <?= esc((string) $span, 'attr') ?>" title="<?= esc($row['item_code'] . ' - ' . $row['item_name'], 'attr') ?>">
              <strong><?= esc($row['item_code']) ?></strong>
              <span><?= esc($row['item_name']) ?></span>
              <small>Rp <?= esc(number_format((float) $row['subtotal'], 2, ',', '.')) ?> - <?= esc(rtrim(rtrim(number_format($share, 1, ',', '.'), '0'), ',')) ?>%</small>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <section class="jfn-card d3-bom-visual-card d3-bom-package-card">
      <div class="jfn-card-header"><h2 class="jfn-h3">Preview Kemasan</h2><span class="jfn-chip jfn-chip-blue">BOM v<?= esc((string) $detail['version']) ?></span></div>
      <?= view('d3/partials/package_preview', [
          'packageName' => $detail['item_name'] ?? 'Produk',
          'packageCode' => $detail['item_code'] ?? '',
          'packageWeight' => $detail['net_weight_grams'] ?? null,
          'packageStatus' => $detail['is_active'] ? 'BOM Aktif' : (! empty($detail['awaiting_qc']) ? 'Menunggu QC' : 'BOM Nonaktif'),
          'packageMeta' => 'Plafon HPP Rp ' . number_format((float) $detail['estimated_hpp_per_unit'], 2, ',', '.') . ' per PCS',
      ]) ?>
    </section>
</div>

<section class="jfn-card d3-bom-compare-card mb-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Perbandingan Versi BOM</h2>
      <span class="jfn-caption">Geser slider untuk membandingkan ringkasan versi ini dengan versi sebelumnya dari produk yang sama.</span>
    </div>
    <?php if (! empty($previousDetail)): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom/' . (int) $previousDetail['id']) ?>">Buka Versi <?= esc((string) $previousDetail['version']) ?></a><?php endif; ?>
  </div>
  <?php if (empty($previousDetail)): ?>
    <div class="d3-bom-diff-empty">
      <strong>Baru satu versi BOM untuk produk ini.</strong>
      <span>Belum ada versi sebelumnya yang bisa dibandingkan, jadi tidak ada diff yang dibuat-buat.</span>
    </div>
  <?php else: ?>
    <div class="d3-bom-compare" data-bom-compare style="--compare: 50%">
      <div class="d3-bom-compare__panel is-previous">
        <span>Versi <?= esc((string) $previousDetail['version']) ?></span>
        <strong>Rp <?= esc(number_format((float) $previousDetail['estimated_hpp_per_unit'], 2, ',', '.')) ?> / PCS</strong>
        <small><?= count($previousDetail['requirements'] ?? []) ?> komponen - <?= $previousDetail['is_active'] ? 'Aktif' : (! empty($previousDetail['awaiting_qc']) ? 'Menunggu QC' : 'Nonaktif') ?></small>
      </div>
      <div class="d3-bom-compare__panel is-current">
        <span>Versi <?= esc((string) $detail['version']) ?></span>
        <strong>Rp <?= esc(number_format((float) $detail['estimated_hpp_per_unit'], 2, ',', '.')) ?> / PCS</strong>
        <small><?= count($detail['requirements'] ?? []) ?> komponen - <?= $detail['is_active'] ? 'Aktif' : (! empty($detail['awaiting_qc']) ? 'Menunggu QC' : 'Nonaktif') ?></small>
      </div>
      <span class="d3-bom-compare__handle" aria-hidden="true"></span>
    </div>
    <label class="form-label jfn-label mt-3" for="bomCompareRange">Geser perbandingan versi</label>
    <input class="form-range" id="bomCompareRange" type="range" min="0" max="100" value="50" data-bom-compare-range>
    <?php if ($diffRows === []): ?>
      <p class="jfn-caption mt-2 mb-0">Tidak ada perubahan takaran, cadangan, atau harga standar aktif antara dua versi ini.</p>
    <?php else: ?>
      <div class="jfn-table-wrap ppic-table-wrap d3-bom-diff-wrap mt-3">
        <table class="jfn-table ppic-table d3-bom-diff-table">
          <thead><tr><th>Tahap</th><th>Item</th><th>Perubahan</th><th class="jfn-num">Takaran Lama</th><th class="jfn-num">Takaran Baru</th><th class="jfn-num">Cadangan Lama</th><th class="jfn-num">Cadangan Baru</th><th class="jfn-num">Harga Lama</th><th class="jfn-num">Harga Baru</th></tr></thead>
          <tbody>
          <?php foreach ($diffRows as $diff): ?>
            <tr data-status-rail="<?= $diff['state'] === 'Dihapus' ? 'fail' : ($diff['state'] === 'Ditambah' ? 'done' : 'waiting') ?>">
              <td><?= esc($diff['level']) ?></td>
              <td><?= esc($diff['item']) ?></td>
              <td><span class="jfn-chip <?= $diff['state'] === 'Dihapus' ? 'jfn-chip-red' : ($diff['state'] === 'Ditambah' ? 'jfn-chip-green' : 'jfn-chip-amber') ?>"><?= esc($diff['state']) ?></span></td>
              <td class="jfn-num"><?= esc($fmtQty($diff['previous_qty'])) ?> <?= esc($diff['unit']) ?></td>
              <td class="jfn-num"><?= esc($fmtQty($diff['current_qty'])) ?> <?= esc($diff['unit']) ?></td>
              <td class="jfn-num"><?= esc($fmtQty($diff['previous_reserve'])) ?>%</td>
              <td class="jfn-num"><?= esc($fmtQty($diff['current_reserve'])) ?>%</td>
              <td class="jfn-num"><?= $diff['previous_cost'] === null ? '-' : 'Rp ' . esc(number_format($diff['previous_cost'], 2, ',', '.')) ?></td>
              <td class="jfn-num"><?= $diff['current_cost'] === null ? '-' : 'Rp ' . esc(number_format($diff['current_cost'], 2, ',', '.')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
