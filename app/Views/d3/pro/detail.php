<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$pro         = $detail['pro'];
$allocations = $detail['allocations'] ?? [];
$workOrders  = $detail['work_orders'] ?? [];
$snapshots   = $detail['snapshots'] ?? [];
$history     = $detail['history'] ?? [];

$fmtNum = static function (mixed $v, int $dec = 0): string {
    $formatted = number_format((float) ($v ?? 0), $dec, ',', '.');
    return $dec > 0 ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
};
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$allWosPassed = count($workOrders) === 4;
foreach ($workOrders as $w) {
    if (($w['status'] ?? '') !== 'Completed' || ($w['qc_status'] ?? '') !== 'LULUS') {
        $allWosPassed = false;
        break;
    }
}
$canInputResult = $allWosPassed && ($pro['status'] ?? '') !== 'Completed' && ! empty($canManage);

$l3Wo = null;
foreach ($workOrders as $wItem) {
    if (($wItem['wo_type'] ?? '') === 'L3') { $l3Wo = $wItem; break; }
}
$l3Passed = $l3Wo !== null && ($l3Wo['status'] ?? '') === 'Completed' && ($l3Wo['qc_status'] ?? '') === 'LULUS';
$woDisplayLabel = static function (array $w): string {
    return match ((string) ($w['status'] ?? '')) {
        'Draft' => lang('Production.wo.status_draft'),
        'Pending Material' => lang('Production.wo.status_pending_mat'),
        'Released' => lang('Production.wo.status_released'),
        'In Progress' => lang('Production.wo.status_in_progress'),
        'Rework' => lang('Production.wo.status_rework'),
        'Completed' => ($w['qc_status'] ?? '') === 'PENDING' ? lang('Production.wo.qc_waiting_insp') : lang('Production.wo.status_completed'),
        default => (string) ($w['status'] ?? ''),
    };
};
$woStatusLabel = static fn (string $s): string => match ($s) {
    'Draft'            => lang('Production.wo.status_draft'),
    'Pending Material' => lang('Production.wo.status_pending_mat'),
    'Released'         => lang('Production.wo.status_released'),
    'In Progress'      => lang('Production.wo.status_in_progress'),
    'Rework'           => lang('Production.wo.status_rework'),
    'Completed'        => lang('Production.wo.status_completed'),
    default            => $s,
};
$qcStatusLabel = static function (string $q, string $woStatus = ''): string {
    if ($q === 'PENDING') {
        $readyForQc = $woStatus === 'Completed';
        return $readyForQc ? lang('Production.wo.qc_waiting') : lang('Production.wo.qc_uninspected');
    }
    return match ($q) {
        'LULUS'       => lang('Production.wo.qc_pass'),
        'TIDAK_LULUS' => lang('Production.wo.qc_fail'),
        default       => $q,
    };
};
$qcChipClass = static function (string $q, string $woStatus = ''): string {
    if ($q === 'LULUS') {
        return 'jfn-chip-green';
    }
    if ($q === 'TIDAK_LULUS') {
        return 'jfn-chip-red';
    }
    $readyForQc = $woStatus === 'Completed';
    return $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray';
};

