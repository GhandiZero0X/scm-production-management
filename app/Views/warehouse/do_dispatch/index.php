<?php
/**
 * Antrean & Riwayat Barang Keluar DO (Domain D2 / UC-19)
 * Lokasi: app/Views/warehouse/do_dispatch/index.php
 */

$activeTab   = $tab ?? 'queue';
$isHistory   = $activeTab === 'history';
$kpiData     = $kpi ?? [];
$canDispatch = ! empty($canDispatch);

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

$renderTypeBadge = static function (string $doType): string {
    return match (strtoupper($doType)) {
        'REJECT'    => '<span class="jfn-chip jfn-chip-red">' . esc(lang('Warehouse.do_dispatch.type_reject')) . '</span>',
        'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">' . esc(lang('Warehouse.do_dispatch.type_pengganti')) . '</span>',
        default     => '<span class="jfn-chip jfn-chip-blue">' . esc(lang('Warehouse.do_dispatch.type_reguler')) . '</span>',
    };
};

$renderStatusBadge = static function (string $status): string {
    return match ($status) {
        'Siap Kirim' => '<span class="jfn-chip jfn-chip-blue">' . esc(ui_status_label('Siap Kirim')) . '</span>',
        'Kirim'      => '<span class="jfn-chip jfn-chip-amber">' . esc(ui_status_label('Dalam Perjalanan')) . '</span>',
        'Diterima'   => '<span class="jfn-chip jfn-chip-green">' . esc(ui_status_label('Diterima')) . '</span>',
        default      => '<span class="jfn-chip jfn-chip-gray">' . esc(ui_status_label($status)) . '</span>',
    };
};

$buildQueueWhPill = static function (string $whVal) use ($filters): string {
    $params = array_filter([
        'tab'            => 'queue',
        'q'              => $filters['q'] ?? '',
        'do_type'        => $filters['do_type'] ?? '',
        'warehouse_code' => $whVal,
    ], static fn ($v): bool => $v !== '');

    return site_url('warehouse/do-dispatch?' . http_build_query($params));
};

$buildHistoryStatusPill = static function (string $statusVal) use ($filters): string {
    $params = array_filter([
        'tab'            => 'history',
        'q'              => $filters['q'] ?? '',
        'do_type'        => $filters['do_type'] ?? '',
        'warehouse_code' => $filters['warehouse_code'] ?? '',
        'start_date'     => $filters['start_date'] ?? '',
        'end_date'       => $filters['end_date'] ?? '',
        'status'         => $statusVal,
    ], static fn ($v): bool => $v !== '');

    return site_url('warehouse/do-dispatch?' . http_build_query($params));
};

