<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">

<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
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
// WO-QC hanya dirilis dan dipantau di sini. Form pelaksanaan untuk WO L1 sampai L3.
$canExecute    = $canProductionManage && ! $isQcWo && in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true) && $canExecuteSequence && (! $hasUnpostedSpbbAwal || $wo['status'] === 'Rework');
$canDoRelease  = $canProductionManage && in_array($wo['status'], ['Draft', 'Pending Material'], true);
// Nama operator bisa diedit Production sebelum WO selesai, walaupun
// eksekusi masih terkunci urutan tahap atau SPBB belum diposting.
$canEditOperator = $canProductionManage && ! $isQcWo && in_array($wo['status'], ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework'], true);
$operatorLockReason = $canEditOperator ? '' : ($isQcWo
    ? 'WO-QC tidak memakai operator produksi.'
    : ($wo['status'] === 'Completed'
        ? 'WO sudah selesai, nama operator terkunci. Hasil QC ada di tab Status QC.'
        : 'Nama operator hanya bisa diubah Production sebelum WO selesai.'));
$isWaitingQc   = ! $isQcWo && $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING';
$lockedAttrs   = 'disabled aria-disabled="true" tabindex="-1"';
$inspectionReady = ! empty($detail['inspection_ready']);
$canInspectNow = $canQcInspect && $inspectionReady;
$displayStatus = (string) ($wo['display_status'] ?? '');
$batchNumber = trim((string) ($wo['batch_number'] ?? ''));
$qtyGood = (float) ($wo['qty_good'] ?? 0);
$qtyReject = (float) ($wo['qty_reject'] ?? 0);
$qtyRework = (float) ($wo['qty_rework'] ?? 0);
$varianceQty = $qtyGood - (float) ($wo['qty_target'] ?? 0);
$canRequestSpbbLanjutan = ! empty($detail['can_request_spbb_lanjutan']);
$woStatusLabel = static fn (string $status, bool $isQc = false): string => match ($status) {
    'Draft'            => 'Belum Dirilis',
    'Pending Material' => 'Menunggu Bahan',
    'Released'         => $isQc ? 'Menunggu L3 Pengemasan' : 'Siap Dikerjakan',
    'In Progress'      => $isQc ? 'Sedang Diinspeksi QC' : 'Sedang Dikerjakan',
    'Rework'           => 'Rework',
    'Completed'        => 'Selesai',
    default            => $status,
};
$qcStatusLabel = static function (string $status, string $woStatus = '', bool $isQc = false): string {
    if ($status === 'PENDING') {
        $readyForQc = $isQc
            ? in_array($woStatus, ['Released', 'In Progress', 'Rework', 'Completed'], true)
            : $woStatus === 'Completed';
        return $readyForQc ? 'Menunggu QC' : 'Belum Diperiksa';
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
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/work-orders') ?>">Kembali ke Daftar WO</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($wo['wo_number']) ?></h1>
      <span class="jfn-chip jfn-chip-blue"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></span>
      <span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($displayStatus !== '' ? $displayStatus : $woStatusLabel((string) $wo['status'], $isQcWo)) ?></span>
      <span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status'], $isQcWo) ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      PRO: <?php if ($canView ?? false): ?><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a><?php else: ?><?= esc($wo['pro_number']) ?><?php endif; ?> |
      Produk: <strong><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></strong> |
      Batch: <?php if ($batchNumber !== ''): ?><span class="jfn-doc-pill jfn-doc-batch"><?= esc($batchNumber) ?></span><?php else: ?><strong>Belum mulai</strong><?php endif; ?> |
      Target: <strong><?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?> <?= esc($woUomLower) ?></strong><?php if (! empty($wo['output_item_name']) && $woUom === 'KG'): ?> <span class="text-muted">(<?= esc($wo['output_item_name']) ?>)</span><?php endif; ?> |
      Hasil jadi: <strong><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec)) ?> <?= esc($woUomLower) ?></strong> |
      Bagus QC: <strong><?= esc($fmtNum($qtyGood, $woUomDec)) ?> <?= esc($woUomLower) ?></strong> |
      Reject: <strong><?= esc($fmtNum($qtyReject, $woUomDec)) ?></strong> |
      Rework: <strong><?= esc($fmtNum($qtyRework, $woUomDec)) ?></strong> |
      Selisih dari target: <strong><?= esc(($varianceQty > 0 ? '+' : '') . $fmtNum($varianceQty, $woUomDec)) ?> <?= esc($woUomLower) ?></strong> |
      Operator: <strong><?= esc((string) ($wo['operator_name'] ?: '-')) ?></strong>
    </p>
    <p class="jfn-caption mt-1 mb-0">Dibuat: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?></strong><?php if (! empty($wo['started_at'])): ?> | Mulai: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['started_at'])) ?></strong><?php endif; ?><?php if (! empty($wo['completed_at'])): ?> | Selesai: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) ?></strong><?php endif; ?></p>
  </div>
  <div class="jfn-page-actions">
    <?php if ($canDoRelease): ?>
      <form method="post" action="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '/release-all') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Rilis SPBB?" data-confirm-msg="SPBB L1, L2, L3, dan WO-QC akan dikirim ke gudang untuk disiapkan. WO yang bahannya kurang tetap menunggu bahan." data-confirm-ok="Ya, Rilis" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <button type="submit" class="btn-jfn-primary">Rilis SPBB</button>
      </form>
    <?php endif; ?>
    <?php if ($canInspectNow): ?>
      <a class="<?= $canDoRelease ? 'btn-jfn-secondary' : 'btn-jfn-primary' ?>" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC' ?></a>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($errors)): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

