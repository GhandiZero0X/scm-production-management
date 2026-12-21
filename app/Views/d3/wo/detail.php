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
      <a class="<?= $canDoRelease ? 'btn-jfn-secondary' : 'btn-jfn-primary' ?>" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process' ?></a>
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
    ?>
    <?php if (! $isLocked && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . $sib['id']) ?>" class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $sibState ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $isCurrent ? 'is-current' : '' ?> <?= $isLocked ? 'is-locked' : $sibState ?>" <?= $isLocked ? 'title="Menunggu ' . esc($prevType, 'attr') . ' selesai dan lulus QC"' : '' ?>>
    <?php endif; ?>
      <div class="fw-bold small"><?= esc($sib['wo_type'] . ' - ' . $sib['level_name']) ?></div>
      <div class="jfn-caption"><?= $isLocked ? 'Terkunci &bull; Menunggu ' . esc($prevType) : esc($woStatusLabel((string) $sib['status'], $sibType === 'QC')) . ' | ' . esc($qcStatusLabel((string) $sib['qc_status'], (string) $sib['status'], $sibType === 'QC')) ?></div>
    <?php if (! $isLocked && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
  <?php endforeach; ?>
</div>



<section class="jfn-card mb-3" aria-labelledby="woMasterTitle">
  <div class="jfn-card-header"><h2 class="jfn-h3" id="woMasterTitle">Master Work Order</h2><span class="jfn-chip jfn-chip-blue"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></span></div>
  <div class="d3-stat-grid">
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">No. WO</div><div class="fw-semibold"><?= esc($wo['wo_number']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">No. PRO</div><div class="fw-semibold"><?= esc($wo['pro_number']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Produk</div><div class="fw-semibold"><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Qty Target</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Qty Output</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Operator</div><div class="fw-semibold"><?= esc((string) ($wo['operator_name'] ?: '-')) ?></div></div></div>
  </div>
</section>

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

<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Detail Work Order</h2><span class="jfn-caption">Master di atas, rincian di tab bawah</span></div>
  <ul class="nav nav-tabs" id="woDetailTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active fw-semibold" id="wo-tab-bahan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-bahan" type="button" role="tab" aria-controls="wo-tab-bahan" aria-selected="true">Bahan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-utilitas-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-utilitas" type="button" role="tab" aria-controls="wo-tab-utilitas" aria-selected="false">Utilitas</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-pelaksanaan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-pelaksanaan" type="button" role="tab" aria-controls="wo-tab-pelaksanaan" aria-selected="false">Pelaksanaan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-qc-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-qc" type="button" role="tab" aria-controls="wo-tab-qc" aria-selected="false">Status QC</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-riwayat-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-riwayat" type="button" role="tab" aria-controls="wo-tab-riwayat" aria-selected="false">Riwayat</button></li>
    <?php if (! empty($canViewFinancials)): ?><li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-hpp-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-hpp" type="button" role="tab" aria-controls="wo-tab-hpp" aria-selected="false">HPP</button></li><?php endif; ?>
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
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Consumable WO-QC (API-29)</h2><span class="jfn-caption">Diisi QC Inspector, Production dan PPIC hanya melihat</span></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">Item</th><th scope="col" class="jfn-num">Qty Dibutuhkan</th></tr></thead>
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

<?php else: ?>
  <!-- Bahan Baku Fisik & Sisa Layak Pakai WH-PROD -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h2 class="jfn-h3">Bahan Baku Fisik &amp; Sisa Layak Pakai (WH-PROD)</h2>
        <span class="jfn-caption"><?= ! empty($canViewFinancials) ? 'Sisa layak pakai tetap di WH-PROD sebagai saldo FEFO dan mengurangi HPP' : 'Sisa layak pakai tetap di WH-PROD sebagai saldo FEFO' ?></span>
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
            <th scope="col">Bahan Baku</th>
            <th scope="col" class="jfn-num">Takaran Masak</th>
            <th scope="col" class="jfn-num">Cadangan Rework</th>
            <th scope="col" class="jfn-num">Total Dialokasikan</th>
            <th scope="col" class="jfn-num">Dari Sisa WH-PROD</th>
            <th scope="col" class="jfn-num">Sisa Akhir Layak Pakai</th>
            <th scope="col" class="jfn-num">Terpakai</th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="<?= ! empty($canViewFinancials) ? 8 : 7 ?>" class="text-center jfn-caption"><?= $wo['wo_type'] === 'QC' ? 'Lihat daftar Kebutuhan Consumable WO-QC di bawah.' : 'Tidak ada bahan fisik pada tahap ini.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <?php
          $rmRecipe  = (float) ($rm['qty_recipe'] ?? 0) > 0 ? $rm['qty_recipe'] : $rm['qty_required'];
          $rmReserve = (float) ($rm['qty_reserve'] ?? 0);
          ?>
          <tr data-rm-row data-qty-req="<?= esc((string) ($rm['qty_required'] ?? '0')) ?>" data-qty-reserve="<?= esc((string) $rmReserve, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($rm['standard_cost_snapshot'] ?? '0')) ?>"<?php endif; ?>>
            <td><strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)</td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmRecipe, 2)) ?></td>
            <td class="jfn-num"><?= $rmReserve > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($rmReserve, 2)) . '</span>' : '-' ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_required'], 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_from_wh_prod'], 2)) ?></td>
            <td class="d3-col-165">
              <?php $rmIsInt = in_array(strtoupper(trim((string) ($rm['unit_code'] ?? ''))), ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true); ?>
              <input class="form-control form-control-sm text-end wo-leftover-input" aria-label="Sisa akhir layak pakai <?= esc($rm['item_name'], 'attr') ?>" name="rm[<?= (int) $rm['id'] ?>][qty_leftover]" type="number" min="0" step="<?= $rmIsInt ? '1' : '0.01' ?>" <?= $rmIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> data-max-leftover="<?= esc((string) ($rm['qty_required'] ?? '0.00')) ?>" value="<?= esc($fmtInput($oldRm[$rm['id']]['qty_leftover'] ?? $rm['qty_leftover']), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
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
</div>
<div class="tab-pane fade" id="wo-tab-utilitas" role="tabpanel" aria-labelledby="wo-tab-utilitas-btn">
<?php if ($isQcWo): ?>
<section class="jfn-card mb-3"><div class="jfn-card-header"><h2 class="jfn-h3">Utilitas</h2></div><p class="jfn-caption mb-0">WO-QC tidak memakai jasa utilitas produksi. Kebutuhan consumable QC ada di tab Bahan dan diisi QC Inspector.</p></section>
<?php else: ?>
    <!-- Pemakaian Jasa Utilitas (meter_start & meter_end) -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Pemakaian Jasa Utilitas (Meter Awal &amp; Akhir)</h2>
          <span class="jfn-caption">Meteran kumulatif (Akhir &ge; Awal) &bull; Pemakaian = Akhir - Awal</span>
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
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Harga Std</th>
                <th scope="col" class="jfn-num">Subtotal</th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="<?= ! empty($canViewFinancials) ? 6 : 4 ?>" class="text-center jfn-caption">Tidak ada komponen jasa utilitas pada tahap ini.</td></tr>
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
                <td class="d3-col-110"><input class="form-control form-control-sm meter-start" aria-label="Meter awal <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mStart, 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
                <td class="d3-col-110"><input class="form-control form-control-sm meter-end" aria-label="Meter akhir <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mEnd, 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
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
</div>
<div class="tab-pane fade" id="wo-tab-pelaksanaan" role="tabpanel" aria-labelledby="wo-tab-pelaksanaan-btn">
<?php if ($isQcWo): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Status WO-QC (Hanya Pantau untuk Production &amp; PPIC)</h2>
      <span class="jfn-chip jfn-chip-blue">Form QC: QC Inspector</span>
    </div>
    <div class="d3-stat-grid">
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
    <!-- Realisasi Output & Operator -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3">Realisasi Eksekusi &amp; Operator Production</h2><?php if (! $canExecute): ?><span class="jfn-chip jfn-chip-gray">Hanya Pantau</span><?php endif; ?></div>
        <div class="d3-wo-form-grid">
          <div class="d3-wo-field">
            <label class="form-label jfn-label">Qty Target</label>
            <div class="input-group">
              <input class="form-control" value="<?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?>" readonly>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
          </div>
          <div class="d3-wo-field">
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
          <div class="d3-wo-field d3-wo-field--full">
            <?php $gaugePct = (float) $wo['qty_target'] > 0 ? min(100, max(0, (float) ($wo['qty_output'] ?: 0) / (float) $wo['qty_target'] * 100)) : 0; ?>
            <div class="d3-progress" role="progressbar" data-wip-gauge aria-valuenow="<?= esc((string) round($gaugePct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Output terhadap target"><div class="d3-progress-bar" data-wip-gauge-fill style="--d3-progress: <?= esc((string) round($gaugePct, 2), 'attr') ?>%"></div></div>
            <div class="d-flex justify-content-between small mt-1"><span>Output WIP <?= esc($wo['output_item_name'] ?? $wo['level_name']) ?></span><strong data-wip-gauge-label><?= esc($fmtNum($gaugePct, 1)) ?>% dari target</strong></div>
          </div>
          <?php endif; ?>
          <?php $nowWib = nowWib()->format('Y-m-d\TH:i'); ?>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="started_at">Waktu Mulai</label>
            <input class="form-control" id="started_at" name="started_at" type="datetime-local" value="<?= esc((string) ($old['started_at'] ?? ($wo['started_at'] ? formatDisplayWib((string) $wo['started_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
            <div class="invalid-feedback d-block d-none" id="startedAtErr"></div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="completed_at">Waktu Selesai</label>
            <input class="form-control" id="completed_at" name="completed_at" type="datetime-local" value="<?= esc((string) ($old['completed_at'] ?? ($wo['completed_at'] ? formatDisplayWib((string) $wo['completed_at'], 'Y-m-d\TH:i', $nowWib) : $nowWib)), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
            <div class="invalid-feedback d-block d-none" id="completedAtErr"></div>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="operator_name">Operator Pelaksana</label>
            <input class="form-control" id="operator_name" name="operator_name" maxlength="120" value="<?= esc((string) ($old['operator_name'] ?? ($wo['operator_name'] ?: ($userName ?? ''))), 'attr') ?>" <?= $canExecute ? '' : 'readonly' ?>>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="execution_notes">Catatan Eksekusi / Perbaikan</label>
            <textarea class="form-control" id="execution_notes" name="execution_notes" rows="2" maxlength="500" <?= $canExecute ? '' : 'readonly' ?>><?= esc((string) ($old['execution_notes'] ?? ($wo['execution_notes'] ?? ''))) ?></textarea>
          </div>
        </div>
      </section>
    </div>

