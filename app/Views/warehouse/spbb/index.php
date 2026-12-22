<?php
/**
 * Antrean & Daftar SPBB FEFO (Domain D2 / UC-16)
 * Lokasi: app/Views/warehouse/spbb/index.php
 */

$activeTab   = $tab ?? 'queue';
$isHistory   = $activeTab === 'history';
$kpiData     = $kpi ?? [];
$proGroups   = $isHistory ? ($historyData['pro_groups'] ?? []) : ($queueData['pro_groups'] ?? []);
$totalRows   = $isHistory ? (int) ($historyData['total_spbb_docs'] ?? 0) : (int) ($queueData['total_rows'] ?? 0);
$totalPros   = $isHistory ? (int) (($historyData['pagination']['total'] ?? count($proGroups))) : (int) ($queueData['total_pros'] ?? count($proGroups));
$pagination  = $historyData['pagination'] ?? ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0];
$proOptions  = $historyData['pro_options'] ?? [];
$pendingTotal = (int) ($kpiData['pending_total'] ?? 0);

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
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

$typeChip = static function (string $type): array {
    return match ($type) {
        'LANJUTAN' => ['jfn-chip-amber', 'LANJUTAN'],
        'WO_QC'    => ['jfn-chip-bluegray', 'WO-QC'],
        default    => ['jfn-chip jfn-doc-ret', 'AWAL'],
    };
};

$proTypeChip = static function (string $proType): array {
    return match ($proType) {
        'KONSOLIDASI'    => ['jfn-chip-blue', 'Konsolidasi'],
        'TAMBAHAN_RETUR' => ['jfn-chip-red', 'Tambahan Retur'],
        default          => ['jfn-chip-amber', 'Tunggal'],
    };
};

$stockChip = static function (string $status): array {
    return match ($status) {
        'SPLIT_BATCH' => ['jfn-chip-amber', 'Split Batch'],
        'STOK_KURANG' => ['jfn-chip-red', 'Stok Kurang'],
        default       => ['jfn-chip-green', 'Stok Cukup'],
    };
};

