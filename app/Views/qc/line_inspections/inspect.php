<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('assets/css/qc-line-inspection.css') ?>" rel="stylesheet">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <a href="<?= site_url('qc/line-inspections') ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span><?= esc(lang('Common.actions.back')) ?></span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.line_inspections.inspect_title')) ?></h1>
      <span class="jfn-doc-pill jfn-doc-wo"><?= esc($selectedWo['wo_number']) ?></span>
      <span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWo['pro_number']) ?></span>
      <?php if (! empty($selectedWo['batch_number'])): ?><span class="jfn-doc-pill jfn-doc-code">Batch <?= esc($selectedWo['batch_number']) ?></span><?php endif; ?>
      <span class="jfn-chip <?= $selectedWo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-amber' ?>">
        <?= $selectedWo['qc_status'] === 'TIDAK_LULUS' ? 'Rework • Cek Ulang' : 'Menunggu QC' ?>
      </span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      Pemeriksaan mutu in-process untuk tahap <?= esc($selectedWo['wo_type'] . ' - ' . $selectedWo['level_name']) ?> berdasarkan master parameter QC aktif.
    </p>
  </div>
</div>

<?php
$inspectionReady = ! empty($selectedWo['inspection_ready']);
$formLocked = ! $canInspect || ! $inspectionReady;
$finishedQty = (float) ($selectedWo['qty_output'] ?? 0);
?>
<?php if (! $inspectionReady): ?>
  <div class="jfn-alert jfn-alert-warning">
    <span><strong>Belum bisa diinspeksi.</strong> Inspeksi dibuka setelah WO selesai dikerjakan Production.</span>
  </div>
