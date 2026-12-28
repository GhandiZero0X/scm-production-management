<?php
/**
 * Detail Riwayat Pengeluaran DO & Jejak Alokasi Picking (Domain D2 / UC-19)
 * Lokasi: app/Views/warehouse/do_dispatch/show.php
 */

$do          = $detail['do'] ?? [];
$allocations = $detail['allocations'] ?? [];
$ledgerRows  = $detail['ledger_rows'] ?? [];
$sourceWh    = (string) ($detail['source_warehouse_code'] ?? 'WH-FG');
$doType      = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
$doStatus    = (string) ($do['status'] ?? 'Kirim');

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

$typeBadge = match ($doType) {
    'REJECT'    => '<span class="jfn-chip jfn-chip-red">' . esc(lang('Warehouse.do_dispatch.type_reject')) . '</span>',
    'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">' . esc(lang('Warehouse.do_dispatch.type_pengganti')) . '</span>',
    default     => '<span class="jfn-chip jfn-chip-blue">' . esc(lang('Warehouse.do_dispatch.type_reguler')) . '</span>',
};

$statusBadge = match ($doStatus) {
    'Diterima' => '<span class="jfn-chip jfn-chip-green">' . esc(lang('Warehouse.do_dispatch.pill_diterima')) . '</span>',
    'Kirim'    => '<span class="jfn-chip jfn-chip-amber">' . esc(lang('Warehouse.do_dispatch.pill_kirim')) . '</span>',
    default    => '<span class="jfn-chip jfn-chip-blue">' . esc($doStatus) . '</span>',
};
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.do_dispatch.show_title', ['do' => (string) ($do['do_number'] ?? '')])) ?></h1>
    <?= $typeBadge ?>
    <?= $statusBadge ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/do-dispatch?tab=history') ?>" class="btn-jfn-secondary"><?= esc(lang('Warehouse.receiving.back_to_list')) ?></a>
  </div>