$unpostedSpbbByWo = $unpostedSpbbByWo ?? [];
$nextActionBanner = null;
if (($pro['status'] ?? '') === 'Completed') {
    $nextActionBanner = ['class' => 'jfn-alert-success', 'text' => ! empty($canViewFinancials) ? lang('Production.pro.banner_done_hpp') : lang('Production.pro.banner_done')];
} elseif ($allWosPassed) {
    $nextActionBanner = ['class' => 'jfn-alert-success', 'text' => lang('Production.pro.banner_all_passed')];
} else {
    foreach ($workOrders as $w) {
        $ws = (string) ($w['status'] ?? '');
        $qs = (string) ($w['qc_status'] ?? '');
        $wl = ($w['wo_type'] ?? '') . ' - ' . ($w['level_name'] ?? '');
        if ($ws === 'Rework' || $qs === 'TIDAK_LULUS') {
            $nextActionBanner = ['class' => 'jfn-alert-danger', 'text' => lang('Production.pro.banner_rework', ['wo' => $wl]), 'wo_id' => (int) ($w['id'] ?? 0), 'wo_label' => lang('Production.pro.btn_open_wo')];
            break;
        }
        if ($ws === 'Pending Material') {
            $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => lang('Production.pro.banner_pending_mat', ['wo' => $wl]), 'wo_id' => (int) ($w['id'] ?? 0), 'wo_label' => lang('Production.pro.btn_open_wo')];
            break;
        }
        if ($ws === 'Completed' && $qs === 'PENDING') {
            $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => lang('Production.pro.banner_wait_qc', ['wo' => $wl]), 'wo_id' => (int) ($w['id'] ?? 0), 'wo_label' => lang('Production.pro.btn_view_qc')];
            break;
        }
        if (in_array($ws, ['Draft', 'Released', 'In Progress'], true)) {
            $unpostedDocs = $unpostedSpbbByWo[(int) ($w['id'] ?? 0)] ?? [];
            if ($unpostedDocs !== []) {
                $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => lang('Production.pro.banner_wait_spbb', ['docs' => implode(', ', $unpostedDocs), 'wo' => $wl])];
            } else {
                $nextActionBanner = ['class' => 'jfn-alert-info', 'text' => $ws === 'Draft' ? lang('Production.pro.banner_draft', ['wo' => $wl]) : lang('Production.pro.banner_work', ['wo' => $wl])];
            }
            break;
        }
    }
}
?>
<?php
$proTypeLabel = match ($pro['pro_type'] ?? '') {
    'TAMBAHAN_RETUR' => lang('Production.pro.type_return'),
    'KONSOLIDASI'    => lang('Production.pro.type_cons'),
    'TUNGGAL'        => lang('Production.pro.type_single'),
    default          => (string) ($pro['pro_type'] ?? ''),
};
$hasRework = $pro['has_rework'] ?? (array_filter($workOrders, static fn (array $w): bool => ($w['status'] ?? '') === 'Rework' || ($w['qc_status'] ?? '') === 'TIDAK_LULUS') !== [] ? 1 : 0);
$hasPendingMaterial = $pro['has_pending_material'] ?? (array_filter($workOrders, static fn (array $w): bool => ($w['status'] ?? '') === 'Pending Material') !== [] ? 1 : 0);
$displayStatus = \App\Modules\D3\Support\D3Presenter::proDisplayStatus((string) ($pro['status'] ?? ''), $hasRework, $hasPendingMaterial);
$returnNums = array_values(array_unique(array_filter(array_map(
    static fn (array $a): string => trim((string) ($a['return_number'] ?? '')),
    $allocations
))));
$hasDraftOrPendingWo = false;
foreach ($workOrders as $woItem) {
    if (in_array((string) ($woItem['status'] ?? ''), ['Draft', 'Pending Material'], true)) {
        $hasDraftOrPendingWo = true;
        break;
    }
}
?>
<!-- Header Bar (selaras pola detail Retur) -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a class="d-inline-flex align-items-center gap-1 text-decoration-none text-muted small fw-medium mb-2" href="<?= site_url('production/orders') ?>">
      &larr; <?= esc(lang('Production.pro.back_to_list')) ?>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-mono fw-bold px-3 py-1 rounded" style="background: var(--badge-warning-bg); color: var(--badge-warning-text); font-size: 1.15rem; border: 1px solid var(--badge-warning-border);">
        <?= esc($pro['pro_number']) ?>
      </span>
      <span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span>
    </div>
  </div>
  <?php if (! empty($canManage) && $hasDraftOrPendingWo): ?>
    <div class="jfn-page-actions ppic-actions">
      <form method="post" action="<?= site_url('production/orders/' . (int) $pro['id'] . '/release-all') ?>" class="d-inline js-confirm-form" data-jfn-lock-submit data-confirm-title="<?= esc(lang('Production.pro.release_confirm_t'), 'attr') ?>" data-confirm-msg="<?= esc(lang('Production.pro.release_confirm_m'), 'attr') ?>" data-confirm-ok="<?= esc(lang('Production.pro.release_confirm_ok'), 'attr') ?>" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <button type="submit" class="btn-jfn-primary"><?= esc(lang('Production.pro.release_spbb')) ?></button>
      </form>
    </div>
  <?php endif; ?>
