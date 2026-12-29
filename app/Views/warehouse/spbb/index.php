<?php
/**
 * Antrean & Daftar SPBB FEFO (Domain D2 / UC-16)
 * Lokasi: app/Views/warehouse/spbb/index.php
 */

$activeTab   = $tab ?? 'queue';
$isHistory   = $activeTab === 'history';
$kpiData     = $kpi ?? [];
$proGroups   = $isHistory ? ($historyData['pro_groups'] ?? []) : ($queueData['pro_groups'] ?? []);
$totalRows   = $isHistory ? (int) ($historyData['total_spbb_docs'] ?? 0) : (int) ($queueData['total_rows'] ?? 0);
$totalPros   = $isHistory ? (int) (($historyData['pagination']['total'] ?? count($proGroups))) : (int) ($queueData['total_pros'] ?? count($proGroups));
$pagination  = $historyData['pagination'] ?? ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0];
$proOptions  = $historyData['pro_options'] ?? [];
$pendingTotal = (int) ($kpiData['pending_total'] ?? 0);

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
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

$typeChip = static function (string $type): array {
    return match ($type) {
        'LANJUTAN' => ['jfn-chip-amber', 'LANJUTAN'],
        default    => ['jfn-chip jfn-doc-ret', 'AWAL'],
    };
};

$proTypeChip = static function (string $proType): array {
    return match ($proType) {
        'KONSOLIDASI'    => ['jfn-chip-blue', lang('Warehouse.spbb.pro_type_konsolidasi')],
        'TAMBAHAN_RETUR' => ['jfn-chip-red', lang('Warehouse.spbb.pro_type_retur')],
        default          => ['jfn-chip-amber', lang('Warehouse.spbb.pro_type_tunggal')],
    };
};

$stockChip = static function (string $status): array {
    return match ($status) {
        'SPLIT_BATCH' => ['jfn-chip-amber', lang('Warehouse.spbb.stock_split')],
        'STOK_KURANG' => ['jfn-chip-red', lang('Warehouse.spbb.stock_short')],
        default       => ['jfn-chip-green', lang('Warehouse.spbb.stock_active')],
    };
};

