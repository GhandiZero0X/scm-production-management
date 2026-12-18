<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$wo            = $detail['wo'];
$siblings      = $detail['siblings'] ?? [];
$rmItems       = $detail['rm_items'] ?? [];
$jasaItems     = $detail['jasa_items'] ?? [];
$spbbDocs      = $detail['spbb_documents'] ?? [];
$whProdBatches = $detail['wh_prod_batches'] ?? [];
$qcInspections = $detail['qc_inspections'] ?? [];
$qcReqs        = $detail['qc_requirements'] ?? [];
$canRelease    = ! empty($detail['can_release']);
$canExecuteSequence = array_key_exists('can_execute_sequence', $detail) ? ! empty($detail['can_execute_sequence']) : true;
$hasUnpostedSpbbAwal = ! empty($detail['has_unposted_spbb_awal']);
$isQcWo        = ($wo['wo_type'] ?? '') === 'QC';
$canProductionManage = ! empty($canManage);
$canQcInspect  = ! empty($canQcInspect);
// Production hanya merilis WO-QC dan memantau kebutuhan/statusnya.
// Form output/operator/penyelesaian hanya untuk WO produksi L1-L3.
$canExecute    = $canProductionManage && ! $isQcWo && in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true) && $canExecuteSequence && (! $hasUnpostedSpbbAwal || $wo['status'] === 'Rework');
$canDoRelease  = $canProductionManage && in_array($wo['status'], ['Draft', 'Pending Material'], true);
$canInspectNow = $canQcInspect && ($wo['qc_status'] ?? '') !== 'LULUS' && (
    ($isQcWo && in_array($wo['status'], ['Released', 'In Progress', 'Rework', 'Completed'], true))
    || (! $isQcWo && $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING')
);
$woStatusLabel = static fn (string $status, bool $isQc = false): string => match ($status) {
    'Draft'            => 'Belum Dirilis',
    'Pending Material' => 'Menunggu Bahan Gudang',
    'Released'         => $isQc ? 'Siap Diinspeksi QC' : 'Siap Dikerjakan',
    'In Progress'      => $isQc ? 'Sedang Diinspeksi QC' : 'Sedang Dikerjakan',
    'Rework'           => $isQc ? 'Inspeksi Ulang QC' : 'Perbaikan (Rework)',
    'Completed'        => 'Selesai',
    default            => $status,
};
$qcStatusLabel = static function (string $status, string $woStatus = '', bool $isQc = false): string {
    if ($status === 'PENDING') {
        $readyForQc = $isQc
            ? in_array($woStatus, ['Released', 'In Progress', 'Rework', 'Completed'], true)
            : $woStatus === 'Completed';
        return $readyForQc ? 'Menunggu QC' : 'Belum Diinspeksi';
    }
    return match ($status) {
        'LULUS'       => 'Lulus QC',
        'TIDAK_LULUS' => 'Tidak Lulus QC',
        default       => $status,
    };
};
$qcChipClass = static function (string $status, string $woStatus = '', bool $isQc = false): string {
    if ($status === 'LULUS') {
        return 'jfn-chip-green';
    }
    if ($status === 'TIDAK_LULUS') {
        return 'jfn-chip-red';
    }
    $readyForQc = $isQc
        ? in_array($woStatus, ['Released', 'In Progress', 'Rework', 'Completed'], true)
        : $woStatus === 'Completed';
    return $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray';
};
$old           = is_array($old ?? null) ? $old : [];
$oldJasa       = is_array($old['jasa'] ?? null) ? $old['jasa'] : [];
$oldRm         = is_array($old['rm'] ?? null) ? $old['rm'] : [];
$woItemIds     = [];
$woItemCodes   = [];
foreach (array_merge($rmItems, $jasaItems, $qcReqs) as $woItem) {
    if (! empty($woItem['item_id'])) $woItemIds[] = (int) $woItem['item_id'];
    if (! empty($woItem['item_code'])) $woItemCodes[] = (string) $woItem['item_code'];
}
$woBatches = array_values(array_filter($whProdBatches, static function (array $batch) use ($woItemIds, $woItemCodes): bool {
    return (! empty($batch['item_id']) && in_array((int) $batch['item_id'], $woItemIds, true))
        || (! empty($batch['item_code']) && in_array((string) $batch['item_code'], $woItemCodes, true));
}));

$fmtNum = static function (mixed $v, int $dec = 0): string {
    $formatted = number_format((float) ($v ?? 0), $dec, ',', '.');
    return $dec > 0 ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
};
$fmtInput = static function (mixed $v): string {
    if ($v === null || $v === '') {
        return '';
    }
    $s = trim((string) $v);
    if (! is_numeric($s)) {
        return $s;
    }
    return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
};
$woUom      = strtoupper(trim((string) ($wo['output_uom'] ?? 'PCS')));
$woUomLower = strtolower($woUom);
$woUomDec   = $woUom === 'KG' ? 2 : 0;
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <?php if (($wo['qc_status'] ?? '') === 'LULUS'): ?><span class="d3-qc-stamp">LULUS QC<span class="d3-chip-burst" aria-hidden="true"><?php for ($chipIndex = 0; $chipIndex < 10; $chipIndex++): ?><i style="--chip: <?= $chipIndex ?>"></i><?php endfor; ?></span></span><?php elseif (($wo['qc_status'] ?? '') === 'TIDAK_LULUS' || ($wo['status'] ?? '') === 'Rework'): ?><span class="d3-qc-stamp d3-qc-stamp--fail">REWORK</span><?php endif; ?>
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/work-orders') ?>">Kembali ke Daftar Work Order</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($wo['wo_number']) ?></h1>
      <span class="jfn-chip jfn-chip-blue"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></span>
      <span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></span>
      <span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status'], $isQcWo) ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></span>
      <?php if ($isQcWo): ?><span class="jfn-chip jfn-chip-blue">Diisi QC Inspector</span><?php endif; ?>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      PRO: <?php if ($canView ?? false): ?><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a><?php else: ?><?= esc($wo['pro_number']) ?><?php endif; ?> |
      Produk: <strong><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></strong> |
      Target: <strong><?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?> <?= esc($woUomLower) ?></strong><?php if (! empty($wo['output_item_name']) && $woUom === 'KG'): ?> <span class="text-muted">(<?= esc($wo['output_item_name']) ?>)</span><?php endif; ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if ($canDoRelease): ?>
      <form method="post" action="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '/release-all') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Rilis Semua SPBB (L1-L3 &amp; WO-QC)?" data-confirm-msg="Sistem akan mengecek ketersediaan stok bahan baku di gudang dan menerbitkan SPBB L1-L3 serta WO-QC sekaligus ke Gudang (D2)." data-confirm-ok="Ya, Rilis Semua" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <button type="submit" class="btn-jfn-primary">
          Rilis Semua SPBB (L1-L4)
        </button>
      </form>
    <?php endif; ?>
    <?php if ($canInspectNow): ?>
      <a class="btn-jfn-primary" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process' ?></a>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($errors)): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

<!-- Stepper 4 Tahap WO -->
<?php
$siblingByType = [];
foreach ($siblings as $s) {
    $siblingByType[(string) ($s['wo_type'] ?? '')] = $s;
}
?>
<div class="wo-stepper mb-3">
  <?php foreach ($siblings as $sib): ?>
    <?php
    $sibType = (string) ($sib['wo_type'] ?? '');
    $prevType = match ($sibType) {
        'L2' => 'L1',
        'L3' => 'L2',
        default => null,
    };
    $prevSib = $prevType !== null ? ($siblingByType[$prevType] ?? null) : null;
    $isLocked = $prevSib !== null
        && ! (($prevSib['status'] ?? '') === 'Completed' && ($prevSib['qc_status'] ?? '') === 'LULUS');
    $isCurrent = (int) $sib['id'] === (int) $wo['id'];
    $sibDone = ($sib['status'] ?? '') === 'Completed' && ($sib['qc_status'] ?? '') === 'LULUS';
    $sibFail = ($sib['status'] ?? '') === 'Rework' || ($sib['qc_status'] ?? '') === 'TIDAK_LULUS';
    $sibState = $sibDone ? 'is-done border-success' : ($sibFail ? 'is-fail border-danger' : (in_array($sib['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : ''));
    $sibFry = $sibType === 'L1' && in_array($sib['status'] ?? '', ['Released', 'In Progress', 'Rework'], true) ? 'is-frying' : '';
    ?>
    <?php if (! $isLocked && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . $sib['id']) ?>" class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $sibState ?> <?= $sibFry ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $isLocked ? 'is-locked' : $sibState ?> <?= $sibFry ?>" <?= $isLocked ? 'title="Menunggu ' . esc($prevType, 'attr') . ' selesai dan lulus QC"' : '' ?>>
    <?php endif; ?>
      <div class="fw-bold small"><?= esc($sib['wo_type'] . ' - ' . $sib['level_name']) ?></div>
      <div class="jfn-caption"><?= $isLocked ? 'Terkunci &bull; Menunggu ' . esc($prevType) : esc($woStatusLabel((string) $sib['status'], $sibType === 'QC')) . ' | ' . esc($qcStatusLabel((string) $sib['qc_status'], (string) $sib['status'], $sibType === 'QC')) ?></div>
    <?php if (! $isLocked && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
  <?php endforeach; ?>
</div>

<?= view('d3/partials/wo_cockpit', [
    'wo' => $wo,
    'rmItems' => $rmItems,
    'spbbDocs' => $spbbDocs,
    'woBatches' => $woBatches,
    'qcInspections' => $qcInspections,
    'isQcWo' => $isQcWo,
    'canExecute' => $canExecute,
    'canDoRelease' => $canDoRelease,
    'canInspectNow' => $canInspectNow,
    'fmtNum' => $fmtNum,
    'fmtRp' => $fmtRp,
    'woUomDec' => $woUomDec,
    'woUomLower' => $woUomLower,
    'woStatusLabel' => $woStatusLabel,
    'qcStatusLabel' => $qcStatusLabel,
    'qcChipClass' => $qcChipClass,
]) ?>

<?php if ($wo['status'] === 'Rework' && $isQcWo): ?>
  <div class="jfn-alert jfn-alert-danger d3-rework-alert mb-3">
    <span><strong>WO-QC Tidak Lulus:</strong> Hasil dan inspeksi ulang WO-QC diisi QC Inspector. Production dan PPIC hanya memantau kebutuhan, status, dan riwayat hasil QC pada halaman ini.</span>
  </div>
<?php elseif ($wo['status'] === 'Rework'): ?>
  <div class="jfn-alert jfn-alert-danger d3-rework-alert mb-3">
    <span><strong>Status Rework (QC Tidak Lulus):</strong> Production memperbaiki memakai bahan cadangan dari SPBB Awal di Gudang Produksi tanpa SPBB baru (kecuali cadangan habis). Setelah perbaikan selesai, klik <em>Selesaikan WO (Kirim ke QC)</em> agar QC Inspector melakukan inspeksi ulang dan menentukan lulus atau tidak lulus.</span>
  </div>
<?php elseif ($canDoRelease && ! $canRelease): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Menunggu tahap sebelumnya lulus QC:</strong> WO ini baru dapat dirilis Production setelah WO tahap sebelumnya selesai dikerjakan dan dinyatakan <strong>Lulus QC</strong> oleh QC Inspector.</span>
  </div>
<?php elseif ($canDoRelease && ($wo['wo_type'] ?? '') === 'L1'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>WO L1 bisa langsung dirilis dan dikerjakan.</strong> Production tidak perlu menunggu QC Inspector mengisi WO-QC. Sesudah hasil L1 selesai, QC Inspector mengeceknya. Lulus QC L1 membuka WO L2.</span>
  </div>
<?php elseif ($canDoRelease && $isQcWo): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>WO-QC jalur paralel.</strong> QC Inspector mengisi kebutuhan consumable, lalu Production merilis WO-QC. WO-QC tidak menahan WO L1, L2, atau L3. Hasil inspeksi WO-QC tetap diisi QC Inspector dan wajib lulus sebelum PRO Result.</span>
  </div>
<?php elseif (! $isQcWo && ! $canExecuteSequence && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Menunggu Tahap Sebelumnya Lulus QC:</strong> SPBB tahap ini sudah dapat diproses Gudang, namun eksekusi produksi baru dapat dilakukan setelah WO tahap sebelumnya selesai dan dinyatakan <strong>Lulus QC</strong>.</span>
  </div>
<?php elseif ($hasUnpostedSpbbAwal && ! $isQcWo && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <?php
  $unpostedSpbbLabels = [];
  foreach ($spbbDocs as $sd) {
      if (strtoupper((string) ($sd['spbb_type'] ?? '')) === 'AWAL' && strtoupper((string) ($sd['status'] ?? '')) !== 'POSTED') {
          $unpostedSpbbLabels[] = ($sd['spbb_number'] ?? 'SPBB') . ' (' . ($sd['status'] ?? 'Draft') . ')';
      }
  }
  ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Menunggu Gudang (D2) Posting SPBB:</strong> <?= $unpostedSpbbLabels !== [] ? esc(implode(', ', $unpostedSpbbLabels)) : 'SPBB Awal' ?> sudah diterbitkan dan belum diposting. Tunggu Warehouse Staff memposting SPBB di menu <em>Warehouse &rarr; SPBB FEFO</em> sebelum Production mengeksekusi WO ini.</span>
  </div>
<?php elseif ($wo['status'] === 'Pending Material'): ?>
  <?php $shortageItems = $detail['shortage_items'] ?? []; ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <div>
      <div><strong>Stok Bahan Baku Kurang (Pending Material):</strong> SPBB untuk WO ini belum terbit karena stok gudang belum mencukupi. Minta Gudang (D2) restok bahan berikut, lalu klik <strong>Rilis Semua SPBB (L1-L4)</strong> lagi di kanan atas.</div>
      <?php if ($shortageItems !== []): ?>
        <ul class="mb-0 mt-1 small">
          <?php foreach ($shortageItems as $sh): ?>
            <?php
            $availTotal = bcadd((string) ($sh['wh_prod_active_qty'] ?? '0'), (string) ($sh['wh_rm_active_qty'] ?? '0'), 4);
            $unitLbl    = (string) ($sh['unit_base'] ?? '');
            ?>
            <li>
              <strong><?= esc(($sh['item_code'] ?? '') . ' - ' . ($sh['item_name'] ?? '')) ?></strong>:
              butuh <?= esc($fmtNum($sh['qty_required'] ?? 0, 4)) ?> <?= esc($unitLbl) ?>,
              tersedia <?= esc($fmtNum($availTotal, 4)) ?> <?= esc($unitLbl) ?>,
              <span class="text-danger fw-semibold">kurang <?= esc($fmtNum($sh['shortage_qty'] ?? 0, 4)) ?> <?= esc($unitLbl) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Menunggu QC Inspector (D4):</strong> <?= $canQcInspect ? 'Silakan isi form inspeksi QC untuk menentukan lulus atau tidak lulus.' : 'Production dan PPIC hanya memantau sampai QC Inspector mengisi hasil inspeksi dan menentukan lulus atau tidak lulus.' ?></span>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS'): ?>
  <?php
  $nextType = match ((string) ($wo['wo_type'] ?? '')) {
      'L1' => 'L2',
      'L2' => 'L3',
      default => null,
  };
  $nextWo = null;
  $allSiblingsPassed = $siblings !== [];
  foreach ($siblings as $sItem) {
      if ((string) ($sItem['wo_type'] ?? '') === $nextType) {
          $nextWo = $sItem;
      }
      if (! ((string) ($sItem['status'] ?? '') === 'Completed' && (string) ($sItem['qc_status'] ?? '') === 'LULUS')) {
          $allSiblingsPassed = false;
      }
  }
  ?>
  <div class="jfn-alert jfn-alert-success mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>WO Selesai &amp; Lulus QC:</strong> Hasil lulus ditentukan QC Inspector. Tahap ini sudah tuntas.</span>
    <?php if ($allSiblingsPassed && $canProductionManage): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/results/create?pro_id=' . (int) $wo['pro_id']) ?>">Input PRO Result &rarr;</a>
    <?php elseif ($nextWo !== null && ($canView ?? false)): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/work-orders/' . (int) $nextWo['id']) ?>">Lanjut ke <?= esc($nextWo['wo_type'] . ' - ' . $nextWo['level_name']) ?> &rarr;</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3" data-focus-keep>
    <div class="jfn-card-header"><h2 class="jfn-h3">Riwayat &amp; Catatan Temuan QC In-Process</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th>No. QCI</th><th>Urutan</th><th>Hasil</th><th>Catatan / Temuan QC</th></tr></thead>
        <tbody>
        <?php foreach ($qcInspections as $qci): ?>
          <tr>
            <td><span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
            <td>#<?= esc((string) ($qci['check_sequence'] ?? 1)) ?></td>
            <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc($qci['result_status'] ?? '-') ?></span></td>
            <td><?= esc($qci['notes'] ?? $qci['findings'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php if ($isQcWo): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Status WO-QC (Hanya Pantau untuk Production &amp; PPIC)</h2>
      <span class="jfn-chip jfn-chip-blue">Form QC: QC Inspector</span>
    </div>
    <div class="row g-2 small">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO-QC</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'], true)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Target Inspeksi</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_target'])) ?> pcs</div></div></div>
      <?php $displayQcReqs = $qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : []); ?>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Kebutuhan Consumable</div><div class="fw-semibold"><?= count($displayQcReqs) ?> item</div></div></div>
    </div>
    <p class="jfn-caption mt-3 mb-0">
      <?php if ($canQcInspect): ?>
        Anda memiliki permission QC Inspector. Gunakan tombol inspeksi QC bila tahap ini sudah siap diisi.
      <?php elseif ($canProductionManage): ?>
        Production hanya merilis WO-QC serta melihat kebutuhan, status, dan riwayat hasil. Pengisian parameter, catatan temuan, dan keputusan lulus atau tidak lulus dilakukan QC Inspector.
      <?php else: ?>
        PPIC hanya memantau kebutuhan, status, dan riwayat hasil WO-QC. Pengisian dan keputusan QC dilakukan QC Inspector.
      <?php endif; ?>
    </p>
  </section>
<?php else: ?>
<form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/execute') ?>" id="woExecuteForm" data-focus-keep class="<?= $canExecute ? '' : 'ppic-readonly-mode' ?>" data-has-old="<?= $old === [] ? '0' : '1' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="submit_action" id="woSubmitAction" value="<?= esc((string) ($old['submit_action'] ?? 'save_progress'), 'attr') ?>">

  <div class="row g-3 mb-3">
    <!-- Realisasi Output & Operator -->
    <div class="col-12 col-lg-5">
      <section class="jfn-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3">Realisasi Eksekusi &amp; Operator Production</h2><?php if (! $canExecute): ?><span class="jfn-chip jfn-chip-gray">Hanya Pantau</span><?php endif; ?></div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label jfn-label">Qty Target</label>
            <div class="input-group">
              <input class="form-control" value="<?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?>" readonly>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
          </div>
          <div class="col-6">
            <label class="form-label jfn-label" for="qty_output">Qty Output Aktual</label>
            <div class="input-group">
              <?php
              $defOutVal = $old['qty_output'] ?? ($wo['qty_output'] ?: $wo['qty_target']);
              $dispOutVal = $woUom === 'KG' ? $fmtInput((float) $defOutVal) : (string) (int) (float) $defOutVal;
              ?>
              <input class="form-control" id="qty_output" name="qty_output" type="number" min="0" max="99999999" step="<?= $woUom === 'KG' ? '0.01' : '1' ?>" <?= $woUom === 'KG' ? 'inputmode="decimal"' : 'inputmode="numeric" data-jfn-int="1"' ?> data-wip-gauge-input data-qty-target="<?= esc((string) (float) $wo['qty_target'], 'attr') ?>" data-uom="<?= esc($woUomLower, 'attr') ?>" value="<?= esc($dispOutVal, 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
            <div class="invalid-feedback d-block d-none" id="qtyOutputErr"></div>
            <div class="form-text text-warning fw-semibold d-none" id="qtyOutputWarn"></div>
          </div>
          <?php if ($woUom === 'KG'): ?>
          <div class="col-12">
            <?php $gaugePct = (float) $wo['qty_target'] > 0 ? min(100, max(0, (float) ($wo['qty_output'] ?: 0) / (float) $wo['qty_target'] * 100)) : 0; ?>
            <div class="d3-wip-tank" role="progressbar" aria-valuemin="0" aria-valuemax="100"><div class="d3-wip-fill" data-wip-gauge-fill style="--fill: <?= esc((string) round($gaugePct, 2), 'attr') ?>%"></div></div>
            <div class="d-flex justify-content-between small mt-1"><span>Tangki WIP <?= esc($wo['output_item_name'] ?? $wo['level_name']) ?></span><strong data-wip-gauge-label><?= esc($fmtNum($gaugePct, 1)) ?>% dari target</strong></div>
          </div>
          <?php endif; ?>
          <?php $nowWib = nowWib()->format('Y-m-d\TH:i'); ?>
          <div class="col-6">
            <label class="form-label jfn-label" for="started_at">Waktu Mulai</label>
            <input class="form-control" id="started_at" name="started_at" type="datetime-local" value="<?= esc((string) ($old['started_at'] ?? ($wo['started_at'] ? formatDisplayWib((string) $wo['started_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
            <div class="invalid-feedback d-block d-none" id="startedAtErr"></div>
          </div>
          <div class="col-6">
            <label class="form-label jfn-label" for="completed_at">Waktu Selesai</label>
            <input class="form-control" id="completed_at" name="completed_at" type="datetime-local" value="<?= esc((string) ($old['completed_at'] ?? ($wo['completed_at'] ? formatDisplayWib((string) $wo['completed_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
            <div class="invalid-feedback d-block d-none" id="completedAtErr"></div>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="operator_name">Operator Pelaksana</label>
            <input class="form-control" id="operator_name" name="operator_name" maxlength="120" value="<?= esc((string) ($old['operator_name'] ?? ($wo['operator_name'] ?: ($userName ?? ''))), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="execution_notes">Catatan Eksekusi / Perbaikan</label>
            <textarea class="form-control" id="execution_notes" name="execution_notes" rows="2" maxlength="500" <?= $canExecute ? '' : 'readonly' ?>><?= esc((string) ($old['execution_notes'] ?? ($wo['execution_notes'] ?? ''))) ?></textarea>
          </div>
        </div>
      </section>
    </div>

    <!-- Pemakaian Jasa Utilitas (meter_start & meter_end) -->
    <div class="col-12 col-lg-7">
      <section class="jfn-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Pemakaian Jasa Utilitas (Meter Awal &amp; Akhir)</h2>
          <span class="jfn-caption">Meteran kumulatif (Akhir &ge; Awal) &bull; Pemakaian = Akhir - Awal</span>
        </div>
        <?php if ($jasaItems !== []): ?>
        <div class="d3-utility-meters">
          <?php foreach ($jasaItems as $meterItem): ?>
            <?php
            $meterStartValue = $oldJasa[$meterItem['id']]['meter_start'] ?? ($meterItem['meter_start'] ?? ($meterItem['suggested_meter_start'] ?? null));
            $meterEndValue = $oldJasa[$meterItem['id']]['meter_end'] ?? ($meterItem['meter_end'] ?? null);
            $meterUsedValue = $meterStartValue !== null && $meterStartValue !== '' && $meterEndValue !== null && $meterEndValue !== ''
                ? max(0.0, (float) $meterEndValue - (float) $meterStartValue) : 0.0;
            $meterExpected = max(0.0, (float) ($meterItem['qty_required'] ?? 0));
            $meterPct = $meterExpected > 0 ? max(0.0, min(100.0, $meterUsedValue / $meterExpected * 100)) : 0.0;
            $meterAngle = -80 + ($meterPct / 100 * 160);
            ?>
            <div class="d3-utility-meter" data-utility-meter="<?= (int) $meterItem['id'] ?>" data-expected="<?= esc((string) $meterExpected, 'attr') ?>" data-unit="<?= esc((string) $meterItem['unit_code'], 'attr') ?>">
              <svg viewBox="0 0 120 76" role="img" aria-label="Meter <?= esc($meterItem['item_name'], 'attr') ?>">
                <path class="d3-utility-meter__arc" d="M18 64a46 46 0 0 1 84 0"></path>
                <path class="d3-utility-meter__arc is-hot" d="M82 27a46 46 0 0 1 20 37"></path>
                <line class="d3-utility-meter__needle" data-meter-needle x1="60" y1="64" x2="60" y2="27" style="--angle: <?= esc((string) round($meterAngle, 2), 'attr') ?>deg"></line>
                <circle class="d3-utility-meter__hub" cx="60" cy="64" r="6"></circle>
              </svg>
              <strong><?= esc($meterItem['item_name']) ?></strong>
              <span data-meter-label><?= esc($fmtNum($meterUsedValue, 2)) ?> <?= esc($meterItem['unit_code']) ?> dari takaran <?= esc($fmtNum($meterExpected, 2)) ?> <?= esc($meterItem['unit_code']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Utilitas</th>
                <th>Meter Awal</th>
                <th>Meter Akhir</th>
                <th class="jfn-num">Pemakaian</th>
                <th class="jfn-num">Harga Std</th>
                <th class="jfn-num">Subtotal</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="6" class="text-center jfn-caption">Tidak ada komponen jasa utilitas pada tahap ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($jasaItems as $j): ?>
              <?php
              $mStart = $fmtInput($oldJasa[$j['id']]['meter_start'] ?? ($j['meter_start'] ?? ($j['suggested_meter_start'] ?? '')));
              $mEnd   = $fmtInput($oldJasa[$j['id']]['meter_end'] ?? ($j['meter_end'] ?? ''));
              $hasMeters = $mStart !== '' && $mStart !== null && $mEnd !== '' && $mEnd !== null;
              $initUsed  = $hasMeters ? max(0, (float) $mEnd - (float) $mStart) : 0.0;
              $initSub   = $hasMeters ? $initUsed * (float) $j['standard_cost_snapshot'] : 0.0;
              ?>
              <tr data-jasa-row data-snapshot-id="<?= (int) $j['id'] ?>" data-std-cost="<?= esc((string) $j['standard_cost_snapshot']) ?>" data-unit="<?= esc((string) $j['unit_code']) ?>">
                <td><strong><?= esc($j['item_name']) ?></strong><br><span class="jfn-caption"><?= esc($j['item_code']) ?> (<?= esc($j['unit_code']) ?>)</span></td>
                <td style="width:110px;"><input class="form-control form-control-sm meter-start" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.01" value="<?= esc((string) $mStart, 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
                <td style="width:110px;"><input class="form-control form-control-sm meter-end" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.01" value="<?= esc((string) $mEnd, 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
                <td class="jfn-num jasa-used"><?= esc($fmtNum($initUsed, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <td class="jfn-num"><?= esc($fmtRp($j['standard_cost_snapshot'])) ?></td>
                <td class="jfn-num fw-semibold jasa-sub"><?= esc($fmtRp($initSub)) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>

  <!-- Bahan Baku Fisik & Sisa Layak Pakai WH-PROD -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h2 class="jfn-h3">Bahan Baku Fisik &amp; Sisa Layak Pakai (WH-PROD)</h2>
        <span class="jfn-caption">Sisa layak pakai tetap di WH-PROD sebagai saldo FEFO dan mengurangi HPP</span>
      </div>
      <?php
      $hasAnyReserve = false;
      foreach ($rmItems as $rmChk) {
          if ((float) ($rmChk['qty_reserve'] ?? 0) > 0) {
              $hasAnyReserve = true;
              break;
          }
      }
      ?>
      <?php if ($canExecute && $rmItems !== []): ?>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($wo['status'] === 'Rework'): ?>
            <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" id="btnUseAllReserve">Pakai Semua Cadangan (Sisa = 0)</button>
          <?php elseif ($hasAnyReserve): ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnKeepReserve">Isi Sisa = Cadangan (Normal)</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Bahan Baku</th>
            <th class="jfn-num">Takaran Masak</th>
            <th class="jfn-num">Cadangan Rework</th>
            <th class="jfn-num">Total Dialokasikan</th>
            <th class="jfn-num">Dari Sisa WH-PROD</th>
            <th class="jfn-num">Sisa Akhir Layak Pakai</th>
            <th class="jfn-num">Terpakai</th>
            <th class="jfn-num">Subtotal Biaya</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="8" class="text-center jfn-caption"><?= $wo['wo_type'] === 'QC' ? 'Lihat daftar Kebutuhan Consumable WO-QC di bawah.' : 'Tidak ada bahan fisik pada tahap ini.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <?php
          $rmRecipe  = (float) ($rm['qty_recipe'] ?? 0) > 0 ? $rm['qty_recipe'] : $rm['qty_required'];
          $rmReserve = (float) ($rm['qty_reserve'] ?? 0);
          ?>
          <tr data-rm-row data-qty-req="<?= esc((string) ($rm['qty_required'] ?? '0')) ?>" data-qty-reserve="<?= esc((string) $rmReserve, 'attr') ?>" data-std-cost="<?= esc((string) ($rm['standard_cost_snapshot'] ?? '0')) ?>">
            <td><strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)</td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmRecipe, 2)) ?></td>
            <td class="jfn-num"><?= $rmReserve > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($rmReserve, 2)) . '</span>' : '-' ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_required'], 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_from_wh_prod'], 2)) ?></td>
            <td style="width:165px;">
              <?php $rmIsInt = in_array(strtoupper(trim((string) ($rm['unit_code'] ?? ''))), ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true); ?>
              <input class="form-control form-control-sm text-end wo-leftover-input" name="rm[<?= (int) $rm['id'] ?>][qty_leftover]" type="number" min="0" step="<?= $rmIsInt ? '1' : '0.01' ?>" <?= $rmIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> data-max-leftover="<?= esc((string) ($rm['qty_required'] ?? '0.00')) ?>" value="<?= esc($fmtInput($oldRm[$rm['id']]['qty_leftover'] ?? $rm['qty_leftover']), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
              <div class="invalid-feedback d-block d-none rm-leftover-err"></div>
            </td>
            <td class="jfn-num rm-used"><?= esc($fmtNum($rm['qty_consumed'], 4)) ?></td>
            <td class="jfn-num fw-semibold rm-sub"><?= esc($fmtRp($rm['subtotal_cost'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($canExecute): ?>
      <div class="px-3 py-2 bg-light border-top d-flex justify-content-between align-items-center flex-wrap gap-2 small">
        <span class="jfn-caption mb-0">Estimasi HPP Tahap Ini (Live):</span>
        <div>
          Bahan <strong id="woLiveRmCost">Rp 0,00</strong> + Utilitas <strong id="woLiveJasaCost">Rp 0,00</strong> = <strong class="text-dark" id="woLiveTotalCost">Rp 0,00</strong>
        </div>
      </div>
      <div class="jfn-card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <?php if ($wo['wo_type'] !== 'QC' && in_array($wo['status'], ['In Progress', 'Rework'], true)): ?>
          <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm">+ Ajukan SPBB Lanjutan</a>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
        <div class="d-flex gap-2">
          <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" onclick="document.getElementById('woSubmitAction').value='save_progress'">Simpan Progres</button>
          <button type="button" id="btnCompleteWo" class="btn-jfn-primary">Selesaikan WO (Kirim ke QC)</button>
        </div>
      </div>
    <?php endif; ?>
  </section>
</form>
<?php endif; ?>

<?php $displayQcReqs = $displayQcReqs ?? ($qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : [])); ?>
<?php if ($isQcWo || $displayQcReqs !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Consumable WO-QC (API-29)</h2><span class="jfn-caption">Diisi QC Inspector, Production dan PPIC hanya melihat</span></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th>Item</th><th class="jfn-num">Qty Dibutuhkan</th></tr></thead>
        <tbody>
        <?php if ($displayQcReqs === []): ?><tr><td colspan="2" class="text-center jfn-caption">Kebutuhan consumable WO-QC belum diisi QC Inspector.</td></tr><?php endif; ?>
        <?php foreach ($displayQcReqs as $qr): ?>
          <tr><td><?= esc(($qr['item_code'] ?? '') . ' - ' . ($qr['item_name'] ?? '')) ?></td><td class="jfn-num"><?= esc($fmtNum($qr['qty_required'] ?? 0, 4)) ?> <?= esc($qr['unit_code'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php if ($woBatches !== []): ?>
<!-- Info Batch Sisa WH-PROD (Tampilkan Expired Date & Blokir Expired) -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Saldo Batch Item WO Ini di WH-PROD (FEFO)</h2>
    <span class="jfn-caption">Bahan berstatus EXPIRED diblokir otomatis dari pemakaian produksi.</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>Item</th><th>Batch</th><th>Tgl Kedaluwarsa</th><th>Status Umur</th><th class="jfn-num">Saldo</th></tr></thead>
      <tbody>
      <?php foreach ($woBatches as $b): ?>
        <?php $age = (string) ($b['age_status'] ?? 'AKTIF'); ?>
        <tr>
          <td><?= esc(($b['item_code'] ?? '') . ' - ' . ($b['item_name'] ?? '')) ?></td>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($b['batch_number'] ?? '-') ?></span></td>
          <td data-order="<?= esc((string) ($b['expired_date'] ?? ''), 'attr') ?>"><?= esc($b['expired_date'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : ($age === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>"><?= esc($age) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($b['qty_on_hand'] ?? 0), 'attr') ?>"><?= esc($fmtNum($b['qty_on_hand'] ?? 0, 4)) ?> <?= esc($b['unit_code'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<!-- Timeline Kronologis WO -->
<section class="jfn-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Kronologi Work Order</h2>
    <span class="jfn-caption">Jejak waktu eksekusi &amp; pemeriksaan QC</span>
  </div>
  <div class="row g-2 small">
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Dirilis</div>
        <div class="fw-semibold"><?= esc(formatDisplayWib(! empty($wo['released_at']) ? (string) $wo['released_at'] : null, 'd/m/Y H:i', 'Belum dirilis')) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Mulai Dikerjakan</div>
        <div class="fw-semibold"><?= esc(formatDisplayWib(! empty($wo['started_at']) ? (string) $wo['started_at'] : null, 'd/m/Y H:i', '-')) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Selesai Dikerjakan</div>
        <div class="fw-semibold"><?= esc(formatDisplayWib(! empty($wo['completed_at']) ? (string) $wo['completed_at'] : null, 'd/m/Y H:i', '-')) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption"><?= $isQcWo ? 'Pelaksana QC Tercatat' : 'Operator Production' ?></div>
        <div class="fw-semibold"><?= esc((string) ($wo['operator_name'] ?: '-')) ?></div>
      </div>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<script>
(function () {
  const updateLiveTotals = () => {
    let rmTotal = 0;
    document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
      const qtyReq = parseFloat(tr.dataset.qtyReq || '0') || 0;
      const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
      const leftover = Math.max(0, parseFloat(tr.querySelector('.wo-leftover-input')?.value || '0') || 0);
      rmTotal += Math.max(0, qtyReq - leftover) * stdCost;
    });
    let jasaTotal = 0;
    document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
      const rawS = tr.querySelector('.meter-start')?.value.trim() ?? '';
      const rawE = tr.querySelector('.meter-end')?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
      if (rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e) && e >= s) {
        jasaTotal += (e - s) * stdCost;
      }
    });
    const fmtRpJs = (n) => 'Rp ' + n.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const rmEl = document.getElementById('woLiveRmCost');
    const jasaEl = document.getElementById('woLiveJasaCost');
    const totEl = document.getElementById('woLiveTotalCost');
    const flashText = (el, txt) => {
      if (!el || el.textContent === txt) return;
      el.textContent = txt;
      el.classList.remove('is-live-updated');
      void el.offsetWidth;
      el.classList.add('is-live-updated');
    };
    flashText(rmEl, fmtRpJs(rmTotal));
    flashText(jasaEl, fmtRpJs(jasaTotal));
    flashText(totEl, fmtRpJs(rmTotal + jasaTotal));
  };

  document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
    const startEl = tr.querySelector('.meter-start');
    const endEl = tr.querySelector('.meter-end');
    const usedEl = tr.querySelector('.jasa-used');
    const subEl = tr.querySelector('.jasa-sub');
    const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
    const unit = tr.dataset.unit || '';
    const recalc = () => {
      const rawS = startEl?.value.trim() ?? '';
      const rawE = endEl?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      const hasBoth = rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e);
      const halfFilled = (rawS !== '') !== (rawE !== '');
      startEl?.classList.toggle('is-invalid', rawS === '' && rawE !== '');
      if (hasBoth && e < s) {
        endEl?.classList.add('is-invalid');
        if (usedEl) usedEl.innerHTML = '<span class="text-danger small fw-semibold">Meter akhir &lt; awal</span>';
        if (subEl) subEl.textContent = 'Rp 0,00';
      } else {
        endEl?.classList.toggle('is-invalid', halfFilled && rawE === '');
        const used = hasBoth && e >= s ? (e - s) : 0;
        const sub = used * stdCost;
        if (usedEl) usedEl.textContent = used.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + (unit ? ' ' + unit : '');
        if (subEl) subEl.textContent = 'Rp ' + sub.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      }
      updateLiveTotals();
    };
    startEl?.addEventListener('input', recalc);
    startEl?.addEventListener('change', recalc);
    endEl?.addEventListener('input', recalc);
    endEl?.addEventListener('change', recalc);
    recalc();
  });

  document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
    const qtyReq = parseFloat(tr.dataset.qtyReq || '0') || 0;
    const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
    const inp = tr.querySelector('.wo-leftover-input');
    const usedEl = tr.querySelector('.rm-used');
    const subEl = tr.querySelector('.rm-sub');
    const recalcRm = () => {
      const leftover = Math.max(0, parseFloat(inp?.value || '0') || 0);
      const consumed = Math.max(0, qtyReq - leftover);
      const sub = consumed * stdCost;
      if (usedEl) usedEl.textContent = consumed.toLocaleString('id-ID', { maximumFractionDigits: 4 });
      if (subEl) subEl.textContent = 'Rp ' + sub.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      updateLiveTotals();
    };
    inp?.addEventListener('input', recalcRm);
    inp?.addEventListener('change', recalcRm);
    recalcRm();
  });
  updateLiveTotals();

  const completeBtn = document.getElementById('btnCompleteWo');
  const execForm = document.getElementById('woExecuteForm');
  const actionInput = document.getElementById('woSubmitAction');

  const qtyOutputEl = document.getElementById('qty_output');
  const qtyOutputErr = document.getElementById('qtyOutputErr');
  const qtyOutputWarn = document.getElementById('qtyOutputWarn');
  const startTimeEl = document.getElementById('started_at');
  const endTimeEl = document.getElementById('completed_at');
  const startedAtErr = document.getElementById('startedAtErr');
  const completedAtErr = document.getElementById('completedAtErr');

  const getNowWibString = () => {
    if (window.JfnERP && typeof window.JfnERP.nowDateTimeLocalWib === 'function') {
      return window.JfnERP.nowDateTimeLocalWib();
    }
    const parts = new Intl.DateTimeFormat('sv-SE', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hour12: false,
    }).formatToParts(new Date());
    const map = {};
    parts.forEach(p => { map[p.type] = p.value; });
    return `${map.year}-${map.month}-${map.day}T${map.hour === '24' ? '00' : map.hour}:${map.minute}`;
  };

  const validateQtyOutput = () => {
    if (!qtyOutputEl || qtyOutputEl.readOnly) return true;
    const raw = qtyOutputEl.value.trim();
    const val = parseFloat(raw);
    const target = parseFloat(qtyOutputEl.dataset.qtyTarget || '0') || 0;
    let err = '';
    let warn = '';
    const uomLabel = qtyOutputEl.dataset.uom || 'pcs';
    if (raw === '' || !Number.isFinite(val) || val < 0) {
      err = 'Qty output tidak boleh negatif.';
    } else if (val > 99999999) {
      err = 'Qty output maksimal 99.999.999 ' + uomLabel + '.';
    } else if (target > 0 && val > target) {
      warn = `Melebihi target (${target.toLocaleString('id-ID')} ${uomLabel}). Pastikan bukan salah ketik.`;
    }
    qtyOutputEl.classList.toggle('is-invalid', err !== '');
    if (qtyOutputErr) {
      qtyOutputErr.textContent = err;
      qtyOutputErr.classList.toggle('d-none', err === '');
    }
    if (qtyOutputWarn) {
      qtyOutputWarn.textContent = warn;
      qtyOutputWarn.classList.toggle('d-none', warn === '' || err !== '');
    }
    return err === '';
  };

  const validateTimes = () => {
    if (!startTimeEl || !endTimeEl || startTimeEl.readOnly) return true;
    const nowWib = getNowWibString();
    let sErr = '';
    let eErr = '';
    if (startTimeEl.value && startTimeEl.value > nowWib) {
      sErr = 'Waktu mulai tidak boleh di masa depan.';
    }
    if (endTimeEl.value && endTimeEl.value > nowWib) {
      eErr = 'Waktu selesai tidak boleh di masa depan.';
    } else if (startTimeEl.value && endTimeEl.value && endTimeEl.value < startTimeEl.value) {
      eErr = 'Waktu selesai < waktu mulai.';
    }
    startTimeEl.classList.toggle('is-invalid', sErr !== '');
    endTimeEl.classList.toggle('is-invalid', eErr !== '');
    if (startedAtErr) { startedAtErr.textContent = sErr; startedAtErr.classList.toggle('d-none', sErr === ''); }
    if (completedAtErr) { completedAtErr.textContent = eErr; completedAtErr.classList.toggle('d-none', eErr === ''); }
    return sErr === '' && eErr === '';
  };

  const validateLeftover = (inp) => {
    const maxVal = parseFloat(inp.getAttribute('data-max-leftover') || '0');
    const curVal = parseFloat(inp.value || '0');
    const errEl = inp.parentElement?.querySelector('.rm-leftover-err');
    let err = '';
    if (Number.isFinite(curVal) && curVal < 0) {
      err = 'Tidak boleh negatif.';
    } else if (Number.isFinite(maxVal) && maxVal > 0 && Number.isFinite(curVal) && curVal > maxVal) {
      err = 'Maks. ' + maxVal.toLocaleString('id-ID', { maximumFractionDigits: 4 });
    }
    inp.classList.toggle('is-invalid', err !== '');
    if (errEl) {
      errEl.textContent = err;
      errEl.classList.toggle('d-none', err === '');
    }
    return err === '';
  };

  qtyOutputEl?.addEventListener('input', validateQtyOutput);
  qtyOutputEl?.addEventListener('change', validateQtyOutput);
  startTimeEl?.addEventListener('input', validateTimes);
  startTimeEl?.addEventListener('change', validateTimes);
  endTimeEl?.addEventListener('input', validateTimes);
  endTimeEl?.addEventListener('change', validateTimes);
  document.querySelectorAll('.wo-leftover-input').forEach(inp => {
    inp.addEventListener('input', () => validateLeftover(inp));
    inp.addEventListener('change', () => validateLeftover(inp));
  });

  const hasInvalidMeters = (requireMeters = false) => {
    let invalidEl = null;
    let errToast = 'Meter akhir tidak boleh lebih kecil dari meter awal.';

    if (!validateQtyOutput()) {
      invalidEl = qtyOutputEl;
      errToast = qtyOutputErr?.textContent || 'Qty output tidak valid.';
    }

  document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
      const sEl = tr.querySelector('.meter-start');
      const eEl = tr.querySelector('.meter-end');
      const rawS = sEl?.value.trim() ?? '';
      const rawE = eEl?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      if ((rawS === '') !== (rawE === '')) {
        const missingEl = rawS === '' ? sEl : eEl;
        missingEl?.classList.add('is-invalid');
        if (!invalidEl) {
          invalidEl = missingEl;
          errToast = 'Meter awal dan meter akhir utilitas harus diisi berpasangan.';
        }
      } else if (requireMeters && (rawS === '' || rawE === '')) {
        const missingEl = rawS === '' ? sEl : eEl;
        sEl?.classList.toggle('is-invalid', rawS === '');
        eEl?.classList.toggle('is-invalid', rawE === '');
        if (!invalidEl) {
          invalidEl = missingEl;
          errToast = 'Meter awal dan meter akhir utilitas wajib diisi sebelum menyelesaikan WO.';
        }
      } else if (rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e) && e < s) {
        eEl?.classList.add('is-invalid');
        if (!invalidEl) invalidEl = eEl;
      }
    });

    if (!validateTimes() && !invalidEl) {
      invalidEl = startTimeEl?.classList.contains('is-invalid') ? startTimeEl : endTimeEl;
      errToast = (startedAtErr?.textContent || completedAtErr?.textContent || 'Waktu eksekusi tidak valid.');
    }

    document.querySelectorAll('.wo-leftover-input').forEach(inp => {
      if (!validateLeftover(inp) && !invalidEl) {
        invalidEl = inp;
        errToast = 'Sisa akhir layak pakai tidak boleh melebihi total bahan keluar.';
      }
    });

    if (invalidEl) {
      invalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      invalidEl.focus();
      window.JfnERP?.toast?.(errToast, 'warning');
      return true;
    }
    return false;
  };

  if (execForm) {
    const draftKey = 'jfn_wo_draft_<?= (int) $wo['id'] ?>';
    if (<?= $canExecute ? 'true' : 'false' ?>) {
      try {
        const saved = execForm.dataset.hasOld === '1' ? null : sessionStorage.getItem(draftKey);
        if (saved) {
          const data = JSON.parse(saved);
          Object.entries(data).forEach(([k, v]) => {
            const el = execForm.querySelector(`[name="${CSS.escape(k)}"]`);
            if (el && !el.readOnly && !el.disabled && el.type !== 'hidden') {
              el.value = v;
              el.dispatchEvent(new Event('input', { bubbles: true }));
            }
          });
        }
      } catch (_) {}

      execForm.addEventListener('input', () => {
        try {
          const payload = {};
          execForm.querySelectorAll('input[name], textarea[name]').forEach(el => {
            if (!el.readOnly && !el.disabled && el.type !== 'hidden' && el.name !== '<?= esc(csrf_token()) ?>') {
              payload[el.name] = el.value;
            }
          });
          sessionStorage.setItem(draftKey, JSON.stringify(payload));
        } catch (_) {}
      });
    }

    execForm.addEventListener('submit', (e) => {
      if (hasInvalidMeters()) {
        e.preventDefault();
        execForm.dataset.jfnSubmitting = 'false';
        return;
      }
      try { sessionStorage.removeItem(draftKey); } catch (_) {}
    });
  }

  document.getElementById('btnKeepReserve')?.addEventListener('click', () => {
    document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
      const inp = tr.querySelector('.wo-leftover-input');
      if (!inp || inp.readOnly) return;
      const res = parseFloat(tr.dataset.qtyReserve || '0') || 0;
      inp.value = String(parseFloat(res.toFixed(4)));
      inp.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });
  document.getElementById('btnUseAllReserve')?.addEventListener('click', () => {
    document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
      const inp = tr.querySelector('.wo-leftover-input');
      if (!inp || inp.readOnly) return;
      inp.value = '0';
      inp.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });

  if (completeBtn && execForm && actionInput) {
    completeBtn.addEventListener('click', async () => {
      if (hasInvalidMeters(true) || !execForm.reportValidity()) return;
      const ok = window.JfnERP?.confirm
        ? await window.JfnERP.confirm({
            title: 'Selesaikan Work Order?',
            message: 'WO akan ditandai selesai dan dikirim ke QC Inspector untuk pemeriksaan mutu.',
            confirmText: 'Ya, Selesaikan WO',
            cancelText: 'Periksa Lagi',
            variant: 'primary',
          })
        : window.confirm('Selesaikan Work Order dan kirim ke QC Inspector?');
      if (!ok) return;
      actionInput.value = 'complete';
      delete execForm.dataset.jfnDirty;
      execForm.dataset.jfnSubmitting = 'true';
      try { sessionStorage.removeItem('jfn_wo_draft_<?= (int) $wo['id'] ?>'); } catch (_) {}
      execForm.submit();
    });
  }
})();
</script>
<?= $this->endSection() ?>
