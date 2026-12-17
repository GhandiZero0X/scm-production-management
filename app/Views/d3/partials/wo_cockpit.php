<?php
$cockpitTarget = max(0.0, (float) ($wo['qty_target'] ?? 0));
$cockpitOutput = max(0.0, (float) ($wo['qty_output'] ?? 0));
$cockpitPct = $cockpitTarget > 0 ? max(0.0, min(100.0, $cockpitOutput / $cockpitTarget * 100)) : 0.0;
$cockpitCircumference = 2 * M_PI * 52;
$cockpitOffset = $cockpitCircumference * (1 - $cockpitPct / 100);
$woPotatoStage = ($wo['qc_status'] ?? '') === 'LULUS' && ($wo['status'] ?? '') === 'Completed'
    ? 'done'
    : match ((string) ($wo['wo_type'] ?? '')) {
        'L1' => 'frying', 'L2' => 'seasoning', 'L3' => 'packing', 'QC' => 'qc', default => 'raw',
    };
$woPotatoLabel = match ($woPotatoStage) {
    'frying' => 'Sedang digoreng', 'seasoning' => 'Sedang dibumbui',
    'packing' => 'Sedang dikemas', 'qc' => 'Tahap QC', 'done' => 'Selesai dan lulus QC',
    default => 'Kentang mentah',
};
$woReserveCost = 0.0;
$woReserveRemainingCost = 0.0;
foreach ($rmItems as $reserveItem) {
    $reserveQty = max(0.0, (float) ($reserveItem['qty_reserve'] ?? 0));
    $leftoverQty = max(0.0, (float) ($reserveItem['qty_leftover'] ?? 0));
    $standardCost = max(0.0, (float) ($reserveItem['standard_cost_snapshot'] ?? 0));
    $woReserveCost += $reserveQty * $standardCost;
    $woReserveRemainingCost += min($reserveQty, $leftoverQty) * $standardCost;
}
$woReservePct = $woReserveCost > 0 ? max(0.0, min(100.0, $woReserveRemainingCost / $woReserveCost * 100)) : 0.0;
$woReserveState = $woReserveCost <= 0 || $woReservePct <= 0 ? 'is-empty' : ($woReservePct < 35 ? 'is-low' : 'is-ok');
$startedTimestamp = ! empty($wo['started_at']) ? strtotime((string) $wo['started_at']) : false;
$completedTimestamp = ! empty($wo['completed_at']) ? strtotime((string) $wo['completed_at']) : false;
?>
<button type="button" class="btn-jfn-primary d3-focus-exit" data-focus-exit hidden>Keluar Mode Fokus</button>
<section class="jfn-card d3-wo-cockpit mb-3" data-focus-keep>
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Kokpit Eksekusi WO</h2>
      <span class="jfn-caption"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?> - <?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status'], $isQcWo) ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></span>
      <button type="button" class="btn-jfn-secondary btn-jfn-sm" data-focus-toggle>Mode Fokus Operator</button>
    </div>
  </div>

  <div class="d3-cockpit-grid">
    <div class="d3-output-dial" data-output-dial data-target="<?= esc((string) $cockpitTarget, 'attr') ?>">
      <svg viewBox="0 0 128 128" role="img" aria-label="Output <?= esc($fmtNum($cockpitPct, 1), 'attr') ?> persen dari target">
        <circle class="d3-output-dial__track" cx="64" cy="64" r="52"></circle>
        <circle class="d3-output-dial__value" data-output-dial-value cx="64" cy="64" r="52"
          stroke-dasharray="<?= esc((string) round($cockpitCircumference, 2), 'attr') ?>"
          stroke-dashoffset="<?= esc((string) round($cockpitOffset, 2), 'attr') ?>"></circle>
      </svg>
      <div class="d3-output-dial__center">
        <strong data-output-dial-pct><?= esc($fmtNum($cockpitPct, 1)) ?>%</strong>
        <span data-output-dial-qty><?= esc($fmtNum($cockpitOutput, $woUomDec)) ?> / <?= esc($fmtNum($cockpitTarget, $woUomDec)) ?> <?= esc($woUomLower) ?></span>
      </div>
    </div>

    <div class="d3-cockpit-main">
      <?= view('d3/partials/potato_journey', [
          'potatoStage' => $woPotatoStage,
          'potatoLabel' => $woPotatoLabel,
          'potatoNote' => $wo['output_item_name'] ?? $wo['item_name'] ?? '',
      ]) ?>
      <div class="d3-cockpit-stats">
        <div>
          <span><?= $startedTimestamp !== false ? 'Timer dari Waktu Mulai WO' : 'Timer Sesi Halaman' ?></span>
          <strong data-wo-timer
            data-started-at="<?= $startedTimestamp !== false ? esc((string) $startedTimestamp, 'attr') : '' ?>"
            data-completed-at="<?= $completedTimestamp !== false ? esc((string) $completedTimestamp, 'attr') : '' ?>">00:00:00</strong>
          <small><?= $startedTimestamp !== false ? 'Berdasarkan timestamp mulai asli WO' : 'Bukan durasi produksi, hanya waktu halaman dibuka' ?></small>
        </div>
        <div>
          <span>Status QC</span>
          <strong><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></strong>
          <small><?= count($qcInspections) ?> riwayat inspeksi tercatat</small>
        </div>
        <div>
          <span>Dokumen SPBB</span>
          <strong><?= count($spbbDocs) ?> dokumen</strong>
          <small><?= $spbbDocs !== [] ? esc(implode(', ', array_map(static fn (array $doc): string => (string) ($doc['spbb_number'] ?? 'SPBB'), array_slice($spbbDocs, 0, 3)))) : 'Belum ada dokumen terkait' ?></small>
        </div>
      </div>
      <div class="d3-cockpit-action">
        <?php if ($canInspectNow): ?>
          <a class="btn-jfn-primary" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process' ?></a>
        <?php elseif ($canExecute): ?>
          <a class="btn-jfn-primary" href="#woExecuteForm"><?= ($wo['status'] ?? '') === 'Rework' ? 'Perbaiki dan Selesaikan WO' : 'Kerjakan WO Sekarang' ?></a>
        <?php elseif ($canDoRelease): ?>
          <span class="jfn-chip jfn-chip-amber">Rilis SPBB dari tombol di header</span>
        <?php else: ?>
          <a class="btn-jfn-secondary" href="<?= site_url('production/orders/' . (int) $wo['pro_id']) ?>">Kembali ke Detail PRO</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="d3-cockpit-reserve">
      <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
        <strong>Tangki Cadangan Rework</strong>
        <span class="jfn-chip <?= $woReserveState === 'is-ok' ? 'jfn-chip-green' : ($woReserveState === 'is-low' ? 'jfn-chip-amber' : 'jfn-chip-red') ?>" data-reserve-pct><?= esc($fmtNum($woReservePct, 1)) ?>%</span>
      </div>
      <div class="d3-reserve-tank <?= esc($woReserveState, 'attr') ?>" data-reserve-tank role="progressbar" aria-valuenow="<?= esc((string) round($woReservePct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100">
        <div class="d3-reserve-tank__fill" data-reserve-fill style="--fill: <?= esc((string) round($woReservePct, 2), 'attr') ?>%"></div>
        <span data-reserve-label><?= $woReserveCost > 0 ? esc($fmtRp($woReserveRemainingCost)) . ' dari ' . esc($fmtRp($woReserveCost)) : 'Tidak ada cadangan pada WO ini' ?></span>
      </div>
      <p class="jfn-caption mt-2 mb-0">Live mengikuti sisa layak pakai yang diinput. Tombol SPBB Lanjutan tetap mengikuti gate lama.</p>
      <?php if ($woBatches !== []): ?>
        <div class="d3-batch-chips" aria-label="Batch WH-PROD terkait">
          <?php foreach (array_slice($woBatches, 0, 6) as $batch): ?>
            <span><?= esc($batch['batch_number'] ?? 'Batch') ?> - <?= esc($fmtNum($batch['qty_on_hand'] ?? 0, 2)) ?> <?= esc($batch['unit_code'] ?? '') ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