</div>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. CARD 1 — Ringkasan Delivery Order -->
<section class="jfn-info-card mb-3" aria-label="<?= esc(lang('Warehouse.do_dispatch.show_summary_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.do_dispatch.show_summary_title')) ?></h2>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.proc_do_no')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['do_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.proc_ref_so')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['so_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.show_dispatch_time')) ?></div>
      <div class="jfn-kv-value fw-semibold"><?= esc($fmtDateTime((string) ($do['dispatched_at'] ?? ''))) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.show_wh_staff')) ?></div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['dispatched_by_name'] ?? '-')) ?></div>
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
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.show_wh_type')) ?></div>
      <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
        <span class="jfn-mono fw-semibold"><?= esc($sourceWh) ?></span>
        <?= $typeBadge ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.do_dispatch.show_received_cust')) ?></div>
      <div class="jfn-kv-value fw-semibold">
        <?php if (! empty($do['received_at'])): ?>
          <?= esc($fmtDateTime((string) $do['received_at'])) ?>
        <?php else: ?>
          <span class="text-secondary"><?= esc(lang('Warehouse.do_dispatch.show_wait_logistics')) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($doType === 'PENGGANTI'): ?>
    <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Warehouse.do_dispatch.show_replacement_badge')) ?></span>
      <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Warehouse.do_dispatch.show_no_bill_full')) ?></span>
      <?php if (! empty($do['return_number'])): ?>
        <span class="jfn-doc-pill jfn-doc-ret"><?= esc(lang('Warehouse.receipts.col_ref_return')) ?>: <?= esc((string) $do['return_number']) ?></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php foreach ($do['items'] ?? [] as $it): ?>
    <div class="jfn-conversion-banner mb-2">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-warning flex-shrink-0" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
      </svg>
      <span>
        <strong class="text-dark"><?= esc((string) $it['item_code']) ?> &bull; <?= esc((string) $it['item_name']) ?></strong>:
        <?= esc(lang('Warehouse.do_dispatch.proc_order_line')) ?> <strong class="text-dark"><?= esc($fmtCompactQty((string) $it['qty_delivered'])) ?> <?= esc((string) $it['unit_code']) ?></strong>
        (1 <?= esc((string) $it['unit_code']) ?> = <?= esc($fmtCompactQty((string) $it['conversion_factor_snapshot'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?>)
        &rarr; <?= esc(lang('Warehouse.do_dispatch.show_total_out')) ?> <strong class="text-dark"><?= esc($fmtQty((string) $it['qty_delivered_base'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?></strong>.
      </span>
    </div>
  <?php endforeach; ?>
</section>

<!-- 3. CARD 2 — Jejak Alokasi Picking Batch & Lokasi Rak (do_dispatch_allocations) -->
<section class="jfn-card mb-3" aria-label="<?= esc(lang('Warehouse.do_dispatch.show_alloc_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Warehouse.do_dispatch.show_alloc_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Warehouse.do_dispatch.show_alloc_subtitle')) ?></div>
    </div>
    <span class="jfn-chip jfn-chip-green jfn-mono"><?= esc(lang('Warehouse.do_dispatch.show_alloc_total_badge', ['qty' => $fmtQty((string) ($detail['total_picked_base'] ?? '0'))])) ?></span>
  </div>

  <?php if ($allocations === []): ?>
    <div class="jfn-empty-state">
      <p class="fw-semibold mb-1"><?= esc(lang('Warehouse.do_dispatch.show_alloc_empty')) ?></p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.receipts.col_fg_product')) ?></th>
            <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
            <th><?= esc(lang('Warehouse.spbb.col_expiry')) ?></th>
            <th><?= esc(lang('Common.labels.warehouse')) ?></th>
            <th><?= esc(lang('Warehouse.do_dispatch.proc_col_rack')) ?></th>
            <th><?= esc(lang('Warehouse.do_dispatch.show_col_so_lock')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.do_dispatch.show_col_end_bal')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
            <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allocations as $alloc): ?>
            <?php
            $stockCardUrl = site_url(
                'warehouse/stock-card?' . http_build_query([
                    'item_id'        => (int) $alloc['item_id'],
                    'warehouse_code' => (string) $alloc['warehouse_code'],
                ])
            );
            ?>
            <tr>
              <td>
                <div class="jfn-mono fw-semibold"><?= esc((string) $alloc['item_code']) ?></div>
                <div class="fw-medium"><?= esc((string) $alloc['item_name']) ?></div>
              </td>
              <td class="jfn-mono jfn-nowrap fw-semibold">
                <?= esc((string) $alloc['batch_number']) ?>
                <?php if (! empty($alloc['origin_inspection_report_id'])): ?>
                  <div class="jfn-caption"><?= esc(lang('Warehouse.do_dispatch.show_origin_ir', ['id' => (int) $alloc['origin_inspection_report_id']])) ?></div>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap"><?= esc($fmtDate((string) ($alloc['expired_date'] ?? ''))) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $alloc['warehouse_code']) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $alloc['location_code']) ?></td>
              <td class="jfn-mono jfn-nowrap">
                <?= $alloc['sales_order_id'] !== null ? esc((string) ($do['so_number'] ?? ('SO #' . $alloc['sales_order_id']))) : '—' ?>
              </td>
              <td class="jfn-num text-secondary">0</td>
              <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty((string) $alloc['qty_picked'])) ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty((string) ($alloc['remaining_balance'] ?? '0'))) ?></td>
              <td class="jfn-nowrap fw-semibold"><?= esc((string) ($alloc['unit_code'] ?? 'PCS')) ?></td>
              <td class="text-end jfn-nowrap">
                <a href="<?= $stockCardUrl ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Warehouse.receiving.btn_stock_card_arrow')) ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 4. CARD 3 — Mutasi Stok Tercatat (stock_ledger DO_OUT) -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.do_dispatch.show_ledger_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.do_dispatch.show_ledger_title')) ?></h2>
  </div>

  <?php if ($ledgerRows === []): ?>
    <div class="jfn-empty-state">
      <p class="jfn-caption mb-0"><?= esc(lang('Warehouse.do_dispatch.show_ledger_empty')) ?></p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th><?= esc(lang('Warehouse.do_dispatch.show_col_mut_time')) ?></th>
            <th><?= esc(lang('Common.labels.warehouse')) ?></th>
            <th><?= esc(lang('Warehouse.do_dispatch.proc_col_rack')) ?></th>
            <th><?= esc(lang('Warehouse.dashboard.col_batch_lot')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_in')) ?></th>
            <th class="jfn-num"><?= esc(lang('Warehouse.spbb.col_out')) ?></th>
            <th><?= esc(lang('Common.labels.unit')) ?></th>
            <th><?= esc(lang('Common.labels.notes')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ledgerRows as $led): ?>
            <?php
            $absQty = ltrim((string) ($led['qty_change'] ?? '0'), '-');
            ?>
            <tr>
              <td class="jfn-nowrap text-secondary"><?= esc($fmtDateTime((string) ($led['created_at'] ?? ''))) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $led['warehouse_code']) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $led['location_code']) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $led['batch_number']) ?></td>
              <td class="jfn-num text-secondary">0</td>
              <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty($absQty)) ?></td>
              <td class="jfn-nowrap fw-semibold"><?= esc((string) ($led['unit_code'] ?? 'PCS')) ?></td>
              <td><?= esc((string) ($led['notes'] ?? '-')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>
