<?php

/**
 * Master Gudang & Lokasi (CRUD untuk Admin Master Data; Read-Only untuk Warehouse & PPIC Manager)
 * Lokasi: app/Views/d2/warehouses/index.php
 */

$canManage        = ! empty($canManage);
$isReadOnly       = ! $canManage;
$activeWarehouses = is_array($activeWarehouses ?? null) ? $activeWarehouses : [];

$selectedWarehouse = null;
foreach ($warehouses as $wh) {
  if ($wh['code'] === $selectedCode) {
    $selectedWarehouse = $wh;
    break;
  }
}
if ($selectedWarehouse === null && $warehouses !== []) {
  $selectedWarehouse = $warehouses[0];
}
$locations = $selectedWarehouse['locations'] ?? [];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <a href="<?= esc($dashboardUrl) ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span><?= esc(lang('Common.actions.back_dashboard')) ?></span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1"><?= esc(lang('Admin.warehouses.title')) ?></h1>
      <?php if ($isReadOnly): ?>
        <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Admin.warehouses.badge_readonly')) ?></span>
      <?php endif; ?>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc($canManage ? lang('Admin.warehouses.subtitle_admin') : lang('Admin.warehouses.subtitle_ref')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if (in_array($roleCode ?? '', ['admin_master', 'warehouse', 'ppic_manager'], true)): ?>
      <a href="<?= site_url('master/warehouses/export/xlsx') ?>" class="btn-jfn-secondary">
        <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Admin.warehouses.export_excel')) ?>
      </a>
    <?php endif; ?>
    <?php if (in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)): ?>
      <a href="<?= site_url('master/warehouses/export/pdf') ?>" class="btn-jfn-danger-outline">
        <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Admin.warehouses.export_pdf')) ?>
      </a>
    <?php endif; ?>
    <?php if ($canManage): ?>
      <button type="button" class="btn-jfn-secondary" id="btnAddWarehouse">
        <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.warehouses.btn_add_warehouse')) ?>
      </button>
      <button type="button" class="btn-jfn-primary" id="btnAddLocation">
        <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.warehouses.btn_add_location')) ?>
      </button>
    <?php endif; ?>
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

<!-- Warehouse Selector Cards -->
<div class="row g-3">
  <?php foreach ($warehouses as $wh): ?>
    <?php
    $isSelected  = $selectedWarehouse !== null && $wh['code'] === $selectedWarehouse['code'];
    $locCount    = count($wh['locations'] ?? []);
    $hasStock    = ! empty($wh['has_active_stock']);
    $whActive    = ! empty($wh['is_active']);
    $activeLocs  = (int) ($wh['active_location_count'] ?? 0);
    $canDeactWh  = ! $hasStock && $activeLocs === 0;
    $whDisplayName = ui_warehouse_name((string) $wh['code'], (string) $wh['name']);
    $locCountKey   = $locCount === 1 ? 'Admin.warehouses.location_count_one' : 'Admin.warehouses.location_count';
    ?>
    <div class="col-12 col-md-6 col-xl-3">
      <div class="jfn-kpi-card <?= $isSelected ? 'jfn-kpi-card--gold' : 'jfn-kpi-card--slate' ?> position-relative h-100 d-flex flex-column justify-content-between"
        style="cursor: pointer; <?= $isSelected ? 'background-color: var(--jfn-row-selected); border-color: var(--jfn-primary); border-width: 2px;' : '' ?>">
        <div>
          <div class="d-flex align-items-center justify-content-between gap-2">
            <a href="<?= site_url('master/warehouses') . '?warehouse_code=' . urlencode((string) $wh['code']) ?>"
              class="text-decoration-none stretched-link"
              aria-label="<?= esc(lang('Admin.warehouses.aria_select_warehouse', ['code' => (string) $wh['code'], 'name' => $whDisplayName]), 'attr') ?>">
              <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wh['code']) ?></span>
            </a>
            <div class="d-flex align-items-center gap-1 position-relative" style="z-index: 2;">
              <?php if ($whActive): ?>
                <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.warehouses.status_active')) ?></span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.warehouses.status_inactive')) ?></span>
              <?php endif; ?>
              <?php if ($canManage): ?>
                <button type="button"
                  class="btn-jfn-secondary btn-jfn-sm px-2 js-edit-warehouse"
                  title="<?= esc(lang('Admin.warehouses.aria_edit_warehouse', ['code' => (string) $wh['code']]), 'attr') ?>"
                  aria-label="<?= esc(lang('Admin.warehouses.aria_edit_warehouse', ['code' => (string) $wh['code']]), 'attr') ?>"
                  data-id="<?= (int) $wh['warehouse_id'] ?>"
                  data-code="<?= esc($wh['code']) ?>"
                  data-name="<?= esc($wh['name']) ?>"
                  data-active="<?= $whActive ? '1' : '0' ?>">
                  <i class="bi bi-pencil"></i>
                </button>
              <?php endif; ?>
            </div>
          </div>

          <div class="fw-bold fs-6 mt-2" style="color: var(--jfn-text-primary);"><?= esc($whDisplayName) ?></div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
          <span class="jfn-caption text-nowrap"><?= esc(lang($locCountKey, ['count' => (string) $locCount])) ?></span>
          <div class="d-flex flex-wrap align-items-center justify-content-end gap-1 ms-auto">
            <?php if ($hasStock): ?>
              <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.warehouses.status_stocked')) ?></span>
            <?php else: ?>
              <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.warehouses.status_empty')) ?></span>
            <?php endif; ?>
            <?php if ($canManage): ?>
              <?php if ($whActive): ?>
                <span class="d-inline-block position-relative" style="z-index: 2;"
                  <?= $canDeactWh ? '' : 'title="' . esc(lang('Admin.warehouses.tip_wh_cannot_deactivate'), 'attr') . '"' ?>>
                  <button type="button"
                    class="<?= $canDeactWh ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-warehouse"
                    <?= $canDeactWh ? '' : 'disabled aria-disabled="true"' ?>
                    data-id="<?= (int) $wh['warehouse_id'] ?>"
                    data-code="<?= esc($wh['code']) ?>"
                    data-next-active="0">
                    <?= esc(lang('Admin.warehouses.btn_deactivate')) ?>
                  </button>
                </span>
              <?php else: ?>
                <button type="button"
                  class="btn-jfn-secondary btn-jfn-sm position-relative js-toggle-warehouse"
                  style="z-index: 2;"
                  data-id="<?= (int) $wh['warehouse_id'] ?>"
                  data-code="<?= esc($wh['code']) ?>"
                  data-next-active="1">
                  <?= esc(lang('Admin.warehouses.btn_activate')) ?>
                </button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Location List Card -->
