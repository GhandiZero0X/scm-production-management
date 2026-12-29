<?php
/**
 * Form Verifikasi & Posting Penerimaan IR (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/ir_form.php
 */

$ir              = $data['ir'] ?? [];
$pro             = $data['pro'] ?? [];
$holdRes         = $data['hold_resolution'] ?? null;
$holdResId       = $data['hold_resolution_id'] ?? null;
$isHoldPost      = $holdResId !== null;
$soDistribution  = $data['so_distribution'] ?? [];
$fgLocs          = $data['wh_fg_locations'] ?? [];
$defLocs         = $data['wh_defect_locations'] ?? [];
$postableAcc     = (string) ($data['postable_accepted'] ?? '0');
$postableRej     = (string) ($data['postable_rejected'] ?? '0');
$qtyHold         = (string) ($data['qty_hold'] ?? '0');
$unitCode        = (string) ($ir['unit_code'] ?? 'PCS');
$officialExpDate = (string) ($data['expired_date'] ?? $data['default_expired_date'] ?? '');
$shelfLifeMonths = (int) ($data['shelf_life_months_snapshot'] ?? 6);
$officialExpFmt  = $officialExpDate !== '' ? date('d/m/Y', strtotime($officialExpDate)) : '-';

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$fmtTime = static function (?string $ts): string {
    if ($ts === null || trim($ts) === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB';
    } catch (Throwable) {
        return $ts;
    }
};

