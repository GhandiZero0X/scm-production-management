<?php
/**
 * Proses & Posting SPBB FEFO (Adaptif: AWAL, LANJUTAN, WO_QC — Domain D2 / UC-16)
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
$isWoQc     = $spbbType === 'WO_QC';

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
    'LANJUTAN' => "Posting SPBB Lanjutan — {$spbbNumber}",
    'WO_QC'    => "Posting SPBB WO-QC — {$spbbNumber}",
    default    => "Posting SPBB FEFO — {$spbbNumber}",
};

$badgeClass = match ($spbbType) {
    'LANJUTAN' => 'jfn-chip-amber',
    'WO_QC'    => 'jfn-chip-bluegray',
    default    => 'jfn-chip jfn-doc-ret',
};

$badgeLabel = match ($spbbType) {
    'LANJUTAN' => 'SPBB LANJUTAN',
    'WO_QC'    => 'SPBB WO-QC',
    default    => 'SPBB AWAL',
};

$typeInputLabel = match ($spbbType) {
    'LANJUTAN' => 'SPBB Lanjutan',
    'WO_QC'    => 'SPBB WO-QC',
    default    => 'SPBB Awal',
};

$topCardTitle = match ($spbbType) {
    'LANJUTAN' => 'Referensi SPBB Induk & Permintaan Tambahan',
    'WO_QC'    => 'Informasi Permintaan Inspeksi QC',
    default    => 'Informasi Dokumen SPBB',
};

$midCardTitle = match ($spbbType) {
    'LANJUTAN' => 'Alokasi Batch Tambahan (FEFO)',
    'WO_QC'    => 'Daftar Perlengkapan Inspeksi QC',
    default    => 'Alokasi Batch Bahan Baku (Urutan FEFO)',
};

$submitLabel = match ($spbbType) {
    'LANJUTAN' => 'Konfirmasi & Posting SPBB Lanjutan',
    'WO_QC'    => 'Posting SPBB WO-QC',
    default    => 'Konfirmasi & Posting SPBB',
};

$processConfig = [
    'postUrl'         => site_url("warehouse/spbb/{$spbbId}/post"),
    'spbbId'          => $spbbId,
    'spbbNumber'      => $spbbNumber,
    'spbbType'        => $spbbType,
    'whProdLocations' => $whProdLocations,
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
      &larr; Kembali ke antrean
    </a>
  </div>
</div>

<?php if (! empty($data['all_sufficient']) === false): ?>
  <div class="jfn-alert jfn-alert-warning" role="alert">
    <span>
      <strong>Peringatan Saldo WH-RM:</strong> Sebagian item memiliki saldo aktif (non-Expired) yang belum mencukupi permintaan. Posting hanya dapat dilakukan apabila seluruh permintaan item terpenuhi dari batch aktif.
    </span>
  </div>
<?php endif; ?>

<form id="spbbProcessForm" novalidate>
  <!-- 2. Panel 1 — Informasi Dokumen / Referensi -->
  <section class="jfn-info-card mb-3" aria-label="<?= esc($topCardTitle) ?>">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span><?= esc($topCardTitle) ?></span>
      </h2>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label">Nomor SPBB</label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc($spbbNumber) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0">Otomatis</span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="spbbTypeInput" class="form-label jfn-label">Tipe SPBB</label>
        <input type="text" id="spbbTypeInput" class="form-control fw-medium" value="<?= esc($typeInputLabel) ?>" readonly>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputPostingDate" class="form-label jfn-label jfn-required">Tanggal Posting</label>
        <input type="date" id="inputPostingDate" name="posting_date" class="form-control" value="<?= esc($todayDate) ?>" required>
      </div>
    </div>

    <div class="row g-3">
      <?php if ($isLanjutan): ?>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">SPBB Induk</div>
          <div class="jfn-kv-value">
            <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($spbb['parent_spbb_number'] ?? '-')) ?></span>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">No. PRO &amp; WO</div>
          <div class="jfn-kv-value jfn-mono fw-semibold">
            <?= esc($wo['pro_number'] . ' • WO-' . $wo['wo_type']) ?>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Pemohon</div>
          <div class="jfn-kv-value fw-semibold"><?= esc((string) ($spbb['requested_by_name'] ?? '-')) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Alur Gudang</div>
          <div class="jfn-kv-value fw-semibold">WH-RM &rarr; WH-PROD</div>
        </div>
      <?php elseif ($isWoQc): ?>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">No. PRO</div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($wo['pro_number']) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">No. WO-QC</div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($wo['wo_number']) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Pemohon QC</div>
          <div class="jfn-kv-value fw-semibold"><?= esc((string) ($spbb['requested_by_name'] ?? '-')) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Alur Mutasi</div>
          <div class="jfn-kv-value fw-semibold">Keluar Langsung dari WH-RM</div>
        </div>
      <?php else: ?>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">No. PRO</div>
          <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($wo['pro_number']) ?></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">No. Work Order</div>
          <div class="jfn-kv-value fw-semibold">
            <span class="jfn-mono"><?= esc($wo['wo_number']) ?></span> &bull; <?= esc($wo['wo_type'] . ' ' . $wo['level_name']) ?>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Produk Target</div>
          <div class="jfn-kv-value fw-semibold">
            <?= esc($wo['fg_name']) ?> &bull; <?= esc(number_format((float) $wo['pro_qty_target'], 0, ',', '.')) ?> PCS
          </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
          <div class="jfn-kv-label">Alur Gudang</div>
          <div class="jfn-kv-value fw-semibold">WH-RM &rarr; WH-PROD</div>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($isLanjutan): ?>
      <div class="jfn-spbb-reason-box mt-3">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#B45309" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1" aria-hidden="true">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <div>
          <strong>Alasan Kekurangan:</strong> <?= esc((string) ($spbb['request_notes'] ?? '-')) ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- 3. Panel 2 — Alokasi Batch FEFO / Perlengkapan QC -->
  <section class="jfn-card mb-3" aria-label="<?= esc($midCardTitle) ?>">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span><?= esc($midCardTitle) ?></span>
        </h2>
        <div class="jfn-caption">
          <?= $isWoQc
              ? 'Item consumable inspeksi dikeluarkan langsung dari WH-RM ke Tim QC tanpa masuk ke WH-PROD.'
              : 'Batch diurutkan otomatis berdasarkan tanggal kedaluwarsa terdekat (FEFO). Batch Expired diblokir permanen (Qty = 0).' ?>
        </div>
      </div>
    </div>

    <?php if ($isWoQc): ?>
      <!-- WO_QC Unified Table (Tanpa lokasi tujuan WH-PROD) -->
      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table" id="spbbWoQcTable">
          <thead>
            <tr>
              <th>Kode Item</th>
              <th>Nama Item</th>
              <th>Lokasi Asal WH-RM</th>
              <th>Batch/Lot</th>
              <th>Tgl Kedaluwarsa</th>
              <th>Status Umur</th>
              <th class="jfn-num">Saldo Tersedia</th>
              <th class="jfn-num">Qty Diminta</th>
              <th class="jfn-num">Qty Keluar</th>
              <th>Satuan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($itemGroups as $ig): ?>
              <?php
              $batches = $ig['fefo']['batches'] ?? [];
              if ($batches === []):
              ?>
                <tr class="jfn-spbb-expired-row">
                  <td class="jfn-mono fw-semibold"><?= esc($ig['item_code']) ?></td>
                  <td><?= esc($ig['item_name']) ?></td>
                  <td>-</td>
                  <td>-</td>
                  <td>-</td>
                  <td>
                    <span class="jfn-chip jfn-chip-red">Stok Kosong</span>
                    <div class="mt-1">
                      <a class="btn-jfn-danger-outline btn-jfn-sm" href="<?= site_url('warehouse/receiving/create?item_id=' . (int) $ig['item_id'] . '&qty=' . urlencode((string) $ig['qty_requested'])) ?>">+ Terima RM</a>
                    </div>
                  </td>
                  <td class="jfn-num">0,00</td>
                  <td class="jfn-num fw-bold"><?= esc($fmtQty($ig['qty_requested'])) ?></td>
                  <td class="jfn-num">
                    <input type="text" class="form-control form-control-sm jfn-spbb-qty-input" value="0" disabled>
                  </td>
                  <td class="jfn-mono fw-semibold"><?= esc($ig['unit_code']) ?></td>
                </tr>
              <?php
              else:
                  foreach ($batches as $bIdx => $batch):
                      $isExp = ! empty($batch['is_expired']);
                      $badgeChip = $isExp
                          ? 'jfn-chip-red'
                          : ($batch['age_status'] === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green');
              ?>
                <tr class="<?= $isExp ? 'jfn-spbb-expired-row' : '' ?> js-spbb-alloc-row"
                    data-item-id="<?= (int) $ig['item_id'] ?>"
                    data-item-code="<?= esc($ig['item_code']) ?>"
                    data-item-name="<?= esc($ig['item_name']) ?>"
                    data-unit-code="<?= esc($ig['unit_code']) ?>"
                    data-qty-requested="<?= esc($ig['qty_requested']) ?>"
                    data-batch-id="<?= (int) $batch['batch_id'] ?>"
                    data-batch-number="<?= esc($batch['batch_number']) ?>"
                    data-location-id="<?= (int) $batch['location_id'] ?>"
                    data-location-code="<?= esc($batch['location_code']) ?>"
                    data-qty-on-hand="<?= esc($batch['qty_on_hand']) ?>"
                    data-expired="<?= $isExp ? '1' : '0' ?>">
                  <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($ig['item_code']) ?></td>
                  <td class="fw-medium"><?= esc($ig['item_name']) ?></td>
                  <td class="jfn-nowrap jfn-mono"><?= esc($batch['location_code']) ?></td>
                  <td class="jfn-nowrap jfn-mono"><?= esc($batch['batch_number']) ?></td>
                  <td class="jfn-nowrap"><?= esc($fmtDate($batch['expired_date'])) ?></td>
                  <td class="jfn-nowrap"><span class="jfn-chip <?= esc($badgeChip) ?>"><?= esc($batch['status_badge']) ?></span></td>
                  <td class="jfn-num fw-bold"><?= esc($fmtQty($batch['qty_on_hand'])) ?></td>
                  <td class="jfn-num fw-bold"><?= $bIdx === 0 ? esc($fmtQty($ig['qty_requested'])) : '—' ?></td>
                  <td class="jfn-num">
                    <?php if ($isExp): ?>
                      <input type="text"
                             class="form-control form-control-sm jfn-spbb-qty-input"
                             value="0"
                             disabled
                             aria-label="Qty Keluar <?= esc($batch['batch_number']) ?>">
                    <?php else: ?>
                      <input type="number"
                             step="0.0001"
                             min="0"
                             max="<?= esc($batch['qty_on_hand']) ?>"
                             class="form-control form-control-sm jfn-spbb-qty-input js-spbb-qty-input"
                             value="<?= esc(rtrim(rtrim($batch['recommended_qty'], '0'), '.') ?: '0') ?>"
                             aria-label="Qty Keluar <?= esc($batch['batch_number']) ?>">
                    <?php endif; ?>
                  </td>
                  <td class="jfn-nowrap jfn-mono fw-semibold"><?= esc($ig['unit_code']) ?></td>
                </tr>
              <?php
                  endforeach;
              endif;
              ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div>
        <label for="inputPostingNotes" class="form-label jfn-label">Catatan Penyerahan ke Tim QC</label>
        <textarea id="inputPostingNotes"
                  name="posting_notes"
                  rows="2"
                  class="form-control"
                  placeholder="Contoh: Diserahkan langsung ke Tim QC untuk inspeksi mutu produksi."><?= esc((string) ($spbb['request_notes'] ?? '')) ?></textarea>
      </div>
    <?php else: ?>
      <!-- AWAL / LANJUTAN Grouped Item Tables -->
      <div class="d-flex flex-column gap-4">
        <?php foreach ($itemGroups as $ig): ?>
          <?php
          $fefo    = $ig['fefo'];
          $batches = $fefo['batches'] ?? [];
          $statusText = 'Terpenuhi';
          $statusChip = 'jfn-chip-green';
          if (! $fefo['is_sufficient']) {
              $statusText = 'Stok Kurang (' . $fmtQty($fefo['shortage_qty']) . ' ' . $ig['unit_code'] . ')';
              $statusChip = 'jfn-chip-red';
          } elseif ($fefo['is_split_batch']) {
              $statusText = 'Terpenuhi (Split ' . (int) $fefo['allocated_batch_count'] . ' Batch)';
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
                <span class="fw-bold"><?= esc($ig['item_code'] . ' • ' . $ig['item_name']) ?></span>
                <span class="jfn-caption">
                  Diminta: <strong class="text-dark jfn-mono"><?= esc($fmtQty($ig['qty_requested']) . ' ' . $ig['unit_code']) ?></strong>
                </span>
              </div>

              <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="destLocItem<?= (int) $ig['item_id'] ?>" class="jfn-caption fw-semibold mb-0">Tujuan:</label>
                <select id="destLocItem<?= (int) $ig['item_id'] ?>"
                        class="form-select form-select-sm js-spbb-dest-select"
                        style="width:auto;min-width:230px;"
                        data-jfn-native="true"
                        data-item-id="<?= (int) $ig['item_id'] ?>">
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
                  <a class="btn-jfn-danger-outline btn-jfn-sm" href="<?= site_url('warehouse/receiving/create?item_id=' . (int) $ig['item_id'] . '&qty=' . urlencode((string) $fefo['shortage_qty'])) ?>">+ Terima / Restok RM</a>
                <?php endif; ?>
              </div>
            </div>

            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <th>Batch/Lot</th>
                    <th>Lokasi Asal</th>
                    <th>Tgl Kedaluwarsa</th>
                    <th>Status Umur</th>
                    <th class="jfn-num">Saldo Tersedia</th>
                    <th class="jfn-num">Qty Keluar</th>
                    <th>Satuan</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($batches === []): ?>
                    <tr class="jfn-spbb-expired-row">
                      <td colspan="7" class="text-center py-3 jfn-caption">
                        Tidak ada stok batch tersedia di WH-RM untuk item ini.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($batches as $batch): ?>
                      <?php
                      $isExp     = ! empty($batch['is_expired']);
                      $badgeChip = $isExp
                          ? 'jfn-chip-red'
                          : ($batch['age_status'] === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green');
                      ?>
                      <tr class="<?= $isExp ? 'jfn-spbb-expired-row' : '' ?> js-spbb-alloc-row"
                          data-item-id="<?= (int) $ig['item_id'] ?>"
                          data-item-code="<?= esc($ig['item_code']) ?>"
                          data-item-name="<?= esc($ig['item_name']) ?>"
                          data-unit-code="<?= esc($ig['unit_code']) ?>"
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
                        <td class="jfn-num fw-bold"><?= esc($fmtQty($batch['qty_on_hand'])) ?></td>
                        <td class="jfn-num">
                          <?php if ($isExp): ?>
                            <input type="text"
                                   class="form-control form-control-sm jfn-spbb-qty-input"
                                   value="0"
                                   disabled
                                   aria-label="Qty Keluar <?= esc($batch['batch_number']) ?>">
                          <?php else: ?>
                            <input type="number"
                                   step="0.0001"
                                   min="0"
                                   max="<?= esc($batch['qty_on_hand']) ?>"
                                   class="form-control form-control-sm jfn-spbb-qty-input js-spbb-qty-input"
                                   value="<?= esc(rtrim(rtrim($batch['recommended_qty'], '0'), '.') ?: '0') ?>"
                                   aria-label="Qty Keluar <?= esc($batch['batch_number']) ?>">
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
    <?php endif; ?>
  </section>

  <!-- 4. Panel 3 — Pratinjau Mutasi Stok Live -->
  <section class="jfn-card" aria-label="Pratinjau Mutasi Stok">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span>Pratinjau Mutasi Stok</span>
        </h2>
        <div class="jfn-caption">
          <?= $isWoQc
              ? 'Mutasi keluar langsung (SPBB_WO_QC) dari WH-RM tanpa pemindahan ke WH-PROD.'
              : 'Simulasi mutasi ganda atomik: Keluar WH-RM (SPBB_OUT_RM) dan Masuk WH-PROD (SPBB_IN_PROD) berbatch asli.' ?>
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Gudang &amp; Lokasi</th>
            <th>Batch/Lot</th>
            <th>Item</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th>Satuan</th>
          </tr>
        </thead>
        <tbody id="spbbMutationPreviewBody">
          <tr>
            <td colspan="6" class="text-center py-3 jfn-caption">Memuat pratinjau mutasi stok...</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/spbb') ?>" class="btn-jfn-secondary">Batal</a>
      <button type="submit" class="btn-jfn-primary" id="btnSubmitSpbb" style="min-height: 46px; padding: 0 24px;">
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
