<?php
/**
 * Form Penerimaan Bahan Baku (Receiving RM — UC-15)
 * Lokasi: app/Views/warehouse/receiving/create.php
 */

$warehouse            = $formData['warehouse'] ?? ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku'];
$previewReceivingNo   = (string) ($formData['preview_receiving_number'] ?? 'RCV-' . currentPeriodYmWib() . '-0001');
$previewPeriodYm      = (string) ($formData['preview_period_ym'] ?? currentPeriodYmWib());
$nextBatchSeq         = (int) ($formData['next_batch_seq'] ?? 1);
$defaultReceiptDate   = (string) ($formData['default_receipt_date'] ?? todayWib());
$nearExpiryDays       = (int) ($formData['near_expiry_days'] ?? 14);
$items                = $formData['items'] ?? [];
$locations            = $formData['locations'] ?? [];

$bootstrapConfig = [
    'postUrl'                => site_url('warehouse/receiving'),
    'previewReceivingNumber' => $previewReceivingNo,
    'previewPeriodYm'        => $previewPeriodYm,
    'nextBatchSeq'           => $nextBatchSeq,
    'defaultReceiptDate'     => $defaultReceiptDate,
    'todayDate'              => $defaultReceiptDate,
    'nearExpiryDays'         => $nearExpiryDays,
    'items'                  => $items,
    'locations'              => $locations,
    'i18n'                   => [
        'selectItem'      => lang('Warehouse.receiving.js_select_item'),
        'selectLoc'       => lang('Warehouse.receiving.js_select_loc'),
        'badgeEmpty'      => lang('Warehouse.receiving.js_badge_empty'),
        'badgeGtReceipt'  => lang('Warehouse.receiving.js_badge_gt_receipt'),
        'badgeInvalid'    => lang('Warehouse.receiving.js_badge_invalid'),
        'badgeExpired'    => lang('Warehouse.receiving.age_expired'),
        'badgeNearDays'   => lang('Warehouse.receiving.js_badge_near_days'),
        'badgeActive'     => lang('Warehouse.receiving.age_active'),
        'removeRow'       => lang('Warehouse.receiving.js_remove_row'),
        'previewEmpty'    => lang('Warehouse.receiving.preview_empty'),
        'minOneRow'       => lang('Warehouse.receiving.js_min_one_row'),
        'resetToast'      => lang('Warehouse.receiving.js_reset_toast'),
        'confirmTitle'    => lang('Warehouse.receiving.js_confirm_title'),
        'confirmMsg'      => lang('Warehouse.receiving.js_confirm_msg'),
        'confirmOk'       => lang('Warehouse.receiving.js_confirm_ok'),
        'confirmCancel'   => lang('Warehouse.receiving.js_confirm_cancel'),
        'submitting'      => lang('Warehouse.receiving.btn_submitting'),
        'postedSuccess'   => lang('Warehouse.receiving.js_posted_success'),
        'receiptDateReq'  => lang('Warehouse.validation.rcv_receipt_date_invalid'),
        'supplierDocReq'  => lang('Warehouse.validation.rcv_supplier_doc_required'),
        'supplierDocMax'  => lang('Warehouse.validation.rcv_supplier_doc_max', ['max' => 100]),
        'notesMax'        => lang('Warehouse.validation.rcv_notes_max', ['max' => 1000]),
        'itemReq'         => lang('Warehouse.validation.rcv_item_invalid'),
        'locReq'          => lang('Warehouse.validation.rcv_location_required'),
        'qtyPos'          => lang('Warehouse.validation.rcv_qty_invalid'),
        'qtyDiscrete'     => lang('Warehouse.validation.qty_discrete_integer', ['unit' => '{unit}']),
        'qtyMaxPrec'      => lang('Warehouse.validation.qty_max_precision'),
        'expInvalid'      => lang('Warehouse.validation.rcv_expired_invalid'),
        'validationFail'  => lang('Warehouse.validation.validation_failed_generic'),
    ],
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receiving.create_heading', ['doc' => $previewReceivingNo])) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Warehouse.receiving.create_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receiving') ?>" class="btn-jfn-secondary">
      <?= esc(lang('Warehouse.receiving.back_to_list')) ?>
    </a>
  </div>
</div>

