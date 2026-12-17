<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= view('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$pro         = $detail['pro'];
$allocations = $detail['allocations'] ?? [];
$workOrders  = $detail['work_orders'] ?? [];
$snapshots   = $detail['snapshots'] ?? [];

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

$woStatusLabel = static fn (string $s, bool $isQc = false): string => match ($s) {
    'Draft'            => 'Belum Dirilis',
    'Pending Material' => 'Menunggu Bahan Gudang',
    'Released'         => $isQc ? 'Siap Diinspeksi QC' : 'Siap Dikerjakan',
    'In Progress'      => $isQc ? 'Sedang Diinspeksi QC' : 'Sedang Dikerjakan',
    'Rework'           => $isQc ? 'Inspeksi Ulang QC' : 'Perbaikan (Rework)',
    'Completed'        => 'Selesai',
    default            => $s,
};
$qcStatusLabel = static function (string $q, string $woStatus = '', bool $isQc = false): string {
    if ($q === 'PENDING') {
        $readyForQc = $isQc
            ? in_array($woStatus, ['Released', 'In Progress', 'Rework', 'Completed'], true)
            : $woStatus === 'Completed';
        return $readyForQc ? 'Menunggu QC' : 'Belum Diinspeksi';
    }
    return match ($q) {
        'LULUS'       => 'Lulus QC',
        'TIDAK_LULUS' => 'Tidak Lulus (Rework)',
        default       => $q,
    };
};
$qcChipClass = static function (string $q, string $woStatus = '', bool $isQc = false): string {
    if ($q === 'LULUS') {
        return 'jfn-chip-green';
    }
    if ($q === 'TIDAK_LULUS') {
        return 'jfn-chip-red';
    }
    $readyForQc = $isQc
        ? in_array($woStatus, ['Released', 'In Progress', 'Rework', 'Completed'], true)
        : $woStatus === 'Completed';
    return $readyForQc ? 'jfn-chip-amber' : 'jfn-chip-gray';
};

$unpostedSpbbByWo = $unpostedSpbbByWo ?? [];
$nextActionBanner = ['class' => 'jfn-alert-info', 'text' => 'Pantau perkembangan setiap tahap Work Order pada jalur produksi di bawah ini.'];
if (($pro['status'] ?? '') === 'Completed') {
    $nextActionBanner = ['class' => 'jfn-alert-success', 'text' => 'Produksi selesai. Hasil akhir (PRO Result) dan biaya HPP sudah difinalisasi.'];
} elseif ($allWosPassed) {
    $nextActionBanner = ['class' => 'jfn-alert-success', 'text' => 'Semua tahap WO sudah selesai dan lulus QC. Langkah berikutnya: Production Staff menginput PRO Result.'];
} else {
    foreach ($workOrders as $w) {
        $ws = (string) ($w['status'] ?? '');
        $qs = (string) ($w['qc_status'] ?? '');
        $wl = ($w['wo_type'] ?? '') . ' - ' . ($w['level_name'] ?? '');
        if ($ws === 'Rework' || $qs === 'TIDAK_LULUS') {
            $nextActionBanner = ($w['wo_type'] ?? '') === 'QC'
                ? ['class' => 'jfn-alert-danger', 'text' => "Perhatian: {$wl} tidak lulus. QC Inspector melakukan inspeksi ulang WO-QC, Production dan PPIC hanya memantau kebutuhan dan status."]
                : ['class' => 'jfn-alert-danger', 'text' => "Perhatian: {$wl} tidak lulus QC. Production Staff melakukan perbaikan (Rework) memakai bahan cadangan, lalu QC Inspector menentukan hasil inspeksi ulang."];
            break;
        }
        if ($ws === 'Pending Material') {
            $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => "Menunggu Gudang (D2): {$wl} sedang menunggu pemenuhan SPBB bahan baku."];
            break;
        }
        if ($ws === 'Completed' && $qs === 'PENDING') {
            $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => "Menunggu QC Inspector (D4): {$wl} menunggu pengisian inspeksi dan keputusan lulus atau tidak lulus. Production dan PPIC hanya memantau."];
            break;
        }
        if (in_array($ws, ['Draft', 'Released', 'In Progress'], true)) {
            $unpostedDocs = $unpostedSpbbByWo[(int) ($w['id'] ?? 0)] ?? [];
            if ($unpostedDocs !== []) {
                $nextActionBanner = ['class' => 'jfn-alert-warning', 'text' => "Menunggu Gudang (D2): {$wl} menunggu Warehouse Staff memposting " . implode(', ', $unpostedDocs) . " di menu Warehouse -> SPBB FEFO sebelum dapat dikerjakan."];
            } elseif (($w['wo_type'] ?? '') === 'QC') {
                $nextActionBanner = $ws === 'Draft'
                    ? ['class' => 'jfn-alert-info', 'text' => "Langkah Berikutnya (Production): Klik Rilis Semua SPBB (L1-L4) di kanan atas untuk menerbitkan SPBB {$wl} dan bahan produksi ke Gudang."]
                    : ['class' => 'jfn-alert-warning', 'text' => "Menunggu QC Inspector (D4): {$wl} sudah dirilis dan menunggu inspeksi QC Inspector."];
            } else {
                $aksi = $ws === 'Draft' ? 'klik Rilis Semua SPBB (L1-L4) di kanan atas' : 'mengerjakan dan menyelesaikan WO lalu mengirimnya ke QC';
                $nextActionBanner = ['class' => 'jfn-alert-info', 'text' => "Langkah Berikutnya (Production): {$wl} menunggu Production Staff untuk {$aksi}."];
            }
            break;
        }
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/orders') ?>">Kembali ke Daftar PRO</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($pro['pro_number']) ?></h1>
      <?php
      $proTypeLabel = match ($pro['pro_type'] ?? '') {
          'TAMBAHAN_RETUR' => 'Tambahan Retur',
          'KONSOLIDASI'    => 'Konsolidasi SO',
          'TUNGGAL'        => 'PRO Tunggal',
          default          => (string) ($pro['pro_type'] ?? ''),
      };
      $proStatusLabel = match ($pro['status'] ?? '') {
          'Draft'       => 'Belum Dirilis',
          'In Progress' => 'Sedang Berjalan',
          'Completed'   => 'Selesai',
          default       => (string) ($pro['status'] ?? ''),
      };
      ?>
      <span class="jfn-chip jfn-chip-blue"><?= esc($proTypeLabel) ?></span>
      <span class="jfn-chip <?= $pro['status'] === 'Completed' ? 'jfn-chip-green' : ($pro['status'] === 'In Progress' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>"><?= esc($proStatusLabel) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      Produk: <strong><?= esc($pro['item_code'] . ' - ' . $pro['item_name']) ?></strong> (BOM v<?= esc((string) $pro['bom_version']) ?>) | Target: <strong><?= esc($fmtNum($pro['qty_target'])) ?> pcs</strong>
      <?php if ($allocations !== []): ?>
        | Sumber SO: <strong><?= esc(implode(', ', array_map(static fn (array $a): string => (string) $a['so_number'] . (! empty($a['customer_name']) ? ' (' . $a['customer_name'] . ')' : ''), $allocations))) ?></strong>
      <?php endif; ?>
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExport ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/orders/export.csv?q=' . urlencode((string) $pro['pro_number'])) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/orders/export.pdf?q=' . urlencode((string) $pro['pro_number'])) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
    <?php
    $hasDraftOrPendingWo = false;
    foreach ($workOrders as $woItem) {
        if (in_array((string) ($woItem['status'] ?? ''), ['Draft', 'Pending Material'], true)) {
            $hasDraftOrPendingWo = true;
            break;
        }
    }
    ?>
    <?php if (! empty($canManage) && $hasDraftOrPendingWo): ?>
      <form method="post" action="<?= site_url('production/orders/' . (int) $pro['id'] . '/release-all') ?>" class="d-inline js-confirm-form" data-jfn-lock-submit data-confirm-title="Rilis Semua SPBB (L1-L3 &amp; WO-QC)?" data-confirm-msg="Sistem akan merilis seluruh Work Order yang masih Draft/Pending Material dan menerbitkan SPBB L1-L3 serta WO-QC sekaligus ke Gudang (D2)." data-confirm-ok="Ya, Rilis Semua" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <button type="submit" class="btn-jfn-primary">Rilis Semua SPBB (L1-L4)</button>
      </form>
    <?php endif; ?>
    <?php if ($canInputResult): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/results/create?pro_id=' . (int) $pro['id']) ?>">Input PRO Result</a>
    <?php endif; ?>
  </div>
