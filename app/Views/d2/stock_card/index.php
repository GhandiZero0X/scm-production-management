<?php
/**
 * Kartu Stok & Mutasi + Rekap Saldo Batch (Domain D2)
 * Lokasi: app/Views/d2/stock_card/index.php
 */

$activeTab       = $filters['tab'] ?? 'ledger';
$movements       = $ledgerData['movements'] ?? [];
$ledgerPager     = $ledgerData['pagination'] ?? ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0];
$balanceDetails  = $balanceData['details'] ?? [];
$balancePager    = $balanceData['pagination'] ?? ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0];

$fmtQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (bccomp($val, '0.0000', 4) === 0) {
        return '0';
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');
    $dec   = rtrim($parts[1] ?? '', '0');

    return $dec === '' ? $int : $int . ',' . $dec;
};

$fmtDateTime = static function (?string $iso): string {
    if ($iso === null || $iso === '') {
        return '0';
    }
    try {
        $dt = new DateTimeImmutable($iso);

        return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');
    } catch (Throwable) {
        return $iso;
    }
};

$fmtDate = static function (?string $ymd): string {
    if ($ymd === null || $ymd === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ymd))->format('d/m/Y');
    } catch (Throwable) {
        return $ymd;
    }
};

$refLabelMap = [
    'RECEIVING_RM'   => 'Receiving RM',
    'SPBB_OUT_RM'    => 'SPBB Keluar',
    'SPBB_IN_PROD'   => 'SPBB Masuk Prod',
    'PROD_CONSUME'   => 'Pemakaian Prod',
    'IR_RECEIPT'     => 'IR Receipt',
    'RETURN_RECEIPT' => 'Return Receipt',
    'DO_OUT'         => 'Kirim DO',
];

$sourceLabelMap = [
    'RECEIVING_RM'   => 'Receiving RM',
    'IR_RECEIPT'     => 'IR Receipt',
    'RETURN_RECEIPT' => 'Return Receipt',
];

$ageChip = static function (?string $ageStatus): array {
    return match ($ageStatus) {
        'EXPIRED'     => ['jfn-chip-red', 'Expired'],
        'NEAR_EXPIRY' => ['jfn-chip-amber', 'Near-Expiry'],
        default       => ['jfn-chip-green', 'Aktif'],
    };
};

