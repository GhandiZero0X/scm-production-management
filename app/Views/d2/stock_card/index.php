<?php
/**
 * Kartu Stok & Mutasi + Rekap Saldo Batch (Domain D2)
 * Lokasi: app/Views/d2/stock_card/index.php
 */

$activeTab       = $filters['tab'] ?? 'ledger';
$movements       = $ledgerData['movements'] ?? [];
$ledgerPager     = $ledgerData['pagination'] ?? ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0];
$openingBalance  = (string) ($ledgerData['opening_balance'] ?? '0.0000');
$totalInSum      = (string) ($ledgerData['total_in'] ?? '0.0000');
$totalOutSum     = (string) ($ledgerData['total_out'] ?? '0.0000');
$closingBalance  = (string) ($ledgerData['closing_balance'] ?? bcsub(bcadd($openingBalance, $totalInSum, 4), $totalOutSum, 4));
$summaryUnit     = $ledgerData['unit_base'] ?? null;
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
    'RECEIVING_RM'   => lang('Warehouse.stock_card.ref_receiving_rm'),
    'SPBB_OUT_RM'    => lang('Warehouse.stock_card.ref_spbb_out_rm'),
    'SPBB_IN_PROD'   => lang('Warehouse.stock_card.ref_spbb_in_prod'),
    'PROD_CONSUME'   => lang('Warehouse.stock_card.ref_prod_consume'),
    'QC_CONSUME'     => lang('Warehouse.stock_card.ref_qc_consume'),
    'IR_RECEIPT'     => lang('Warehouse.stock_card.ref_ir_receipt'),
    'RETURN_RECEIPT' => lang('Warehouse.stock_card.ref_return_receipt'),
    'DO_OUT'         => lang('Warehouse.stock_card.ref_do_out'),
];

$sourceLabelMap = [
    'RECEIVING_RM'   => lang('Warehouse.stock_card.ref_receiving_rm'),
    'IR_RECEIPT'     => lang('Warehouse.stock_card.ref_ir_receipt'),
    'RETURN_RECEIPT' => lang('Warehouse.stock_card.ref_return_receipt'),
];

$ageChip = static function (?string $ageStatus): array {
    return match ($ageStatus) {
        'EXPIRED'     => ['jfn-chip-red', lang('Warehouse.receiving.age_expired')],
        'NEAR_EXPIRY' => ['jfn-chip-amber', lang('Warehouse.receiving.age_near_expiry')],
        default       => ['jfn-chip-green', lang('Warehouse.receiving.age_active')],
    };
};

$exportQuery = http_build_query(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null));
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="ux-flex-1-1-320px ux-minw-0">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.stock_card.title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.stock_card.subtitle')) ?>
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
        <span><?= esc(lang('Common.actions.export_excel')) ?></span>
      </a>
      <a href="<?= site_url('warehouse/stock-card/export/pdf' . ($exportQuery !== '' ? '?' . $exportQuery : '')) ?>" class="btn-jfn-danger-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="16" y1="13" x2="8" y2="13" />
          <line x1="16" y1="17" x2="8" y2="17" />
        </svg>
        <span><?= esc(lang('Common.actions.export_pdf')) ?></span>
      </a>
    <?php endif; ?>
    <a href="<?= site_url('warehouse/batch-balances') ?>" class="btn-jfn-secondary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="8" y1="6" x2="21" y2="6" /><line x1="8" y1="12" x2="21" y2="12" /><line x1="8" y1="18" x2="21" y2="18" />
        <line x1="3" y1="6" x2="3.01" y2="6" /><line x1="3" y1="12" x2="3.01" y2="12" /><line x1="3" y1="18" x2="3.01" y2="18" />
      </svg>
      <span><?= esc(lang('Warehouse.stock_card.btn_batch_balances')) ?></span>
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
      <div class="jfn-kpi-title"><?= esc(lang('Warehouse.stock_card.kpi_total_mutations')) ?></div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['total_mutations'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.stock_card.kpi_total_mutations_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('Warehouse.stock_card.kpi_active_batches')) ?></div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['active_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.stock_card.kpi_active_batches_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('Warehouse.stock_card.kpi_near_expiry')) ?></div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['near_expiry_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.stock_card.kpi_near_expiry_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--red">
      <div class="jfn-kpi-title"><?= esc(lang('Warehouse.stock_card.kpi_expired_batches')) ?></div>
      <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['expired_batches'] ?? 0), 0, ',', '.')) ?></div>
      <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.stock_card.kpi_expired_batches_sub')) ?></div>
    </div>
  </div>