</div>

<div class="jfn-alert <?= esc($nextActionBanner['class']) ?> mb-3">
  <span><strong>Status Alur:</strong> <?= esc($nextActionBanner['text']) ?></span>
</div>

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
    <span class="fw-semibold">Progres Penyelesaian Work Order</span>
    <span class="fw-bold"><?= $passedCount ?> / <?= $totalWoCount ?> Tahap Lulus QC (<?= $proPct ?>%)</span>
  </div>
  <div class="progress" style="height: 8px;">
    <div class="progress-bar <?= $proPct === 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar" style="width: <?= $proPct ?>%;" aria-valuenow="<?= $proPct ?>" aria-valuemin="0" aria-valuemax="100"></div>
  </div>
</div>

<!-- Visual Pipeline PRO (L1 -> L2 -> L3 -> WO-QC -> PRO Result) -->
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
<div class="wo-stepper wo-stepper--5 mb-3">
  <?php foreach ($workOrders as $w): ?>
    <?php
    $isDone = ($w['status'] ?? '') === 'Completed' && ($w['qc_status'] ?? '') === 'LULUS';
    $isFail = ($w['status'] ?? '') === 'Rework' || ($w['qc_status'] ?? '') === 'TIDAK_LULUS';
    $lockedBy = $woLockedBy($w);
    ?>
    <?php $stepState = $isDone ? 'is-done border-success' : ($isFail ? 'is-fail border-danger' : (in_array($w['status'], ['Released', 'In Progress'], true) ? 'is-active' : '')); ?>
    <?php if ($lockedBy === null && ($canView ?? false)): ?>
      <a href="<?= site_url('production/work-orders/' . (int) $w['id']) ?>" class="wo-step-card <?= $stepState ?> <?= ($w['wo_type'] ?? '') === 'L1' && in_array($w['status'], ['Released', 'In Progress', 'Rework'], true) ? 'is-frying' : '' ?>">
    <?php else: ?>
      <div class="wo-step-card <?= $lockedBy !== null ? 'is-locked' : $stepState ?> <?= ($w['wo_type'] ?? '') === 'L1' && in_array($w['status'], ['Released', 'In Progress', 'Rework'], true) ? 'is-frying' : '' ?>" <?= $lockedBy !== null ? 'title="Menunggu ' . esc($lockedBy, 'attr') . ' selesai dan lulus QC"' : '' ?>>
    <?php endif; ?>
      <div class="fw-bold small"><?= esc($w['wo_type'] . ' - ' . $w['level_name']) ?></div>
      <div class="jfn-caption"><?= $lockedBy !== null ? 'Terkunci &bull; Menunggu ' . esc($lockedBy) : esc($woStatusLabel((string) $w['status'], ($w['wo_type'] ?? '') === 'QC')) . ' &bull; ' . esc($qcStatusLabel((string) $w['qc_status'], (string) $w['status'], ($w['wo_type'] ?? '') === 'QC')) . (($w['wo_type'] ?? '') === 'QC' ? ' &bull; QC Inspector' : '') ?></div>
    <?php if ($lockedBy === null && ($canView ?? false)): ?></a><?php else: ?></div><?php endif; ?>
  <?php endforeach; ?>
  <div class="wo-step-card <?= ($pro['status'] ?? '') === 'Completed' ? 'is-done border-success' : ($allWosPassed ? 'is-active is-current' : 'is-locked') ?>">
    <div class="fw-bold small">PRO Result</div>
    <div class="jfn-caption"><?= ($pro['status'] ?? '') === 'Completed' ? 'Selesai &amp; Terkunci' : ($allWosPassed ? 'Siap Diinput' : 'Menunggu Semua WO') ?></div>
  </div>
