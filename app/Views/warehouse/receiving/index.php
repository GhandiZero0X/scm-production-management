<?php
/**
 * Daftar & Riwayat Receiving Bahan Baku (Domain D2 / UC-15)
 * Lokasi: app/Views/warehouse/receiving/index.php
 */

$items      = $result['items'] ?? [];
$pagination = $result['pagination'] ?? ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0];
$kpi        = $result['kpi'] ?? ['total_receivings_month' => 0, 'batches_created_month' => 0, 'near_expiry_wh_rm_batches' => 0, 'period_label' => ''];
$locations  = $result['locations'] ?? [];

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

$hasActiveFilter = ($filters['q'] ?? '') !== ''
    || ($filters['location_id'] ?? '') !== ''
    || ($filters['start_date'] ?? '') !== ''
    || ($filters['end_date'] ?? '') !== '';
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Penerimaan Bahan Baku (Receiving RM)</h1>
    <p class="jfn-caption mt-1 mb-0">
      Daftar riwayat penerimaan bahan baku masuk ke Gudang Bahan Baku (WH-RM)
    </p>
  </div>
  <?php if (! empty($canCreate)): ?>
    <div class="jfn-page-actions">
      <a href="<?= site_url('warehouse/receiving/create') ?>" class="btn-jfn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" />
        </svg>
        <span>Buat Receiving RM Baru</span>
      </a>
    </div>
  <?php endif; ?>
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
<section aria-label="Ringkasan Penerimaan Bahan Baku">
  <div class="row g-3">
    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">Total Penerimaan Bulan Ini</div>
        <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['total_receivings_month'] ?? 0), 0, ',', '.')) ?> Dokumen</div>
        <div class="jfn-kpi-caption">Periode <?= esc((string) ($kpi['period_label'] ?? '-')) ?></div>
      </div>
    </div>

    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--blue">
        <div class="jfn-kpi-title">Batch Terbentuk</div>
        <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['batches_created_month'] ?? 0), 0, ',', '.')) ?> Batch</div>
        <div class="jfn-kpi-caption">Masuk Gudang WH-RM</div>
      </div>
    </div>

    <div class="col-12 col-md-4">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title">Batch Mendekati Kedaluwarsa</div>
        <div class="jfn-kpi-value"><?= esc(number_format((int) ($kpi['near_expiry_wh_rm_batches'] ?? 0), 0, ',', '.')) ?> Batch</div>
        <div>
          <span class="jfn-chip jfn-chip-amber">&le; 14 Hari • Prioritas FEFO</span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Main Card: Filter Bar + Table + Pagination -->
