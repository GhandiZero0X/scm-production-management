<?php
/**
 * Form Picking & Posting Barang Keluar DO (Domain D2 / UC-19)
 * Lokasi: app/Views/warehouse/do_dispatch/process.php
 */

$do       = $data['do'] ?? [];
$items    = $data['items'] ?? [];
$sourceWh = (string) ($data['source_warehouse_code'] ?? 'WH-FG');
$doType   = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
$doId     = (int) ($do['id'] ?? 0);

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

$typeBadge = match ($doType) {
    'REJECT'    => '<span class="jfn-chip jfn-chip-red">' . esc(lang('Warehouse.do_dispatch.type_reject')) . '</span>',
    'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">' . esc(lang('Warehouse.do_dispatch.type_pengganti')) . '</span>',
    default     => '<span class="jfn-chip jfn-chip-blue">' . esc(lang('Warehouse.do_dispatch.type_reguler')) . '</span>',
};

$jsItems = [];
foreach ($items as $it) {
    $doiId     = (int) ($it['delivery_order_item_id'] ?? $it['id'] ?? 0);
    $jsItems[] = [
        'delivery_order_item_id' => $doiId,
        'item_id'                => (int) ($it['item_id'] ?? 0),
        'item_code'              => (string) ($it['item_code'] ?? ''),
        'item_name'              => (string) ($it['item_name'] ?? ''),
        'qty_delivered_base'     => bcadd((string) ($it['qty_delivered_base'] ?? '0'), '0', 4),
        'eligible_balances'      => $it['eligible_balances'] ?? [],
    ];
}

