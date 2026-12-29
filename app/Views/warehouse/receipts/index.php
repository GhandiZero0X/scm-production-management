<?php
/**
 * Antrean & Riwayat IR Receipt serta Return Receipt (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/index.php
 */

$activeTab    = $tab ?? 'ir_queue';
$isReturnTab  = in_array($activeTab, ['return_queue', 'return_history'], true);
$isHistoryTab = in_array($activeTab, ['ir_history', 'return_history'], true);
$irKpiData    = $irKpi ?? [];
$retKpiData   = $retKpi ?? [];
$data         = $tabData ?? [];
$canPost      = ! empty($canPost);

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$fmtCompactQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (str_contains($val, '.')) {
        $val = rtrim(rtrim($val, '0'), '.');
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return isset($parts[1]) ? ($int . ',' . $parts[1]) : $int;
};

$fmtDateTime = static function (?string $ts): array {
    if ($ts === null || trim($ts) === '') {
        return ['-', ''];
    }
    try {
        $dt = (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'));

        return [$dt->format('d/m/Y'), $dt->format('H:i')];
    } catch (Throwable) {
        return [$ts, ''];
    }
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

$irTabs = [
    'ir_queue'   => ['label' => lang('Warehouse.receipts.tab_ir_queue'), 'count' => (int) ($irKpiData['pending_total'] ?? 0)],
    'ir_history' => ['label' => lang('Warehouse.receipts.tab_ir_history'), 'count' => (int) ($irKpiData['posted_total_docs'] ?? 0)],
];

$returnTabs = [
    'return_queue'   => ['label' => lang('Warehouse.receipts.tab_return_approved'), 'count' => (int) ($retKpiData['pending_count'] ?? 0)],
    'return_history' => ['label' => lang('Warehouse.receipts.tab_return_history'),  'count' => (int) ($retKpiData['posted_total_docs'] ?? 0)],
];

$tabs             = $isReturnTab ? $returnTabs : $irTabs;
$defectLocations  = $whDefectLocations ?? [];
$normRetStatus    = strtolower(trim((string) ($filters['return_status'] ?? '')));
$buildHistoryPill = static function (string $statusVal) use ($filters): string {
    $qParams = [
        'tab'           => 'return_history',
        'q'             => $filters['q'] ?? '',
        'location_code' => $filters['location_code'] ?? '',
        'start_date'    => $filters['start_date'] ?? '',
        'end_date'      => $filters['end_date'] ?? '',
        'return_status' => $statusVal,
    ];

    return site_url('warehouse/receipts?' . http_build_query(array_filter($qParams, static fn ($v): bool => $v !== '')));
};
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">
      <?= esc($isReturnTab ? lang('Warehouse.receipts.tab_return_queue') : lang('Warehouse.receipts.tab_ir_queue')) ?>
    </h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.receipts.index_title')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receipts?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= esc(lang('Common.actions.refresh')) ?></span>
    </a>
  </div>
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

<!-- 2. Row 1 — KPI Cards -->
<div data-jfn-realtime-section="kpi">
<?php if ($isReturnTab): ?>
  <section aria-label="<?= esc(lang('Warehouse.receipts.kpi_ret_aria'), 'attr') ?>">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receipts.kpi_ret_pending_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($retKpiData['pending_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.receipts.kpi_ret_pending_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--red">
          <div class="jfn-kpi-title"><?= esc($activeTab === 'return_history' ? lang('Warehouse.receipts.kpi_ret_qty_title_hist') : lang('Warehouse.receipts.kpi_ret_qty_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($retKpiData['pending_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.receipts.kpi_ret_qty_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receipts.kpi_ret_month_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($retKpiData['posted_month_docs'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.receipts.kpi_ret_month_sub')) ?></div>
        </div>
      </div>
    </div>
  </section>
<?php else: ?>
  <section aria-label="<?= esc(lang('Warehouse.receipts.kpi_ir_aria'), 'attr') ?>">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receipts.kpi_ir_queue_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($irKpiData['pending_total'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption">
            <?= esc(lang('Warehouse.receipts.kpi_ir_queue_sub', ['initial' => (int) ($irKpiData['pending_initial_count'] ?? 0), 'hold' => (int) ($irKpiData['pending_hold_count'] ?? 0)])) ?>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receipts.kpi_ir_month_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($irKpiData['posted_month_docs'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption">
            <?= esc(lang('Warehouse.receipts.kpi_ir_month_sub', ['fg' => $fmtQty($irKpiData['posted_month_fg_qty'] ?? '0'), 'defect' => $fmtQty($irKpiData['posted_month_def_qty'] ?? '0')])) ?>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.receipts.kpi_ir_ret_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($retKpiData['pending_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption">
            <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="text-decoration-none"><?= esc(lang('Warehouse.receipts.kpi_ir_ret_link')) ?></a>
          </div>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>
</div>

<!-- 3. Main Tabbed Card -->
<section class="jfn-card" aria-label="<?= esc($isReturnTab ? lang('Warehouse.receipts.tab_return_queue') : lang('Warehouse.receipts.tab_ir_queue'), 'attr') ?>" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-receipts-list" data-live-domain="D2">
  <!-- Segmented Tabs (+ Return Status Filter Pills on return_history) -->
  <div class="jfn-receipt-tabs justify-content-between" data-jfn-realtime-section="tabs">
    <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="<?= esc($isReturnTab ? lang('Warehouse.receipts.bc_return') : lang('Warehouse.receipts.bc_ir'), 'attr') ?>">
      <?php foreach ($tabs as $tabKey => $tabMeta): ?>
        <a href="<?= site_url('warehouse/receipts?tab=' . urlencode($tabKey)) ?>"
           role="tab"
           aria-selected="<?= $activeTab === $tabKey ? 'true' : 'false' ?>"
           class="jfn-receipt-tab <?= $activeTab === $tabKey ? 'is-active' : '' ?>">
          <span><?= esc($tabMeta['label']) ?></span>
          <?php if ($tabMeta['count'] !== null): ?>
            <span class="jfn-receipt-tab-count"><?= (int) $tabMeta['count'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($activeTab === 'return_history'): ?>
      <div class="jfn-status-pills" role="group" aria-label="<?= esc(lang('Warehouse.receipts.col_followup_status'), 'attr') ?>">
        <a href="<?= $buildHistoryPill('') ?>"
           class="jfn-status-pill <?= $normRetStatus === '' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.receipts.pill_all')) ?></a>
        <a href="<?= $buildHistoryPill('in_progress') ?>"
           class="jfn-status-pill <?= in_array($normRetStatus, ['in_progress', 'replacement in progress', 'dalam penggantian'], true) ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.receipts.pill_in_progress')) ?></a>
        <a href="<?= $buildHistoryPill('completed') ?>"
           class="jfn-status-pill <?= in_array($normRetStatus, ['completed', 'selesai'], true) ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.receipts.pill_completed')) ?></a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/receipts') ?>" id="receiptFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <?php if ($activeTab === 'return_history' && $normRetStatus !== ''): ?>
      <input type="hidden" name="return_status" value="<?= esc($filters['return_status'] ?? '') ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $activeTab === 'ir_history' ? 'col-lg-3' : ($activeTab === 'return_history' ? 'col-lg-4' : 'col-lg-8') ?>">
        <label for="receiptSearchQ" class="form-label jfn-label"><?= esc(lang('Common.labels.search')) ?></label>
        <input type="text"
               id="receiptSearchQ"
               name="q"
               maxlength="100"
               class="form-control"
               placeholder="<?= esc($activeTab === 'return_history' ? lang('Warehouse.receipts.filter_search_ph_reth') : ($activeTab === 'return_queue' ? lang('Warehouse.receipts.filter_search_ph_retq') : lang('Warehouse.receipts.filter_search_ph_ir')), 'attr') ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <?php if ($activeTab === 'ir_queue'): ?>
        <div class="col-12 col-md-6 col-lg-3">
          <label for="receiptQueueType" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_queue_type')) ?></label>
          <select id="receiptQueueType" name="queue_type" class="form-select">
            <option value=""><?= esc(lang('Warehouse.receipts.filter_all_types')) ?></option>
            <option value="IR_INITIAL" <?= ($filters['queue_type'] ?? '') === 'IR_INITIAL' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_ir_initial')) ?></option>
            <option value="HOLD_RESOLUTION" <?= ($filters['queue_type'] ?? '') === 'HOLD_RESOLUTION' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></option>
          </select>
        </div>
      <?php elseif ($activeTab === 'ir_history'): ?>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptTypeFilter" class="form-label jfn-label"><?= esc(lang('Common.labels.type')) ?></label>
          <select id="receiptTypeFilter" name="receipt_type" class="form-select">
            <option value=""><?= esc(lang('Warehouse.receipts.filter_all_types')) ?></option>
            <option value="initial" <?= ($filters['receipt_type'] ?? '') === 'initial' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_ir_initial')) ?></option>
            <option value="hold" <?= ($filters['receipt_type'] ?? '') === 'hold' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></option>
          </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptCatFilter" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_wh_cat')) ?></label>
          <select id="receiptCatFilter" name="qc_category" class="form-select">
            <option value=""><?= esc(lang('Warehouse.receipts.filter_all_cats')) ?></option>
            <option value="ACCEPTED" <?= ($filters['qc_category'] ?? '') === 'ACCEPTED' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_cat_fg')) ?></option>
            <option value="REJECTED" <?= ($filters['qc_category'] ?? '') === 'REJECTED' ? 'selected' : '' ?>><?= esc(lang('Warehouse.receipts.filter_cat_defect')) ?></option>
          </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptStartDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_start_date')) ?></label>
          <input type="date" id="receiptStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptEndDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_end_date')) ?></label>
          <input type="date" id="receiptEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php elseif ($activeTab === 'return_queue'): ?>
        <div class="col-12 col-md-6 col-lg-3">
          <label for="receiptApprovedDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_approved_date')) ?></label>
          <input type="date" id="receiptApprovedDate" name="approved_date" class="form-control" value="<?= esc($filters['approved_date'] ?? '') ?>">
        </div>
      <?php else: ?>
        <div class="col-12 col-md-4 col-lg-3">
          <label for="receiptLocationFilter" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_loc_defect')) ?></label>
          <select id="receiptLocationFilter" name="location_code" class="form-select">
            <option value=""><?= esc(lang('Warehouse.receipts.filter_loc_defect_all')) ?></option>
            <?php foreach ($defectLocations as $loc): ?>
              <option value="<?= esc((string) $loc['code']) ?>" <?= ($filters['location_code'] ?? '') === (string) $loc['code'] ? 'selected' : '' ?>>
                <?= esc((string) $loc['code']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
          <label for="receiptStartDateReturn" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_start_date')) ?></label>
          <input type="date" id="receiptStartDateReturn" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-4 col-lg-2">
          <label for="receiptEndDateReturn" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.filter_end_date')) ?></label>
          <input type="date" id="receiptEndDateReturn" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php endif; ?>

      <div class="col-12 col-md-4 col-lg-1">
        <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Common.actions.filter')) ?></button>
      </div>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- TAB 1: ANTREAN IR RECEIPT -->
  <?php if ($activeTab === 'ir_queue'): ?>
    <?php $rows = $data['rows'] ?? []; ?>
    <?php if ($rows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.receipts.empty_ir_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.receipts.empty_ir_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.receipts.col_ref_ir_date')) ?></th>
              <th><?= esc(lang('Common.labels.type')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_pro_product')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_so_fifo')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_accepted')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_hold_qc')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_rejected')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
              $isHoldRes = ($row['queue_type'] ?? '') === 'HOLD_RESOLUTION';
              [$dtStr, $tmStr] = $fmtDateTime($isHoldRes ? ($row['resolved_at'] ?? null) : ($row['inspected_at'] ?? null));
              $formUrl = site_url('warehouse/receipts/ir/' . (int) $row['inspection_report_id'] . '/form')
                  . ($isHoldRes ? '?hold_resolution_id=' . (int) $row['hold_resolution_id'] : '');
              $soList = $row['so_preview_list'] ?? [];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $row['ir_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc($dtStr . ($tmStr !== '' ? ' ' . $tmStr : '')) ?></div>
                </td>
                <td class="jfn-nowrap">
                  <?php if ($isHoldRes): ?>
                    <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></span>
                    <div class="jfn-caption mt-1"><?= esc(($row['resolution_type'] ?? '') === 'RELEASE_ACCEPTED' ? lang('Warehouse.receipts.badge_release_accepted') : lang('Warehouse.receipts.badge_confirm_rejected')) ?></div>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.filter_ir_initial')) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="jfn-mono fw-semibold"><?= esc((string) $row['pro_number']) ?></div>
                  <div class="fw-medium"><?= esc((string) $row['item_name']) ?></div>
                </td>
                <td>
                  <?php if ($soList === []): ?>
                    <span class="text-secondary">—</span>
                  <?php else: ?>
                    <?php foreach ($soList as $soNum): ?>
                      <span class="jfn-doc-pill jfn-doc-so mb-1"><?= esc($soNum) ?></span>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty((string) ($row['postable_accepted'] ?? '0'))) ?></td>
                <td class="jfn-num">
                  <?php if (bccomp((string) ($row['qty_hold'] ?? '0'), '0.0000', 4) > 0): ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc($fmtQty((string) $row['qty_hold'])) ?></span>
                  <?php else: ?>
                    <span class="text-secondary">0,00</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty((string) ($row['postable_rejected'] ?? '0'))) ?></td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canPost): ?>
                    <a href="<?= $formUrl ?>" class="btn-jfn-primary btn-jfn-sm"><?= esc(lang('Warehouse.receipts.btn_process_receive')) ?></a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.receipts.badge_warehouse_only')) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 2: RIWAYAT IR RECEIPT -->
  <?php elseif ($activeTab === 'ir_history'): ?>
    <?php
    $items      = $data['items'] ?? [];
    $pagination = $data['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
    ?>
    <?php if ($items === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.receipts.empty_ir_hist_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.receipts.empty_ir_hist_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.receipts.col_ir_receipt_date')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_ref_ir')) ?></th>
              <th><?= esc(lang('Common.labels.type')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_fg_product')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_so')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_in_wh_fg')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_in_wh_defect')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th><?= esc(lang('Common.labels.status')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <?php
              [$dtStr, $tmStr] = $fmtDateTime($item['created_at'] ?? null);
              $isHoldPost = ! empty($item['hold_resolution_id']);
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-mono fw-semibold"><?= esc((string) $item['ir_receipt_number']) ?></div>
                  <div class="jfn-caption"><?= esc($fmtDate((string) $item['receipt_date']) . ($tmStr !== '' ? ' ' . $tmStr : '')) ?></div>
                </td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $item['ir_number']) ?></span></td>
                <td class="jfn-nowrap">
                  <?php if ($isHoldPost): ?>
                    <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.filter_ir_initial')) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="fw-medium"><?= esc((string) $item['item_name']) ?></div>
                  <div class="jfn-mono jfn-caption"><?= esc((string) $item['item_code']) ?></div>
                </td>
                <td>
                  <?php if (empty($item['so_numbers'])): ?>
                    <span class="text-secondary">—</span>
                  <?php else: ?>
                    <?php foreach ($item['so_numbers'] as $soNum): ?>
                      <span class="jfn-doc-pill jfn-doc-so mb-1"><?= esc($soNum) ?></span>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty((string) ($item['fg_qty'] ?? '0'))) ?></td>
                <td class="jfn-num fw-semibold <?= bccomp((string) ($item['defect_qty'] ?? '0'), '0.0000', 4) > 0 ? 'text-danger' : 'text-secondary' ?>">
                  <?= esc($fmtQty((string) ($item['defect_qty'] ?? '0'))) ?>
                </td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($item['unit_code'] ?? 'PCS')) ?></td>
                <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.badge_completed')) ?></span></td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url('warehouse/receipts/ir/' . (int) $item['id']) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.detail')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 3: ANTREAN RETURN RECEIPT -->
  <?php elseif ($activeTab === 'return_queue'): ?>
    <?php $rows = $data['rows'] ?? []; ?>
    <?php if ($rows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.receipts.empty_ret_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.receipts.empty_ret_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.receipts.col_return_no')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_ref_do')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_ref_so')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_customer')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_goods')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_qty_return')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_approval')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php $retItems = $row['items'] ?? []; ?>
              <tr>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $row['return_number']) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($row['do_number'] ?? '-')) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td class="fw-medium"><?= esc((string) $row['customer_name']) ?></td>
                <td>
                  <?php foreach ($retItems as $ri): ?>
                    <div><?= esc((string) $ri['item_name']) ?></div>
                    <div class="jfn-mono jfn-caption">
                      <?= esc((string) $ri['item_code']) ?>
                      <?php if (! empty($ri['default_source_batch_number'])): ?>
                        &bull; <?= esc(lang('Warehouse.receipts.lbl_src_batch')) ?> <?= esc((string) $ri['default_source_batch_number']) ?>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty((string) ($row['total_qty_return_base'] ?? '0'))) ?></td>
                <td class="jfn-nowrap fw-semibold">PCS</td>
                <td>
                  <div class="jfn-caption"><?= esc(lang('Warehouse.receipts.lbl_verify')) ?> <strong class="text-dark"><?= esc((string) ($row['qc_verified_by_name'] ?? '-')) ?></strong></div>
                  <div class="jfn-caption">ACC: <strong class="text-dark"><?= esc((string) ($row['approved_by_name'] ?? '-')) ?></strong></div>
                </td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canPost): ?>
                    <?php $retId = (int) ($row['sales_return_id'] ?? $row['id'] ?? 0); ?>
                    <a href="<?= site_url('warehouse/receipts/return/' . $retId . '/form') ?>" class="btn-jfn-primary btn-jfn-sm"><?= esc(lang('Warehouse.receipts.btn_process_receive')) ?></a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.receipts.badge_warehouse_only')) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 4: RIWAYAT RETURN RECEIPT -->
  <?php else: ?>
    <?php
    $items      = $data['items'] ?? [];
    $pagination = $data['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
    ?>
    <?php if ($items === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.receipts.empty_ret_hist_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.receipts.empty_ret_hist_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Common.labels.date')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_rr_no')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_ref_return')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_ref_so')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_customer')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_goods')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_loc_defect')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_return_batch')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_qty_received')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.col_followup_status')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <?php
              [$dtStr, $tmStr] = $fmtDateTime($item['created_at'] ?? null);
              if ($dtStr === '-') {
                  $dtStr = $fmtDate((string) ($item['receipt_date'] ?? ''));
              }
              $details      = $item['items_detail'] ?? [];
              $firstDetail  = $details[0] ?? null;
              $retStatus    = (string) ($item['return_status'] ?? '');
              $isDoneStatus = $retStatus === 'Completed';
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div><?= esc($dtStr) ?></div>
                  <?php if ($tmStr !== ''): ?>
                    <div class="jfn-caption"><?= esc($tmStr) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) $item['rr_number']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $item['return_number']) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $item['so_number']) ?></span></td>
                <td class="fw-medium"><?= esc((string) $item['customer_name']) ?></td>
                <td>
                  <?php if ($firstDetail !== null): ?>
                    <?php foreach ($details as $d): ?>
                      <div><?= esc((string) $d['item_name']) ?></div>
                      <div class="jfn-mono jfn-caption"><?= esc((string) $d['item_code']) ?></div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <span class="text-secondary">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono jfn-nowrap">
                  <?php if ($details !== []): ?>
                    <?= esc(implode(', ', array_unique(array_column($details, 'location_code')))) ?>
                  <?php else: ?>
                    &mdash;
                  <?php endif; ?>
                </td>
                <td class="jfn-mono jfn-nowrap">
                  <?= ! empty($item['batches']) ? esc(implode(', ', $item['batches'])) : '&mdash;' ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <div class="fw-semibold text-success"><?= esc($fmtQty((string) ($item['total_qty'] ?? '0'))) ?></div>
                  <?php if ($firstDetail !== null): ?>
                    <div class="jfn-caption"><?= esc(lang('Warehouse.receipts.lbl_claim')) ?> <?= esc($fmtCompactQty((string) $firstDetail['qty_return'])) ?> <?= esc((string) $firstDetail['claim_unit_code']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($firstDetail['base_unit_code'] ?? 'PCS')) ?></td>
                <td class="jfn-nowrap">
                  <?php if ($isDoneStatus): ?>
                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.badge_completed')) ?></span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.badge_replacement_prog')) ?></span>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url('warehouse/receipts/return/' . (int) $item['id']) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.detail')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- Pagination for History Tabs -->
  <?php if ($isHistoryTab && ($pagination['total_pages'] ?? 0) > 1): ?>
    <div class="jfn-pagination">
      <div class="jfn-caption">
        <?= esc(lang('Common.pagination.showing', ['from' => (int) $pagination['from'], 'to' => (int) $pagination['to'], 'total' => (int) $pagination['total'], 'item' => lang('Warehouse.receipts.pagination_docs')])) ?>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
          <?php
          $qParams         = $filters;
          $qParams['page'] = $p;
          $pageUrl         = site_url('warehouse/receipts?' . http_build_query(array_filter($qParams, static fn ($v): bool => $v !== '')));
          ?>
          <a href="<?= $pageUrl ?>" class="jfn-page-btn <?= $p === (int) $pagination['page'] ? 'is-active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    </div>
  <?php endif; ?>
  </div>
</section>
<script type="application/json" id="receiptIndexI18n"><?= json_encode(['dateRangeError' => lang('Warehouse.receipts.filter_date_err')], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receipts.js') ?>"></script>
<?= $this->endSection() ?>
