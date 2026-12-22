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
      <span>Kembali ke Daftar Work Order</span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1">Input Inspeksi QC Lini Work Order</h1>
      <span class="jfn-doc-pill jfn-doc-wo"><?= esc($selectedWo['wo_number']) ?></span>
      <span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWo['pro_number']) ?></span>
      <?php if (! empty($selectedWo['batch_number'])): ?><span class="jfn-doc-pill jfn-doc-code">Batch <?= esc($selectedWo['batch_number']) ?></span><?php endif; ?>
      <span class="jfn-chip <?= $selectedWo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-amber' ?>">
        <?= $selectedWo['qc_status'] === 'TIDAK_LULUS' ? 'Rework • Cek Ulang' : 'Pending QC' ?>
      </span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      Pemeriksaan mutu in-process untuk tahap <?= esc($selectedWo['wo_type'] . ' – ' . $selectedWo['level_name']) ?> berdasarkan master parameter QC aktif.
    </p>
  </div>
</div>

<?php
$inspectionReady = ! empty($selectedWo['inspection_ready']);
$formLocked = ! $canInspect || ! $inspectionReady;
$finishedQty = ($selectedWo['wo_type'] ?? '') === 'QC'
    ? (float) ($selectedWo['l3_qty_good'] ?? $selectedWo['qty_target'] ?? 0)
    : (float) ($selectedWo['qty_output'] ?? 0);