$queueRows    = $queueData['rows'] ?? [];
$historyItems = $historyData['items'] ?? [];
$pagination   = $historyData['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
$curWh        = strtoupper((string) ($filters['warehouse_code'] ?? ''));
$curStatus    = (string) ($filters['status'] ?? '');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.do_dispatch.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.do_dispatch.index_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/do-dispatch?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= esc($isHistory ? lang('Warehouse.do_dispatch.btn_refresh_history') : lang('Warehouse.do_dispatch.btn_refresh_queue')) ?></span>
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

<!-- 2. Row 1 — 3 KPI Cards -->
<div data-jfn-realtime-section="kpi">
<?php if ($isHistory): ?>
  <section aria-label="<?= esc(lang('Warehouse.do_dispatch.kpi_hist_aria'), 'attr') ?>">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_total')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($kpiData['history_total_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_total_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_qty')) ?></div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($kpiData['history_total_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_qty_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_received')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($kpiData['received_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_hist_in_transit', ['count' => (int) ($kpiData['kirim_count'] ?? 0)])) ?></div>
        </div>
      </div>
    </div>
  </section>
<?php else: ?>
  <section aria-label="<?= esc(lang('Warehouse.do_dispatch.kpi_queue_aria'), 'attr') ?>">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_ready_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($kpiData['ready_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_ready_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_ready_qty_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($kpiData['ready_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_ready_qty_sub')) ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title"><?= esc(lang('Warehouse.do_dispatch.kpi_today_title')) ?></div>
          <div class="jfn-kpi-value"><?= esc(lang('Warehouse.receipts.doc_unit', ['count' => (int) ($kpiData['dispatched_today_count'] ?? 0)])) ?></div>
          <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.do_dispatch.kpi_today_sub')) ?></div>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>
</div>

<!-- 3. Main Full-Width Tabbed Card -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.do_dispatch.index_title'), 'attr') ?>" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-do-dispatch-list" data-live-domain="D2">
  <div class="jfn-do-tabs" data-jfn-realtime-section="tabs">
    <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="<?= esc(lang('Warehouse.do_dispatch.index_title'), 'attr') ?>">
      <a href="<?= site_url('warehouse/do-dispatch?tab=queue') ?>"
         role="tab"
         aria-selected="<?= ! $isHistory ? 'true' : 'false' ?>"
         class="jfn-do-tab <?= ! $isHistory ? 'is-active' : '' ?>">
        <span><?= esc(lang('Warehouse.do_dispatch.tab_queue')) ?></span>
        <span class="jfn-do-tab-count"><?= (int) ($kpiData['ready_count'] ?? 0) ?></span>
      </a>
      <a href="<?= site_url('warehouse/do-dispatch?tab=history') ?>"
         role="tab"
         aria-selected="<?= $isHistory ? 'true' : 'false' ?>"
         class="jfn-do-tab <?= $isHistory ? 'is-active' : '' ?>">
        <span><?= esc(lang('Warehouse.do_dispatch.tab_history')) ?></span>
        <span class="jfn-do-tab-count"><?= (int) ($kpiData['history_total_count'] ?? 0) ?></span>
      </a>
    </div>

    <?php if ($isHistory): ?>
      <div class="jfn-filter-pills" role="group" aria-label="<?= esc(lang('Warehouse.do_dispatch.col_status'), 'attr') ?>">
        <a href="<?= $buildHistoryStatusPill('') ?>" class="jfn-filter-pill <?= $curStatus === '' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_all')) ?></a>
        <a href="<?= $buildHistoryStatusPill('Kirim') ?>" class="jfn-filter-pill <?= $curStatus === 'Kirim' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_kirim')) ?></a>
        <a href="<?= $buildHistoryStatusPill('Diterima') ?>" class="jfn-filter-pill <?= $curStatus === 'Diterima' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_diterima')) ?></a>
      </div>
    <?php else: ?>
      <div class="jfn-filter-pills" role="group" aria-label="<?= esc(lang('Warehouse.do_dispatch.filter_src_wh'), 'attr') ?>">
        <a href="<?= $buildQueueWhPill('') ?>" class="jfn-filter-pill <?= $curWh === '' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_all')) ?></a>
        <a href="<?= $buildQueueWhPill('WH-FG') ?>" class="jfn-filter-pill <?= $curWh === 'WH-FG' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_wh_fg')) ?></a>
        <a href="<?= $buildQueueWhPill('WH-DEFECT') ?>" class="jfn-filter-pill <?= $curWh === 'WH-DEFECT' ? 'is-active' : '' ?>"><?= esc(lang('Warehouse.do_dispatch.pill_wh_defect')) ?></a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/do-dispatch') ?>" id="doDispatchFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <?php if ($isHistory && $curStatus !== ''): ?>
      <input type="hidden" name="status" value="<?= esc($curStatus) ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $isHistory ? 'col-lg-3' : 'col-lg-5' ?>">
        <label for="doSearchQ" class="form-label jfn-label"><?= esc(lang('Common.labels.search')) ?></label>
        <input type="text"
               id="doSearchQ"
               name="q"
               maxlength="100"
               class="form-control"
               placeholder="<?= esc(lang('Warehouse.do_dispatch.filter_search_ph'), 'attr') ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <div class="col-12 col-sm-6 <?= $isHistory ? 'col-lg-2' : 'col-lg-3' ?>">
        <label for="doTypeFilter" class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.filter_do_type')) ?></label>
        <select id="doTypeFilter" name="do_type" class="form-select">
          <option value=""><?= esc(lang('Warehouse.do_dispatch.filter_all_types')) ?></option>
          <option value="REGULER" <?= ($filters['do_type'] ?? '') === 'REGULER' ? 'selected' : '' ?>><?= esc(lang('Warehouse.do_dispatch.type_reguler')) ?></option>
          <option value="REJECT" <?= ($filters['do_type'] ?? '') === 'REJECT' ? 'selected' : '' ?>><?= esc(lang('Warehouse.do_dispatch.type_reject')) ?></option>
          <option value="PENGGANTI" <?= ($filters['do_type'] ?? '') === 'PENGGANTI' ? 'selected' : '' ?>><?= esc(lang('Warehouse.do_dispatch.type_pengganti')) ?></option>
        </select>
      </div>

      <div class="col-12 col-sm-6 <?= $isHistory ? 'col-lg-2' : 'col-lg-2' ?>">
        <label for="doWhFilter" class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.filter_src_wh')) ?></label>
        <select id="doWhFilter" name="warehouse_code" class="form-select">
          <option value=""><?= esc(lang('Warehouse.do_dispatch.filter_all_wh')) ?></option>
          <option value="WH-FG" <?= $curWh === 'WH-FG' ? 'selected' : '' ?>>WH-FG</option>
          <option value="WH-DEFECT" <?= $curWh === 'WH-DEFECT' ? 'selected' : '' ?>>WH-DEFECT</option>
        </select>
      </div>

      <?php if ($isHistory): ?>
        <div class="col-6 col-lg-2">
          <label for="doStartDate" class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.filter_start_date')) ?></label>
          <input type="date" id="doStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-lg-2">
          <label for="doEndDate" class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.filter_end_date')) ?></label>
          <input type="date" id="doEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php endif; ?>

      <div class="col-12 <?= $isHistory ? 'col-lg-1' : 'col-lg-2' ?> d-flex gap-2">
        <button type="submit" class="btn-jfn-secondary flex-grow-1"><?= esc(lang('Common.actions.filter')) ?></button>
      </div>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- Table Content -->
  <?php if (! $isHistory): ?>
    <?php if ($queueRows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.do_dispatch.empty_queue_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.do_dispatch.empty_queue_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.do_dispatch.col_created_at')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_do_no')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_type')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_so_no')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_customer_addr')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_src_wh')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_product')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_avail_batches')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.col_do_qty_order')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.col_target_pick')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_status')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($queueRows as $row): ?>
              <?php
              [$dtDate, $dtTime] = $fmtDateTime((string) ($row['created_at'] ?? ''));
              $primary           = $row['primary_item'] ?? null;
              $extraCnt          = (int) ($row['extra_item_count'] ?? 0);
              $batches           = $row['eligible_batches'] ?? [];
              $doId              = (int) $row['id'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div><?= esc($dtDate) ?></div>
                  <?php if ($dtTime !== ''): ?>
                    <div class="jfn-caption"><?= esc($dtTime) ?> WIB</div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap">
                  <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) $row['do_number']) ?></span>
                  <?php if (! empty($row['return_number'])): ?>
                    <div class="jfn-caption jfn-mono mt-1">Retur: <?= esc((string) $row['return_number']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap"><?= $renderTypeBadge((string) $row['do_type']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= esc((string) ($row['customer_name'] ?? '-')) ?></div>
                  <div class="jfn-caption"><?= esc((string) ($row['shipping_address'] ?? '-')) ?></div>
                </td>
                <td class="jfn-mono jfn-nowrap fw-semibold"><?= esc((string) $row['source_warehouse_code']) ?></td>
                <td>
                  <?php if ($primary !== null): ?>
                    <div class="fw-medium"><?= esc((string) $primary['item_name']) ?></div>
                    <div class="jfn-caption jfn-mono">
                      <?= esc((string) $primary['item_code']) ?>
                      <?php if ($extraCnt > 0): ?>
                        <?= esc(lang('Warehouse.do_dispatch.more_items', ['count' => $extraCnt])) ?>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="text-secondary">—</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono">
                  <?php if ($batches !== []): ?>
                    <?= esc(implode(', ', array_slice($batches, 0, 2))) ?>
                    <?php if (count($batches) > 2): ?>
                      <div class="jfn-caption"><?= esc(lang('Warehouse.do_dispatch.more_batches', ['count' => count($batches) - 2])) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.do_dispatch.badge_empty_bal')) ?></span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <?php if ($primary !== null): ?>
                    <div class="fw-semibold"><?= esc($fmtCompactQty((string) $primary['qty_delivered'])) ?> <?= esc((string) $primary['unit_code']) ?></div>
                    <div class="jfn-caption">1 <?= esc((string) $primary['unit_code']) ?> = <?= esc($fmtCompactQty((string) $primary['conversion_factor_snapshot'])) ?> PCS</div>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($fmtQty((string) $row['total_qty_base'])) ?></td>
                <td class="jfn-nowrap">
                  <?= $renderStatusBadge((string) $row['status']) ?>
                  <?php if (empty($row['is_stock_sufficient'])): ?>
                    <div class="mt-1"><span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.do_dispatch.badge_short_stock')) ?></span></div>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canDispatch): ?>
                    <a href="<?= site_url("warehouse/do-dispatch/{$doId}/process") ?>" class="btn-jfn-primary btn-jfn-sm"><?= esc(lang('Warehouse.do_dispatch.btn_process_ship')) ?></a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.do_dispatch.badge_read_only')) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <?php if ($historyItems === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.do_dispatch.empty_hist_title')) ?></p>
        <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.do_dispatch.empty_hist_desc')) ?></p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.do_dispatch.col_do_time')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_type')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_so_no')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_customer')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_src_wh')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_batch_rack')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.col_do_qty_order')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.col_qty_shipped')) ?></th>
              <th><?= esc(lang('Warehouse.do_dispatch.col_status')) ?></th>
              <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($historyItems as $row): ?>
              <?php
              [$dtDate, $dtTime] = $fmtDateTime((string) ($row['dispatched_at'] ?? $row['created_at'] ?? ''));
              $primary           = $row['primary_item'] ?? null;
              $batches           = $row['batches'] ?? [];
              $locs              = $row['locations'] ?? [];
              $doId              = (int) $row['id'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-doc-pill jfn-doc-do"><?= esc((string) $row['do_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc($dtDate . ($dtTime !== '' ? ' ' . $dtTime : '')) ?></div>
                </td>
                <td class="jfn-nowrap"><?= $renderTypeBadge((string) $row['do_type']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= esc((string) ($row['customer_name'] ?? '-')) ?></div>
                  <div class="jfn-caption"><?= esc((string) ($row['shipping_address'] ?? '-')) ?></div>
                </td>
                <td class="jfn-mono jfn-nowrap fw-semibold"><?= esc((string) $row['source_warehouse_code']) ?></td>
                <td class="jfn-mono">
                  <?php if ($batches !== []): ?>
                    <div><?= esc(implode(', ', $batches)) ?></div>
                    <?php if ($locs !== []): ?>
                      <div class="jfn-caption"><?= esc(implode(', ', $locs)) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-secondary">—</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <?php if ($primary !== null): ?>
                    <div class="fw-semibold"><?= esc($fmtCompactQty((string) $primary['qty_delivered'])) ?> <?= esc((string) $primary['unit_code']) ?></div>
                    <div class="jfn-caption">1 <?= esc((string) $primary['unit_code']) ?> = <?= esc($fmtCompactQty((string) $primary['conversion_factor_snapshot'])) ?> PCS</div>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold jfn-nowrap"><?= esc($fmtQty((string) $row['total_qty_base'])) ?></td>
                <td class="jfn-nowrap"><?= $renderStatusBadge((string) $row['status']) ?></td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url("warehouse/do-dispatch/{$doId}") ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.detail')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ((int) ($pagination['total_pages'] ?? 0) > 1): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
          <div class="jfn-caption">
            <?= esc(lang('Warehouse.do_dispatch.pagination_docs', ['from' => (int) $pagination['from'], 'to' => (int) $pagination['to'], 'total' => (int) $pagination['total']])) ?>
          </div>
          <nav aria-label="<?= esc(lang('Warehouse.do_dispatch.bc_history'), 'attr') ?>">
            <ul class="pagination pagination-sm mb-0">
              <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
                <?php
                $pageQuery = array_filter([
                    'tab'            => 'history',
                    'q'              => $filters['q'] ?? '',
                    'do_type'        => $filters['do_type'] ?? '',
                    'warehouse_code' => $filters['warehouse_code'] ?? '',
                    'status'         => $filters['status'] ?? '',
                    'start_date'     => $filters['start_date'] ?? '',
                    'end_date'       => $filters['end_date'] ?? '',
                    'page'           => $p,
                ], static fn ($v): bool => $v !== '');
                ?>
                <li class="page-item <?= $p === (int) $pagination['page'] ? 'active' : '' ?>">
                  <a class="page-link" href="<?= site_url('warehouse/do-dispatch?' . http_build_query($pageQuery)) ?>"><?= $p ?></a>
                </li>
              <?php endfor; ?>
            </ul>
          </nav>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
<script type="application/json" id="doDispatchIndexI18n"><?= json_encode(['dateRangeError' => lang('Warehouse.do_dispatch.filter_date_err')], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-do-dispatch.js') ?>"></script>
<?= $this->endSection() ?>
