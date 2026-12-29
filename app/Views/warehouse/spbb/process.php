<?php
/**
 * Proses & Posting SPBB FEFO (AWAL dan LANJUTAN, Domain D2 / UC-16)
 * Lokasi: app/Views/warehouse/spbb/process.php
 */

$spbb            = $data['spbb'] ?? [];
$wo              = $data['wo'] ?? [];
$itemGroups      = $data['item_groups'] ?? [];
$whProdLocations = $data['wh_prod_locations'] ?? [];
$todayDate       = (string) ($data['today_date'] ?? todayWib());

$spbbId     = (int) ($spbb['id'] ?? 0);
$spbbNumber = (string) ($spbb['spbb_number'] ?? '');
$spbbType   = (string) ($spbb['spbb_type'] ?? 'AWAL');
$isAwal     = $spbbType === 'AWAL';
$isLanjutan = $spbbType === 'LANJUTAN';

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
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

$headerTitle = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.process_heading_lanjutan', ['doc' => $spbbNumber]),
    default    => lang('Warehouse.spbb.process_heading_awal', ['doc' => $spbbNumber]),
};

$badgeClass = match ($spbbType) {
    'LANJUTAN' => 'jfn-chip-amber',
    default    => 'jfn-chip jfn-doc-ret',
};

$badgeLabel = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.badge_lanjutan'),
    default    => lang('Warehouse.spbb.badge_awal'),
};

$typeInputLabel = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.type_lanjutan'),
    default    => lang('Warehouse.spbb.type_awal'),
};

$topCardTitle = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.proc_sec1_lanjutan'),
    default    => lang('Warehouse.spbb.proc_sec1_awal'),
};

$midCardTitle = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.proc_sec2_lanjutan'),
    default    => lang('Warehouse.spbb.proc_sec2_awal'),
};

$submitLabel = match ($spbbType) {
    'LANJUTAN' => lang('Warehouse.spbb.btn_submit_lanjutan'),
    default    => lang('Warehouse.spbb.btn_submit_awal'),
};