$tabs = [
    'queue'    => "Antrean Menunggu ({$pendingTotal})",
    'awal'     => 'SPBB Awal',
    'lanjutan' => 'SPBB Lanjutan',
    'wo_qc'    => 'SPBB WO-QC',
    'history'  => 'Riwayat SPBB',
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-spbb.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Pengeluaran Bahan Baku (SPBB FEFO)</h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= $isHistory
          ? 'Riwayat dokumen SPBB yang telah diposting dan siap cetak PDF'
          : 'Antrean permintaan bahan baku untuk produksi dan perlengkapan inspeksi QC' ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <span class="jfn-chip jfn-chip-green d-inline-flex align-items-center gap-2" title="Antrean diperbarui otomatis setiap 5 detik">
      <span class="jfn-live-dot" aria-hidden="true"></span>
      <span>Otomatis</span>
    </span>
    <a href="<?= site_url('warehouse/spbb?' . http_build_query(['tab' => $activeTab])) ?>" class="btn-jfn-secondary" data-jfn-realtime-refresh>
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
      </svg>
      <span><?= $isHistory ? 'Perbarui Data' : 'Perbarui Antrean' ?></span>
    </a>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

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

<!-- 2. Row 1 — 4 KPI Cards -->
<section aria-label="Ringkasan Antrean SPBB FEFO" data-jfn-realtime-section="kpi">
  <div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">SPBB Awal</div>
        <div class="jfn-kpi-value"><?= (int) ($kpiData['pending_awal'] ?? 0) ?> Antrean</div>
        <div class="jfn-kpi-caption">Permintaan awal Work Order</div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title">SPBB Lanjutan</div>
        <div class="jfn-kpi-value"><?= (int) ($kpiData['pending_lanjutan'] ?? 0) ?> Antrean</div>
        <div class="jfn-kpi-caption">Tambahan bahan produksi</div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--slate">
        <div class="jfn-kpi-title">SPBB WO-QC</div>
        <div class="jfn-kpi-value"><?= (int) ($kpiData['pending_wo_qc'] ?? 0) ?> Antrean</div>
        <div class="jfn-kpi-caption">Perlengkapan inspeksi mutu</div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title">SPBB Selesai Bulan Ini</div>
        <div class="jfn-kpi-value"><?= (int) ($kpiData['posted_month_docs'] ?? 0) ?> Dokumen</div>
        <div class="jfn-kpi-caption">
          <?= (int) ($kpiData['posted_month_pros'] ?? 0) ?> PRO &bull; Periode <?= esc((string) ($kpiData['period_label'] ?? '-')) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Main Card: Segmented Tabs + Filters + PRO Group Accordions -->
<section class="jfn-card" aria-label="Antrean & Daftar SPBB FEFO" data-jfn-realtime-queue="5000" data-live-refresh-zone="d2-spbb-list" data-live-domain="D2">
  <!-- Segmented Tabs -->
  <div class="jfn-spbb-tabs" role="tablist" aria-label="Filter Kategori Antrean SPBB" data-jfn-realtime-section="tabs">
    <?php foreach ($tabs as $tabKey => $tabLabel): ?>
      <a href="<?= site_url('warehouse/spbb?tab=' . urlencode($tabKey)) ?>"
         role="tab"
         aria-selected="<?= $activeTab === $tabKey ? 'true' : 'false' ?>"
         class="jfn-spbb-tab <?= $activeTab === $tabKey ? 'is-active' : '' ?>">
        <?= esc($tabLabel) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Filter Row -->
  <form method="get" action="<?= site_url('warehouse/spbb') ?>" id="spbbFilterForm" class="mb-3">
    <input type="hidden" name="tab" value="<?= esc($activeTab) ?>">
    <div class="row g-2 align-items-end">
      <div class="col-12 <?= $isHistory ? 'col-lg-3' : 'col-lg-5' ?>">
        <label for="spbbSearchQ" class="form-label jfn-label">Pencarian</label>
        <input type="text"
               id="spbbSearchQ"
               name="q"
               class="form-control"
               placeholder="<?= $isHistory ? 'Cari No. SPBB, PRO, WO, atau Batch...' : 'Cari No. WO, PRO, SPBB, atau Bahan...' ?>"
               value="<?= esc($filters['q'] ?? '') ?>">
      </div>

      <?php if ($isHistory): ?>
        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbFilterType" class="form-label jfn-label">Tipe SPBB</label>
          <select id="spbbFilterType" name="spbb_type" class="form-select">
            <option value="">Semua Tipe</option>
            <option value="AWAL" <?= ($filters['spbb_type'] ?? '') === 'AWAL' ? 'selected' : '' ?>>AWAL</option>
            <option value="LANJUTAN" <?= ($filters['spbb_type'] ?? '') === 'LANJUTAN' ? 'selected' : '' ?>>LANJUTAN</option>
            <option value="WO_QC" <?= ($filters['spbb_type'] ?? '') === 'WO_QC' ? 'selected' : '' ?>>WO-QC</option>
          </select>
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbFilterPro" class="form-label jfn-label">No. PRO</label>
          <select id="spbbFilterPro" name="pro_id" class="form-select">
            <option value="">Semua PRO</option>
            <?php foreach ($proOptions as $opt): ?>
              <option value="<?= (int) $opt['pro_id'] ?>" <?= (string) $opt['pro_id'] === ($filters['pro_id'] ?? '') ? 'selected' : '' ?>>
                <?= esc($opt['pro_number']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbStartDate" class="form-label jfn-label">Tgl Mulai</label>
          <input type="date" id="spbbStartDate" name="start_date" class="form-control" value="<?= esc($filters['start_date'] ?? '') ?>">
        </div>

        <div class="col-6 col-md-3 col-lg-2">
          <label for="spbbEndDate" class="form-label jfn-label">Tgl Akhir</label>
          <input type="date" id="spbbEndDate" name="end_date" class="form-control" value="<?= esc($filters['end_date'] ?? '') ?>">
        </div>

        <div class="col-12 col-lg-1">
          <button type="submit" class="btn-jfn-primary w-100">Filter</button>
        </div>
      <?php else: ?>
        <?php if ($activeTab === 'queue'): ?>
          <div class="col-6 col-md-4 col-lg-3">
            <label for="spbbFilterType" class="form-label jfn-label">Tipe SPBB</label>
            <select id="spbbFilterType" name="spbb_type" class="form-select">
              <option value="">Semua Tipe</option>
              <option value="AWAL" <?= ($filters['spbb_type'] ?? '') === 'AWAL' ? 'selected' : '' ?>>AWAL</option>
              <option value="LANJUTAN" <?= ($filters['spbb_type'] ?? '') === 'LANJUTAN' ? 'selected' : '' ?>>LANJUTAN</option>
              <option value="WO_QC" <?= ($filters['spbb_type'] ?? '') === 'WO_QC' ? 'selected' : '' ?>>WO-QC</option>
            </select>
          </div>
        <?php endif; ?>

        <div class="col-6 col-md-4 col-lg-3">
          <label for="spbbFilterLevel" class="form-label jfn-label">Level Produksi</label>
          <select id="spbbFilterLevel" name="wo_type" class="form-select">
            <option value="">Semua Level</option>
            <option value="L1" <?= ($filters['wo_type'] ?? '') === 'L1' ? 'selected' : '' ?>>L1 Penggorengan</option>
            <option value="L2" <?= ($filters['wo_type'] ?? '') === 'L2' ? 'selected' : '' ?>>L2 Pembumbuan</option>
            <option value="L3" <?= ($filters['wo_type'] ?? '') === 'L3' ? 'selected' : '' ?>>L3 Pengemasan</option>
            <option value="QC" <?= ($filters['wo_type'] ?? '') === 'QC' ? 'selected' : '' ?>>Inspeksi Mutu (WO-QC)</option>
          </select>
        </div>

        <div class="col-12 col-md-4 col-lg-1">
          <button type="submit" class="btn-jfn-primary w-100">Filter</button>
        </div>
      <?php endif; ?>
    </div>
  </form>

  <div data-jfn-realtime-section="list">
  <!-- PRO Group Accordions -->
  <?php if ($proGroups === []): ?>
    <div class="jfn-empty-state">
      <p class="fw-semibold mb-1">
        <?= $isHistory ? 'Belum ada riwayat SPBB Posted yang sesuai filter.' : 'Tidak ada antrean SPBB menunggu pada kategori ini.' ?>
      </p>
      <p class="jfn-caption mb-0">
        <?= $isHistory ? 'Sesuaikan kata kunci, tipe SPBB, atau rentang tanggal posting.' : 'Permintaan SPBB baru akan muncul otomatis saat Production Staff merilis Work Order atau mengajukan SPBB Lanjutan.' ?>
      </p>
    </div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($proGroups as $gIdx => $group): ?>
        <?php
        [$proChipClass, $proChipLabel] = $proTypeChip((string) ($group['pro_type'] ?? 'TUNGGAL'));
        $isCollapsed = $isHistory && $gIdx > 0;
        $firstRowId  = (int) ($group['rows'][0]['spbb_id'] ?? 0);
        ?>
        <div class="jfn-pro-group <?= $isCollapsed ? 'is-collapsed' : '' ?>">
          <div class="jfn-pro-group-header">
            <button type="button"
                    class="jfn-pro-group-toggle js-pro-accordion-toggle"
                    aria-expanded="<?= $isCollapsed ? 'false' : 'true' ?>">
              <svg class="jfn-pro-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
              </svg>
              <span class="jfn-mono fw-bold"><?= esc($group['pro_number']) ?></span>
              <span class="jfn-chip <?= esc($proChipClass) ?>"><?= esc($proChipLabel) ?></span>
              <span style="font-size:15px;">
                <span class="jfn-mono jfn-caption"><?= esc($group['fg_code']) ?></span>
                &bull; <?= esc($group['fg_name']) ?>
                (Target <?= esc(number_format((float) $group['pro_qty_target'], 0, ',', '.')) ?> PCS)
              </span>
            </button>

            <div class="d-flex align-items-center gap-2 flex-wrap">
              <?php if ($isHistory): ?>
                <?php
                [$minD] = $fmtDateTime($group['min_posted_at'] ?? null);
                [$maxD] = $fmtDateTime($group['max_posted_at'] ?? null);
                $periodStr = $minD === $maxD ? $minD : ($minD . ' – ' . $maxD);
                ?>
                <span class="jfn-chip jfn-chip-gray"><?= (int) ($group['spbb_count'] ?? count($group['rows'])) ?> SPBB Posted</span>
                <span class="jfn-caption jfn-nowrap"><?= esc($periodStr) ?></span>
                <?php if ($firstRowId > 0): ?>
                  <a href="<?= site_url("warehouse/spbb/{$firstRowId}?mode=pro&origin=pro") ?>" class="btn-jfn-secondary btn-jfn-sm">
                    Rekap PRO
                  </a>
                <?php endif; ?>
                <?php if (! empty($canProcess)): ?>
                  <a href="<?= site_url('warehouse/spbb/pro/' . (int) $group['pro_id'] . '/export/pdf') ?>" class="btn-jfn-danger-outline btn-jfn-sm">
                    Export PDF
                  </a>
                <?php endif; ?>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-amber"><?= count($group['rows']) ?> Antrean Menunggu</span>
              <?php endif; ?>
            </div>
          </div>

          <div class="jfn-pro-group-body">
            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <?php if ($isHistory): ?>
                      <th>No. SPBB</th>
                      <th>Tipe</th>
                      <th>SPBB Induk</th>
                      <th>Level WO</th>
                      <th>Bahan / Item</th>
                      <th>Alur Gudang</th>
                      <th>Batch FEFO</th>
                      <th class="jfn-num">Qty Keluar</th>
                      <th>Satuan</th>
                      <th>Tgl Posting</th>
                      <th class="text-end">Aksi</th>
                    <?php else: ?>
                      <th>Dokumen Acuan</th>
                      <th>Tipe</th>
                      <th>SPBB Induk</th>
                      <th>Level</th>
                      <th>Alur Gudang</th>
                      <th>Bahan / Item</th>
                      <th class="jfn-num">Qty</th>
                      <th>Satuan</th>
                      <th>Status Stok</th>
                      <th class="text-end">Aksi</th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['rows'] as $row): ?>
                    <?php
                    [$tClass, $tLabel] = $typeChip((string) $row['spbb_type']);
                    $isQc       = $row['spbb_type'] === 'WO_QC';
                    $primaryIt  = $row['primary_item'];
                    $extraCount = (int) ($row['extra_item_count'] ?? 0);
                    ?>
                    <tr>
                      <?php if ($isHistory): ?>
                        <td class="jfn-nowrap">
                          <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '?mode=single') ?>" class="jfn-doc-pill jfn-doc-spbb">
                            <?= esc($row['spbb_number']) ?>
                          </a>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip <?= esc($tClass) ?>"><?= esc($tLabel) ?></span></td>
                        <td class="jfn-nowrap">
                          <?php if (! empty($row['parent_spbb_number'])): ?>
                            <span class="jfn-doc-pill jfn-doc-ret"><?= esc($row['parent_spbb_number']) ?></span>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="fw-semibold jfn-mono">WO-<?= esc($row['wo_type']) ?></div>
                          <div class="jfn-caption"><?= esc($row['level_name']) ?></div>
                        </td>
                        <td>
                          <?php if ($primaryIt !== null): ?>
                            <div class="jfn-mono jfn-caption"><?= esc($primaryIt['item_code']) ?></div>
                            <div class="fw-medium">
                              <?= esc($primaryIt['item_name']) ?>
                              <?php if ($extraCount > 0): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1">+<?= $extraCount ?> item</span>
                              <?php endif; ?>
                            </div>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="jfn-flow-stack">
                            <div class="jfn-flow-pills">
                              <span class="jfn-flow-badge">WH-RM</span>
                              <span class="<?= $isQc ? 'jfn-flow-arrow--qc' : 'jfn-flow-arrow' ?>">&rarr;</span>
                              <span class="jfn-flow-badge <?= $isQc ? 'jfn-flow-badge--qc' : 'jfn-flow-badge--prod' ?>">
                                <?= $isQc ? 'Tim QC' : 'WH-PROD' ?>
                              </span>
                            </div>
                            <span class="jfn-caption"><?= $isQc ? 'Keluar Langsung' : 'Pindah ke Gudang Produksi' ?></span>
                          </div>
                        </td>
                        <td class="jfn-nowrap jfn-mono">
                          <?php if (! empty($row['batch_summary'])): ?>
                            <?= esc(implode(', ', $row['batch_summary'])) ?>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-num fw-bold"><?= esc($fmtQty($row['total_qty_issued'])) ?></td>
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                        <?php [$pDate, $pTime] = $fmtDateTime($row['posted_at']); ?>
                        <td class="jfn-nowrap">
                          <div><?= esc($pDate) ?></div>
                          <?php if ($pTime !== ''): ?>
                            <div class="jfn-caption"><?= esc($pTime) ?></div>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-nowrap text-end">
                          <div class="d-inline-flex align-items-center gap-1">
                            <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '?mode=single') ?>" class="btn-jfn-secondary btn-jfn-sm">
                              Detail &amp; Pratinjau
                            </a>
                            <?php if (! empty($canProcess)): ?>
                              <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '/export/pdf?mode=single') ?>" class="btn-jfn-danger-outline btn-jfn-sm" title="Export PDF SPBB Satuan">
                                Export PDF
                              </a>
                            <?php endif; ?>
                          </div>
                        </td>
                      <?php else: ?>
                        <td class="jfn-nowrap">
                          <span class="jfn-mono fw-semibold"><?= esc($row['doc_ref']) ?></span>
                          <?php if ($row['spbb_type'] !== 'LANJUTAN'): ?>
                            <div class="jfn-caption jfn-mono"><?= esc($row['spbb_number']) ?></div>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-nowrap"><span class="jfn-chip <?= esc($tClass) ?>"><?= esc($tLabel) ?></span></td>
                        <td class="jfn-nowrap">
                          <?php if (! empty($row['parent_spbb_number'])): ?>
                            <span class="jfn-doc-pill jfn-doc-ret"><?= esc($row['parent_spbb_number']) ?></span>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="fw-medium"><?= esc($row['wo_type'] . ' ' . $row['level_name']) ?></span>
                        </td>
                        <td>
                          <div class="jfn-flow-stack">
                            <div class="jfn-flow-pills">
                              <span class="jfn-flow-badge">WH-RM</span>
                              <span class="<?= $isQc ? 'jfn-flow-arrow--qc' : 'jfn-flow-arrow' ?>">&rarr;</span>
                              <span class="jfn-flow-badge <?= $isQc ? 'jfn-flow-badge--qc' : 'jfn-flow-badge--prod' ?>">
                                <?= $isQc ? 'Tim QC' : 'WH-PROD' ?>
                              </span>
                            </div>
                            <span class="jfn-caption"><?= $isQc ? 'Keluar Langsung (Tanpa WH-PROD)' : 'Pindah ke Gudang Produksi' ?></span>
                          </div>
                        </td>
                        <td>
                          <?php if ($primaryIt !== null): ?>
                            <div class="jfn-mono jfn-caption"><?= esc($primaryIt['item_code']) ?></div>
                            <div class="fw-medium">
                              <?= esc($primaryIt['item_name']) ?>
                              <?php if ($extraCount > 0): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1">+<?= $extraCount ?> item</span>
                              <?php endif; ?>
                            </div>
                          <?php else: ?>
                            <span class="jfn-caption">-</span>
                          <?php endif; ?>
                        </td>
                        <td class="jfn-num fw-bold"><?= esc($fmtQty($row['total_qty'])) ?></td>
                        <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($row['unit_code']) ?></td>
                        <td class="jfn-nowrap">
                          <?php [$sClass, $sLabel] = $stockChip((string) $row['stock_status']); ?>
                          <span class="jfn-chip <?= esc($sClass) ?>"><?= esc($sLabel) ?></span>
                        </td>
                        <td class="jfn-nowrap text-end">
                          <?php if (! empty($canProcess)): ?>
                            <a href="<?= site_url('warehouse/spbb/' . (int) $row['spbb_id'] . '/process') ?>" class="btn-jfn-primary btn-jfn-sm">
                              Proses &rarr;
                            </a>
                          <?php else: ?>
                            <span class="jfn-chip jfn-chip-gray">Menunggu Gudang</span>
                          <?php endif; ?>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Summary / Pagination Footer -->
    <?php if ($isHistory): ?>
      <?php
      $currPage   = (int) ($pagination['page'] ?? 1);
      $totalPages = (int) ($pagination['total_pages'] ?? 1);
      $fromRow    = (int) ($pagination['from'] ?? 0);
      $toRow      = (int) ($pagination['to'] ?? 0);
      $baseParams = array_filter([
          'tab'        => 'history',
          'q'          => $filters['q'] ?? '',
          'spbb_type'  => $filters['spbb_type'] ?? '',
          'pro_id'     => $filters['pro_id'] ?? '',
          'start_date' => $filters['start_date'] ?? '',
          'end_date'   => $filters['end_date'] ?? '',
      ], static fn ($v): bool => $v !== '');
      ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
        <span class="jfn-caption">
          Menampilkan <?= $fromRow ?>&ndash;<?= $toRow ?> dari <?= $totalPros ?> Production Order (<?= $totalRows ?> Dokumen SPBB)
        </span>
        <?php if ($totalPages > 1): ?>
          <div class="d-flex align-items-center gap-1 flex-wrap">
            <?php if ($currPage > 1): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $currPage - 1]))) ?>" class="btn-jfn-secondary btn-jfn-sm">Sebelumnya</a>
            <?php else: ?>
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Sebelumnya</button>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $p]))) ?>"
                 class="<?= $p === $currPage ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>

            <?php if ($currPage < $totalPages): ?>
              <a href="<?= site_url('warehouse/spbb?' . http_build_query(array_merge($baseParams, ['page' => $currPage + 1]))) ?>" class="btn-jfn-secondary btn-jfn-sm">Berikutnya</a>
            <?php else: ?>
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" disabled>Berikutnya</button>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="mt-3 jfn-caption">
        Menampilkan <?= $totalRows ?> antrean pada <?= $totalPros ?> Production Order aktif
      </div>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-spbb.js') ?>"></script>
<?= $this->endSection() ?>
