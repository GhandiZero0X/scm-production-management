<?php
/**
 * Rekap Saldo Batch (Domain D2, Read-Only)
 * Lokasi: app/Views/warehouse/batch_balances/index.php
 */

$items           = $result['items'] ?? [];
$warehouseCounts = $result['warehouse_counts'] ?? [
    'ALL'       => 0,
    'WH-RM'     => 0,
    'WH-PROD'   => 0,
    'WH-FG'     => 0,
    'WH-DEFECT' => 0,
];
$pagination = $result['pagination'] ?? [
    'page'        => 1,
    'per_page'    => 25,
    'total'       => 0,
    'total_pages' => 0,
    'from'        => 0,
    'to'          => 0,
];

$fmtQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (bccomp($val, '0.0000', 4) === 0) {
        return '0';
    }

    $negative = str_starts_with($val, '-');
    $absVal   = $negative ? substr($val, 1) : $val;
    $parts    = explode('.', $absVal);
    $intPart  = number_format((int) ($parts[0] ?? '0'), 0, ',', '.');
    $decTrim  = rtrim($parts[1] ?? '', '0');
    $decPart  = str_pad($decTrim, 2, '0', STR_PAD_RIGHT);

    return ($negative ? '-' : '') . $intPart . ',' . $decPart;
};

$fmtDate = static function (?string $ymd): string {
    if ($ymd === null || trim($ymd) === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ymd))->format('d/m/Y');
    } catch (Throwable) {
        return $ymd;
    }
};

$buildQuery = static function (array $overrides = []) use ($filters): string {
    $merged = array_merge([
        'warehouse_code'     => $filters['warehouse_code'] ?? '',
        'search'             => $filters['search'] ?? '',
        'age_status'         => $filters['age_status'] ?? 'all',
        'reject_disposition' => $filters['reject_disposition'] ?? 'all',
    ], $overrides);

    $cleaned = [];
    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'age_status' && $v === 'all') {
            continue;
        }
        if ($k === 'reject_disposition' && $v === 'all') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $cleaned[$k] = $v;
    }

    return $cleaned !== [] ? '?' . http_build_query($cleaned) : '';
};

$exportQuery = $buildQuery();
$hasActiveFilter = ($filters['warehouse_code'] ?? '') !== ''
    || ($filters['search'] ?? '') !== ''
    || (($filters['age_status'] ?? 'all') !== 'all')
    || (($filters['reject_disposition'] ?? 'all') !== 'all');

