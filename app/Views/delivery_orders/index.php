<?php
$activeTab       = $activeTab ?? 'list';
$canManageDo       = (bool) ($canManageDo ?? true);
$canConfirmPayment = (bool) ($canConfirmPayment ?? false);
$kpis              = $kpis ?? [];
$doList            = $doList ?? [];
$openSalesOrders   = $openSalesOrders ?? [];
$approvedReturns   = $approvedReturns ?? [];

$bootData = [
    'activeTab'         => $activeTab,
    'canManageDo'       => $canManageDo,
    'canConfirmPayment' => $canConfirmPayment,
    'kpis'              => $kpis,
    'doList'            => $doList,
    'openSalesOrders'   => $openSalesOrders,
    'approvedReturns'   => $approvedReturns,
    'urls'              => [
        'store'              => site_url('delivery-orders'),
        'cancelBase'         => site_url('delivery-orders/__ID__/cancel'),
        'confirmBase'        => site_url('delivery-orders/__ID__/confirm-received'),
        'confirmPaymentBase' => site_url('delivery-orders/__ID__/confirm-payment'),
        'printBase'          => site_url('delivery-orders/__ID__/print'),
        'exportExcel'        => site_url('delivery-orders/export/xlsx'),
        'exportCsv'          => site_url('delivery-orders/export/xlsx'),
        'exportPdf'          => site_url('delivery-orders/export/pdf'),
    ],
];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.do.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('QualityLogistics.do.index_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a id="btnDoExportExcel" href="<?= site_url('delivery-orders/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
    </a>
    <a id="btnDoExportPdf" href="<?= site_url('delivery-orders/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <?= esc(lang('Common.actions.export_pdf')) ?>
    </a>
  </div>
</div>

<!-- 4 KPI Cards (selaras warehouse) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.do.kpi_total_active')) ?></div>
      <div class="jfn-kpi-value" id="kpiDoTotalAll"><?= number_format((int) ($kpis['total_all'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.do.kpi_total_active_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.do.kpi_ready')) ?></div>
      <div class="jfn-kpi-value" id="kpiDoReadyCount"><?= number_format((int) ($kpis['ready_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.do.kpi_ready_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.do.kpi_transit')) ?></div>
      <div class="jfn-kpi-value" id="kpiDoTransitCount"><?= number_format((int) ($kpis['transit_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.do.kpi_transit_sub')) ?></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title"><?= esc(lang('QualityLogistics.do.kpi_received')) ?></div>
      <div class="jfn-kpi-value" id="kpiDoReceivedCount"><?= number_format((int) ($kpis['received_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption"><?= esc(lang('QualityLogistics.do.kpi_received_sub')) ?></div>
    </div>
  </div>
</div>

<!-- Workspace Card (2 Tab: Antrean & Riwayat, selaras warehouse/do_dispatch/index.php) -->
<div class="jfn-card">
  <div class="jfn-do-tabs" role="tablist" aria-label="<?= esc(lang('QualityLogistics.do.tablist_aria'), 'attr') ?>">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button"
              class="jfn-do-tab <?= in_array($activeTab, ['list', 'create', 'confirm'], true) ? 'is-active' : '' ?>"
              data-do-tab="list"
              role="tab"
              aria-selected="<?= in_array($activeTab, ['list', 'create', 'confirm'], true) ? 'true' : 'false' ?>">
        <span><?= esc(lang('QualityLogistics.do.tab_queue')) ?></span>
        <span id="tabOpenSoBadge" class="jfn-do-tab-count" <?= empty($openSalesOrders) ? 'hidden' : '' ?>><?= count($openSalesOrders) ?></span>
      </button>
      <button type="button"
              class="jfn-do-tab <?= $activeTab === 'history' ? 'is-active' : '' ?>"
              data-do-tab="history"
              role="tab"
              aria-selected="<?= $activeTab === 'history' ? 'true' : 'false' ?>">
        <span><?= esc(lang('QualityLogistics.do.tab_history')) ?></span>
        <span id="tabHistoryDoBadge" class="jfn-do-tab-count" <?= empty($doList) ? 'hidden' : '' ?>><?= count($doList) ?></span>
      </button>
    </div>
  </div>

  <!-- TAB 1: ANTREAN DO -->
  <section data-do-panel="list" <?= $activeTab === 'list' ? '' : 'hidden class="d-none"' ?>>
    <!-- Antrean Sales Order Siap Dibuatkan DO -->
    <div class="mb-4" id="doOpenSoSection">
      <div class="d-flex flex-column gap-2 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.do.badge_so_ready')) ?></span>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('QualityLogistics.do.open_so_title')) ?></h2>
          </div>
          <div class="text-muted small" id="soTableCount"><?= esc(lang('QualityLogistics.do.so_count_init', ['count' => count($openSalesOrders)])) ?></div>
        </div>

        <div class="do-filter-bar">
          <div class="do-filter-item--search">
            <input id="soFilterSearch" type="search" maxlength="100" class="form-control form-control-sm" placeholder="<?= esc(lang('QualityLogistics.do.so_search_placeholder'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.do.so_search_aria'), 'attr') ?>">
          </div>
          <div class="do-filter-item--select">
            <select id="soFilterType" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.do.so_filter_type_aria'), 'attr') ?>">
              <option value="ALL"><?= esc(lang('QualityLogistics.do.filter_all_types')) ?></option>
              <option value="REGULER">REGULER</option>
              <option value="REJECT">REJECT</option>
              <option value="PENGGANTI">PENGGANTI</option>
            </select>
          </div>
          <div class="do-filter-item--select">
            <select id="soFilterStock" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.do.so_filter_stock_aria'), 'attr') ?>">
              <option value="ALL"><?= esc(lang('QualityLogistics.do.filter_all_stock')) ?></option>
              <option value="AVAILABLE"><?= esc(lang('QualityLogistics.do.filter_stock_avail')) ?></option>
              <option value="EMPTY"><?= esc(lang('QualityLogistics.do.filter_stock_empty')) ?></option>
            </select>
          </div>
          <div>
            <button type="button" id="btnResetSoFilter" class="btn-jfn-secondary btn-sm"><?= esc(lang('QualityLogistics.do.btn_reset')) ?></button>
          </div>
        </div>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('QualityLogistics.do.col_so_number')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_type')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_customer')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_product')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_qty_so')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_stock_avail')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_action')) ?></th>
            </tr>
          </thead>
          <tbody id="doOpenSoTableBody"></tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- TAB 2: RIWAYAT SURAT JALAN (Daftar & Status DO) -->
  <section data-do-panel="history" <?= $activeTab === 'history' ? '' : 'hidden class="d-none"' ?>>
    <div class="d-flex flex-column gap-2 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.do.history_title')) ?></h2>
        <div class="text-muted small" id="doTableCount"><?= esc(lang('QualityLogistics.do.do_count_init', ['count' => count($doList)])) ?></div>
      </div>

      <div class="do-filter-bar">
        <div class="do-filter-item--search">
          <input id="doFilterSearch" type="search" maxlength="100" class="form-control form-control-sm" placeholder="<?= esc(lang('QualityLogistics.do.do_search_placeholder'), 'attr') ?>" aria-label="<?= esc(lang('QualityLogistics.do.do_search_aria'), 'attr') ?>">
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterType" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.do.do_filter_type_aria'), 'attr') ?>">
            <option value="ALL"><?= esc(lang('QualityLogistics.do.filter_all_types')) ?></option>
            <option value="REGULER">REGULER</option>
            <option value="REJECT">REJECT</option>
            <option value="PENGGANTI">PENGGANTI</option>
          </select>
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterStatus" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.do.do_filter_status_aria'), 'attr') ?>">
            <option value="ALL"><?= esc(lang('QualityLogistics.do.filter_all_status')) ?></option>
            <option value="Siap Kirim"><?= esc(lang('QualityLogistics.do.status_ready')) ?></option>
            <option value="Kirim"><?= esc(lang('QualityLogistics.do.status_shipping')) ?></option>
            <option value="Diterima"><?= esc(lang('QualityLogistics.do.status_received')) ?></option>
          </select>
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterBillable" class="form-select form-select-sm" aria-label="<?= esc(lang('QualityLogistics.do.do_filter_bill_aria'), 'attr') ?>">
            <option value="ALL"><?= esc(lang('QualityLogistics.do.filter_all_bill')) ?></option>
            <option value="TRUE"><?= esc(lang('QualityLogistics.do.bill_yes')) ?></option>
            <option value="FALSE"><?= esc(lang('QualityLogistics.do.bill_no')) ?></option>
          </select>
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('QualityLogistics.do.col_do_number')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_type')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_ref_so_ret')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_customer')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_dispatched')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_received')) ?></th>
            <th><?= esc(lang('QualityLogistics.do.col_status_short')) ?></th>
            <th class="text-end"><?= esc(lang('QualityLogistics.do.col_action')) ?></th>
          </tr>
        </thead>
        <tbody id="doTableBody"></tbody>
      </table>
    </div>
    <div id="doTablePagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </section>

  <!-- PANEL 2: BUAT DO BARU (selaras pola warehouse form bernomor) -->
  <section data-do-panel="create" <?= $activeTab === 'create' ? '' : 'hidden class="d-none"' ?>>
    <div class="jfn-card-header mb-3 pb-2 border-bottom">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc(lang('QualityLogistics.do.create_section_1')) ?></span>
      </h2>
      <button type="button" id="btnBackToDoList" class="btn-jfn-secondary btn-sm">&larr; <?= esc(lang('QualityLogistics.do.back_to_list')) ?></button>
    </div>

    <div id="doSelectedSoCard" class="row g-3 pb-3 mb-3 border-bottom" hidden>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label"><?= esc(lang('QualityLogistics.do.label_so')) ?></div>
        <div class="jfn-kv-value jfn-mono fw-semibold" id="doSelectedSoNumber">-</div>
      </div>
      <div class="col-12 col-md-5">
        <div class="jfn-kv-label"><?= esc(lang('QualityLogistics.do.col_customer')) ?></div>
        <div class="jfn-kv-value fw-semibold" id="doSelectedSoCustomer">-</div>
      </div>
      <div class="col-12 col-md-3">
        <div class="jfn-kv-label"><?= esc(lang('QualityLogistics.do.label_so_type')) ?></div>
        <div class="jfn-kv-value"><span id="doSelectedSoTypeChip" class="jfn-chip jfn-chip-blue">-</span></div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-12 col-md-6">
        <label for="doInputTypeDisplay" class="form-label jfn-label"><?= esc(lang('QualityLogistics.do.label_do_type')) ?></label>
        <input type="hidden" id="doInputType" value="REGULER">
        <input type="text" id="doInputTypeDisplay" class="form-control bg-light fw-medium" readonly value="<?= esc(lang('QualityLogistics.do.type_display_reguler'), 'attr') ?>">
      </div>
      <div class="col-12 col-md-6">
        <label for="doInputCustomerContact" class="form-label jfn-label"><?= esc(lang('QualityLogistics.do.label_pic_contact')) ?></label>
        <input type="text" id="doInputCustomerContact" class="form-control bg-light fw-medium" readonly value="-">
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-12 col-md-7">
        <label for="doInputAddress" class="form-label jfn-label"><?= esc(lang('QualityLogistics.do.label_ship_address')) ?></label>
        <input id="doInputAddress" type="text" class="form-control bg-light" readonly placeholder="<?= esc(lang('QualityLogistics.do.ship_address_placeholder'), 'attr') ?>">
      </div>
      <div class="col-12 col-md-5">
        <label for="doInputNotes" class="form-label jfn-label"><?= esc(lang('QualityLogistics.do.label_delivery_notes')) ?></label>
        <input id="doInputNotes" type="text" maxlength="1000" class="form-control" placeholder="<?= esc(lang('QualityLogistics.do.delivery_notes_placeholder'), 'attr') ?>">
      </div>
    </div>

    <div class="jfn-card-header mb-2">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">2</span>
        <span><?= esc(lang('QualityLogistics.do.create_section_2')) ?></span>
      </h2>
    </div>

      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr>
              <th class="text-center"><?= esc(lang('QualityLogistics.do.col_select')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_item_code_name')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_qty_ordered')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_qty_remaining')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_stock_avail')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_qty_deliver')) ?> <span class="text-danger">*</span></th>
              <th><?= esc(lang('QualityLogistics.do.col_unit')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_validation')) ?></th>
            </tr>
          </thead>
          <tbody id="doCreateItemsBody"></tbody>
        </table>
      </div>

    <div class="jfn-card-footer">
      <button type="button" id="btnResetDoCreate" class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.do.btn_reset')) ?></button>
      <button type="button" id="btnSubmitDoCreate" class="btn-jfn-primary" disabled><?= esc(lang('QualityLogistics.do.btn_save_do')) ?></button>
    </div>
  </section>

  <!-- TAB 3: KONFIRMASI DITERIMA (Antrean Status Kirim -> Detail Konfirmasi) -->
  <section data-do-panel="confirm" <?= $activeTab === 'confirm' ? '' : 'hidden class="d-none"' ?>>
    <!-- List Antrean Konfirmasi Diterima -->
    <div id="doConfirmListSection">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h2 class="jfn-h3 mb-1"><?= esc(lang('QualityLogistics.do.confirm_queue_title')) ?></h2>
        </div>
      </div>

      <div id="doConfirmEmptyState" class="text-center py-5" hidden>
        <div class="fw-semibold text-dark mb-1"><?= esc(lang('QualityLogistics.do.confirm_empty_title')) ?></div>
        <div class="text-muted small"><?= esc(lang('QualityLogistics.do.confirm_empty_desc')) ?></div>
      </div>

      <div id="doConfirmTableWrap" class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('QualityLogistics.do.col_do_number')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_type')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_ref_so')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_customer_addr')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_dispatched_at')) ?></th>
              <th><?= esc(lang('QualityLogistics.do.col_status_short')) ?></th>
              <th class="text-end"><?= esc(lang('QualityLogistics.do.col_action')) ?></th>
            </tr>
          </thead>
          <tbody id="doConfirmTableBody"></tbody>
        </table>
      </div>
    </div>

    <!-- Detail Konfirmasi Diterima (muncul saat klik antrean) -->
    <div id="doConfirmDetailSection" hidden>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.do.confirm_detail_badge')) ?></span>
          <h2 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.do.confirm_detail_title')) ?> <span id="doConfirmTargetBadge" class="font-monospace">DO-</span></h2>
        </div>
        <div class="d-flex align-items-center gap-2">
          <a id="btnPrintDoConfirm" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary btn-sm"><?= esc(lang('QualityLogistics.do.btn_print_do')) ?></a>
          <button type="button" id="btnBackToConfirmList" class="btn-jfn-ghost btn-sm">&larr; <?= esc(lang('QualityLogistics.do.back_to_list')) ?></button>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-8">
          <div class="p-3 rounded border bg-light h-100">
            <div class="text-muted small fw-semibold mb-2"><?= esc(lang('QualityLogistics.do.confirm_main_data')) ?></div>
            <div class="fw-semibold text-dark" id="doConfirmTargetCustomer">-</div>
            <div class="small text-muted" id="doConfirmTargetAddress">-</div>
          </div>
        </div>
      </div>

      <div class="mb-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="jfn-tag-neutral"><?= esc(lang('QualityLogistics.do.badge_detail')) ?></span>
          <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.do.confirm_items_title')) ?></h3>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th class="text-center"><?= esc(lang('QualityLogistics.do.col_no')) ?></th>
                <th><?= esc(lang('QualityLogistics.do.col_item_code_name')) ?></th>
                <th class="text-end"><?= esc(lang('QualityLogistics.do.col_qty_ship')) ?></th>
                <th><?= esc(lang('QualityLogistics.do.col_unit')) ?></th>
              </tr>
            </thead>
            <tbody id="doConfirmItemsBody"></tbody>
          </table>
        </div>
      </div>

      <div class="mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold"><?= esc(lang('QualityLogistics.do.handover_badge')) ?></span>
            <h3 class="h6 fw-semibold mb-0"><?= esc(lang('QualityLogistics.do.handover_title')) ?></h3>
          </div>
          <span class="text-muted small"><?= esc(lang('QualityLogistics.do.handover_hint')) ?></span>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3">
            <label for="doConfirmDispatcher" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.label_dispatcher')) ?></label>
            <input id="doConfirmDispatcher" type="text" class="form-control" readonly>
          </div>
          <div class="col-md-3">
            <label for="doConfirmDispatchedAt" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.col_dispatched_at')) ?></label>
            <input id="doConfirmDispatchedAt" type="text" class="form-control font-monospace" readonly>
          </div>
          <div class="col-md-3">
            <label for="doConfirmReceiverName" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.label_receiver_name')) ?> <span class="text-danger">*</span></label>
            <input id="doConfirmReceiverName" type="text" maxlength="120" class="form-control" placeholder="<?= esc(lang('QualityLogistics.do.receiver_name_placeholder'), 'attr') ?>">
          </div>
          <div class="col-md-3">
            <label for="doConfirmReceivedAt" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.label_received_at')) ?> <span class="text-danger">*</span></label>
            <input id="doConfirmReceivedAt" type="datetime-local" class="form-control font-monospace">
          </div>
        </div>

        <div class="mb-3">
          <label for="doConfirmNotes" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.label_receiver_notes')) ?></label>
          <input id="doConfirmNotes" type="text" maxlength="500" class="form-control" placeholder="<?= esc(lang('QualityLogistics.do.receiver_notes_placeholder'), 'attr') ?>">
        </div>
      </div>

      <div class="d-flex justify-content-end gap-2 pt-3 border-top">
        <button type="button" id="btnSubmitDoConfirm" class="btn-jfn-primary"><?= esc(lang('QualityLogistics.do.btn_confirm_received')) ?></button>
      </div>
    </div>
  </section>
