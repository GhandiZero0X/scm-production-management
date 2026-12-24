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
    'REJECT'    => '<span class="jfn-chip jfn-chip-red">REJECT</span>',
    'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">PENGGANTI</span>',
    default     => '<span class="jfn-chip jfn-chip-blue">REGULER</span>',
};

$statusBadge = match ($doStatus) {
    'Diterima' => '<span class="jfn-chip jfn-chip-green">Diterima</span>',
    'Kirim'    => '<span class="jfn-chip jfn-chip-amber">Kirim</span>',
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
    <h1 class="jfn-h1">Detail Pengeluaran DO &mdash; <?= esc((string) ($do['do_number'] ?? '')) ?></h1>
    <?= $typeBadge ?>
    <?= $statusBadge ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/do-dispatch?tab=history') ?>" class="btn-jfn-secondary">&larr; Kembali ke Daftar</a>
  </div>
</div>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. CARD 1 — Ringkasan Delivery Order -->
<section class="jfn-info-card mb-3" aria-label="Ringkasan Delivery Order">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Ringkasan Delivery Order</h2>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">No. Delivery Order</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['do_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Ref Sales Order</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['so_number'] ?? '')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Waktu Kirim</div>
      <div class="jfn-kv-value fw-semibold"><?= esc($fmtDateTime((string) ($do['dispatched_at'] ?? ''))) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Petugas Gudang</div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['dispatched_by_name'] ?? '-')) ?></div>
    </div>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Customer</div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['customer_name'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Alamat Pengiriman</div>
      <div class="jfn-kv-value fw-medium"><?= esc((string) ($do['shipping_address'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Gudang Asal &amp; Tipe DO</div>
      <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
        <span class="jfn-mono fw-semibold"><?= esc($sourceWh) ?></span>
        <?= $typeBadge ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Diterima Customer</div>
      <div class="jfn-kv-value fw-semibold">
        <?php if (! empty($do['received_at'])): ?>
          <?= esc($fmtDateTime((string) $do['received_at'])) ?>
        <?php else: ?>
          <span class="text-secondary">Menunggu konfirmasi logistik</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($doType === 'PENGGANTI'): ?>
    <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
      <span class="jfn-chip jfn-chip-amber">DO Pengganti</span>
      <span class="jfn-chip jfn-chip-gray">Tanpa Tagihan Baru (is_billable = false)</span>
      <?php if (! empty($do['return_number'])): ?>
        <span class="jfn-doc-pill jfn-doc-ret">Ref Retur: <?= esc((string) $do['return_number']) ?></span>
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
        Pesanan DO <strong class="text-dark"><?= esc($fmtCompactQty((string) $it['qty_delivered'])) ?> <?= esc((string) $it['unit_code']) ?></strong>
        (1 <?= esc((string) $it['unit_code']) ?> = <?= esc($fmtCompactQty((string) $it['conversion_factor_snapshot'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?>)
        &rarr; Total Keluar Gudang: <strong class="text-dark"><?= esc($fmtQty((string) $it['qty_delivered_base'])) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?></strong>.
      </span>
    </div>
  <?php endforeach; ?>
</section>

<!-- 3. CARD 2 — Jejak Alokasi Picking Batch & Lokasi Rak (do_dispatch_allocations) -->
<section class="jfn-card mb-3" aria-label="Jejak Alokasi Picking Batch dan Lokasi Rak">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Jejak Alokasi Picking (do_dispatch_allocations)</h2>
      <div class="jfn-caption">Rincian batch &amp; rak pengambilan barang per item Delivery Order.</div>
    </div>
    <span class="jfn-chip jfn-chip-green jfn-mono">Total Keluar: <?= esc($fmtQty((string) ($detail['total_picked_base'] ?? '0'))) ?> PCS</span>
  </div>

  <?php if ($allocations === []): ?>
    <div class="jfn-empty-state">
      <p class="fw-semibold mb-1">Belum ada jejak alokasi picking untuk DO ini.</p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Produk Jadi</th>
            <th>Batch/Lot</th>
            <th>Tanggal Kedaluwarsa</th>
            <th>Gudang</th>
            <th>Lokasi Rak</th>
            <th>Kunci SO</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th class="jfn-num">Saldo Akhir Rak</th>
            <th>Satuan</th>
            <th class="text-end">Aksi</th>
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
                  <div class="jfn-caption">IR Asal #<?= (int) $alloc['origin_inspection_report_id'] ?></div>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap"><?= esc($fmtDate((string) ($alloc['expired_date'] ?? ''))) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $alloc['warehouse_code']) ?></td>
              <td class="jfn-mono jfn-nowrap"><?= esc((string) $alloc['location_code']) ?></td>
              <td class="jfn-mono jfn-nowrap">
                <?= $alloc['sales_order_id'] !== null ? esc((string) ($do['so_number'] ?? ('SO #' . $alloc['sales_order_id']))) : '—' ?>
              </td>
              <td class="jfn-num text-secondary">0</td>
              <td class="jfn-num fw-bold text-danger"><?= esc($fmtQty((string) $alloc['qty_picked'])) ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty((string) ($alloc['remaining_balance'] ?? '0'))) ?></td>
              <td class="jfn-nowrap fw-semibold"><?= esc((string) ($alloc['unit_code'] ?? 'PCS')) ?></td>
              <td class="text-end jfn-nowrap">
                <a href="<?= $stockCardUrl ?>" class="btn-jfn-secondary btn-jfn-sm">Kartu Stok &rarr;</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- 4. CARD 3 — Mutasi Stok Tercatat (stock_ledger DO_OUT) -->
<section class="jfn-card" aria-label="Mutasi Stok Tercatat">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Mutasi Stok Tercatat (Stock Ledger &bull; DO_OUT)</h2>
  </div>

  <?php if ($ledgerRows === []): ?>
    <div class="jfn-empty-state">
      <p class="jfn-caption mb-0">Belum ada data mutasi barang keluar DO pada Kartu Stok.</p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Waktu Mutasi</th>
            <th>Gudang</th>
            <th>Lokasi Rak</th>
            <th>Batch/Lot</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th>Satuan</th>
            <th>Catatan</th>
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
              <td class="jfn-num fw-bold text-danger"><?= esc($fmtQty($absQty)) ?></td>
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
