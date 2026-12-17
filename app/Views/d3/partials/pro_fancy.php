<?php
$factoryNodes = [];
$factoryNodes[] = [
    'key' => 'SO', 'label' => 'Sales Order',
    'note' => $allocations !== [] ? implode(', ', array_map(static fn (array $a): string => (string) $a['so_number'], $allocations)) : 'Tidak ada alokasi SO',
    'state' => $allocations !== [] ? 'is-done' : 'is-locked', 'url' => null,
];
$hasUnpostedFactorySpbb = false;
foreach (($unpostedSpbbByWo ?? []) as $docs) {
    if ($docs !== []) {
        $hasUnpostedFactorySpbb = true;
        break;
    }
}
$anyFactoryReleased = false;
foreach ($workOrders as $factoryWo) {
    if (in_array($factoryWo['status'] ?? '', ['Released', 'In Progress', 'Rework', 'Completed'], true)) {
        $anyFactoryReleased = true;
        break;
    }
}
$factoryNodes[] = [
    'key' => 'SPBB', 'label' => 'SPBB Gudang',
    'note' => $hasUnpostedFactorySpbb ? 'Menunggu posting Gudang' : ($anyFactoryReleased ? 'Sudah dirilis ke Gudang' : 'Belum dirilis'),
    'state' => $hasUnpostedFactorySpbb ? 'is-active' : ($anyFactoryReleased ? 'is-done' : 'is-locked'), 'url' => null,
];
$potatoStage = 'raw';
$potatoLabel = 'Kentang mentah';
$potatoNote = 'Menunggu rilis produksi';
foreach ($workOrders as $factoryWo) {
    $factoryDone = ($factoryWo['status'] ?? '') === 'Completed' && ($factoryWo['qc_status'] ?? '') === 'LULUS';
    $factoryFail = ($factoryWo['status'] ?? '') === 'Rework' || ($factoryWo['qc_status'] ?? '') === 'TIDAK_LULUS';
    $factoryState = $factoryDone ? 'is-done' : ($factoryFail ? 'is-fail' : (in_array($factoryWo['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : 'is-locked'));
    $factoryNodes[] = [
        'key' => (string) ($factoryWo['wo_type'] ?? ''),
        'label' => (string) (($factoryWo['wo_type'] ?? '') . ' ' . ($factoryWo['level_name'] ?? '')),
        'note' => $woStatusLabel((string) $factoryWo['status'], ($factoryWo['wo_type'] ?? '') === 'QC') . ' - ' . $qcStatusLabel((string) $factoryWo['qc_status'], (string) $factoryWo['status'], ($factoryWo['wo_type'] ?? '') === 'QC'),
        'state' => $factoryState,
        'url' => ! empty($canView) ? site_url('production/work-orders/' . (int) $factoryWo['id']) : null,
    ];
    if (! $factoryDone && $potatoStage === 'raw') {
        $potatoStage = match ((string) ($factoryWo['wo_type'] ?? '')) {
            'L1' => 'frying', 'L2' => 'seasoning', 'L3' => 'packing', 'QC' => 'qc', default => 'raw',
        };
        $potatoLabel = match ($potatoStage) {
            'frying' => 'Sedang digoreng', 'seasoning' => 'Sedang dibumbui',
            'packing' => 'Sedang dikemas', 'qc' => 'Menunggu QC akhir', default => 'Kentang mentah',
        };
        $potatoNote = (string) (($factoryWo['wo_type'] ?? '') . ' - ' . ($factoryWo['level_name'] ?? ''));
    }
}
if (($pro['status'] ?? '') === 'Completed') {
    $potatoStage = 'done';
    $potatoLabel = 'Selesai dan lulus QC';
    $potatoNote = 'PRO Result terkunci';
}
$factoryNodes[] = [
    'key' => 'RESULT', 'label' => 'PRO Result',
    'note' => ($pro['status'] ?? '') === 'Completed' ? 'Selesai dan terkunci' : ($allWosPassed ? 'Siap diinput' : 'Menunggu semua WO'),
    'state' => ($pro['status'] ?? '') === 'Completed' ? 'is-done' : ($allWosPassed ? 'is-active' : 'is-locked'),
    'url' => null,
];

$flowByLevel = ['L1' => 0.0, 'L2' => 0.0, 'L3' => 0.0, 'QC' => 0.0];
$reserveCost = 0.0;
$reserveRemainingCost = 0.0;
$snapshotCost = 0.0;
foreach ($snapshots as $snap) {
    $levelKey = (string) ($snap['wo_type'] ?? '');
    $subtotal = max(0.0, (float) ($snap['subtotal_cost'] ?? 0));
    if (isset($flowByLevel[$levelKey])) {
        $flowByLevel[$levelKey] += $subtotal;
    }
    $snapshotCost += $subtotal;
    $reserveQty = max(0.0, (float) ($snap['qty_reserve'] ?? 0));
    $leftoverQty = max(0.0, (float) ($snap['qty_leftover'] ?? 0));
    $standardCost = max(0.0, (float) ($snap['standard_cost_snapshot'] ?? 0));
    $reserveCost += $reserveQty * $standardCost;
    $reserveRemainingCost += min($reserveQty, $leftoverQty) * $standardCost;
}
$flowMax = max(1.0, $snapshotCost, (float) ($pro['total_hpp'] ?? 0));
$flowRows = [
    ['label' => 'SPBB ke L1 Penggorengan', 'value' => $flowByLevel['L1'], 'class' => 'is-l1'],
    ['label' => 'SPBB ke L2 Pembumbuan', 'value' => $flowByLevel['L2'], 'class' => 'is-l2'],
    ['label' => 'SPBB ke L3 Pengemasan', 'value' => $flowByLevel['L3'], 'class' => 'is-l3'],
    ['label' => 'SPBB ke WO-QC', 'value' => $flowByLevel['QC'], 'class' => 'is-qc'],
    ['label' => 'Cadangan Rework dialokasikan', 'value' => $reserveCost, 'class' => 'is-reserve'],
    ['label' => 'Sisa WH-PROD mengurangi HPP', 'value' => max(0.0, (float) ($pro['total_hpp_leftover_deduction'] ?? 0)), 'class' => 'is-leftover'],
    ['label' => 'Hasil akhir, Total HPP PRO', 'value' => max(0.0, (float) ($pro['total_hpp'] ?? 0)), 'class' => 'is-result'],
];
$waterfall = [
    ['label' => 'Bahan baku', 'value' => (float) ($pro['total_hpp_material'] ?? 0), 'class' => 'is-up'],
    ['label' => 'Utilitas', 'value' => (float) ($pro['total_hpp_overhead'] ?? 0), 'class' => 'is-up'],
    ['label' => 'SPBB lanjutan', 'value' => (float) ($pro['total_hpp_spbb_lanjutan'] ?? 0), 'class' => 'is-up'],
    ['label' => 'Pengurang sisa', 'value' => -1 * abs((float) ($pro['total_hpp_leftover_deduction'] ?? 0)), 'class' => 'is-down'],
];
$waterfallMax = max(1.0, abs((float) ($pro['total_hpp'] ?? 0)));
foreach ($waterfall as $waterRow) {
    $waterfallMax = max($waterfallMax, abs($waterRow['value']));
}
$reservePct = $reserveCost > 0 ? max(0.0, min(100.0, $reserveRemainingCost / $reserveCost * 100)) : 0.0;
$reserveState = $reserveCost <= 0 ? 'is-empty' : ($reservePct <= 0 ? 'is-empty' : ($reservePct < 35 ? 'is-low' : 'is-ok'));
?>
<section class="jfn-card d3-factory-card mb-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Peta Lantai Pabrik</h2>
      <span class="jfn-caption">Status langsung dari SO, SPBB, WO, QC, dan PRO Result.</span>
    </div>
    <span class="jfn-chip jfn-chip-gold">Live status</span>
  </div>
  <div class="d3-factory-layout">
    <div class="d3-factory-map" aria-label="Peta alur produksi">
      <?php foreach ($factoryNodes as $node): ?>
        <?php if (! empty($node['url'])): ?><a class="d3-factory-node <?= esc($node['state'], 'attr') ?>" href="<?= esc($node['url'], 'attr') ?>"><?php else: ?><div class="d3-factory-node <?= esc($node['state'], 'attr') ?>"><?php endif; ?>
          <span class="d3-factory-node__key"><?= esc($node['key']) ?></span>
          <strong><?= esc($node['label']) ?></strong>
          <small><?= esc($node['note']) ?></small>
        <?php if (! empty($node['url'])): ?></a><?php else: ?></div><?php endif; ?>
      <?php endforeach; ?>
      <span class="d3-factory-packet" aria-hidden="true"></span>
    </div>
    <?= view('d3/partials/potato_journey', ['potatoStage' => $potatoStage, 'potatoLabel' => $potatoLabel, 'potatoNote' => $potatoNote]) ?>
    <?= view('d3/partials/package_preview', [
        'packageName' => $pro['item_name'] ?? 'Produk',
        'packageCode' => $pro['item_code'] ?? '',
        'packageWeight' => $pro['net_weight_grams'] ?? null,
        'packageStatus' => ($pro['status'] ?? '') === 'Completed' ? 'Selesai QC' : 'Target ' . $fmtNum($pro['qty_target'] ?? 0) . ' pcs',
        'packageMeta' => 'BOM v' . ($pro['bom_version'] ?? '-') . ' - ' . ($pro['pro_number'] ?? ''),
    ]) ?>
  </div>
</section>

<div class="row g-3 mb-3">
  <div class="col-12 col-xl-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <div><h2 class="jfn-h3">Aliran Bahan dan Biaya</h2><span class="jfn-caption">Lebar aliran memakai subtotal snapshot per tahap, bukan qty campuran satuan.</span></div>
      </div>
      <div class="d3-sankey">
        <?php foreach ($flowRows as $flow): ?>
          <?php $flowPct = max(2.0, min(100.0, $flow['value'] / $flowMax * 100)); ?>
          <div class="d3-sankey__row">
            <span><?= esc($flow['label']) ?></span>
            <span class="d3-sankey__track"><span class="d3-sankey__flow <?= esc($flow['class'], 'attr') ?>" style="--flow: <?= esc((string) round($flowPct, 2), 'attr') ?>%"></span></span>
            <strong><?= esc($fmtRp($flow['value'])) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header"><h2 class="jfn-h3">Tangki Cadangan Rework</h2><span class="jfn-chip <?= $reserveState === 'is-ok' ? 'jfn-chip-green' : ($reserveState === 'is-low' ? 'jfn-chip-amber' : 'jfn-chip-red') ?>"><?= esc($fmtNum($reservePct, 1)) ?>% tersisa</span></div>
      <div class="d3-reserve-tank <?= esc($reserveState, 'attr') ?>" role="progressbar" aria-valuenow="<?= esc((string) round($reservePct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100">
        <div class="d3-reserve-tank__fill" style="--fill: <?= esc((string) round($reservePct, 2), 'attr') ?>%"></div>
        <span><?= $reserveCost > 0 ? esc($fmtRp($reserveRemainingCost)) . ' dari ' . esc($fmtRp($reserveCost)) : 'Tidak ada cadangan pada snapshot' ?></span>
      </div>
      <p class="jfn-caption mt-2 mb-0">Nilai sisa dihitung per item dari sisa layak yang tidak melebihi cadangan awal. Gate SPBB Lanjutan tidak berubah.</p>
    </section>
  </div>
</div>

<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Waterfall HPP</h2><span class="jfn-chip jfn-chip-gold">Total <?= esc($fmtRp($pro['total_hpp'] ?? 0)) ?></span></div>
  <div class="d3-waterfall">
    <?php $runningTotal = 0.0; ?>
    <?php foreach ($waterfall as $waterRow): ?>
      <?php $runningTotal += $waterRow['value']; $barPct = max(2.0, min(100.0, abs($waterRow['value']) / $waterfallMax * 100)); ?>
      <div class="d3-waterfall__step <?= esc($waterRow['class'], 'attr') ?>">
        <span><?= esc($waterRow['label']) ?></span>
        <span class="d3-waterfall__bar" style="--bar: <?= esc((string) round($barPct, 2), 'attr') ?>%"></span>
        <strong><?= $waterRow['value'] < 0 ? '-' : '+' ?><?= esc($fmtRp(abs($waterRow['value']))) ?></strong>
        <small>Berjalan <?= esc($fmtRp($runningTotal)) ?></small>
      </div>
    <?php endforeach; ?>
    <div class="d3-waterfall__step is-total">
      <span>Total HPP PRO</span>
      <span class="d3-waterfall__bar" style="--bar: <?= esc((string) round(max(2.0, min(100.0, abs((float) ($pro['total_hpp'] ?? 0)) / $waterfallMax * 100)), 2), 'attr') ?>%"></span>
      <strong><?= esc($fmtRp($pro['total_hpp'] ?? 0)) ?></strong>
      <small><?= esc($fmtRp($pro['hpp_per_unit'] ?? 0)) ?> per PCS</small>
    </div>
  </div>
</section>

<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <div><h2 class="jfn-h3">Silsilah Produksi</h2><span class="jfn-caption">Node WO bisa diklik. Batch atau lot rinci tampil di detail WO bila saldo WH-PROD tersedia.</span></div>
  </div>
  <ol class="d3-genealogy">
    <?php foreach ($factoryNodes as $node): ?>
      <li class="<?= esc($node['state'], 'attr') ?>">
        <?php if (! empty($node['url'])): ?><a href="<?= esc($node['url'], 'attr') ?>"><?php endif; ?>
          <span><?= esc($node['key']) ?></span><strong><?= esc($node['label']) ?></strong><small><?= esc($node['note']) ?></small>
        <?php if (! empty($node['url'])): ?></a><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