$exportQuery = http_build_query(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null));
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div style="flex: 1 1 320px; min-width: 0;">
    <h1 class="jfn-h1">Kartu Stok &amp; Umur Batch</h1>
    <p class="jfn-caption mt-1 mb-0">
      Riwayat pergerakan stok masuk, keluar, saldo akhir berjalan, serta rekap saldo aktif per gudang, lokasi rak, batch, dan alokasi Sales Order.
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php
    $canExportCurrentTab = in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)
        || (($roleCode ?? '') === 'production' && $activeTab === 'ledger');
    ?>
    <?php if ($canExportCurrentTab): ?>
      <a href="<?= site_url('warehouse/stock-card/export/xlsx' . ($exportQuery !== '' ? '?' . $exportQuery : '')) ?>" class="btn-jfn-secondary">
        <i class="bi bi-file-earmark-excel"></i>
        <span>Export Excel</span>
      </a>
      <a href="<?= site_url('warehouse/stock-card/export/pdf' . ($exportQuery !== '' ? '?' . $exportQuery : '')) ?>" class="btn-jfn-danger-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="16" y1="13" x2="8" y2="13" />
          <line x1="16" y1="17" x2="8" y2="17" />
        </svg>
        <span>Export PDF</span>
      </a>
    <?php endif; ?>
    <a href="<?= site_url('warehouse/batch-balances') ?>" class="btn-jfn-secondary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="8" y1="6" x2="21" y2="6" /><line x1="8" y1="12" x2="21" y2="12" /><line x1="8" y1="18" x2="21" y2="18" />
        <line x1="3" y1="6" x2="3.01" y2="6" /><line x1="3" y1="12" x2="3.01" y2="12" /><line x1="3" y1="18" x2="3.01" y2="18" />
      </svg>
      <span>Rekap Saldo Batch</span>
    </a>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($filterError)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($filterError) ?></span>
  </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="row g-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Total Mutasi Tercatat</div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['total_mutations'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Seluruh riwayat masuk &amp; keluar</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Batch Aktif</div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['active_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Sisa umur &gt; 14 hari &amp; bersaldo</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Near-Expiry</div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['near_expiry_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Sisa umur 1–14 hari (prioritas FEFO)</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-title">Batch Expired</div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['expired_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Diblokir otomatis dari pemakaian</div>
    </div>
  </div>
</div>

<!-- Tab Switcher -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="Mode Tampilan Stok">
    <a href="<?= site_url('warehouse/stock-card?' . http_build_query(array_merge($filters, ['tab' => 'ledger', 'page' => 1]))) ?>"
       class="<?= $activeTab === 'ledger' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
       role="tab" aria-selected="<?= $activeTab === 'ledger' ? 'true' : 'false' ?>">
      Kartu Stok &amp; Mutasi
    </a>
    <a href="<?= site_url('warehouse/batch-balances' . (($filters['warehouse_code'] ?? '') !== '' ? '?warehouse_code=' . rawurlencode((string) $filters['warehouse_code']) : '')) ?>"
       class="btn-jfn-secondary btn-jfn-sm"
       role="tab" aria-selected="false">
      Rekap Saldo Batch
    </a>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($activeTab === 'ledger'): ?>
      <span class="jfn-chip jfn-chip-bluegray"><?= esc((string) ($ledgerPager['total'] ?? 0)) ?> Mutasi Ditemukan</span>
    <?php else: ?>
      <span class="jfn-chip jfn-chip-bluegray"><?= esc((string) ($balancePager['total'] ?? 0)) ?> Baris Saldo</span>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Card -->
<section class="jfn-info-card">
  <form method="get" action="<?= site_url('warehouse/stock-card') ?>" id="stockCardFilterForm">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <div class="row g-3">
      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterItemId" class="form-label jfn-label">Item Barang</label>
        <select id="filterItemId" name="item_id" class="form-select" data-jfn-searchable>
          <option value="">Semua Item Fisik</option>
          <?php foreach ($lookups['items'] as $it): ?>
            <option value="<?= (int) $it['id'] ?>" <?= (string) $it['id'] === $filters['item_id'] ? 'selected' : '' ?>>
              <?= esc($it['code'] . ' — ' . $it['name'] . ' (' . $it['unit_code'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterWarehouseCode" class="form-label jfn-label">Gudang</label>
        <select id="filterWarehouseCode" name="warehouse_code" class="form-select">
          <option value="">Semua Gudang</option>
          <?php foreach ($warehouses as $wh): ?>
            <option value="<?= esc($wh['code']) ?>" <?= $wh['code'] === $filters['warehouse_code'] ? 'selected' : '' ?>>
              <?= esc($wh['code'] . ' • ' . $wh['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterLocationId" class="form-label jfn-label">Lokasi Rak</label>
        <select id="filterLocationId" name="location_id" class="form-select" data-jfn-searchable>
          <option value="">Semua Lokasi</option>
          <?php foreach ($warehouses as $wh): ?>
            <?php foreach ($wh['locations'] ?? [] as $loc): ?>
              <option value="<?= (int) $loc['location_id'] ?>"
                      data-warehouse="<?= esc($wh['code']) ?>"
                      <?= (string) $loc['location_id'] === $filters['location_id'] ? 'selected' : '' ?>>
                <?= esc($loc['code'] . ' — ' . $loc['name'] . ' (' . $wh['code'] . ')') ?>
              </option>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterBatchId" class="form-label jfn-label">Batch/Lot</label>
        <select id="filterBatchId" name="batch_id" class="form-select" data-jfn-searchable>
          <option value="">Semua Batch/Lot</option>
          <?php foreach ($lookups['batches'] as $bt): ?>
            <option value="<?= (int) $bt['id'] ?>" <?= (string) $bt['id'] === $filters['batch_id'] ? 'selected' : '' ?>>
              <?= esc($bt['batch_number'] . ' (Exp: ' . $fmtDate($bt['expired_date']) . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterSoId" class="form-label jfn-label">Sales Order</label>
        <select id="filterSoId" name="sales_order_id" class="form-select" data-jfn-searchable>
          <option value="">Semua Sales Order</option>
          <?php foreach ($lookups['sales_orders'] as $so): ?>
            <option value="<?= (int) $so['id'] ?>" <?= (string) $so['id'] === $filters['sales_order_id'] ? 'selected' : '' ?>>
              <?= esc($so['so_number'] . ' (' . $so['so_type'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-2">
        <label for="filterAgeStatus" class="form-label jfn-label">Status Umur</label>
        <select id="filterAgeStatus" name="age_status" class="form-select">
          <option value="">Semua Status</option>
          <option value="AKTIF" <?= $filters['age_status'] === 'AKTIF' ? 'selected' : '' ?>>Aktif</option>
          <option value="NEAR_EXPIRY" <?= $filters['age_status'] === 'NEAR_EXPIRY' ? 'selected' : '' ?>>Near-Expiry</option>
          <option value="EXPIRED" <?= $filters['age_status'] === 'EXPIRED' ? 'selected' : '' ?>>Expired</option>
        </select>
      </div>

      <?php if ($activeTab === 'ledger'): ?>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterStartDate" class="form-label jfn-label">Tanggal Awal</label>
          <input type="date" id="filterStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date']) ?>">
        </div>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterEndDate" class="form-label jfn-label">Tanggal Akhir</label>
          <input type="date" id="filterEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date']) ?>">
        </div>
      <?php else: ?>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterRejectDisposition" class="form-label jfn-label">Disposisi Reject</label>
          <select id="filterRejectDisposition" name="reject_disposition" class="form-select">
            <option value="">Semua Disposisi</option>
            <option value="SIAP_JUAL_REJECT" <?= $filters['reject_disposition'] === 'SIAP_JUAL_REJECT' ? 'selected' : '' ?>>Siap Jual Reject</option>
            <option value="NONE" <?= $filters['reject_disposition'] === 'NONE' ? 'selected' : '' ?>>Belum Disposisi</option>
          </select>
        </div>
        <div class="col-12 col-md-6 col-xl-2 d-flex align-items-end pb-2">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="filterIncludeZero" name="include_zero" value="1" <?= $filters['include_zero'] === '1' ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" style="font-size: 14px;" for="filterIncludeZero">Tampilkan saldo 0</label>
          </div>
        </div>
      <?php endif; ?>

      <div class="col-12 col-xl-3">
        <label for="filterSearchQ" class="form-label jfn-label">Pencarian Cepat</label>
        <input type="text" id="filterSearchQ" name="q" class="form-control"
               placeholder="No. referensi, batch, item, SO..."
               value="<?= esc($filters['q']) ?>">
      </div>
    </div>

    <div class="jfn-card-footer mt-3 pt-3">
      <a href="<?= site_url('warehouse/stock-card?tab=' . esc($activeTab)) ?>" class="btn-jfn-secondary">Reset</a>
      <button type="submit" class="btn-jfn-primary">Terapkan Filter</button>
    </div>
  </form>
</section>

<?php if ($activeTab === 'ledger'): ?>
  <!-- TAB 1: KARTU STOK & MUTASI -->
  <section class="jfn-card" data-live-refresh-zone="d2-stock-card-movements" data-live-domain="D2">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3">Riwayat Mutasi Kartu Stok</h2>
        <div class="jfn-caption">Menampilkan mutasi masuk dan keluar beserta saldo berjalan per kunci stok.</div>
      </div>
    </div>

    <?php if ($movements === []): ?>
      <div class="jfn-empty-state">
        <p class="mb-1 fw-semibold">Tidak ada data mutasi stok yang cocok dengan filter.</p>
        <p class="jfn-caption mb-0">Coba ubah rentang tanggal, gudang, atau kata kunci pencarian.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Transaksi</th>
              <th>No. Referensi</th>
              <th>Barang</th>
              <th>Gudang</th>
              <th>Lokasi</th>
              <th>Batch/Lot</th>
              <th>Status Umur</th>
              <th>Sales Order</th>
              <th class="jfn-num">Masuk (IN)</th>
              <th class="jfn-num">Keluar (OUT)</th>
              <th class="jfn-num">Saldo Akhir</th>
              <th>Satuan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($movements as $row): ?>
              <?php
              [$chipClass, $chipLabel] = $ageChip($row['age_status'] ?? 'AKTIF');
              $isExpiredRow = ($row['age_status'] ?? '') === 'EXPIRED';
              $refLabel     = $refLabelMap[$row['reference_type']] ?? $row['reference_type'];
              ?>
              <tr class="<?= $isExpiredRow ? 'is-danger-row' : '' ?>">
                <td class="jfn-nowrap jfn-caption"><?= esc($fmtDateTime($row['created_at'])) ?></td>
                <td class="jfn-nowrap fw-semibold"><?= esc($refLabel) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['reference_number']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= esc($row['item_name']) ?></div>
                  <div class="jfn-caption jfn-mono"><?= esc($row['item_code']) ?></div>
                </td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['warehouse_code']) ?></span></td>
                <td class="jfn-nowrap jfn-mono"><?= esc($row['location_code']) ?></td>
                <td class="jfn-nowrap jfn-mono"><?= esc($row['batch_number']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-chip <?= esc($chipClass) ?>"><?= esc($chipLabel) ?></span></td>
                <td class="jfn-nowrap">
                  <?php if (! empty($row['so_number'])): ?>
                    <span class="jfn-doc-pill jfn-doc-so"><?= esc($row['so_number']) ?></span>
                  <?php else: ?>
                    <span class="jfn-caption">-</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty($row['qty_in'])) ?></td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty($row['qty_out'])) ?></td>
                <td class="jfn-num fw-bold"><?= esc($fmtQty($row['running_balance'])) ?></td>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if (($ledgerPager['total_pages'] ?? 0) > 1): ?>
        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
          <span class="jfn-caption">
            Halaman <?= (int) $ledgerPager['page'] ?> dari <?= (int) $ledgerPager['total_pages'] ?>
          </span>
          <div class="d-flex gap-1 flex-wrap">
            <?php for ($p = 1; $p <= (int) $ledgerPager['total_pages']; $p++): ?>
              <a href="<?= site_url('warehouse/stock-card?' . http_build_query(array_merge($filters, ['tab' => 'ledger', 'page' => $p]))) ?>"
                 class="<?= $p === (int) $ledgerPager['page'] ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php else: ?>
  <!-- TAB 2: REKAP SALDO BATCH -->
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php
    $whPills = ['' => 'Semua Gudang', 'WH-RM' => 'WH-RM', 'WH-PROD' => 'WH-PROD', 'WH-FG' => 'WH-FG', 'WH-DEFECT' => 'WH-DEFECT'];
    foreach ($whPills as $code => $label):
        $isActivePill = $filters['warehouse_code'] === $code;
    ?>
      <a href="<?= site_url('warehouse/stock-card?' . http_build_query(array_merge($filters, ['tab' => 'balances', 'warehouse_code' => $code, 'page' => 1]))) ?>"
         class="<?= $isActivePill ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
        <?= esc($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <section class="jfn-card" data-live-refresh-zone="d2-stock-card-balances" data-live-domain="D2">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3">Rekap Saldo Real-Time per Batch &amp; Lokasi</h2>
        <div class="jfn-caption">Diurutkan berdasarkan tanggal kedaluwarsa terdekat (FEFO), lengkap dengan alokasi Sales Order dan disposisi reject.</div>
      </div>
    </div>

    <?php if ($balanceDetails === []): ?>
      <div class="jfn-empty-state">
        <p class="mb-1 fw-semibold">Tidak ada saldo batch yang cocok dengan filter.</p>
        <p class="jfn-caption mb-0">Centang "Tampilkan saldo 0" atau ubah filter gudang/item untuk melihat data lainnya.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Batch/Lot</th>
              <th>Sumber</th>
              <th>Barang</th>
              <th>Gudang</th>
              <th>Lokasi</th>
              <th>Tgl Kedaluwarsa</th>
              <th>Status Umur</th>
              <th>Alokasi SO / Disposisi</th>
              <th class="jfn-num">Masuk (IN)</th>
              <th class="jfn-num">Keluar (OUT)</th>
              <th class="jfn-num">Saldo Akhir</th>
              <th>Satuan</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($balanceDetails as $row): ?>
              <?php
              [$chipClass, $chipLabel] = $ageChip($row['age_status'] ?? 'AKTIF');
              $isExpiredRow = ($row['age_status'] ?? '') === 'EXPIRED';
              $sourceLabel  = $sourceLabelMap[$row['source_type']] ?? $row['source_type'];
              ?>
              <tr class="<?= $isExpiredRow ? 'is-danger-row' : '' ?>">
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['batch_number']) ?></td>
                <td class="jfn-nowrap jfn-caption"><?= esc($sourceLabel) ?></td>
                <td>
                  <div class="fw-semibold"><?= esc($row['item_name']) ?></div>
                  <div class="jfn-caption jfn-mono"><?= esc($row['item_code']) ?></div>
                </td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['warehouse_code']) ?></span></td>
                <td class="jfn-nowrap jfn-mono"><?= esc($row['location_code']) ?></td>
                <td class="jfn-nowrap"><?= esc($fmtDate($row['expired_date'])) ?></td>
                <td class="jfn-nowrap"><span class="jfn-chip <?= esc($chipClass) ?>"><?= esc($chipLabel) ?></span></td>
                <td class="jfn-nowrap">
                  <?php if (! empty($row['so_number'])): ?>
                    <span class="jfn-doc-pill jfn-doc-so"><?= esc($row['so_number']) ?></span>
                  <?php elseif ($row['warehouse_code'] === 'WH-DEFECT'): ?>
                    <?php if ($row['reject_disposition'] === 'SIAP_JUAL_REJECT'): ?>
                      <span class="jfn-chip jfn-chip-amber">Siap Jual Reject</span>
                    <?php else: ?>
                      <span class="jfn-chip jfn-chip-bluegray">Belum Disposisi</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="jfn-caption">-</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty($row['qty_in'])) ?></td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty($row['qty_out'])) ?></td>
                <td class="jfn-num fw-bold"><?= esc($fmtQty($row['qty_on_hand'])) ?></td>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                <td class="jfn-nowrap text-end">
                  <a href="<?= site_url('warehouse/stock-card?' . http_build_query([
                      'tab'            => 'ledger',
                      'batch_id'       => $row['batch_id'],
                      'warehouse_code' => $row['warehouse_code'],
                  ])) ?>" class="btn-jfn-secondary btn-jfn-sm">
                    Mutasi
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if (($balancePager['total_pages'] ?? 0) > 1): ?>
        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
          <span class="jfn-caption">
            Halaman <?= (int) $balancePager['page'] ?> dari <?= (int) $balancePager['total_pages'] ?>
          </span>
          <div class="d-flex gap-1 flex-wrap">
            <?php for ($p = 1; $p <= (int) $balancePager['total_pages']; $p++): ?>
              <a href="<?= site_url('warehouse/stock-card?' . http_build_query(array_merge($filters, ['tab' => 'balances', 'page' => $p]))) ?>"
                 class="<?= $p === (int) $balancePager['page'] ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('stockCardFilterForm');
    const startInput = document.getElementById('filterStartDate');
    const endInput = document.getElementById('filterEndDate');

    if (form && startInput && endInput) {
      form.addEventListener('submit', (e) => {
        if (startInput.value && endInput.value && startInput.value > endInput.value) {
          e.preventDefault();
          JfnERP.toast('Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.', 'warning');
          startInput.focus();
        }
      });
    }
  });
</script>
<?= $this->endSection() ?>