$processConfig = [
    'postUrl'         => site_url("warehouse/spbb/{$spbbId}/post"),
    'spbbId'          => $spbbId,
    'spbbNumber'      => $spbbNumber,
    'spbbType'        => $spbbType,
    'whProdLocations' => $whProdLocations,
    'i18n'            => [
        'fulfilled'      => lang('Warehouse.spbb.status_fulfilled'),
        'fulfilledSplit' => lang('Warehouse.spbb.status_fulfilled_split'),
        'shortQty'       => lang('Warehouse.spbb.js_short_qty'),
        'excessQty'      => lang('Warehouse.spbb.js_excess_qty'),
        'previewEmpty'   => lang('Warehouse.spbb.preview_empty'),
        'qtyExceed'      => lang('Warehouse.spbb.js_qty_exceed'),
        'minOneAlloc'    => lang('Warehouse.spbb.js_min_one_alloc'),
        'qtyMismatch'    => lang('Warehouse.spbb.js_qty_mismatch'),
        'confirmTitle'   => lang('Warehouse.spbb.js_confirm_title'),
        'confirmMsgProd' => lang('Warehouse.spbb.js_confirm_msg_prod'),
        'confirmMsgQc'   => lang('Warehouse.spbb.js_confirm_msg_qc'),
        'confirmOk'      => lang('Warehouse.spbb.js_confirm_ok'),
        'confirmCancel'  => lang('Warehouse.spbb.js_confirm_cancel'),
        'submitting'     => lang('Warehouse.spbb.btn_submitting'),
        'postedSuccess'  => lang('Warehouse.spbb.js_posted_success'),
        'postingDateReq' => lang('Warehouse.validation.spbb_posting_date_invalid'),
        'qtyDiscrete'    => lang('Warehouse.validation.qty_discrete_integer', ['unit' => '{unit}']),
        'qtyMaxPrec'     => lang('Warehouse.validation.qty_max_precision'),
        'notesMax'       => lang('Warehouse.validation.spbb_posting_notes_max', ['max' => 255]),
        'destLocReq'     => lang('Warehouse.validation.spbb_dst_loc_wh_prod'),
    ],
    'items'           => array_map(static function (array $ig): array {
        return [
            'item_id'                  => $ig['item_id'],
            'item_code'                => $ig['item_code'],
            'item_name'                => $ig['item_name'],
            'unit_code'                => $ig['unit_code'],
            'qty_requested'            => $ig['qty_requested'],
            'default_dest_location_id' => $ig['default_dest_location_id'],
        ];
    }, $itemGroups),
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-spbb.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc($headerTitle) ?></h1>
    <span class="jfn-chip <?= esc($badgeClass) ?>"><?= esc($badgeLabel) ?></span>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/spbb') ?>" class="btn-jfn-secondary">
      <?= esc(lang('Warehouse.spbb.back_to_list')) ?>
    </a>
  </div>
</div>

<?php if (! empty($data['all_sufficient']) === false): ?>
  <div class="jfn-alert jfn-alert-warning" role="alert">
    <span>
      <strong><?= esc(lang('Warehouse.spbb.warn_insufficient_title')) ?></strong> <?= esc(lang('Warehouse.spbb.warn_insufficient_desc')) ?>
    </span>
  </div>
<?php endif; ?>

<form id="spbbProcessForm" novalidate>
  <!-- 2. Panel 1 — Informasi Dokumen / Referensi -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc($topCardTitle, 'attr') ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc($topCardTitle) ?></span>
      </h2>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.field_spbb_no')) ?></label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc($spbbNumber) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0"><?= esc(lang('Warehouse.receiving.badge_auto')) ?></span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="spbbTypeInput" class="form-label jfn-label"><?= esc(lang('Warehouse.spbb.col_type_full')) ?></label>
        <input type="text" id="spbbTypeInput" class="form-control fw-medium" value="<?= esc($typeInputLabel) ?>" readonly>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputPostingDate" class="form-label jfn-label jfn-required"><?= esc(lang('Warehouse.spbb.field_posting_date')) ?></label>
        <input type="date" id="inputPostingDate" name="posting_date" class="form-control" value="<?= esc($todayDate) ?>" required>
      </div>
    </div>

    <div class="row g-3">
      <?php if ($isLanjutan): ?>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_parent_spbb')) ?></div>
          <div class="jfn-kv-value">
            <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></span>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_pro_wo')) ?></div>
          <div class="jfn-kv-value jfn-mono fw-semibold">
            <?= esc($wo['pro_number'] . ' • WO-' . $wo['wo_type']) ?>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_requester')) ?></div>
          <div class="jfn-kv-value fw-semibold"><?= esc((string) ($spbb['requested_by_name'] ?? '-')) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_wh_flow')) ?></div>
          <div class="jfn-kv-value fw-semibold">WH-RM &rarr; WH-PROD</div>
        </div>
      <?php else: ?>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_pro_no')) ?></div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($wo['pro_number']) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_wo_no')) ?></div>
          <div class="jfn-kv-value fw-semibold">
            <span class="jfn-mono"><?= esc($wo['wo_number']) ?></span> &bull; <?= esc($wo['wo_type'] . ' ' . $wo['level_name']) ?>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.field_target_product')) ?></div>
          <div class="jfn-kv-value fw-semibold">
            <?= esc($wo['fg_name']) ?> &bull; <?= esc(number_format((float) $wo['pro_qty_target'], 0, ',', '.')) ?> PCS
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label"><?= esc(lang('Warehouse.spbb.col_wh_flow')) ?></div>
          <div class="jfn-kv-value fw-semibold">WH-RM &rarr; WH-PROD</div>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($isLanjutan): ?>
      <div class="jfn-spbb-reason-box mt-3">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" class="ux-stroke-muted flex-shrink-0 mt-1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <div>
          <strong><?= esc(lang('Warehouse.spbb.field_shortage_reason')) ?></strong> <?= esc((string) ($spbb['request_notes'] ?? '-')) ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- 3. Panel 2 - Alokasi Batch FEFO -->
  <section class="jfn-card mb-3" aria-label="<?= esc($midCardTitle, 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc($midCardTitle) ?></span>
        </h2>
        <div class="jfn-caption">
          <?= esc(lang('Warehouse.spbb.proc_sec2_note')) ?>
        </div>
      </div>
    </div>

      <!-- AWAL / LANJUTAN Grouped Item Tables -->
      <div class="d-flex flex-column gap-4">
        <?php foreach ($itemGroups as $ig): ?>
          <?php
          $fefo    = $ig['fefo'];
          $batches = $fefo['batches'] ?? [];
          $statusText = lang('Warehouse.spbb.status_fulfilled');
          $statusChip = 'jfn-chip-green';
          if (! $fefo['is_sufficient']) {
              $statusText = lang('Warehouse.spbb.status_short_qty', ['qty' => $fmtQty($fefo['shortage_qty']), 'unit' => $ig['unit_code']]);
              $statusChip = 'jfn-chip-red';
          } elseif ($fefo['is_split_batch']) {
              $statusText = lang('Warehouse.spbb.status_fulfilled_split', ['count' => (int) $fefo['allocated_batch_count']]);
              $statusChip = 'jfn-chip-green';
          }
          ?>
          <div class="js-spbb-item-group"
               data-item-id="<?= (int) $ig['item_id'] ?>"
               data-item-code="<?= esc($ig['item_code']) ?>"
               data-item-name="<?= esc($ig['item_name']) ?>"
               data-unit-code="<?= esc($ig['unit_code']) ?>"
               data-qty-requested="<?= esc($ig['qty_requested']) ?>">
            <div class="jfn-spbb-item-bar">
              <div class="d-flex flex-wrap align-items-center gap-3">
                <span class="fw-semibold"><?= esc($ig['item_code'] . ' • ' . $ig['item_name']) ?></span>
                <span class="jfn-caption">
                  <?= esc(lang('Warehouse.spbb.label_requested')) ?> <strong class="text-dark jfn-mono"><?= esc($fmtQty($ig['qty_requested']) . ' ' . $ig['unit_code']) ?></strong>
                </span>
              </div>

              <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="destLocItem<?= (int) $ig['item_id'] ?>" class="jfn-caption fw-semibold mb-0"><?= esc(lang('Warehouse.spbb.label_destination')) ?></label>
                <select id="destLocItem<?= (int) $ig['item_id'] ?>"
                        class="form-select form-select-sm js-spbb-dest-select ux-w-auto ux-minw-230px"
                        
                        data-jfn-native="true"
                        data-item-id="<?= (int) $ig['item_id'] ?>"
                        required>
                  <?php foreach ($whProdLocations as $wloc): ?>
                    <option value="<?= (int) $wloc['id'] ?>"
                            data-code="<?= esc($wloc['code']) ?>"
                            <?= (int) $wloc['id'] === (int) ($ig['default_dest_location_id'] ?? 0) ? 'selected' : '' ?>>
                      <?= esc($wloc['code'] . ' • ' . $wloc['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>

                <span class="jfn-chip <?= esc($statusChip) ?> js-spbb-item-status"><?= esc($statusText) ?></span>
                <?php if (! $fefo['is_sufficient']): ?>
                  <a class="btn-jfn-danger-outline btn-jfn-sm" href="<?= site_url('warehouse/receiving/create?item_id=' . (int) $ig['item_id'] . '&qty=' . urlencode((string) $fefo['shortage_qty'])) ?>"><?= esc(lang('Warehouse.spbb.restock_btn')) ?></a>
                <?php endif; ?>
              </div>
            </div>

            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
                    <th><?= esc(lang('Warehouse.spbb.col_src_loc')) ?></th>
                    <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
                    <th><?= esc(lang('Warehouse.spbb.col_age_status')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_avail_bal')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_qty_out')) ?></th>
                    <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($batches === []): ?>
                    <tr class="jfn-spbb-expired-row">
                      <td colspan="7" class="text-center py-3 jfn-caption">
                        <?= esc(lang('Warehouse.spbb.no_batch_avail')) ?>
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($batches as $batch): ?>
                      <?php
                      $isExp      = ! empty($batch['is_expired']);
                      $isDiscrete = \App\Modules\D2\Support\D2ValidationHelper::isDiscreteUnit((string) ($ig['unit_code'] ?? ''));
                      $recClean   = rtrim(rtrim((string) ($batch['recommended_qty'] ?? '0'), '0'), '.');
                      if ($recClean === '') {
                          $recClean = '0';
                      }
                      $badgeChip = $isExp
                          ? 'jfn-chip-red'
                          : ($batch['age_status'] === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green');
                      ?>
                      <tr class="<?= $isExp ? 'jfn-spbb-expired-row' : '' ?> js-spbb-alloc-row"
                          data-item-id="<?= (int) $ig['item_id'] ?>"
                          data-item-code="<?= esc($ig['item_code']) ?>"
                          data-item-name="<?= esc($ig['item_name']) ?>"
                          data-unit-code="<?= esc($ig['unit_code']) ?>"
                          data-discrete="<?= $isDiscrete ? '1' : '0' ?>"
                          data-qty-requested="<?= esc($ig['qty_requested']) ?>"
                          data-batch-id="<?= (int) $batch['batch_id'] ?>"
                          data-batch-number="<?= esc($batch['batch_number']) ?>"
                          data-location-id="<?= (int) $batch['location_id'] ?>"
                          data-location-code="<?= esc($batch['location_code']) ?>"
                          data-qty-on-hand="<?= esc($batch['qty_on_hand']) ?>"
                          data-expired="<?= $isExp ? '1' : '0' ?>">
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($batch['batch_number']) ?></td>
                        <td class="jfn-nowrap jfn-mono"><?= esc($batch['location_code']) ?></td>
                        <td class="jfn-nowrap"><?= esc($fmtDate($batch['expired_date'])) ?></td>
                        <td class="jfn-nowrap">
                          <span class="jfn-chip <?= esc($badgeChip) ?>"><?= esc($batch['status_badge']) ?></span>
                        </td>
                        <td class="jfn-num fw-semibold"><?= esc($fmtQty($batch['qty_on_hand'])) ?></td>
                        <td class="jfn-num">
                          <?php if ($isExp): ?>
                            <input type="text"
                                   class="form-control form-control-sm jfn-spbb-qty-input"
                                   value="0"
                                   disabled
                                   aria-label="Kuantitas Keluar <?= esc($batch['batch_number']) ?>">
                          <?php else: ?>
                            <input type="number"
                                   step="<?= $isDiscrete ? '1' : '0.01' ?>"
                                   min="0"
                                   max="<?= esc($batch['qty_on_hand']) ?>"
                                   inputmode="<?= $isDiscrete ? 'numeric' : 'decimal' ?>"
                                   data-discrete="<?= $isDiscrete ? '1' : '0' ?>"
                                   class="form-control form-control-sm jfn-spbb-qty-input js-spbb-qty-input"
                                   value="<?= esc($recClean) ?>"
                                   aria-label="Kuantitas Keluar <?= esc($batch['batch_number']) ?>">
                          <?php endif; ?>
                        </td>
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($ig['unit_code']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
  </section>

  <!-- 4. Panel 3 - Pratinjau Mutasi Stok Live -->
  <section class="jfn-card" aria-label="<?= esc(lang('Warehouse.spbb.proc_sec3_title'), 'attr') ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span><?= esc(lang('Warehouse.spbb.proc_sec3_title')) ?></span>
        </h2>
        <div class="jfn-caption">
          <?= esc(lang('Warehouse.spbb.proc_sec3_subtitle')) ?>
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
            <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
            <th><?= esc(lang('Common.labels.item')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th><?= esc(lang('Warehouse.spbb.col_unit')) ?></th>
          </tr>
        </thead>
        <tbody id="spbbMutationPreviewBody">
          <tr>
            <td colspan="6" class="text-center py-3 jfn-caption"><?= esc(lang('Warehouse.spbb.preview_loading')) ?></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/spbb') ?>" class="btn-jfn-secondary"><?= esc(lang('Common.actions.cancel')) ?></a>
      <button type="submit" class="btn-jfn-primary ux-minh-46px ux-p-0-24px" id="btnSubmitSpbb">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        <span><?= esc($submitLabel) ?></span>
      </button>
    </div>
  </section>
</form>

<script type="application/json" id="spbbProcessConfig"><?= json_encode($processConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-spbb.js') ?>"></script>
<?= $this->endSection() ?>
