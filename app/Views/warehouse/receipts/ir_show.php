<?php
/**
 * Detail Dokumen IR Receipt Posted (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/ir_show.php
 */

$receipt     = $detail['receipt'] ?? [];
$items       = $detail['items'] ?? [];
$holdReceipt = $detail['hold_receipt'] ?? null;

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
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

$fmtDateTime = static function (?string $ts): string {
    if ($ts === null || trim($ts) === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB';
    } catch (Throwable) {
        return $ts;
    }
};

$isHoldPost = ! empty($receipt['hold_resolution_id']);
$qtyHold    = (string) ($receipt['qty_hold'] ?? '0');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receipts.ir_show_title', ['doc' => (string) ($receipt['ir_receipt_number'] ?? '')])) ?></h1>
    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.badge_completed')) ?></span>
    <?php if ($isHoldPost): ?>
      <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receipts.filter_hold_res')) ?></span>
    <?php endif; ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/stock-card') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.receipts.ir_show_btn_stock_card')) ?></a>
    <a href="<?= site_url('warehouse/receipts?tab=ir_history') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.spbb.back_btn')) ?></a>
  </div>
</div>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. TOP CARD — Informasi Dokumen & Hasil QC -->
<section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.receipts.ir_show_info_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.receipts.ir_show_info_title')) ?></h2>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.ir_form_no')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($receipt['ir_receipt_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Ref IR &amp; PRO</div>
      <div class="jfn-kv-value jfn-mono fw-semibold">
        <?= esc((string) ($receipt['ir_number'] ?? '')) ?> &bull; <?= esc((string) ($receipt['pro_number'] ?? '')) ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.ir_show_type_label')) ?></div>
      <div class="jfn-kv-value fw-semibold">
        <?= $isHoldPost
            ? esc(($receipt['resolution_type'] ?? '') === 'RELEASE_ACCEPTED' ? lang('Warehouse.receipts.ir_show_type_hold_rel') : lang('Warehouse.receipts.ir_show_type_hold_rej'))
            : esc(lang('Warehouse.receipts.ir_show_type_initial')) ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.show_date_actor')) ?></div>
      <div class="jfn-kv-value fw-semibold">
        <?= esc($fmtDate((string) ($receipt['receipt_date'] ?? ''))) ?> &bull; <?= esc((string) ($receipt['posted_by_name'] ?? '-')) ?>
      </div>
    </div>
    <?php if (! empty($receipt['batch_number']) || ! empty($receipt['pro_expired_date'])): ?>
      <div class="col-12">
        <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.ir_show_batch_exp')) ?></div>
        <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
          <?php if (! empty($receipt['batch_number'])): ?>
            <span class="jfn-doc-pill jfn-doc-batch"><?= esc((string) $receipt['batch_number']) ?></span>
          <?php endif; ?>
          <?php if (! empty($receipt['pro_expired_date'])): ?>
            <span class="jfn-chip jfn-chip-blue jfn-mono fw-semibold">
              <?= esc($fmtDate((string) $receipt['pro_expired_date'])) ?>
            </span>
            <span class="jfn-caption">
              <?= esc(lang('Warehouse.receipts.ir_form_exp_locked_badge')) ?>
              (<?= esc(lang('Warehouse.receipts.ir_form_exp_source', ['months' => (int) ($receipt['shelf_life_months_snapshot'] ?? 6)])) ?>)
            </span>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <?php $receiptParams = is_array($receipt['parameters'] ?? null) ? $receipt['parameters'] : []; ?>
    <div class="d-flex flex-wrap gap-2">
      <?php if ($receiptParams !== []): ?>
        <?php foreach ($receiptParams as $p): ?>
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
      <?php else: ?>
        <span class="jfn-caption text-muted"><?= esc(lang('Warehouse.receipts.ir_show_no_params')) ?></span>
      <?php endif; ?>
    </div>
    <span class="jfn-caption">Inspector: <strong class="text-dark"><?= esc((string) ($receipt['inspector_name'] ?? '-')) ?></strong></span>
  </div>

  <?php if (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
    <div class="jfn-hold-callout">
      <span>
        <strong><?= esc(lang('Warehouse.receipts.ir_show_hold_note', ['qty' => $fmtQty($qtyHold), 'unit' => (string) ($receipt['unit_code'] ?? 'PCS')])) ?></strong>
        <?= esc((string) ($receipt['hold_notes'] ?? '-')) ?>
      </span>
    </div>
  <?php elseif ($isHoldPost && ! empty($receipt['resolution_notes'])): ?>
    <div class="jfn-hold-callout">
      <span>
        <strong><?= esc(lang('Warehouse.receipts.ir_show_hold_res_note', ['time' => $fmtDateTime($receipt['resolved_at'] ?? null)])) ?></strong>
        <?= esc((string) $receipt['resolution_notes']) ?>
      </span>
    </div>
  <?php endif; ?>
</section>

<!-- 3. MAIN CARD — Rincian Barang Masuk Gudang -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receipts.ir_show_items_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.receipts.ir_show_items_title')) ?></h2>
  </div>

  <div class="jfn-table-wrap mb-3">
    <table class="jfn-table">
      <thead>
        <tr>
          <th><?= esc(lang('Warehouse.receipts.ir_show_col_qc_cat')) ?></th>
          <th><?= esc(lang('Warehouse.receipts.ir_show_col_fg')) ?></th>
          <th><?= esc(lang('Warehouse.spbb.col_wh_loc')) ?></th>
          <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
          <th><?= esc(lang('Warehouse.receipts.col_so')) ?></th>
          <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
          <th><?= esc(lang('Common.labels.unit')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <?php $isAccepted = ($item['qc_category'] ?? '') === 'ACCEPTED'; ?>
          <tr>
            <td class="jfn-nowrap">
              <?php if ($isAccepted): ?>
                <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.badge_accepted')) ?></span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-red"><?= esc(lang('Warehouse.receipts.badge_rejected')) ?></span>
              <?php endif; ?>
            </td>
            <td class="fw-medium">
              <?= esc((string) $item['item_name']) ?>
              <div class="jfn-mono jfn-caption"><?= esc((string) $item['item_code']) ?></div>
            </td>
            <td class="jfn-mono jfn-nowrap">
              <?= esc((string) $item['warehouse_code']) ?> / <?= esc((string) $item['location_code']) ?>
            </td>
            <td class="jfn-nowrap">
              <div class="jfn-mono fw-semibold"><?= esc((string) $item['batch_number']) ?></div>
              <?php if (! $isAccepted): ?>
                <span class="jfn-chip <?= ($item['reject_disposition'] ?? '') === 'SIAP_JUAL_REJECT' ? 'jfn-chip-amber' : 'jfn-chip-gray' ?> mt-1">
                  <?= esc((string) ($item['reject_disposition'] ?? 'NONE')) ?>
                </span>
              <?php endif; ?>
            </td>
            <td class="jfn-nowrap">
              <?php if (! empty($item['so_number'])): ?>
                <span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $item['so_number']) ?></span>
              <?php else: ?>
                <span class="text-secondary">&mdash;</span>
              <?php endif; ?>
            </td>
            <td class="jfn-nowrap"><?= esc($fmtDate((string) $item['expired_date'])) ?></td>
            <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty((string) $item['qty_received'])) ?></td>
            <td class="jfn-num text-secondary">0,00</td>
            <td class="jfn-nowrap fw-semibold"><?= esc((string) ($item['unit_code'] ?? 'PCS')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
    <div class="jfn-hold-callout">
      <?php if ($holdReceipt !== null): ?>
        <span>
          <?= esc(lang('Warehouse.receipts.ir_show_hold_resolved', ['qty' => $fmtQty($qtyHold), 'unit' => (string) ($receipt['unit_code'] ?? 'PCS')])) ?>
          <a href="<?= site_url('warehouse/receipts/ir/' . (int) $holdReceipt['id']) ?>" class="fw-semibold jfn-mono">
            <?= esc((string) $holdReceipt['ir_receipt_number']) ?>
          </a>.
        </span>
      <?php else: ?>
        <span>
          <?= esc(lang('Warehouse.receipts.ir_show_hold_pending', ['qty' => $fmtQty($qtyHold), 'unit' => (string) ($receipt['unit_code'] ?? 'PCS')])) ?>
        </span>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>