</div>

<!-- Tab Switcher -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="<?= esc(lang('Warehouse.stock_card.tab_aria'), 'attr') ?>">
    <a href="<?= site_url('warehouse/stock-card?' . http_build_query(array_merge($filters, ['tab' => 'ledger', 'page' => 1]))) ?>"
       class="<?= $activeTab === 'ledger' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
       role="tab" aria-selected="<?= $activeTab === 'ledger' ? 'true' : 'false' ?>">
      <?= esc(lang('Warehouse.stock_card.tab_ledger')) ?>
    </a>
    <a href="<?= site_url('warehouse/batch-balances' . (($filters['warehouse_code'] ?? '') !== '' ? '?warehouse_code=' . rawurlencode((string) $filters['warehouse_code']) : '')) ?>"
       class="btn-jfn-secondary btn-jfn-sm"
       role="tab" aria-selected="false">
      <?= esc(lang('Warehouse.stock_card.btn_batch_balances')) ?>
    </a>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($activeTab === 'ledger'): ?>
      <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.stock_card.badge_mutations_found', ['count' => (int) ($ledgerPager['total'] ?? 0)])) ?></span>
    <?php else: ?>
      <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.stock_card.badge_balance_rows', ['count' => (int) ($balancePager['total'] ?? 0)])) ?></span>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Card -->
