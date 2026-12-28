<?php
/**
 * Rekap Saldo Batch (Domain D2, Read-Only)
 * Lokasi: app/Views/warehouse/batch_balances/index.php
 */

$items           = $result['items'] ?? [];
$itemGroups      = $result['item_groups'] ?? [];
$warehouseCounts = $result['warehouse_counts'] ?? [
    'ALL'       => 0,
    'WH-RM'     => 0,
    'WH-PROD'   => 0,
    'WH-FG'     => 0,
    'WH-DEFECT' => 0,
];
$pagination = $result['pagination'] ?? [
    'page'        => 1,
    'per_page'    => 200,
    'total'       => 0,
    'total_pages' => 0,
    'from'        => 0,
    'to'          => 0,
];

$itemTypeBadge = static function (string $itemType): array {
    return match (strtoupper($itemType)) {
        'FG'            => ['jfn-chip-blue', 'FG'],
        'QC_CONSUMABLE' => ['jfn-chip-bluegray', 'QC'],
        default         => ['jfn-chip-amber', 'RM'],
    };
};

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
    ''          => ['label' => lang('Warehouse.batch_balances.all_warehouses'), 'count' => (int) ($warehouseCounts['ALL'] ?? 0)],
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
    min-height: 44px;
    padding: 0 16px;
    border-radius: 4px;
    border: 1px solid var(--jfn-border-input);
    background-color: var(--jfn-surface);
    color: var(--jfn-text-primary);
    font-size: 14.5px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
  }

  .jfn-wh-pill:hover {
    background-color: var(--jfn-row-hover);
    color: var(--jfn-text-primary);
  }

  .jfn-wh-pill.is-active {
    background: var(--jfn-primary-gradient);
    border-color: transparent;
    color: #FFFFFF;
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
    font-size: 14px;
    font-weight: 700;
    color: var(--jfn-text-primary);
    text-decoration: none;
    border-bottom: 1px solid var(--jfn-primary);
  }

  .jfn-batch-link:hover {
    color: var(--jfn-amber-text);
  }

  .jfn-so-lock-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 8px;
    border-radius: 3px;
    background-color: var(--jfn-row-selected);
    border: 1px solid var(--jfn-amber-border);
    color: var(--jfn-amber-text);
    font-family: var(--jfn-font-mono);
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
  }

  .jfn-batch-table thead th,
  .jfn-batch-table tbody td,
  .jfn-batch-table tfoot td {
    padding: 12px 10px;
    font-size: 14px;
  }

  .jfn-batch-table tfoot td {
    background-color: var(--jfn-table-header);
    border-top: 2px solid var(--jfn-border-input);
    font-weight: 700;
  }

  /* Item Group Accordion (Square 4px, Crisp Border) */
  .jfn-item-group {
    border: 1px solid var(--jfn-border);
    border-radius: 4px;
    overflow: hidden;
    background-color: var(--jfn-surface);
  }

  .jfn-item-group-header {
    width: 100%;
    background-color: #F8FAFC;
    border: 0;
    border-bottom: 1px solid var(--jfn-border);
    padding: 14px 16px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px 20px;
    text-align: left;
    cursor: pointer;
    transition: background-color 0.12s ease;
  }

  .jfn-item-group.is-collapsed .jfn-item-group-header {
    border-bottom: 0;
    background-color: #F8FAFC;
  }

  .jfn-item-group-header:hover {
    background-color: var(--jfn-row-hover);
  }

  .jfn-item-group-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    min-width: 0;
    color: var(--jfn-text-primary);
  }

  .jfn-item-chevron {
    transition: transform 0.16s ease;
    color: var(--jfn-text-primary);
    flex-shrink: 0;
  }

  .jfn-item-group.is-collapsed .jfn-item-chevron {
    transform: rotate(-90deg);
  }

  .jfn-item-group.is-collapsed .jfn-item-group-body {
    display: none;
  }

  .jfn-item-group-body .jfn-table-wrap {
    border: 0;
    border-radius: 0;
  }

  .jfn-item-group-metrics {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 20px;
  }

  .jfn-metric-col {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    min-width: 92px;
    line-height: 1.25;
  }

  .jfn-metric-label {
    font-size: 12.5px;
    font-weight: 700;
    color: var(--jfn-text-secondary);
  }

  .jfn-metric-value {
    font-size: 17px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
  }

  .jfn-metric-unit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 56px;
    padding: 6px 12px;
    border-radius: 3px;
    border: 1px solid var(--jfn-border-input);
    background-color: #FFFFFF;
    font-family: var(--jfn-font-mono);
    font-size: 14px;
    font-weight: 700;
    color: var(--jfn-text-primary);
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.batch_balances.title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.batch_balances.subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if (! empty($canExport)): ?>
      <a href="<?= site_url('warehouse/batch-balances/export/xlsx' . $exportQuery) ?>" class="btn-jfn-secondary">
        <i class="bi bi-file-earmark-excel"></i>
        <span><?= esc(lang('Common.actions.export_excel')) ?></span>
      </a>
      <a href="<?= site_url('warehouse/batch-balances/export/pdf' . $exportQuery) ?>" class="btn-jfn-danger-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="16" y1="13" x2="8" y2="13" />
          <line x1="16" y1="17" x2="8" y2="17" />
        </svg>
        <span><?= esc(lang('Warehouse.batch_balances.export_pdf')) ?></span>
      </a>
    <?php endif; ?>
    <a href="<?= site_url('warehouse/stock-card') ?>" class="btn-jfn-secondary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="17 1 21 5 17 9" />
        <path d="M3 11V9a4 4 0 0 1 4-4h14" />
        <polyline points="7 23 3 19 7 15" />
        <path d="M21 13v2a4 4 0 0 1-4 4H3" />
      </svg>
      <span><?= esc(lang('Warehouse.batch_balances.stock_card_btn')) ?></span>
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
<div class="jfn-wh-pills" role="group" aria-label="<?= esc(lang('Warehouse.batch_balances.filter_wh_aria'), 'attr') ?>">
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
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.batch_balances.list_aria'), 'attr') ?>">
  <form method="get" action="<?= site_url('warehouse/batch-balances') ?>" id="batchBalanceFilterForm" class="mb-3">
    <?php if (($filters['warehouse_code'] ?? '') !== ''): ?>
      <input type="hidden" name="warehouse_code" value="<?= esc($filters['warehouse_code']) ?>">
    <?php endif; ?>

    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label for="search-batch" class="form-label jfn-label"><?= esc(lang('Warehouse.batch_balances.filter_search')) ?></label>
        <div class="jfn-search-icon-wrap">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
          </svg>
          <input id="search-batch"
                 name="search"
                 type="text"
                 class="form-control"
                 placeholder="<?= esc(lang('Warehouse.batch_balances.filter_search_ph'), 'attr') ?>"
                 value="<?= esc($filters['search'] ?? '') ?>">
        </div>
      </div>

      <div class="col-12 col-md-3">
        <label for="filter-umur-rm" class="form-label jfn-label"><?= esc(lang('Warehouse.batch_balances.filter_age_rm')) ?></label>
        <select id="filter-umur-rm" name="age_status" class="form-select">
          <option value="all" <?= ($filters['age_status'] ?? 'all') === 'all' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.filter_age_all')) ?></option>
          <option value="aktif" <?= ($filters['age_status'] ?? 'all') === 'aktif' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.safe_batch')) ?></option>
          <option value="near_expiry" <?= ($filters['age_status'] ?? 'all') === 'near_expiry' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.near_expiry')) ?></option>
          <option value="expired" <?= ($filters['age_status'] ?? 'all') === 'expired' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.expired')) ?></option>
        </select>
      </div>

      <div class="col-12 col-md-3">
        <label for="filter-disposisi" class="form-label jfn-label"><?= esc(lang('Warehouse.batch_balances.filter_disposition')) ?></label>
        <select id="filter-disposisi" name="reject_disposition" class="form-select">
          <option value="all" <?= ($filters['reject_disposition'] ?? 'all') === 'all' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.filter_disp_all')) ?></option>
          <option value="SIAP_JUAL_REJECT" <?= ($filters['reject_disposition'] ?? 'all') === 'SIAP_JUAL_REJECT' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.filter_disp_ready')) ?></option>
          <option value="NONE" <?= ($filters['reject_disposition'] ?? 'all') === 'NONE' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.filter_disp_waiting')) ?></option>
        </select>
      </div>

      <div class="col-12 col-md-1">
        <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Warehouse.batch_balances.filter_submit')) ?></button>
      </div>
    </div>

    <?php if ($hasActiveFilter): ?>
      <div class="mt-2 d-flex justify-content-end">
        <a href="<?= site_url('warehouse/batch-balances') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Warehouse.batch_balances.filter_reset')) ?></a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($itemGroups === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-1 fw-semibold"><?= esc(lang('Warehouse.batch_balances.empty')) ?></p>
      <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.batch_balances.empty_hint')) ?></p>
    </div>
  <?php else: ?>
    <!-- Toolbar Kontrol Accordion -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
      <div class="jfn-caption">
        <?= esc(lang('Warehouse.batch_balances.showing_groups', ['items' => (string) count($itemGroups), 'batches' => (string) count($items)])) ?>
      </div>
      <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnExpandAllItems"><?= esc(lang('Warehouse.batch_balances.expand_all')) ?></button>
        <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnCollapseAllItems"><?= esc(lang('Warehouse.batch_balances.collapse_all')) ?></button>
      </div>
    </div>

    <div class="d-flex flex-column gap-3" id="itemGroupAccordionList" data-live-refresh-zone="d2-batch-balances" data-live-domain="D2">
      <?php foreach ($itemGroups as $group): ?>
        <?php
        [$typeChipClass, $typeChipLabel] = $itemTypeBadge((string) ($group['item_type'] ?? 'RM'));
        $gTotalIn    = (string) ($group['total_in'] ?? '0.0000');
        $gTotalOut   = (string) ($group['total_out'] ?? '0.0000');
        $gTotalSaldo = (string) ($group['total_ending_balance'] ?? '0.0000');
        $gHasIn      = bccomp($gTotalIn, '0.0000', 4) > 0;
        $gHasOut     = bccomp($gTotalOut, '0.0000', 4) > 0;
        $expCount    = (int) ($group['expired_count'] ?? 0);
        $nearCount   = (int) ($group['near_expiry_count'] ?? 0);
        $batchCount  = (int) ($group['batch_count'] ?? count($group['batches'] ?? []));
        $unitCode    = (string) ($group['unit_code'] ?? '');
        ?>
        <div class="jfn-item-group is-collapsed">
          <button type="button"
                  class="jfn-item-group-header js-item-accordion-toggle"
                  aria-expanded="false">
            <div class="jfn-item-group-left">
              <svg class="jfn-item-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
              </svg>
              <span class="fw-bold" style="font-size:16px;">
                <span class="jfn-mono"><?= esc($group['item_code']) ?></span>
                <span class="text-secondary fw-normal mx-1">&bull;</span>
                <span><?= esc($group['item_name']) ?></span>
              </span>
              <span class="jfn-chip <?= esc($typeChipClass) ?>"><?= esc($typeChipLabel) ?></span>
              <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.batch_balances.batch_count_badge', ['count' => (string) $batchCount])) ?></span>
              <?php if ($expCount > 0): ?>
                <span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.batch_balances.expired_count_badge', ['count' => (string) $expCount])) ?></span>
              <?php endif; ?>
              <?php if ($nearCount > 0): ?>
                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.batch_balances.near_count_badge', ['count' => (string) $nearCount])) ?></span>
              <?php endif; ?>
            </div>

            <div class="jfn-item-group-metrics">
              <div class="jfn-metric-col">
                <span class="jfn-metric-label"><?= esc(lang('Warehouse.batch_balances.metric_in')) ?></span>
                <span class="jfn-metric-value <?= $gHasIn ? 'text-success' : 'text-body' ?>"><?= esc($fmtQty($gTotalIn)) ?></span>
              </div>
              <div class="jfn-metric-col">
                <span class="jfn-metric-label"><?= esc(lang('Warehouse.batch_balances.metric_out')) ?></span>
                <span class="jfn-metric-value <?= $gHasOut ? 'text-danger' : 'text-body' ?>"><?= esc($fmtQty($gTotalOut)) ?></span>
              </div>
              <div class="jfn-metric-col">
                <span class="jfn-metric-label"><?= esc(lang('Warehouse.batch_balances.metric_balance')) ?></span>
                <span class="jfn-metric-value text-body"><?= esc($fmtQty($gTotalSaldo)) ?></span>
              </div>
              <span class="jfn-metric-unit"><?= esc($unitCode) ?></span>
            </div>
          </button>

          <div class="jfn-item-group-body">
            <div class="jfn-table-wrap">
              <table class="jfn-table jfn-batch-table mb-0">
                <thead>
                  <tr>
                    <th><?= esc(lang('Warehouse.batch_balances.col_batch')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_source')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_warehouse')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_location')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_expiry')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_age_status')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_so_disp')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Warehouse.batch_balances.metric_in')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Warehouse.batch_balances.metric_out')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Warehouse.batch_balances.metric_balance')) ?></th>
                    <th><?= esc(lang('Warehouse.batch_balances.col_unit')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['batches'] as $row): ?>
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
                           title="<?= esc(lang('Warehouse.batch_balances.batch_link_title'), 'attr') ?>">
                          <?= esc($row['batch_number']) ?>
                        </a>
                      </td>
                      <td class="jfn-nowrap jfn-caption"><?= esc($row['source_label']) ?></td>
                      <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['warehouse_code']) ?></td>
                      <td class="jfn-nowrap jfn-mono jfn-caption"><?= esc($row['location_code']) ?></td>
                      <td class="jfn-nowrap"><?= esc($fmtDate($row['expired_date'] ?? null)) ?></td>
                      <td class="jfn-nowrap">
                        <?php if ($ageStatus === 'EXPIRED'): ?>
                          <span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.batch_balances.expired')) ?></span>
                        <?php elseif ($ageStatus === 'NEAR_EXPIRY'): ?>
                          <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.batch_balances.near_expiry')) ?></span>
                        <?php elseif ($ageStatus === 'AKTIF'): ?>
                          <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.batch_balances.safe_batch')) ?></span>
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
                          <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.batch_balances.filter_disp_ready')) ?></span>
                        <?php elseif ($dispType === 'REJECT_PENDING_QC'): ?>
                          <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.batch_balances.filter_disp_waiting')) ?></span>
                        <?php else: ?>
                          <span class="jfn-caption">-</span>
                        <?php endif; ?>
                      </td>
                      <td class="jfn-num fw-bold <?= $hasIn ? 'text-success' : 'text-body' ?>">
                        <?= esc($fmtQty($totalInRaw)) ?>
                      </td>
                      <td class="jfn-num fw-bold <?= $hasOut ? 'text-danger' : 'text-body' ?>">
                        <?= esc($fmtQty($totalOutRaw)) ?>
                      </td>
                      <td class="jfn-num fw-bold">
                        <?= esc($fmtQty($saldoRaw)) ?>
                      </td>
                      <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
                <tfoot>
                  <tr>
                    <td colspan="7" class="text-end"><?= esc(lang('Warehouse.batch_balances.total_item')) ?></td>
                    <td class="jfn-num <?= $gHasIn ? 'text-success' : 'text-secondary' ?>"><?= esc($fmtQty($gTotalIn)) ?></td>
                    <td class="jfn-num <?= $gHasOut ? 'text-danger' : 'text-secondary' ?>"><?= esc($fmtQty($gTotalOut)) ?></td>
                    <td class="jfn-num"><?= esc($fmtQty($gTotalSaldo)) ?></td>
                    <td class="jfn-nowrap jfn-mono"><?= esc($unitCode) ?></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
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
        <?= esc(lang('Warehouse.batch_balances.showing_pager', ['from' => (string) $fromRow, 'to' => (string) $toRow, 'total' => (string) $totalRows, 'items' => (string) count($itemGroups)])) ?>
      </span>

      <?php if ($totalPages > 1): ?>
        <div class="d-flex align-items-center gap-1 flex-wrap">
          <?php if ($currPage > 1): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $currPage - 1])) ?>"
               class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Warehouse.batch_balances.prev_page')) ?></a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Warehouse.batch_balances.prev_page')) ?></button>
          <?php endif; ?>

          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $p])) ?>"
               class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>

          <?php if ($currPage < $totalPages): ?>
            <a href="<?= site_url('warehouse/batch-balances' . $buildQuery(['page' => $currPage + 1])) ?>"
               class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Warehouse.batch_balances.next_page')) ?></a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Warehouse.batch_balances.next_page')) ?></button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const groups = Array.from(document.querySelectorAll('.jfn-item-group'));
    const btnExpandAll = document.getElementById('btnExpandAllItems');
    const btnCollapseAll = document.getElementById('btnCollapseAllItems');

    groups.forEach((group) => {
      const toggle = group.querySelector('.js-item-accordion-toggle');
      if (!toggle) return;
      toggle.addEventListener('click', () => {
        const willCollapse = !group.classList.contains('is-collapsed');
        group.classList.toggle('is-collapsed', willCollapse);
        toggle.setAttribute('aria-expanded', willCollapse ? 'false' : 'true');
      });
    });

    btnExpandAll?.addEventListener('click', () => {
      groups.forEach((group) => {
        group.classList.remove('is-collapsed');
        group.querySelector('.js-item-accordion-toggle')?.setAttribute('aria-expanded', 'true');
      });
    });

    btnCollapseAll?.addEventListener('click', () => {
      groups.forEach((group) => {
        group.classList.add('is-collapsed');
        group.querySelector('.js-item-accordion-toggle')?.setAttribute('aria-expanded', 'false');
      });
    });
  });
</script>
<?= $this->endSection() ?>
