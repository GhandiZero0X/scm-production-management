<?php
/**
 * Daftar & Riwayat Receiving Bahan Baku (Domain D2 / UC-15)
 * Lokasi: app/Views/warehouse/receiving/index.php
 */

$items      = $result['items'] ?? [];
$pagination = $result['pagination'] ?? ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0];
$kpi        = $result['kpi'] ?? ['total_receivings_month' => 0, 'batches_created_month' => 0, 'near_expiry_wh_rm_batches' => 0, 'period_label' => ''];
$locations  = $result['locations'] ?? [];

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

$ageChip = static function (?string $ageStatus): array {
    return match ($ageStatus) {
        'EXPIRED'     => ['jfn-chip-red', lang('Warehouse.receiving.age_expired')],
        'NEAR_EXPIRY' => ['jfn-chip-amber', lang('Warehouse.receiving.age_near_expiry')],
        default       => ['jfn-chip-green', lang('Warehouse.receiving.age_active')],
    };
};

$sourceLabel = static function (?string $sourceType): string {
    return match (strtoupper((string) $sourceType)) {
        'RECEIVING_RM' => lang('Warehouse.receiving.source_receiving_rm'),
        'PROD_OUTPUT'  => lang('Warehouse.receiving.source_prod_output'),
        'RETURN_IN'    => lang('Warehouse.receiving.source_return_in'),
        default        => lang('Warehouse.receiving.source_receiving_rm'),
    };
};