<section class="jfn-card" aria-label="Daftar & Riwayat Receiving RM">
  <form method="get" action="<?= site_url('warehouse/receiving') ?>" id="receivingFilterForm" class="mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-lg-4">
        <label for="filterReceivingQ" class="form-label jfn-label">Pencarian</label>
        <input type="text"
               id="filterReceivingQ"
               name="q"
               class="form-control"
               placeholder="Cari No. Receiving, Surat Jalan, atau Item..."
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <div class="col-12 col-md-4 col-lg-3">
        <label for="filterReceivingLocation" class="form-label jfn-label">Lokasi WH-RM</label>
        <select id="filterReceivingLocation" name="location_id" class="form-select">
          <option value="">Semua Lokasi (WH-RM)</option>
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>" <?= (string) $loc['id'] === ($filters['location_id'] ?? '') ? 'selected' : '' ?>>
              <?= esc($loc['code'] . ' — ' . $loc['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <label for="filterStartDate" class="form-label jfn-label">Tanggal Awal</label>
        <input type="date" id="filterStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <label for="filterEndDate" class="form-label jfn-label">Tanggal Akhir</label>
        <input type="date" id="filterEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
      </div>

      <div class="col-12 col-lg-1 d-flex gap-2 justify-content-lg-end">
        <button type="submit" class="btn-jfn-primary w-100">Filter</button>
      </div>
    </div>

    <?php if ($hasActiveFilter): ?>
      <div class="mt-2 d-flex justify-content-end">
        <a href="<?= site_url('warehouse/receiving') ?>" class="btn-jfn-secondary btn-jfn-sm">Reset Filter</a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($items === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-1 fw-semibold">Belum ada dokumen Receiving RM yang cocok dengan filter.</p>
      <p class="jfn-caption mb-0">Ubah kata kunci pencarian, lokasi rak, atau rentang tanggal penerimaan.</p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap" data-live-refresh-zone="d2-receiving-list" data-live-domain="D2">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>No. Receiving</th>
            <th>Tanggal Terima</th>
            <th>Jenis Supplier</th>
            <th>No. Dokumen Supplier</th>
            <th>Lokasi WH-RM</th>
            <th>Bahan Baku</th>
            <th class="jfn-num">Jumlah Batch</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $row): ?>
            <tr>
              <td class="jfn-nowrap">
                <span class="jfn-doc-pill jfn-doc-code"><?= esc($row['receiving_number']) ?></span>
              </td>
              <td class="jfn-nowrap"><?= esc($fmtDate($row['receipt_date'])) ?></td>
              <td class="jfn-nowrap">
                <?php if (($row['supplier_type'] ?? 'PERUSAHAAN') === 'UMKM'): ?>
                  <span class="jfn-chip jfn-chip-bluegray">UMKM / Toko Kelontong</span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-blue">Perusahaan</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap jfn-mono">
                <?= ($row['supplier_doc_ref'] ?? null) !== null && trim((string) $row['supplier_doc_ref']) !== ''
                    ? esc((string) $row['supplier_doc_ref'])
                    : '<span class="jfn-caption">-</span>' ?>
              </td>
              <td class="jfn-mono jfn-caption"><?= esc($row['location_codes']) ?></td>
              <td><?= esc($row['item_names']) ?></td>
              <td class="jfn-num fw-bold"><?= (int) $row['batch_count'] ?></td>
              <td class="jfn-nowrap">
                <span class="jfn-chip jfn-chip-green"><?= esc($row['status']) ?></span>
              </td>
              <td class="jfn-nowrap text-end">
                <a href="<?= site_url('warehouse/receiving/' . (int) $row['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">
                  Lihat Detail
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination Footer -->
    <?php
    $currPage   = (int) ($pagination['page'] ?? 1);
    $totalPages = (int) ($pagination['total_pages'] ?? 1);
    $totalRows  = (int) ($pagination['total'] ?? 0);
    $fromRow    = (int) ($pagination['from'] ?? 0);
    $toRow      = (int) ($pagination['to'] ?? 0);
    $baseParams = array_filter([
        'q'           => $filters['q'] ?? '',
        'location_id' => $filters['location_id'] ?? '',
        'start_date'  => $filters['start_date'] ?? '',
        'end_date'    => $filters['end_date'] ?? '',
    ], static fn ($v): bool => $v !== '');
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
      <span class="jfn-caption">
        Menampilkan <?= esc((string) $fromRow) ?>&ndash;<?= esc((string) $toRow) ?> dari <?= esc((string) $totalRows) ?> dokumen
      </span>

      <?php if ($totalPages > 1): ?>
        <div class="d-flex align-items-center gap-1 flex-wrap">
          <?php if ($currPage > 1): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $currPage - 1]))) ?>"
               class="btn-jfn-secondary btn-jfn-sm">Sebelumnya</a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Sebelumnya</button>
          <?php endif; ?>

          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $p]))) ?>"
               class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>

          <?php if ($currPage < $totalPages): ?>
            <a href="<?= site_url('warehouse/receiving?' . http_build_query(array_merge($baseParams, ['page' => $currPage + 1]))) ?>"
               class="btn-jfn-secondary btn-jfn-sm">Berikutnya</a>
          <?php else: ?>
            <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Berikutnya</button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('receivingFilterForm');
    const startInput = document.getElementById('filterStartDate');
    const endInput = document.getElementById('filterEndDate');

    if (form && startInput && endInput) {
      form.addEventListener('submit', (e) => {
        if (startInput.value && endInput.value && startInput.value > endInput.value) {
          e.preventDefault();
          JfnERP.toast('Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.', 'warning');
          startInput.focus();
        }
      });
    }
  });
</script>
<?= $this->endSection() ?>
