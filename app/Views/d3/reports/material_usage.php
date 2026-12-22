<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$queryStr = http_build_query($filters);
$fmtDec   = static function (mixed $v, int $scale, bool $trimZeros = false): string {
    $normalized = str_replace(',', '.', trim((string) ($v ?? '0')));
    if (! is_numeric($normalized)) {
        $normalized = '0';
    }
    $half    = '0.' . str_repeat('0', $scale) . '5';
    $rounded = bccomp($normalized, '0', 10) < 0 ? bcsub($normalized, $half, $scale) : bcadd($normalized, $half, $scale);
    $negative = str_starts_with($rounded, '-');
    [$intPart, $fracPart] = array_pad(explode('.', $negative ? substr($rounded, 1) : $rounded, 2), 2, '');
    $grouped = '';
    while (strlen($intPart) > 3) {
        $grouped = '.' . substr($intPart, -3) . $grouped;
        $intPart = substr($intPart, 0, -3);
    }
    $result = ($negative ? '-' : '') . $intPart . $grouped;
    if ($scale > 0) {
        $frac = str_pad($fracPart, $scale, '0');
        if ($trimZeros) {
            $frac = rtrim($frac, '0');
        }
        $result .= $frac !== '' ? ',' . $frac : '';
    }
    return $result;
};
$fmtNum   = static fn (mixed $v, int $dec = 2): string => $fmtDec($v, $dec, true);
$fmtRp    = static fn (mixed $v): string => 'Rp ' . $fmtDec($v, 2);
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Pemakaian Bahan, Perlengkapan QC, dan Utilitas</h1>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExportMaterial ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Unduh CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="d3-kpi-grid">
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Baris Pemakaian', 'value' => ($kpis['total_rows'] ?? 0) . ' baris', 'caption' => '', 'tone' => 'blue']) ?></div>
  <?php if (! empty($canViewFinancials)): ?><div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total Biaya Bahan Baku', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_rm_cost'] ?? 0), 'caption' => 'Snapshot harga standar', 'tone' => 'gold']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total Biaya Perlengkapan QC', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_qc_cost'] ?? 0), 'caption' => 'Qty terpakai saat inspeksi', 'tone' => 'blue']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total Biaya Utilitas', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_jasa_cost'] ?? 0), 'caption' => '', 'tone' => 'amber']) ?></div><?php endif; ?>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Sisa Bahan WH-PROD', 'value' => \App\Modules\D3\Support\D3Presenter::qty($kpis['total_leftover'] ?? 0, 2), 'caption' => 'Terpakai dari sisa: ' . \App\Modules\D3\Support\D3Presenter::qty($kpis['total_wh_prod'] ?? 0, 2), 'tone' => 'green']) ?></div>
</div>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q">Cari WO / PRO / Item</label><input class="form-control" id="q" name="q" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="No. WO, PRO, atau item"></div>
    <div><label class="form-label jfn-label" for="wo_type">Tahap WO</label><select class="form-select" id="wo_type" name="wo_type"><option value="">Semua tahap</option><option value="L1" <?= $filters['wo_type'] === 'L1' ? 'selected' : '' ?>>L1 Penggorengan</option><option value="L2" <?= $filters['wo_type'] === 'L2' ? 'selected' : '' ?>>L2 Pembumbuan</option><option value="L3" <?= $filters['wo_type'] === 'L3' ? 'selected' : '' ?>>L3 Pengemasan</option></select></div>
    <div><label class="form-label jfn-label" for="item_type">Jenis</label><select class="form-select" id="item_type" name="item_type"><option value="">Semua jenis</option><option value="RM" <?= $filters['item_type'] === 'RM' ? 'selected' : '' ?>>Bahan Baku</option><option value="JASA" <?= $filters['item_type'] === 'JASA' ? 'selected' : '' ?>>Jasa Utilitas</option><option value="QC_CONSUMABLE" <?= $filters['item_type'] === 'QC_CONSUMABLE' ? 'selected' : '' ?>>Perlengkapan QC</option></select></div>
    <div><label class="form-label jfn-label" for="date_from">Dari Tanggal</label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from']) ?>"></div>
    <div><label class="form-label jfn-label" for="date_to">Sampai Tanggal</label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to']) ?>"></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('reports/material-usage')]) ?>
  </form>
</section>