</div>


<?= view('d3/partials/pro_fancy', [
    'pro' => $pro,
    'allocations' => $allocations,
    'workOrders' => $workOrders,
    'snapshots' => $snapshots,
    'unpostedSpbbByWo' => $unpostedSpbbByWo,
    'allWosPassed' => $allWosPassed,
    'canView' => $canView ?? false,
    'fmtNum' => $fmtNum,
    'fmtRp' => $fmtRp,
    'woStatusLabel' => $woStatusLabel,
    'qcStatusLabel' => $qcStatusLabel,
]) ?>

<?php $wipWos = array_values(array_filter($workOrders, static fn (array $w): bool => in_array($w['wo_type'] ?? '', ['L1', 'L2'], true))); ?>
<?php if ($wipWos !== []): ?>
<div class="d3-wip-gauges">
  <?php foreach ($wipWos as $wip): ?>
    <?php $wipTarget = max(0.0, (float) ($wip['qty_target'] ?? 0)); $wipOutput = max(0.0, (float) ($wip['qty_output'] ?? 0)); $wipPct = $wipTarget > 0 ? min(100, $wipOutput / $wipTarget * 100) : 0; ?>
    <section class="d3-wip-gauge">
      <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
        <strong><?= esc($wip['wo_type'] . ' - ' . ($wip['output_item_name'] ?: $wip['level_name'])) ?></strong>
        <span class="jfn-chip <?= $wipPct >= 100 ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($fmtNum($wipPct, 1)) ?>%</span>
      </div>
      <div class="d3-wip-tank" role="progressbar" aria-valuenow="<?= esc((string) round($wipPct, 1), 'attr') ?>" aria-valuemin="0" aria-valuemax="100"><div class="d3-wip-fill" style="--fill: <?= esc((string) round($wipPct, 2), 'attr') ?>%"></div></div>
      <div class="d-flex justify-content-between small mt-2"><span>Output <?= esc($fmtNum($wipOutput, 2)) ?> kg</span><span>Target <?= esc($fmtNum($wipTarget, 2)) ?> kg</span></div>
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
    ['label' => 'Sales Order', 'state' => $allocations !== [] ? 'is-done' : 'is-locked', 'note' => $allocations !== [] ? implode(', ', array_map(static fn (array $a): string => (string) $a['so_number'], $allocations)) : 'Tidak ada alokasi SO'],
    ['label' => 'SPBB', 'state' => $hasUnpostedSpbb ? 'is-active' : ($anyWoReleased ? 'is-done' : 'is-locked'), 'note' => $hasUnpostedSpbb ? 'Menunggu posting Gudang' : ($anyWoReleased ? 'Sudah dirilis ke Gudang' : 'Belum dirilis')],
];
foreach ($workOrders as $w) {
    $timeline[] = [
        'label' => ($w['wo_type'] ?? '') . ' ' . ($w['level_name'] ?? ''),
        'state' => (($w['status'] ?? '') === 'Completed' && ($w['qc_status'] ?? '') === 'LULUS') ? 'is-done' : ((($w['status'] ?? '') === 'Rework' || ($w['qc_status'] ?? '') === 'TIDAK_LULUS') ? 'is-fail' : (in_array($w['status'] ?? '', ['Released', 'In Progress'], true) ? 'is-active' : 'is-locked')),
        'note' => $woStatusLabel((string) $w['status'], ($w['wo_type'] ?? '') === 'QC') . ' - ' . $qcStatusLabel((string) $w['qc_status'], (string) $w['status'], ($w['wo_type'] ?? '') === 'QC'),
    ];
}
$timeline[] = ['label' => 'PRO Result', 'state' => ($pro['status'] ?? '') === 'Completed' ? 'is-done' : ($allWosPassed ? 'is-active' : 'is-locked'), 'note' => ($pro['status'] ?? '') === 'Completed' ? 'Selesai dan terkunci' : ($allWosPassed ? 'Siap diinput' : 'Menunggu semua WO lulus QC')];
?>
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Perjalanan PRO</h2><span class="jfn-chip jfn-chip-gold">SO sampai PRO Result</span></div>
  <ol class="d3-pro-timeline">
    <?php foreach ($timeline as $idx => $item): ?>
      <li class="<?= esc($item['state'], 'attr') ?>"><span class="d3-pro-timeline__dot"><?= $idx + 1 ?></span><span><strong><?= esc($item['label']) ?></strong><br><span class="jfn-caption"><?= esc($item['note']) ?></span></span><span class="jfn-chip <?= $item['state'] === 'is-done' ? 'jfn-chip-green' : ($item['state'] === 'is-fail' ? 'jfn-chip-red' : ($item['state'] === 'is-active' ? 'jfn-chip-amber' : 'jfn-chip-gray')) ?>"><?= $item['state'] === 'is-done' ? 'Selesai' : ($item['state'] === 'is-fail' ? 'Rework' : ($item['state'] === 'is-active' ? 'Berjalan' : 'Menunggu')) ?></span></li>
    <?php endforeach; ?>
  </ol>
