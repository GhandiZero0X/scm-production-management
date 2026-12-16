<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v, int $dec = 2): string => rtrim(rtrim(number_format((float) ($v ?? 0), $dec, ',', '.'), '0'), ',');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Laporan Pemakaian Bahan &amp; Utilitas</h1>
    <p class="jfn-caption mt-1 mb-0">
      Rincian pemakaian bahan fisik (RM), sisa WH-PROD, dan pembacaan meter awal/akhir utilitas (JASA) per Work Order.
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/material-usage/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--blue"><div class="jfn-kpi-title">Total Baris Pemakaian</div><div class="jfn-kpi-value"><?= esc((string) ($kpis['total_rows'] ?? 0)) ?> Baris</div><div class="jfn-kpi-caption">Snapshot per komponen WO</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--gold"><div class="jfn-kpi-title">Total Biaya Bahan (RM)</div><div class="jfn-kpi-value"><?= esc($fmtRp($kpis['total_rm_cost'] ?? 0)) ?></div><div class="jfn-kpi-caption">Harga standar snapshot PRO</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--amber"><div class="jfn-kpi-title">Total Biaya Utilitas (JASA)</div><div class="jfn-kpi-value"><?= esc($fmtRp($kpis['total_jasa_cost'] ?? 0)) ?></div><div class="jfn-kpi-caption">Listrik, air &amp; gas</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="jfn-kpi-card jfn-kpi-card--green"><div class="jfn-kpi-title">Sisa Bahan WH-PROD</div><div class="jfn-kpi-value"><?= esc($fmtNum($kpis['total_leftover'] ?? 0, 2)) ?></div><div class="jfn-kpi-caption">Pakai saldo sisa: <?= esc($fmtNum($kpis['total_wh_prod'] ?? 0, 2)) ?></div></div></div>
</div>

<section class="jfn-info-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q">Cari WO / PRO / Item</label><input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="No. WO, PRO, atau item"></div>
    <div><label class="form-label jfn-label" for="wo_type">Tahap WO</label><select class="form-select" id="wo_type" name="wo_type"><option value="">Semua tahap</option><option value="L1" <?= $filters['wo_type'] === 'L1' ? 'selected' : '' ?>>L1 Penggorengan</option><option value="L2" <?= $filters['wo_type'] === 'L2' ? 'selected' : '' ?>>L2 Pembumbuan</option><option value="L3" <?= $filters['wo_type'] === 'L3' ? 'selected' : '' ?>>L3 Pengemasan</option></select></div>
    <div><label class="form-label jfn-label" for="item_type">Jenis Item</label><select class="form-select" id="item_type" name="item_type"><option value="">Semua jenis</option><option value="RM" <?= $filters['item_type'] === 'RM' ? 'selected' : '' ?>>Bahan Baku (RM)</option><option value="JASA" <?= $filters['item_type'] === 'JASA' ? 'selected' : '' ?>>Jasa Utilitas (JASA)</option></select></div>
    <div><label class="form-label jfn-label" for="date_from">Dari Tanggal</label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from']) ?>"></div>
    <div><label class="form-label jfn-label" for="date_to">Sampai Tanggal</label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to']) ?>"></div>
    <div class="ppic-filter-actions"><button class="btn-jfn-primary" type="submit">Terapkan</button><a class="btn-jfn-secondary" href="<?= site_url('reports/material-usage') ?>">Reset</a></div>
  </form>
</section>

<section class="jfn-info-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rincian Pemakaian Bahan &amp; Utilitas per WO</h2><span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data</span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. WO</th>
          <th>Tanggal</th>
          <th>Nama Bahan / Utilitas</th>
          <th>Jenis</th>
          <th class="jfn-num">Resep</th>
          <th class="jfn-num">Meter Awal</th>
          <th class="jfn-num">Meter Akhir</th>
          <th class="jfn-num">Sisa Akhir</th>
          <th class="jfn-num">Terpakai</th>
          <th class="jfn-num">Biaya Terpakai</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
        $woDate = ! empty($r['wo_date'] ?? $r['pro_date'] ?? null) ? date('d/m/Y', strtotime((string) ($r['wo_date'] ?? $r['pro_date']))) : '-';
        $typeStr = (string) ($r['item_type_snapshot'] ?? '');
        $typeLabel = match ($typeStr) {
            'RM'            => 'Bahan Baku',
            'JASA'          => 'Jasa Utilitas',
            'QC_CONSUMABLE' => 'Bahan QC',
            default         => $typeStr,
        };
        $typeChip = match ($typeStr) {
            'JASA'          => 'jfn-chip-blue',
            'QC_CONSUMABLE' => 'jfn-chip-green',
            default         => 'jfn-chip-amber',
        };
        $isJasa = $typeStr === 'JASA';
        ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($r['wo_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc($woDate) ?></td>
          <td><?= esc($r['item_name']) ?></td>
          <td><span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span></td>
          <td class="jfn-num"><?= esc($fmtNum($r['qty_required'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <td class="jfn-num"><?= $isJasa && $r['meter_start'] !== null ? esc($fmtNum($r['meter_start'], 2)) : '0' ?></td>
          <td class="jfn-num"><?= $isJasa && $r['meter_end'] !== null ? esc($fmtNum($r['meter_end'], 2)) : '0' ?></td>
          <td class="jfn-num"><?= ! $isJasa ? esc($fmtNum($r['qty_leftover'], 2)) . ' ' . esc($r['unit_code']) : '0' ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($r['qty_consumed'], 2)) ?> <?= esc($r['unit_code']) ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtRp($r['subtotal_cost'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?= $this->include('d3/partials/datatables_scripts') ?>
<?= $this->endSection() ?>
