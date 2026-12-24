<?php
/**
 * Form Penerimaan Bahan Baku (Receiving RM — UC-15)
 * Lokasi: app/Views/warehouse/receiving/create.php
 */

$warehouse            = $formData['warehouse'] ?? ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku'];
$previewReceivingNo   = (string) ($formData['preview_receiving_number'] ?? 'RCV-' . currentPeriodYmWib() . '-0001');
$previewPeriodYm      = (string) ($formData['preview_period_ym'] ?? currentPeriodYmWib());
$nextBatchSeq         = (int) ($formData['next_batch_seq'] ?? 1);
$defaultReceiptDate   = (string) ($formData['default_receipt_date'] ?? todayWib());
$nearExpiryDays       = (int) ($formData['near_expiry_days'] ?? 14);
$items                = $formData['items'] ?? [];
$locations            = $formData['locations'] ?? [];

$bootstrapConfig = [
    'postUrl'                => site_url('warehouse/receiving'),
    'previewReceivingNumber' => $previewReceivingNo,
    'previewPeriodYm'        => $previewPeriodYm,
    'nextBatchSeq'           => $nextBatchSeq,
    'defaultReceiptDate'     => $defaultReceiptDate,
    'todayDate'              => $defaultReceiptDate,
    'nearExpiryDays'         => $nearExpiryDays,
    'items'                  => $items,
    'locations'              => $locations,
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
  .jfn-locked-field {
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid var(--jfn-border);
    border-radius: 4px;
    background-color: var(--bg-surface-alt);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }

  .jfn-locked-field-left {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    color: var(--jfn-text-primary);
    font-size: 15px;
  }

  .jfn-supplier-toggle .btn {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14.5px;
    font-weight: 700;
    border-color: var(--jfn-border-input);
    color: var(--jfn-text-primary);
    background-color: var(--bg-surface);
  }

  .jfn-supplier-toggle .btn-check:checked + .btn {
    background: var(--jfn-primary-gradient);
    border-color: transparent;
    color: #FFFFFF;
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Form Penerimaan Bahan Baku &mdash; <?= esc($previewReceivingNo) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      Catat penerimaan bahan baku ke Gudang WH-RM untuk membentuk Batch/Lot unik dan mutasi IN otomatis.
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/receiving') ?>" class="btn-jfn-secondary">
      &larr; Kembali ke Daftar
    </a>
  </div>
</div>

<form id="receivingCreateForm" novalidate>
  <input type="hidden" name="warehouse_id" value="<?= (int) $warehouse['id'] ?>">
  <input type="hidden" name="warehouse_code" value="<?= esc($warehouse['code']) ?>">

  <!-- 2. Panel 1 — Data Penerimaan -->
  <section class="jfn-info-card mb-3" aria-label="Data Penerimaan">
    <div class="jfn-card-header">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span>Data Dokumen Penerimaan</span>
      </h2>
    </div>

    <div class="row g-3 mb-3">
      <!-- Nomor Receiving (Locked Auto) -->
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label">Nomor Receiving</label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="jfn-mono fw-semibold text-truncate" id="rcvPreviewNumber"><?= esc($previewReceivingNo) ?></span>
          </div>
          <span class="jfn-chip jfn-chip-amber flex-shrink-0">Otomatis</span>
        </div>
      </div>

      <!-- Gudang Tujuan (Locked WH-RM) -->
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label">Gudang Tujuan</label>
        <div class="jfn-locked-field">
          <div class="jfn-locked-field-left">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-secondary flex-shrink-0" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <span class="text-truncate"><?= esc($warehouse['code'] . ' — ' . $warehouse['name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Tanggal Terima * -->
      <div class="col-12 col-md-6 col-xl-4">
        <label for="inputReceiptDate" class="form-label jfn-label jfn-required">Tanggal Terima</label>
        <input type="date"
               id="inputReceiptDate"
               name="receipt_date"
               class="form-control"
               value="<?= esc($defaultReceiptDate) ?>"
               required>
      </div>

      <!-- Jenis Supplier * -->
      <?php $oldSupplierType = strtoupper((string) old('supplier_type', 'PERUSAHAAN')); ?>
      <div class="col-12 col-md-6 col-xl-4">
        <label class="form-label jfn-label jfn-required">Jenis Supplier</label>
        <div class="btn-group w-100 jfn-supplier-toggle" role="group" aria-label="Pilih Jenis Supplier">
          <input type="radio"
                 class="btn-check js-supplier-type"
                 name="supplier_type"
                 id="supplierTypePerusahaan"
                 value="PERUSAHAAN"
                 <?= $oldSupplierType !== 'UMKM' ? 'checked' : '' ?>>
          <label class="btn btn-outline-secondary" for="supplierTypePerusahaan">Perusahaan</label>

          <input type="radio"
                 class="btn-check js-supplier-type"
                 name="supplier_type"
                 id="supplierTypeUmkm"
                 value="UMKM"
                 <?= $oldSupplierType === 'UMKM' ? 'checked' : '' ?>>
          <label class="btn btn-outline-secondary" for="supplierTypeUmkm">UMKM / Toko Kelontong</label>
        </div>
      </div>

      <!-- No. Dokumen Supplier * (hanya untuk Perusahaan) -->
      <div class="col-12 col-md-6 col-xl-8 <?= $oldSupplierType === 'UMKM' ? 'd-none' : '' ?>" id="supplierDocRefWrapper">
        <label for="inputSupplierDocRef" class="form-label jfn-label jfn-required">No. Dokumen Supplier</label>
        <input type="text"
               id="inputSupplierDocRef"
               name="supplier_doc_ref"
               class="form-control jfn-mono"
               maxlength="100"
               placeholder="Contoh: SJ-TANI-DIENG/XII/091"
               <?= $oldSupplierType === 'UMKM' ? '' : 'required' ?>>
      </div>
    </div>

    <div>
      <label for="inputReceivingNotes" class="form-label jfn-label">Catatan Penerimaan (Opsional)</label>
      <input type="text"
             id="inputReceivingNotes"
             name="notes"
             class="form-control"
             placeholder="Contoh: Kondisi karung bersih, segel pengiriman utuh...">
    </div>
  </section>

  <!-- 3. Panel 2 — Detail Bahan Baku -->
  <section class="jfn-card mb-3" aria-label="Detail Bahan Baku">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">2</span>
          <span>Daftar Barang Bahan Baku</span>
        </h2>
      </div>
      <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnAddReceivingRow">
        + Tambah Baris
      </button>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table" id="receivingItemsTable">
        <thead>
          <tr>
            <th style="min-width:230px;">Bahan Baku <span class="text-danger">*</span></th>
            <th style="min-width:155px;">Lokasi WH-RM <span class="text-danger">*</span></th>
            <th class="jfn-num" style="min-width:120px;">Kuantitas Terima <span class="text-danger">*</span></th>
            <th style="min-width:75px;">Satuan</th>
            <th style="min-width:165px;">Tanggal Kedaluwarsa <span class="text-danger">*</span></th>
            <th style="min-width:170px;">Batch/Lot (Auto)</th>
            <th class="text-end" style="width:64px;">Aksi</th>
          </tr>
        </thead>
        <tbody id="receivingRowsBody">
          <!-- Diisi dinamis oleh public/assets/js/warehouse-receiving.js -->
        </tbody>
      </table>
    </div>

    <p class="jfn-caption mt-2 mb-0">
      Daftar pilihan hanya menampilkan item fisik aktif bertipe Bahan Baku (RM) &amp; Consumable QC dalam satuan dasar. Komponen utilitas non-inventori (Jasa: Listrik, Air, Gas) maupun Barang Jadi (FG) tidak melalui proses penerimaan bahan baku.
    </p>
  </section>

  <!-- 4. Panel 3 — Pratinjau Mutasi Stok (WH-RM) -->
  <section class="jfn-card" aria-label="Pratinjau Mutasi Stok (WH-RM)">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-section-title">
          <span class="jfn-step-num" aria-hidden="true">3</span>
          <span>Pratinjau Mutasi Stok (WH-RM)</span>
        </h2>
        <div class="jfn-caption">Diperbarui otomatis sesuai baris bahan baku yang diinput sebelum posting.</div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table" id="receivingPreviewTable">
        <thead>
          <tr>
            <th>Batch/Lot</th>
            <th>Bahan Baku</th>
            <th>Gudang &amp; Lokasi</th>
            <th class="jfn-num">Masuk (IN)</th>
            <th class="jfn-num">Keluar (OUT)</th>
            <th>Satuan</th>
          </tr>
        </thead>
        <tbody id="receivingPreviewBody">
          <tr>
            <td colspan="6" class="text-center jfn-caption py-3">Pilih bahan baku dan isi kuantitas untuk melihat pratinjau mutasi stok.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Inline Card Footer -->
    <div class="jfn-card-footer">
      <button type="button" class="btn-jfn-secondary" id="btnResetReceivingForm">Batal / Reset</button>
      <button type="submit" class="btn-jfn-primary" id="btnSubmitReceiving" data-jfn-loading-text="Memposting..." style="min-height: 46px; padding: 0 24px;">
        Simpan &amp; Posting Receiving
      </button>
    </div>
  </section>
</form>

<script type="application/json" id="receivingCreateConfig"><?= json_encode($bootstrapConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/warehouse-receiving.js') ?>"></script>
<?= $this->endSection() ?>