$tabs = [
    'queue'    => lang('Warehouse.spbb.tab_queue', ['count' => $pendingTotal]),
    'awal'     => lang('Warehouse.spbb.tab_awal'),
    'lanjutan' => lang('Warehouse.spbb.tab_lanjutan'),
    'history'  => lang('Warehouse.spbb.tab_history'),
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-spbb.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.spbb.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.spbb.index_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/spbb?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= esc(lang('Common.actions.refresh')) ?></span>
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

<!-- 2. Row 1 - KPI Cards -->
<section aria-label="<?= esc(lang('Warehouse.spbb.kpi_aria'), 'attr') ?>" data-jfn-realtime-section="kpi">
  <div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-4">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.spbb.kpi_awal')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.spbb.kpi_queue_unit', ['count' => (int) ($kpiData['pending_awal'] ?? 0)])) ?></div>
        <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.spbb.kpi_awal_sub')) ?></div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-4">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.spbb.kpi_lanjutan')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.spbb.kpi_queue_unit', ['count' => (int) ($kpiData['pending_lanjutan'] ?? 0)])) ?></div>
        <div class="jfn-kpi-caption"><?= esc(lang('Warehouse.spbb.kpi_lanjutan_sub')) ?></div>
      </div>
    </div>


    <div class="col-12 col-sm-6 col-xl-4">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title"><?= esc(lang('Warehouse.spbb.kpi_done_month')) ?></div>
        <div class="jfn-kpi-value"><?= esc(lang('Warehouse.spbb.kpi_doc_unit', ['count' => (int) ($kpiData['posted_month_docs'] ?? 0)])) ?></div>
        <div class="jfn-kpi-caption">
          <?= esc(lang('Warehouse.spbb.kpi_done_sub', ['count' => (int) ($kpiData['posted_month_pros'] ?? 0), 'period' => (string) ($kpiData['period_label'] ?? '-')])) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Main Card: Segmented Tabs + Filters + PRO Group Accordions -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.spbb.index_title'), 'attr') ?>" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-spbb-list" data-live-domain="D2">
  <!-- Segmented Tabs -->
  <div class="jfn-spbb-tabs" role="tablist" aria-label="<?= esc(lang('Warehouse.spbb.kpi_aria'), 'attr') ?>" data-jfn-realtime-section="tabs">
    <?php foreach ($tabs as $tabKey => $tabLabel): ?>
      <a href="<?= site_url('warehouse/spbb?tab=' . urlencode($tabKey)) ?>"
         role="tab"
         aria-selected="<?= $activeTab === $tabKey ? 'true' : 'false' ?>"
         class="jfn-spbb-tab <?= $activeTab === $tabKey ? 'is-active' : '' ?>">
        <?= esc($tabLabel) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/spbb') ?>" id="spbbFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $isHistory ? 'col-lg-3' : 'col-lg-5' ?>">
        <label for="spbbSearchQ" class="form-label jfn-label"><?= esc(lang('Common.labels.search')) ?></label>
        <input type="text"
               id="spbbSearchQ"
               name="q"
               maxlength="100"
               class="form-control"
               placeholder="<?= esc($isHistory ? lang('Warehouse.spbb.filter_search_ph_hist') : lang('Warehouse.spbb.filter_search_ph_queue'), 'attr') ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <?php if ($isHistory): ?>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbFilterType" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_type')) ?></label>
          <select id="spbbFilterType" name="spbb_type" class="form-select">
            <option value=""><?= esc(lang('Warehouse.spbb.filter_type_all')) ?></option>
            <option value="AWAL" <?= ($filters['spbb_type'] ?? '') === 'AWAL' ? 'selected' : '' ?>>AWAL</option>
            <option value="LANJUTAN" <?= ($filters['spbb_type'] ?? '') === 'LANJUTAN' ? 'selected' : '' ?>>LANJUTAN</option>
          </select>
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbFilterPro" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_pro')) ?></label>
          <select id="spbbFilterPro" name="pro_id" class="form-select">
            <option value=""><?= esc(lang('Warehouse.spbb.filter_pro_all')) ?></option>
            <?php foreach ($proOptions as $opt): ?>
              <option value="<?= (int) $opt['pro_id'] ?>" <?= (string) $opt['pro_id'] === ($filters['pro_id'] ?? '') ? 'selected' : '' ?>>
                <?= esc($opt['pro_number']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbStartDate" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_start')) ?></label>
          <input type="date" id="spbbStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbEndDate" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_end')) ?></label>
          <input type="date" id="spbbEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>

        <div class="col-12 col-lg-1">
          <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Common.actions.filter')) ?></button>
        </div>
      <?php else: ?>
        <?php if ($activeTab === 'queue'): ?>
          <div class="col-6 col-md-4 col-lg-3">
            <label for="spbbFilterTypeQueue" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_type')) ?></label>
            <select id="spbbFilterTypeQueue" name="spbb_type" class="form-select">
              <option value=""><?= esc(lang('Warehouse.spbb.filter_type_all')) ?></option>
              <option value="AWAL" <?= ($filters['spbb_type'] ?? '') === 'AWAL' ? 'selected' : '' ?>>AWAL</option>
              <option value="LANJUTAN" <?= ($filters['spbb_type'] ?? '') === 'LANJUTAN' ? 'selected' : '' ?>>LANJUTAN</option>
            </select>
          </div>
        <?php endif; ?>

        <div class="col-6 col-md-4 col-lg-3">
          <label for="spbbFilterLevel" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.filter_level')) ?></label>
          <select id="spbbFilterLevel" name="wo_type" class="form-select">
            <option value=""><?= esc(lang('Warehouse.spbb.filter_level_all')) ?></option>
            <option value="L1" <?= ($filters['wo_type'] ?? '') === 'L1' ? 'selected' : '' ?>><?= esc(lang('Warehouse.spbb.level_l1')) ?></option>
            <option value="L2" <?= ($filters['wo_type'] ?? '') === 'L2' ? 'selected' : '' ?>><?= esc(lang('Warehouse.spbb.level_l2')) ?></option>
            <option value="L3" <?= ($filters['wo_type'] ?? '') === 'L3' ? 'selected' : '' ?>><?= esc(lang('Warehouse.spbb.level_l3')) ?></option>
          </select>
        </div>

        <div class="col-12 col-md-4 col-lg-1">
          <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Common.actions.filter')) ?></button>
        </div>
      <?php endif; ?>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- PRO Group Accordions -->
  <?php if ($proGroups === []): ?>
    <div class="jfn-empty-state">
      <p class="fw-semibold mb-1">
        <?= esc($isHistory ? lang('Warehouse.spbb.empty_hist_title') : lang('Warehouse.spbb.empty_queue_title')) ?>
      </p>
      <p class="jfn-caption mb-0">
        <?= esc($isHistory ? lang('Warehouse.spbb.empty_hist_desc') : lang('Warehouse.spbb.empty_queue_desc')) ?>
      </p>
    </div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($proGroups as $gIdx => $group): ?>
        <?php
        [$proChipClass, $proChipLabel] = $proTypeChip((string) ($group['pro_type'] ?? 'TUNGGAL'));
        $isCollapsed = $isHistory && $gIdx > 0;
        $firstRowId  = (int) ($group['rows'][0]['spbb_id'] ?? 0);
        ?>
        <div class="jfn-pro-group <?= $isCollapsed ? 'is-collapsed' : '' ?>">
          <div class="jfn-pro-group-header">
            <button type="button"
                    class="jfn-pro-group-toggle js-pro-accordion-toggle"
                    aria-expanded="<?= $isCollapsed ? 'false' : 'true' ?>">
              <svg class="jfn-pro-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
              </svg>
              <span class="jfn-mono fw-semibold"><?= esc($group['pro_number']) ?></span>
              <span class="jfn-chip <?= esc($proChipClass) ?>"><?= esc($proChipLabel) ?></span>
              <span class="ux-fs-15px">
                <span class="jfn-mono jfn-caption"><?= esc($group['fg_code']) ?></span>
                &bull; <?= esc($group['fg_name']) ?>
                <?= esc(lang('Warehouse.spbb.target_qty', ['qty' => number_format((float) $group['pro_qty_target'], 0, ',', '.')])) ?>
              </span>
            </button>

            <div class="d-flex align-items-center gap-2 flex-wrap">
              <?php if ($isHistory): ?>
                <?php
                [$minD] = $fmtDateTime($group['min_posted_at'] ?? null);
                [$maxD] = $fmtDateTime($group['max_posted_at'] ?? null);
                $periodStr = $minD === $maxD ? $minD : ($minD . ' – ' . $maxD);
                ?>
                <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.spbb.badge_spbb_posted', ['count' => (int) ($group['spbb_count'] ?? count($group['rows']))])) ?></span>
                <span class="jfn-caption jfn-nowrap"><?= esc($periodStr) ?></span>
                <?php if ($firstRowId > 0): ?>
                  <a href="<?= site_url("warehouse/spbb/{$firstRowId}?mode=pro&origin=pro") ?>" class="btn-jfn-secondary btn-jfn-sm">
                    <?= esc(lang('Warehouse.spbb.btn_recap_pro')) ?>
                  </a>
                <?php endif; ?>
                <?php if (! empty($canProcess)): ?>
                  <a href="<?= site_url('warehouse/spbb/pro/' . (int) $group['pro_id'] . '/export/pdf') ?>" class="btn-jfn-danger-outline btn-jfn-sm">
                    <?= esc(lang('Common.actions.export_pdf')) ?>
                  </a>
                <?php endif; ?>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.spbb.badge_queue_waiting', ['count' => count($group['rows'])])) ?></span>
              <?php endif; ?>
            </div>
          </div>

          <div class="jfn-pro-group-body">
            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <?php if ($isHistory): ?>
                      <th><?= esc(lang('Warehouse.spbb.col_spbb_no')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_type')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_parent_spbb')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_wo_level')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_item')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_wh_flow')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_batch_fefo')) ?></th>
                      <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_qty_out')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_posting_date')) ?></th>
                      <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                    <?php else: ?>
                      <th><?= esc(lang('Warehouse.spbb.col_doc_ref')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_type')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_parent_spbb')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_level')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_wh_flow')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_item')) ?></th>
                      <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_qty')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
                      <th><?= esc(lang('Warehouse.spbb.col_stock_status')) ?></th>
                      <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['rows'] as $row): ?>
                    <?php
                    [$tClass, $tLabel] = $typeChip((string) $row['spbb_type']);
                    $primaryIt  = $row['primary_item'];
                    $extraCount = (int) ($row['extra_item_count'] ?? 0);
                    ?>
                    <tr>
                      <?php if ($isHistory): ?>
                        <td class="jfn-nowrap">
                          <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '?mode=single') ?>" class="jfn-doc-pill jfn-doc-spbb">
                            <?= esc($row['spbb_number']) ?>
                          </a>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip <?= esc($tClass) ?>"><?= esc($tLabel) ?></span></td>
                        <td class="jfn-nowrap">
                          <?php if (! empty($row['parent_spbb_number'])): ?>
                            <span class="jfn-doc-pill jfn-doc-ret"><?= esc($row['parent_spbb_number']) ?></span>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="fw-semibold jfn-mono">WO-<?= esc($row['wo_type']) ?></div>
                          <div class="jfn-caption"><?= esc($row['level_name']) ?></div>
                        </td>
                        <td>
                          <?php if ($primaryIt !== null): ?>
                            <div class="jfn-mono jfn-caption"><?= esc($primaryIt['item_code']) ?></div>
                            <div class="fw-medium">
                              <?= esc($primaryIt['item_name']) ?>
                              <?php if ($extraCount > 0): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1"><?= esc(lang('Warehouse.spbb.more_items', ['count' => $extraCount])) ?></span>
                              <?php endif; ?>
                            </div>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="jfn-flow-stack">
                            <div class="jfn-flow-pills">
                              <span class="jfn-flow-badge">WH-RM</span>
                              <span class="jfn-flow-arrow">&rarr;</span>
                              <span class="jfn-flow-badge jfn-flow-badge--prod">
                                WH-PROD
                              </span>
                            </div>
                            <span class="jfn-caption"><?= esc(lang('Warehouse.spbb.flow_to_prod')) ?></span>
                          </div>
                        </td>
                        <td class="jfn-nowrap jfn-mono">
                          <?php if (! empty($row['batch_summary'])): ?>
                            <?= esc(implode(', ', $row['batch_summary'])) ?>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['total_qty_issued'])) ?></td>
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                        <?php [$pDate, $pTime] = $fmtDateTime($row['posted_at']); ?>
                        <td class="jfn-nowrap">
                          <div><?= esc($pDate) ?></div>
                          <?php if ($pTime !== ''): ?>
                            <div class="jfn-caption"><?= esc($pTime) ?></div>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-nowrap text-end">
                          <div class="d-inline-flex align-items-center gap-1">
                            <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '?mode=single') ?>" class="btn-jfn-secondary btn-jfn-sm">
                              <?= esc(lang('Warehouse.spbb.btn_detail_preview')) ?>
                            </a>
                            <?php if (! empty($canProcess)): ?>
                              <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '/export/pdf?mode=single') ?>" class="btn-jfn-danger-outline btn-jfn-sm" title="<?= esc(lang('Warehouse.spbb.export_pdf_single_title'), 'attr') ?>">
                                <?= esc(lang('Common.actions.export_pdf')) ?>
                              </a>
                            <?php endif; ?>
                          </div>
                        </td>
                      <?php else: ?>
                        <td class="jfn-nowrap">
                          <span class="jfn-mono fw-semibold"><?= esc($row['doc_ref']) ?></span>
                          <?php if ($row['spbb_type'] !== 'LANJUTAN'): ?>
                            <div class="jfn-caption jfn-mono"><?= esc($row['spbb_number']) ?></div>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip <?= esc($tClass) ?>"><?= esc($tLabel) ?></span></td>
                        <td class="jfn-nowrap">
                          <?php if (! empty($row['parent_spbb_number'])): ?>
                            <span class="jfn-doc-pill jfn-doc-ret"><?= esc($row['parent_spbb_number']) ?></span>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="fw-medium"><?= esc($row['wo_type'] . ' ' . $row['level_name']) ?></span>
                        </td>
                        <td>
                          <div class="jfn-flow-stack">
                            <div class="jfn-flow-pills">
                              <span class="jfn-flow-badge">WH-RM</span>
                              <span class="jfn-flow-arrow">&rarr;</span>
                              <span class="jfn-flow-badge jfn-flow-badge--prod">
                                WH-PROD
                              </span>
                            </div>
                            <span class="jfn-caption"><?= esc(lang('Warehouse.spbb.flow_to_prod')) ?></span>
                          </div>
                        </td>
                        <td>
                          <?php if ($primaryIt !== null): ?>
                            <div class="jfn-mono jfn-caption"><?= esc($primaryIt['item_code']) ?></div>
                            <div class="fw-medium">
                              <?= esc($primaryIt['item_name']) ?>
                              <?php if ($extraCount > 0): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1"><?= esc(lang('Warehouse.spbb.more_items', ['count' => $extraCount])) ?></span>
                              <?php endif; ?>
                            </div>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['total_qty'])) ?></td>
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                        <td class="jfn-nowrap">
                          <?php [$sClass, $sLabel] = $stockChip((string) $row['stock_status']); ?>
                          <span class="jfn-chip <?= esc($sClass) ?>"><?= esc($sLabel) ?></span>
                        </td>
                        <td class="jfn-nowrap text-end">
                          <?php if (! empty($canProcess)): ?>
                            <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '/process') ?>" class="btn-jfn-primary btn-jfn-sm">
                              <?= esc(lang('Warehouse.spbb.btn_process_arrow')) ?>
                            </a>
                          <?php else: ?>
                            <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.spbb.waiting_warehouse')) ?></span>
                          <?php endif; ?>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Summary / Pagination Footer -->
    <?php if ($isHistory): ?>
      <?php
      $currPage   = (int) ($pagination['page'] ?? 1);
      $totalPages = (int) ($pagination['total_pages'] ?? 1);
      $fromRow    = (int) ($pagination['from'] ?? 0);
      $toRow      = (int) ($pagination['to'] ?? 0);
      $baseParams = array_filter([
          'tab'        => 'history',
          'q'          => $filters['q'] ?? '',
          'spbb_type'  => $filters['spbb_type'] ?? '',
          'pro_id'     => $filters['pro_id'] ?? '',
          'start_date' => $filters['start_date'] ?? '',
          'end_date'   => $filters['end_date'] ?? '',
      ], static fn ($v): bool => $v !== '');
      ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
        <span class="jfn-caption">
          <?= esc(lang('Warehouse.spbb.summary_hist_footer', ['from' => $fromRow, 'to' => $toRow, 'pros' => $totalPros, 'rows' => $totalRows])) ?>
        </span>
        <?php if ($totalPages > 1): ?>
          <div class="d-flex align-items-center gap-1 flex-wrap">
            <?php if ($currPage > 1): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $currPage - 1]))) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.pagination.previous')) ?></a>
            <?php else: ?>
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Common.pagination.previous')) ?></button>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $p]))) ?>"
                 class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>

            <?php if ($currPage < $totalPages): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $currPage + 1]))) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.pagination.next')) ?></a>
            <?php else: ?>
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled><?= esc(lang('Common.pagination.next')) ?></button>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="mt-3 jfn-caption">
        <?= esc(lang('Warehouse.spbb.summary_queue_footer', ['rows' => $totalRows, 'pros' => $totalPros])) ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
<script type="application/json" id="spbbIndexI18n"><?= json_encode(['dateRangeError' => lang('Warehouse.spbb.filter_date_err')], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-spbb.js') ?>"></script>
<?= $this->endSection() ?>