</section>

<div class="row g-3 mb-3">
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">HPP Bahan Baku (Snapshot)</div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp_material'])) ?></div><div class="jfn-kpi-caption">Belum dikurangi sisa WH-PROD</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">HPP Jasa Utilitas</div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp_overhead'])) ?></div><div class="jfn-kpi-caption">Listrik, air, gas (non-SPBB)</div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Total HPP PRO</div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['total_hpp'])) ?></div><div class="jfn-kpi-caption">SPBB Lanjutan: <?= esc($fmtRp($pro['total_hpp_spbb_lanjutan'])) ?> | Sisa: -<?= esc($fmtRp($pro['total_hpp_leftover_deduction'])) ?></div></div></div>
  <div class="col-md-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">HPP per Unit (PCS)</div><div class="jfn-kpi-value"><?= esc($fmtRp($pro['hpp_per_unit'])) ?></div><div class="jfn-kpi-caption">Dibuat oleh: <?= esc($pro['created_by_name'] ?? '-') ?></div></div></div>
</div>

<!-- Alokasi SO -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Alokasi Sales Order (Urutan Prioritas)</h2></div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>Prioritas</th><th>No. SO</th><th>Customer</th><th>Ref. Retur</th><th class="jfn-num">Qty Alokasi (PCS)</th><th class="jfn-num">Qty Terpenuhi (PCS)</th></tr></thead>
      <tbody>
      <?php foreach ($allocations as $alloc): ?>
        <tr>
          <td><span class="jfn-chip jfn-chip-gold">#<?= esc((string) $alloc['priority_order']) ?></span></td>
          <td><span class="jfn-doc-pill jfn-doc-so"><?= esc($alloc['so_number']) ?></span></td>
          <td><?= esc($alloc['customer_name']) ?></td>
          <td><?= ! empty($alloc['return_number']) ? '<span class="jfn-doc-pill jfn-doc-ret">' . esc($alloc['return_number']) . '</span>' : '-' ?></td>
          <td class="jfn-num"><?= esc($fmtNum($alloc['qty_allocated'])) ?></td>
          <td class="jfn-num"><?= esc($fmtNum($alloc['qty_fulfilled'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Daftar 4 Work Order -->
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Daftar Work Order (WO L1-L3 &amp; WO-QC)</h2>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>No. WO</th><th>Tahap</th><th class="jfn-num">Target</th><th class="jfn-num">Output</th><th>Status WO</th><th>Status QC</th><th class="jfn-num">HPP Level</th><th class="d3-sticky-action">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($workOrders as $wo): ?>
        <?php
        $lockedBy = $woLockedBy($wo);
        $isQcWo = ($wo['wo_type'] ?? '') === 'QC';
        $canInspectWo = ! empty($canQcInspect) && ($wo['qc_status'] ?? '') !== 'LULUS' && (
            ($isQcWo && in_array($wo['status'], ['Released', 'In Progress', 'Rework', 'Completed'], true))
            || (! $isQcWo && $wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING')
        );
        $hasUnpostedSpbb = ! empty($unpostedSpbbByWo[(int) ($wo['id'] ?? 0)]);
        $woActionLabel = $canInspectWo
            ? ($isQcWo ? 'Isi Inspeksi WO-QC' : 'Isi QC In-Process')
            : ($isQcWo
                ? (in_array($wo['status'], ['Draft', 'Pending Material'], true) && ! empty($canManage) ? 'Pantau WO-QC' : 'Lihat WO-QC')
                : (! empty($canManage) && $wo['status'] === 'Rework' ? 'Perbaiki' : (! empty($canManage) && in_array($wo['status'], ['Released', 'In Progress'], true) ? ($hasUnpostedSpbb ? 'Pantau SPBB' : 'Kerjakan') : 'Buka WO')));
        $woActionUrl = $canInspectWo ? site_url('qc/line-inspections/inspect/' . (int) $wo['id']) : site_url('production/work-orders/' . (int) $wo['id']);
        ?>
        <tr data-status-rail="<?= $wo['status'] === 'Rework' || $wo['qc_status'] === 'TIDAK_LULUS' ? 'fail' : ($wo['status'] === 'Completed' && $wo['qc_status'] === 'LULUS' ? 'done' : (in_array($wo['status'], ['Released', 'In Progress'], true) ? 'active' : 'waiting')) ?>">
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span></td>
          <td><strong><?= esc($wo['wo_type']) ?></strong> - <?= esc($wo['level_name']) ?><?php if (! empty($wo['output_item_name']) && in_array($wo['wo_type'], ['L1', 'L2'], true)): ?><br><span class="jfn-caption"><?= esc($wo['output_item_name']) ?></span><?php endif; ?></td>
          <?php $wUom = strtolower((string) ($wo['output_uom'] ?? 'pcs')); $wDec = $wUom === 'kg' ? 2 : 0; ?>
          <td class="jfn-num"><?= esc($fmtNum($wo['qty_target'], $wDec)) ?> <?= esc($wUom) ?></td>
          <td class="jfn-num"><?= esc($fmtNum($wo['qty_output'], $wDec)) ?> <?= esc($wUom) ?></td>
          <td><span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-gray') ?>"><?= esc($woStatusLabel((string) $wo['status'], $isQcWo)) ?></span></td>
          <td><span class="jfn-chip <?= $qcChipClass((string) $wo['qc_status'], (string) $wo['status'], $isQcWo) ?>"><?= esc($qcStatusLabel((string) $wo['qc_status'], (string) $wo['status'], $isQcWo)) ?></span></td>
          <td class="jfn-num"><?= esc($fmtRp($wo['hpp_level_total'])) ?></td>
          <td class="d3-sticky-action">
            <?php if ($lockedBy !== null): ?>
              <span class="jfn-chip jfn-chip-gray">Terkunci</span>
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

<!-- Snapshot BOM & Harga Standar -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Snapshot Kebutuhan Bahan &amp; Jasa Utilitas (Terkunci)</h2>
    <span class="jfn-chip jfn-chip-green"><?= count($snapshots) ?> komponen</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th>Tahap WO</th><th>Item</th><th>Jenis</th><th class="jfn-num">Takaran / PCS</th><th class="jfn-num">Kebutuhan Total</th><th class="jfn-num">Harga Standar</th><th class="jfn-num">Subtotal</th></tr></thead>
      <tbody>
      <?php foreach ($snapshots as $snap): ?>
        <tr>
          <td><?= esc($snap['wo_type'] . ' - ' . $snap['level_name']) ?></td>
          <td><strong><?= esc($snap['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($snap['item_name']) ?></span></td>
          <td><span class="jfn-chip <?= $snap['item_type_snapshot'] === 'JASA' ? 'jfn-chip-blue' : ($snap['item_type_snapshot'] === 'QC_CONSUMABLE' ? 'jfn-chip-green' : 'jfn-chip-amber') ?>"><?= esc(match ($snap['item_type_snapshot']) { 'RM' => 'Bahan Baku', 'JASA' => 'Jasa Utilitas', 'QC_CONSUMABLE' => 'Bahan QC', default => (string) $snap['item_type_snapshot'] }) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $snap['qty_per_unit_snapshot'], 'attr') ?>"><?= esc($fmtNum($snap['qty_per_unit_snapshot'], 4)) ?> <?= esc($snap['unit_code']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $snap['qty_required'], 'attr') ?>"><?= esc($fmtNum($snap['qty_required'], 4)) ?> <?= esc($snap['unit_code']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $snap['standard_cost_snapshot'], 'attr') ?>"><?= esc($fmtRp($snap['standard_cost_snapshot'])) ?></td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $snap['subtotal_cost'], 'attr') ?>"><?= esc($fmtRp($snap['subtotal_cost'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<?= view('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