</div>

<!-- 2-Card Header Grid (selaras Informasi Header Retur & Verifikasi QC) -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.pro.hdr_info')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_product')) ?></div>
          <div class="jfn-kv-value fw-semibold">
            <?= esc($pro['item_code'] . ' - ' . $pro['item_name']) ?>
            <span class="text-muted fw-normal small">(BOM v<?= esc((string) $pro['bom_version']) ?>)</span>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_target')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc($fmtNum($pro['qty_target'])) ?> pcs</div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_batch')) ?></div>
          <div class="jfn-kv-value">
            <?php if (! empty($pro['batch_number'])): ?>
              <span class="jfn-doc-pill jfn-doc-batch"><?= esc($pro['batch_number']) ?></span>
            <?php else: ?>
              <span class="text-muted"><?= esc(lang('Production.pro.lbl_not_started')) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_so_ref')) ?></div>
          <div class="jfn-kv-value d-flex flex-wrap gap-1">
            <?php if ($allocations !== []): ?>
              <?php foreach ($allocations as $a): ?>
                <span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $a['so_number']) ?></span>
              <?php endforeach; ?>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($returnNums !== []): ?>
          <div class="col-12">
            <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_ret_ref')) ?></div>
            <div class="jfn-kv-value d-flex flex-wrap gap-1">
              <?php foreach ($returnNums as $retNum): ?>
                <span class="jfn-doc-pill jfn-doc-ret"><?= esc($retNum) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="jfn-card h-100">
      <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Production.pro.hdr_status_time')) ?></h2>
      </div>
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_pro_type')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-blue"><?= esc($proTypeLabel) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_pro_status')) ?></div>
          <div class="jfn-kv-value"><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_created_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($pro['created_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($pro['created_at'])) : '-' ?></div>
        </div>
        <div class="col-sm-6">
          <div class="jfn-kv-label"><?= esc(lang('Production.pro.lbl_updated_at')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= ! empty($pro['updated_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($pro['updated_at'])) : '-' ?></div>
        </div>
      </div>
    </section>
  </div>
</div>

<?php if ($nextActionBanner !== null): ?>
<div class="jfn-alert <?= esc($nextActionBanner['class']) ?> mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
  <span><strong><?= esc(lang('Production.pro.next_step_prefix')) ?></strong> <?= esc($nextActionBanner['text']) ?></span>
  <?php if ($canInputResult): ?>
    <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/results/create?pro_id=' . (int) $pro['id']) ?>"><?= esc(lang('Production.pro.btn_create_result')) ?></a>
  <?php elseif (! empty($nextActionBanner['wo_id'])): ?>
    <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/work-orders/' . (int) $nextActionBanner['wo_id']) ?>"><?= esc($nextActionBanner['wo_label'] ?? lang('Production.pro.btn_open_wo')) ?></a>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php
$passedCount = 0;
foreach ($workOrders as $w) {
    if (($w['status'] ?? '') === 'Completed' && ($w['qc_status'] ?? '') === 'LULUS') {
        $passedCount++;
    }
}
$totalWoCount = max(1, count($workOrders));
$proPct = (int) round(($passedCount / $totalWoCount) * 100);
?>
<div class="jfn-card mb-3 py-2 px-3">
  <div class="d-flex justify-content-between align-items-center mb-1 small">
    <span class="fw-semibold"><?= esc(lang('Production.pro.col_wo_progress')) ?></span>
    <span class="fw-bold"><?= esc(lang('Production.pro.wo_progress_qc', ['passed' => $passedCount, 'total' => $totalWoCount, 'pct' => $proPct])) ?></span>
  </div>
  <div class="progress">
    <div class="progress-bar <?= $proPct === 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="--d3-progress: <?= $proPct ?>%" aria-valuenow="<?= $proPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= esc(lang('Production.pro.col_wo_progress'), 'attr') ?>"></div>
  </div>
</div>

<!-- Tahap PRO -->
<?php
$woByType = [];
foreach ($workOrders as $item) {
    $woByType[(string) ($item['wo_type'] ?? '')] = $item;
}
$woLockedBy = static function (array $w) use ($woByType): ?string {
    $prevType = match ((string) ($w['wo_type'] ?? '')) {
        'L2' => 'L1',
        'L3' => 'L2',
        default => null,
    };
    if ($prevType === null) {
        return null;
    }
    $prev = $woByType[$prevType] ?? null;
    if ($prev !== null && ($prev['status'] ?? '') === 'Completed' && ($prev['qc_status'] ?? '') === 'LULUS') {
        return null;
    }
    return $prevType;
};
?>
<div class="wo-stepper mb-3">
  <?php foreach ($workOrders as $w): ?>
    <?php
    $isDone = ($w['status'] ?? '') === 'Completed' && ($w['qc_status'] ?? '') === 'LULUS';
    $isFail = ($w['status'] ?? '') === 'Rework' || ($w['qc_status'] ?? '') === 'TIDAK_LULUS';
    $lockedBy = $woLockedBy($w);
    ?>
    <?php $stepState = $isDone ? 'is-done border-success' : ($isFail ? 'is-fail border-danger' : (in_array($w['status'], ['Released', 'In Progress'], true) ? 'is-active' : '')); ?>
    <?php if ($lockedBy === null && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . (int) $w['id']) ?>" class="wo-step-card <?= $stepState ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $lockedBy !== null ? 'is-locked' : $stepState ?>" <?= $lockedBy !== null ? 'title="' . esc(lang('Production.pro.locked_title', ['stage' => $lockedBy]), 'attr') . '"' : '' ?>>
    <?php endif; ?>
      <div class="fw-bold small"><?= esc(\App\Modules\D3\Support\D3Presenter::stageLabel((string) $w['wo_type'], (string) $w['level_name'])) ?></div>
      <div class="jfn-caption"><?= $lockedBy !== null ? esc(lang('Production.pro.locked_wait', ['stage' => $lockedBy])) : esc($woStatusLabel((string) $w['status'], false)) . ' &bull; ' . esc($qcStatusLabel((string) $w['qc_status'], (string) $w['status'], false)) ?></div>
    <?php if ($lockedBy === null && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
    <div class="wo-step-arrow <?= $isDone ? 'is-done' : '' ?>" aria-hidden="true">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>
    </div>
  <?php endforeach; ?>
  <div class="wo-step-card <?= ($pro['status'] ?? '') === 'Completed' ? 'is-done border-success' : ($allWosPassed ? 'is-active is-current' : 'is-locked') ?>">
    <div class="fw-bold small"><?= esc(lang('Production.pro.step_pro_result')) ?></div>
    <div class="jfn-caption"><?= esc(($pro['status'] ?? '') === 'Completed' ? lang('Production.pro.status_completed') : ($allWosPassed ? lang('Production.pro.step_ready') : lang('Production.pro.step_waiting_wo'))) ?></div>
  </div>
</div>



<?php $wipWos = array_values(array_filter($workOrders, static fn (array $w): bool => in_array($w['wo_type'] ?? '', ['L1', 'L2'], true))); ?>
<?php if ($wipWos !== []): ?>
<div class="d3-wip-summary" aria-label="<?= esc(lang('Production.pro.wip_summary_aria'), 'attr') ?>">
  <?php foreach ($wipWos as $wip): ?>
    <?php $wipTarget = max(0.0, (float) ($wip['qty_target'] ?? 0)); $wipOutput = max(0.0, (float) ($wip['qty_output'] ?? 0)); $wipPct = $wipTarget > 0 ? min(100, $wipOutput / $wipTarget * 100) : 0; ?>
    <section class="d3-wip-summary__item">
      <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
        <strong><?= esc($wip['wo_type'] . ' - ' . ($wip['output_item_name'] ?: $wip['level_name'])) ?></strong>
        <span class="jfn-chip <?= $wipPct >= 100 ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($fmtNum($wipPct, 1)) ?>%</span>
      </div>
      <div class="d3-progress" role="progressbar" aria-valuenow="<?= esc((string) round($wipPct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= esc(lang('Production.pro.col_output') . ' ' . $wip['wo_type'], 'attr') ?>"><div class="d3-progress-bar" style="--d3-progress: <?= esc((string) round($wipPct, 2), 'attr') ?>%"></div></div>
      <div class="d-flex justify-content-between small mt-2"><span><?= esc(lang('Production.pro.wip_output_lbl', ['val' => $fmtNum($wipOutput, 2)])) ?></span><span><?= esc(lang('Production.pro.wip_target_lbl', ['val' => $fmtNum($wipTarget, 2)])) ?></span></div>
    </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$hasUnpostedSpbb = false;
foreach ($unpostedSpbbByWo as $docs) { if ($docs !== []) { $hasUnpostedSpbb = true; break; } }
$anyWoReleased = false;
foreach ($workOrders as $w) { if (in_array($w['status'] ?? '', ['Released', 'In Progress', 'Rework', 'Completed'], true)) { $anyWoReleased = true; break; } }
$timeline = [
    ['label' => 'Sales Order', 'state' => $allocations !== [] ? 'is-done' : 'is-locked', 'note' => $allocations !== [] ? implode(', ', array_map(static fn (array $a): string => (string) $a['so_number'], $allocations)) : lang('Production.pro.tl_no_so')],
    ['label' => 'SPBB', 'state' => $hasUnpostedSpbb ? 'is-active' : ($anyWoReleased ? 'is-done' : 'is-locked'), 'note' => $hasUnpostedSpbb ? lang('Production.pro.tl_wait_wh') : ($anyWoReleased ? lang('Production.pro.tl_released') : lang('Production.pro.tl_not_released'))],
];
foreach ($workOrders as $w) {
    $timeline[] = [
        'label' => ($w['wo_type'] ?? '') . ' ' . \App\Modules\D3\Support\D3Presenter::stageName((string) ($w['wo_type'] ?? ''), (string) ($w['level_name'] ?? '')),
        'state' => (($w['status'] ?? '') === 'Completed' && ($w['qc_status'] ?? '') === 'LULUS') ? 'is-done' : ((($w['status'] ?? '') === 'Rework' || ($w['qc_status'] ?? '') === 'TIDAK_LULUS') ? 'is-fail' : (in_array($w['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : 'is-locked')),
        'note' => $woStatusLabel((string) $w['status'], false) . ' - ' . $qcStatusLabel((string) $w['qc_status'], (string) $w['status'], false),
    ];
}
$timeline[] = ['label' => lang('Production.pro.step_pro_result'), 'state' => ($pro['status'] ?? '') === 'Completed' ? 'is-done' : ($allWosPassed ? 'is-active' : 'is-locked'), 'note' => ($pro['status'] ?? '') === 'Completed' ? lang('Production.pro.status_completed') : ($allWosPassed ? lang('Production.pro.step_ready') : lang('Production.pro.step_waiting_qc'))];
?>
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro.timeline_title')) ?></h2></div>
  <ol class="d3-pro-timeline">
    <?php foreach ($timeline as $idx => $item): ?>
      <li class="<?= esc($item['state'], 'attr') ?>"><span class="d3-pro-timeline__dot"><?= $idx + 1 ?></span><span><strong><?= esc($item['label']) ?></strong><br><span class="jfn-caption"><?= esc($item['note']) ?></span></span></li>
    <?php endforeach; ?>
  </ol>
</section>

<?php if (! empty($canViewFinancials)): ?>
<div class="d3-kpi-grid">
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title"><?= esc(lang('Production.pro.kpi_hpp_mat')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp_material'])) ?></div><div class="jfn-kpi-caption"><?= esc(lang('Production.pro.kpi_hpp_mat_cap')) ?></div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title"><?= esc(lang('Production.pro.kpi_hpp_util')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp_overhead'])) ?></div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title"><?= esc(lang('Production.pro.kpi_hpp_total')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp'])) ?></div><div class="jfn-kpi-caption"><?= esc(lang('Production.pro.kpi_hpp_total_cap', ['extra' => $fmtRp($pro['total_hpp_spbb_lanjutan']), 'leftover' => $fmtRp($pro['total_hpp_leftover_deduction'])])) ?></div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title"><?= esc(lang('Production.pro.kpi_hpp_unit')) ?></div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['hpp_per_unit'])) ?></div></div></div>
</div>
<?php endif; ?>


<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro.sec_alloc')) ?></h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.pro.col_priority')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_so_no')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_so_created')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_customer')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_return')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_allocated')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_fulfilled')) ?></th></tr></thead>
      <tbody>
      <?php if ($allocations === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_alloc'), 'colspan' => 7]) ?><?php endif; ?>
      <?php foreach ($allocations as $alloc): ?>
        <tr>
          <td><span class="jfn-chip jfn-chip-gold">#<?= esc((string) $alloc['priority_order']) ?></span></td>
          <td><span class="jfn-doc-pill jfn-doc-so"><?= esc($alloc['so_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($alloc['so_created_at'] ?? null)) ?></td>
          <td><?= esc($alloc['customer_name']) ?></td>
          <td><?php if (! empty($alloc['return_number'])): ?><span class="jfn-doc-pill jfn-doc-ret"><?= esc($alloc['return_number']) ?></span><?php if (! empty($alloc['return_created_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.pro.col_created')) ?> <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($alloc['return_created_at'])) ?></div><?php endif; ?><?php if (! empty($alloc['return_approved_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.pro.col_approved')) ?> <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($alloc['return_approved_at'])) ?></div><?php endif; ?><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-num"><?= esc($fmtNum($alloc['qty_allocated'])) ?></td>
          <td class="jfn-num"><?= esc($fmtNum($alloc['qty_fulfilled'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>


<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.pro.sec_wo_list')) ?></h2>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards d3-pro-wo-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.pro.col_wo_no')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_created')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_pro_no')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_stage')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_target')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_output')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_status')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num d3-money"><?= esc(lang('Production.pro.col_hpp_stage')) ?></th><?php endif; ?><th scope="col" class="d3-sticky-action"><?= esc(lang('Production.pro.col_action')) ?></th></tr></thead>
      <tbody>
      <?php if ($workOrders === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_wo'), 'colspan' => ! empty($canViewFinancials) ? 9 : 8]) ?><?php endif; ?>
      <?php foreach ($workOrders as $wo): ?>
        <?php
        $lockedBy = $woLockedBy($wo);
        $canInspectWo = ! empty($canQcInspect) && ($wo['qc_status'] ?? '') !== 'LULUS'
            && $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING';
        $hasUnpostedSpbb = ! empty($unpostedSpbbByWo[(int) ($wo['id'] ?? 0)]);
        $woActionLabel = $canInspectWo
            ? lang('Production.pro.btn_fill_qc')
            : (! empty($canManage) && $wo['status'] === 'Rework' ? lang('Production.pro.btn_fix') : (! empty($canManage) && in_array($wo['status'], ['Released', 'In Progress'], true) ? ($hasUnpostedSpbb ? lang('Production.pro.btn_view_wo') : lang('Production.pro.btn_work')) : lang('Production.pro.btn_view_wo')));
        $woActionUrl = $canInspectWo ? site_url('qc/line-inspections/inspect/' . (int) $wo['id']) : site_url('production/work-orders/' . (int) $wo['id']);
        ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-wo"><?= esc($wo['wo_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['created_at'] ?? null)) ?><?php if (! empty($wo['completed_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.pro.status_completed')) ?> <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'])) ?></div><?php endif; ?></td>
          <td class="jfn-nowrap"><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $pro['id']) ?>"><?= esc($pro['pro_number']) ?></a></td>
          <td><strong><?= esc($wo['wo_type']) ?></strong> - <?= esc(\App\Modules\D3\Support\D3Presenter::stageName((string) $wo['wo_type'], (string) $wo['level_name'])) ?><?php if (! empty($wo['output_item_name']) && in_array($wo['wo_type'], ['L1', 'L2'], true)): ?><br><span class="jfn-caption"><?= esc($wo['output_item_name']) ?></span><?php endif; ?></td>
          <?php $wUom = strtolower((string) ($wo['output_uom'] ?? 'pcs')); $wDec = $wUom === 'kg' ? 2 : 0; ?>
          <td class="jfn-num"><?= esc($fmtNum($wo['qty_target'], $wDec)) ?> <?= esc($wUom) ?></td>
          <td class="jfn-num"><?= esc($fmtNum($wo['qty_output'], $wDec)) ?> <?= esc($wUom) ?></td>
          <td><span class="jfn-chip <?= $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-gray') ?>"><?= esc($woDisplayLabel($wo)) ?></span></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money"><span class="d3-hpp-level-value"><?= esc($fmtRp($wo['hpp_level_total'])) ?></span></td><?php endif; ?>
          <td class="d3-sticky-action">
            <?php if ($lockedBy !== null): ?>
              <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Production.pro.locked_badge')) ?></span>
            <?php elseif ($canView ?? false): ?>
              <a class="<?= $canInspectWo ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm" href="<?= esc($woActionUrl, 'attr') ?>"><?= esc($woActionLabel) ?></a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>


<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.pro.sec_needs')) ?></h2>
    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Production.pro.comp_badge', ['count' => count($snapshots)])) ?></span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th scope="col"><?= esc(lang('Production.pro.col_wo_stage')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_material')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_kind')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_dose_pcs')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_need_total')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_std_price')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_subtotal')) ?></th><?php endif; ?></tr></thead>
      <tbody>
      <?php if ($snapshots === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_needs'), 'colspan' => ! empty($canViewFinancials) ? 7 : 5]) ?><?php endif; ?>
      <?php foreach ($snapshots as $snap): ?>
        <tr>
          <td><?= esc($snap['wo_type'] . ' - ' . $snap['level_name']) ?></td>
          <td><strong><?= esc($snap['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($snap['item_name']) ?></span></td>
          <td><span class="jfn-chip <?= $snap['item_type_snapshot'] === 'JASA' ? 'jfn-chip-blue' : 'jfn-chip-amber' ?>"><?= esc(match ($snap['item_type_snapshot']) { 'RM' => lang('Production.pro.kind_rm'), 'JASA' => lang('Production.pro.kind_jasa'), default => (string) $snap['item_type_snapshot'] }) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $snap['qty_per_unit_snapshot'], 'attr') ?>"><?= esc($fmtNum($snap['qty_per_unit_snapshot'], 4)) ?> <?= esc($snap['unit_code']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $snap['qty_required'], 'attr') ?>"><?= esc($fmtNum($snap['qty_required'], 4)) ?> <?= esc($snap['unit_code']) ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $snap['standard_cost_snapshot'], 'attr') ?>"><?= esc($fmtRp($snap['standard_cost_snapshot'])) ?></td>
          <td class="jfn-num d3-money fw-semibold" data-order="<?= esc((string) $snap['subtotal_cost'], 'attr') ?>"><?= esc($fmtRp($snap['subtotal_cost'])) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="jfn-card mb-3" id="riwayat-pro">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro.history')) ?></h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.pro.col_time')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_event')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_doc')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_pro_no')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_wo_no')) ?></th><th scope="col"><?= esc(lang('Production.pro.col_note')) ?></th></tr></thead>
      <tbody>
      <?php if ($history === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_history'), 'colspan' => 6]) ?><?php endif; ?>
      <?php foreach ($history as $event): ?>
        <tr>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($event['occurred_at'] ?? null)) ?></td>
          <td><strong><?= esc($event['event_label'] ?? '-') ?></strong></td>
          <td><?php $docNum = (string) ($event['document_number'] ?? '-'); $docClass = str_starts_with($docNum, 'IRR') ? 'jfn-doc-irr' : (str_starts_with($docNum, 'WO') ? 'jfn-doc-wo' : (str_starts_with($docNum, 'BTH') ? 'jfn-doc-batch' : 'jfn-doc-code')); ?><span class="jfn-doc-pill <?= $docClass ?>"><?= esc($docNum) ?></span></td>
          <td class="jfn-nowrap"><?php if (! empty($event['pro_id'])): ?><a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . (int) $event['pro_id']) ?>"><?= esc($event['pro_number'] ?? '-') ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($event['wo_id'])): ?><a class="jfn-doc-pill jfn-doc-wo text-decoration-none" href="<?= site_url('production/work-orders/' . (int) $event['wo_id']) ?>"><?= esc($event['wo_number'] ?? '-') ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?= esc($event['detail_label'] ?? '-') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>