$formConfig = [
    'postUrl'         => site_url("warehouse/do-dispatch/{$doId}/post"),
    'doId'            => $doId,
    'doNumber'        => (string) ($do['do_number'] ?? ''),
    'doType'          => $doType,
    'salesOrderId'    => (int) ($do['sales_order_id'] ?? 0),
    'soNumber'        => (string) ($do['so_number'] ?? ''),
    'sourceWarehouse' => $sourceWh,
    'items'           => $jsItems,
    'i18n'            => [
        'noBalanceOpt'  => lang('Warehouse.do_dispatch.js_no_balance_opt'),
        'badgeEnough'   => lang('Warehouse.do_dispatch.js_badge_enough'),
        'badgeNoBal'    => lang('Warehouse.do_dispatch.js_badge_no_bal'),
        'badgeDup'      => lang('Warehouse.do_dispatch.js_badge_dup'),
        'badgeQtyZero'  => lang('Warehouse.do_dispatch.js_badge_qty_zero'),
        'badgeExceed'   => lang('Warehouse.do_dispatch.js_badge_exceed'),
        'pickedMatch'   => lang('Warehouse.do_dispatch.js_picked_match'),
        'pickedMismatch'=> lang('Warehouse.do_dispatch.js_picked_mismatch'),
        'previewEmpty'  => lang('Warehouse.do_dispatch.js_preview_empty'),
        'chkQtyErr'     => lang('Warehouse.do_dispatch.js_chk_qty_err'),
        'chkPackErr'    => lang('Warehouse.do_dispatch.js_chk_pack_err'),
        'errBatchReq'   => lang('Warehouse.do_dispatch.js_err_batch_req'),
        'errDup'        => lang('Warehouse.do_dispatch.js_err_dup'),
        'errQtyPos'     => lang('Warehouse.do_dispatch.js_err_qty_pos'),
        'errExceed'     => lang('Warehouse.do_dispatch.js_err_exceed'),
        'errTotalMis'   => lang('Warehouse.do_dispatch.js_err_total_mismatch'),
        'confirmTitle'  => lang('Warehouse.do_dispatch.js_confirm_title'),
        'confirmMsg'    => lang('Warehouse.do_dispatch.js_confirm_msg'),
        'confirmOk'     => lang('Warehouse.do_dispatch.js_confirm_ok'),
        'postedSuccess' => lang('Warehouse.do_dispatch.js_posted'),
        'btnRemove'     => lang('Common.actions.delete'),
        'errQtyDiscrete'=> lang('Warehouse.validation.qty_discrete_integer', ['unit' => 'PCS']),
        'errNotesMax'   => lang('Warehouse.validation.do_notes_max', ['max' => 255]),
        'badgeDecimal'  => lang('Warehouse.validation.qty_discrete_integer', ['unit' => 'PCS']),
    ],
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.do_dispatch.process_title', ['do' => (string) ($do['do_number'] ?? '')])) ?></h1>
    <span class="jfn-doc-pill jfn-doc-so">Ref: <?= esc((string) ($do['so_number'] ?? '')) ?></span>
    <?= $typeBadge ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/do-dispatch?tab=queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.spbb.back_btn')) ?></a>
  </div>
</div>

<?php if (empty($data['all_sufficient'])): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><strong><?= esc(lang('Warehouse.do_dispatch.proc_warn_title')) ?></strong> <?= esc(lang('Warehouse.do_dispatch.proc_warn_desc', ['wh' => $sourceWh])) ?></span>
  </div>
<?php endif; ?>

<form id="doDispatchForm" novalidate>
  <!-- 2. Panel 1 — Informasi Pengiriman & Delivery Order -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.do_dispatch.proc_sec1_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc(lang('Warehouse.do_dispatch.proc_sec1_title')) ?></span>
      </h2>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.proc_do_no')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc((string) ($do['do_number'] ?? '')) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-blue flex-shrink-0"><?= esc((string) ($do['status'] ?? 'Siap Kirim')) ?></span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.proc_ref_so')) ?></label>
        <input type="text" class="form-control jfn-mono" value="<?= esc((string) ($do['so_number'] ?? '')) ?>" readonly>
      </div>

      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.proc_dispatch_time')) ?></label>
        <input type="text" class="form-control" value="<?= esc((string) ($data['default_dispatch_time'] ?? '')) ?> WIB" readonly>
      </div>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.col_customer')) ?></div>
        <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['customer_name'] ?? '-')) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.proc_ship_addr')) ?></div>
        <div class="jfn-kv-value fw-medium"><?= esc((string) ($do['shipping_address'] ?? '-')) ?></div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.proc_wh_lock')) ?></div>
        <div class="jfn-kv-value jfn-mono fw-semibold">
          <?php if ($doType === 'REJECT'): ?>
            WH-DEFECT &bull; SIAP_JUAL_REJECT
          <?php else: ?>
            WH-FG &bull; <?= esc((string) ($do['so_number'] ?? '')) ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.proc_do_type_label')) ?></div>
        <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
          <?= $typeBadge ?>
          <?php if ($doType === 'PENGGANTI'): ?>
            <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.do_dispatch.proc_no_bill')) ?></span>
            <?php if (! empty($do['return_number'])): ?>
              <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $do['return_number']) ?></span>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-12">
        <label for="inputDispatchNotes" class="form-label jfn-label"><?= esc(lang('Warehouse.do_dispatch.proc_notes_label')) ?></label>
        <input type="text"
               id="inputDispatchNotes"
               name="notes"
               class="form-control"
               maxlength="255"
               placeholder="<?= esc(lang('Warehouse.do_dispatch.proc_notes_ph'), 'attr') ?>"
               value="<?= esc((string) ($do['delivery_notes'] ?? '')) ?>">
      </div>
    </div>

    <?php foreach ($items as $it): ?>
      <div class="jfn-conversion-banner mb-2">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-warning flex-shrink-0" aria-hidden="true">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <span>
          <strong class="text-dark"><?= esc((string) $it['item_code']) ?> &bull; <?= esc((string) $it['item_name']) ?></strong>:
          <?= esc(lang('Warehouse.do_dispatch.proc_order_line')) ?> <strong class="text-dark"><?= esc($fmtCompactQty((string) $it['qty_delivered'])) ?> <?= esc((string) $it['unit_code']) ?></strong>
          (1 <?= esc((string) $it['unit_code']) ?> = <?= esc($fmtCompactQty((string) $it['conversion_factor_snapshot'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?>)
          &rarr; <?= esc(lang('Warehouse.do_dispatch.proc_target_line')) ?> <strong class="text-dark"><?= esc($fmtQty((string) $it['qty_delivered_base'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?></strong>.
        </span>
      </div>
    <?php endforeach; ?>
  </section>

  <!-- 3. Panel 2 — Alokasi Picking Batch & Lokasi Rak -->
  <section class="jfn-card mb-3" aria-label="<?= esc(lang('Warehouse.do_dispatch.proc_sec2_title', ['wh' => $sourceWh]), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc(lang('Warehouse.do_dispatch.proc_sec2_title', ['wh' => $sourceWh])) ?></span>
        </h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.do_dispatch.proc_sec2_subtitle')) ?></div>
      </div>
    </div>

    <?php foreach ($items as $it): ?>
      <?php
      $doiId      = (int) ($it['delivery_order_item_id'] ?? $it['id'] ?? 0);
      $targetBase = bcadd((string) ($it['qty_delivered_base'] ?? '0'), '0', 4);
      $balances   = $it['eligible_balances'] ?? [];
      $suggested  = $it['suggested_allocations'] ?? [];
      ?>
      <div class="mb-4">
        <div class="jfn-item-strip mb-2">
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="fw-semibold"><?= esc((string) $it['item_code']) ?> &bull; <?= esc((string) $it['item_name']) ?></span>
            <?php if ($doType === 'REJECT'): ?>
              <span class="jfn-chip jfn-chip-red">WH-DEFECT &bull; SIAP_JUAL_REJECT</span>
            <?php else: ?>
              <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.do_dispatch.show_col_so_lock')) ?>: <?= esc((string) ($do['so_number'] ?? '')) ?></span>
            <?php endif; ?>
            <span class="jfn-caption">
              Order: <?= esc($fmtCompactQty((string) $it['qty_delivered'])) ?> <?= esc((string) $it['unit_code']) ?>
              &bull; Target: <?= esc($fmtQty($targetBase)) ?> PCS
            </span>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="jfn-chip jfn-chip-green jfn-mono js-picking-total-badge" data-doi-id="<?= $doiId ?>">
              <?= esc(lang('Warehouse.do_dispatch.proc_picked_badge', ['target' => $fmtQty($targetBase)])) ?>
            </span>
            <button type="button"
                    class="btn-jfn-secondary btn-jfn-sm js-btn-add-picking"
                    data-doi-id="<?= $doiId ?>"
                    <?= $balances === [] ? 'disabled' : '' ?>>
              <?= esc(lang('Warehouse.do_dispatch.proc_btn_add_row')) ?>
            </button>
          </div>
        </div>

        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th class="jfn-required"><?= esc(lang('Warehouse.do_dispatch.proc_col_batch_rack', ['wh' => $sourceWh])) ?></th>
                <th><?= esc(lang('Warehouse.do_dispatch.proc_col_rack')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
                <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.proc_col_avail_bal')) ?></th>
                <th class="jfn-num jfn-required"><?= esc(lang('Warehouse.do_dispatch.proc_col_qty_pick')) ?></th>
                <th><?= esc(lang('Common.labels.unit')) ?></th>
                <th><?= esc(lang('Common.labels.status')) ?></th>
                <th class="text-center"><?= esc(lang('Common.labels.action')) ?></th>
              </tr>
            </thead>
            <tbody class="js-picking-tbody" data-doi-id="<?= $doiId ?>">
              <?php if ($balances === []): ?>
                <tr class="js-picking-row" data-doi-id="<?= $doiId ?>">
                  <td colspan="8" class="text-center text-danger py-3">
                    <?= esc(lang('Warehouse.do_dispatch.proc_no_eligible', ['wh' => $sourceWh])) ?>
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($suggested as $sug): ?>
                  <tr class="js-picking-row" data-doi-id="<?= $doiId ?>">
                    <td>
                      <select class="form-select form-select-sm jfn-mono js-picking-balance" aria-label="<?= esc(lang('Warehouse.do_dispatch.proc_col_rack'), 'attr') ?>" required>
                        <?php foreach ($balances as $bal): ?>
                          <?php
                          $isSel = ((int) $bal['batch_id'] === (int) $sug['batch_id'])
                              && ((int) $bal['location_id'] === (int) $sug['location_id']);
                          ?>
                          <option value="<?= (int) $bal['batch_id'] ?>|<?= (int) $bal['location_id'] ?>"
                                  data-batch-id="<?= (int) $bal['batch_id'] ?>"
                                  data-batch-number="<?= esc((string) $bal['batch_number']) ?>"
                                  data-location-id="<?= (int) $bal['location_id'] ?>"
                                  data-location-code="<?= esc((string) $bal['location_code']) ?>"
                                  data-expired-date="<?= esc((string) ($bal['expired_date'] ?? '')) ?>"
                                  data-saldo="<?= esc((string) $bal['qty_on_hand']) ?>"
                                  <?= $isSel ? 'selected' : '' ?>>
                            <?= esc((string) $bal['batch_number']) ?> &bull; <?= esc((string) $bal['location_code']) ?> (Exp: <?= esc($fmtDate((string) ($bal['expired_date'] ?? ''))) ?> | Saldo: <?= esc($fmtQty((string) $bal['qty_on_hand'])) ?> PCS)
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                    <td class="jfn-mono jfn-nowrap js-picking-rack"><?= esc((string) $sug['location_code']) ?></td>
                    <td class="jfn-nowrap js-picking-exp"><?= esc($fmtDate((string) ($sug['expired_date'] ?? ''))) ?></td>
                    <td class="jfn-num text-secondary js-picking-saldo"><?= esc($fmtQty((string) $sug['qty_on_hand'])) ?></td>
                    <td class="jfn-num">
                      <input type="number"
                             step="1"
                             min="1"
                             inputmode="numeric"
                             data-discrete="1"
                             value="<?= esc((string) (int) round((float) $sug['qty_picked'])) ?>"
                             class="form-control form-control-sm jfn-qty-input js-picking-qty ms-auto"
                             aria-label="<?= esc(lang('Warehouse.do_dispatch.proc_col_qty_pick'), 'attr') ?>"
                             required>
                    </td>
                    <td class="jfn-nowrap fw-semibold">PCS</td>
                    <td class="jfn-nowrap js-picking-row-status"><span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.do_dispatch.proc_badge_enough')) ?></span></td>
                    <td class="text-center jfn-nowrap">
                      <button type="button" class="btn-jfn-danger-outline btn-jfn-sm js-btn-remove-row"><?= esc(lang('Common.actions.delete')) ?></button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="row g-3 pt-2">
      <div class="col-12 col-md-6">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="chkPhysQtyMatch" checked>
          <label class="form-check-label jfn-label mb-0" for="chkPhysQtyMatch">
            <?= esc(lang('Warehouse.do_dispatch.proc_chk_qty')) ?>
          </label>
        </div>
      </div>
      <div class="col-12 col-md-6">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="chkPhysPackaging" checked>
          <label class="form-check-label jfn-label mb-0" for="chkPhysPackaging">
            <?= esc(lang('Warehouse.do_dispatch.proc_chk_pack')) ?>
          </label>
        </div>
      </div>
    </div>
  </section>

  <!-- 4. Panel 3 — Pratinjau Mutasi Stok -->
  <section class="jfn-card" aria-label="<?= esc(lang('Warehouse.do_dispatch.proc_sec3_title', ['wh' => $sourceWh]), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span><?= esc(lang('Warehouse.do_dispatch.proc_sec3_title', ['wh' => $sourceWh])) ?></span>
        </h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.do_dispatch.proc_sec3_subtitle')) ?></div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
            <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
            <th><?= esc(lang('Warehouse.receipts.col_so')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
          </tr>
        </thead>
        <tbody id="doMutationPreviewBody">
          <tr>
            <td colspan="6" class="text-center text-secondary py-3"><?= esc(lang('Warehouse.do_dispatch.proc_preview_loading')) ?></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/do-dispatch?tab=queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
      <button type="submit" id="btnPostDispatch" class="btn-jfn-primary ux-minh-46px ux-p-0-24px" <?= empty($data['all_sufficient']) ? 'disabled' : '' ?>>
        <?= esc(lang('Warehouse.do_dispatch.proc_btn_submit')) ?>
      </button>
    </div>
  </section>
</form>

<script id="doDispatchFormConfig" type="application/json"><?= json_encode($formConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-do-dispatch.js') ?>"></script>
<?= $this->endSection() ?>
