<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->include('d3/partials/datatables_styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$openOrders = $openOrders ?? [];
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Daftar Production Order (PRO) <?php if (! $canManage): ?><span class="jfn-chip jfn-chip-gray ms-2">Read-Only</span><?php endif; ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Pembuatan PRO khusus Production Staff (PPIC Manager hanya memantau). Saat PRO dibuat, 4 Work Order (L1, L2, L3, WO-QC) &amp; snapshot BOM dikunci otomatis. KPI dihitung dari semua PRO, tabel mengikuti filter.
    </p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canExport ?? false): ?>
    <a class="btn-jfn-secondary d-inline-flex align-items-center gap-2" href="<?= site_url('production/orders/export.csv' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      <span>Export CSV</span>
    </a>
    <a class="btn-jfn-danger-outline d-inline-flex align-items-center gap-2" href="<?= site_url('production/orders/export.pdf' . ($queryStr !== '' ? '?' . $queryStr : '')) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      <span>Unduh PDF</span>
    </a>
    <?php endif; ?>
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/orders/create') ?>">+ Buat PRO Baru</a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Total PRO</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['total'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Target dalam satuan dasar PCS</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">PRO Draft / Siap Rilis</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['draft'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Menunggu rilis WO L1</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">PRO Berjalan</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['in_progress'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Eksekusi L1-L3, WO-QC dipantau</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Siap Input PRO Result</div>
      <div class="jfn-kpi-value"><?= esc((string) ($kpis['ready_res'] ?? 0)) ?> PRO</div>
      <div class="jfn-kpi-caption">Semua WO L1-L3 &amp; WO-QC lulus oleh QC Inspector</div>
    </div>
  </div>
</div>

<div class="jfn-alert jfn-alert-info mb-3">
  <span><strong>Info SPBB &amp; Rework:</strong> Takaran bahan di Master BOM sudah dilebihkan sebagai cadangan perbaikan QC dan diterbitkan sejak SPBB Awal (netto setelah stok sisa FEFO WH-PROD). Bila WO L1-L3 tidak lulus QC, status menjadi <strong>Rework</strong> dan Production memperbaiki memakai bahan cadangan. Bila WO-QC tidak lulus, QC Inspector yang melakukan inspeksi ulang. Keputusan lulus selalu oleh QC Inspector.</span>
</div>

<section class="jfn-info-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div>
      <label class="form-label jfn-label" for="q">Cari PRO atau Produk</label>
      <input class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="No. PRO, kode atau nama FG">
    </div>
    <div>
      <label class="form-label jfn-label" for="pro_type">Tipe PRO</label>
      <select class="form-select" id="pro_type" name="pro_type">
        <option value="">Semua tipe</option>
        <option value="TUNGGAL" <?= $filters['pro_type'] === 'TUNGGAL' ? 'selected' : '' ?>>Tunggal</option>
        <option value="KONSOLIDASI" <?= $filters['pro_type'] === 'KONSOLIDASI' ? 'selected' : '' ?>>Konsolidasi</option>
        <option value="TAMBAHAN_RETUR" <?= $filters['pro_type'] === 'TAMBAHAN_RETUR' ? 'selected' : '' ?>>Tambahan Retur</option>
      </select>
    </div>
    <div>
      <label class="form-label jfn-label" for="status">Status PRO</label>
      <select class="form-select" id="status" name="status">
        <option value="">Semua status</option>
        <option value="Draft" <?= $filters['status'] === 'Draft' ? 'selected' : '' ?>>Belum Dirilis</option>
        <option value="In Progress" <?= $filters['status'] === 'In Progress' ? 'selected' : '' ?>>Sedang Berjalan</option>
        <option value="Completed" <?= $filters['status'] === 'Completed' ? 'selected' : '' ?>>Selesai</option>
      </select>
    </div>
    <div class="ppic-filter-actions">
      <button class="btn-jfn-primary" type="submit">Filter</button>
      <a class="btn-jfn-secondary" href="<?= site_url('production/orders') ?>">Reset</a>
    </div>
  </form>
</section>