<!-- Tahap WO -->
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
        'QC' => 'L3',
        default => null,
    };
    $prevSib = $prevType !== null ? ($siblingByType[$prevType] ?? null) : null;
    $isLocked = $prevSib !== null
        && ! (($prevSib['status'] ?? '') === 'Completed' && ($prevSib['qc_status'] ?? '') === 'LULUS');
    $isCurrent = (int) $sib['id'] === (int) $wo['id'];
    $sibDone = ($sib['status'] ?? '') === 'Completed' && ($sib['qc_status'] ?? '') === 'LULUS';
    $sibFail = ($sib['status'] ?? '') === 'Rework' || ($sib['qc_status'] ?? '') === 'TIDAK_LULUS';
    $sibState = $sibDone ? 'is-done border-success' : ($sibFail ? 'is-fail border-danger' : (in_array($sib['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : ''));
    ?>
    <?php if (! $isLocked && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . $sib['id']) ?>" class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $sibState ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $isLocked ? 'is-locked' : $sibState ?>" <?= $isLocked ? 'title="Menunggu ' . esc($prevType, 'attr') . ' selesai dan lulus QC"' : '' ?>>
    <?php endif; ?>
      <div class="fw-bold small"><?= esc($sib['wo_type'] . ' - ' . $sib['level_name']) ?></div>
      <div class="jfn-caption"><?= $isLocked ? ($sibType === 'QC' ? 'Menunggu L3 Pengemasan' : 'Terkunci &bull; Menunggu ' . esc($prevType)) : esc((string) ($sib['display_status'] ?? $woStatusLabel((string) $sib['status'], $sibType === 'QC'))) . ' | ' . esc($qcStatusLabel((string) $sib['qc_status'], (string) $sib['status'], $sibType === 'QC')) ?></div>
    <?php if (! $isLocked && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
  <?php endforeach; ?>
</div>



<?php if ($isQcWo && ! $inspectionReady && ($wo['qc_status'] ?? '') !== 'LULUS'): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> Menunggu L3 Pengemasan selesai dan lulus QC. Kebutuhan bahan QC bisa dilihat di tab Bahan, form inspeksi terkunci sampai L3 lulus.</span>
  </div>
<?php elseif ($isQcWo && $inspectionReady): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Langkah berikutnya:</strong> Menunggu QC Inspector. L3 sudah selesai dan lulus QC, inspeksi WO-QC siap diisi QC Inspector.</span>
  </div>
<?php elseif ($wo['status'] === 'Rework' && $isQcWo): ?>
  <div class="jfn-alert jfn-alert-danger d3-rework-alert mb-3">
    <span><strong>Langkah berikutnya:</strong> WO-QC tidak lulus. Tunggu inspeksi ulang QC Inspector.</span>
  </div>
<?php elseif ($wo['status'] === 'Rework'): ?>
  <div class="jfn-alert jfn-alert-danger d3-rework-alert mb-3">
    <span><strong>Langkah berikutnya:</strong> kerjakan Rework di WO ini dengan bahan cadangan dari SPBB awal. Jika cadangan habis, ajukan SPBB lanjutan. Setelah selesai, klik <em>Selesaikan WO</em> di tab Pelaksanaan agar diperiksa ulang.<?php $lastFail = null; foreach ($qcInspections as $qciItem) { if ((string) ($qciItem['result_status'] ?? '') === 'TIDAK_LULUS') { $lastFail = $qciItem; break; } } if ($lastFail !== null && trim((string) ($lastFail['notes'] ?? '')) !== ''): ?> Alasan tidak lulus: <?= esc((string) $lastFail['notes']) ?><?php endif; ?></span>
  </div>
<?php elseif ($canDoRelease && ! $canRelease): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. WO ini belum bisa dirilis.</span>
  </div>
<?php elseif ($canDoRelease && ($wo['wo_type'] ?? '') === 'L1'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>L1 bisa langsung dirilis.</strong> WO-QC tidak menahan L1. L1 yang lulus QC membuka L2.</span>
  </div>
<?php elseif ($canDoRelease && $isQcWo): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>WO-QC tidak menahan L1, L2, dan L3.</strong> Hasil WO-QC wajib lulus sebelum PRO Result diisi.</span>
  </div>
<?php elseif (! $isQcWo && ! $canExecuteSequence && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. Bahan sudah bisa disiapkan gudang, pengerjaan belum bisa dimulai.</span>
  </div>
<?php elseif ($hasUnpostedSpbbAwal && ! $isQcWo && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <?php
  $unpostedSpbbLabels = [];
  foreach ($spbbDocs as $sd) {
      if (strtoupper((string) ($sd['spbb_type'] ?? '')) === 'AWAL' && strtoupper((string) ($sd['status'] ?? '')) !== 'POSTED') {
          $unpostedSpbbLabels[] = ($sd['spbb_number'] ?? 'SPBB') . ' (' . match ((string) ($sd['status'] ?? 'Draft')) { 'Draft' => 'Belum Dirilis', 'Requested' => 'Menunggu Gudang', 'Posted' => 'Sudah Diserahkan', default => (string) ($sd['status'] ?? 'Draft') } . ')';
      }
  }
  ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu gudang menyerahkan SPBB: <?= $unpostedSpbbLabels !== [] ? esc(implode(', ', $unpostedSpbbLabels)) : 'SPBB awal' ?>. WO belum bisa dikerjakan.</span>
  </div>
<?php elseif ($wo['status'] === 'Pending Material'): ?>
  <?php $shortageItems = $detail['shortage_items'] ?? []; ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <div>
      <div><strong>Langkah berikutnya:</strong> menunggu bahan. SPBB belum terbit karena stok gudang belum cukup. Setelah stok ditambah, klik <strong>Rilis SPBB</strong> lagi.</div>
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
    <span><strong>Langkah berikutnya:</strong> menunggu QC Inspector memeriksa WO ini. Hasilnya tampil di tab Status QC.<?= $canQcInspect ? ' Isi QC untuk menentukan lulus atau tidak lulus.' : '' ?></span>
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
    <span><strong>Langkah berikutnya:</strong> WO selesai dan lulus QC.</span>
    <?php if ($allSiblingsPassed && $canProductionManage): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/results/create?pro_id=' . (int) $wo['pro_id']) ?>">Buat PRO Result</a>
    <?php elseif ($nextWo !== null && ($canView ?? false)): ?>
      <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/work-orders/' . (int) $nextWo['id']) ?>">Buka WO Berikutnya: <?= esc($nextWo['wo_type'] . ' - ' . $nextWo['level_name']) ?></a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rincian WO</h2></div>
  <ul class="nav nav-tabs" id="woDetailTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active fw-semibold" id="wo-tab-bahan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-bahan" type="button" role="tab" aria-controls="wo-tab-bahan" aria-selected="true">Bahan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-utilitas-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-utilitas" type="button" role="tab" aria-controls="wo-tab-utilitas" aria-selected="false">Utilitas</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-pelaksanaan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-pelaksanaan" type="button" role="tab" aria-controls="wo-tab-pelaksanaan" aria-selected="false">Pelaksanaan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-qc-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-qc" type="button" role="tab" aria-controls="wo-tab-qc" aria-selected="false">Status QC</button></li>
    <?php if (! empty($canViewFinancials)): ?><li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-hpp-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-hpp" type="button" role="tab" aria-controls="wo-tab-hpp" aria-selected="false">HPP</button></li><?php endif; ?>
    <?php if ($canView ?? false): ?><li class="nav-item ms-auto"><a class="nav-link fw-semibold" href="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '#riwayat-pro') ?>">Riwayat PRO</a></li><?php endif; ?>
  </ul>
</section>
<?php if (! $isQcWo): ?>
<form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/execute') ?>" id="woExecuteForm" class="<?= $canExecute ? '' : 'ppic-readonly-mode' ?>" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-wo-id="<?= (int) $wo['id'] ?>" data-can-execute="<?= $canExecute ? 'true' : 'false' ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-has-old="<?= $old === [] ? '0' : '1' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="submit_action" id="woSubmitAction" value="<?= esc((string) ($old['submit_action'] ?? 'save_progress'), 'attr') ?>">

<?php endif; ?>
<div class="tab-content" id="woDetailTabContent">
<div class="tab-pane fade show active" id="wo-tab-bahan" role="tabpanel" aria-labelledby="wo-tab-bahan-btn">
<?php if ($isQcWo): ?>
<?php $displayQcReqs = $displayQcReqs ?? ($qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : [])); ?>
<?php if ($isQcWo || $displayQcReqs !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Bahan QC</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">Bahan</th><th scope="col" class="jfn-num">Qty Dibutuhkan</th></tr></thead>
        <tbody>
        <?php if ($displayQcReqs === []): ?><tr><td colspan="2" class="text-center jfn-caption">Bahan QC belum diisi.</td></tr><?php endif; ?>
        <?php foreach ($displayQcReqs as $qr): ?>
          <tr><td><?= esc(($qr['item_code'] ?? '') . ' - ' . ($qr['item_name'] ?? '')) ?></td><td class="jfn-num"><?= esc($fmtNum($qr['qty_required'] ?? 0, 4)) ?> <?= esc($qr['unit_code'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php else: ?>
  <!-- Bahan dan sisa -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h2 class="jfn-h3">Bahan Baku dan Sisa WH-PROD</h2>
        <span class="jfn-caption">Sisa layak pakai tetap di WH-PROD.</span>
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
            <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" id="btnUseAllReserve">Pakai Semua Cadangan</button>
          <?php elseif ($hasAnyReserve): ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnKeepReserve">Sisa Sesuai Cadangan</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col">Bahan Baku</th>
            <th scope="col" class="jfn-num">Takaran Masak</th>
            <th scope="col" class="jfn-num">Cadangan Awal</th>
            <th scope="col" class="jfn-num">Cadangan Terpakai</th>
            <th scope="col" class="jfn-num">Cadangan Sisa</th>
            <th scope="col" class="jfn-num">Total Dialokasikan</th>
            <th scope="col" class="jfn-num">Dari Sisa WH-PROD</th>
            <th scope="col" class="jfn-num">Sisa Akhir Layak Pakai</th>
            <th scope="col" class="jfn-num">Terpakai</th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="<?= ! empty($canViewFinancials) ? 10 : 9 ?>" class="text-center jfn-caption"><?= $wo['wo_type'] === 'QC' ? 'Lihat kebutuhan bahan QC.' : 'Tidak ada bahan pada tahap ini.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <?php
          $rmRecipe  = (float) ($rm['qty_recipe'] ?? 0) > 0 ? $rm['qty_recipe'] : $rm['qty_required'];
          $rmReserve = (float) ($rm['qty_reserve'] ?? 0);
          ?>
          <tr data-rm-row data-qty-req="<?= esc((string) ($rm['qty_required'] ?? '0')) ?>" data-qty-reserve="<?= esc((string) $rmReserve, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($rm['standard_cost_snapshot'] ?? '0')) ?>"<?php endif; ?>>
            <td><strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)</td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmRecipe, 2)) ?></td>
            <?php $rmReserveUsed = (float) ($rm['qty_reserve_used'] ?? 0); $rmReserveLeft = max(0.0, $rmReserve - $rmReserveUsed); ?>
            <td class="jfn-num"><?= $rmReserve > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($rmReserve, 2)) . '</span>' : '-' ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rmReserveUsed, 2)) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmReserveLeft, 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_required'], 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_from_wh_prod'], 2)) ?></td>
            <td class="d3-col-165">
              <?php $rmIsInt = in_array(strtoupper(trim((string) ($rm['unit_code'] ?? ''))), ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true); ?>
              <input class="form-control form-control-sm text-end wo-leftover-input<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Sisa akhir layak pakai <?= esc($rm['item_name'], 'attr') ?>" name="rm[<?= (int) $rm['id'] ?>][qty_leftover]" type="number" min="0" step="<?= $rmIsInt ? '1' : '0.01' ?>" <?= $rmIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> data-max-leftover="<?= esc((string) ($rm['qty_required'] ?? '0.00')) ?>" value="<?= esc($fmtInput($oldRm[$rm['id']]['qty_leftover'] ?? $rm['qty_leftover']), 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
              <div class="invalid-feedback d-block d-none rm-leftover-err"></div>
            </td>
            <td class="jfn-num rm-used"><?= esc($fmtNum($rm['qty_consumed'], 4)) ?></td>
            <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold rm-sub"><?= esc($fmtRp($rm['subtotal_cost'] ?? 0)) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  </section>
<?php endif; ?>
<?php if ($woBatches !== []): ?>
<!-- Sisa WH-PROD -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Saldo Sisa WH-PROD</h2>
    <span class="jfn-caption">Bahan kedaluwarsa tidak bisa dipakai.</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">Bahan</th><th scope="col">Batch</th><th scope="col">Kedaluwarsa</th><th scope="col">Status</th><th scope="col" class="jfn-num">Saldo</th></tr></thead>
      <tbody>
      <?php foreach ($woBatches as $b): ?>
        <?php $age = (string) ($b['age_status'] ?? 'AKTIF'); ?>
        <tr>
          <td><?= esc(($b['item_code'] ?? '') . ' - ' . ($b['item_name'] ?? '')) ?></td>
          <td><span class="jfn-doc-pill jfn-doc-batch"><?= esc($b['batch_number'] ?? '-') ?></span></td>
          <td data-order="<?= esc((string) ($b['expired_date'] ?? ''), 'attr') ?>"><?= esc($b['expired_date'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : ($age === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>"><?= esc(match ($age) { 'EXPIRED' => 'Kedaluwarsa', 'NEAR_EXPIRY' => 'Hampir Kedaluwarsa', 'AKTIF' => 'Aktif', default => $age }) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($b['qty_on_hand'] ?? 0), 'attr') ?>"><?= esc($fmtNum($b['qty_on_hand'] ?? 0, 4)) ?> <?= esc($b['unit_code'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if (! $isQcWo): ?>
  <div class="d3-action-bar">
    <?php if ($canRequestSpbbLanjutan && $canProductionManage): ?>
      <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm">+ Ajukan SPBB Lanjutan</a>
    <?php elseif ($wo['wo_type'] !== 'QC' && in_array($wo['status'], ['In Progress', 'Rework'], true) && $canProductionManage): ?>
      <span class="jfn-caption">SPBB Lanjutan tersedia bila cadangan WH-PROD habis.</span>
    <?php else: ?>
      <span></span>
    <?php endif; ?>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-utilitas-btn">Lanjut ke Utilitas</button>
    </div>
  </div>
<?php endif; ?>
</div>
<div class="tab-pane fade" id="wo-tab-utilitas" role="tabpanel" aria-labelledby="wo-tab-utilitas-btn">
<?php if ($isQcWo): ?>
<section class="jfn-card mb-3"><div class="jfn-card-header"><h2 class="jfn-h3">Utilitas</h2></div><p class="jfn-caption mb-0">WO-QC tidak memakai utilitas. Kebutuhan bahan QC ada di tab Bahan.</p></section>
<?php else: ?>
    <!-- Utilitas -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Pemakaian Utilitas</h2>
          <span class="jfn-caption">Meter akhir tidak boleh lebih kecil dari meter awal.</span>
        </div>
        <?php if ($jasaItems !== []): ?>
        <div class="d3-utility-summary" aria-label="Ringkasan pemakaian utilitas">
          <?php foreach ($jasaItems as $meterItem): ?>
            <?php
            $meterStartValue = $oldJasa[$meterItem['id']]['meter_start'] ?? ($meterItem['meter_start'] ?? ($meterItem['suggested_meter_start'] ?? null));
            $meterEndValue = $oldJasa[$meterItem['id']]['meter_end'] ?? ($meterItem['meter_end'] ?? null);
            $meterUsedValue = $meterStartValue !== null && $meterStartValue !== '' && $meterEndValue !== null && $meterEndValue !== ''
                ? max(0.0, (float) $meterEndValue - (float) $meterStartValue) : 0.0;
            $meterExpected = max(0.0, (float) ($meterItem['qty_required'] ?? 0));
            ?>
            <div class="d3-utility-summary__item" data-utility-meter="<?= (int) $meterItem['id'] ?>" data-expected="<?= esc((string) $meterExpected, 'attr') ?>" data-unit="<?= esc((string) $meterItem['unit_code'], 'attr') ?>">
              <strong><?= esc($meterItem['item_name']) ?></strong>
              <div class="d3-utility-summary__value" data-meter-label aria-live="polite"><?= esc($fmtNum($meterUsedValue, 2)) ?> <?= esc($meterItem['unit_code']) ?> dari takaran <?= esc($fmtNum($meterExpected, 2)) ?> <?= esc($meterItem['unit_code']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="jfn-table-wrap">
          <table class="jfn-table d3-meter-table">
            <thead>
              <tr>
                <th scope="col">Utilitas</th>
                <th scope="col">Meter Awal</th>
                <th scope="col">Meter Akhir</th>
                <th scope="col" class="jfn-num">Pemakaian</th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Harga Standar</th>
                <th scope="col" class="jfn-num">Subtotal</th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="<?= ! empty($canViewFinancials) ? 6 : 4 ?>" class="text-center jfn-caption">Tidak ada utilitas pada tahap ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($jasaItems as $j): ?>
              <?php
              $mStart = $fmtInput($oldJasa[$j['id']]['meter_start'] ?? ($j['meter_start'] ?? ($j['suggested_meter_start'] ?? '')));
              $mEnd   = $fmtInput($oldJasa[$j['id']]['meter_end'] ?? ($j['meter_end'] ?? ''));
              $hasMeters = $mStart !== '' && $mStart !== null && $mEnd !== '' && $mEnd !== null;
              $initUsed  = $hasMeters ? max(0, (float) $mEnd - (float) $mStart) : 0.0;
              $initSub   = $hasMeters ? $initUsed * (float) ($j['standard_cost_snapshot'] ?? 0) : 0.0;
              ?>
              <tr data-jasa-row data-snapshot-id="<?= (int) $j['id'] ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($j['standard_cost_snapshot'] ?? 0)) ?>"<?php endif; ?> data-unit="<?= esc((string) $j['unit_code']) ?>">
                <td><strong><?= esc($j['item_name']) ?></strong><br><span class="jfn-caption"><?= esc($j['item_code']) ?> (<?= esc($j['unit_code']) ?>)</span></td>
                <td class="d3-col-110"><input class="form-control form-control-sm meter-start<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter awal <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mStart, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>></td>
                <td class="d3-col-110"><input class="form-control form-control-sm meter-end<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter akhir <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mEnd, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>></td>
                <td class="jfn-num jasa-used"><?= esc($fmtNum($initUsed, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money"><?= esc($fmtRp($j['standard_cost_snapshot'] ?? 0)) ?></td>
                <td class="jfn-num d3-money fw-semibold jasa-sub"><?= esc($fmtRp($initSub)) ?></td><?php endif; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
<?php endif; ?>
<?php if (! $isQcWo): ?>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-bahan-btn">Kembali ke Bahan</button>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-pelaksanaan-btn">Lanjut ke Pelaksanaan</button>
    </div>
  </div>
<?php endif; ?>
</div>
<div class="tab-pane fade" id="wo-tab-pelaksanaan" role="tabpanel" aria-labelledby="wo-tab-pelaksanaan-btn">
<?php if ($isQcWo): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Status WO-QC</h2>
    </div>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO-QC</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'], true)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Target Inspeksi</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_target'])) ?> pcs</div></div></div>
      <?php $displayQcReqs = $qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : []); ?>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Bahan QC</div><div class="fw-semibold"><?= count($displayQcReqs) ?> item</div></div></div>
    </div>
    <?php if ($canInspectNow): ?><p class="jfn-caption mt-3 mb-0">Gunakan tombol Isi Inspeksi WO-QC di atas.</p><?php endif; ?>
  </section>
<?php else: ?>
    <!-- Pelaksanaan -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3">Hasil Pelaksanaan</h2></div>
        <div class="d3-wo-form-grid">
          <div class="d3-wo-field">
            <label class="form-label jfn-label">Qty Target</label>
            <div class="input-group">
              <input class="form-control d3-locked-control" value="<?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?>" disabled aria-disabled="true" tabindex="-1" aria-label="Qty target <?= esc($fmtNum($wo['qty_target'], $woUomDec), 'attr') ?> <?= esc($woUomLower, 'attr') ?>">
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="qty_output">Hasil Jadi Aktual<?php if ($isWaitingQc): ?> <span class="jfn-chip jfn-chip-gray ms-1">Terkunci · Menunggu QC</span><?php endif; ?></label>
            <div class="input-group">
              <?php
              $defOutVal = $old['qty_output'] ?? ($wo['qty_output'] ?: 0); // Hasil jadi aktual diisi Production, bukan diisi target.
              $dispOutVal = $woUom === 'KG' ? $fmtInput((float) $defOutVal) : (string) (int) (float) $defOutVal;
              ?>
              <input class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="qty_output" name="qty_output" type="number" min="0" max="99999999" step="<?= $woUom === 'KG' ? '0.01' : '1' ?>" <?= $woUom === 'KG' ? 'inputmode="decimal"' : 'inputmode="numeric" data-jfn-int="1"' ?> data-wip-gauge-input data-qty-target="<?= esc((string) (float) $wo['qty_target'], 'attr') ?>" data-uom="<?= esc($woUomLower, 'attr') ?>" value="<?= esc($dispOutVal, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs . ($isWaitingQc ? ' aria-describedby="qtyOutputLockNote"' : '') ?>>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
            <?php if ($isWaitingQc): ?><div class="jfn-caption mt-1" id="qtyOutputLockNote">Hasil tercatat dan terkunci selama menunggu QC.</div><?php endif; ?>
            <div class="invalid-feedback d-block d-none" id="qtyOutputErr"></div>
            <div class="form-text text-warning fw-semibold d-none" id="qtyOutputWarn"></div>
          </div>
          <?php if ($woUom === 'KG'): ?>
          <div class="d3-wo-field d3-wo-field--full">
            <?php $gaugePct = (float) $wo['qty_target'] > 0 ? min(100, max(0, (float) ($wo['qty_output'] ?: 0) / (float) $wo['qty_target'] * 100)) : 0; ?>
            <div class="d3-progress" role="progressbar" data-wip-gauge aria-valuenow="<?= esc((string) round($gaugePct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Output terhadap target"><div class="d3-progress-bar" data-wip-gauge-fill style="--d3-progress: <?= esc((string) round($gaugePct, 2), 'attr') ?>%"></div></div>
            <div class="d-flex justify-content-between small mt-1"><span>Output WIP <?= esc($wo['output_item_name'] ?? $wo['level_name']) ?></span><strong data-wip-gauge-label><?= esc($fmtNum($gaugePct, 1)) ?>% dari target</strong></div>
          </div>
          <?php endif; ?>
          <?php $nowWib = nowWib()->format('Y-m-d\TH:i'); ?>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="started_at">Waktu Mulai</label>
            <input class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="started_at" name="started_at" type="datetime-local" value="<?= esc((string) ($old['started_at'] ?? ($wo['started_at'] ? formatDisplayWib((string) $wo['started_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
            <div class="invalid-feedback d-block d-none" id="startedAtErr"></div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="completed_at">Waktu Selesai</label>
            <input class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="completed_at" name="completed_at" type="datetime-local" value="<?= esc((string) ($old['completed_at'] ?? ($wo['completed_at'] ? formatDisplayWib((string) $wo['completed_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
            <div class="invalid-feedback d-block d-none" id="completedAtErr"></div>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="operator_name">Operator</label>
            <input class="form-control<?= $canEditOperator ? '' : ' d3-locked-control' ?>" id="operator_name" name="operator_name" maxlength="120" value="<?= esc((string) ($old['operator_name'] ?? ($wo['operator_name'] ?: ($userName ?? ''))), 'attr') ?>" <?= $canEditOperator ? '' : $lockedAttrs ?>>
            <?php if ($operatorLockReason !== ''): ?><div class="jfn-caption mt-1"><?= esc($operatorLockReason) ?></div><?php endif; ?>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="variance_reason">Alasan Selisih dari Target</label>
            <textarea class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="variance_reason" name="variance_reason" rows="2" maxlength="500" placeholder="Wajib bila hasil jadi tidak sama dengan target, misalnya susut penggorengan atau bumbu tumpah" <?= $canExecute ? '' : $lockedAttrs ?>><?= esc((string) ($old['variance_reason'] ?? ($wo['variance_reason'] ?? ''))) ?></textarea>
            <div class="jfn-caption mt-1">Qty bagus, reject, dan rework ditentukan QC Inspector, bukan diisi di sini.</div>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="execution_notes">Catatan</label>
            <textarea class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="execution_notes" name="execution_notes" rows="2" maxlength="500" <?= $canExecute ? '' : $lockedAttrs ?>><?= esc((string) ($old['execution_notes'] ?? ($wo['execution_notes'] ?? ''))) ?></textarea>
          </div>
        </div>
      </section>
    </div>

<?php endif; ?>
<?php if (! $isQcWo): ?>
  <p class="d3-draft-status mb-2" data-d3-draft-status aria-live="polite"></p>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-utilitas-btn">Kembali ke Utilitas</button>
    <div class="d3-action-bar__group">
      <?php if ($canExecute): ?>
        <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" data-set-submit-action="save_progress">Simpan Progres</button>
        <button type="button" id="btnCompleteWo" class="btn-jfn-primary">Selesaikan WO</button>
      <?php elseif ($canEditOperator): ?>
        <button type="submit" name="submit_action" value="save_operator" class="btn-jfn-primary" data-set-submit-action="save_operator">Simpan Operator</button>
      <?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
        <button type="button" class="btn-jfn-secondary" disabled aria-disabled="true">Menunggu QC Inspector</button>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
</div>
<div class="tab-pane fade" id="wo-tab-qc" role="tabpanel" aria-labelledby="wo-tab-qc-btn">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Status QC</h2></div>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Target</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil Jadi</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Batch</div><div class="fw-semibold"><?php if ($batchNumber !== ''): ?><span class="jfn-doc-pill jfn-doc-batch"><?= esc($batchNumber) ?></span><?php else: ?>Belum mulai<?php endif; ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Qty Bagus QC</div><div class="fw-semibold"><?= esc($fmtNum($qtyGood, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Reject</div><div class="fw-semibold"><?= esc($fmtNum($qtyReject, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Rework</div><div class="fw-semibold"><?= esc($fmtNum($qtyRework, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Selisih dari Target</div><div class="fw-semibold"><?= esc(($varianceQty > 0 ? '+' : '') . $fmtNum($varianceQty, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-12 col-md-6"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Alasan Variansi</div><div class="fw-semibold"><?= esc(trim((string) ($wo['variance_reason'] ?? '')) !== '' ? (string) $wo['variance_reason'] : '-') ?></div></div></div>
    </div>
    <?php $lastInspection = $qcInspections[0] ?? null; ?>
    <?php if ($lastInspection !== null): ?>
      <div class="d3-stat-grid mt-3">
        <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Pemeriksa</div><div class="fw-semibold">QC Inspector</div></div></div>
        <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Diperiksa</div><div class="fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($lastInspection['inspected_at'] ?? null)) ?></div></div></div>
        <div class="col-12 col-md-6"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Catatan QC</div><div class="fw-semibold"><?= esc(trim((string) ($lastInspection['notes'] ?? '')) !== '' ? (string) $lastInspection['notes'] : '-') ?></div></div></div>
      </div>
    <?php elseif (($wo['qc_status'] ?? '') === 'PENDING' && $wo['status'] === 'Completed'): ?>
      <p class="jfn-caption mt-3 mb-0">Menunggu QC Inspector. Belum ada hasil pemeriksaan.</p>
    <?php endif; ?>
    <?php if ($canInspectNow): ?><a class="btn-jfn-primary btn-jfn-sm mt-3" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC' ?></a><?php endif; ?>
  </section>
<?php if (! $isQcWo): ?>
<?php $displayQcReqs = $displayQcReqs ?? ($qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : [])); ?>
<?php if ($isQcWo || $displayQcReqs !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Bahan QC</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">Bahan</th><th scope="col" class="jfn-num">Qty Dibutuhkan</th></tr></thead>
        <tbody>
        <?php if ($displayQcReqs === []): ?><tr><td colspan="2" class="text-center jfn-caption">Bahan QC belum diisi.</td></tr><?php endif; ?>
        <?php foreach ($displayQcReqs as $qr): ?>
          <tr><td><?= esc(($qr['item_code'] ?? '') . ' - ' . ($qr['item_name'] ?? '')) ?></td><td class="jfn-num"><?= esc($fmtNum($qr['qty_required'] ?? 0, 4)) ?> <?= esc($qr['unit_code'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php endif; ?>
<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Pemeriksaan QC</h2></div>
    <div class="jfn-table-wrap"><table class="jfn-table">
      <thead><tr><th scope="col">Waktu</th><th scope="col">Pemeriksaan</th><th scope="col">Hasil</th><th scope="col" class="jfn-num">Diperiksa</th><th scope="col" class="jfn-num">Bagus</th><th scope="col" class="jfn-num">Reject</th><th scope="col" class="jfn-num">Rework</th><th scope="col" class="jfn-num">Berat Sampel Min / Rata Rata</th><th scope="col">Alasan Variansi</th><th scope="col">Catatan QC</th></tr></thead>
      <tbody><?php foreach ($qcInspections as $qci): ?><tr>
        <td><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($qci['inspected_at'] ?? null)) ?></td>
        <td>Ke-<?= esc((string) ($qci['check_sequence'] ?? 1)) ?> <span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
        <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc(($qci['result_status'] ?? '') === 'LULUS' ? 'Lulus QC' : 'Tidak Lulus QC') ?></span></td>
        <td class="jfn-num"><?= esc($fmtNum($qci['qty_inspected'] ?? 0, $woUomDec)) ?></td>
        <td class="jfn-num"><?= esc($fmtNum($qci['qty_good'] ?? 0, $woUomDec)) ?></td>
        <td class="jfn-num"><?= esc($fmtNum($qci['qty_reject'] ?? 0, $woUomDec)) ?></td>
        <td class="jfn-num"><?= esc($fmtNum($qci['qty_rework'] ?? 0, $woUomDec)) ?></td>
        <td class="jfn-num"><?= isset($qci['sample_weight_min_g']) && $qci['sample_weight_min_g'] !== null ? esc($fmtNum($qci['sample_weight_min_g'], 1)) . ' g / ' . esc($fmtNum($qci['sample_weight_avg_g'] ?? 0, 1)) . ' g' : '-' ?></td>
        <td><?= esc(trim((string) ($qci['variance_reason'] ?? '')) !== '' ? (string) $qci['variance_reason'] : '-') ?></td>
        <td><?= esc($qci['notes'] ?? $qci['findings'] ?? '-') ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </section>
<?php endif; ?>
</div>
<?php if (! empty($canViewFinancials)): ?>
<div class="tab-pane fade" id="wo-tab-hpp" role="tabpanel" aria-labelledby="wo-tab-hpp-btn">
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">HPP WO</h2></div>
    <?php
    $hppBahan = 0.0;
    foreach ($rmItems as $hppRm) { $hppBahan += (float) ($hppRm['subtotal_cost'] ?? 0); }
    $hppUtilitas = 0.0;
    foreach ($jasaItems as $hppJasa) {
        $hppUsed = max(0.0, (float) ($hppJasa['meter_end'] ?? 0) - (float) ($hppJasa['meter_start'] ?? 0));
        $hppUtilitas += $hppUsed * (float) ($hppJasa['standard_cost_snapshot'] ?? 0);
    }
    $hppTotal = (float) ($wo['hpp_level_total'] ?? ($hppBahan + $hppUtilitas));
    ?>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Bahan</div><div class="fw-semibold"><?= esc($fmtRp($hppBahan)) ?></div></div></div>
      <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Utilitas</div><div class="fw-semibold"><?= esc($fmtRp($hppUtilitas)) ?></div></div></div>
      <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Level</div><div class="fw-semibold"><?= esc($fmtRp($hppTotal)) ?></div></div></div>
    </div>
  </section>
</div>
<?php endif; ?>
</div>
<?php if (! $isQcWo): ?>
</form>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-draft.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-wo-detail.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>