<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Pemakaian per WO</h2><span class="jfn-chip jfn-chip-green"><?= count($rows) ?> baris</span><?php if (! empty($truncated)): ?><span class="jfn-chip jfn-chip-amber"><?= esc((string) $rowLimit) ?> baris pertama. Persempit filter.</span><?php endif; ?></div>
  <div class="d3-report-tools d3-no-print" data-d3-column-settings data-report-key="material-usage" data-target-table="materialUsageTable"></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards" id="materialUsageTable" data-jfn-datatable="true" data-dt-order-col="2" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col">No. WO</th>
          <th scope="col">No. PRO</th>
          <th scope="col">Waktu WO</th>
          <th scope="col">Item</th>
          <th scope="col">Jenis</th>
          <th scope="col" class="jfn-num">Resep</th>
          <th scope="col" class="jfn-num">Meter Awal</th>
          <th scope="col" class="jfn-num">Meter Akhir</th>
          <th scope="col" class="jfn-num">Sisa</th>
          <th scope="col" class="jfn-num">Terpakai</th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Biaya</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?>
        <tr><td colspan="<?= ! empty($canViewFinancials) ? 11 : 10 ?>" class="jfn-empty-state">Belum ada pemakaian sesuai filter.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <?php
        $woDate = \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($r['wo_date'] ?? $r['pro_date'] ?? null);
        $typeStr = (string) ($r['item_type_snapshot'] ?? '');
        $typeLabel = match ($typeStr) {
            'RM'            => 'Bahan Baku',
            'JASA'          => 'Jasa Utilitas',
            'QC_CONSUMABLE' => 'Perlengkapan QC',
            default         => $typeStr,
        };
        $typeChip = match ($typeStr) {
            'JASA'          => 'jfn-chip-blue',
            'QC_CONSUMABLE' => 'jfn-chip-indigo',
            default         => 'jfn-chip-amber',
        };
        $isJasa = $typeStr === 'JASA';
        $isQc = $typeStr === 'QC_CONSUMABLE';
        $basisLabel = match ((string) ($r['usage_basis_snapshot'] ?? '')) { 'PER_INSPECTION' => 'per pemeriksaan', 'PER_BATCH' => 'per batch', default => '' };
        ?>
        <tr>
          <td class="jfn-nowrap"><?php if (! empty($r['work_order_id'] ?? $r['wo_id'] ?? null)): ?><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . (int) ($r['work_order_id'] ?? $r['wo_id'])) ?>"><?= esc($r['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-wo"><?= esc($r['wo_number']) ?></span><?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($r['pro_id'])): ?><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $r['pro_id']) ?>"><?= esc($r['pro_number'] ?? '-') ?></a><?php else: ?><?= esc($r['pro_number'] ?? '-') ?><?php endif; ?></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($r['wo_date'] ?? $r['pro_date'] ?? ''), 'attr') ?>"><?= esc($woDate) ?></td>
          <td><?= esc($r['item_name']) ?><?php if ($isQc && $basisLabel !== ''): ?><div class="jfn-caption">Takaran <?= esc($basisLabel) ?></div><?php endif; ?></td>
          <td><span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) ($isQc ? ($r['qty_recipe'] ?? $r['qty_required']) : $r['qty_required']), 'attr') ?>"><?= esc($fmtNum($isQc ? ($r['qty_recipe'] ?? $r['qty_required']) : $r['qty_required'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) ($isJasa ? ($r['meter_start'] ?? 0) : 0), 'attr') ?>"><?= $isJasa && $r['meter_start'] !== null ? esc($fmtNum($r['meter_start'], 2)) : '0' ?></td>
          <td class="jfn-num" data-order="<?= esc((string) ($isJasa ? ($r['meter_end'] ?? 0) : 0), 'attr') ?>"><?= $isJasa && $r['meter_end'] !== null ? esc($fmtNum($r['meter_end'], 2)) : '0' ?></td>
          <td class="jfn-num" data-order="<?= esc((string) (! $isJasa ? $r['qty_leftover'] : 0), 'attr') ?>"><?= ! $isJasa ? esc($fmtNum($r['qty_leftover'], 2)) . ' ' . esc($r['unit_code']) : '0' ?></td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $r['qty_consumed'], 'attr') ?>"><?= esc($fmtNum($r['qty_consumed'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold" data-order="<?= esc((string) $r['subtotal_cost'], 'attr') ?>"><?= esc($fmtRp($r['subtotal_cost'])) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-report-columns.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
