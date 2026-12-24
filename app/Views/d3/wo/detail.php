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
$qcItems       = $detail['qc_items'] ?? [];
$jasaItems     = $detail['jasa_items'] ?? [];
$spbbDocs      = $detail['spbb_documents'] ?? [];
$whProdBatches = $detail['wh_prod_batches'] ?? [];
$qcInspections = $detail['qc_inspections'] ?? [];
$canRelease    = ! empty($detail['can_release']);
$canExecuteSequence = array_key_exists('can_execute_sequence', $detail) ? ! empty($detail['can_execute_sequence']) : true;
$hasUnpostedSpbbAwal = ! empty($detail['has_unposted_spbb_awal']);
$canProductionManage = ! empty($canManage);
$canQcInspect  = ! empty($canQcInspect);
$canExecute    = $canProductionManage && in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true) && $canExecuteSequence && (! $hasUnpostedSpbbAwal || $wo['status'] === 'Rework');
$canDoRelease  = $canProductionManage && in_array($wo['status'], ['Draft', 'Pending Material'], true);
// Nama operator otomatis diambil dari akun staf produksi yang mengerjakan WO (selalu terkunci).
$canEditOperator = false;
$operatorLockReason = '';
$isWaitingQc   = $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING';
$lockedAttrs   = 'disabled aria-disabled="true" tabindex="-1"';
$inspectionReady = ! empty($detail['inspection_ready']);
$canInspectNow = $canQcInspect && $inspectionReady;
$displayStatus = (string) ($wo['display_status'] ?? '');
$batchNumber = trim((string) ($wo['batch_number'] ?? ''));
$canRequestSpbbLanjutan = ! empty($detail['can_request_spbb_lanjutan']);
$woStatusLabel = static fn (string $status): string => match ($status) {
    'Draft'            => 'Belum Dirilis',
    'Pending Material' => 'Menunggu Bahan',
    'Released'         => 'Siap Dikerjakan',
    'In Progress'      => 'Sedang Dikerjakan',
    'Rework'           => 'Rework',
    'Completed'        => 'Selesai',
    default            => $status,
};
$qcStatusLabel = static function (string $status, string $woStatus = ''): string {
    if ($status === 'PENDING') {
        $readyForQc = $woStatus === 'Completed';
        return $readyForQc ? 'Menunggu QC' : 'Belum Diperiksa';
    }
    return match ($status) {
        'LULUS'       => 'Lulus QC',
        'TIDAK_LULUS' => 'Tidak Lulus QC',
        default       => $status,
    };
};
$qcChipClass = static function (string $status, string $woStatus = ''): string {
    if ($status === 'LULUS') {
        return 'jfn-chip-green';
    }
    if ($status === 'TIDAK_LULUS') {
        return 'jfn-chip-red';
    }
    $readyForQc = $woStatus === 'Completed';
    return $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray';
};
$old           = is_array($old ?? null) ? $old : [];
$oldJasa       = is_array($old['jasa'] ?? null) ? $old['jasa'] : [];
$oldRm         = is_array($old['rm'] ?? null) ? $old['rm'] : [];
$woItemIds     = [];
$woItemCodes   = [];
foreach (array_merge($rmItems, $jasaItems) as $woItem) {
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
<?php
$woBadgeText = $displayStatus !== '' ? $displayStatus : $woStatusLabel((string) $wo['status']);
$qcBadgeText = $qcStatusLabel((string) $wo['qc_status'], (string) $wo['status']);
$metaOperator = (string) ($wo['operator_name'] ?: '-');
if ($canProductionManage && ! empty($userName) && ($metaOperator === '-' || $metaOperator === (string) session()->get('username'))) {
    $metaOperator = (string) $userName;
}
?>
<!-- Header Bar (selaras pola detail Retur & PRO) -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="d-inline-flex align-items-center gap-1 text-decoration-none text-muted small fw-medium mb-2" href="<?= site_url('production/work-orders') ?>">
      &larr; Kembali ke Daftar WO
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-mono fw-bold px-3 py-1 rounded" style="background: #FEF3C7; color: #92400E; font-size: 1.15rem; border: 1px solid #FDE68A;">
        <?= esc($wo['wo_number']) ?>
      </span>
      <span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woBadgeText) ?></span>
      <?php if (! $isWaitingQc && $woBadgeText !== $qcBadgeText): ?>
        <span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status']) ?>"><?= esc($qcBadgeText) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($canDoRelease || $canInspectNow): ?>
    <div class="jfn-page-actions">
      <?php if ($canDoRelease): ?>
        <form method="post" action="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '/release-all') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Rilis SPBB?" data-confirm-msg="SPBB L1, L2, dan L3 akan dikirim ke gudang untuk disiapkan. WO yang bahannya kurang tetap menunggu bahan." data-confirm-ok="Ya, Rilis" data-confirm-variant="primary">
          <?= csrf_field() ?>
          <button type="submit" class="btn-jfn-primary">Rilis SPBB</button>
        </form>
      <?php endif; ?>
      <?php if ($canInspectNow): ?>
        <a class="<?= $canDoRelease ? 'btn-jfn-secondary' : 'btn-jfn-primary' ?>" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>">Isi QC</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<!-- 2-Card Header Grid -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0">Informasi Header WO</h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label">No. PRO Acuan</div>
          <div class="jfn-kv-value">
            <?php if ($canView ?? false): ?>
              <a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a>
            <?php else: ?>
              <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['pro_number']) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Nomor Batch</div>
          <div class="jfn-kv-value">
            <?php if ($batchNumber !== ''): ?>
              <span class="jfn-doc-pill jfn-doc-batch"><?= esc($batchNumber) ?></span>
            <?php else: ?>
              <span class="text-muted">Belum mulai</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Produk</div>
          <div class="jfn-kv-value fw-semibold"><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Operator</div>
          <div class="jfn-kv-value fw-semibold"><?= esc($metaOperator) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Target Produksi</div>
          <div class="jfn-kv-value fw-semibold">
            <?= esc($fmtNum($wo['qty_target'], $woUomDec) . ' ' . $woUomLower) ?>
            <?php if (! empty($wo['output_item_name']) && $woUom === 'KG'): ?>
              <span class="text-muted fw-normal small">(<?= esc($wo['output_item_name']) ?>)</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Hasil Produksi</div>
          <div class="jfn-kv-value fw-semibold"><?= esc($fmtNum($wo['qty_output'] ?? 0, $woUomDec) . ' ' . $woUomLower) ?></div>
        </div>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0">Status &amp; Waktu WO</h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label">Tahap WO</div>
          <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-blue"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Status / QC</div>
          <div class="jfn-kv-value d-flex flex-wrap gap-1">
            <span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($woBadgeText) ?></span>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Dibuat Pada</div>
          <div class="jfn-kv-value fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label">Mulai Dikerjakan</div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($wo['started_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['started_at'])) : '-' ?></div>
        </div>
        <div class="col-12">
          <div class="jfn-kv-label">Selesai Dikerjakan</div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($wo['completed_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) : '-' ?></div>
        </div>
      </div>
    </section>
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
  <?php
  $visibleSiblings = $siblings;
  foreach ($visibleSiblings as $sibIdx => $sib):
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
      <?php
      $sibStatusText = (string) ($sib['display_status'] ?? $woStatusLabel((string) $sib['status']));
      $sibQcText = (string) $qcStatusLabel((string) $sib['qc_status'], (string) $sib['status']);
      $sibCaption = $isLocked
          ? 'Terkunci &bull; Menunggu ' . esc($prevType)
          : (str_contains($sibStatusText, 'Menunggu QC') && $sibQcText === 'Menunggu QC'
              ? esc($sibStatusText)
              : esc($sibStatusText) . ' | ' . esc($sibQcText));
      ?>
      <div class="jfn-caption"><?= $sibCaption ?></div>
    <?php if (! $isLocked && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
    <?php if ($sibIdx < count($visibleSiblings) - 1): ?>
      <div class="wo-step-arrow <?= $sibDone ? 'is-done' : '' ?>" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
</div>



<?php if ($wo['status'] === 'Rework'): ?>
  <?php
  $lastFail = null;
  foreach ($qcInspections as $qciItem) {
      if ((string) ($qciItem['result_status'] ?? '') === 'TIDAK_LULUS') {
          $lastFail = $qciItem;
          break;
      }
  }
  $lastFailNote = trim((string) ($lastFail['notes'] ?? $lastFail['findings'] ?? ''));
  $lastFailParams = [];
  foreach (($lastFail['details'] ?? []) as $qcd) {
      $dPass = $qcd['is_passed'] ?? null;
      $dNote = trim((string) ($qcd['notes'] ?? ''));
      $isFailParam = ($dPass === false || $dPass === 'f' || $dPass === 0 || $dPass === '0');
      if ($isFailParam || $dNote !== '') {
          $lastFailParams[] = [
              'name'   => trim((string) ($qcd['parameter_name'] ?? $qcd['parameter_code'] ?? 'Parameter')),
              'label'  => trim((string) ($qcd['result_label'] ?? '')),
              'failed' => $isFailParam,
              'note'   => $dNote,
          ];
      }
  }
  ?>
  <section class="d3-rework-card mb-3" role="alert">
    <div class="d3-rework-card__header">
      <div class="d3-rework-card__title-wrap">
        <span class="d3-rework-card__icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </span>
        <div>
          <h2 class="d3-rework-card__title">Perlu Diperbaiki</h2>
          <p class="d3-rework-card__subtitle">Gunakan bahan cadangan dari SPBB awal (bila kurang, ajukan SPBB tambahan). Setelah selesai, klik <strong>Selesaikan WO</strong> di tab Pelaksanaan.</p>
        </div>
      </div>
      <?php if ($lastFail !== null && ! empty($lastFail['inspection_number'])): ?>
        <div class="d3-rework-card__ref">
          <span class="jfn-caption">Pemeriksaan ke-<?= esc((string) ($lastFail['check_sequence'] ?? 1)) ?></span>
          <span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $lastFail['inspection_number']) ?></span>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($lastFailNote !== '' || $lastFailParams !== []): ?>
      <div class="d3-rework-card__body">
        <?php if ($lastFailNote !== ''): ?>
          <div class="d3-rework-section">
            <div class="d3-rework-section__label">Catatan Temuan QC</div>
            <div class="d3-rework-quote"><?= esc($lastFailNote) ?></div>
          </div>
        <?php endif; ?>
        <?php if ($lastFailParams !== []): ?>
          <div class="d3-rework-section">
            <div class="d3-rework-section__label">Parameter Pemeriksaan</div>
            <div class="d3-rework-params">
              <?php foreach ($lastFailParams as $fp): ?>
                <div class="d3-rework-param-row">
                  <div class="d3-rework-param-row__name">
                    <strong><?= esc($fp['name']) ?></strong>
                    <?php if ($fp['label'] !== ''): ?>
                      <span class="jfn-chip <?= $fp['failed'] ? 'jfn-chip-red' : 'jfn-chip-green' ?>"><?= esc($fp['label']) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if ($fp['note'] !== ''): ?>
                    <div class="d3-rework-param-row__note"><?= esc($fp['note']) ?></div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($canDoRelease && ! $canRelease): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. WO ini belum bisa dirilis.</span>
  </div>
<?php elseif ($canDoRelease && ($wo['wo_type'] ?? '') === 'L1'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>L1 bisa langsung dirilis.</strong> L1 yang lulus QC membuka L2.</span>
  </div>
<?php elseif (! $canExecuteSequence && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Langkah berikutnya:</strong> menunggu tahap sebelumnya lulus QC. Bahan sudah bisa disiapkan gudang, pengerjaan belum bisa dimulai.</span>
  </div>
<?php elseif ($hasUnpostedSpbbAwal && in_array($wo['status'], ['Released', 'In Progress'], true)): ?>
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

<?php $defaultTab = ($wo['status'] ?? '') === 'Completed' ? 'qc' : 'bahan'; ?>
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rincian WO</h2></div>
  <ul class="nav nav-tabs" id="woDetailTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'bahan' ? ' active' : '' ?> fw-semibold" id="wo-tab-bahan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-bahan" type="button" role="tab" aria-controls="wo-tab-bahan" aria-selected="<?= $defaultTab === 'bahan' ? 'true' : 'false' ?>">Bahan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-utilitas-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-utilitas" type="button" role="tab" aria-controls="wo-tab-utilitas" aria-selected="false">Utilitas</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-pelaksanaan-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-pelaksanaan" type="button" role="tab" aria-controls="wo-tab-pelaksanaan" aria-selected="false">Pelaksanaan</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link<?= $defaultTab === 'qc' ? ' active' : '' ?> fw-semibold" id="wo-tab-qc-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-qc" type="button" role="tab" aria-controls="wo-tab-qc" aria-selected="<?= $defaultTab === 'qc' ? 'true' : 'false' ?>">Status QC</button></li>
    <?php if (! empty($canViewFinancials)): ?><li class="nav-item" role="presentation"><button class="nav-link fw-semibold" id="wo-tab-hpp-btn" data-bs-toggle="tab" data-bs-target="#wo-tab-hpp" type="button" role="tab" aria-controls="wo-tab-hpp" aria-selected="false">HPP</button></li><?php endif; ?>
    <?php if ($canView ?? false): ?><li class="nav-item ms-auto"><a class="nav-link fw-semibold" href="<?= site_url('production/orders/' . (int) $wo['pro_id'] . '#riwayat-pro') ?>">Riwayat PRO</a></li><?php endif; ?>
  </ul>
</section>
<form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/execute') ?>" id="woExecuteForm" class="<?= $canExecute ? '' : 'ppic-readonly-mode' ?>" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-wo-id="<?= (int) $wo['id'] ?>" data-can-execute="<?= $canExecute ? 'true' : 'false' ?>" data-csrf-name="<?= esc(csrf_token(), 'attr') ?>" data-has-old="<?= $old === [] ? '0' : '1' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="submit_action" id="woSubmitAction" value="<?= esc((string) ($old['submit_action'] ?? 'save_progress'), 'attr') ?>">

<div class="tab-content" id="woDetailTabContent">
<div class="tab-pane fade<?= $defaultTab === 'bahan' ? ' show active' : '' ?>" id="wo-tab-bahan" role="tabpanel" aria-labelledby="wo-tab-bahan-btn">
  <!-- Bahan dan sisa -->
  <section class="jfn-card mb-3">
    <div class="jfn-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h2 class="jfn-h3">Bahan Baku dan Sisa WH-PROD</h2>
        <span class="jfn-caption">Isi jumlah bahan yang terpakai. Sisa akhir dihitung otomatis dan tetap di WH-PROD.</span>
      </div>
      <?php if ($canExecute && $rmItems !== [] && $wo['status'] === 'Rework'): ?>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" id="btnUseAllReserve">Pakai Semua Alokasi</button>
        </div>
      <?php endif; ?>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table d3-wo-material-table">
        <thead>
          <tr>
            <th scope="col">Bahan Baku</th>
            <th scope="col" class="d3-col-center">Takaran Masak</th>
            <th scope="col" class="d3-col-center">Cadangan Awal</th>
            <th scope="col" class="d3-col-center">Cadangan Terpakai</th>
            <th scope="col" class="d3-col-center">Cadangan Sisa</th>
            <th scope="col" class="d3-col-center">Total Dialokasikan</th>
            <th scope="col" class="d3-col-center">Terpakai</th>
            <th scope="col" class="d3-col-center">Sisa Akhir</th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="<?= ! empty($canViewFinancials) ? 9 : 8 ?>" class="text-center jfn-caption">Tidak ada bahan pada tahap ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <?php
          $rmRecipe  = (float) ($rm['qty_recipe'] ?? 0) > 0 ? $rm['qty_recipe'] : $rm['qty_required'];
          $rmReserve = (float) ($rm['qty_reserve'] ?? 0);
          $rmMaxAlloc = (string) ($rm['qty_allocation'] ?? $rm['qty_required'] ?? '0.00');
          ?>
          <tr data-rm-row data-qty-req="<?= esc($rmMaxAlloc, 'attr') ?>" data-qty-recipe="<?= esc((string) (float) $rmRecipe, 'attr') ?>" data-qty-consumed="<?= esc((string) ($rm['qty_consumed'] ?? '0'), 'attr') ?>" data-qty-reserve="<?= esc((string) $rmReserve, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($rm['standard_cost_snapshot'] ?? '0')) ?>"<?php endif; ?>>
            <?php
            $rmRecorded = (float) ($rm['qty_consumed'] ?? 0) > 0 || (float) ($rm['qty_leftover'] ?? 0) > 0 || (float) ($rm['qty_reserve_used'] ?? 0) > 0 || ($wo['status'] ?? '') === 'Completed';
            $rmCurVal = isset($oldRm[$rm['id']]['qty_consumed']) ? (float) $oldRm[$rm['id']]['qty_consumed'] : ($rmRecorded ? (float) $rm['qty_consumed'] : (float) $rmRecipe);
            $rmDiff = $rmRecorded ? ($rmCurVal - (float) $rmRecipe) : 0.0;
            $rmReasonVal = (string) ($oldRm[$rm['id']]['variance_reason'] ?? ($rm['variance_reason'] ?? ''));
            $rmShowReason = ($rmRecorded && abs($rmDiff) > 0.0001) || $rmReasonVal !== '';
            $rmReasonBadge = $rmDiff > 0.0001 ? 'Melebihi standar BOM' : ($rmDiff < -0.0001 ? 'Kurang dari standar BOM' : 'Catatan selisih');
            ?>
            <td>
              <strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)
              <div class="mt-1 rm-variance-wrap<?= $rmShowReason ? '' : ' d-none' ?>">
                <label class="d-block small fw-semibold rm-variance-label <?= $rmDiff > 0.0001 ? 'text-danger' : 'text-warning' ?>" for="rm-reason-<?= (int) $rm['id'] ?>"><?= esc($rmReasonBadge) ?></label>
                <input id="rm-reason-<?= (int) $rm['id'] ?>" class="form-control form-control-sm mt-1 rm-variance-input<?= $canExecute ? '' : ' d3-locked-control' ?>" name="rm[<?= (int) $rm['id'] ?>][variance_reason]" type="text" maxlength="500" placeholder="Jelaskan alasan pemakaian melebihi/kurang dari BOM" value="<?= esc($rmReasonVal, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
              </div>
            </td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmRecipe, 2)) ?></td>
            <?php $rmReserveUsed = (float) ($rm['qty_reserve_used'] ?? 0); $rmReserveLeft = max(0.0, $rmReserve - $rmReserveUsed); ?>
            <td class="jfn-num"><?= $rmReserve > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($rmReserve, 2)) . '</span>' : '-' ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rmReserveUsed, 2)) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtNum($rmReserveLeft, 2)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rmMaxAlloc, 2)) ?></td>
            <td class="jfn-num d3-col-150">
              <?php $rmIsInt = in_array(strtoupper(trim((string) ($rm['unit_code'] ?? ''))), ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true); ?>
              <input class="form-control form-control-sm text-end wo-consumed-input<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Jumlah terpakai <?= esc($rm['item_name'], 'attr') ?>" name="rm[<?= (int) $rm['id'] ?>][qty_consumed]" type="number" min="0" max="<?= esc($rmMaxAlloc, 'attr') ?>" step="<?= $rmIsInt ? '1' : '0.01' ?>" <?= $rmIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> data-max-consumed="<?= esc($rmMaxAlloc, 'attr') ?>" placeholder="Belum diisi" value="<?= esc(isset($oldRm[$rm['id']]['qty_consumed']) ? $fmtInput($oldRm[$rm['id']]['qty_consumed']) : ($rmRecorded ? $fmtInput($rm['qty_consumed']) : ''), 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
              <div class="invalid-feedback d-block d-none rm-consumed-err"></div>
            </td>
            <td class="jfn-num fw-semibold rm-leftover"><?= esc($fmtNum($rm['qty_leftover'] ?? 0, 4)) ?></td>
            <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold rm-sub"><?= esc($fmtRp($rm['subtotal_cost'] ?? 0)) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  </section>