$remainingQty = max(0.0, $finishedQty - (float) ($selectedWo['qty_good'] ?? 0) - (float) ($selectedWo['qty_reject'] ?? 0));
$dispUom = in_array($selectedWo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs';
$dispStep = $dispUom === 'kg' ? '0.01' : '1';
?>
<?php if (! $inspectionReady): ?>
  <div class="jfn-alert jfn-alert-warning">
    <span><strong>Menunggu L3 Pengemasan.</strong> Form ini hanya untuk melihat kebutuhan dan status. Inspeksi terkunci sampai L3 selesai dan lulus QC.</span>
  </div>
<?php endif; ?>
<?php if (! $canInspect): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><strong>Mode Tinjau (Read-Only):</strong> Peran aktif Anda hanya memiliki akses melihat. Posting hasil inspeksi dilakukan oleh QC Inspector.</span>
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

<!-- Info Card: DATA UTAMA (4px Gold Left Accent Bar selaras layouts/main.php) -->
<section class="jfn-info-card">
  <div class="jfn-card-header">
    <div class="d-flex align-items-center gap-2">
      <span class="jfn-tag-gold">DATA UTAMA</span>
      <h2 class="jfn-h3">Data Utama Inspeksi Work Order</h2>
    </div>
    <span class="jfn-caption">WO &amp; Referensi PRO Terkunci Sesuai Pilihan Daftar</span>
  </div>

  <!-- Metadata Grid (Read-Only sesuai baris yang diklik) -->
  <div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
      <label for="input-wo-pro" class="form-label jfn-label">Work Order (WO) &amp; Referensi PRO</label>
      <input
        id="input-wo-pro"
        type="text"
        readonly
        class="form-control fw-semibold"
        value="<?= esc($selectedWo['wo_number'] . ' • ' . $selectedWo['level_name'] . ' — ' . $selectedWo['pro_number'] . ' (' . $selectedWo['fg_name'] . ')') ?>"
      >
      <div class="jfn-caption mt-1">Otomatis terkunci sesuai baris Work Order yang dipilih dari daftar.</div>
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
  </div>

  <!-- Stage Indicator & Consumables Strip -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php
      $stages = [
          'L1' => 'WO L1 – Penggorengan',
          'L2' => 'WO L2 – Pembumbuan',
          'L3' => 'WO L3 – Pengemasan',
          'QC' => 'WO-QC – Inspeksi Mutu',
      ];
      foreach ($stages as $code => $label):
          $isCurrent = ($selectedWo['wo_type'] === $code);
      ?>
        <span class="jfn-stage-pill <?= $isCurrent ? 'is-active' : '' ?>" style="cursor: default;">
          <?= esc($label) ?>
        </span>
      <?php endforeach; ?>
    </div>

    <div class="jfn-chip jfn-chip-gray">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
      </svg>
      <span>
        <?php if (! empty($selectedWo['qc_consumables'])): ?>
          <?php
          $parts = array_map(
              static fn (array $c): string => $c['item_name'] . ' ' . number_format((float) $c['qty'], 2, ',', '.') . ' ' . $c['unit_code'],
              $selectedWo['qc_consumables']
          );
          ?>
          Consumables WO-QC (Terkunci): <?= esc(implode(' • ', $parts)) ?>
        <?php else: ?>
          Consumables WO-QC (Terkunci): Belum ada alokasi consumable pada PRO ini
        <?php endif; ?>
      </span>
    </div>
  </div>
</section>

<!-- Primary Card: RINCIAN Parameter & Evaluasi -->
<section class="jfn-card d-flex flex-column gap-3">
  <div class="jfn-card-header mb-0">
    <div class="d-flex align-items-center gap-2">
      <span class="jfn-tag-neutral">RINCIAN</span>
      <h2 class="jfn-h3">Parameter Pemeriksaan Mutu</h2>
    </div>
    <span class="jfn-caption">Semua parameter bertanda Wajib harus lulus agar status WO otomatis LULUS.</span>
  </div>

  <!-- DETAILS: Parameter Pemeriksaan Mutu -->
  <div id="parameter-cards-grid" class="row g-3"></div>

  <!-- Evaluation & Findings Section -->
  <div class="qci-eval-box">
    <div id="fail-alert-banner" class="jfn-alert jfn-alert-danger" hidden>
      <div class="d-flex align-items-start gap-2">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1" aria-hidden="true">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
          <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
        <div>
          <div class="fw-semibold">Parameter Wajib Tidak Memenuhi Standar — Status Otomatis TIDAK LULUS</div>
          <div class="small">Lanjut ke WO berikutnya / PRO Result ditahan hingga perbaikan selesai dan inspeksi ulang dinyatakan LULUS. Catatan temuan wajib diisi.</div>
        </div>
      </div>
    </div>

    <fieldset <?= $formLocked ? 'disabled' : '' ?>>
    <div class="row g-3 mb-3">
      <div class="col-12"><strong>Disposition QC</strong> <span class="jfn-caption">Target <?= esc(number_format((float) ($selectedWo['qty_target'] ?? 0), $dispUom === 'kg' ? 2 : 0, ',', '.')) ?> <?= $dispUom ?>, hasil jadi <?= esc(number_format($finishedQty, $dispUom === 'kg' ? 2 : 0, ',', '.')) ?> <?= $dispUom ?>, sisa diperiksa <?= esc(number_format($remainingQty, $dispUom === 'kg' ? 2 : 0, ',', '.')) ?> <?= $dispUom ?>. Bagus ditambah reject ditambah rework harus sama dengan sisa diperiksa.</span></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-qty-good">Qty Bagus (<?= $dispUom ?>)</label><input id="input-qty-good" type="number" min="0" step="<?= $dispStep ?>" class="form-control" value="<?= esc(rtrim(rtrim(number_format($remainingQty, 2, '.', ''), '0'), '.')) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-qty-reject">Qty Reject (<?= $dispUom ?>)</label><input id="input-qty-reject" type="number" min="0" step="<?= $dispStep ?>" class="form-control" value="0"></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-qty-rework">Qty Rework (<?= $dispUom ?>)</label><input id="input-qty-rework" type="number" min="0" step="<?= $dispStep ?>" class="form-control" value="0"></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-qty-inspected">Qty Diperiksa (<?= $dispUom ?>)</label><input id="input-qty-inspected" type="number" min="0" step="<?= $dispStep ?>" class="form-control" readonly value="<?= esc(rtrim(rtrim(number_format($remainingQty, 2, '.', ''), '0'), '.')) ?>"></div>
      <?php if (in_array($selectedWo['wo_type'] ?? '', ['L3', 'QC'], true)): ?>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-sample-min">Berat Sampel Minimum (g)</label><input id="input-sample-min" type="number" min="0" step="0.1" class="form-control" placeholder="Standar minimum <?= esc(number_format((float) ($selectedWo['net_weight_grams'] ?? 100), 0, ',', '.')) ?> g"></div>
      <div class="col-6 col-md-3"><label class="form-label jfn-label" for="input-sample-avg">Berat Sampel Rata Rata (g)</label><input id="input-sample-avg" type="number" min="0" step="0.1" class="form-control"></div>
      <?php endif; ?>
      <div class="col-12"><label class="form-label jfn-label" for="input-variance-reason">Alasan Variansi</label><textarea id="input-variance-reason" rows="2" class="form-control" placeholder="Wajib bila qty bagus akhir tidak sama dengan target"><?= esc((string) ($selectedWo['variance_reason'] ?? '')) ?></textarea></div>
    </div>
    </fieldset>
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
      <span id="evaluation-status-chip" class="jfn-chip jfn-chip-gray">Status Otomatis: —</span>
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
        <span>Posting Hasil Inspeksi WO</span>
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
          <div id="confirm-doc-info" class="jfn-mono fw-semibold">—</div>
          <div id="confirm-seq-info" class="jfn-caption mt-1">—</div>
        </div>

        <div class="qci-confirm-block">
          <div class="jfn-kv-label text-uppercase mb-2">Hasil Parameter Pemeriksaan Mutu</div>
          <div id="confirm-params-list" class="d-flex flex-column gap-1"></div>
        </div>

        <div class="qci-confirm-block">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <span class="jfn-kv-label text-uppercase mb-0">Status Otomatis</span>
            <span id="confirm-status-chip" class="jfn-chip jfn-chip-red">TIDAK LULUS</span>
          </div>
          <div id="confirm-notes-text" class="jfn-caption mt-2 pt-2 border-top">Catatan Temuan: —</div>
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
    'params'           => $stageParams,
    'nextQciNumber'    => $nextQciNumber,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>
<script src="<?= base_url('assets/js/qc-line-inspection-form.js') ?>"></script>
<?= $this->endSection() ?>