</div>

<!-- Modal Konfirmasi Pembayaran DO (Sales - d1.payment.confirm) -->
<div class="modal fade jfn-modal" id="doPaymentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold" id="doPaymentModalTitle"><?= esc(lang('QualityLogistics.do.pay_modal_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.do.btn_close'), 'attr') ?>"></button>
      </div>
      <form id="doPaymentForm">
        <div class="modal-body d-flex flex-column gap-3">
          <div class="jfn-alert-info py-2 mb-0 small">
            <?= esc(lang('QualityLogistics.do.pay_modal_info')) ?>
          </div>
          <input type="hidden" id="doPaymentTargetId" value="">
          <div>
            <div class="text-muted small"><?= esc(lang('QualityLogistics.do.pay_target_label')) ?></div>
            <div class="fw-semibold" id="doPaymentTargetLabel">-</div>
          </div>
          <div>
            <label for="doPaymentReference" class="form-label fw-semibold small"><?= esc(lang('QualityLogistics.do.pay_ref_label')) ?> <span class="text-danger">*</span></label>
            <input type="text" id="doPaymentReference" class="form-control font-monospace" maxlength="50" required placeholder="<?= esc(lang('QualityLogistics.do.pay_ref_placeholder'), 'attr') ?>">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.do.btn_cancel')) ?></button>
          <button type="submit" id="btnSubmitDoPayment" class="btn-jfn-primary"><?= esc(lang('QualityLogistics.do.btn_mark_paid')) ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Detail DO -->