<ul class="nav nav-tabs mt-3" id="proIndexTabs" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="nav-link active fw-semibold" id="tab-pro-list-btn" data-bs-toggle="tab" data-bs-target="#tab-pro-list" type="button" role="tab">
      Daftar Production Order (<?= count($rows) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold" id="tab-so-open-btn" data-bs-toggle="tab" data-bs-target="#tab-so-open" type="button" role="tab">
      Sales Order Approved Siap Produksi (<?= count($openOrders) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold" id="tab-ret-open-btn" data-bs-toggle="tab" data-bs-target="#tab-ret-open" type="button" role="tab">
      Retur Approved Siap Produksi (<?= count($openReturns ?? []) ?>)
    </button>
  </li>
</ul>

<div class="tab-content">
<div class="tab-pane fade show active" id="tab-pro-list" role="tabpanel">
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Daftar Production Order</h2>
    <span class="jfn-chip jfn-chip-green"><?= count($rows) ?> data hasil filter</span>
  </div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-searching="false" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. PRO</th>
          <th>Tipe</th>
          <th>Produk Jadi (FG)</th>
          <th class="jfn-num">Target (PCS)</th>
          <th>Progres WO</th>
          <th>Status</th>
          <th class="jfn-num">Estimasi / HPP Unit</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <?php
        $typeChip = match ($row['pro_type']) {
            'TAMBAHAN_RETUR' => 'jfn-chip-red',
            'KONSOLIDASI'    => 'jfn-chip-blue',
            default          => 'jfn-chip-gray',
        };
        $typeLabel = match ($row['pro_type']) {
            'TAMBAHAN_RETUR' => 'Tambahan Retur',
            'KONSOLIDASI'    => 'Konsolidasi SO',
            'TUNGGAL'        => 'PRO Tunggal',
            default          => (string) $row['pro_type'],
        };
        $stChip = match ($row['status']) {
            'Completed'   => 'jfn-chip-green',
            'In Progress' => 'jfn-chip-blue',
            default       => 'jfn-chip-gray',
        };
        $stLabel = match ($row['status']) {
            'Draft'       => 'Belum Dirilis',
            'In Progress' => 'Sedang Berjalan',
            'Completed'   => 'Selesai',
            default       => (string) $row['status'],
        };
        ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span></td>
          <td><span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?> (BOM v<?= esc((string) $row['bom_version']) ?>)</span></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['qty_target']) ?>"><?= esc($fmtNum($row['qty_target'])) ?></td>
          <td data-order="<?= esc((string) ((int) ($row['wo_total_count'] ?? 0) > 0 ? round(((int) ($row['wo_passed_count'] ?? 0) / (int) $row['wo_total_count']) * 100, 2) : 0), 'attr') ?>">
            <?php
            $woPassed = (int) ($row['wo_passed_count'] ?? 0);
            $woTotal  = max(1, (int) ($row['wo_total_count'] ?? 4));
            $woPct    = (int) round(($woPassed / $woTotal) * 100);
            $barCls   = ($row['has_rework'] ?? 0) > 0
                ? 'bg-danger'
                : (($row['has_pending_material'] ?? 0) > 0
                    ? 'bg-warning'
                    : ($woPassed >= $woTotal ? 'bg-success' : 'bg-primary'));
            ?>
            <div class="d-flex justify-content-between small mb-1">
              <span class="fw-semibold"><?= esc((string) $woPassed) ?> / <?= esc((string) $woTotal) ?> Lulus</span>
              <span class="jfn-caption"><?= $woPct ?>%</span>
            </div>
            <div class="progress" style="height: 6px;">
              <div class="progress-bar <?= $barCls ?>" role="progressbar" style="width: <?= $woPct ?>%;" aria-valuenow="<?= $woPct ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
            <?php if ((int) ($row['has_rework'] ?? 0) > 0): ?><span class="jfn-chip jfn-chip-red mt-1">Perbaikan (Rework)</span><?php endif; ?>
            <?php if ((int) ($row['has_pending_material'] ?? 0) > 0): ?><span class="jfn-chip jfn-chip-amber mt-1">Menunggu Bahan</span><?php endif; ?>
          </td>
          <td><span class="jfn-chip <?= $stChip ?>"><?= esc($stLabel) ?></span></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['hpp_per_unit']) ?>"><?= esc($fmtRp($row['hpp_per_unit'])) ?></td>
          <td><?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . $row['id']) ?>">Detail</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<div class="tab-pane fade" id="tab-so-open" role="tabpanel">
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Sales Order Approved &amp; Partially Delivered</h2>
      <span class="jfn-caption">Diurutkan dari SO terbaru. Klik Buat PRO untuk langsung mengisi Produk Jadi &amp; Qty Target otomatis.</span>
    </div>
    <span class="jfn-chip jfn-chip-blue"><?= count($openOrders) ?> item SO terbuka</span>
  </div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. SO</th>
          <th>Tanggal SO</th>
          <th>Customer</th>
          <th>Produk Jadi (FG)</th>
          <th>Status SO</th>
          <th class="jfn-num">Sisa Belum Terpenuhi (PCS)</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php if ($openOrders === []): ?>
        <tr><td colspan="7" class="text-center jfn-caption py-3">Tidak ada Sales Order Approved yang belum dibuatkan PRO.</td></tr>
      <?php endif; ?>
      <?php foreach ($openOrders as $so): ?>
        <?php $soDate = ! empty($so['so_date']) ? date('d/m/Y', strtotime((string) $so['so_date'])) : '-'; ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($so['so_number']) ?></span></td>
          <td class="jfn-nowrap"><?= esc($soDate) ?></td>
          <td><?= esc($so['customer_name']) ?></td>
          <td><?= esc($so['item_name']) ?></td>
          <td><span class="jfn-chip jfn-chip-green"><?= esc($so['status']) ?></span></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($so['qty_unallocated_base'])) ?> pcs</td>
          <td>
            <?php if ($canManage): ?>
              <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/orders/create?sales_order_item_id=' . (int) $so['sales_order_item_id']) ?>">Buat PRO</a>
            <?php else: ?>
              <span class="jfn-caption">Read-Only</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<div class="tab-pane fade" id="tab-ret-open" role="tabpanel">
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Retur Defect Approved Siap Produksi Pengganti</h2>
      <span class="jfn-caption">Klik Buat PRO Retur untuk langsung membuat PRO Tambahan (Retur) dengan produk dan qty otomatis.</span>
    </div>
    <span class="jfn-chip jfn-chip-amber"><?= count($openReturns ?? []) ?> retur terbuka</span>
  </div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th>No. Retur</th>
          <th>No. SO</th>
          <th>Customer</th>
          <th>Produk Jadi (FG)</th>
          <th class="jfn-num">Qty Retur (PCS)</th>
          <th class="no-sort">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($openReturns)): ?>
        <tr><td colspan="6" class="text-center jfn-caption py-3">Tidak ada dokumen Retur Approved yang belum dibuatkan PRO pengganti.</td></tr>
      <?php endif; ?>
      <?php foreach (($openReturns ?? []) as $ret): ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc($ret['return_number']) ?></span></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($ret['so_number']) ?></span></td>
          <td><?= esc($ret['customer_name']) ?></td>
          <td><?= esc(($ret['item_code'] ?? '') . ' - ' . ($ret['item_name'] ?? '')) ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($ret['qty_returned_base'] ?? 0)) ?> pcs</td>
          <td>
            <?php if ($canManage): ?>
              <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/orders/create?sales_return_id=' . (int) $ret['sales_return_id']) ?>">Buat PRO Retur</a>
            <?php else: ?>
              <span class="jfn-caption">Read-Only</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?= $this->include('d3/partials/datatables_scripts') ?>
<script>
(function () {
  const storageKey = 'jfn_pro_index_active_tab';
  const tabsEl = document.getElementById('proIndexTabs');
  if (!tabsEl || typeof bootstrap === 'undefined') return;

  const activateTarget = (target) => {
    if (!target) return;
    const btn = tabsEl.querySelector('[data-bs-target="' + target + '"]');
    if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
  };

  const initialTarget = window.location.hash || sessionStorage.getItem(storageKey);
  if (initialTarget && tabsEl.querySelector('[data-bs-target="' + initialTarget + '"]')) {
    activateTarget(initialTarget);
  }

  tabsEl.querySelectorAll('[data-bs-toggle="tab"]').forEach((btn) => {
    btn.addEventListener('shown.bs.tab', (e) => {
      const target = e.target.getAttribute('data-bs-target');
      if (!target) return;
      try { sessionStorage.setItem(storageKey, target); } catch (_) {}
      if (history.replaceState) history.replaceState(null, '', target);
    });
  });
})();
</script>
<?= $this->endSection() ?>