<section class="jfn-info-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">
        <?= esc(lang('Admin.warehouses.loc_list_title', ['code' => (string) ($selectedWarehouse['code'] ?? '-'), 'name' => ui_warehouse_name((string) ($selectedWarehouse['code'] ?? ''), (string) ($selectedWarehouse['name'] ?? '-'))])) ?>
      </h2>
      <div class="jfn-caption"><?= esc(lang('Admin.warehouses.loc_list_subtitle')) ?></div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <input type="text" id="locSearchInput" class="form-control" style="width: 240px;" placeholder="<?= esc(lang('Admin.warehouses.search_loc_ph'), 'attr') ?>">
      <select id="locStatusFilter" class="form-select" style="width: 170px;" data-jfn-native aria-label="<?= esc(lang('Admin.warehouses.filter_loc_status_aria'), 'attr') ?>">
        <option value="all" selected><?= esc(lang('Admin.warehouses.all_status')) ?></option>
        <option value="active"><?= esc(lang('Admin.warehouses.status_active')) ?></option>
        <option value="inactive"><?= esc(lang('Admin.warehouses.status_inactive')) ?></option>
      </select>
      <select id="locStockFilter" class="form-select" style="width: 195px;" data-jfn-native aria-label="<?= esc(lang('Admin.warehouses.filter_loc_stock_aria'), 'attr') ?>">
        <option value="all" selected><?= esc(lang('Admin.warehouses.all_stock_status')) ?></option>
        <option value="stocked"><?= esc(lang('Admin.warehouses.status_stocked')) ?></option>
        <option value="empty"><?= esc(lang('Admin.warehouses.status_empty')) ?></option>
      </select>
    </div>
  </div>

  <?php if ($locations === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-0 fw-semibold"><?= esc(lang('Admin.warehouses.empty_locations')) ?></p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="warehouseLocationTable">
        <thead>
          <tr>
            <th><?= esc(lang('Admin.warehouses.col_loc_code')) ?></th>
            <th><?= esc(lang('Admin.warehouses.col_loc_name')) ?></th>
            <th><?= esc(lang('Admin.warehouses.col_parent_wh')) ?></th>
            <th class="jfn-num"><?= esc(lang('Admin.warehouses.col_active_batches')) ?></th>
            <th><?= esc(lang('Admin.warehouses.col_stock_status')) ?></th>
            <th><?= esc(lang('Admin.warehouses.col_loc_status')) ?></th>
            <th class="text-end"><?= esc(lang('Admin.warehouses.col_action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($locations as $loc): ?>
            <?php
            $locHasStock    = ! empty($loc['has_active_stock']);
            $locActive      = ! empty($loc['is_active']);
            $locDisplayName = ui_location_name((string) $loc['code'], (string) $loc['name']);
            ?>
            <tr data-search="<?= esc(strtolower($loc['code'] . ' ' . $loc['name'] . ' ' . $locDisplayName)) ?>"
              data-stock="<?= $locHasStock ? 'stocked' : 'empty' ?>"
              data-status="<?= $locActive ? 'active' : 'inactive' ?>">
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($loc['code']) ?></span></td>
              <td class="fw-medium"><?= esc($locDisplayName) ?></td>
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWarehouse['code']) ?></span></td>
              <td class="jfn-num fw-semibold"><?= (int) ($loc['active_batch_count'] ?? 0) ?></td>
              <td class="jfn-nowrap">
                <?php if ($locHasStock): ?>
                  <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.warehouses.status_stocked')) ?></span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.warehouses.status_empty')) ?></span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap">
                <?php if ($locActive): ?>
                  <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.warehouses.status_active')) ?></span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.warehouses.status_inactive')) ?></span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap text-end">
                <div class="d-inline-flex align-items-center justify-content-end gap-1">
                  <button type="button"
                    class="btn-jfn-secondary btn-jfn-sm js-view-location-balance"
                    data-location-id="<?= (int) $loc['location_id'] ?>"
                    data-location-code="<?= esc($loc['code']) ?>"
                    data-location-name="<?= esc($locDisplayName) ?>"
                    data-warehouse-code="<?= esc($selectedWarehouse['code']) ?>">
                    <?= esc(lang('Admin.warehouses.btn_view_balance')) ?>
                  </button>
                  <?php if ($canManage): ?>
                    <button type="button"
                      class="btn-jfn-secondary btn-jfn-sm js-edit-location"
                      data-id="<?= (int) $loc['location_id'] ?>"
                      data-warehouse-id="<?= (int) ($loc['warehouse_id'] ?? $selectedWarehouse['warehouse_id']) ?>"
                      data-code="<?= esc($loc['code']) ?>"
                      data-name="<?= esc($loc['name']) ?>"
                      data-active="<?= $locActive ? '1' : '0' ?>">
                      <?= esc(lang('Admin.warehouses.btn_edit')) ?>
                    </button>
                    <?php if ($locActive): ?>
                      <button type="button"
                        class="<?= $locHasStock ? 'btn-jfn-secondary' : 'btn-jfn-danger-outline' ?> btn-jfn-sm js-toggle-location"
                        <?= $locHasStock ? 'disabled aria-disabled="true" title="' . esc(lang('Admin.warehouses.tip_loc_cannot_deactivate'), 'attr') . '"' : '' ?>
                        data-id="<?= (int) $loc['location_id'] ?>"
                        data-code="<?= esc($loc['code']) ?>"
                        data-next-active="0">
                        <?= esc(lang('Admin.warehouses.btn_deactivate')) ?>
                      </button>
                    <?php else: ?>
                      <button type="button"
                        class="btn-jfn-secondary btn-jfn-sm js-toggle-location"
                        data-id="<?= (int) $loc['location_id'] ?>"
                        data-code="<?= esc($loc['code']) ?>"
                        data-next-active="1">
                        <?= esc(lang('Admin.warehouses.btn_activate')) ?>
                      </button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <p class="jfn-caption mt-3 mb-0">
    <?= esc(lang('Admin.warehouses.footer_note')) ?>
  </p>