$formConfig = [
    'postUrl'              => site_url('warehouse/receipts/ir/' . (int) ($ir['id'] ?? 0) . '/post'),
    'irId'                 => (int) ($ir['id'] ?? 0),
    'holdResolutionId'     => $holdResId,
    'previewIrReceiptNo'   => (string) ($data['preview_ir_receipt_no'] ?? ''),
    'previewFgBatchNo'     => (string) ($data['preview_fg_batch_no'] ?? ''),
    'previewDefectBatchNo' => (string) ($data['preview_defect_batch_no'] ?? ''),
    'proNumber'            => (string) ($pro['pro_number'] ?? ''),
    'itemCode'             => (string) ($ir['item_code'] ?? ''),
    'itemName'             => (string) ($ir['item_name'] ?? ''),
    'unitCode'             => $unitCode,
    'postableAccepted'     => $postableAcc,
    'postableRejected'     => $postableRej,
    'defaultExpiredDate'   => (string) ($data['default_expired_date'] ?? ''),
    'soDistribution'       => $soDistribution,
    'i18n'                 => [
        'prioLabel'       => lang('Warehouse.receipts.modal_so_prio'),
        'previewEmpty'    => lang('Warehouse.receipts.js_ir_preview_empty'),
        'modalSoTitle'    => lang('Warehouse.receipts.js_modal_so_title'),
        'modalGood'       => lang('Warehouse.receipts.js_modal_good'),
        'modalEmpty'      => lang('Warehouse.receipts.js_modal_empty'),
        'accepted'        => lang('Warehouse.receipts.badge_accepted'),
        'rejected'        => lang('Warehouse.receipts.badge_rejected'),
        'dateReq'         => lang('Warehouse.receipts.js_ir_date_req'),
        'expReq'          => lang('Warehouse.receipts.js_ir_exp_req'),
        'confirmTitle'    => lang('Warehouse.receipts.js_ir_confirm_title'),
        'confirmMsg'      => lang('Warehouse.receipts.js_ir_confirm_msg'),
        'confirmOk'       => lang('Warehouse.receipts.js_ir_confirm_ok'),
        'postedSuccess'   => lang('Warehouse.receipts.js_ir_posted'),
        'fgLocReq'        => lang('Warehouse.validation.ir_location_required', ['wh' => 'WH-FG']),
        'defLocReq'       => lang('Warehouse.validation.ir_location_required', ['wh' => 'WH-DEFECT']),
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
    <h1 class="jfn-h1">
      <?= esc(lang('Warehouse.receipts.ir_form_heading', ['doc' => (string) ($data['preview_ir_receipt_no'] ?? '')])) ?>
    </h1>
    <span class="jfn-doc-pill jfn-doc-qc">Ref: <?= esc((string) ($ir['ir_number'] ?? '')) ?></span>
    <?php if ($isHoldPost): ?>
      <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></span>
    <?php endif; ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.receiving.back_to_list')) ?></a>
  </div>
</div>

<form id="irReceiptForm" novalidate>
  <!-- 2. Panel 1 — Informasi Dokumen & Hasil Inspeksi QC -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.receipts.ir_form_sec1_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc(lang('Warehouse.receipts.ir_form_sec1_title')) ?></span>
      </h2>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.ir_form_no')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc((string) ($data['preview_ir_receipt_no'] ?? '')) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receiving.badge_auto')) ?></span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputRefIr" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.ir_form_ref_ir')) ?></label>
        <input type="text" id="inputRefIr" class="form-control jfn-mono fw-medium" value="<?= esc((string) ($ir['ir_number'] ?? '')) ?>" readonly>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputIrReceiptDate" class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.receipts.ir_form_receipt_date')) ?></label>
        <input type="date" id="inputIrReceiptDate" name="receipt_date" class="form-control" value="<?= esc((string) ($data['default_receipt_date'] ?? todayWib())) ?>" required>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label"><?= esc(lang('Common.labels.product')) ?></div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc((string) ($ir['item_name'] ?? '')) ?>
          <span class="jfn-mono jfn-caption">(<?= esc((string) ($ir['item_code'] ?? '')) ?>)</span>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.ir_form_pro_total')) ?></div>
        <div class="jfn-kv-value fw-semibold">
          <span class="jfn-mono"><?= esc((string) ($pro['pro_number'] ?? '')) ?></span>
          &bull; <?= esc($fmtQty((string) ($ir['qty_inspected'] ?? '0'))) ?> <?= esc($unitCode) ?>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.ir_form_inspector')) ?></div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc((string) ($ir['inspector_name'] ?? '-')) ?> &bull; <?= esc($fmtTime($ir['inspected_at'] ?? null)) ?>
        </div>
      </div>
    </div>

    <?php $irParams = is_array($ir['parameters'] ?? null) ? $ir['parameters'] : []; ?>
    <?php if ($irParams !== []): ?>
      <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ($irParams as $p): ?>
          <?php
            $isPassed   = ($p['is_passed'] ?? false) === true || ($p['is_passed'] ?? '') === 't' || ($p['is_passed'] ?? '') === '1' || ($p['is_passed'] ?? 0) === 1;
            $paramLabel = (string) ($p['param_name'] ?? $p['param_code'] ?? 'Parameter QC');
            $resLabel   = trim((string) ($p['result_label'] ?? ''));
            $measured   = $p['measured_value'] ?? null;
            $unitLbl    = trim((string) ($p['unit_label'] ?? ''));
            if ($measured !== null && $measured !== '') {
                $valText = number_format((float) $measured, 2, ',', '.') . ($unitLbl !== '' ? ' ' . $unitLbl : '');
                if ($resLabel !== '') {
                    $valText .= ' (' . $resLabel . ')';
                }
            } else {
                $valText = $resLabel !== '' ? $resLabel : '-';
            }
          ?>
          <span class="jfn-chip <?= $isPassed ? 'jfn-chip-green' : 'jfn-chip-red' ?>">
            <?= esc($paramLabel) ?>: <?= esc($valText) ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($isHoldPost): ?>
      <div class="jfn-hold-callout">
        <span class="jfn-chip jfn-chip-blue flex-shrink-0"><?= esc(lang('Warehouse.receipts.ir_form_hold_res_badge')) ?></span>
        <div>
          <strong><?= esc(lang('Warehouse.receipts.ir_form_hold_res_msg', ['type' => ($holdRes['resolution_type'] ?? '') === 'RELEASE_ACCEPTED' ? lang('Warehouse.receipts.badge_release_accepted') : lang('Warehouse.receipts.badge_confirm_rejected')])) ?></strong>
          <?= esc((string) ($holdRes['notes'] ?? '-')) ?>
        </div>
      </div>
    <?php elseif (bccomp($qtyHold, '0.0000', 4) > 0): ?>
      <div class="jfn-hold-callout">
        <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receipts.ir_form_hold_quarantine', ['qty' => $fmtQty($qtyHold), 'unit' => $unitCode])) ?></span>
        <div>
          <strong><?= esc(lang('Warehouse.receipts.ir_form_hold_note_msg')) ?></strong>
          <?= esc((string) ($ir['hold_notes'] ?? '-')) ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- 3. MIDDLE CARD — Barang Bagus (Accepted -> WH-FG) -->
  <?php if (bccomp($postableAcc, '0.0000', 4) > 0): ?>
    <section class="jfn-card jfn-card-accent-green mb-3" aria-label="<?= esc(lang('Warehouse.receipts.ir_form_sec2_title'), 'attr') ?>">
      <div class="jfn-card-header">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc(lang('Warehouse.receipts.ir_form_sec2_title')) ?></span>
        </h2>
        <span class="jfn-chip jfn-chip-green">
          <?= esc(lang('Warehouse.receipts.ir_form_total_in', ['acc' => $fmtQty($postableAcc), 'target' => $fmtQty((string) ($pro['qty_target'] ?? $postableAcc)), 'unit' => $unitCode])) ?>
        </span>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-6">
          <label for="inputIrExpiredDate" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.ir_form_exp_pack')) ?></label>
          <div class="jfn-locked-field">
            <div class="jfn-locked-field-left">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
              </svg>
              <span class="jfn-mono fw-semibold text-truncate"><?= esc($officialExpFmt) ?></span>
            </div>
            <span class="jfn-chip jfn-chip-blue flex-shrink-0"><?= esc(lang('Warehouse.receipts.ir_form_exp_locked_badge')) ?></span>
          </div>
          <input type="hidden" id="inputIrExpiredDate" name="expired_date" value="<?= esc($officialExpDate) ?>" readonly>
          <div class="jfn-caption mt-1">
            <?= esc(lang('Warehouse.receipts.ir_form_exp_locked_hint')) ?>
            (<?= esc(lang('Warehouse.receipts.ir_form_exp_source', ['months' => $shelfLifeMonths])) ?>)
          </div>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.ir_form_batch_fg')) ?></label>
          <div class="jfn-locked-field">
            <div class="jfn-locked-field-left">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
              </svg>
              <span class="jfn-mono fw-semibold text-truncate"><?= esc((string) ($data['preview_fg_batch_no'] ?? '')) ?></span>
            </div>
            <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receiving.badge_auto')) ?></span>
          </div>
        </div>
      </div>

      <?php if (count($soDistribution) > 1): ?>
        <div class="jfn-note-strip mb-3">
          <span>
            PRO Konsolidasi: distribusi stok WH-FG otomatis mengikuti urutan <code>priority_order</code> (FIFO SO: #1 didahulukan sebesar <code>qty_allocated - qty_fulfilled</code>) sehingga setiap baris terkunci pada <code>sales_order_id</code>.
          </span>
        </div>
      <?php endif; ?>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_prio')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_so_cust')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.ir_form_col_target')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.col_in_wh_fg')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_fulfill')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_rack_fg')) ?></th>
              <th class="text-end"><?= esc(lang('Warehouse.receipts.ir_form_col_so_items')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($soDistribution as $idx => $dist): ?>
              <?php
              $soId       = (int) $dist['sales_order_id'];
              $prio       = (int) $dist['priority_order'];
              $statusType = (string) $dist['fulfillment_status'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <span class="jfn-prio-badge <?= $idx === 0 ? 'is-first' : '' ?>">#<?= $prio ?></span>
                </td>
                <td>
                  <div class="jfn-doc-pill jfn-doc-so"><?= esc((string) $dist['so_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc((string) $dist['customer_name']) ?></div>
                </td>
                <td class="jfn-num"><?= esc($fmtQty((string) $dist['qty_open_before'])) ?></td>
                <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty((string) $dist['qty_received'])) ?></td>
                <td class="jfn-nowrap fw-semibold"><?= esc($unitCode) ?></td>
                <td class="jfn-nowrap">
                  <?php if ($statusType === 'FULL'): ?>
                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.ir_form_status_full')) ?></span>
                  <?php elseif ($statusType === 'PARTIAL'): ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.ir_form_status_partial', ['qty' => $fmtQty((string) $dist['qty_remaining_after'])])) ?></span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.receipts.ir_form_status_wait_pro')) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (bccomp((string) $dist['qty_received'], '0.0000', 4) > 0): ?>
                    <select class="form-select form-select-sm jfn-mono js-fg-loc-select"
                            data-so-id="<?= $soId ?>"
                            aria-label="<?= esc(lang('Warehouse.receipts.ir_form_col_rack_fg') . ' ' . (string) $dist['so_number'], 'attr') ?>"
                            required>
                      <?php foreach ($fgLocs as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" data-code="<?= esc((string) $loc['code']) ?>">
                          <?= esc((string) $loc['code']) ?> &mdash; <?= esc((string) $loc['name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <span class="text-secondary">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <button type="button"
                          class="btn-jfn-secondary btn-jfn-sm js-btn-so-detail"
                          data-so-id="<?= $soId ?>">
                    <?= esc(lang('Warehouse.receipts.ir_form_btn_view_so')) ?>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php else: ?>
    <!-- Still display locked official expired_date when posting only Rejected -->
    <section class="jfn-card mb-3">
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label for="inputIrExpiredDateReject" class="form-label jfn-label"><?= esc(lang('Warehouse.receipts.ir_form_exp_reject')) ?></label>
          <div class="jfn-locked-field">
            <div class="jfn-locked-field-left">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
              </svg>
              <span class="jfn-mono fw-semibold text-truncate"><?= esc($officialExpFmt) ?></span>
            </div>
            <span class="jfn-chip jfn-chip-blue flex-shrink-0"><?= esc(lang('Warehouse.receipts.ir_form_exp_locked_badge')) ?></span>
          </div>
          <input type="hidden" id="inputIrExpiredDateReject" name="expired_date" value="<?= esc($officialExpDate) ?>" readonly>
          <div class="jfn-caption mt-1">
            <?= esc(lang('Warehouse.receipts.ir_form_exp_locked_hint')) ?>
            (<?= esc(lang('Warehouse.receipts.ir_form_exp_source', ['months' => $shelfLifeMonths])) ?>)
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <!-- 4. LOWER CARD — Barang Cacat Produksi (Rejected -> WH-DEFECT) -->
  <?php if (bccomp($postableRej, '0.0000', 4) > 0): ?>
    <section class="jfn-card jfn-card-accent-red mb-3" aria-label="<?= esc(lang('Warehouse.receipts.ir_form_defect_title'), 'attr') ?>">
      <div class="jfn-card-header">
        <h2 class="jfn-h3"><?= esc(lang('Warehouse.receipts.ir_form_defect_title')) ?></h2>
        <span class="jfn-chip jfn-chip-red"><?= esc(lang('Common.labels.total')) ?>: <?= esc($fmtQty($postableRej)) ?> <?= esc($unitCode) ?></span>
      </div>

      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_so_disp')) ?></th>
              <th class="jfn-num"><?= esc(lang('Warehouse.receipts.ir_form_col_qty_rej')) ?></th>
              <th><?= esc(lang('Common.labels.unit')) ?></th>
              <th><?= esc(lang('Common.labels.warehouse')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_rack_def')) ?></th>
              <th><?= esc(lang('Warehouse.receipts.ir_form_col_batch_rej')) ?></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <div class="d-flex flex-wrap align-items-center gap-2">
                  <span class="jfn-chip jfn-chip-gray">sales_order_id = NULL</span>
                  <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.ir_form_defect_disp')) ?></span>
                </div>
              </td>
              <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty($postableRej)) ?></td>
              <td class="jfn-nowrap fw-semibold"><?= esc($unitCode) ?></td>
              <td class="jfn-mono jfn-nowrap">WH-DEFECT</td>
              <td>
                <select id="selectDefectLocation" name="defect_location_id" class="form-select form-select-sm jfn-mono" aria-label="<?= esc(lang('Warehouse.receipts.ir_form_col_rack_def'), 'attr') ?>" required>
                  <?php foreach ($defLocs as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" data-code="<?= esc((string) $loc['code']) ?>">
                      <?= esc((string) $loc['code']) ?> &mdash; <?= esc((string) $loc['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td class="jfn-nowrap">
                <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($data['preview_defect_batch_no'] ?? '')) ?></span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <?php if (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
        <div class="jfn-hold-callout">
          <span><?= esc(lang('Warehouse.receipts.ir_form_hold_stay_note', ['qty' => $fmtQty($qtyHold), 'unit' => $unitCode])) ?></span>
        </div>
      <?php endif; ?>
    </section>
  <?php elseif (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
    <div class="jfn-hold-callout mb-3">
      <span><?= esc(lang('Warehouse.receipts.ir_form_hold_stay_note', ['qty' => $fmtQty($qtyHold), 'unit' => $unitCode])) ?></span>
    </div>
  <?php endif; ?>

  <!-- 5. BOTTOM CARD — Pratinjau Mutasi Stok -->
  <section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receipts.ir_form_sec3_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span><?= esc(lang('Warehouse.receipts.ir_form_sec3_title')) ?></span>
        </h2>
        <div class="jfn-caption"><?= esc(lang('Warehouse.receipts.ir_form_sec3_subtitle')) ?></div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
            <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
            <th><?= esc(lang('Warehouse.receipts.col_so')) ?></th>
            <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
          </tr>
        </thead>
        <tbody id="irMutationPreviewBody"></tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
      <button type="submit" id="btnPostIrReceipt" class="btn-jfn-primary ux-minh-46px ux-p-0-24px">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="20 6 9 17 4 12"/>
        </svg>
        <span><?= esc(lang('Warehouse.receipts.ir_form_btn_submit')) ?></span>
      </button>
    </div>
  </section>
</form>

<!-- Modal: Lihat Barang SO -->
<div class="modal fade" id="modalSoDetail" tabindex="-1" aria-labelledby="modalSoTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h2 class="modal-title jfn-h3" id="modalSoTitle"><?= esc(lang('Warehouse.receipts.modal_so_title')) ?></h2>
          <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <span class="jfn-caption" id="modalSoSubtitle">-</span>
            <span class="jfn-prio-badge is-first" id="modalSoPrio"><?= esc(lang('Warehouse.receipts.modal_so_prio', ['prio' => 1])) ?></span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
      </div>
      <div class="modal-body d-flex flex-column gap-3">
        <div class="jfn-modal-metric-strip">
          <div class="row g-2">
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.modal_so_order')) ?></div>
              <div class="jfn-kv-value fw-semibold" id="modalMetricOrder">-</div>
            </div>
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.modal_so_alloc')) ?></div>
              <div class="jfn-kv-value fw-semibold" id="modalMetricAlloc">-</div>
            </div>
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.modal_so_fulfill')) ?></div>
              <div class="jfn-kv-value fw-semibold" id="modalMetricFulfill">-</div>
            </div>
          </div>
        </div>

        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th><?= esc(lang('Warehouse.receipts.modal_so_col_item')) ?></th>
                <th><?= esc(lang('Common.labels.category')) ?></th>
                <th class="jfn-num"><?= esc(lang('Warehouse.receipts.modal_so_col_qty_ord')) ?></th>
                <th class="jfn-num"><?= esc(lang('Warehouse.receipts.modal_so_col_qty_in')) ?></th>
                <th><?= esc(lang('Common.labels.unit')) ?></th>
                <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
                <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
              </tr>
            </thead>
            <tbody id="modalSoTableBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-primary" data-bs-dismiss="modal"><?= esc(lang('Common.actions.close')) ?></button>
      </div>
    </div>
  </div>
</div>

<script type="application/json" id="irFormConfig"><?= json_encode($formConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receipts.js') ?>"></script>
<?= $this->endSection() ?>
