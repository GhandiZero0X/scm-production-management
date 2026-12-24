<?php
/**
 * Form Verifikasi & Posting Penerimaan IR (Domain D2 / UC-17)
 * Lokasi: app/Views/warehouse/receipts/ir_form.php
 */

$ir              = $data['ir'] ?? [];
$pro             = $data['pro'] ?? [];
$holdRes         = $data['hold_resolution'] ?? null;
$holdResId       = $data['hold_resolution_id'] ?? null;
$isHoldPost      = $holdResId !== null;
$soDistribution  = $data['so_distribution'] ?? [];
$fgLocs          = $data['wh_fg_locations'] ?? [];
$defLocs         = $data['wh_defect_locations'] ?? [];
$postableAcc     = (string) ($data['postable_accepted'] ?? '0');
$postableRej     = (string) ($data['postable_rejected'] ?? '0');
$qtyHold         = (string) ($data['qty_hold'] ?? '0');
$unitCode        = (string) ($ir['unit_code'] ?? 'PCS');

$fmtQty = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$fmtTime = static function (?string $ts): string {
    if ($ts === null || trim($ts) === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB';
    } catch (Throwable) {
        return $ts;
    }
};

$formConfig = [
    'postUrl'              => site_url('warehouse/receipts/ir/' . (int) ($ir['id'] ?? 0) . '/post'),
    'irId'                 => (int) ($ir['id'] ?? 0),
    'holdResolutionId'     => $holdResId,
    'previewIrReceiptNo'   => (string) ($data['preview_ir_receipt_no'] ?? ''),
    'previewFgBatchNo'     => (string) ($data['preview_fg_batch_no'] ?? ''),
    'previewDefectBatchNo' => (string) ($data['preview_defect_batch_no'] ?? ''),
    'proNumber'            => (string) ($pro['pro_number'] ?? ''),
    'itemCode'             => (string) ($ir['item_code'] ?? ''),
    'itemName'             => (string) ($ir['item_name'] ?? ''),
    'unitCode'             => $unitCode,
    'postableAccepted'     => $postableAcc,
    'postableRejected'     => $postableRej,
    'defaultExpiredDate'   => (string) ($data['default_expired_date'] ?? ''),
    'soDistribution'       => $soDistribution,
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/warehouse-receipts.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1">
      Verifikasi &amp; Posting Penerimaan IR &mdash; <?= esc((string) ($data['preview_ir_receipt_no'] ?? '')) ?>
    </h1>
    <span class="jfn-doc-pill jfn-doc-qc">Ref: <?= esc((string) ($ir['ir_number'] ?? '')) ?></span>
    <?php if ($isHoldPost): ?>
      <span class="jfn-chip jfn-chip-blue">Penyelesaian Hold</span>
    <?php endif; ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="btn-jfn-secondary">&larr; Kembali ke antrean</a>
  </div>
</div>

<form id="irReceiptForm" novalidate>
  <!-- 2. Panel 1 — Informasi Dokumen & Hasil Inspeksi QC -->
  <section class="jfn-info-card mb-3" aria-label="Informasi Dokumen dan Hasil Inspeksi QC">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span>Data Dokumen &amp; Hasil Inspeksi QC</span>
      </h2>
    </div>

    <div class="row g-3 pb-3 mb-3 border-bottom">
      <div class="col-12 col-md-4">
        <label class="form-label jfn-label">Nomor IR Receipt</label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate"><?= esc((string) ($data['preview_ir_receipt_no'] ?? '')) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0">Otomatis</span>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputRefIr" class="form-label jfn-label">Ref Inspection Report</label>
        <input type="text" id="inputRefIr" class="form-control jfn-mono fw-medium" value="<?= esc((string) ($ir['ir_number'] ?? '')) ?>" readonly>
      </div>

      <div class="col-12 col-md-4">
        <label for="inputIrReceiptDate" class="form-label jfn-label jfn-required">Tanggal Terima</label>
        <input type="date" id="inputIrReceiptDate" name="receipt_date" class="form-control" value="<?= esc((string) ($data['default_receipt_date'] ?? todayWib())) ?>" required>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label">Produk</div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc((string) ($ir['item_name'] ?? '')) ?>
          <span class="jfn-mono jfn-caption">(<?= esc((string) ($ir['item_code'] ?? '')) ?>)</span>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label">Ref PRO &amp; Total</div>
        <div class="jfn-kv-value fw-semibold">
          <span class="jfn-mono"><?= esc((string) ($pro['pro_number'] ?? '')) ?></span>
          &bull; <?= esc($fmtQty((string) ($ir['qty_inspected'] ?? '0'))) ?> <?= esc($unitCode) ?>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label">Inspector QC</div>
        <div class="jfn-kv-value fw-semibold">
          <?= esc((string) ($ir['inspector_name'] ?? '-')) ?> &bull; <?= esc($fmtTime($ir['inspected_at'] ?? null)) ?>
        </div>
      </div>
    </div>

    <?php $irParams = is_array($ir['parameters'] ?? null) ? $ir['parameters'] : []; ?>
    <?php if ($irParams !== []): ?>
      <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ($irParams as $p): ?>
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
      </div>
    <?php endif; ?>

    <?php if ($isHoldPost): ?>
      <div class="jfn-hold-callout">
        <span class="jfn-chip jfn-chip-blue flex-shrink-0">Hold Resolution</span>
        <div>
          <strong>Keputusan Penyelesaian Hold (<?= esc(($holdRes['resolution_type'] ?? '') === 'RELEASE_ACCEPTED' ? 'Release ke Accepted' : 'Confirm Rejected') ?>):</strong>
          <?= esc((string) ($holdRes['notes'] ?? '-')) ?>
        </div>
      </div>
    <?php elseif (bccomp($qtyHold, '0.0000', 4) > 0): ?>
      <div class="jfn-hold-callout">
        <span class="jfn-chip jfn-chip-amber flex-shrink-0">Karantina Hold (<?= esc($fmtQty($qtyHold)) ?> <?= esc($unitCode) ?>)</span>
        <div>
          <strong>Catatan Hold QC (TIDAK diposting ke stok gudang):</strong>
          <?= esc((string) ($ir['hold_notes'] ?? '-')) ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- 3. MIDDLE CARD — Barang Bagus (Accepted -> WH-FG) -->
  <?php if (bccomp($postableAcc, '0.0000', 4) > 0): ?>
    <section class="jfn-card jfn-card-accent-green mb-3" aria-label="Barang Bagus Masuk WH-FG">
      <div class="jfn-card-header">
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span>Barang Bagus (Accepted &rarr; WH-FG)</span>
        </h2>
        <span class="jfn-chip jfn-chip-green">
          Total Masuk: <?= esc($fmtQty($postableAcc)) ?> / <?= esc($fmtQty((string) ($pro['qty_target'] ?? $postableAcc))) ?> <?= esc($unitCode) ?>
        </span>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-6">
          <label for="inputIrExpiredDate" class="form-label jfn-label jfn-required">Tanggal Kedaluwarsa Kemasan</label>
          <input type="date" id="inputIrExpiredDate" name="expired_date" class="form-control" value="<?= esc((string) ($data['default_expired_date'] ?? '')) ?>" required>
          <div class="jfn-caption mt-1">Wajib lebih besar dari tanggal terima.</div>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label jfn-label">Batch FG</label>
          <div class="jfn-locked-field">
            <div class="jfn-locked-field-left">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
              </svg>
              <span class="jfn-mono fw-semibold text-truncate"><?= esc((string) ($data['preview_fg_batch_no'] ?? '')) ?></span>
            </div>
            <span class="jfn-chip jfn-chip-amber flex-shrink-0">Otomatis</span>
          </div>
        </div>
      </div>

      <?php if (count($soDistribution) > 1): ?>
        <div class="jfn-note-strip mb-3">
          <span>
            PRO Konsolidasi: distribusi stok WH-FG otomatis mengikuti urutan <code>priority_order</code> (FIFO SO: #1 didahulukan sebesar <code>qty_allocated - qty_fulfilled</code>) sehingga setiap baris terkunci pada <code>sales_order_id</code>.
          </span>
        </div>
      <?php endif; ?>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Prioritas</th>
              <th>No. Sales Order &amp; Customer</th>
              <th class="jfn-num">Target Alokasi</th>
              <th class="jfn-num">Masuk WH-FG</th>
              <th>Satuan</th>
              <th>Status Pemenuhan</th>
              <th>Lokasi Rak (WH-FG)</th>
              <th class="text-end">Barang SO</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($soDistribution as $idx => $dist): ?>
              <?php
              $soId       = (int) $dist['sales_order_id'];
              $prio       = (int) $dist['priority_order'];
              $statusType = (string) $dist['fulfillment_status'];
              ?>
              <tr>
                <td class="jfn-nowrap">
                  <span class="jfn-prio-badge <?= $idx === 0 ? 'is-first' : '' ?>">#<?= $prio ?></span>
                </td>
                <td>
                  <div class="jfn-doc-pill jfn-doc-so"><?= esc((string) $dist['so_number']) ?></div>
                  <div class="jfn-caption mt-1"><?= esc((string) $dist['customer_name']) ?></div>
                </td>
                <td class="jfn-num"><?= esc($fmtQty((string) $dist['qty_open_before'])) ?></td>
                <td class="jfn-num fw-bold text-success"><?= esc($fmtQty((string) $dist['qty_received'])) ?></td>
                <td class="jfn-nowrap fw-semibold"><?= esc($unitCode) ?></td>
                <td class="jfn-nowrap">
                  <?php if ($statusType === 'FULL'): ?>
                    <span class="jfn-chip jfn-chip-green">Terpenuhi Penuh</span>
                  <?php elseif ($statusType === 'PARTIAL'): ?>
                    <span class="jfn-chip jfn-chip-amber">Parsial &bull; Sisa <?= esc($fmtQty((string) $dist['qty_remaining_after'])) ?></span>
                  <?php else: ?>
                    <span class="jfn-chip jfn-chip-gray">Menunggu PRO Tambahan</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (bccomp((string) $dist['qty_received'], '0.0000', 4) > 0): ?>
                    <select class="form-select form-select-sm jfn-mono js-fg-loc-select"
                            data-so-id="<?= $soId ?>"
                            aria-label="Lokasi Rak <?= esc((string) $dist['so_number']) ?>">
                      <?php foreach ($fgLocs as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" data-code="<?= esc((string) $loc['code']) ?>">
                          <?= esc((string) $loc['code']) ?> &mdash; <?= esc((string) $loc['name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <span class="text-secondary">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td class="text-end jfn-nowrap">
                  <button type="button"
                          class="btn-jfn-secondary btn-jfn-sm js-btn-so-detail"
                          data-so-id="<?= $soId ?>">
                    Lihat Barang SO
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php else: ?>
    <!-- Still provide expired_date input when posting only Rejected -->
    <section class="jfn-card mb-3">
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label for="inputIrExpiredDate" class="form-label jfn-label jfn-required">Tanggal Kedaluwarsa Batch Reject</label>
          <input type="date" id="inputIrExpiredDate" name="expired_date" class="form-control" value="<?= esc((string) ($data['default_expired_date'] ?? '')) ?>" required>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <!-- 4. LOWER CARD — Barang Cacat Produksi (Rejected -> WH-DEFECT) -->
  <?php if (bccomp($postableRej, '0.0000', 4) > 0): ?>
    <section class="jfn-card jfn-card-accent-red mb-3" aria-label="Barang Cacat Produksi Masuk WH-DEFECT">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Barang Cacat Produksi (Rejected &rarr; WH-DEFECT)</h2>
        <span class="jfn-chip jfn-chip-red">Total: <?= esc($fmtQty($postableRej)) ?> <?= esc($unitCode) ?></span>
      </div>

      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Kunci SO &amp; Disposisi Awal</th>
              <th class="jfn-num">Kuantitas Rejected</th>
              <th>Satuan</th>
              <th>Gudang</th>
              <th>Lokasi Rak (WH-DEFECT)</th>
              <th>Batch Reject (Otomatis)</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <div class="d-flex flex-wrap align-items-center gap-2">
                  <span class="jfn-chip jfn-chip-gray">sales_order_id = NULL</span>
                  <span class="jfn-chip jfn-chip-amber">Disposisi: NONE (Menunggu QC)</span>
                </div>
              </td>
              <td class="jfn-num fw-bold text-danger"><?= esc($fmtQty($postableRej)) ?></td>
              <td class="jfn-nowrap fw-semibold"><?= esc($unitCode) ?></td>
              <td class="jfn-mono jfn-nowrap">WH-DEFECT</td>
              <td>
                <select id="selectDefectLocation" name="defect_location_id" class="form-select form-select-sm jfn-mono" aria-label="Lokasi Rak Reject">
                  <?php foreach ($defLocs as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" data-code="<?= esc((string) $loc['code']) ?>">
                      <?= esc((string) $loc['code']) ?> &mdash; <?= esc((string) $loc['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td class="jfn-nowrap">
                <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) ($data['preview_defect_batch_no'] ?? '')) ?></span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <?php if (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
        <div class="jfn-hold-callout">
          <span>Karantina Hold: <?= esc($fmtQty($qtyHold)) ?> <?= esc($unitCode) ?> tetap berada di area karantina QC dan tidak diposting ke stok gudang.</span>
        </div>
      <?php endif; ?>
    </section>
  <?php elseif (! $isHoldPost && bccomp($qtyHold, '0.0000', 4) > 0): ?>
    <div class="jfn-hold-callout mb-3">
      <span>Karantina Hold: <?= esc($fmtQty($qtyHold)) ?> <?= esc($unitCode) ?> tetap berada di area karantina QC dan tidak pernah diposting ke stok gudang.</span>
    </div>
  <?php endif; ?>

  <!-- 5. BOTTOM CARD — Pratinjau Mutasi Stok -->
  <section class="jfn-card" aria-label="Pratinjau Mutasi Stok">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span>Pratinjau Mutasi Stok</span>
        </h2>
        <div class="jfn-caption">Seluruh baris mutasi dicatat atomik bersama saldo rak dan batch pada satu transaksi.</div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Gudang &amp; Lokasi</th>
            <th>Batch/Lot</th>
            <th>No. Sales Order</th>
            <th>Tanggal Kedaluwarsa</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th>Satuan</th>
          </tr>
        </thead>
        <tbody id="irMutationPreviewBody"></tbody>
      </table>
    </div>

    <div class="jfn-card-footer">
      <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="btn-jfn-secondary">Batal</a>
      <button type="submit" id="btnPostIrReceipt" class="btn-jfn-primary" style="min-height: 46px; padding: 0 24px;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="20 6 9 17 4 12"/>
        </svg>
        <span>Posting Penerimaan IR</span>
      </button>
    </div>
  </section>
</form>

<!-- Modal: Lihat Barang SO -->
<div class="modal fade" id="modalSoDetail" tabindex="-1" aria-labelledby="modalSoTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h2 class="modal-title jfn-h3" id="modalSoTitle">Rincian Barang SO</h2>
          <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <span class="jfn-caption" id="modalSoSubtitle">-</span>
            <span class="jfn-prio-badge is-first" id="modalSoPrio">Prioritas #1</span>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body d-flex flex-column gap-3">
        <div class="jfn-modal-metric-strip">
          <div class="row g-2">
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label">Order SO</div>
              <div class="jfn-kv-value fw-bold" id="modalMetricOrder">-</div>
            </div>
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label">Target Alokasi PRO</div>
              <div class="jfn-kv-value fw-bold" id="modalMetricAlloc">-</div>
            </div>
            <div class="col-12 col-sm-4">
              <div class="jfn-kv-label">Terpenuhi IR Ini</div>
              <div class="jfn-kv-value fw-bold" id="modalMetricFulfill">-</div>
            </div>
          </div>
        </div>

        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Kode &amp; Nama Barang</th>
                <th>Kategori</th>
                <th class="jfn-num">Kuantitas Order</th>
                <th class="jfn-num">Kuantitas Masuk</th>
                <th>Satuan</th>
                <th>Gudang &amp; Lokasi</th>
                <th>Batch/Lot</th>
              </tr>
            </thead>
            <tbody id="modalSoTableBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-primary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script type="application/json" id="irFormConfig"><?= json_encode($formConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receipts.js') ?>"></script>
<?= $this->endSection() ?>
