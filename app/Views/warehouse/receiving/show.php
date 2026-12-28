<?php
/**
 * Detail Receiving Bahan Baku (Read-Only — Domain D2 / UC-15)
 * Lokasi: app/Views/warehouse/receiving/show.php
 */

$items = $receiving['items'] ?? [];

$fmtQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (bccomp($val, '0.0000', 4) === 0) {
        return '0';
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');
    $dec   = rtrim($parts[1] ?? '', '0');

    return $dec === '' ? $int : $int . ',' . $dec;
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

$ageChip = static function (?string $ageStatus): array {
    return match ($ageStatus) {
        'EXPIRED'     => ['jfn-chip-red', lang('Warehouse.receiving.age_expired')],
        'NEAR_EXPIRY' => ['jfn-chip-amber', lang('Warehouse.receiving.age_near_expiry')],
        default       => ['jfn-chip-green', lang('Warehouse.receiving.age_active')],
    };
};
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('Warehouse.receiving.show_heading', ['doc' => $receiving['receiving_number']])) ?></h1>
    <?php $stLabel = ($receiving['status'] ?? '') === '' || strtoupper((string) ($receiving['status'] ?? '')) === 'COMPLETED' || ($receiving['status'] ?? '') === 'Selesai' ? lang('Warehouse.receiving.status_completed') : (string) $receiving['status']; ?>
    <span class="jfn-chip jfn-chip-green"><?= esc($stLabel) ?></span>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receiving') ?>" class="btn-jfn-secondary">
      <?= esc(lang('Warehouse.receiving.back_to_list')) ?>
    </a>
  </div>
</div>

<!-- 2. TOP CARD — Informasi Penerimaan -->
<section class="jfn-info-card" aria-label="<?= esc(lang('Warehouse.receiving.show_info_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Warehouse.receiving.show_info_title')) ?></h2>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-6 col-xl-2">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.col_doc_no')) ?></div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($receiving['receiving_number']) ?></div>
    </div>

    <div class="col-12 col-md-6 col-xl-2">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.col_supplier_type')) ?></div>
      <div class="jfn-kv-value">
        <?php if (($receiving['supplier_type'] ?? 'PERUSAHAAN') === 'UMKM'): ?>
          <span class="jfn-chip jfn-chip-bluegray"><?= esc(lang('Warehouse.receiving.supplier_umkm')) ?></span>
        <?php else: ?>
          <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Warehouse.receiving.supplier_perusahaan')) ?></span>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-12 col-md-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.col_supplier_doc')) ?></div>
      <div class="jfn-kv-value jfn-mono">
        <?= ($receiving['supplier_doc_ref'] ?? null) !== null && trim((string) $receiving['supplier_doc_ref']) !== ''
            ? esc((string) $receiving['supplier_doc_ref'])
            : '-' ?>
      </div>
    </div>

    <div class="col-12 col-md-6 col-xl-3">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.field_dest_wh')) ?></div>
      <div class="jfn-kv-value fw-semibold"><?= esc($receiving['warehouse_code'] . ' — ' . $receiving['warehouse_name']) ?></div>
    </div>

    <div class="col-12 col-md-6 col-xl-2">
      <div class="jfn-kv-label"><?= esc(lang('Warehouse.receiving.show_date_actor')) ?></div>
      <div class="jfn-kv-value"><?= esc($fmtDate($receiving['receipt_date']) . ' • ' . ($receiving['created_by_name'] ?? '-')) ?></div>
    </div>
  </div>

  <?php if (! empty($receiving['notes'])): ?>
    <div class="mt-3 p-3 border" style="background-color: var(--bg-surface-alt); border-color: var(--jfn-border) !important; border-radius: 4px;">
      <span class="jfn-caption fw-semibold"><?= esc(lang('Warehouse.receiving.show_notes_label')) ?></span>
      <span><?= esc($receiving['notes']) ?></span>
    </div>
  <?php endif; ?>
</section>

<!-- 3. MAIN CARD — Rincian Bahan Baku Diterima -->
<section class="jfn-card" aria-label="<?= esc(lang('Warehouse.receiving.show_items_title'), 'attr') ?>">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3"><?= esc(lang('Warehouse.receiving.show_items_title')) ?></h2>
      <div class="jfn-caption"><?= esc(lang('Warehouse.receiving.show_items_subtitle')) ?></div>
    </div>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th><?= esc(lang('Warehouse.receiving.show_col_item')) ?></th>
          <th><?= esc(lang('Warehouse.receiving.sub_col_location')) ?></th>
          <th><?= esc(lang('Warehouse.receiving.form_col_batch_auto') === 'Batch/Lot (Auto)' ? lang('Warehouse.dashboard.col_batch_lot') : lang('Warehouse.receiving.preview_col_batch')) ?></th>
          <th class="jfn-num"><?= esc(lang('Warehouse.receiving.sub_col_qty')) ?></th>
          <th><?= esc(lang('Warehouse.receiving.sub_col_unit')) ?></th>
          <th><?= esc(lang('Warehouse.receiving.show_col_expiry')) ?></th>
          <th><?= esc(lang('Warehouse.receiving.show_col_age')) ?></th>
          <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <?php
          [$chipClass, $chipLabel] = $ageChip($item['age_status'] ?? 'AKTIF');
          $stockCardUrl = site_url('warehouse/stock-card?' . http_build_query([
              'tab'            => 'ledger',
              'batch_id'       => $item['batch_id'],
              'warehouse_code' => $receiving['warehouse_code'],
          ]));
          ?>
          <tr>
            <td>
              <span class="jfn-mono jfn-caption"><?= esc($item['item_code']) ?></span>
              <span class="fw-semibold ms-1"><?= esc($item['item_name']) ?></span>
            </td>
            <td class="jfn-nowrap jfn-mono"><?= esc($item['location_code']) ?></td>
            <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($item['batch_number']) ?></td>
            <td class="jfn-num fw-semibold text-success"><?= esc($fmtQty($item['qty_received'])) ?></td>
            <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($item['unit_code']) ?></td>
            <td class="jfn-nowrap"><?= esc($fmtDate($item['expired_date'])) ?></td>
            <td class="jfn-nowrap">
              <span class="jfn-chip <?= esc($chipClass) ?>"><?= esc($chipLabel) ?></span>
            </td>
            <td class="jfn-nowrap text-end">
              <a href="<?= esc($stockCardUrl) ?>" class="btn-jfn-secondary btn-jfn-sm">
                <?= esc(lang('Warehouse.receiving.btn_stock_card_arrow')) ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>