<?php endif; ?>
<?php if (! $canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong>Mode Tinjau (Hanya Baca):</strong> Peran aktif Anda hanya memiliki akses melihat. Posting hasil inspeksi dilakukan oleh Inspektor QC.</span>
  </div>
<?php endif; ?>

<?php if ($selectedWo['qc_status'] === 'TIDAK_LULUS'): ?>
  <div class="jfn-alert jfn-alert-warning">
    <span>
      <strong>Mode Inspeksi Ulang (Cek ke-<?= (int) $selectedWo['next_seq'] ?> • Status WO: <?= esc($selectedWo['status']) ?>):</strong>
      Work Order ini sebelumnya tidak lolos QC dan berstatus <strong>Rework</strong>. Lakukan verifikasi ulang hingga seluruh parameter wajib dinyatakan <strong>LULUS</strong>.
    </span>
  </div>
<?php endif; ?>

<!-- Info Card: DATA UTAMA (selaras pola warehouse form bernomor) -->
<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">1</span>
      <span>Data Utama Inspeksi Work Order</span>
    </h2>
    <span class="jfn-caption">WO &amp; Referensi PRO Terkunci Sesuai Pilihan Daftar</span>
  </div>

  <!-- Metadata Grid (Read-Only sesuai baris yang diklik) -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-md-3">
      <label for="input-wo-number" class="form-label jfn-label">Nomor Work Order (WO)</label>
      <input
        id="input-wo-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($selectedWo['wo_number']) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-pro-number" class="form-label jfn-label">Nomor PRO</label>
      <input
        id="input-pro-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($selectedWo['pro_number']) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-seq-time" class="form-label jfn-label">Urutan &amp; Waktu Cek</label>
      <input
        id="input-seq-time"
        type="text"
        readonly
        class="form-control jfn-mono"
        value="<?= esc('Cek ke-' . $selectedWo['next_seq'] . ' • ' . $currentTimeFmt) ?>"
      >
    </div>

    <div class="col-12 col-md-3">
      <label for="input-qci-number" class="form-label jfn-label">Nomor Inspeksi</label>
      <input
        id="input-qci-number"
        type="text"
        readonly
        class="form-control jfn-mono fw-semibold"
        value="<?= esc($nextQciNumber) ?>"
      >
    </div>

    <div class="col-12">
      <div class="jfn-caption">
        Tahap: <strong><?= esc($selectedWo['level_name']) ?></strong> &bull; Produk: <strong><?= esc($selectedWo['fg_name']) ?></strong> &mdash; otomatis terkunci sesuai baris Work Order yang dipilih dari daftar.
      </div>
    </div>
  </div>

  <!-- Stage Indicator -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php
      $stages = [
          'L1' => 'WO L1 - Penggorengan',
          'L2' => 'WO L2 - Pembumbuan',
          'L3' => 'WO L3 - Pengemasan',
      ];
      foreach ($stages as $code => $label):
          $isCurrent = ($selectedWo['wo_type'] === $code);
      ?>
        <span class="jfn-stage-pill <?= $isCurrent ? 'is-active' : '' ?>" style="cursor: default;">
          <?= esc($label) ?>
        </span>
      <?php endforeach; ?>
    </div>
    <span class="jfn-chip jfn-chip-gray">Hasil produksi: <?= esc(rtrim(rtrim(number_format($finishedQty, 2, ',', '.'), '0'), ',')) ?> <?= in_array($selectedWo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs' ?> (seluruh batch dinilai lulus atau tidak lulus)</span>
  </div>
</section>

<!-- Primary Card: RINCIAN Parameter & Evaluasi -->
<section class="jfn-card d-flex flex-column gap-3">
  <div class="jfn-card-header mb-0">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">2</span>
      <span>Parameter Pemeriksaan Mutu</span>
    </h2>
    <span class="jfn-caption">Semua parameter bertanda Wajib harus lulus agar status WO otomatis LULUS.</span>
  </div>

  <!-- DETAILS: Parameter Pemeriksaan Mutu -->
  <div id="parameter-cards-grid" class="row g-3"></div>

  <?php $qcConsumables = $qcConsumables ?? []; ?>
  <?php if ($qcConsumables !== []): ?>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
      <h3 class="jfn-h3 mb-0">Perlengkapan QC</h3>
      <span class="jfn-caption">Isi qty yang benar benar terpakai pada pemeriksaan ini, termasuk 0 bila tidak terpakai.</span>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th scope="col">Item</th>
            <th scope="col" class="jfn-num">Standar</th>
            <th scope="col" class="jfn-num">Cadangan</th>
            <th scope="col" class="jfn-num">Sudah Terpakai</th>
            <th scope="col" class="jfn-num">Sisa</th>
            <th scope="col" class="jfn-num">Kuantitas Terpakai</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($qcConsumables as $qcItem): ?>
          <?php
          $fmtQcQty = static fn (mixed $v): string => rtrim(rtrim(number_format((float) ($v ?? 0), 4, ',', '.'), '0'), ',');
          $fmtQcInput = static function (mixed $v): string {
              $raw = trim((string) ($v ?? '0'));
              return str_contains($raw, '.') ? rtrim(rtrim($raw, '0'), '.') : $raw;
          };
          $qcUnit = strtoupper(trim((string) $qcItem['unit_code']));
          $qcIsInt = in_array($qcUnit, ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true);
          ?>
          <tr>
            <td><strong><?= esc($qcItem['item_code']) ?></strong> - <?= esc($qcItem['item_name']) ?> (<?= esc($qcItem['unit_code']) ?>)<div class="jfn-caption">Takaran <?= esc($qcItem['usage_basis_label']) ?></div></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtQcQty($qcItem['qty_standard'])) ?></td>
            <td class="jfn-num"><?= esc($fmtQcQty($qcItem['qty_reserve'])) ?><div class="jfn-caption">sisa cadangan <?= esc($fmtQcQty($qcItem['qty_reserve_remaining'])) ?></div></td>
            <td class="jfn-num"><?= esc($fmtQcQty($qcItem['qty_consumed'])) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtQcQty($qcItem['qty_allocation_remaining'])) ?></td>
            <td>
              <input class="form-control form-control-sm text-end" type="number" name="qc_consumables[<?= (int) $qcItem['snapshot_id'] ?>]" data-qc-consumable-input data-snapshot-id="<?= (int) $qcItem['snapshot_id'] ?>" data-item-id="<?= (int) $qcItem['item_id'] ?>" data-item-label="<?= esc($qcItem['item_code'] . ' - ' . $qcItem['item_name'], 'attr') ?>" data-unit="<?= esc($qcItem['unit_code'], 'attr') ?>" data-max-remaining="<?= esc((string) $qcItem['qty_allocation_remaining'], 'attr') ?>" data-default-value="<?= esc($fmtQcInput($qcItem['qty_used_default']), 'attr') ?>" aria-label="Kuantitas terpakai <?= esc($qcItem['item_name'], 'attr') ?>" min="0" max="<?= esc($fmtQcInput($qcItem['qty_allocation_remaining']), 'attr') ?>" step="<?= $qcIsInt ? '1' : '0.0001' ?>" <?= $qcIsInt ? 'inputmode="numeric" data-jfn-int="1"' : 'inputmode="decimal"' ?> value="<?= esc($fmtQcInput($qcItem['qty_used_default']), 'attr') ?>" required <?= $formLocked ? 'disabled aria-disabled="true"' : '' ?>>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- Evaluation & Findings Section -->
  <div class="qci-eval-box">
    <div id="fail-alert-banner" class="jfn-alert jfn-alert-danger" hidden>
      <div class="d-flex align-items-start gap-2">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1" aria-hidden="true">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
          <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
        <div>
          <div class="fw-semibold">Parameter Wajib Tidak Memenuhi Standar - Status Otomatis TIDAK LULUS</div>
          <div class="small">Lanjut ke WO berikutnya / PRO Result ditahan hingga perbaikan selesai dan inspeksi ulang dinyatakan LULUS. Catatan temuan wajib diisi.</div>
        </div>
      </div>
    </div>

    <?php if (($selectedWo['wo_type'] ?? '') === 'L3'): ?>
    <fieldset <?= $formLocked ? 'disabled' : '' ?>>
    <div class="row g-3 mb-3">
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-sample-min">Berat Sampel Minimum (g)</label><input id="input-sample-min" type="number" min="0" step="0.1" class="form-control" placeholder="Standar minimum <?= esc(number_format((float) ($selectedWo['net_weight_grams'] ?? 100), 0, ',', '.')) ?> g"></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-sample-avg">Berat Sampel Rata Rata (g)</label><input id="input-sample-avg" type="number" min="0" step="0.1" class="form-control"></div>
    </div>
    </fieldset>
    <?php endif; ?>
    <div>
      <label for="input-qc-notes" class="form-label jfn-label">
        Catatan Temuan QC <span id="notes-required-star" class="text-danger fw-bold" hidden>*</span>
      </label>
      <textarea id="input-qc-notes" rows="2" class="form-control" placeholder="Jelaskan temuan ketidaksesuaian dan instruksi perbaikan pada lini WO..."></textarea>
      <div id="notes-validation-hint" class="invalid-feedback d-none" hidden>
        Wajib diisi apabila status otomatis TIDAK LULUS sebelum melakukan posting.
      </div>
    </div>

    <div class="border-top pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span id="evaluation-summary-text" class="fw-semibold">Ringkasan Evaluasi: 0 dari 0 Parameter Wajib Lulus</span>
      <span id="evaluation-status-chip" class="jfn-chip jfn-chip-gray">Status Otomatis: -</span>
    </div>
  </div>

  <!-- Form Footer -->
  <div class="jfn-card-footer jfn-card-footer--between">
    <a href="<?= site_url('qc/line-inspections' . ($selectedWo['qc_status'] === 'TIDAK_LULUS' ? '?tab=recheck-qci' : '')) ?>" class="btn-jfn-secondary">Batal &amp; Kembali</a>
    <div class="d-flex align-items-center gap-2">
      <button type="button" id="btn-reset-form" class="btn-jfn-ghost">Reset Input</button>
      <button type="button" id="btn-post-qci" class="btn-jfn-primary" <?= $formLocked ? 'disabled aria-disabled="true"' : '' ?>>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="22" y1="2" x2="11" y2="13"/>
          <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
        <span>Simpan Hasil Inspeksi WO</span>
      </button>
    </div>
  </div>