$warehousePills = [
    ''          => ['label' => 'Semua Gudang', 'count' => (int) ($warehouseCounts['ALL'] ?? 0)],
    'WH-RM'     => ['label' => 'WH-RM', 'count' => (int) ($warehouseCounts['WH-RM'] ?? 0)],
    'WH-PROD'   => ['label' => 'WH-PROD', 'count' => (int) ($warehouseCounts['WH-PROD'] ?? 0)],
    'WH-FG'     => ['label' => 'WH-FG', 'count' => (int) ($warehouseCounts['WH-FG'] ?? 0)],
    'WH-DEFECT' => ['label' => 'WH-DEFECT', 'count' => (int) ($warehouseCounts['WH-DEFECT'] ?? 0)],
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
  .jfn-wh-pills {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
  }

  .jfn-wh-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 36px;
    padding: 0 14px;
    border-radius: var(--jfn-radius-control);
    border: 1px solid var(--jfn-border);
    background-color: var(--jfn-surface);
    color: var(--jfn-text-secondary);
    font-size: 13px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  }

  .jfn-wh-pill:hover {
    background-color: var(--jfn-row-hover);
    color: var(--jfn-text-primary);
  }

  .jfn-wh-pill.is-active {
    background-color: var(--jfn-row-selected);
    border-color: var(--jfn-gold-light);
    color: var(--jfn-text-primary);
  }

  .jfn-search-icon-wrap {
    position: relative;
  }

  .jfn-search-icon-wrap svg {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--jfn-text-secondary);
    pointer-events: none;
  }

  .jfn-search-icon-wrap .form-control {
    padding-left: 36px;
  }

  .jfn-batch-link {
    font-family: var(--jfn-font-mono);
    font-size: 12px;
    font-weight: 600;
    color: var(--jfn-text-primary);
    text-decoration: none;
    border-bottom: 1px dashed var(--jfn-gold-solid);
  }

  .jfn-batch-link:hover {
    color: var(--jfn-gold-solid);
    border-bottom-style: solid;
  }

  .jfn-so-lock-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 999px;
    background-color: var(--jfn-row-selected);
    border: 1px solid var(--jfn-gold-light);
    color: var(--jfn-gold-text);
    font-family: var(--jfn-font-mono);
    font-size: 11.5px;
    font-weight: 600;
    white-space: nowrap;
  }

  .jfn-batch-table thead th,
  .jfn-batch-table tbody td {
    padding: 10px 9px;
    font-size: 12.5px;
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Rekap Saldo Batch</h1>
    <p class="jfn-caption mt-1 mb-0">
      Ringkasan posisi saldo seluruh Batch/Lot pada 4 gudang
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if (! empty($canExport)): ?>
      <a href="<?= site_url('warehouse/batch-balances/export/csv' . $exportQuery) ?>" class="btn-jfn-secondary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
          <polyline points="7 10 12 15 17 10" />
          <line x1="12" y1="15" x2="12" y2="3" />
        </svg>
        <span>Download CSV</span>
      </a>
      <a href="<?= site_url('warehouse/batch-balances/export/pdf' . $exportQuery) ?>" class="btn-jfn-danger-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="16" y1="13" x2="8" y2="13" />
          <line x1="16" y1="17" x2="8" y2="17" />
        </svg>
        <span>Download PDF</span>
      </a>
    <?php endif; ?>
    <a href="<?= site_url('warehouse/stock-card') ?>" class="btn-jfn-secondary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="17 1 21 5 17 9" />
        <path d="M3 11V9a4 4 0 0 1 4-4h14" />
        <polyline points="7 23 3 19 7 15" />
        <path d="M21 13v2a4 4 0 0 1-4 4H3" />
      </svg>
      <span>Kartu Stok</span>
    </a>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($filterError)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($filterError) ?></span>
  </div>
<?php endif; ?>

<!-- 2. Warehouse Filter Pills Row -->
<div class="jfn-wh-pills" role="group" aria-label="Filter Gudang">
  <?php foreach ($warehousePills as $code => $pill): ?>
    <?php $isActivePill = ($filters['warehouse_code'] ?? '') === $code; ?>
    <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['warehouse_code' => $code, 'page' => 1])) ?>"
       class="jfn-wh-pill <?= $isActivePill ? 'is-active' : '' ?>"
       aria-pressed="<?= $isActivePill ? 'true' : 'false' ?>">
      <span><?= esc($pill['label']) ?></span>
      <span>(<?= esc(number_format($pill['count'], 0, ',', '.')) ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<!-- 3. Card Utama + Filter Toolbar 1 Baris + Tabel 12 Kolom -->
<section class="jfn-card" aria-label="Daftar Rekap Saldo Batch">
  <form method="get" action="<?= site_url('warehouse/batch-balances') ?>" id="batchBalanceFilterForm" class="mb-3">
    <?php if (($filters['warehouse_code'] ?? '') !== ''): ?>
      <input type="hidden" name="warehouse_code" value="<?= esc($filters['warehouse_code']) ?>">
    <?php endif; ?>

    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label for="search-batch" class="form-label jfn-label">Pencarian</label>
        <div class="jfn-search-icon-wrap">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
          </svg>
          <input id="search-batch"
                 name="search"
                 type="text"
                 class="form-control"
                 placeholder="Cari Batch, Barang, atau Sales Order..."
                 value="<?= esc($filters['search'] ?? '') ?>">
        </div>
      </div>

      <div class="col-12 col-md-3">
        <label for="filter-umur-rm" class="form-label jfn-label">Status Umur (WH-RM &amp; WH-PROD)</label>
        <select id="filter-umur-rm" name="age_status" class="form-select">
          <option value="all" <?= ($filters['age_status'] ?? 'all') === 'all' ? 'selected' : '' ?>>Semua Status Umur</option>
          <option value="aktif" <?= ($filters['age_status'] ?? 'all') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
          <option value="near_expiry" <?= ($filters['age_status'] ?? 'all') === 'near_expiry' ? 'selected' : '' ?>>Near-Expiry</option>
          <option value="expired" <?= ($filters['age_status'] ?? 'all') === 'expired' ? 'selected' : '' ?>>Expired</option>
        </select>
      </div>

      <div class="col-12 col-md-3">
        <label for="filter-disposisi" class="form-label jfn-label">Disposisi Reject</label>
        <select id="filter-disposisi" name="reject_disposition" class="form-select">
          <option value="all" <?= ($filters['reject_disposition'] ?? 'all') === 'all' ? 'selected' : '' ?>>Semua Disposisi</option>
          <option value="SIAP_JUAL_REJECT" <?= ($filters['reject_disposition'] ?? 'all') === 'SIAP_JUAL_REJECT' ? 'selected' : '' ?>>Siap Jual Reject</option>
          <option value="NONE" <?= ($filters['reject_disposition'] ?? 'all') === 'NONE' ? 'selected' : '' ?>>Menunggu QC</option>
        </select>
      </div>

      <div class="col-12 col-md-1">
        <button type="submit" class="btn-jfn-primary w-100">Filter</button>
      </div>
    </div>

    <?php if ($hasActiveFilter): ?>
      <div class="mt-2 d-flex justify-content-end">
        <a href="<?= site_url('warehouse/batch-balances') ?>" class="btn-jfn-secondary btn-jfn-sm">Reset Filter</a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($items === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-1 fw-semibold">Tidak ada saldo batch yang cocok dengan filter.</p>
      <p class="jfn-caption mb-0">Coba ubah gudang, kata kunci pencarian, status umur, atau disposisi reject.</p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table jfn-batch-table">
        <thead>
          <tr>
            <th>Batch/Lot</th>
            <th>Sumber</th>
            <th>Barang</th>
            <th>Gudang</th>
            <th>Lokasi</th>
            <th>Tgl Kedaluwarsa</th>
            <th>Status Umur</th>
            <th>Sales Order / Disposisi</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th class="jfn-num">Saldo Akhir</th>
            <th>Satuan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $row): ?>
            <?php
            $ageStatus    = $row['age_status'] ?? null;
            $isExpiredRow = $ageStatus === 'EXPIRED';
            $totalInRaw   = (string) ($row['total_in'] ?? '0.0000');
            $totalOutRaw  = (string) ($row['total_out'] ?? '0.0000');
            $saldoRaw     = (string) ($row['saldo_akhir'] ?? '0.0000');
            $hasIn        = bccomp($totalInRaw, '0.0000', 4) > 0;
            $hasOut       = bccomp($totalOutRaw, '0.0000', 4) > 0;
            $dispType     = (string) ($row['so_disposition_type'] ?? 'NONE');
            ?>
            <tr class="<?= $isExpiredRow ? 'is-danger-row' : '' ?>">
              <td class="jfn-nowrap">
                <a href="<?= site_url('warehouse/stock-card?' . http_build_query(['batch_id' => (int) $row['batch_id']])) ?>"
                   class="jfn-batch-link"
                   title="Lihat riwayat mutasi batch di Kartu Stok">
                  <?= esc($row['batch_number']) ?>
                </a>
              </td>
              <td class="jfn-nowrap jfn-caption"><?= esc($row['source_label']) ?></td>
              <td>
                <div class="fw-semibold"><?= esc($row['item_name']) ?></div>
                <div class="jfn-caption jfn-mono"><?= esc($row['item_code']) ?></div>
              </td>
              <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['warehouse_code']) ?></td>
              <td class="jfn-nowrap jfn-mono jfn-caption"><?= esc($row['location_code']) ?></td>
              <td class="jfn-nowrap"><?= esc($fmtDate($row['expired_date'] ?? null)) ?></td>
              <td class="jfn-nowrap">
                <?php if ($ageStatus === 'EXPIRED'): ?>
                  <span class="jfn-chip jfn-chip-red">Expired</span>
                <?php elseif ($ageStatus === 'NEAR_EXPIRY'): ?>
                  <span class="jfn-chip jfn-chip-amber">Near-Expiry</span>
                <?php elseif ($ageStatus === 'AKTIF'): ?>
                  <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                  <span class="jfn-caption">-</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap">
                <?php if ($dispType === 'SO_LOCK'): ?>
                  <span class="jfn-so-lock-pill">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                      <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                    </svg>
                    <span><?= esc($row['so_disposition_label']) ?></span>
                  </span>
                <?php elseif ($dispType === 'REJECT_READY'): ?>
                  <span class="jfn-chip jfn-chip-amber">Siap Jual Reject</span>
                <?php elseif ($dispType === 'REJECT_PENDING_QC'): ?>
                  <span class="jfn-chip jfn-chip-blue">Menunggu QC</span>
                <?php else: ?>
                  <span class="jfn-caption">-</span>
                <?php endif; ?>
              </td>
              <td class="jfn-num fw-semibold <?= $hasIn ? 'text-success' : 'text-secondary' ?>">
                <?= esc($fmtQty($totalInRaw)) ?>
              </td>
              <td class="jfn-num fw-semibold <?= $hasOut ? 'text-danger' : 'text-secondary' ?>">
                <?= esc($fmtQty($totalOutRaw)) ?>
              </td>
              <td class="jfn-num fw-bold">
                <?= esc($fmtQty($saldoRaw)) ?>
              </td>
              <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    $currPage   = (int) ($pagination['page'] ?? 1);
    $totalPages = (int) ($pagination['total_pages'] ?? 0);
    $totalRows  = (int) ($pagination['total'] ?? 0);
    $fromRow    = (int) ($pagination['from'] ?? 0);
    $toRow      = (int) ($pagination['to'] ?? 0);
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
      <span class="jfn-caption">
        Menampilkan <?= esc((string) $fromRow) ?>&ndash;<?= esc((string) $toRow) ?> dari <?= esc((string) $totalRows) ?> batch
      </span>

      <?php if ($totalPages > 1): ?>
        <div class="d-flex align-items-center gap-1 flex-wrap">
          <?php if ($currPage > 1): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $currPage - 1])) ?>"
               class="btn-jfn-secondary btn-jfn-sm">Sebelumnya</a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Sebelumnya</button>
          <?php endif; ?>

          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $p])) ?>"
               class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>

          <?php if ($currPage < $totalPages): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $currPage + 1])) ?>"
               class="btn-jfn-secondary btn-jfn-sm">Berikutnya</a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Berikutnya</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>
