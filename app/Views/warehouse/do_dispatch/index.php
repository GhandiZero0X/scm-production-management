<?php
/**
 * Antrean & Riwayat Barang Keluar DO (Domain D2 / UC-19)
 * Lokasi: app/Views/warehouse/do_dispatch/index.php
 */

$activeTab   = $tab ?? 'queue';
$isHistory   = $activeTab === 'history';
$kpiData     = $kpi ?? [];
$canDispatch = ! empty($canDispatch);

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

$fmtDateTime = static function (?string $ts): array {
    if ($ts === null || trim($ts) === '') {
        return ['-', ''];
    }
    try {
        $dt = (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'));

        return [$dt->format('d/m/Y'), $dt->format('H:i')];
    } catch (Throwable) {
        return [$ts, ''];
    }
};

$renderTypeBadge = static function (string $doType): string {
    return match (strtoupper($doType)) {
        'REJECT'    => '<span class="jfn-chip jfn-chip-red">REJECT</span>',
        'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">PENGGANTI</span>',
        default     => '<span class="jfn-chip jfn-chip-blue">REGULER</span>',
    };
};

$renderStatusBadge = static function (string $status): string {
    return match ($status) {
        'Siap Kirim' => '<span class="jfn-chip jfn-chip-blue">Siap Kirim</span>',
        'Kirim'      => '<span class="jfn-chip jfn-chip-amber">Kirim</span>',
        'Diterima'   => '<span class="jfn-chip jfn-chip-green">Diterima</span>',
        default      => '<span class="jfn-chip jfn-chip-gray">' . esc($status) . '</span>',
    };
};

$buildQueueWhPill = static function (string $whVal) use ($filters): string {
    $params = array_filter([
        'tab'            => 'queue',
        'q'              => $filters['q'] ?? '',
        'do_type'        => $filters['do_type'] ?? '',
        'warehouse_code' => $whVal,
    ], static fn ($v): bool => $v !== '');

    return site_url('warehouse/do-dispatch?' . http_build_query($params));
};

$buildHistoryStatusPill = static function (string $statusVal) use ($filters): string {
    $params = array_filter([
        'tab'            => 'history',
        'q'              => $filters['q'] ?? '',
        'do_type'        => $filters['do_type'] ?? '',
        'warehouse_code' => $filters['warehouse_code'] ?? '',
        'start_date'     => $filters['start_date'] ?? '',
        'end_date'       => $filters['end_date'] ?? '',
        'status'         => $statusVal,
    ], static fn ($v): bool => $v !== '');

    return site_url('warehouse/do-dispatch?' . http_build_query($params));
};

$queueRows    = $queueData['rows'] ?? [];
$historyItems = $historyData['items'] ?? [];
$pagination   = $historyData['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
$curWh        = strtoupper((string) ($filters['warehouse_code'] ?? ''));
$curStatus    = (string) ($filters['status'] ?? '');
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Barang Keluar (Delivery Order)</h1>
    <p class="jfn-caption mt-1 mb-0">
      <?php if ($isHistory): ?>
        Riwayat dokumen pengiriman yang telah diposting keluar dari gudang dan diterima pelanggan
      <?php else: ?>
        Pilih dokumen DO berstatus Siap Kirim untuk picking batch &amp; rak serta pencatatan barang keluar
      <?php endif; ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <span class="jfn-chip jfn-chip-green d-inline-flex align-items-center gap-2" title="Antrean diperbarui otomatis setiap 5 detik">
      <span class="jfn-live-dot" aria-hidden="true"></span>
      <span>Otomatis</span>
    </span>
    <a href="<?= site_url('warehouse/do-dispatch?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= $isHistory ? 'Perbarui Riwayat' : 'Perbarui Antrean' ?></span>
    </a>
  </div>
</div>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($filterError)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($filterError) ?></span>
  </div>
<?php endif; ?>

<!-- 2. Row 1 — 3 KPI Cards -->
<div data-jfn-realtime-section="kpi">
<?php if ($isHistory): ?>
  <section aria-label="Ringkasan Riwayat Delivery Order">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title">Total DO Terkirim</div>
          <div class="jfn-kpi-value"><?= (int) ($kpiData['history_total_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">Status Kirim &amp; Diterima</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title">Total Qty Terkirim</div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($kpiData['history_total_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption">Ekuivalen satuan dasar dari WH-FG &amp; WH-DEFECT</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title">Sudah Diterima Pelanggan</div>
          <div class="jfn-kpi-value"><?= (int) ($kpiData['received_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption"><?= (int) ($kpiData['kirim_count'] ?? 0) ?> dokumen masih dalam perjalanan (Kirim)</div>
        </div>
      </div>
    </div>
  </section>
<?php else: ?>
  <section aria-label="Ringkasan Antrean Delivery Order">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title">DO Siap Kirim</div>
          <div class="jfn-kpi-value"><?= (int) ($kpiData['ready_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">Menunggu picking &amp; posting barang keluar gudang</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title">Total Qty Siap Kirim</div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($kpiData['ready_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption">Ekuivalen satuan dasar siap muat</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title">Terkirim Hari Ini</div>
          <div class="jfn-kpi-value"><?= (int) ($kpiData['dispatched_today_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">Sudah diposting keluar &amp; berstatus Kirim</div>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>
</div>

<!-- 3. Main Full-Width Tabbed Card -->
<section class="jfn-card" aria-label="Antrean dan Riwayat Delivery Order" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-do-dispatch-list" data-live-domain="D2">
  <div class="jfn-do-tabs" data-jfn-realtime-section="tabs">
    <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="Tab Delivery Order">
      <a href="<?= site_url('warehouse/do-dispatch?tab=queue') ?>"
         role="tab"
         aria-selected="<?= ! $isHistory ? 'true' : 'false' ?>"
         class="jfn-do-tab <?= ! $isHistory ? 'is-active' : '' ?>">
        <span>Antrean DO Siap Kirim</span>
        <span class="jfn-do-tab-count"><?= (int) ($kpiData['ready_count'] ?? 0) ?></span>
      </a>
      <a href="<?= site_url('warehouse/do-dispatch?tab=history') ?>"
         role="tab"
         aria-selected="<?= $isHistory ? 'true' : 'false' ?>"
         class="jfn-do-tab <?= $isHistory ? 'is-active' : '' ?>">
        <span>Riwayat Pengeluaran DO</span>
        <span class="jfn-do-tab-count"><?= (int) ($kpiData['history_total_count'] ?? 0) ?></span>
      </a>
    </div>

    <?php if ($isHistory): ?>
      <div class="jfn-filter-pills" role="group" aria-label="Filter Status DO">
        <a href="<?= $buildHistoryStatusPill('') ?>" class="jfn-filter-pill <?= $curStatus === '' ? 'is-active' : '' ?>">Semua</a>
        <a href="<?= $buildHistoryStatusPill('Kirim') ?>" class="jfn-filter-pill <?= $curStatus === 'Kirim' ? 'is-active' : '' ?>">Kirim</a>
        <a href="<?= $buildHistoryStatusPill('Diterima') ?>" class="jfn-filter-pill <?= $curStatus === 'Diterima' ? 'is-active' : '' ?>">Diterima</a>
      </div>
    <?php else: ?>
      <div class="jfn-filter-pills" role="group" aria-label="Filter Gudang Sumber">
        <a href="<?= $buildQueueWhPill('') ?>" class="jfn-filter-pill <?= $curWh === '' ? 'is-active' : '' ?>">Semua</a>
        <a href="<?= $buildQueueWhPill('WH-FG') ?>" class="jfn-filter-pill <?= $curWh === 'WH-FG' ? 'is-active' : '' ?>">WH-FG (Barang Jadi)</a>
        <a href="<?= $buildQueueWhPill('WH-DEFECT') ?>" class="jfn-filter-pill <?= $curWh === 'WH-DEFECT' ? 'is-active' : '' ?>">WH-DEFECT (Reject)</a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/do-dispatch') ?>" id="doDispatchFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <?php if ($isHistory && $curStatus !== ''): ?>
      <input type="hidden" name="status" value="<?= esc($curStatus) ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $isHistory ? 'col-lg-3' : 'col-lg-5' ?>">
        <label for="doSearchQ" class="form-label jfn-label">Pencarian</label>
        <input type="text"
               id="doSearchQ"
               name="q"
               class="form-control"
               placeholder="Cari No. DO, SO, customer, atau item..."
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <div class="col-12 col-sm-6 <?= $isHistory ? 'col-lg-2' : 'col-lg-3' ?>">
        <label for="doTypeFilter" class="form-label jfn-label">Tipe DO</label>
        <select id="doTypeFilter" name="do_type" class="form-select">
          <option value="">Semua Tipe</option>
          <option value="REGULER" <?= ($filters['do_type'] ?? '') === 'REGULER' ? 'selected' : '' ?>>REGULER</option>
          <option value="REJECT" <?= ($filters['do_type'] ?? '') === 'REJECT' ? 'selected' : '' ?>>REJECT</option>
          <option value="PENGGANTI" <?= ($filters['do_type'] ?? '') === 'PENGGANTI' ? 'selected' : '' ?>>PENGGANTI</option>
        </select>
      </div>

      <div class="col-12 col-sm-6 <?= $isHistory ? 'col-lg-2' : 'col-lg-2' ?>">
        <label for="doWhFilter" class="form-label jfn-label">Gudang Asal</label>
        <select id="doWhFilter" name="warehouse_code" class="form-select">
          <option value="">Semua Gudang</option>
          <option value="WH-FG" <?= $curWh === 'WH-FG' ? 'selected' : '' ?>>WH-FG</option>
          <option value="WH-DEFECT" <?= $curWh === 'WH-DEFECT' ? 'selected' : '' ?>>WH-DEFECT</option>
        </select>
      </div>

      <?php if ($isHistory): ?>
        <div class="col-6 col-lg-2">
          <label for="doStartDate" class="form-label jfn-label">Tgl Kirim Awal</label>
          <input type="date" id="doStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-lg-2">
          <label for="doEndDate" class="form-label jfn-label">Tgl Kirim Akhir</label>
          <input type="date" id="doEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php endif; ?>

      <div class="col-12 <?= $isHistory ? 'col-lg-1' : 'col-lg-2' ?> d-flex gap-2">
        <button type="submit" class="btn-jfn-secondary flex-grow-1">Terapkan</button>
      </div>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- Table Content -->
  <?php if (! $isHistory): ?>
    <?php if ($queueRows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Tidak ada Delivery Order berstatus Siap Kirim.</p>
        <p class="jfn-caption mb-0">Antrean akan terisi otomatis saat Logistics Staff menerbitkan DO baru.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Waktu Dibuat</th>
              <th>No. DO</th>
              <th>Tipe</th>
              <th>Ref. SO</th>
              <th>Customer &amp; Alamat</th>
              <th>Gudang Asal</th>
              <th>Produk</th>
              <th>Batch Tersedia</th>
              <th class="jfn-num">Qty DO (Pesanan)</th>
              <th class="jfn-num">Target Picking (PCS)</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($queueRows as $row): ?>
              <?php
              [$dtDate, $dtTime] = $fmtDateTime((string) ($row['created_at'] ?? ''));
              $primary           = $row['primary_item'] ?? null;
              $extraCnt          = (int) ($row['extra_item_count'] ?? 0);
              $batches           = $row['eligible_batches'] ?? [];
              $doId              = (int) $row['id'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div><?= esc($dtDate) ?></div>
                  <?php if ($dtTime !== ''): ?>
                    <div class="jfn-caption"><?= esc($dtTime) ?> WIB</div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap">
                  <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) $row['do_number']) ?></span>
                  <?php if (! empty($row['return_number'])): ?>
                    <div class="jfn-caption jfn-mono mt-1">Retur: <?= esc((string) $row['return_number']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap"><?= $renderTypeBadge((string) $row['do_type']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= esc((string) ($row['customer_name'] ?? '-')) ?></div>
                  <div class="jfn-caption"><?= esc((string) ($row['shipping_address'] ?? '-')) ?></div>
                </td>
                <td class="jfn-mono jfn-nowrap fw-semibold"><?= esc((string) $row['source_warehouse_code']) ?></td>
                <td>
                  <?php if ($primary !== null): ?>
                    <div class="fw-medium"><?= esc((string) $primary['item_name']) ?></div>
                    <div class="jfn-caption jfn-mono">
                      <?= esc((string) $primary['item_code']) ?>
                      <?php if ($extraCnt > 0): ?>
                        (+<?= $extraCnt ?> item lainnya)
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="text-secondary">—</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono">
                  <?php if ($batches !== []): ?>
                    <?= esc(implode(', ', array_slice($batches, 0, 2))) ?>
                    <?php if (count($batches) > 2): ?>
                      <div class="jfn-caption">+<?= count($batches) - 2 ?> batch</div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-red">Saldo Kosong</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <?php if ($primary !== null): ?>
                    <div class="fw-semibold"><?= esc($fmtCompactQty((string) $primary['qty_delivered'])) ?> <?= esc((string) $primary['unit_code']) ?></div>
                    <div class="jfn-caption">1 <?= esc((string) $primary['unit_code']) ?> = <?= esc($fmtCompactQty((string) $primary['conversion_factor_snapshot'])) ?> PCS</div>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-bold jfn-nowrap"><?= esc($fmtQty((string) $row['total_qty_base'])) ?></td>
                <td class="jfn-nowrap">
                  <?= $renderStatusBadge((string) $row['status']) ?>
                  <?php if (empty($row['is_stock_sufficient'])): ?>
                    <div class="mt-1"><span class="jfn-chip jfn-chip-red">Stok Kurang</span></div>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canDispatch): ?>
                    <a href="<?= site_url("warehouse/do-dispatch/{$doId}/process") ?>" class="btn-jfn-primary btn-jfn-sm">Proses Kirim &rarr;</a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Hanya Baca</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <?php if ($historyItems === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Belum ada riwayat pengeluaran DO sesuai filter.</p>
        <p class="jfn-caption mb-0">Ubah kata kunci pencarian atau rentang tanggal untuk melihat data lainnya.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>No. DO &amp; Waktu Kirim</th>
              <th>Tipe</th>
              <th>Ref. SO</th>
              <th>Customer</th>
              <th>Gudang Asal</th>
              <th>Batch / Rak Picking</th>
              <th class="jfn-num">Qty DO (Pesanan)</th>
              <th class="jfn-num">Qty Terkirim (PCS)</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($historyItems as $row): ?>
              <?php
              [$dtDate, $dtTime] = $fmtDateTime((string) ($row['dispatched_at'] ?? $row['created_at'] ?? ''));
              $primary           = $row['primary_item'] ?? null;
              $batches           = $row['batches'] ?? [];
              $locs              = $row['locations'] ?? [];
              $doId              = (int) $row['id'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-doc-pill jfn-doc-do"><?= esc((string) $row['do_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc($dtDate . ($dtTime !== '' ? ' ' . $dtTime : '')) ?></div>
                </td>
                <td class="jfn-nowrap"><?= $renderTypeBadge((string) $row['do_type']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= esc((string) ($row['customer_name'] ?? '-')) ?></div>
                  <div class="jfn-caption"><?= esc((string) ($row['shipping_address'] ?? '-')) ?></div>
                </td>
                <td class="jfn-mono jfn-nowrap fw-semibold"><?= esc((string) $row['source_warehouse_code']) ?></td>
                <td class="jfn-mono">
                  <?php if ($batches !== []): ?>
                    <div><?= esc(implode(', ', $batches)) ?></div>
                    <?php if ($locs !== []): ?>
                      <div class="jfn-caption"><?= esc(implode(', ', $locs)) ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-secondary">—</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <?php if ($primary !== null): ?>
                    <div class="fw-semibold"><?= esc($fmtCompactQty((string) $primary['qty_delivered'])) ?> <?= esc((string) $primary['unit_code']) ?></div>
                    <div class="jfn-caption">1 <?= esc((string) $primary['unit_code']) ?> = <?= esc($fmtCompactQty((string) $primary['conversion_factor_snapshot'])) ?> PCS</div>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-bold jfn-nowrap"><?= esc($fmtQty((string) $row['total_qty_base'])) ?></td>
                <td class="jfn-nowrap"><?= $renderStatusBadge((string) $row['status']) ?></td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url("warehouse/do-dispatch/{$doId}") ?>" class="btn-jfn-secondary btn-jfn-sm">Lihat Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ((int) ($pagination['total_pages'] ?? 0) > 1): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
          <div class="jfn-caption">
            Menampilkan <?= (int) $pagination['from'] ?>&ndash;<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> dokumen DO
          </div>
          <nav aria-label="Navigasi Halaman Riwayat DO">
            <ul class="pagination pagination-sm mb-0">
              <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
                <?php
                $pageQuery = array_filter([
                    'tab'            => 'history',
                    'q'              => $filters['q'] ?? '',
                    'do_type'        => $filters['do_type'] ?? '',
                    'warehouse_code' => $filters['warehouse_code'] ?? '',
                    'status'         => $filters['status'] ?? '',
                    'start_date'     => $filters['start_date'] ?? '',
                    'end_date'       => $filters['end_date'] ?? '',
                    'page'           => $p,
                ], static fn ($v): bool => $v !== '');
                ?>
                <li class="page-item <?= $p === (int) $pagination['page'] ? 'active' : '' ?>">
                  <a class="page-link" href="<?= site_url('warehouse/do-dispatch?' . http_build_query($pageQuery)) ?>"><?= $p ?></a>
                </li>
              <?php endfor; ?>
            </ul>
          </nav>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-do-dispatch.js') ?>"></script>
<?= $this->endSection() ?>
