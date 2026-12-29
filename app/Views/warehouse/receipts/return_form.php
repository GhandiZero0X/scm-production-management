<?php
/**
 * Form Posting Penerimaan Retur (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/return_form.php
 */

$ret          = $data['sales_return'] ?? [];
$items        = $data['items'] ?? [];
$claimSummary = $data['claim_summary'] ?? [];
$whDefect     = $data['wh_defect'] ?? ['id' => 0, 'code' => 'WH-DEFECT', 'name' => 'Gudang Reject'];
$defLocs      = $data['wh_defect_locations'] ?? [];
$rrPreview    = (string) ($data['preview_rr_number'] ?? '');
$bthPreview   = (string) ($data['preview_ret_batch_no'] ?? '');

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

$totalClaimBase = (string) ($claimSummary['total_base'] ?? '0');
$baseUnitLabel  = (string) ($claimSummary['base_unit_code'] ?? 'PCS');
$hasSoConv      = ! empty($claimSummary['has_so_conversion']);
$soUnitCode     = (string) ($claimSummary['so_unit_code'] ?? '');
$soEquivQty     = (string) ($claimSummary['so_equiv_qty'] ?? '0');
$soFactor       = (string) ($claimSummary['so_conversion_factor'] ?? '1');

$formConfig = [
    'postUrl'         => site_url('warehouse/receipts/return/' . (int) ($ret['sales_return_id'] ?? $ret['id'] ?? 0) . '/post'),
    'salesReturnId'   => (int) ($ret['sales_return_id'] ?? $ret['id'] ?? 0),
    'previewRrNumber' => $rrPreview,
    'previewBatchNo'  => $bthPreview,
    'i18n'            => [
        'dateReq'       => lang('Warehouse.receipts.js_rr_date_req'),
        'qtyInvalid'    => lang('Warehouse.receipts.js_rr_qty_invalid'),
        'expReq'        => lang('Warehouse.receipts.js_rr_exp_req'),
        'locReq'        => lang('Warehouse.receipts.js_rr_loc_req'),
        'confirmTitle'  => lang('Warehouse.receipts.js_rr_confirm_title'),
        'confirmMsg'    => lang('Warehouse.receipts.js_rr_confirm_msg'),
        'confirmOk'     => lang('Warehouse.receipts.js_rr_confirm_ok'),
        'postedSuccess' => lang('Warehouse.receipts.js_rr_posted'),
        'qtyDiscrete'   => lang('Warehouse.validation.qty_discrete_integer', ['unit' => '{unit}']),
        'notesMax'      => lang('Warehouse.validation.rr_notes_max', ['max' => 1000]),
    ],
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receipts.return_form_heading', ['doc' => $rrPreview])) ?></h1>
    <span class="jfn-chip jfn-chip-green">Ref: <?= esc((string) ($ret['return_number'] ?? '')) ?></span>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.spbb.back_btn')) ?></a>
  </div>
</div>

<form id="returnReceiptForm" novalidate>
  <!-- 2. Panel 1 — Data Penerimaan Retur -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.receipts.return_form_sec1_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc(lang('Warehouse.receipts.return_form_sec1_title')) ?></span>
      </h2>
    </div>

    <!-- Row 1: 3-Column Form Grid -->
    <div class="row g-3 mb-3">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.return_form_rr_no')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc($rrPreview) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receiving.badge_auto')) ?></span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.return_form_dest_wh')) ?></label>
        <div class="jfn-locked-field jfn-locked-field--danger" title="<?= esc(lang('Warehouse.receipts.return_form_dest_hint'), 'attr') ?>">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-danger flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="fw-semibold text-danger text-truncate"><?= esc((string) $whDefect['code']) ?> &mdash; <?= esc((string) $whDefect['name']) ?></span>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputRrReceiptDate" class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.receipts.ir_form_receipt_date')) ?></label>
        <input type="date" id="inputRrReceiptDate" name="receipt_date" class="form-control" value="<?= esc((string) ($data['default_receipt_date'] ?? todayWib())) ?>" required>
      </div>
    </div>

    <!-- Row 2: Read-Only Reference Strip -->
    <div class="jfn-ref-strip mb-3">
      <div class="row g-3">
        <div class="col-12 col-md-4">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.return_form_ref_ret')) ?></div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($ret['return_number'] ?? '-')) ?></div>
        </div>
        <div class="col-12 col-md-4">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.return_form_do_so')) ?></div>
          <div class="jfn-kv-value jfn-mono fw-semibold">
            <?= esc((string) ($ret['do_number'] ?? '-')) ?> &bull; <?= esc((string) ($ret['so_number'] ?? '-')) ?>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.col_customer')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc((string) ($ret['customer_name'] ?? '-')) ?></div>
        </div>
      </div>
    </div>

    <!-- Conversion Info Strip -->
    <div class="jfn-conversion-banner">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-warning flex-shrink-0" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
      </svg>
      <span>
        <?= esc(lang('Warehouse.receipts.return_form_claim')) ?>
        <strong class="text-dark">
          <?= esc($fmtCompactQty($totalClaimBase)) ?> <?= esc($baseUnitLabel) ?>
          <?php if ($hasSoConv): ?>
            (<?= esc($fmtCompactQty($soEquivQty)) ?> <?= esc($soUnitCode) ?> &bull; 1 <?= esc($soUnitCode) ?> = <?= esc($fmtCompactQty($soFactor)) ?> <?= esc($baseUnitLabel) ?>)
          <?php endif; ?>
        </strong>
        &rarr; <strong class="text-dark"><?= esc(lang('Warehouse.receipts.return_form_max_limit', ['qty' => $fmtQty($totalClaimBase), 'unit' => $baseUnitLabel])) ?></strong>.
      </span>
    </div>
  </section>

  <!-- 3. Panel 2 — Detail & Verifikasi Fisik Barang Retur -->
  <section class="jfn-card mb-3" aria-label="<?= esc(lang('Warehouse.receipts.return_form_sec2_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">2</span>
        <span><?= esc(lang('Warehouse.receipts.return_form_sec2_title')) ?></span>
      </h2>
    </div>

    <div class="jfn-table-wrap mb-2">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.receipts.return_form_col_goods')) ?></th>
            <th class="jfn-required"><?= esc(lang('Warehouse.receipts.return_form_col_src_bth')) ?></th>
            <th class="jfn-required"><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.receipts.return_form_col_qty_app')) ?></th>
            <th class="jfn-num jfn-required"><?= esc(lang('Warehouse.receipts.return_form_col_qty_rec')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
            <th class="jfn-required"><?= esc(lang('Warehouse.receipts.filter_loc_defect')) ?></th>
            <th><?= esc(lang('Warehouse.receipts.return_form_col_bth_auto')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $idx => $item): ?>
            <?php
            $sriId      = (int) ($item['sales_return_item_id'] ?? $item['id'] ?? 0);
            $maxBase    = bcadd((string) ($item['qty_return_base'] ?? '0'), '0', 4);
            $candidates = $item['source_batch_candidates'] ?? [];
            $defSrcId   = $item['default_source_batch_id'] ?? null;
            $defExp     = (string) ($item['default_expired_date'] ?? '');
            $baseUnit   = (string) ($item['base_unit_code'] ?? 'PCS');
            $isDiscrete = \App\Modules\D2\Support\D2ValidationHelper::isDiscreteUnit($baseUnit);
            $initQtyStr = $isDiscrete
                ? (string) (int) round((float) $maxBase)
                : rtrim(rtrim($maxBase, '0'), '.');
            ?>
            <tr class="js-rr-item-row"
                data-sri-id="<?= $sriId ?>"
                data-max-qty="<?= esc($maxBase) ?>"
                data-item-code="<?= esc((string) ($item['item_code'] ?? '')) ?>"
                data-item-name="<?= esc((string) ($item['item_name'] ?? '')) ?>"
                data-unit-code="<?= esc($baseUnit) ?>"
                data-discrete="<?= $isDiscrete ? '1' : '0' ?>">
              <td>
                <div class="jfn-mono fw-semibold"><?= esc((string) ($item['item_code'] ?? '')) ?></div>
                <div class="fw-medium"><?= esc((string) ($item['item_name'] ?? '')) ?></div>
              </td>
              <td>
                <?php if ($candidates !== []): ?>
                  <select class="form-select form-select-sm jfn-mono js-rr-src-batch-select" aria-label="Batch Asal DO">
                    <?php foreach ($candidates as $cand): ?>
                      <option value="<?= (int) $cand['batch_id'] ?>"
                              data-batch-number="<?= esc((string) ($cand['batch_number'] ?? '')) ?>"
                              data-expired-date="<?= esc((string) ($cand['expired_date'] ?? '')) ?>"
                              <?= (int) $cand['batch_id'] === (int) $defSrcId ? 'selected' : '' ?>>
                        <?= esc((string) $cand['batch_number']) ?> &bull; <?= esc((string) ($cand['do_number'] ?? $ret['do_number'] ?? '-')) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <input type="hidden" class="js-rr-src-batch-hidden" value="">
                  <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.receipts.return_form_manual_bth')) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <input type="date"
                       data-field="items.<?= $idx ?>.expired_date"
                       class="form-control form-control-sm js-rr-exp-input"
                       value="<?= esc($defExp) ?>"
                       aria-label="<?= esc(lang('Warehouse.spbb.col_expiry'), 'attr') ?>"
                       required>
              </td>
              <td class="jfn-num fw-semibold text-secondary"><?= esc($fmtQty($maxBase)) ?></td>
              <td class="jfn-num">
                <input type="number"
                       data-field="items.<?= $idx ?>.qty_received"
                       step="<?= $isDiscrete ? '1' : '0.01' ?>"
                       min="<?= $isDiscrete ? '1' : '0.0001' ?>"
                       max="<?= esc($maxBase) ?>"
                       inputmode="<?= $isDiscrete ? 'numeric' : 'decimal' ?>"
                       data-discrete="<?= $isDiscrete ? '1' : '0' ?>"
                       value="<?= esc($initQtyStr) ?>"
                       class="form-control form-control-sm jfn-qty-input js-rr-qty-input ms-auto"
                       aria-label="<?= esc(lang('Warehouse.receipts.return_form_col_qty_rec') . ' ' . (string) ($item['item_name'] ?? ''), 'attr') ?>"
                       required>
              </td>
              <td class="jfn-nowrap fw-semibold"><?= esc($baseUnit) ?></td>
              <td>
                <select class="form-select form-select-sm js-rr-loc-select" data-field="items.<?= $idx ?>.location_id" aria-label="<?= esc(lang('Warehouse.receipts.filter_loc_defect'), 'attr') ?>" required>
                  <?php foreach ($defLocs as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" data-code="<?= esc((string) $loc['code']) ?>">
                      <?= esc((string) $loc['code']) ?> &bull; <?= esc((string) $loc['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td class="jfn-nowrap">
                <span class="jfn-chip jfn-chip-amber jfn-mono"><?= esc($bthPreview) ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <p class="jfn-caption mb-3">
      <?= esc(lang('Warehouse.receipts.return_form_exp_note')) ?>
    </p>

    <div class="form-check mb-3">
      <input class="form-check-input" type="checkbox" id="chkRrPhysicalMatch" checked>
      <label class="form-check-label jfn-label mb-0" for="chkRrPhysicalMatch">
        <?= esc(lang('Warehouse.receipts.return_form_chk_match')) ?>
      </label>
    </div>

    <div>
      <label for="inputRrNotes" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.return_form_notes_label')) ?></label>
      <textarea id="inputRrNotes" name="notes" rows="2" maxlength="1000" class="form-control" placeholder="<?= esc(lang('Warehouse.receipts.return_form_notes_ph'), 'attr') ?>"><?= esc((string) ($ret['claim_notes'] ?? '')) ?></textarea>
    </div>
  </section>

  <!-- 4. Panel 3 — Pratinjau Mutasi Stok (WH-DEFECT) -->
  <section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receipts.return_form_sec3_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">3</span>
        <span><?= esc(lang('Warehouse.receipts.return_form_sec3_title')) ?></span>
      </h2>
    </div>

    <div class="jfn-table-wrap mb-3">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
            <th><?= esc(lang('Warehouse.receipts.return_form_col_bth_new')) ?></th>
            <th><?= esc(lang('Warehouse.receipts.return_form_col_src_bth')) ?></th>
            <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
          </tr>
        </thead>
        <tbody id="rrMutationPreviewBody"></tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
      <button type="submit" id="btnPostReturnReceipt" class="btn-jfn-primary ux-minh-46px ux-p-0-24px">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        <span><?= esc(lang('Warehouse.receipts.return_form_btn_submit')) ?></span>
      </button>
    </div>
  </section>
</form>

<script type="application/json" id="returnFormConfig"><?= json_encode($formConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receipts.js') ?>"></script>
<?= $this->endSection() ?>