<section class="jfn-info-card">
  <form method="get" action="<?= site_url('warehouse/stock-card') ?>" id="stockCardFilterForm">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <div class="row g-3">
      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterItemId" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_item')) ?></label>
        <select id="filterItemId" name="item_id" class="form-select" data-jfn-searchable>
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_item_all')) ?></option>
          <?php foreach ($lookups['items'] as $it): ?>
            <option value="<?= (int) $it['id'] ?>" <?= (string) $it['id'] === $filters['item_id'] ? 'selected' : '' ?>>
              <?= esc($it['code'] . ' — ' . $it['name'] . ' (' . $it['unit_code'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterWarehouseCode" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.col_warehouse')) ?></label>
        <select id="filterWarehouseCode" name="warehouse_code" class="form-select">
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_warehouse_all')) ?></option>
          <?php foreach ($warehouses as $wh): ?>
            <option value="<?= esc($wh['code']) ?>" <?= $wh['code'] === $filters['warehouse_code'] ? 'selected' : '' ?>>
              <?= esc($wh['code'] . ' • ' . $wh['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterLocationId" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_location')) ?></label>
        <select id="filterLocationId" name="location_id" class="form-select" data-jfn-searchable>
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_location_all')) ?></option>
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
        <label for="filterBatchId" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.col_batch')) ?></label>
        <select id="filterBatchId" name="batch_id" class="form-select" data-jfn-searchable>
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_batch_all')) ?></option>
          <?php foreach ($lookups['batches'] as $bt): ?>
            <option value="<?= (int) $bt['id'] ?>" <?= (string) $bt['id'] === $filters['batch_id'] ? 'selected' : '' ?>>
              <?= esc($bt['batch_number'] . ' (Exp: ' . $fmtDate($bt['expired_date']) . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-3">
        <label for="filterSoId" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.col_so')) ?></label>
        <select id="filterSoId" name="sales_order_id" class="form-select" data-jfn-searchable>
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_so_all')) ?></option>
          <?php foreach ($lookups['sales_orders'] as $so): ?>
            <option value="<?= (int) $so['id'] ?>" <?= (string) $so['id'] === $filters['sales_order_id'] ? 'selected' : '' ?>>
              <?= esc($so['so_number'] . ' (' . $so['so_type'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6 col-xl-2">
        <label for="filterAgeStatus" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_age_status')) ?></label>
        <select id="filterAgeStatus" name="age_status" class="form-select">
          <option value=""><?= esc(lang('Warehouse.stock_card.filter_age_all')) ?></option>
          <option value="AKTIF" <?= $filters['age_status'] === 'AKTIF' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receiving.age_active')) ?></option>
          <option value="NEAR_EXPIRY" <?= $filters['age_status'] === 'NEAR_EXPIRY' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receiving.age_near_expiry')) ?></option>
          <option value="EXPIRED" <?= $filters['age_status'] === 'EXPIRED' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receiving.age_expired')) ?></option>
        </select>
      </div>

      <?php if ($activeTab === 'ledger'): ?>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterStartDate" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_start_date')) ?></label>
          <input type="date" id="filterStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date']) ?>">
        </div>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterEndDate" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_end_date')) ?></label>
          <input type="date" id="filterEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date']) ?>">
        </div>
      <?php else: ?>
        <div class="col-12 col-md-6 col-xl-2">
          <label for="filterRejectDisposition" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_disp')) ?></label>
          <select id="filterRejectDisposition" name="reject_disposition" class="form-select">
            <option value=""><?= esc(lang('Warehouse.stock_card.filter_disp_all')) ?></option>
            <option value="SIAP_JUAL_REJECT" <?= $filters['reject_disposition'] === 'SIAP_JUAL_REJECT' ? 'selected' : '' ?>><?= esc(lang('Warehouse.batch_balances.disp_sellable')) ?></option>
            <option value="NONE" <?= $filters['reject_disposition'] === 'NONE' ? 'selected' : '' ?>><?= esc(lang('Warehouse.stock_card.filter_disp_none')) ?></option>
          </select>
        </div>
        <div class="col-12 col-md-6 col-xl-2 d-flex align-items-end pb-2">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="filterIncludeZero" name="include_zero" value="1" <?= $filters['include_zero'] === '1' ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold ux-fs-14px" for="filterIncludeZero"><?= esc(lang('Warehouse.stock_card.filter_include_zero')) ?></label>
          </div>
        </div>
      <?php endif; ?>

      <div class="col-12 col-xl-3">
        <label for="filterSearchQ" class="form-label jfn-label"><?= esc(lang('Warehouse.stock_card.filter_quick_search')) ?></label>
        <input type="text" id="filterSearchQ" name="q" maxlength="100" class="form-control"
               placeholder="<?= esc(lang('Warehouse.stock_card.filter_quick_ph'), 'attr') ?>"
               value="<?= esc($filters['q']) ?>">
      </div>
    </div>

    <div class="jfn-card-footer mt-3 pt-3">
      <a href="<?= site_url('warehouse/stock-card?tab=' . esc($activeTab)) ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.reset')) ?></a>
      <button type="submit" class="btn-jfn-primary"><?= esc(lang('Common.actions.filter')) ?></button>
    </div>
  </form>
</section>

<?php if ($activeTab === 'ledger'): ?>
  <!-- TAB 1: KARTU STOK & MUTASI -->
  <section class="jfn-card" data-live-refresh-zone="d2-stock-card-movements" data-live-domain="D2">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3"><?= esc(lang('Warehouse.stock_card.ledger_title')) ?></h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.ledger_subtitle')) ?></div>
      </div>
    </div>

    <!-- Ringkasan Rekonsiliasi Saldo Kartu Stok: Saldo Awal + Masuk (IN) - Keluar (OUT) = Saldo Akhir -->
    <div class="row g-2 mb-3">
      <div class="col-6 col-lg-3">
        <div class="border rounded-3 px-3 py-2 bg-body-tertiary h-100">
          <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.summary_opening')) ?></div>
          <div class="fw-bold fs-6 jfn-mono">
            <?= esc($fmtQty($openingBalance)) ?><?= $summaryUnit !== null ? ' ' . esc($summaryUnit) : '' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="border rounded-3 px-3 py-2 bg-body-tertiary h-100">
          <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.summary_in')) ?></div>
          <div class="fw-bold fs-6 jfn-mono text-success">
            +<?= esc($fmtQty($totalInSum)) ?><?= $summaryUnit !== null ? ' ' . esc($summaryUnit) : '' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="border rounded-3 px-3 py-2 bg-body-tertiary h-100">
          <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.summary_out')) ?></div>
          <div class="fw-bold fs-6 jfn-mono text-danger">
            -<?= esc($fmtQty($totalOutSum)) ?><?= $summaryUnit !== null ? ' ' . esc($summaryUnit) : '' ?>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="border rounded-3 px-3 py-2 bg-body-tertiary h-100">
          <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.summary_closing')) ?></div>
          <div class="fw-bold fs-6 jfn-mono">
            <?= esc($fmtQty($closingBalance)) ?><?= $summaryUnit !== null ? ' ' . esc($summaryUnit) : '' ?>
          </div>
        </div>
      </div>
    </div>

    <?php if ($movements === []): ?>
      <div class="jfn-empty-state">
        <p class="mb-1 fw-semibold"><?= esc(lang('Warehouse.stock_card.empty')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.stock_card.ledger_empty_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.stock_card.col_time')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_tx')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_ref')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_item')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_warehouse')) ?></th>
              <th><?= esc(lang('Common.labels.location')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_batch')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.filter_age_status')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_so')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_in')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_out')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_balance')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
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
                <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['running_balance'])) ?></td>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if (($ledgerPager['total_pages'] ?? 0) > 1): ?>
        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
          <span class="jfn-caption">
            <?= esc(lang('Warehouse.stock_card.page_of', ['page' => (int) $ledgerPager['page'], 'total' => (int) $ledgerPager['total_pages']])) ?>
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
    $whPills = ['' => lang('Warehouse.stock_card.filter_warehouse_all'), 'WH-RM' => 'WH-RM', 'WH-PROD' => 'WH-PROD', 'WH-FG' => 'WH-FG', 'WH-DEFECT' => 'WH-DEFECT'];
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
        <h2 class="jfn-h3"><?= esc(lang('Warehouse.stock_card.bal_title')) ?></h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.stock_card.bal_subtitle')) ?></div>
      </div>
    </div>

    <?php if ($balanceDetails === []): ?>
      <div class="jfn-empty-state">
        <p class="mb-1 fw-semibold"><?= esc(lang('Warehouse.stock_card.bal_empty_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.stock_card.bal_empty_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.stock_card.col_batch')) ?></th>
              <th><?= esc(lang('Warehouse.batch_balances.col_source')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_item')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_warehouse')) ?></th>
              <th><?= esc(lang('Common.labels.location')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_expiry_short')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.filter_age_status')) ?></th>
              <th><?= esc(lang('Warehouse.stock_card.col_so_disp')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_in')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_out')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.stock_card.col_balance')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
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
                      <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.batch_balances.disp_sellable')) ?></span>
                    <?php else: ?>
                      <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.stock_card.filter_disp_none')) ?></span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="jfn-caption">-</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty($row['qty_in'])) ?></td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty($row['qty_out'])) ?></td>
                <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_on_hand'])) ?></td>
                <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                <td class="jfn-nowrap text-end">
                  <a href="<?= site_url('warehouse/stock-card?' . http_build_query([
                      'tab'            => 'ledger',
                      'batch_id'       => $row['batch_id'],
                      'warehouse_code' => $row['warehouse_code'],
                  ])) ?>" class="btn-jfn-secondary btn-jfn-sm">
                    <?= esc(lang('Warehouse.stock_card.btn_mutations')) ?>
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
            <?= esc(lang('Warehouse.stock_card.page_of', ['page' => (int) $balancePager['page'], 'total' => (int) $balancePager['total_pages']])) ?>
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
    const I18N = <?= json_encode([
        'dateRangeError' => lang('Warehouse.stock_card.filter_date_err'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const form = document.getElementById('stockCardFilterForm');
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
  });
</script>
<?= $this->endSection() ?>