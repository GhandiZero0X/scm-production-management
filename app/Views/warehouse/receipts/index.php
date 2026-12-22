<?php
/**
 * Antrean & Riwayat IR Receipt serta Return Receipt (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/index.php
 */

$activeTab    = $tab ?? 'ir_queue';
$isReturnTab  = in_array($activeTab, ['return_queue', 'return_history'], true);
$isHistoryTab = in_array($activeTab, ['ir_history', 'return_history'], true);
$irKpiData    = $irKpi ?? [];
$retKpiData   = $retKpi ?? [];
$data         = $tabData ?? [];
$canPost      = ! empty($canPost);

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

$irTabs = [
    'ir_queue'   => ['label' => 'Antrean IR Receipt', 'count' => (int) ($irKpiData['pending_total'] ?? 0)],
    'ir_history' => ['label' => 'Riwayat IR Receipt', 'count' => (int) ($irKpiData['posted_total_docs'] ?? 0)],
];

$returnTabs = [
    'return_queue'   => ['label' => 'Antrean Retur Disetujui', 'count' => (int) ($retKpiData['pending_count'] ?? 0)],
    'return_history' => ['label' => 'Riwayat Return Receipt',  'count' => (int) ($retKpiData['posted_total_docs'] ?? 0)],
];

$tabs             = $isReturnTab ? $returnTabs : $irTabs;
$defectLocations  = $whDefectLocations ?? [];
$normRetStatus    = strtolower(trim((string) ($filters['return_status'] ?? '')));
$buildHistoryPill = static function (string $statusVal) use ($filters): string {
    $qParams = [
        'tab'           => 'return_history',
        'q'             => $filters['q'] ?? '',
        'location_code' => $filters['location_code'] ?? '',
        'start_date'    => $filters['start_date'] ?? '',
        'end_date'      => $filters['end_date'] ?? '',
        'return_status' => $statusVal,
    ];

    return site_url('warehouse/receipts?' . http_build_query(array_filter($qParams, static fn ($v): bool => $v !== '')));
};
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">
      <?= $isReturnTab ? 'Penerimaan Retur (Return Receipt)' : 'Penerimaan Hasil QC (IR Receipt)' ?>
    </h1>
    <p class="jfn-caption mt-1 mb-0">
      <?php if ($activeTab === 'ir_queue'): ?>
        Antrean hasil Inspection Report (IR) dan penyelesaian Hold dari QC yang menunggu diposting ke WH-FG / WH-DEFECT
      <?php elseif ($activeTab === 'ir_history'): ?>
        Riwayat penerimaan hasil produksi yang telah masuk ke Gudang Barang Jadi dan Gudang Reject
      <?php elseif ($activeTab === 'return_queue'): ?>
        Daftar pengajuan retur berstatus Approved yang menunggu penerimaan fisik di Gudang Reject (WH-DEFECT)
      <?php else: ?>
        Riwayat penerimaan barang retur defect yang telah tercatat ke Gudang Reject (WH-DEFECT)
      <?php endif; ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <span class="jfn-chip jfn-chip-green d-inline-flex align-items-center gap-2" title="Antrean diperbarui otomatis setiap 5 detik">
      <span class="jfn-live-dot" aria-hidden="true"></span>
      <span>Otomatis</span>
    </span>
    <a href="<?= site_url('warehouse/receipts?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= $isHistoryTab ? 'Perbarui Data' : 'Perbarui Antrean' ?></span>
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

