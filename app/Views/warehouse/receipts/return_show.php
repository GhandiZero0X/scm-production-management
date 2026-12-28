<?php
/**
 * Detail Dokumen Return Receipt Posted (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/return_show.php
 */

$receipt      = $detail['receipt'] ?? [];
$items        = $detail['items'] ?? [];
$claimSummary = $detail['claim_summary'] ?? [];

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

$fmtTime = static function (?string $ts): string {
    if ($ts === null || trim($ts) === '') {
        return '';
    }
    try {
        return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('H:i');
    } catch (Throwable) {
        return '';
    }
};

$retStatus     = (string) ($receipt['return_status'] ?? '');
$isCompleted   = $retStatus === 'Completed';
$dateLabel     = $fmtDate((string) ($receipt['receipt_date'] ?? ''));
$timeLabel     = $fmtTime((string) ($receipt['created_at'] ?? ''));
$totalClaim    = (string) ($claimSummary['total_base'] ?? '0');
$baseUnitLabel = (string) ($claimSummary['base_unit_code'] ?? 'PCS');
$hasSoConv     = ! empty($claimSummary['has_so_conversion']);
$soUnitCode    = (string) ($claimSummary['so_unit_code'] ?? '');
$soEquivQty    = (string) ($claimSummary['so_equiv_qty'] ?? '0');
$soFactor      = (string) ($claimSummary['so_conversion_factor'] ?? '1');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receipts.return_show_title', ['doc' => (string) ($receipt['rr_number'] ?? '')])) ?></h1>
    <?php if ($isCompleted): ?>
      <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.badge_completed')) ?></span>
    <?php else: ?>
      <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.badge_replacement_prog')) ?></span>
    <?php endif; ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receipts?tab=return_history') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.spbb.back_btn')) ?></a>
  </div>
</div>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. TOP FULL-WIDTH CARD — Informasi Penerimaan Retur -->
<section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.receipts.return_show_info_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.receipts.return_show_info_title')) ?></h2>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.return_form_rr_no')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($receipt['rr_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.return_show_ref_ret_do')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold">
        <?= esc((string) ($receipt['return_number'] ?? '')) ?> &bull; <?= esc((string) ($receipt['do_number'] ?? '-')) ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receipts.col_customer')) ?></div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($receipt['customer_name'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.show_date_actor')) ?></div>
      <div class="jfn-kv-value fw-semibold">
        <?= esc($dateLabel . ($timeLabel !== '' ? ' ' . $timeLabel : '')) ?> &bull; <?= esc((string) ($receipt['posted_by_name'] ?? '-')) ?>
      </div>
    </div>
  </div>

  <div class="jfn-ref-strip mb-2">
    <span class="jfn-caption">
      <?= esc(lang('Warehouse.receipts.return_show_phys_note')) ?> <span class="text-dark"><?= esc((string) ($receipt['notes'] ?? lang('Warehouse.receipts.return_show_phys_default'))) ?></span>
    </span>
  </div>

  <div class="jfn-conversion-banner">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-warning flex-shrink-0" aria-hidden="true">
      <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
    </svg>
    <span>
      <?= esc(lang('Warehouse.receipts.return_form_claim')) ?>
      <strong class="text-dark">
        <?= esc($fmtCompactQty($totalClaim)) ?> <?= esc($baseUnitLabel) ?>
        <?php if ($hasSoConv): ?>
          (<?= esc($fmtCompactQty($soEquivQty)) ?> <?= esc($soUnitCode) ?> &bull; 1 <?= esc($soUnitCode) ?> = <?= esc($fmtCompactQty($soFactor)) ?> <?= esc($baseUnitLabel) ?>)
        <?php endif; ?>
      </strong>
      &rarr; <strong class="text-dark"><?= esc(lang('Warehouse.receipts.return_form_max_limit', ['qty' => $fmtQty($totalClaim), 'unit' => $baseUnitLabel])) ?></strong>.
    </span>
  </div>
</section>

<!-- 3. MAIN FULL-WIDTH CARD — Rincian Barang Retur Diterima -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receipts.return_show_items_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.receipts.return_show_items_title')) ?></h2>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th><?= esc(lang('Warehouse.receipts.col_fg_product')) ?></th>
          <th><?= esc(lang('Common.labels.warehouse')) ?></th>
          <th><?= esc(lang('Common.labels.location')) ?></th>
          <th><?= esc(lang('Warehouse.receipts.return_form_col_src_bth')) ?></th>
          <th><?= esc(lang('Warehouse.receipts.col_return_batch')) ?></th>
          <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.receipts.return_form_col_qty_app')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.receipts.return_form_col_qty_rec')) ?></th>
          <th><?= esc(lang('Common.labels.unit')) ?></th>
          <th><?= esc(lang('Warehouse.receipts.return_show_col_qc_ret')) ?></th>
          <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <?php
          $hasIrr      = ! empty($receipt['return_inspection_id']);
          $isSellable  = ($item['reject_disposition'] ?? '') === 'SIAP_JUAL_REJECT';
          $stockUrl    = site_url('warehouse/stock-card?item_id=' . (int) $item['item_id'] . '&warehouse_code=' . urlencode((string) ($receipt['warehouse_code'] ?? 'WH-DEFECT')));
          ?>
          <tr>
            <td>
              <div class="jfn-mono fw-semibold"><?= esc((string) $item['item_code']) ?></div>
              <div class="fw-medium"><?= esc((string) $item['item_name']) ?></div>
            </td>
            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($receipt['warehouse_code'] ?? 'WH-DEFECT')) ?></td>
            <td class="jfn-mono jfn-nowrap text-secondary"><?= esc((string) $item['location_code']) ?></td>
            <td class="jfn-mono jfn-nowrap text-secondary">
              <?= ! empty($item['source_batch_number']) ? esc((string) $item['source_batch_number']) : '&mdash;' ?>
            </td>
            <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) $item['batch_number']) ?></td>
            <td class="jfn-nowrap text-secondary"><?= esc($fmtDate((string) $item['expired_date'])) ?></td>
            <td class="jfn-num text-secondary"><?= esc($fmtQty((string) ($item['qty_return_base'] ?? '0'))) ?></td>
            <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty((string) ($item['qty_received'] ?? '0'))) ?></td>
            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($item['base_unit_code'] ?? 'PCS')) ?></td>
            <td>
              <?php if ($hasIrr && $isSellable): ?>
                <span class="jfn-chip jfn-chip-green"><?= esc(lang('Warehouse.receipts.return_show_qc_sellable')) ?></span>
              <?php elseif ($hasIrr): ?>
                <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receipts.return_show_qc_done', ['doc' => (string) ($receipt['ir_return_number'] ?? '')])) ?></span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.receipts.return_show_qc_pending')) ?></span>
              <?php endif; ?>
            </td>
            <td class="text-end jfn-nowrap">
              <a href="<?= $stockUrl ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Warehouse.receiving.btn_stock_card_arrow')) ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>