<?php endif; ?>
</div>
<div class="tab-pane fade" id="wo-tab-qc" role="tabpanel" aria-labelledby="wo-tab-qc-btn">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Status QC</h2><span class="jfn-chip jfn-chip-blue">Diisi QC Inspector</span></div>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Target</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Output</div><div class="fw-semibold"><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec)) ?> <?= esc($woUomLower) ?></div></div></div>
    </div>
    <p class="jfn-caption mt-3 mb-0">Production dan PPIC hanya melihat status dan hasil QC. Parameter inspeksi, catatan temuan, dan keputusan lulus atau tidak lulus diisi QC Inspector.</p>
    <?php if ($canInspectNow): ?><a class="btn-jfn-primary btn-jfn-sm mt-3" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>"><?= $isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process' ?></a><?php endif; ?>
  </section>
<?php if (! $isQcWo): ?>
<?php $displayQcReqs = $displayQcReqs ?? ($qcReqs !== [] ? $qcReqs : ($isQcWo ? $rmItems : [])); ?>
<?php if ($isQcWo || $displayQcReqs !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Consumable WO-QC (API-29)</h2><span class="jfn-caption">Diisi QC Inspector, Production dan PPIC hanya melihat</span></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">Item</th><th scope="col" class="jfn-num">Qty Dibutuhkan</th></tr></thead>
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

<?php endif; ?>
</div>
<div class="tab-pane fade" id="wo-tab-riwayat" role="tabpanel" aria-labelledby="wo-tab-riwayat-btn">
<?php if ($woBatches !== []): ?>
<!-- Info Batch Sisa WH-PROD (Tampilkan Expired Date & Blokir Expired) -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Saldo Batch Item WO Ini di WH-PROD (FEFO)</h2>
    <span class="jfn-caption">Bahan berstatus EXPIRED diblokir otomatis dari pemakaian produksi.</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">Item</th><th scope="col">Batch</th><th scope="col">Tgl Kedaluwarsa</th><th scope="col">Status Umur</th><th scope="col" class="jfn-num">Saldo</th></tr></thead>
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

<?= view('d3/wo/_history', ['qcInspections' => $qcInspections, 'wo' => $wo, 'isQcWo' => $isQcWo]) ?>
</div>

<?php if (! empty($canViewFinancials)): ?>
<div class="tab-pane fade" id="wo-tab-hpp" role="tabpanel" aria-labelledby="wo-tab-hpp-btn">
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">HPP Work Order</h2><span class="jfn-chip jfn-chip-gold">Khusus PPIC</span></div>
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
    <p class="jfn-caption mt-3 mb-0">Harga standar snapshot dan subtotal per komponen ada di tab Bahan dan Utilitas untuk PPIC.</p>
  </section>
</div>
<?php endif; ?>
</div>
<?php if (! $isQcWo): ?>
    <?php if ($canExecute): ?>
      <p class="d3-draft-status mb-2" data-d3-draft-status aria-live="polite"></p>
      <div class="d3-action-bar">
        <?php if ($wo['wo_type'] !== 'QC' && in_array($wo['status'], ['In Progress', 'Rework'], true)): ?>
          <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm">+ Ajukan SPBB Lanjutan</a>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
        <div class="d3-action-bar__group">
          <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" data-set-submit-action="save_progress">Simpan Progres</button>
          <button type="button" id="btnCompleteWo" class="btn-jfn-primary">Selesaikan WO (Kirim ke QC)</button>
        </div>
      </div>
    <?php endif; ?>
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