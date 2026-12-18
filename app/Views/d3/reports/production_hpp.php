<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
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
$fmtDateWib = static function (mixed $v): string {
    $text = trim((string) ($v ?? ''));
    if ($text === '') {
        return '-';
    }
    try {
        $hasZone = preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $text) === 1;
        $date    = $hasZone ? new DateTimeImmutable($text) : new DateTimeImmutable($text, new DateTimeZone('UTC'));
    } catch (Throwable) {
        return '-';
    }
    return $date->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y');
};
$fmtNum   = static fn (mixed $v): string => $fmtDec($v, 0);
$fmtRp    = static fn (mixed $v): string => 'Rp ' . $fmtDec($v, 2);
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Laporan Produksi &amp; Rekap HPP</h1>
    <p class="jfn-caption mt-1 mb-0">
      Rekapitulasi berbasis snapshot historis: Bahan Fisik (RM), Jasa Utilitas (Listrik, Air, Gas), SPBB Lanjutan, dan Pengurang Sisa WH-PROD.
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExportHpp ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('reports/production-hpp/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('reports/production-hpp/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total Bahan Fisik (RM)', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_material'] ?? 0), 'caption' => 'SPBB Lanjutan: ' . \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_spbb_lanjutan'] ?? 0), 'tone' => 'blue']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total Jasa Utilitas', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_overhead'] ?? 0), 'caption' => 'Listrik, air dan gas (non-SPBB)', 'tone' => 'amber']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Total HPP Bersih', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_hpp'] ?? 0), 'caption' => 'Pengurang Sisa: -' . \App\Modules\D3\Support\D3Presenter::rupiah($kpis['total_leftover_deduction'] ?? 0), 'tone' => 'gold']) ?></div>
  <div class="col-12 col-sm-6 col-xl-3"><?= view('d3/partials/ui/kpi', ['title' => 'Rata-rata HPP / Unit', 'value' => \App\Modules\D3\Support\D3Presenter::rupiah($kpis['avg_hpp_per_unit'] ?? 0), 'caption' => ($kpis['total_pro'] ?? 0) . ' PRO | ' . \App\Modules\D3\Support\D3Presenter::qty($kpis['total_output'] ?? 0) . ' pcs', 'tone' => 'green']) ?></div>
</div>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid">
    <div><label class="form-label jfn-label" for="q">Cari PRO / Produk</label><input class="form-control" id="q" name="q" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="No. PRO atau FG"></div>
    <div><label class="form-label jfn-label" for="item_fg_id">Produk FG</label><select class="form-select" id="item_fg_id" name="item_fg_id"><option value="">Semua produk</option><?php foreach ($fgItems as $fg): ?><option value="<?= esc((string) $fg['id']) ?>" <?= (string) $filters['item_fg_id'] === (string) $fg['id'] ? 'selected' : '' ?>><?= esc($fg['code'] . ' - ' . $fg['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label jfn-label" for="pro_type">Tipe PRO</label><select class="form-select" id="pro_type" name="pro_type"><option value="">Semua tipe</option><option value="TUNGGAL" <?= $filters['pro_type'] === 'TUNGGAL' ? 'selected' : '' ?>>Tunggal</option><option value="KONSOLIDASI" <?= $filters['pro_type'] === 'KONSOLIDASI' ? 'selected' : '' ?>>Konsolidasi</option><option value="TAMBAHAN_RETUR" <?= $filters['pro_type'] === 'TAMBAHAN_RETUR' ? 'selected' : '' ?>>Tambahan Retur</option></select></div>
    <div><label class="form-label jfn-label" for="date_from">Dari Tanggal</label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from']) ?>"></div>
    <div><label class="form-label jfn-label" for="date_to">Sampai Tanggal</label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to']) ?>"></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('reports/production-hpp')]) ?>
  </form>
</section>

<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Rekap HPP Historis per PRO</h2><span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data hasil filter</span><?php if (! empty($truncated)): ?><span class="jfn-chip jfn-chip-amber">Menampilkan <?= esc((string) $rowLimit) ?> baris pertama, persempit filter untuk data lengkap</span><?php endif; ?></div>
  <div class="d3-report-tools d3-no-print" data-d3-column-settings data-report-key="production-hpp" data-target-table="productionHppTable"></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" id="productionHppTable" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col">No. PRO</th>
          <th scope="col">Tanggal</th>
          <th scope="col">Tipe</th>
          <th scope="col">Produk FG</th>
          <th scope="col" class="jfn-num">Output</th>
          <th scope="col" class="jfn-num">Bahan Fisik</th>
          <th scope="col" class="jfn-num">Utilitas</th>
          <th scope="col" class="jfn-num">Total HPP</th>
          <th scope="col" class="jfn-num">HPP / Unit</th>
          <th scope="col" class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php
        $typeLabel = match ($r['pro_type']) {
            'TAMBAHAN_RETUR' => 'Tambahan Retur',
            'KONSOLIDASI'    => 'Konsolidasi SO',
            'TUNGGAL'        => 'PRO Tunggal',
            default          => (string) $r['pro_type'],
        };
        $proDate = $fmtDateWib($r['created_at'] ?? null);
        ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($r['pro_number']) ?></span></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($r['created_at'] ?? ''), 'attr') ?>"><?= esc($proDate) ?></td>
          <td><?= esc($typeLabel) ?></td>
          <td><?= esc($r['item_name']) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) ($r['qty_produced'] > 0 ? $r['qty_produced'] : $r['qty_target']), 'attr') ?>"><?= esc($fmtNum($r['qty_produced'] > 0 ? $r['qty_produced'] : $r['qty_target'])) ?> pcs</td>
          <td class="jfn-num" data-order="<?= esc((string) $r['total_hpp_material'], 'attr') ?>"><?= esc($fmtRp($r['total_hpp_material'])) ?></td>
          <td class="jfn-num" data-order="<?= esc((string) $r['total_hpp_overhead'], 'attr') ?>"><?= esc($fmtRp($r['total_hpp_overhead'])) ?></td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $r['effective_total_hpp'], 'attr') ?>"><?= esc($fmtRp($r['effective_total_hpp'])) ?></td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) $r['effective_hpp_per_unit'], 'attr') ?>"><?= esc($fmtRp($r['effective_hpp_per_unit'])) ?></td>
          <td><?php if ($canViewPro ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . $r['id']) ?>">Detail PRO</a><?php endif; ?></td>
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
<?= $this->endSection() ?>