<?php if ($qcItems !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3">Perlengkapan QC</h2>
        <span class="jfn-caption">Takaran standar dan cadangan tetap. Jumlah terpakai dicatat otomatis saat pemeriksaan QC.</span>
      </div>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table d3-wo-material-table">
        <thead>
          <tr>
            <th scope="col">Perlengkapan QC</th>
            <th scope="col" class="d3-col-center">Dasar Takaran</th>
            <th scope="col" class="d3-col-center">Standar</th>
            <th scope="col" class="d3-col-center">Cadangan Awal</th>
            <th scope="col" class="d3-col-center">Cadangan Sisa</th>
            <th scope="col" class="d3-col-center">Terpakai</th>
            <th scope="col" class="d3-col-center">Sisa Alokasi</th>
            <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($qcItems as $qcItem): ?>
          <tr>
            <td><strong><?= esc($qcItem['item_code']) ?></strong> - <?= esc($qcItem['item_name']) ?> (<?= esc($qcItem['unit_code']) ?>)</td>
            <td class="d3-col-center"><?= esc($qcItem['usage_basis_label'] ?? '-') ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_standard'] ?? $qcItem['qty_recipe'] ?? 0, 4)) ?></td>
            <td class="d3-col-center"><?= (float) ($qcItem['qty_reserve_initial'] ?? $qcItem['qty_reserve'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtNum($qcItem['qty_reserve_initial'] ?? $qcItem['qty_reserve'], 4)) . '</span>' : '-' ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_reserve_remaining'] ?? 0, 4)) ?></td>
            <td class="d3-col-center"><?= esc($fmtNum($qcItem['qty_consumed'] ?? 0, 4)) ?></td>
            <td class="d3-col-center fw-semibold"><?= esc($fmtNum($qcItem['qty_allocation_remaining'] ?? $qcItem['qty_leftover'] ?? 0, 4)) ?></td>
            <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold"><?= esc($fmtRp($qcItem['subtotal_cost'] ?? 0)) ?></td><?php endif; ?>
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
    <span class="jfn-caption">Bahan kedaluwarsa tidak bisa dipakai. Saldo langsung berkurang sebesar bahan terpakai saat WO diselesaikan.</span>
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

  <div class="d3-action-bar">
    <?php if ($canRequestSpbbLanjutan && $canProductionManage): ?>
      <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm">+ Ajukan SPBB Lanjutan</a>
    <?php elseif (in_array($wo['status'], ['In Progress', 'Rework'], true) && $canProductionManage): ?>
      <span class="jfn-caption">SPBB Lanjutan tersedia bila cadangan WH-PROD habis.</span>
    <?php else: ?>
      <span></span>
    <?php endif; ?>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-utilitas-btn">Lanjut ke Utilitas</button>
    </div>
  </div>
</div>
<div class="tab-pane fade" id="wo-tab-utilitas" role="tabpanel" aria-labelledby="wo-tab-utilitas-btn">
    <!-- Utilitas -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Pemakaian Utilitas</h2>
          <span class="jfn-caption">Meter akhir tidak boleh lebih kecil dari meter awal.</span>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table d3-meter-table">
            <thead>
              <tr>
                <th scope="col">Utilitas</th>
                <th scope="col" class="jfn-num">Standar BOM</th>
                <th scope="col" class="jfn-num">Meter Awal</th>
                <th scope="col" class="jfn-num">Meter Akhir</th>
                <th scope="col" class="jfn-num">Pemakaian</th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Harga Standar</th>
                <th scope="col" class="jfn-num">Subtotal</th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="<?= ! empty($canViewFinancials) ? 7 : 5 ?>" class="text-center jfn-caption">Tidak ada utilitas pada tahap ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($jasaItems as $j): ?>
              <?php
              $mStart = $fmtInput($oldJasa[$j['id']]['meter_start'] ?? ($j['meter_start'] ?? ($j['suggested_meter_start'] ?? '')));
              $mEnd   = $fmtInput($oldJasa[$j['id']]['meter_end'] ?? ($j['meter_end'] ?? ''));
              $hasMeters = $mStart !== '' && $mStart !== null && $mEnd !== '' && $mEnd !== null;
              $initUsed  = $hasMeters ? max(0, (float) $mEnd - (float) $mStart) : 0.0;
              $jExpected = max(0.0, (float) ($j['qty_required'] ?? 0));
              $jReasonVal = (string) ($oldJasa[$j['id']]['variance_reason'] ?? ($j['variance_reason'] ?? ''));
              $jOver = $hasMeters && $jExpected > 0 && $initUsed > ($jExpected + 0.0001);
              $initSub   = $hasMeters ? $initUsed * (float) ($j['standard_cost_snapshot'] ?? 0) : 0.0;
              ?>
              <tr data-jasa-row data-snapshot-id="<?= (int) $j['id'] ?>" data-expected="<?= esc((string) $jExpected, 'attr') ?>"<?php if (! empty($canViewFinancials)): ?> data-std-cost="<?= esc((string) ($j['standard_cost_snapshot'] ?? 0)) ?>"<?php endif; ?> data-unit="<?= esc((string) $j['unit_code']) ?>">
                <td>
                  <strong><?= esc($j['item_name']) ?></strong><br><span class="jfn-caption"><?= esc($j['item_code']) ?> (<?= esc($j['unit_code']) ?>)</span>
                  <div class="mt-1 jasa-variance-wrap<?= ($jOver || $jReasonVal !== '') ? '' : ' d-none' ?>">
                    <label class="d-block small fw-semibold text-danger" for="jasa-reason-<?= (int) $j['id'] ?>">Melebihi standar BOM</label>
                    <input id="jasa-reason-<?= (int) $j['id'] ?>" class="form-control form-control-sm mt-1 jasa-variance-input<?= $canExecute ? '' : ' d3-locked-control' ?>" name="jasa[<?= (int) $j['id'] ?>][variance_reason]" type="text" maxlength="500" placeholder="Jelaskan alasan pemakaian melebihi standar BOM" value="<?= esc($jReasonVal, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>>
                  </div>
                </td>
                <td class="jfn-num fw-semibold"><?= esc($fmtNum($jExpected, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <td class="d3-col-110"><input class="form-control form-control-sm text-end meter-start<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter awal <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mStart, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>></td>
                <td class="d3-col-110"><input class="form-control form-control-sm text-end meter-end<?= $canExecute ? '' : ' d3-locked-control' ?>" aria-label="Meter akhir <?= esc($j['item_name'], 'attr') ?>" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.01" data-d3-decimals="2" value="<?= esc((string) $mEnd, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs ?>></td>
                <td class="jfn-num jasa-used<?= $jOver ? ' text-danger fw-bold' : '' ?>"><?= esc($fmtNum($initUsed, 2)) ?> <?= esc($j['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money"><?= esc($fmtRp($j['standard_cost_snapshot'] ?? 0)) ?></td>
                <td class="jfn-num d3-money fw-semibold jasa-sub"><?= esc($fmtRp($initSub)) ?></td><?php endif; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-bahan-btn">Kembali ke Bahan</button>
    <div class="d3-action-bar__group">
      <button type="button" class="btn-jfn-primary" data-wo-tab-target="#wo-tab-pelaksanaan-btn">Lanjut ke Pelaksanaan</button>
    </div>
  </div>
</div>
<div class="tab-pane fade" id="wo-tab-pelaksanaan" role="tabpanel" aria-labelledby="wo-tab-pelaksanaan-btn">
    <!-- Pelaksanaan -->
    <div class="col-12">
      <section class="jfn-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3">Hasil Pelaksanaan</h2></div>
        <div class="d3-wo-form-grid">
          <div class="d3-wo-field">
            <label class="form-label jfn-label">Target</label>
            <div class="input-group">
              <input class="form-control text-end d3-locked-control" value="<?= esc($fmtNum($wo['qty_target'], $woUomDec)) ?>" disabled aria-disabled="true" tabindex="-1" aria-label="Target <?= esc($fmtNum($wo['qty_target'], $woUomDec), 'attr') ?> <?= esc($woUomLower, 'attr') ?>">
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
          </div>
          <div class="d3-wo-field">
            <label class="form-label jfn-label" for="qty_output">Hasil Produksi<?php if ($isWaitingQc): ?> <span class="jfn-chip jfn-chip-gray ms-1">Sedang Diperiksa QC</span><?php endif; ?></label>
            <div class="input-group">
              <?php
              $defOutVal = $old['qty_output'] ?? ($wo['qty_output'] ?: 0); // Hasil jadi aktual diisi Production, bukan diisi target.
              $dispOutVal = $woUom === 'KG' ? $fmtInput((float) $defOutVal) : (string) (int) (float) $defOutVal;
              $woTargetFloat = (float) ($wo['qty_target'] ?? 0);
              $maxQtyOut = $woTargetFloat > 0
                  ? ($woUom === 'KG' ? round($woTargetFloat * 2, 2) : (int) ceil($woTargetFloat * 2))
                  : ($woUom === 'KG' ? 10000 : 100000);
              $maxQtyOutMsg = $woTargetFloat > 0
                  ? 'Hasil produksi terlalu besar dari target (' . $fmtNum($wo['qty_target'], $woUomDec) . ' ' . $woUomLower . '). Maksimal ' . $fmtNum($maxQtyOut, $woUomDec) . ' ' . $woUomLower . '.'
                  : 'Jumlah hasil produksi terlalu besar. Periksa kembali angka yang diketik.';
              ?>
              <input class="form-control text-end<?= $canExecute ? '' : ' d3-locked-control' ?>" id="qty_output" name="qty_output" type="number" min="0" max="<?= esc((string) $maxQtyOut, 'attr') ?>" step="<?= $woUom === 'KG' ? '0.01' : '1' ?>" <?= $woUom === 'KG' ? 'inputmode="decimal"' : 'inputmode="numeric" data-jfn-int="1"' ?> data-wip-gauge-input data-qty-target="<?= esc((string) $woTargetFloat, 'attr') ?>" data-qty-max="<?= esc((string) $maxQtyOut, 'attr') ?>" data-d3-message="<?= esc($maxQtyOutMsg, 'attr') ?>" data-uom="<?= esc($woUomLower, 'attr') ?>" value="<?= esc($dispOutVal, 'attr') ?>" <?= $canExecute ? '' : $lockedAttrs . ($isWaitingQc ? ' aria-describedby="qtyOutputLockNote"' : '') ?>>
              <span class="input-group-text"><?= esc($woUomLower) ?></span>
            </div>
            <?php if ($isWaitingQc): ?><div class="jfn-caption mt-1" id="qtyOutputLockNote">Hasil sudah tersimpan dan tidak bisa diubah selama diperiksa QC.</div><?php endif; ?>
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
            <?php
            $dispOperator = (string) ($wo['operator_name'] ?: '');
            if ($dispOperator === '' && $canProductionManage) {
                $dispOperator = (string) ($userName ?? '');
            } elseif ($canProductionManage && ! empty($userName) && $dispOperator === (string) session()->get('username')) {
                $dispOperator = (string) $userName;
            }
            ?>
            <input class="form-control d3-locked-control" id="operator_name" name="operator_name" maxlength="120" value="<?= esc($dispOperator, 'attr') ?>" <?= $lockedAttrs ?>>
          </div>
          <div class="d3-wo-field d3-wo-field--full">
            <label class="form-label jfn-label" for="execution_notes">Catatan</label>
            <textarea class="form-control<?= $canExecute ? '' : ' d3-locked-control' ?>" id="execution_notes" name="execution_notes" rows="2" maxlength="500" placeholder="Wajib bila hasil jadi tidak sama dengan target (misalnya susut penggorengan atau bumbu tumpah)" <?= $canExecute ? '' : $lockedAttrs ?>><?= esc((string) ($old['execution_notes'] ?? ($wo['execution_notes'] ?? ''))) ?></textarea>
          </div>
        </div>
      </section>
    </div>

  <p class="d3-draft-status mb-2" data-d3-draft-status aria-live="polite"></p>
  <div class="d3-action-bar">
    <button type="button" class="btn-jfn-secondary" data-wo-tab-target="#wo-tab-utilitas-btn">Kembali ke Utilitas</button>
    <div class="d3-action-bar__group">
      <?php if ($canExecute): ?>
        <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" data-set-submit-action="save_progress">Simpan Progres</button>
        <button type="submit" name="submit_action" value="complete" id="btnCompleteWo" class="btn-jfn-primary" data-set-submit-action="complete">Selesaikan WO</button>
      <?php elseif ($canEditOperator): ?>
        <button type="submit" name="submit_action" value="save_operator" class="btn-jfn-primary" data-set-submit-action="save_operator">Simpan Operator</button>
      <?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
        <button type="button" class="btn-jfn-secondary" disabled aria-disabled="true">Menunggu QC Inspector</button>
      <?php endif; ?>
    </div>
  </div>
</div>
<div class="tab-pane fade<?= $defaultTab === 'qc' ? ' show active' : '' ?>" id="wo-tab-qc" role="tabpanel" aria-labelledby="wo-tab-qc-btn">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Status QC</h2></div>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Status WO</div><div class="fw-semibold"><?= esc($woStatusLabel((string) $wo['status'])) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">Hasil QC</div><div class="fw-semibold"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'])) ?></div></div></div>
    </div>
    <?php if ($qcInspections === [] && ($wo['qc_status'] ?? '') === 'PENDING' && $wo['status'] === 'Completed'): ?>
      <p class="jfn-caption mt-3 mb-0">Menunggu QC Inspector. Belum ada hasil pemeriksaan.</p>
    <?php endif; ?>
    <?php if ($canInspectNow): ?><a class="btn-jfn-primary btn-jfn-sm mt-3" href="<?= site_url('qc/line-inspections/inspect/' . (int) $wo['id']) ?>">Isi QC</a><?php endif; ?>
  </section>
<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Pemeriksaan QC</h2></div>
    <div class="jfn-table-wrap"><table class="jfn-table">
      <thead><tr><th scope="col">Waktu</th><th scope="col">Pemeriksaan</th><th scope="col">Hasil</th><th scope="col" class="jfn-num">Berat Sampel Min / Rata-rata</th><th scope="col">Catatan QC</th></tr></thead>
      <tbody><?php foreach ($qcInspections as $qci): ?><tr>
        <td><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($qci['inspected_at'] ?? null)) ?></td>
        <td>Ke-<?= esc((string) ($qci['check_sequence'] ?? 1)) ?> <span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
        <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc(($qci['result_status'] ?? '') === 'LULUS' ? 'Lulus QC' : 'Tidak Lulus QC') ?></span></td>
        <td class="jfn-num"><?= isset($qci['sample_weight_min_g']) && $qci['sample_weight_min_g'] !== null ? esc($fmtNum($qci['sample_weight_min_g'], 1)) . ' g / ' . esc($fmtNum($qci['sample_weight_avg_g'] ?? 0, 1)) . ' g' : '-' ?></td>
        <td><?php
          $qciNote = trim((string) ($qci['notes'] ?? $qci['findings'] ?? ''));
          $paramNotes = [];
          foreach (($qci['details'] ?? []) as $qcd) {
              $dPass = $qcd['is_passed'] ?? null;
              $dNote = trim((string) ($qcd['notes'] ?? ''));
              $isFailParam = ($dPass === false || $dPass === 'f' || $dPass === 0 || $dPass === '0');
              if ($isFailParam || $dNote !== '') {
                  $pName = trim((string) ($qcd['parameter_name'] ?? $qcd['parameter_code'] ?? ''));
                  $pLabel = trim((string) ($qcd['result_label'] ?? ''));
                  if ($pName !== '') {
                      $line = $pName . ($pLabel !== '' ? ' (' . $pLabel . ')' : '') . ($dNote !== '' ? ': ' . $dNote : '');
                      $paramNotes[] = ['text' => $line, 'failed' => $isFailParam];
                  }
              }
          }
          echo esc($qciNote !== '' ? $qciNote : '-');
          foreach ($paramNotes as $pn): ?><div class="jfn-caption <?= $pn['failed'] ? 'text-danger' : '' ?> mt-1">&bull; <?= esc($pn['text']) ?></div><?php endforeach; ?></td>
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
    $hppQc = 0.0;
    foreach ($qcItems as $hppQcItem) { $hppQc += (float) ($hppQcItem['subtotal_cost'] ?? 0); }
    $hppTotal = (float) ($wo['hpp_level_total'] ?? ($hppBahan + $hppQc + $hppUtilitas));
    ?>
    <div class="d3-stat-grid">
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Bahan</div><div class="fw-semibold"><?= esc($fmtRp($hppBahan)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Perlengkapan QC</div><div class="fw-semibold"><?= esc($fmtRp($hppQc)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Utilitas</div><div class="fw-semibold"><?= esc($fmtRp($hppUtilitas)) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light border"><div class="jfn-caption">HPP Level</div><div class="fw-semibold"><?= esc($fmtRp($hppTotal)) ?></div></div></div>
    </div>
  </section>
</div>
<?php endif; ?>
</div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-draft.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-wo-detail.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>