</section>

<!-- Confirmation Modal (Bootstrap 5.3.9 + JFN Modal Style) -->
<div class="modal fade" id="modal-confirm-post" tabindex="-1" aria-labelledby="modal-confirm-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content jfn-modal">
      <div class="modal-header">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-chip jfn-chip-amber">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="9 11 12 14 22 4"/>
              <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
            </svg>
          </span>
          <div>
            <h3 id="modal-confirm-title" class="jfn-h3 mb-0">Konfirmasi Posting Inspeksi QC WO</h3>
            <div class="jfn-caption">Status QC pada Work Order akan diperbarui secara otomatis dan dicatat di Master Log Activity.</div>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup dialog"></button>
      </div>

      <div class="modal-body d-flex flex-column gap-3">
        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase">Dokumen &amp; Work Order</div>
          <div id="confirm-doc-info" class="jfn-mono fw-semibold">-</div>
          <div id="confirm-seq-info" class="jfn-caption mt-1">-</div>
        </div>

        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase mb-2">Hasil Parameter Pemeriksaan Mutu</div>
          <div id="confirm-params-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block" id="confirm-qc-block" hidden>
          <div class="jfn-kv-label text-uppercase mb-2">Perlengkapan QC Terpakai</div>
          <div id="confirm-qc-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <span class="jfn-kv-label text-uppercase mb-0">Status Otomatis</span>
            <span id="confirm-status-chip" class="jfn-chip jfn-chip-red">TIDAK LULUS</span>
          </div>
          <div id="confirm-notes-text" class="jfn-caption mt-2 pt-2 border-top">Catatan Temuan: -</div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Periksa Kembali</button>
        <button type="button" id="btn-confirm-submit" class="btn-jfn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12"/>
          </svg>
          <span>Ya, Posting Sekarang</span>
        </button>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script type="application/json" id="qci-inspect-state">
<?= json_encode([
    'apiPostUrl'       => site_url('qc/line-inspections'),
    'recheckReturnUrl' => site_url('qc/line-inspections?tab=recheck-qci'),
    'historyReturnUrl' => site_url('qc/line-inspections?tab=history-qci'),
    'canInspect'       => $canInspect,
    'selectedWo'       => $selectedWo,
    'qcConsumables'    => $qcConsumables ?? [],
    'params'           => $stageParams,
    'nextQciNumber'    => $nextQciNumber,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection-form.js') ?>"></script>
<?= $this->endSection() ?>