</section>

<!-- Modal Detail Saldo Lokasi -->
<div class="modal fade" id="modalLocationBalance" tabindex="-1" aria-labelledby="modalLocationBalanceTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content jfn-modal">
      <div class="modal-header">
        <div>
          <h2 class="jfn-h3 modal-title" id="modalLocationBalanceTitle"><?= esc(lang('Admin.warehouses.modal_bal_title')) ?></h2>
          <div class="jfn-caption" id="modalLocationBalanceSub">-</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Admin.warehouses.btn_close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body">
        <div id="modalLocationLoading" class="py-4 text-center jfn-caption"><?= esc(lang('Admin.warehouses.modal_bal_loading')) ?></div>
        <div id="modalLocationEmpty" class="jfn-empty-state d-none">
          <p class="mb-0 fw-semibold"><?= esc(lang('Admin.warehouses.modal_bal_empty')) ?></p>
        </div>
        <div class="jfn-table-wrap d-none" id="modalLocationTableWrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th><?= esc(lang('Admin.warehouses.col_batch_lot')) ?></th>
                <th><?= esc(lang('Admin.warehouses.col_item')) ?></th>
                <th><?= esc(lang('Admin.warehouses.col_expired_date')) ?></th>
                <th><?= esc(lang('Admin.warehouses.col_age_status')) ?></th>
                <th><?= esc(lang('Admin.warehouses.col_alloc_disposition')) ?></th>
                <th class="jfn-num"><?= esc(lang('Admin.warehouses.col_qty_in')) ?></th>
                <th class="jfn-num"><?= esc(lang('Admin.warehouses.col_qty_out')) ?></th>
                <th class="jfn-num"><?= esc(lang('Admin.warehouses.col_qty_on_hand')) ?></th>
                <th><?= esc(lang('Admin.warehouses.col_unit')) ?></th>
              </tr>
            </thead>
            <tbody id="modalLocationTbody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal"><?= esc(lang('Admin.warehouses.btn_close')) ?></button>
        <?php if (! empty($canViewStockCard)): ?>
          <a href="#" id="modalOpenStockCardBtn" class="btn-jfn-primary"><?= esc(lang('Admin.warehouses.btn_open_stock_card')) ?></a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($canManage): ?>
  <!-- Modal Tambah / Ubah Gudang -->
  <div class="modal fade" id="modalWarehouseForm" tabindex="-1" aria-labelledby="modalWarehouseTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content jfn-modal">
        <form id="warehouseCrudForm">
          <?= csrf_field() ?>
          <input type="hidden" id="whFormId" value="">
          <div class="modal-header">
            <h2 class="jfn-h3 modal-title" id="modalWarehouseTitle"><?= esc(lang('Admin.warehouses.modal_wh_create_title')) ?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Admin.warehouses.btn_close'), 'attr') ?>"></button>
          </div>
          <div class="modal-body d-flex flex-column gap-3">
            <div>
              <label for="whFormCode" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.warehouses.label_wh_code')) ?></label>
              <input type="text" id="whFormCode" name="code" maxlength="20" class="form-control jfn-mono" placeholder="<?= esc(lang('Admin.warehouses.ph_wh_code'), 'attr') ?>" required>
              <div class="jfn-caption mt-1"><?= esc(lang('Admin.warehouses.hint_wh_code')) ?></div>
            </div>
            <div>
              <label for="whFormName" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.warehouses.label_wh_name')) ?></label>
              <input type="text" id="whFormName" name="name" maxlength="100" class="form-control" placeholder="<?= esc(lang('Admin.warehouses.ph_wh_name'), 'attr') ?>" required>
            </div>
            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
              <div>
                <div class="fw-semibold"><?= esc(lang('Admin.warehouses.label_wh_active')) ?></div>
                <div class="jfn-caption"><?= esc(lang('Admin.warehouses.hint_wh_active')) ?></div>
              </div>
              <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" role="switch" id="whFormActive" name="is_active" value="1" checked>
                </div>
                <span id="whFormStatusLabel" class="jfn-toggle-status is-active"><?= esc(lang('Admin.warehouses.status_active')) ?></span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('Admin.warehouses.btn_cancel')) ?></button>
            <button type="submit" class="btn-jfn-primary" id="btnSaveWarehouse"><?= esc(lang('Admin.warehouses.btn_save_wh')) ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal Tambah / Ubah Lokasi Rak -->
  <div class="modal fade" id="modalLocationForm" tabindex="-1" aria-labelledby="modalLocationTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content jfn-modal">
        <form id="locationCrudForm">
          <?= csrf_field() ?>
          <input type="hidden" id="locFormId" value="">
          <div class="modal-header">
            <h2 class="jfn-h3 modal-title" id="modalLocationTitle"><?= esc(lang('Admin.warehouses.modal_loc_create_title')) ?></h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Admin.warehouses.btn_close'), 'attr') ?>"></button>
          </div>
          <div class="modal-body d-flex flex-column gap-3">
            <div>
              <label for="locFormWarehouseId" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.warehouses.label_parent_wh')) ?></label>
              <select id="locFormWarehouseId" name="warehouse_id" class="form-select" required data-jfn-native>
                <option value=""><?= esc(lang('Admin.warehouses.ph_select_wh')) ?></option>
                <?php foreach ($activeWarehouses as $aw): ?>
                  <option value="<?= (int) $aw['warehouse_id'] ?>">
                    <?= esc($aw['code']) ?> &mdash; <?= esc(ui_warehouse_name((string) $aw['code'], (string) $aw['name'])) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label for="locFormCode" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.warehouses.label_loc_code')) ?></label>
              <input type="text" id="locFormCode" name="code" maxlength="30" class="form-control jfn-mono" placeholder="<?= esc(lang('Admin.warehouses.ph_loc_code'), 'attr') ?>" required>
              <div class="jfn-caption mt-1"><?= esc(lang('Admin.warehouses.hint_loc_code')) ?></div>
            </div>
            <div>
              <label for="locFormName" class="form-label jfn-label jfn-required"><?= esc(lang('Admin.warehouses.label_loc_name')) ?></label>
              <input type="text" id="locFormName" name="name" maxlength="100" class="form-control" placeholder="<?= esc(lang('Admin.warehouses.ph_loc_name'), 'attr') ?>" required>
            </div>
            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
              <div>
                <div class="fw-semibold"><?= esc(lang('Admin.warehouses.label_loc_active')) ?></div>
                <div class="jfn-caption"><?= esc(lang('Admin.warehouses.hint_loc_active')) ?></div>
              </div>
              <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" role="switch" id="locFormActive" name="is_active" value="1" checked>
                </div>
                <span id="locFormStatusLabel" class="jfn-toggle-status is-active"><?= esc(lang('Admin.warehouses.status_active')) ?></span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('Admin.warehouses.btn_cancel')) ?></button>
            <button type="submit" class="btn-jfn-primary" id="btnSaveLocation"><?= esc(lang('Admin.warehouses.btn_save_loc')) ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const I18N = <?= json_encode([
        'age_expired'                 => lang('Admin.warehouses.age_expired'),
        'age_near_expiry'             => lang('Admin.warehouses.age_near_expiry'),
        'age_active'                  => lang('Admin.warehouses.age_active'),
        'modal_bal_title_tpl'         => lang('Admin.warehouses.modal_bal_title_code', ['code' => '__CODE__']),
        'disp_ready_reject'           => lang('Admin.warehouses.disp_ready_reject'),
        'disp_pending'                => lang('Admin.warehouses.disp_pending'),
        'status_active'               => lang('Admin.warehouses.status_active'),
        'status_inactive'             => lang('Admin.warehouses.status_inactive'),
        'modal_wh_create_title'       => lang('Admin.warehouses.modal_wh_create_title'),
        'modal_wh_edit_title_tpl'     => lang('Admin.warehouses.modal_wh_edit_title', ['code' => '__CODE__']),
        'modal_loc_create_title'      => lang('Admin.warehouses.modal_loc_create_title'),
        'modal_loc_edit_title_tpl'    => lang('Admin.warehouses.modal_loc_edit_title', ['code' => '__CODE__']),
        'saving'                      => lang('Admin.warehouses.btn_saving'),
        'confirm_continue'            => lang('Admin.warehouses.btn_confirm_continue'),
        'confirm_wh_activate_title'   => lang('Admin.warehouses.confirm_wh_activate_title'),
        'confirm_wh_deactivate_title' => lang('Admin.warehouses.confirm_wh_deactivate_title'),
        'confirm_wh_activate_tpl'     => lang('Admin.warehouses.confirm_wh_activate_msg', ['code' => '__CODE__']),
        'confirm_wh_deactivate_tpl'   => lang('Admin.warehouses.confirm_wh_deactivate_msg', ['code' => '__CODE__']),
        'confirm_loc_activate_title'  => lang('Admin.warehouses.confirm_loc_activate_title'),
        'confirm_loc_deactivate_title'=> lang('Admin.warehouses.confirm_loc_deactivate_title'),
        'confirm_loc_activate_tpl'    => lang('Admin.warehouses.confirm_loc_activate_msg', ['code' => '__CODE__']),
        'confirm_loc_deactivate_tpl'  => lang('Admin.warehouses.confirm_loc_deactivate_msg', ['code' => '__CODE__']),
        'wh_saved'                    => lang('Admin.warehouses.flash_wh_updated'),
        'wh_status_updated'           => lang('Admin.warehouses.flash_wh_status_updated'),
        'loc_saved'                   => lang('Admin.warehouses.flash_loc_updated'),
        'loc_status_updated'          => lang('Admin.warehouses.flash_loc_status_updated'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const searchInput = document.getElementById('locSearchInput');
    const statusFilter = document.getElementById('locStatusFilter');
    const stockFilter = document.getElementById('locStockFilter');
    const tableRows = document.querySelectorAll('#warehouseLocationTable tbody tr');

    const applyTableFilter = () => {
      const q = (searchInput?.value || '').trim().toLowerCase();
      const status = statusFilter?.value || 'all';
      const stock = stockFilter?.value || 'all';
      tableRows.forEach((tr) => {
        const hay = tr.dataset.search || '';
        const st = tr.dataset.stock || 'empty';
        const rowStatus = tr.dataset.status || 'active';
        const matchQ = q === '' || hay.includes(q);
        const matchStat = status === 'all' || rowStatus === status;
        const matchStock = stock === 'all' || st === stock;
        tr.style.display = (matchQ && matchStat && matchStock) ? '' : 'none';
      });
    };

    searchInput?.addEventListener('input', applyTableFilter);
    statusFilter?.addEventListener('change', applyTableFilter);
    stockFilter?.addEventListener('change', applyTableFilter);

    const fmtQty = (raw) => {
      const num = Number(raw || 0);
      if (!Number.isFinite(num) || num === 0) return '0';
      return JfnERP.formatNumber(num, 4);
    };

    const ageBadge = (status) => {
      if (status === 'EXPIRED') return `<span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.age_expired)}</span>`;
      if (status === 'NEAR_EXPIRY') return `<span class="jfn-chip jfn-chip-amber">${JfnERP.escapeHtml(I18N.age_near_expiry)}</span>`;
      return `<span class="jfn-chip jfn-chip-green">${JfnERP.escapeHtml(I18N.age_active)}</span>`;
    };

    const modalEl = document.getElementById('modalLocationBalance');
    const bsModal = modalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    const titleEl = document.getElementById('modalLocationBalanceTitle');
    const subEl = document.getElementById('modalLocationBalanceSub');
    const loadingEl = document.getElementById('modalLocationLoading');
    const emptyEl = document.getElementById('modalLocationEmpty');
    const wrapEl = document.getElementById('modalLocationTableWrap');
    const tbodyEl = document.getElementById('modalLocationTbody');
    const cardBtn = document.getElementById('modalOpenStockCardBtn');

    document.querySelectorAll('.js-view-location-balance').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const locId = btn.dataset.locationId;
        const locCode = btn.dataset.locationCode;
        const locName = btn.dataset.locationName;
        const whCode = btn.dataset.warehouseCode;

        titleEl.textContent = I18N.modal_bal_title_tpl.replace('__CODE__', locCode);
        subEl.textContent = `${locName} • ${whCode}`;
        if (cardBtn) {
          cardBtn.href = `<?= site_url('warehouse/stock-card') ?>?tab=balances&location_id=${encodeURIComponent(locId)}`;
        }

        loadingEl.classList.remove('d-none');
        emptyEl.classList.add('d-none');
        wrapEl.classList.add('d-none');
        tbodyEl.innerHTML = '';
        bsModal?.show();

        try {
          const res = await JfnERP.apiFetch(
            `<?= site_url('api/v1/inventory/balances') ?>?location_id=${encodeURIComponent(locId)}&include_expiry_status=true&per_page=100`
          );
          const details = res?.data?.details || [];
          loadingEl.classList.add('d-none');

          if (details.length === 0) {
            emptyEl.classList.remove('d-none');
            return;
          }

          tbodyEl.innerHTML = details.map((row) => {
            const allocHtml = row.so_number ?
              `<span class="jfn-doc-pill jfn-doc-so">${JfnERP.escapeHtml(row.so_number)}</span>` :
              (row.warehouse_code === 'WH-DEFECT' ?
                (row.reject_disposition === 'SIAP_JUAL_REJECT' ?
                  `<span class="jfn-chip jfn-chip-amber">${JfnERP.escapeHtml(I18N.disp_ready_reject)}</span>` :
                  `<span class="jfn-chip jfn-chip-bluegray">${JfnERP.escapeHtml(I18N.disp_pending)}</span>`) :
                '<span class="jfn-caption">-</span>');

            const rowClass = row.age_status === 'EXPIRED' ? 'is-danger-row' : '';
            return `
              <tr class="${rowClass}">
                <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(row.batch_number)}</td>
                <td>
                  <div class="fw-semibold">${JfnERP.escapeHtml(row.item_name)}</div>
                  <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.item_code)}</div>
                </td>
                <td class="jfn-nowrap">${JfnERP.escapeHtml(JfnERP.formatDate(row.expired_date))}</td>
                <td class="jfn-nowrap">${ageBadge(row.age_status)}</td>
                <td class="jfn-nowrap">${allocHtml}</td>
                <td class="jfn-num fw-semibold text-success">${JfnERP.escapeHtml(fmtQty(row.qty_in))}</td>
                <td class="jfn-num fw-semibold text-danger">${JfnERP.escapeHtml(fmtQty(row.qty_out))}</td>
                <td class="jfn-num fw-bold">${JfnERP.escapeHtml(fmtQty(row.qty_on_hand))}</td>
                <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(row.unit_code)}</td>
              </tr>`;
          }).join('');

          wrapEl.classList.remove('d-none');
        } catch (err) {
          loadingEl.classList.add('d-none');
          emptyEl.classList.remove('d-none');
        }
      });
    });

    <?php if ($canManage): ?>
      const syncSwitchLabel = (checkboxEl, labelEl) => {
        if (!checkboxEl || !labelEl) return;
        const active = checkboxEl.checked;
        labelEl.textContent = active ? I18N.status_active : I18N.status_inactive;
        labelEl.className = 'jfn-toggle-status ' + (active ? 'is-active' : 'is-inactive');
      };

      const whModalEl = document.getElementById('modalWarehouseForm');
      const whModal = whModalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(whModalEl) : null;
      const whForm = document.getElementById('warehouseCrudForm');
      const whIdInput = document.getElementById('whFormId');
      const whTitle = document.getElementById('modalWarehouseTitle');
      const whCodeInput = document.getElementById('whFormCode');
      const whNameInput = document.getElementById('whFormName');
      const whActiveInp = document.getElementById('whFormActive');
      const whStatusLbl = document.getElementById('whFormStatusLabel');
      const whSaveBtn = document.getElementById('btnSaveWarehouse');

      whActiveInp?.addEventListener('change', () => syncSwitchLabel(whActiveInp, whStatusLbl));

      document.getElementById('btnAddWarehouse')?.addEventListener('click', () => {
        JfnERP.clearFieldErrors(whForm);
        whIdInput.value = '';
        whTitle.textContent = I18N.modal_wh_create_title;
        whCodeInput.value = '';
        whNameInput.value = '';
        whActiveInp.checked = true;
        syncSwitchLabel(whActiveInp, whStatusLbl);
        whModal?.show();
      });

      document.querySelectorAll('.js-edit-warehouse').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          JfnERP.clearFieldErrors(whForm);
          whIdInput.value = btn.dataset.id || '';
          whTitle.textContent = I18N.modal_wh_edit_title_tpl.replace('__CODE__', btn.dataset.code || '');
          whCodeInput.value = btn.dataset.code || '';
          whNameInput.value = btn.dataset.name || '';
          whActiveInp.checked = btn.dataset.active === '1';
          syncSwitchLabel(whActiveInp, whStatusLbl);
          whModal?.show();
        });
      });

      whForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        JfnERP.clearFieldErrors(whForm);
        JfnERP.setButtonLoading(whSaveBtn, true, I18N.saving);

        const id = whIdInput.value.trim();
        const isEdit = id !== '';
        const url = isEdit ?
          `<?= site_url('master/warehouses') ?>/${encodeURIComponent(id)}` :
          `<?= site_url('master/warehouses') ?>`;
        const payload = {
          code: whCodeInput.value.trim().toUpperCase(),
          name: whNameInput.value.trim(),
          is_active: whActiveInp.checked ? 1 : 0,
        };

        try {
          const res = await JfnERP.apiFetch(url, {
            method: isEdit ? 'PUT' : 'POST',
            domain: 'D2',
            body: payload,
            form: whForm,
          });
          whModal?.hide();
          JfnERP.toast(res?.message || I18N.wh_saved, 'success');
          const targetCode = encodeURIComponent(res?.data?.code || payload.code);
          setTimeout(() => {
            window.location.href = `<?= site_url('master/warehouses') ?>?warehouse_code=${targetCode}`;
          }, 350);
        } catch (_) {
          JfnERP.setButtonLoading(whSaveBtn, false);
        }
      });

      document.querySelectorAll('.js-toggle-warehouse').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.preventDefault();
          e.stopPropagation();
          const id = btn.dataset.id;
          const code = btn.dataset.code || '';
          const nextActive = btn.dataset.nextActive === '1';
          const ok = await JfnERP.confirm({
            title: nextActive ? I18N.confirm_wh_activate_title : I18N.confirm_wh_deactivate_title,
            message: (nextActive ? I18N.confirm_wh_activate_tpl : I18N.confirm_wh_deactivate_tpl).replace('__CODE__', code),
            confirmText: I18N.confirm_continue,
            variant: nextActive ? 'primary' : 'danger',
          });
          if (!ok) return;

          try {
            const res = await JfnERP.apiFetch(
              `<?= site_url('master/warehouses') ?>/${encodeURIComponent(id)}/status`, {
                method: 'PATCH',
                domain: 'D2',
                body: {
                  is_active: nextActive ? 1 : 0
                },
              }
            );
            JfnERP.toast(res?.message || I18N.wh_status_updated, 'success');
            setTimeout(() => window.location.reload(), 350);
          } catch (_) {}
        });
      });

      const locModalEl = document.getElementById('modalLocationForm');
      const locModal = locModalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(locModalEl) : null;
      const locForm = document.getElementById('locationCrudForm');
      const locIdInput = document.getElementById('locFormId');
      const locTitle = document.getElementById('modalLocationTitle');
      const locWhSelect = document.getElementById('locFormWarehouseId');
      const locCodeInput = document.getElementById('locFormCode');
      const locNameInput = document.getElementById('locFormName');
      const locActiveInp = document.getElementById('locFormActive');
      const locStatusLbl = document.getElementById('locFormStatusLabel');
      const locSaveBtn = document.getElementById('btnSaveLocation');
      const selectedWhId = '<?= (int) ($selectedWarehouse['warehouse_id'] ?? 0) ?>';

      locActiveInp?.addEventListener('change', () => syncSwitchLabel(locActiveInp, locStatusLbl));

      document.getElementById('btnAddLocation')?.addEventListener('click', () => {
        JfnERP.clearFieldErrors(locForm);
        locIdInput.value = '';
        locTitle.textContent = I18N.modal_loc_create_title;
        locWhSelect.value = selectedWhId !== '0' ? selectedWhId : '';
        locCodeInput.value = '';
        locNameInput.value = '';
        locActiveInp.checked = true;
        syncSwitchLabel(locActiveInp, locStatusLbl);
        locModal?.show();
      });

      document.querySelectorAll('.js-edit-location').forEach((btn) => {
        btn.addEventListener('click', () => {
          JfnERP.clearFieldErrors(locForm);
          locIdInput.value = btn.dataset.id || '';
          locTitle.textContent = I18N.modal_loc_edit_title_tpl.replace('__CODE__', btn.dataset.code || '');
          locWhSelect.value = btn.dataset.warehouseId || '';
          locCodeInput.value = btn.dataset.code || '';
          locNameInput.value = btn.dataset.name || '';
          locActiveInp.checked = btn.dataset.active === '1';
          syncSwitchLabel(locActiveInp, locStatusLbl);
          locModal?.show();
        });
      });

      locForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        JfnERP.clearFieldErrors(locForm);
        JfnERP.setButtonLoading(locSaveBtn, true, I18N.saving);

        const id = locIdInput.value.trim();
        const isEdit = id !== '';
        const url = isEdit ?
          `<?= site_url('master/warehouses/locations') ?>/${encodeURIComponent(id)}` :
          `<?= site_url('master/warehouses/locations') ?>`;
        const payload = {
          warehouse_id: Number(locWhSelect.value || 0),
          code: locCodeInput.value.trim().toUpperCase(),
          name: locNameInput.value.trim(),
          is_active: locActiveInp.checked ? 1 : 0,
        };

        try {
          const res = await JfnERP.apiFetch(url, {
            method: isEdit ? 'PUT' : 'POST',
            domain: 'D2',
            body: payload,
            form: locForm,
          });
          locModal?.hide();
          JfnERP.toast(res?.message || I18N.loc_saved, 'success');
          setTimeout(() => window.location.reload(), 350);
        } catch (_) {
          JfnERP.setButtonLoading(locSaveBtn, false);
        }
      });

      document.querySelectorAll('.js-toggle-location').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.dataset.id;
          const code = btn.dataset.code || '';
          const nextActive = btn.dataset.nextActive === '1';
          const ok = await JfnERP.confirm({
            title: nextActive ? I18N.confirm_loc_activate_title : I18N.confirm_loc_deactivate_title,
            message: (nextActive ? I18N.confirm_loc_activate_tpl : I18N.confirm_loc_deactivate_tpl).replace('__CODE__', code),
            confirmText: I18N.confirm_continue,
            variant: nextActive ? 'primary' : 'danger',
          });
          if (!ok) return;

          try {
            const res = await JfnERP.apiFetch(
              `<?= site_url('master/warehouses/locations') ?>/${encodeURIComponent(id)}/status`, {
                method: 'PATCH',
                domain: 'D2',
                body: {
                  is_active: nextActive ? 1 : 0
                },
              }
            );
            JfnERP.toast(res?.message || I18N.loc_status_updated, 'success');
            setTimeout(() => window.location.reload(), 350);
          } catch (_) {}
        });
      });
    <?php endif; ?>
  });
</script>
<?= $this->endSection() ?>