<form id="receivingCreateForm" novalidate>
  <input type="hidden" name="warehouse_id" value="<?= (int) $warehouse['id'] ?>">
  <input type="hidden" name="warehouse_code" value="<?= esc($warehouse['code']) ?>">

  <!-- 2. Panel 1 — Data Penerimaan -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.receiving.sec1_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc(lang('Warehouse.receiving.sec1_title')) ?></span>
      </h2>
    </div>

    <div class="row g-3 mb-3">
      <!-- Nomor Receiving (Locked Auto) -->
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.field_rcv_no')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate" id="rcvPreviewNumber"><?= esc($previewReceivingNo) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receiving.badge_auto')) ?></span>
        </div>
      </div>

      <!-- Gudang Tujuan (Locked WH-RM) -->
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.field_dest_wh')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="text-truncate"><?= esc($warehouse['code'] . ' — ' . $warehouse['name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Tanggal Terima * -->
      <div class="col-12 col-md-6 col-xl-4">
        <label for="inputReceiptDate" class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.receiving.field_receipt_date')) ?></label>
        <input type="date"
               id="inputReceiptDate"
               name="receipt_date"
               class="form-control"
               value="<?= esc($defaultReceiptDate) ?>"
               required>
      </div>

      <!-- Jenis Supplier * -->
      <?php $oldSupplierType = strtoupper((string) old('supplier_type', 'PERUSAHAAN')); ?>
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.receiving.field_supplier_type')) ?></label>
        <div class="btn-group w-100 jfn-supplier-toggle" role="group" aria-label="<?= esc(lang('Warehouse.receiving.field_supplier_type_aria'), 'attr') ?>">
          <input type="radio"
                 class="btn-check js-supplier-type"
                 name="supplier_type"
                 id="supplierTypePerusahaan"
                 value="PERUSAHAAN"
                 <?= $oldSupplierType !== 'UMKM' ? 'checked' : '' ?>>
          <label class="btn btn-outline-secondary" for="supplierTypePerusahaan"><?= esc(lang('Warehouse.receiving.supplier_perusahaan')) ?></label>

          <input type="radio"
                 class="btn-check js-supplier-type"
                 name="supplier_type"
                 id="supplierTypeUmkm"
                 value="UMKM"
                 <?= $oldSupplierType === 'UMKM' ? 'checked' : '' ?>>
          <label class="btn btn-outline-secondary" for="supplierTypeUmkm"><?= esc(lang('Warehouse.receiving.supplier_umkm')) ?></label>
        </div>
      </div>

      <!-- No. Dokumen Supplier * (hanya untuk Perusahaan) -->
      <div class="col-12 col-md-6 col-xl-8 <?= $oldSupplierType === 'UMKM' ? 'd-none' : '' ?>" id="supplierDocRefWrapper">
        <label for="inputSupplierDocRef" class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.receiving.field_supplier_doc')) ?></label>
        <input type="text"
               id="inputSupplierDocRef"
               name="supplier_doc_ref"
               class="form-control jfn-mono"
               maxlength="100"
               placeholder="<?= esc(lang('Warehouse.receiving.field_supplier_doc_ph'), 'attr') ?>"
               <?= $oldSupplierType === 'UMKM' ? '' : 'required' ?>>
      </div>
    </div>

    <div>
      <label for="inputReceivingNotes" class="form-label jfn-label"><?= esc(lang('Warehouse.receiving.field_notes')) ?></label>
      <input type="text"
             id="inputReceivingNotes"
             name="notes"
             class="form-control"
             maxlength="1000"
             placeholder="<?= esc(lang('Warehouse.receiving.field_notes_ph'), 'attr') ?>">
    </div>
  </section>

  <!-- 3. Panel 2 — Detail Bahan Baku -->
  <section class="jfn-card mb-3" aria-label="<?= esc(lang('Warehouse.receiving.sec2_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc(lang('Warehouse.receiving.sec2_title')) ?></span>
        </h2>
      </div>
      <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnAddReceivingRow">
        <?= esc(lang('Warehouse.receiving.btn_add_row')) ?>
      </button>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table" id="receivingItemsTable">
        <thead>
          <tr>
            <th class="ux-minw-230px"><?= esc(lang('Warehouse.receiving.form_col_item')) ?> <span class="text-danger">*</span></th>
            <th class="ux-minw-155px"><?= esc(lang('Warehouse.receiving.form_col_loc')) ?> <span class="text-danger">*</span></th>
            <th class="jfn-num ux-minw-120px"><?= esc(lang('Warehouse.receiving.form_col_qty')) ?> <span class="text-danger">*</span></th>
            <th class="ux-minw-75px"><?= esc(lang('Warehouse.receiving.form_col_unit')) ?></th>
            <th class="ux-minw-165px"><?= esc(lang('Warehouse.receiving.form_col_expiry')) ?> <span class="text-danger">*</span></th>
            <th class="ux-minw-170px"><?= esc(lang('Warehouse.receiving.form_col_batch_auto')) ?></th>
            <th class="text-end ux-w-64px"><?= esc(lang('Warehouse.receiving.form_col_action')) ?></th>
          </tr>
        </thead>
        <tbody id="receivingRowsBody">
          <!-- Diisi dinamis oleh public/assets/js/warehouse-receiving.js -->
        </tbody>
      </table>
    </div>

    <p class="jfn-caption mt-2 mb-0">
      <?= esc(lang('Warehouse.receiving.form_helper')) ?>
    </p>
  </section>

  <!-- 4. Panel 3 — Pratinjau Mutasi Stok (WH-RM) -->
  <section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receiving.sec3_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span><?= esc(lang('Warehouse.receiving.sec3_title')) ?></span>
        </h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.receiving.sec3_subtitle')) ?></div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table" id="receivingPreviewTable">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.receiving.preview_col_batch')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.preview_col_item')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.preview_col_wh_loc')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.receiving.preview_col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.receiving.preview_col_out')) ?></th>
            <th><?= esc(lang('Warehouse.receiving.preview_col_unit')) ?></th>
          </tr>
        </thead>
        <tbody id="receivingPreviewBody">
          <tr>
            <td colspan="6" class="text-center jfn-caption py-3"><?= esc(lang('Warehouse.receiving.preview_empty')) ?></td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Inline Card Footer -->
    <div class="jfn-card-footer">
      <button type="button" class="btn-jfn-secondary" id="btnResetReceivingForm"><?= esc(lang('Warehouse.receiving.btn_reset_cancel')) ?></button>
      <button type="submit" class="btn-jfn-primary ux-minh-46px ux-p-0-24px" id="btnSubmitReceiving" data-jfn-loading-text="<?= esc(lang('Warehouse.receiving.btn_submitting'), 'attr') ?>">
        <?= esc(lang('Warehouse.receiving.btn_submit')) ?>
      </button>
    </div>
  </section>
</form>

<script type="application/json" id="receivingCreateConfig"><?= json_encode($bootstrapConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receiving.js') ?>"></script>
<?= $this->endSection() ?>