<div class="modal fade jfn-modal" id="doDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold" id="doDetailModalTitle"><?= esc(lang('QualityLogistics.do.modal_detail_title')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('QualityLogistics.do.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body" id="doDetailModalBody"></div>
      <div class="modal-footer">
        <button type="button" id="doDetailCancelBtn" class="btn-jfn-danger-outline me-auto" hidden><?= esc(lang('QualityLogistics.do.btn_cancel_do')) ?></button>
        <a id="doDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary"><?= esc(lang('QualityLogistics.do.btn_print_do')) ?></a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('QualityLogistics.do.btn_close')) ?></button>
      </div>
    </div>
  </div>
</div>

<?php
$doI18n = [
    'soCount'                => lang('QualityLogistics.do.js_so_count'),
    'soEmpty'                => lang('QualityLogistics.do.js_so_empty'),
    'btnCreateDo'            => lang('QualityLogistics.do.js_btn_create_do'),
    'stockEmptyTitle'        => lang('QualityLogistics.do.js_stock_empty_title'),
    'statusReceived'         => lang('QualityLogistics.do.status_received'),
    'statusShipping'         => lang('QualityLogistics.do.status_shipping'),
    'statusReady'            => lang('QualityLogistics.do.status_ready'),
    'doCount'                => lang('QualityLogistics.do.js_do_count'),
    'itemLabel'              => lang('QualityLogistics.do.js_item_label'),
    'doEmpty'                => lang('QualityLogistics.do.js_do_empty'),
    'billNo'                 => lang('QualityLogistics.do.bill_no'),
    'billYes'                => lang('QualityLogistics.do.bill_yes'),
    'billPaid'               => lang('QualityLogistics.do.bill_paid'),
    'billUnpaid'             => lang('QualityLogistics.do.bill_unpaid'),
    'billOverdue'            => lang('QualityLogistics.do.bill_overdue'),
    'duePrefix'              => lang('QualityLogistics.do.due_prefix'),
    'btnConfirm'             => lang('QualityLogistics.do.js_btn_confirm'),
    'btnConfirmPaid'         => lang('QualityLogistics.do.js_btn_confirm_paid'),
    'btnDetail'              => lang('QualityLogistics.do.js_btn_detail'),
    'returnPrefix'           => lang('QualityLogistics.do.js_return_prefix'),
    'notDispatched'          => lang('QualityLogistics.do.js_not_dispatched'),
    'notReceived'            => lang('QualityLogistics.do.js_not_received'),
    'selectReturnOpt'        => lang('QualityLogistics.do.js_select_return_opt'),
    'typeDisplayReguler'     => lang('QualityLogistics.do.type_display_reguler'),
    'typeDisplayReject'      => lang('QualityLogistics.do.type_display_reject'),
    'typeDisplayPengganti'   => lang('QualityLogistics.do.type_display_pengganti'),
    'createItemsEmpty'       => lang('QualityLogistics.do.js_create_items_empty'),
    'valUnselected'          => lang('QualityLogistics.do.js_val_unselected'),
    'valGtZero'              => lang('QualityLogistics.do.js_val_gt_zero'),
    'valExceedSo'            => lang('QualityLogistics.do.js_val_exceed_so'),
    'valLowStock'            => lang('QualityLogistics.do.js_val_low_stock'),
    'valOk'                  => lang('QualityLogistics.do.js_val_ok'),
    'saving'                 => lang('QualityLogistics.do.js_saving'),
    'createdOk'              => lang('QualityLogistics.do.js_created_ok'),
    'createdFail'            => lang('QualityLogistics.do.js_created_fail'),
    'btnConfirmDetail'       => lang('QualityLogistics.do.js_btn_confirm_detail'),
    'warehouseStaffFallback' => lang('QualityLogistics.do.js_warehouse_staff_fallback'),
    'noItems'                => lang('QualityLogistics.do.js_no_items'),
    'receiverReq'            => lang('QualityLogistics.do.js_receiver_req'),
    'confirmOk'              => lang('QualityLogistics.do.js_confirm_ok'),
    'confirmFail'            => lang('QualityLogistics.do.js_confirm_fail'),
    'detailTitle'            => lang('QualityLogistics.do.js_detail_title'),
    'detailPayTitle'         => lang('QualityLogistics.do.js_detail_pay_title'),
    'detailPayStatus'        => lang('QualityLogistics.do.js_detail_pay_status'),
    'detailPayDue'           => lang('QualityLogistics.do.js_detail_pay_due'),
    'detailPayRef'           => lang('QualityLogistics.do.js_detail_pay_ref'),
    'detailPayPaidAt'        => lang('QualityLogistics.do.js_detail_pay_paid_at'),
    'detailNonBillable'      => lang('QualityLogistics.do.js_detail_non_billable'),
    'detailCustAddr'         => lang('QualityLogistics.do.js_detail_cust_addr'),
    'detailStatusType'       => lang('QualityLogistics.do.js_detail_status_type'),
    'detailSentRecv'         => lang('QualityLogistics.do.js_detail_sent_recv'),
    'detailNotes'            => lang('QualityLogistics.do.js_detail_notes'),
    'colNo'                  => lang('QualityLogistics.do.col_no'),
    'detailColItem'          => lang('QualityLogistics.do.js_detail_col_item'),
    'detailColQty'           => lang('QualityLogistics.do.js_detail_col_qty'),
    'colUnit'                => lang('QualityLogistics.do.col_unit'),
    'cancelTitle'            => lang('QualityLogistics.do.js_cancel_title'),
    'cancelMsg'              => lang('QualityLogistics.do.js_cancel_msg'),
    'cancelConfirm'          => lang('QualityLogistics.do.show_cancel_confirm'),
    'cancelBack'             => lang('QualityLogistics.do.js_cancel_back'),
    'cancelReasonDefault'    => lang('QualityLogistics.do.js_cancel_reason_default'),
    'cancelOk'               => lang('QualityLogistics.do.js_cancel_ok'),
    'cancelFail'             => lang('QualityLogistics.do.js_cancel_fail'),
    'payRefReq'              => lang('QualityLogistics.do.js_pay_ref_req'),
    'payOk'                  => lang('QualityLogistics.do.js_pay_ok'),
    'payFail'                => lang('QualityLogistics.do.js_pay_fail'),
];
?>
<script>window.DO_I18N = <?= json_encode($doI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
<script type="application/json" id="doBootData"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/logistics-delivery-order.js') ?>"></script>
<?= $this->endSection() ?>