<!-- 2. Row 1 — KPI Cards -->
<div data-jfn-realtime-section="kpi">
<?php if ($isReturnTab): ?>
  <section aria-label="Ringkasan Antrean Return Receipt">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title">Menunggu Penerimaan Fisik</div>
          <div class="jfn-kpi-value"><?= (int) ($retKpiData['pending_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">Siap diverifikasi masuk WH-DEFECT</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--red">
          <div class="jfn-kpi-title"><?= $activeTab === 'return_history' ? 'Total Qty Menunggu' : 'Total Qty Retur Menunggu' ?></div>
          <div class="jfn-kpi-value"><?= esc($fmtCompactQty($retKpiData['pending_qty_base'] ?? '0')) ?> PCS</div>
          <div class="jfn-kpi-caption">Produk retur disetujui QC &amp; Manajer</div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title">Retur Diterima Bulan Ini</div>
          <div class="jfn-kpi-value"><?= (int) ($retKpiData['posted_month_docs'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">Sudah tercatat ke Gudang Reject</div>
        </div>
      </div>
    </div>
  </section>
<?php else: ?>
  <section aria-label="Ringkasan Penerimaan Gudang">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
          <div class="jfn-kpi-title">Antrean IR Receipt</div>
          <div class="jfn-kpi-value"><?= (int) ($irKpiData['pending_total'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">
            <?= (int) ($irKpiData['pending_initial_count'] ?? 0) ?> IR Awal &bull; <?= (int) ($irKpiData['pending_hold_count'] ?? 0) ?> Hold
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green">
          <div class="jfn-kpi-title">IR Receipt Bulan Ini</div>
          <div class="jfn-kpi-value"><?= (int) ($irKpiData['posted_month_docs'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">
            <?= esc($fmtQty($irKpiData['posted_month_fg_qty'] ?? '0')) ?> WH-FG &bull; <?= esc($fmtQty($irKpiData['posted_month_def_qty'] ?? '0')) ?> Reject
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
          <div class="jfn-kpi-title">Antrean Return Receipt</div>
          <div class="jfn-kpi-value"><?= (int) ($retKpiData['pending_count'] ?? 0) ?> Dokumen</div>
          <div class="jfn-kpi-caption">
            <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="text-decoration-none">Lihat antrean retur &rarr;</a>
          </div>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>
</div>

<!-- 3. Main Tabbed Card -->
<section class="jfn-card" aria-label="<?= $isReturnTab ? 'Antrean dan Daftar Return Receipt' : 'Daftar Antrean dan Riwayat IR Receipt' ?>" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-receipts-list" data-live-domain="D2">
  <!-- Segmented Tabs (+ Return Status Filter Pills on return_history) -->
  <div class="jfn-receipt-tabs justify-content-between" data-jfn-realtime-section="tabs">
    <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="<?= $isReturnTab ? 'Tab Return Receipt' : 'Tab IR Receipt' ?>">
      <?php foreach ($tabs as $tabKey => $tabMeta): ?>
        <a href="<?= site_url('warehouse/receipts?tab=' . urlencode($tabKey)) ?>"
           role="tab"
           aria-selected="<?= $activeTab === $tabKey ? 'true' : 'false' ?>"
           class="jfn-receipt-tab <?= $activeTab === $tabKey ? 'is-active' : '' ?>">
          <span><?= esc($tabMeta['label']) ?></span>
          <?php if ($tabMeta['count'] !== null): ?>
            <span class="jfn-receipt-tab-count"><?= (int) $tabMeta['count'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($activeTab === 'return_history'): ?>
      <div class="jfn-status-pills" role="group" aria-label="Filter Status Tindak Lanjut">
        <a href="<?= $buildHistoryPill('') ?>"
           class="jfn-status-pill <?= $normRetStatus === '' ? 'is-active' : '' ?>">Semua</a>
        <a href="<?= $buildHistoryPill('in_progress') ?>"
           class="jfn-status-pill <?= in_array($normRetStatus, ['in_progress', 'replacement in progress', 'dalam penggantian'], true) ? 'is-active' : '' ?>">Dalam Penggantian</a>
        <a href="<?= $buildHistoryPill('completed') ?>"
           class="jfn-status-pill <?= in_array($normRetStatus, ['completed', 'selesai'], true) ? 'is-active' : '' ?>">Selesai</a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/receipts') ?>" id="receiptFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <?php if ($activeTab === 'return_history' && $normRetStatus !== ''): ?>
      <input type="hidden" name="return_status" value="<?= esc($filters['return_status'] ?? '') ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $activeTab === 'ir_history' ? 'col-lg-3' : ($activeTab === 'return_history' ? 'col-lg-4' : 'col-lg-8') ?>">
        <label for="receiptSearchQ" class="form-label jfn-label">Pencarian</label>
        <input type="text"
               id="receiptSearchQ"
               name="q"
               class="form-control"
               placeholder="<?= $activeTab === 'return_history' ? 'Cari No. RR, Retur, SO, atau customer...' : ($activeTab === 'return_queue' ? 'Cari No. Retur, DO, SO, atau customer...' : 'Cari No. IR Receipt, IR, PRO, SO, atau produk...') ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <?php if ($activeTab === 'ir_queue'): ?>
        <div class="col-12 col-md-6 col-lg-3">
          <label for="receiptQueueType" class="form-label jfn-label">Jenis Antrean</label>
          <select id="receiptQueueType" name="queue_type" class="form-select">
            <option value="">Semua Jenis</option>
            <option value="IR_INITIAL" <?= ($filters['queue_type'] ?? '') === 'IR_INITIAL' ? 'selected' : '' ?>>IR Awal</option>
            <option value="HOLD_RESOLUTION" <?= ($filters['queue_type'] ?? '') === 'HOLD_RESOLUTION' ? 'selected' : '' ?>>Penyelesaian Hold</option>
          </select>
        </div>
      <?php elseif ($activeTab === 'ir_history'): ?>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptTypeFilter" class="form-label jfn-label">Jenis</label>
          <select id="receiptTypeFilter" name="receipt_type" class="form-select">
            <option value="">Semua Jenis</option>
            <option value="initial" <?= ($filters['receipt_type'] ?? '') === 'initial' ? 'selected' : '' ?>>IR Awal</option>
            <option value="hold" <?= ($filters['receipt_type'] ?? '') === 'hold' ? 'selected' : '' ?>>Penyelesaian Hold</option>
          </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptCatFilter" class="form-label jfn-label">Kategori Gudang</label>
          <select id="receiptCatFilter" name="qc_category" class="form-select">
            <option value="">Semua Kategori</option>
            <option value="ACCEPTED" <?= ($filters['qc_category'] ?? '') === 'ACCEPTED' ? 'selected' : '' ?>>Masuk WH-FG</option>
            <option value="REJECTED" <?= ($filters['qc_category'] ?? '') === 'REJECTED' ? 'selected' : '' ?>>Masuk WH-DEFECT</option>
          </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptStartDate" class="form-label jfn-label">Tgl Mulai</label>
          <input type="date" id="receiptStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="receiptEndDate" class="form-label jfn-label">Tgl Akhir</label>
          <input type="date" id="receiptEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php elseif ($activeTab === 'return_queue'): ?>
        <div class="col-12 col-md-6 col-lg-3">
          <label for="receiptApprovedDate" class="form-label jfn-label">Tanggal Disetujui</label>
          <input type="date" id="receiptApprovedDate" name="approved_date" class="form-control" value="<?= esc($filters['approved_date'] ?? '') ?>">
        </div>
      <?php else: ?>
        <div class="col-12 col-md-4 col-lg-3">
          <label for="receiptLocationFilter" class="form-label jfn-label">Lokasi WH-DEFECT</label>
          <select id="receiptLocationFilter" name="location_code" class="form-select">
            <option value="">Semua Lokasi WH-DEFECT</option>
            <?php foreach ($defectLocations as $loc): ?>
              <option value="<?= esc((string) $loc['code']) ?>" <?= ($filters['location_code'] ?? '') === (string) $loc['code'] ? 'selected' : '' ?>>
                <?= esc((string) $loc['code']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
          <label for="receiptStartDate" class="form-label jfn-label">Tgl Mulai</label>
          <input type="date" id="receiptStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-4 col-lg-2">
          <label for="receiptEndDate" class="form-label jfn-label">Tgl Akhir</label>
          <input type="date" id="receiptEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>
      <?php endif; ?>

      <div class="col-12 col-md-4 col-lg-1">
        <button type="submit" class="btn-jfn-primary w-100">Filter</button>
      </div>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- TAB 1: ANTREAN IR RECEIPT -->
  <?php if ($activeTab === 'ir_queue'): ?>
    <?php $rows = $data['rows'] ?? []; ?>
    <?php if ($rows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Tidak ada antrean IR Receipt menunggu.</p>
        <p class="jfn-caption mb-0">Seluruh hasil Inspection Report dan penyelesaian Hold QC telah diposting ke gudang.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Ref. IR &amp; Tanggal</th>
              <th>Jenis</th>
              <th>PRO &amp; Produk</th>
              <th>Alokasi SO (FIFO)</th>
              <th class="jfn-num">Accepted</th>
              <th class="jfn-num">Hold (QC)</th>
              <th class="jfn-num">Rejected</th>
              <th>Satuan</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
              $isHoldRes = ($row['queue_type'] ?? '') === 'HOLD_RESOLUTION';
              [$dtStr, $tmStr] = $fmtDateTime($isHoldRes ? ($row['resolved_at'] ?? null) : ($row['inspected_at'] ?? null));
              $formUrl = site_url('warehouse/receipts/ir/' . (int) $row['inspection_report_id'] . '/form')
                  . ($isHoldRes ? '?hold_resolution_id=' . (int) $row['hold_resolution_id'] : '');
              $soList = $row['so_preview_list'] ?? [];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $row['ir_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc($dtStr . ($tmStr !== '' ? ' ' . $tmStr : '')) ?></div>
                </td>
                <td class="jfn-nowrap">
                  <?php if ($isHoldRes): ?>
                    <span class="jfn-chip jfn-chip-blue">Penyelesaian Hold</span>
                    <div class="jfn-caption mt-1"><?= esc(($row['resolution_type'] ?? '') === 'RELEASE_ACCEPTED' ? 'Release Accepted' : 'Confirm Rejected') ?></div>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">IR Awal</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="jfn-mono fw-semibold"><?= esc((string) $row['pro_number']) ?></div>
                  <div class="fw-medium"><?= esc((string) $row['item_name']) ?></div>
                </td>
                <td>
                  <?php if ($soList === []): ?>
                    <span class="text-secondary">—</span>
                  <?php else: ?>
                    <?php foreach ($soList as $soNum): ?>
                      <span class="jfn-doc-pill jfn-doc-so mb-1"><?= esc($soNum) ?></span>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-bold text-success"><?= esc($fmtQty((string) ($row['postable_accepted'] ?? '0'))) ?></td>
                <td class="jfn-num">
                  <?php if (bccomp((string) ($row['qty_hold'] ?? '0'), '0.0000', 4) > 0): ?>
                    <span class="jfn-chip jfn-chip-amber"><?= esc($fmtQty((string) $row['qty_hold'])) ?></span>
                  <?php else: ?>
                    <span class="text-secondary">0,00</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-semibold text-danger"><?= esc($fmtQty((string) ($row['postable_rejected'] ?? '0'))) ?></td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canPost): ?>
                    <a href="<?= $formUrl ?>" class="btn-jfn-primary btn-jfn-sm">Proses Terima &rarr;</a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Khusus Gudang</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 2: RIWAYAT IR RECEIPT -->
  <?php elseif ($activeTab === 'ir_history'): ?>
    <?php
    $items      = $data['items'] ?? [];
    $pagination = $data['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
    ?>
    <?php if ($items === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Belum ada riwayat IR Receipt yang sesuai filter.</p>
        <p class="jfn-caption mb-0">Coba ubah kata kunci pencarian atau rentang tanggal penerimaan.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>No. IR Receipt &amp; Tanggal</th>
              <th>Ref. IR</th>
              <th>Jenis</th>
              <th>Produk Jadi</th>
              <th>Sales Order</th>
              <th class="jfn-num">Masuk WH-FG</th>
              <th class="jfn-num">Masuk WH-DEFECT</th>
              <th>Satuan</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <?php
              [$dtStr, $tmStr] = $fmtDateTime($item['created_at'] ?? null);
              $isHoldPost = ! empty($item['hold_resolution_id']);
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div class="jfn-mono fw-semibold"><?= esc((string) $item['ir_receipt_number']) ?></div>
                  <div class="jfn-caption"><?= esc($fmtDate((string) $item['receipt_date']) . ($tmStr !== '' ? ' ' . $tmStr : '')) ?></div>
                </td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) $item['ir_number']) ?></span></td>
                <td class="jfn-nowrap">
                  <?php if ($isHoldPost): ?>
                    <span class="jfn-chip jfn-chip-blue">Penyelesaian Hold</span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">IR Awal</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="fw-medium"><?= esc((string) $item['item_name']) ?></div>
                  <div class="jfn-mono jfn-caption"><?= esc((string) $item['item_code']) ?></div>
                </td>
                <td>
                  <?php if (empty($item['so_numbers'])): ?>
                    <span class="text-secondary">—</span>
                  <?php else: ?>
                    <?php foreach ($item['so_numbers'] as $soNum): ?>
                      <span class="jfn-doc-pill jfn-doc-so mb-1"><?= esc($soNum) ?></span>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </td>
                <td class="jfn-num fw-bold text-success"><?= esc($fmtQty((string) ($item['fg_qty'] ?? '0'))) ?></td>
                <td class="jfn-num fw-semibold <?= bccomp((string) ($item['defect_qty'] ?? '0'), '0.0000', 4) > 0 ? 'text-danger' : 'text-secondary' ?>">
                  <?= esc($fmtQty((string) ($item['defect_qty'] ?? '0'))) ?>
                </td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($item['unit_code'] ?? 'PCS')) ?></td>
                <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-green">Selesai</span></td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url('warehouse/receipts/ir/' . (int) $item['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 3: ANTREAN RETURN RECEIPT -->
  <?php elseif ($activeTab === 'return_queue'): ?>
    <?php $rows = $data['rows'] ?? []; ?>
    <?php if ($rows === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Tidak ada antrean Return Receipt menunggu.</p>
        <p class="jfn-caption mb-0">Dokumen retur berstatus Approved dari Manager SO akan otomatis tampil di sini.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>No. Retur</th>
              <th>Ref. DO</th>
              <th>Ref. SO</th>
              <th>Customer</th>
              <th>Barang</th>
              <th class="jfn-num">Qty Retur</th>
              <th>Satuan</th>
              <th>Persetujuan</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php $retItems = $row['items'] ?? []; ?>
              <tr>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $row['return_number']) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($row['do_number'] ?? '-')) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $row['so_number']) ?></span></td>
                <td class="fw-medium"><?= esc((string) $row['customer_name']) ?></td>
                <td>
                  <?php foreach ($retItems as $ri): ?>
                    <div><?= esc((string) $ri['item_name']) ?></div>
                    <div class="jfn-mono jfn-caption">
                      <?= esc((string) $ri['item_code']) ?>
                      <?php if (! empty($ri['default_source_batch_number'])): ?>
                        &bull; Batch Asal: <?= esc((string) $ri['default_source_batch_number']) ?>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </td>
                <td class="jfn-num fw-bold text-danger"><?= esc($fmtQty((string) ($row['total_qty_return_base'] ?? '0'))) ?></td>
                <td class="jfn-nowrap fw-semibold">PCS</td>
                <td>
                  <div class="jfn-caption">Verifikasi: <strong class="text-dark"><?= esc((string) ($row['qc_verified_by_name'] ?? '-')) ?></strong></div>
                  <div class="jfn-caption">ACC: <strong class="text-dark"><?= esc((string) ($row['approved_by_name'] ?? '-')) ?></strong></div>
                </td>
                <td class="text-end jfn-nowrap">
                  <?php if ($canPost): ?>
                    <?php $retId = (int) ($row['sales_return_id'] ?? $row['id'] ?? 0); ?>
                    <a href="<?= site_url('warehouse/receipts/return/' . $retId . '/form') ?>" class="btn-jfn-primary btn-jfn-sm">Proses Terima &rarr;</a>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Khusus Gudang</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  <!-- TAB 4: RIWAYAT RETURN RECEIPT -->
  <?php else: ?>
    <?php
    $items      = $data['items'] ?? [];
    $pagination = $data['pagination'] ?? ['page' => 1, 'total_pages' => 0, 'total' => 0, 'from' => 0, 'to' => 0];
    ?>
    <?php if ($items === []): ?>
      <div class="jfn-empty-state">
        <p class="fw-semibold mb-1">Belum ada riwayat Return Receipt yang sesuai filter.</p>
        <p class="jfn-caption mb-0">Coba ubah kata kunci pencarian, status tindak lanjut, lokasi, atau rentang tanggal.</p>
      </div>
    <?php else: ?>
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>No. RR</th>
              <th>Ref. Retur</th>
              <th>Ref. SO</th>
              <th>Customer</th>
              <th>Barang</th>
              <th>Lokasi (WH-DEFECT)</th>
              <th>Batch Retur</th>
              <th class="jfn-num">Qty Diterima</th>
              <th>Satuan</th>
              <th>Status Tindak Lanjut</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <?php
              [$dtStr, $tmStr] = $fmtDateTime($item['created_at'] ?? null);
              if ($dtStr === '-') {
                  $dtStr = $fmtDate((string) ($item['receipt_date'] ?? ''));
              }
              $details      = $item['items_detail'] ?? [];
              $firstDetail  = $details[0] ?? null;
              $retStatus    = (string) ($item['return_status'] ?? '');
              $isDoneStatus = $retStatus === 'Completed';
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <div><?= esc($dtStr) ?></div>
                  <?php if ($tmStr !== ''): ?>
                    <div class="jfn-caption"><?= esc($tmStr) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) $item['rr_number']) ?></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $item['return_number']) ?></span></td>
                <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $item['so_number']) ?></span></td>
                <td class="fw-medium"><?= esc((string) $item['customer_name']) ?></td>
                <td>
                  <?php if ($firstDetail !== null): ?>
                    <?php foreach ($details as $d): ?>
                      <div><?= esc((string) $d['item_name']) ?></div>
                      <div class="jfn-mono jfn-caption"><?= esc((string) $d['item_code']) ?></div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <span class="text-secondary">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td class="jfn-mono jfn-nowrap">
                  <?php if ($details !== []): ?>
                    <?= esc(implode(', ', array_unique(array_column($details, 'location_code')))) ?>
                  <?php else: ?>
                    &mdash;
                  <?php endif; ?>
                </td>
                <td class="jfn-mono jfn-nowrap">
                  <?= ! empty($item['batches']) ? esc(implode(', ', $item['batches'])) : '&mdash;' ?>
                </td>
                <td class="jfn-num jfn-nowrap">
                  <div class="fw-bold text-success"><?= esc($fmtQty((string) ($item['total_qty'] ?? '0'))) ?></div>
                  <?php if ($firstDetail !== null): ?>
                    <div class="jfn-caption">Klaim: <?= esc($fmtCompactQty((string) $firstDetail['qty_return'])) ?> <?= esc((string) $firstDetail['claim_unit_code']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="jfn-nowrap fw-semibold"><?= esc((string) ($firstDetail['base_unit_code'] ?? 'PCS')) ?></td>
                <td class="jfn-nowrap">
                  <?php if ($isDoneStatus): ?>
                    <span class="jfn-chip jfn-chip-green">Selesai</span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-amber">Proses Penggantian</span>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <a href="<?= site_url('warehouse/receipts/return/' . (int) $item['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <!-- Pagination for History Tabs -->
  <?php if ($isHistoryTab && ($pagination['total_pages'] ?? 0) > 1): ?>
    <div class="jfn-pagination">
      <div class="jfn-caption">
        Menampilkan <?= (int) $pagination['from'] ?>–<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> dokumen
      </div>
      <div class="d-flex flex-wrap gap-1">
        <?php for ($p = 1; $p <= (int) $pagination['total_pages']; $p++): ?>
          <?php
          $qParams         = $filters;
          $qParams['page'] = $p;
          $pageUrl         = site_url('warehouse/receipts?' . http_build_query(array_filter($qParams, static fn ($v): bool => $v !== '')));
          ?>
          <a href="<?= $pageUrl ?>" class="jfn-page-btn <?= $p === (int) $pagination['page'] ? 'is-active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    </div>
  <?php endif; ?>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receipts.js') ?>"></script>
<?= $this->endSection() ?>