$hasActiveFilter = ($filters['q'] ?? '') !== ''
    || ($filters['location_id'] ?? '') !== ''
    || ($filters['start_date'] ?? '') !== ''
    || ($filters['end_date'] ?? '') !== '';
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
  /* Scoped styles for Receiving RM expandable table */
  .jfn-rcv-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px 16px;
    padding: 10px 0 12px;
    border-top: 1px solid var(--jfn-border);
    margin-top: 6px;
  }

  .jfn-rcv-table {
    table-layout: auto;
    width: 100%;
  }

  .jfn-table tbody tr.jfn-rcv-parent-row td {
    background-color: var(--jfn-surface);
    vertical-align: middle;
  }

  .jfn-table tbody tr.jfn-rcv-parent-row.is-alt td {
    background-color: var(--jfn-table-zebra);
  }

  .jfn-table tbody tr.jfn-rcv-parent-row:hover td {
    background-color: var(--jfn-row-hover);
  }

  .jfn-table tbody tr.jfn-rcv-detail-row > td {
    background-color: var(--bg-surface-alt) !important;
    padding: 14px 16px 16px !important;
    border-bottom: 1px solid var(--jfn-border);
  }

  .jfn-table tbody tr.jfn-rcv-detail-row:hover > td {
    background-color: var(--bg-surface-alt) !important;
  }

  .jfn-rcv-doc-trigger {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: transparent;
    border: 0;
    padding: 2px 0;
    color: var(--jfn-text-primary);
    cursor: pointer;
    text-align: left;
  }

  .jfn-rcv-doc-trigger:focus-visible {
    outline: 2px solid var(--jfn-primary);
    outline-offset: 2px;
    border-radius: 4px;
  }

  .jfn-rcv-chevron {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
    color: var(--jfn-text-secondary);
    transition: transform 0.16s ease, color 0.12s ease;
    transform: rotate(-90deg);
  }

  .jfn-rcv-doc-trigger[aria-expanded="true"] .jfn-rcv-chevron {
    transform: rotate(0deg);
    color: var(--jfn-primary);
  }

  .jfn-rcv-summary-cell {
    max-width: 280px;
    min-width: 190px;
  }

  .jfn-rcv-summary-main {
    font-size: 14px;
    font-weight: 600;
    color: var(--jfn-text-primary);
    line-height: 1.35;
  }

  .jfn-rcv-summary-sub {
    font-size: 12.5px;
    color: var(--jfn-text-secondary);
    line-height: 1.35;
    margin-top: 2px;
  }

  .jfn-rcv-subwrap {
    background-color: var(--jfn-surface);
    border: 1px solid var(--jfn-border);
    border-radius: 4px;
    overflow: hidden;
  }

  .jfn-rcv-subwrap-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 12px;
    background-color: #F1F5F9;
    border-bottom: 1px solid var(--jfn-border);
    font-size: 13px;
    color: var(--jfn-text-primary);
  }

  .jfn-rcv-subtable {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
  }

  .jfn-rcv-subtable thead th {
    background-color: #F8FAFC;
    color: var(--jfn-text-secondary);
    font-size: 12.5px;
    font-weight: 700;
    padding: 9px 12px;
    border-bottom: 1px solid var(--jfn-border);
    white-space: nowrap;
    text-align: left;
  }

  .jfn-rcv-subtable tbody td {
    background-color: var(--jfn-surface) !important;
    padding: 10px 12px;
    border-bottom: 1px solid var(--jfn-border);
    font-size: 13.5px;
    vertical-align: middle;
  }

  .jfn-rcv-subtable tbody tr:last-child td {
    border-bottom: 0;
  }

  .jfn-rcv-subtable tbody tr:hover td {
    background-color: var(--jfn-row-hover) !important;
  }

  .jfn-rcv-num {
    text-align: right !important;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }

  .jfn-rcv-source-badge {
    display: inline-flex;
    align-items: center;
    padding: 1px 6px;
    border-radius: 3px;
    border: 1px solid var(--jfn-border);
    background-color: #F1F5F9;
    color: var(--jfn-text-secondary);
    font-size: 11.5px;
    font-weight: 600;
    margin-top: 3px;
  }

  .jfn-rcv-toggle-btn[aria-expanded="true"] {
    border-color: var(--jfn-primary);
    color: var(--jfn-amber-text);
    background-color: var(--jfn-row-selected);
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receiving.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.receiving.index_subtitle')) ?>
    </p>
  </div>
  <?php if (! empty($canCreate)): ?>
    <div class="jfn-page-actions">
      <a href="<?= site_url('warehouse/receiving/create') ?>" class="btn-jfn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" />
        </svg>
        <span><?= esc(lang('Warehouse.receiving.add_btn')) ?></span>
      </a>
    </div>
  <?php endif; ?>
</div>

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

<!-- 2. Row 1 — 3 KPI Cards -->
<section aria-label="<?= esc(lang('Warehouse.receiving.kpi_aria'), 'attr') ?>">
  <div class="row g-3">
    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receiving.kpi_total_month')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receiving.kpi_doc_unit', ['count' => number_format((int) ($kpi['total_receivings_month'] ?? 0), 0, ',', '.')])) ?></div>
        <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.receiving.kpi_period', ['period' => (string) ($kpi['period_label'] ?? '-')])) ?></div>
      </div>
    </div>

    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receiving.kpi_batches_created')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receiving.kpi_batch_unit', ['count' => number_format((int) ($kpi['batches_created_month'] ?? 0), 0, ',', '.')])) ?></div>
        <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.receiving.kpi_into_wh_rm')) ?></div>
      </div>
    </div>

    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receiving.kpi_near_expiry')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receiving.kpi_batch_unit', ['count' => number_format((int) ($kpi['near_expiry_wh_rm_batches'] ?? 0), 0, ',', '.')])) ?></div>
        <div>
          <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receiving.kpi_near_expiry_badge')) ?></span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Main Card: Filter Bar + Table + Pagination -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receiving.index_title'), 'attr') ?>">
  <form method="get" action="<?= site_url('warehouse/receiving') ?>" id="receivingFilterForm" class="mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-lg-4">
        <label for="filterReceivingQ" class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.filter_search_label')) ?></label>
        <input type="text"
               id="filterReceivingQ"
               name="q"
               class="form-control"
               placeholder="<?= esc(lang('Warehouse.receiving.filter_search_ph'), 'attr') ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <div class="col-12 col-md-4 col-lg-3">
        <label for="filterReceivingLocation" class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.filter_loc_label')) ?></label>
        <select id="filterReceivingLocation" name="location_id" class="form-select">
          <option value=""><?= esc(lang('Warehouse.receiving.filter_loc_all')) ?></option>
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>" <?= (string) $loc['id'] === ($filters['location_id'] ?? '') ? 'selected' : '' ?>>
              <?= esc($loc['code'] . ' — ' . $loc['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <label for="filterStartDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.filter_start_label')) ?></label>
        <input type="date" id="filterStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <label for="filterEndDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.filter_end_label')) ?></label>
        <input type="date" id="filterEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
      </div>

      <div class="col-12 col-lg-1 d-flex gap-2 justify-content-lg-end">
        <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Common.actions.filter')) ?></button>
      </div>
    </div>

    <?php if ($hasActiveFilter): ?>
      <div class="mt-2 d-flex justify-content-end">
        <a href="<?= site_url('warehouse/receiving') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.reset')) ?></a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($items === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-1 fw-semibold"><?= esc(lang('Warehouse.receiving.empty_filter_title')) ?></p>
      <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.receiving.empty_filter_desc')) ?></p>
    </div>
  <?php else: ?>
    <!-- Kontrol Atas Tabel -->
    <div class="jfn-rcv-toolbar">
      <div class="jfn-caption mb-0">
        <?= lang('Warehouse.receiving.toolbar_hint') ?>
      </div>
      <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnRcvExpandAll">
          <?= esc(lang('Warehouse.receiving.btn_expand_all')) ?>
        </button>
        <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnRcvCollapseAll">
          <?= esc(lang('Warehouse.receiving.btn_collapse_all')) ?>
        </button>
      </div>
    </div>

    <div class="jfn-table-wrap" data-live-refresh-zone="d2-receiving-list" data-live-domain="D2">
      <table class="jfn-table jfn-rcv-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.receiving.col_doc_no')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.col_date')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.col_supplier_type')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.col_supplier_doc')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.col_summary')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.receiving.col_batch_count')) ?></th>
            <th><?= esc(lang('Common.labels.status')) ?></th>
            <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $idx => $row): ?>
            <?php
            $rcvId      = (int) $row['id'];
            $collapseId = 'rcv-detail-' . $rcvId;
            $docItems   = is_array($row['items'] ?? null) ? $row['items'] : [];
            $batchCount = (int) ($row['batch_count'] ?? count($docItems));
            $locCount   = (int) ($row['location_count'] ?? 0);
            $firstName  = trim((string) ($row['first_item_name'] ?? ''));
            $singleLoc  = $row['single_location_code'] ?? null;
            $extraCount = max(0, $batchCount - 1);
            $isAlt      = ($idx % 2) === 1;
            ?>
            <tr class="jfn-rcv-parent-row <?= $isAlt ? 'is-alt' : '' ?>">
              <td class="jfn-nowrap">
                <button type="button"
                        class="jfn-rcv-doc-trigger collapsed"
                        data-bs-toggle="collapse"
                        data-bs-target="#<?= esc($collapseId) ?>"
                        aria-expanded="false"
                        aria-controls="<?= esc($collapseId) ?>">
                  <svg class="jfn-rcv-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="6 9 12 15 18 9"/>
                  </svg>
                  <span class="jfn-doc-pill jfn-doc-code fw-bold"><?= esc($row['receiving_number']) ?></span>
                </button>
              </td>
              <td class="jfn-nowrap"><?= esc($fmtDate($row['receipt_date'])) ?></td>
              <td class="jfn-nowrap">
                <?php if (($row['supplier_type'] ?? 'PERUSAHAAN') === 'UMKM'): ?>
                  <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.receiving.supplier_umkm')) ?></span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receiving.supplier_perusahaan')) ?></span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap jfn-mono">
                <?= ($row['supplier_doc_ref'] ?? null) !== null && trim((string) $row['supplier_doc_ref']) !== ''
                    ? esc((string) $row['supplier_doc_ref'])
                    : '<span class="jfn-caption">-</span>' ?>
              </td>
              <td class="jfn-rcv-summary-cell">
                <?php if ($batchCount === 0 || $firstName === ''): ?>
                  <span class="jfn-caption">-</span>
                <?php elseif ($batchCount === 1): ?>
                  <div class="jfn-rcv-summary-main"><?= esc($firstName) ?></div>
                  <div class="jfn-rcv-summary-sub jfn-mono">
                    <?= $singleLoc !== null && $singleLoc !== '' ? esc((string) $singleLoc) : '-' ?>
                  </div>
                <?php else: ?>
                  <div class="jfn-rcv-summary-main">
                    <?= esc($firstName) ?>
                    <span class="jfn-caption fw-semibold"><?= esc(lang('Warehouse.receiving.more_items', ['count' => $extraCount])) ?></span>
                  </div>
                  <div class="jfn-rcv-summary-sub">
                    <?php if ($locCount === 1 && $singleLoc !== null && $singleLoc !== ''): ?>
                      <span class="jfn-mono"><?= esc((string) $singleLoc) ?></span> (WH-RM)
                    <?php elseif ($locCount > 1): ?>
                      <?= esc(lang('Warehouse.receiving.loc_count', ['count' => $locCount])) ?>
                    <?php else: ?>
                      -
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td class="jfn-num fw-bold"><?= esc(lang('Warehouse.receiving.kpi_batch_unit', ['count' => number_format($batchCount, 0, ',', '.')])) ?></td>
              <td class="jfn-nowrap">
                <?php $stLabel = strtoupper((string) ($row['status'] ?? '')) === 'COMPLETED' || ($row['status'] ?? '') === 'Selesai' ? lang('Warehouse.receiving.status_completed') : (string) ($row['status'] ?? ''); ?>
                <span class="jfn-chip jfn-chip-green"><?= esc($stLabel) ?></span>
              </td>
              <td class="jfn-nowrap text-end">
                <div class="d-inline-flex align-items-center gap-1">
                  <button type="button"
                          class="btn-jfn-secondary btn-jfn-sm jfn-rcv-toggle-btn collapsed"
                          data-bs-toggle="collapse"
                          data-bs-target="#<?= esc($collapseId) ?>"
                          aria-expanded="false"
                          aria-controls="<?= esc($collapseId) ?>">
                    <?= esc(lang('Warehouse.receiving.btn_subdetail')) ?>
                  </button>
                  <a href="<?= site_url('warehouse/receiving/' . $rcvId) ?>" class="btn-jfn-secondary btn-jfn-sm">
                    <?= esc(lang('Common.actions.detail')) ?>
                  </a>
                </div>
              </td>
            </tr>

            <tr class="collapse jfn-rcv-detail-row" id="<?= esc($collapseId) ?>">
              <td colspan="8">
                <div class="jfn-rcv-subwrap">
                  <div class="jfn-rcv-subwrap-head">
                    <span class="fw-semibold">
                      <?= esc(lang('Warehouse.receiving.sub_header_title')) ?> <span class="jfn-mono"><?= esc($row['receiving_number']) ?></span>
                    </span>
                    <span class="jfn-caption">
                      <?= esc(lang('Warehouse.receiving.sub_header_meta', ['count' => number_format($batchCount, 0, ',', '.'), 'user' => (string) ($row['created_by_name'] ?? '-')])) ?>
                    </span>
                  </div>

                  <?php if ($docItems === []): ?>
                    <div class="p-3 jfn-caption"><?= esc(lang('Warehouse.receiving.sub_empty')) ?></div>
                  <?php else: ?>
                    <div class="table-responsive">
                      <table class="jfn-rcv-subtable">
                        <thead>
                          <tr>
                            <th style="width: 48px;"><?= esc(lang('Warehouse.receiving.sub_col_no')) ?></th>
                            <th><?= esc(lang('Warehouse.receiving.sub_col_batch')) ?></th>
                            <th><?= esc(lang('Warehouse.receiving.sub_col_item')) ?></th>
                            <th><?= esc(lang('Warehouse.receiving.sub_col_location')) ?></th>
                            <th class="jfn-rcv-num"><?= esc(lang('Warehouse.receiving.sub_col_qty')) ?></th>
                            <th><?= esc(lang('Warehouse.receiving.sub_col_unit')) ?></th>
                            <th><?= esc(lang('Warehouse.receiving.sub_col_expiry')) ?></th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($docItems as $itemIdx => $item): ?>
                            <?php [$ageClass, $ageLabel] = $ageChip($item['age_status'] ?? 'AKTIF'); ?>
                            <tr>
                              <td class="jfn-caption fw-semibold"><?= $itemIdx + 1 ?></td>
                              <td class="jfn-nowrap">
                                <div class="jfn-mono fw-semibold"><?= esc((string) ($item['batch_number'] ?? '-')) ?></div>
                                <span class="jfn-rcv-source-badge"><?= esc($sourceLabel($item['source_type'] ?? 'RECEIVING_RM')) ?></span>
                              </td>
                              <td>
                                <div class="jfn-mono fw-bold" style="font-size: 12.5px;"><?= esc((string) ($item['item_code'] ?? '-')) ?></div>
                                <div><?= esc((string) ($item['item_name'] ?? '-')) ?></div>
                              </td>
                              <td>
                                <div class="jfn-mono fw-bold"><?= esc((string) ($item['location_code'] ?? '-')) ?></div>
                                <div class="jfn-caption"><?= esc((string) ($item['location_name'] ?? '-')) ?></div>
                              </td>
                              <td class="jfn-rcv-num fw-bold"><?= esc($fmtQty((string) ($item['qty_received'] ?? '0'))) ?></td>
                              <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc((string) ($item['unit_code'] ?? '-')) ?></td>
                              <td class="jfn-nowrap">
                                <div class="d-inline-flex align-items-center gap-2 flex-wrap">
                                  <span class="jfn-mono"><?= esc($fmtDate($item['expired_date'] ?? null)) ?></span>
                                  <span class="jfn-chip <?= esc($ageClass) ?>"><?= esc($ageLabel) ?></span>
                                </div>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination Footer -->
    <?php
    $currPage   = (int) ($pagination['page'] ?? 1);
    $totalPages = (int) ($pagination['total_pages'] ?? 1);
    $totalRows  = (int) ($pagination['total'] ?? 0);
    $fromRow    = (int) ($pagination['from'] ?? 0);
    $toRow      = (int) ($pagination['to'] ?? 0);
    $baseParams = array_filter([
        'q'           => $filters['q'] ?? '',
        'location_id' => $filters['location_id'] ?? '',
        'start_date'  => $filters['start_date'] ?? '',
        'end_date'    => $filters['end_date'] ?? '',
    ], static fn ($v): bool => $v !== '');
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
      <span class="jfn-caption">
        <?= esc(lang('Common.pagination.showing', ['from' => $fromRow, 'to' => $toRow, 'total' => $totalRows, 'item' => lang('Warehouse.receiving.pagination_docs')])) ?>
      </span>

      <?php if ($totalPages > 1): ?>
        <div class="d-flex align-items-center gap-1 flex-wrap">
          <?php if ($currPage > 1): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $currPage - 1]))) ?>"
               class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.pagination.previous')) ?></a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Common.pagination.previous')) ?></button>
          <?php endif; ?>

          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $p]))) ?>"
               class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>

          <?php if ($currPage < $totalPages): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $currPage + 1]))) ?>"
               class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.pagination.next')) ?></a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Common.pagination.next')) ?></button>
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
    const I18N = <?= json_encode([
        'dateRangeError' => lang('Warehouse.receiving.filter_date_err'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const form = document.getElementById('receivingFilterForm');
    const startInput = document.getElementById('filterStartDate');
    const endInput = document.getElementById('filterEndDate');

    if (form && startInput && endInput) {
      form.addEventListener('submit', (e) => {
        if (startInput.value && endInput.value && startInput.value > endInput.value) {
          e.preventDefault();
          JfnERP.toast(I18N.dateRangeError, 'warning');
          startInput.focus();
        }
      });
    }

    const getDetailRows = () => Array.from(document.querySelectorAll('[data-live-refresh-zone="d2-receiving-list"] tr.jfn-rcv-detail-row.collapse'));

    const syncTogglers = (rowEl, expanded) => {
      if (!rowEl || !rowEl.id) return;
      const selector = `[data-bs-target="#${CSS.escape(rowEl.id)}"], [aria-controls="${CSS.escape(rowEl.id)}"]`;
      document.querySelectorAll(selector).forEach((btn) => {
        btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        btn.classList.toggle('collapsed', !expanded);
      });
    };

    document.addEventListener('show.bs.collapse', (e) => {
      if (e.target && e.target.classList && e.target.classList.contains('jfn-rcv-detail-row')) {
        syncTogglers(e.target, true);
      }
    });

    document.addEventListener('hide.bs.collapse', (e) => {
      if (e.target && e.target.classList && e.target.classList.contains('jfn-rcv-detail-row')) {
        syncTogglers(e.target, false);
      }
    });

    const expandAllBtn = document.getElementById('btnRcvExpandAll');
    const collapseAllBtn = document.getElementById('btnRcvCollapseAll');

    if (expandAllBtn) {
      expandAllBtn.addEventListener('click', () => {
        getDetailRows().forEach((rowEl) => {
          if (window.bootstrap && typeof window.bootstrap.Collapse === 'function') {
            window.bootstrap.Collapse.getOrCreateInstance(rowEl, { toggle: false }).show();
          } else {
            rowEl.classList.add('show');
          }
          syncTogglers(rowEl, true);
        });
      });
    }

    if (collapseAllBtn) {
      collapseAllBtn.addEventListener('click', () => {
        getDetailRows().forEach((rowEl) => {
          if (window.bootstrap && typeof window.bootstrap.Collapse === 'function') {
            window.bootstrap.Collapse.getOrCreateInstance(rowEl, { toggle: false }).hide();
          } else {
            rowEl.classList.remove('show');
          }
          syncTogglers(rowEl, false);
        });
      });
    }
  });
</script>
<?= $this->endSection() ?>
